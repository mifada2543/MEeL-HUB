#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

migrate_run_core() {
    log_step "Running database migrations (core)"

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_info "[DRY-RUN] Would run database/migrate.php"
        return 0
    fi

    if [ ! -f "database/migrate.php" ]; then
        log_fail "database/migrate.php not found"
        return 1
    fi

    if "$PHP_BIN" database/migrate.php; then
        log_ok "Core migrations completed"
        return 0
    fi
    local exit_code=$?
    log_fail "Core migrations failed (exit code $exit_code)"
    return 1
}

migrate_run_arcade() {
    if [ ! -d "arcade" ] || [ ! -f "arcade/migrate.php" ]; then
        log_info "Arcade module not found — skipping"
        return 0
    fi

    log_step "Running arcade migrations"

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_info "[DRY-RUN] Would run arcade/migrate.php"
        return 0
    fi

    if [ "${ASSUME_YES:-false}" = "true" ] || confirm "Enable Arcade module? (creates rooms, moves, arcade_song, arcade_score tables)" N; then
        if "$PHP_BIN" arcade/migrate.php; then
            log_ok "Arcade migrations completed"
            return 0
        fi
        local exit_code=$?
        log_fail "Arcade migrations failed (exit code $exit_code)"
        return 1
    fi
    ARCADE_MIGRATION_STATUS="skipped"
    export ARCADE_MIGRATION_STATUS
    log_info "Arcade migrations explicitly skipped"
    return 0
}

migrate_run() {
    migrate_run_core || return 1
    migrate_run_arcade || return 1
    migrate_verify || return 1
    return 0
}

migrate_verify() {
    log_step "Verifying database migrations"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_info "[DRY-RUN] Would verify migration versions and tables"
        return 0
    fi
    local host="${DB_HOST:-localhost}" user="${DB_USER:-root}" pass="${DB_PASS:-}" db="${DB_NAME:-MEeL}"
    local mysql_bin="${MYSQL_BIN:-}"
    [ -n "$mysql_bin" ] && [ -x "$mysql_bin" ] || mysql_bin="$(command -v mysql 2>/dev/null || true)"
    [ -n "$mysql_bin" ] && [ -x "$mysql_bin" ] || {
        log_fail "MySQL/MariaDB client not found for migration verification"
        return 1
    }
    local mysql_cmd=("$mysql_bin" -h "$host" -u "$user")
    [ -n "$pass" ] && mysql_cmd+=(-p"$pass")
    if ! "${mysql_cmd[@]}" -N -B -e "SELECT 1;" >/dev/null 2>&1; then
        log_fail "Migration verification: application database connection failed"
        return 1
    fi
    local result
    result=$("${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='db_version';" 2>/dev/null) || {
        log_fail "Migration verification: db_version table missing"
        return 1
    }
    [ "$result" = "1" ] || { log_fail "Migration verification: db_version table missing"; return 1; }
    result=$("${mysql_cmd[@]}" -N -B "$db" -e "SELECT COALESCE(MAX(version),0) FROM db_version;" 2>/dev/null) || {
        log_fail "Migration verification: could not read core migration version"
        return 1
    }
    [ "${result:-0}" -gt 0 ] || { log_fail "Migration verification: core migration version missing"; return 1; }
    log_ok "Migration verification: core version $result"

    local table
    for table in users video music books site_settings; do
        result=$("${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='$table';" 2>/dev/null) || {
            log_fail "Migration verification: query failed for table $table"
            return 1
        }
        [ "$result" = "1" ] || { log_fail "Migration verification: required table '$table' missing"; return 1; }
    done
    log_ok "Migration verification: core tables present"

    if [ "${ARCADE_MIGRATION_STATUS:-enabled}" = "skipped" ]; then
        log_info "Migration verification: Arcade skipped (not installed in this run)"
        log_ok "Migration verification passed"
        return 0
    fi
    if [ ! -d "arcade" ] || [ ! -f "arcade/migrate.php" ]; then
        log_info "Migration verification: Arcade module absent — skipped"
        log_ok "Migration verification passed"
        return 0
    fi
    result=$("${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='arcade_db_version';" 2>/dev/null) || {
        log_fail "Migration verification: arcade_db_version table missing"
        return 1
    }
    [ "$result" = "1" ] || { log_fail "Migration verification: arcade_db_version table missing"; return 1; }
    result=$("${mysql_cmd[@]}" -N -B "$db" -e "SELECT COALESCE(MAX(version),0) FROM arcade_db_version;" 2>/dev/null) || {
        log_fail "Migration verification: could not read Arcade migration version"
        return 1
    }
    [ "${result:-0}" -gt 0 ] || { log_fail "Migration verification: Arcade migration version missing"; return 1; }
    for table in rooms moves arcade_song arcade_score; do
        result=$("${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='$table';" 2>/dev/null) || {
            log_fail "Migration verification: query failed for Arcade table $table"
            return 1
        }
        [ "$result" = "1" ] || { log_fail "Migration verification: required Arcade table '$table' missing"; return 1; }
    done
    log_ok "Migration verification: Arcade version $result and tables present"
    log_ok "Migration verification passed"
    return 0
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f migrate_run_core migrate_run_arcade migrate_run migrate_verify 2>/dev/null || true
fi
