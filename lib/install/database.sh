#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

db_test_connection() {
    local host="$1" user="$2" pass="$3" db="${4:-}"

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would test connection to $host as $user"
        return 0
    fi

    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$user")
    [ -n "$db" ] && mysql_cmd+=("$db")

    MYSQL_PWD="$pass" "${mysql_cmd[@]}" -e "SELECT 1;" >/dev/null 2>&1
}
db_create_if_missing() {
    local host="$1" user="$2" pass="$3" db="$4"

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would create database: $db"
        return 0
    fi
    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$user")
    local mysql_err
    if mysql_err=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${db}\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;" 2>&1); then
        log_ok "Database '$db' ready"
        return 0
    else
        log_fail "Failed to create database '$db': ${mysql_err:-unknown error}"
        return 1
    fi
}
db_import_schema() {
    local host="$1" user="$2" pass="$3" db="$4"
    local schema_file="${5:-database/schema.sql}"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would import schema to: $db"
        return 0
    fi
    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$user")
    if [ ! -f "$schema_file" ]; then
        log_fail "Schema file not found: $schema_file"
        return 1
    fi
    if grep -qiE '^[[:space:]]*(CREATE[[:space:]]+DATABASE|USE[[:space:]])' "$schema_file"; then
        log_warn "schema.sql contains CREATE DATABASE / USE -- this may cause import issues"
    fi
    local mysql_err
    if mysql_err=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" "$db" < "$schema_file" 2>&1); then
        log_ok "Schema imported to '$db'"
        return 0
    else
        log_fail "Schema import failed: ${mysql_err:-unknown error}"
        return 1
    fi
}
db_exists_and_populated() {
    local host="$1" user="$2" pass="$3" db="$4"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        return 1  # Pretend DB doesn't exist in dry-run
    fi
    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$user")
    local count
    count=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${db}';" 2>/dev/null || echo "0")
    [ "$count" -gt 0 ]
}
db_create_app_user() {
    local host="$1" root_user="$2" root_pass="$3" db="$4" app_user="$5" app_pass="$6"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would create app user: $app_user@$host"
        return 0
    fi
    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$root_user")
    local mysql_err
    if ! mysql_err=$(MYSQL_PWD="$root_pass" "${mysql_cmd[@]}" <<< "CREATE USER IF NOT EXISTS '${app_user}'@'${host}' IDENTIFIED BY '${app_pass}';" 2>&1); then
        log_fail "Failed to create app user '$app_user'@'$host': ${mysql_err:-unknown error}"
        return 1
    fi
    if ! mysql_err=$(MYSQL_PWD="$root_pass" "${mysql_cmd[@]}" -e "GRANT ALL PRIVILEGES ON \`${db}\`.* TO '${app_user}'@'${host}';" 2>&1); then
        log_fail "Failed to grant privileges to '$app_user'@'$host': ${mysql_err:-unknown error}"
        return 1
    fi
    if ! mysql_err=$(MYSQL_PWD="$root_pass" "${mysql_cmd[@]}" -e "FLUSH PRIVILEGES;" 2>&1); then
        log_fail "Failed to flush database privileges: ${mysql_err:-unknown error}"
        return 1
    fi
    log_ok "App database user '$app_user'@'$host' created"
    return 0
}
db_create_admin_user() {
    local host="$1" user="$2" pass="$3" db="$4" admin_user="$5" admin_pass="$6"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would create admin user: $admin_user"
        return 0
    fi
    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$user")
    local existing
    existing=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" "$db" -N -e "SELECT COUNT(*) FROM users WHERE role='admin';" 2>/dev/null || echo "0")
    if [ "$existing" -gt 0 ]; then
        local existing_user
        existing_user=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" "$db" -N -e "SELECT username FROM users WHERE role='admin' LIMIT 1;" 2>/dev/null || echo "(unknown)")
        log_warn "Admin user already exists: $existing_user"
        return 0
    fi
    local admin_hash
    if ! admin_hash=$(MEEL_ADMIN_PASS="$admin_pass" "$PHP_BIN" -r 'echo password_hash((string) getenv("MEEL_ADMIN_PASS"), PASSWORD_DEFAULT);' 2>&1); then
        log_fail "Failed to generate password hash: ${admin_hash:-unknown error}"
        return 1
    fi
    if [ -z "$admin_hash" ]; then
        log_fail "Failed to generate password hash"
        return 1
    fi
    local admin_user_esc
    admin_user_esc=$(printf '%s' "$admin_user" | sed "s/'/''/g")
    local sql="INSERT INTO \`users\` (\`username\`, \`role\`, \`password\`, \`is_active\`) VALUES ('${admin_user_esc}', 'admin', '${admin_hash}', 1);"
    local mysql_err
    if mysql_err=$(MYSQL_PWD="$pass" "${mysql_cmd[@]}" "$db" <<< "$sql" 2>&1); then
        log_ok "Admin user '$admin_user' created"
        return 0
    else
        log_fail "Failed to create admin user: ${mysql_err:-unknown error}"
        return 1
    fi
}
db_verify_migration_ready() {
    local host="$1" user="$2" pass="$3" db="$4"
    local mysql_cmd=("$MYSQL_BIN" -h "$host" -u "$user")
    MYSQL_PWD="$pass" "${mysql_cmd[@]}" "$db" -e "DESCRIBE \`db_version\`;" >/dev/null 2>&1
}
database_connection_hint() {
    local host="$1" user="$2" pass="$3" db="$4"
    if ! runtime_is_db_remote "$host" && ! runtime_service_status db; then
        log_info "Cause: local database service is not active"
        return 0
    fi
    if ! runtime_db_ping "$host" "${DB_PORT:-3306}" "$user" "$pass" "$db"; then
        log_info "Cause: host/port unreachable or database not ready"
        return 0
    fi
    log_info "Cause: authentication failed or database '$db' is missing"
}

database_prompt_credentials() {
    [ "${MODE:-quick}" = "advanced" ] || return 0
    [ "${ASSUME_YES:-false}" = "true" ] && return 0
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    [ "${DB_PROMPTED:-false}" = "true" ] && return 0
    local db_host="${DB_HOST_OVERRIDE:-${DB_HOST:-localhost}}"
    local db_name="${DB_NAME_OVERRIDE:-${DB_NAME:-MEeL}}"
    local db_user="${DB_USER_OVERRIDE:-${DB_USER:-root}}"
    local db_pass="${DB_PASS_OVERRIDE:-${DB_PASS:-}}"
    [ -n "${DB_HOST_OVERRIDE:-}" ] || db_host=$(ask "Database host" "$db_host")
    [ -n "${DB_NAME_OVERRIDE:-}" ] || db_name=$(ask "Database name" "$db_name")
    [ -n "${DB_USER_OVERRIDE:-}" ] || db_user=$(ask "Database user" "$db_user")
    [ -n "${DB_PASS_OVERRIDE:-}" ] || db_pass=$(ask_secret "Database password (kosongkan jika tanpa password)" "$db_pass")
    export DB_HOST="$db_host"
    export DB_NAME="$db_name"
    export DB_USER="$db_user"
    export DB_PASS="$db_pass"
    DB_PROMPTED=true
    export DB_PROMPTED
}
database_run() {
    database_prompt_credentials || return 1
    local db_host="${DB_HOST:-localhost}"
    local db_name="${DB_NAME:-MEeL}"
    local db_user="${DB_USER:-root}"
    local db_pass="${DB_PASS:-}"
    local admin_user="${ADMIN_USER:-}"
    local admin_pass="${ADMIN_PASS:-}"
    local create_app_user="${CREATE_APP_USER:-true}"
    local db_preexisting=false
    log_step "Setting up database"
    if runtime_is_db_remote "$db_host"; then
        log_info "Remote database configured — local database service will not be started"
    elif runtime_services_skipped; then
        log_warn "MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true — local database service start skipped"
    else
        runtime_service_start db || {
            log_fail "Local database service could not be started"
            return 1
        }
    fi
    runtime_db_wait_ready "$db_host" "${DB_PORT:-3306}" "$db_user" "$db_pass" "$db_name" || {
        log_fail "Database at $db_host:${DB_PORT:-3306} did not become ready"
        database_connection_hint "$db_host" "$db_user" "$db_pass" "$db_name"
        return 1
    }
    if ! db_test_connection "$db_host" "$db_user" "$db_pass"; then
        log_fail "Cannot connect to MySQL/MariaDB at $db_host with user $db_user"
        database_connection_hint "$db_host" "$db_user" "$db_pass" "$db_name"
        return 1
    fi
    log_ok "Database connection successful"

    if db_exists_and_populated "$db_host" "$db_user" "$db_pass" "$db_name"; then
        db_preexisting=true
        log_warn "Database '$db_name' already exists with tables"
        if [ "${ASSUME_YES:-false}" = "true" ]; then
            log_info "--yes: re-running schema.sql (idempotent: CREATE TABLE IF NOT EXISTS / INSERT IGNORE, existing data kept)"
        else
            log_info "Import is skipped unless you confirm. To start clean: DROP DATABASE \`${db_name}\`; then re-run installer"
        fi
        if [ "${ASSUME_YES:-false}" = "true" ] || confirm "Re-run schema.sql now? (idempotent; existing data kept)" N; then
            db_import_schema "$db_host" "$db_user" "$db_pass" "$db_name" || {
                log_fail "Schema re-import failed"
                return 1
            }
        fi
    else
        db_create_if_missing "$db_host" "$db_user" "$db_pass" "$db_name" || return 1
        db_import_schema "$db_host" "$db_user" "$db_pass" "$db_name" || return 1
    fi
    DB_PREEXISTING_POPULATED="$db_preexisting"
    export DB_PREEXISTING_POPULATED
    if [ "${DRY_RUN:-false}" != "true" ] && declare -F state_set >/dev/null 2>&1; then
        state_set "DB_PREEXISTING_POPULATED" "$db_preexisting" || true
    fi

    if [ "$db_user" = "root" ] && [ "$create_app_user" = "true" ]; then
        log_warn "Using 'root' for database -- creating dedicated app user is recommended"
        if [ "${ASSUME_YES:-false}" = "true" ] || confirm "Create dedicated database user for application?" Y; then
            local app_user="${APP_DB_USER:-meel_app}"
            local app_pass
            app_pass=$(openssl rand -hex 16 2>/dev/null || head -c16 /dev/urandom | od -An -tx1 | tr -d ' \n')
            if db_create_app_user "$db_host" "$db_user" "$db_pass" "$db_name" "$app_user" "$app_pass"; then
                db_user="$app_user"
                db_pass="$app_pass"
                log_info "App will use dedicated user: $app_user"
            else
                log_warn "Continuing with root credentials (not recommended for production)"
            fi
        fi
    fi

    if [ -z "$admin_user" ]; then
        if [ "${ASSUME_YES:-false}" = "true" ]; then
            log_fail "Admin username required in --yes mode (use --admin-user)"
            return 1
        fi
        while true; do
            admin_user=$(ask "Admin username" "")
            admin_user=$(echo "$admin_user" | xargs)
            [ -z "$admin_user" ] && { log_warn "Username cannot be empty"; continue; }
            echo "$admin_user" | grep -q ' ' && { log_warn "Username cannot contain spaces"; continue; }
            break
        done
    fi

    if [ -z "$admin_pass" ]; then
        if [ "${ASSUME_YES:-false}" = "true" ]; then
            log_fail "Admin password required in --yes mode (use --admin-pass)"
            return 1
        fi
        while true; do
            admin_pass=$(ask_secret "Admin password" "")
            [ -z "$admin_pass" ] && { log_warn "Password cannot be empty"; continue; }
            break
        done
    fi

    db_create_admin_user "$db_host" "$db_user" "$db_pass" "$db_name" "$admin_user" "$admin_pass" || return 1

    export DB_HOST="$db_host"
    export DB_NAME="$db_name"
    export DB_USER="$db_user"
    export DB_PASS="$db_pass"
    export ADMIN_USER="$admin_user"
    export ADMIN_PASS="$admin_pass"
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f db_test_connection db_create_if_missing db_import_schema 2>/dev/null || true
    export -f db_exists_and_populated db_create_app_user db_create_admin_user 2>/dev/null || true
    export -f db_verify_migration_ready database_connection_hint database_prompt_credentials database_run 2>/dev/null || true
fi
