#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

migrate_backup_before_core() {
    local host="${DB_HOST:-localhost}" user="${DB_USER:-root}" pass="${DB_PASS:-}" db="${DB_NAME:-MEeL}"
    local dump="${MEEL_MYSQLDUMP_BIN:-}"
    if [ -z "$dump" ]; then
        local php_dir candidate
        php_dir="$(dirname -- "${PHP_BIN:-/usr/bin/php}")"
        for candidate in "$php_dir/mysqldump" /opt/lampp/bin/mysqldump /usr/bin/mysqldump /usr/local/bin/mysqldump; do
            if [ -x "$candidate" ]; then
                dump="$candidate"
                break
            fi
        done
    fi
    if [ -z "$dump" ]; then
        dump="$(command -v mysqldump 2>/dev/null || command -v mariadb-dump 2>/dev/null || true)"
    fi
    if [ -z "$dump" ] || [ ! -x "$dump" ]; then
        log_fail "mysqldump/mariadb-dump tidak ditemukan untuk backup sebelum migrasi"
        return 1
    fi
    local log_dir="${INSTALL_LOG_DIR:-${PROJECT_ROOT:-$(pwd)}/logs/installation}"
    mkdir -p "$log_dir" 2>/dev/null || { log_fail "gagal membuat folder backup migrasi: $log_dir"; return 1; }
    local stamp out tmp err errtext rc
    stamp="$(date +%Y%m%d-%H%M%S)"
    out="$log_dir/pre-migrate-$stamp.sql"
    [ ! -e "$out" ] || out="$log_dir/pre-migrate-${stamp}-$$.sql"
    tmp="$(umask 077; mktemp "$log_dir/.pre-migrate-$stamp.XXXXXX" 2>/dev/null)" || {
        log_fail "gagal membuat file backup sementara di $log_dir"
        return 1
    }
    err=""
    err="$(umask 077; mktemp "$log_dir/.pre-migrate-err.XXXXXX" 2>/dev/null)" || {
        rm -f -- "$tmp"
        log_fail "gagal membuat file error sementara di $log_dir"
        return 1
    }
    rc=0
    MYSQL_PWD="$pass" "$dump" -h "$host" -u "$user" \
        --single-transaction --quick --routines --triggers --events \
        --default-character-set=utf8mb4 "$db" > "$tmp" 2> "$err" || rc=$?
    errtext="$(head -c 400 "$err" 2>/dev/null || true)"
    rm -f -- "$err"
    if [ "$rc" -ne 0 ]; then
        rm -f -- "$tmp"
        log_fail "backup database sebelum migrasi gagal (rc=$rc)${errtext:+: $errtext}"
        return 1
    fi
    if [ ! -s "$tmp" ]; then
        rm -f -- "$tmp"
        log_fail "backup database sebelum migrasi kosong"
        return 1
    fi
    if ! mv -- "$tmp" "$out"; then
        rm -f -- "$tmp"
        log_fail "gagal memindahkan backup sebelum migrasi ke $out"
        return 1
    fi
    chmod 600 "$out" 2>/dev/null || log_warn "gagal memastikan permission 600 pada $out"
    [ -z "$errtext" ] || log_warn "peringatan mysqldump sebelum migrasi: $errtext"
    log_ok "Backup database sebelum migrasi: $out"
    return 0
}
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

    local preexisting="${DB_PREEXISTING_POPULATED:-}"
    if [ -z "$preexisting" ] && declare -F state_get >/dev/null 2>&1; then
        preexisting=$(state_get "DB_PREEXISTING_POPULATED" 2>/dev/null || true)
    fi
    if [ "$preexisting" = "true" ]; then
        migrate_backup_before_core || return 1
    fi

    if "${PHP_BIN:-php}" database/migrate.php; then
        log_ok "Core migrations completed"
        return 0
    else
        local exit_code=$?
        log_fail "Core migrations failed (exit code $exit_code)"
        return 1
    fi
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
        if "${PHP_BIN:-php}" arcade/migrate.php; then
            log_ok "Arcade migrations completed"
            return 0
        else
            local exit_code=$?
            log_fail "Arcade migrations failed (exit code $exit_code)"
            return 1
        fi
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
    if ! MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B -e "SELECT 1;" >/dev/null 2>&1; then
        log_fail "Migration verification: application database connection failed"
        return 1
    fi
    local result
    result=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='db_version';" 2>/dev/null) || {
        log_fail "Migration verification: db_version table missing"
        return 1
    }
    [ "$result" = "1" ] || { log_fail "Migration verification: db_version table missing"; return 1; }
    result=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B "$db" -e "SELECT COALESCE(MAX(version),0) FROM db_version;" 2>/dev/null) || {
        log_fail "Migration verification: could not read core migration version"
        return 1
    }
    [ "${result:-0}" -gt 0 ] || { log_fail "Migration verification: core migration version missing"; return 1; }
    log_ok "Migration verification: core version $result"

    local table
    for table in users video music books site_settings; do
        result=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='$table';" 2>/dev/null) || {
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
    result=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='arcade_db_version';" 2>/dev/null) || {
        log_fail "Migration verification: arcade_db_version table missing"
        return 1
    }
    [ "$result" = "1" ] || { log_fail "Migration verification: arcade_db_version table missing"; return 1; }
    result=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B "$db" -e "SELECT COALESCE(MAX(version),0) FROM arcade_db_version;" 2>/dev/null) || {
        log_fail "Migration verification: could not read Arcade migration version"
        return 1
    }
    local arcade_version="${result:-0}"
    [ "$arcade_version" -gt 0 ] || { log_fail "Migration verification: Arcade migration version missing"; return 1; }
    for table in rooms moves arcade_song arcade_score; do
        result=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B "$db" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='$table';" 2>/dev/null) || {
            log_fail "Migration verification: query failed for Arcade table $table"
            return 1
        }
        [ "$result" = "1" ] || { log_fail "Migration verification: required Arcade table '$table' missing"; return 1; }
    done
    log_ok "Migration verification: Arcade version $arcade_version and tables present"
    log_ok "Migration verification passed"
    return 0
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f migrate_backup_before_core migrate_run_core migrate_run_arcade migrate_run migrate_verify 2>/dev/null || true
fi
