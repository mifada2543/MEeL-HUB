#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

runtime_systemd_operational() {
    [ "${HAS_SYSTEMD:-false}" = "true" ] || return 1
    command -v systemctl >/dev/null 2>&1 || return 1
    local state
    state=$(systemctl is-system-running 2>/dev/null) || return 1
    case "$state" in
        running|degraded) return 0 ;;
        *) return 1 ;;
    esac
}

runtime_xampp_bin() {
    local bin="${MEEL_XAMPP_BIN:-/opt/lampp/lampp}"
    [ -x "$bin" ] || return 1
    printf '%s\n' "$bin"
}

runtime_service_manager() {
    if [ -n "${SERVICE_MANAGER:-}" ]; then
        printf '%s\n' "$SERVICE_MANAGER"
        return 0
    fi
    local manager="none"
    if runtime_xampp_bin >/dev/null 2>&1; then
        manager="xampp"
    elif runtime_systemd_operational; then
        manager="systemd"
    elif command -v rc-service >/dev/null 2>&1; then
        manager="openrc"
    elif command -v service >/dev/null 2>&1; then
        manager="sysv"
    fi
    SERVICE_MANAGER="$manager"
    export SERVICE_MANAGER
    printf '%s\n' "$manager"
}

runtime_apache_unit() {
    if [ -n "${APACHE_UNIT:-}" ]; then
        printf '%s\n' "$APACHE_UNIT"
        return 0
    fi
    local unit="apache2"
    if [ -d /etc/httpd ] || [ -x /usr/sbin/httpd ]; then
        unit="httpd"
    fi
    APACHE_UNIT="$unit"
    export APACHE_UNIT
    printf '%s\n' "$unit"
}

runtime_db_unit() {
    if [ -n "${DB_UNIT:-}" ]; then
        printf '%s\n' "$DB_UNIT"
        return 0
    fi
    local unit="mariadb"
    if command -v systemctl >/dev/null 2>&1; then
        if systemctl list-unit-files 2>/dev/null | grep -Eq '^(mysql|mysqld)\.service'; then
            unit="mysql"
        fi
    elif [ -x /usr/sbin/mysqld ] && [ ! -x /usr/sbin/mariadbd ]; then
        unit="mysqld"
    fi
    DB_UNIT="$unit"
    export DB_UNIT
    printf '%s\n' "$unit"
}

runtime_is_db_remote() {
    local host="${1:-${DB_HOST:-localhost}}"
    case "$host" in
        ''|localhost|127.0.0.1|::1|127.*|10.*|192.168.*|172.1[6-9].*|172.2[0-9].*|172.3[0-1].*)
            return 1
            ;;
        /*|*.sock)
            return 1
            ;;
        *)
            return 0
            ;;
    esac
}

runtime_http_probe() {
    local url="${VERIFY_URL:-http://127.0.0.1/}" code=""
    if command -v curl >/dev/null 2>&1; then
        code=$(curl -sS -o /dev/null -w '%{http_code}' --max-time 5 "$url" 2>/dev/null) || return 1
    elif command -v wget >/dev/null 2>&1; then
        wget -q -O /dev/null --timeout=5 "$url" || return 1
        return 0
    else
        return 1
    fi
    case "$code" in
        2*|3*) return 0 ;;
        *) return 1 ;;
    esac
}

runtime_db_ping() {
    local host="${1:-${DB_HOST:-localhost}}" port="${2:-${DB_PORT:-3306}}"
    local user="${3:-${DB_USER:-root}}" pass="${4:-${DB_PASS:-}}"
    local db="${5:-${DB_NAME:-}}"
    local php="${PHP_BIN:-}"
    [ -n "$php" ] && [ -x "$php" ] || php="$(command -v php 2>/dev/null || true)"
    [ -n "$php" ] && [ -x "$php" ] || return 1
    MEEL_RT_HOST="$host" MEEL_RT_PORT="$port" MEEL_RT_USER="$user" \
    MEEL_RT_PASS="$pass" MEEL_RT_DB="$db" "$php" -r '
        $host = getenv("MEEL_RT_HOST");
        $port = (int)getenv("MEEL_RT_PORT");
        $db = getenv("MEEL_RT_DB");
        $conn = @new mysqli($host, getenv("MEEL_RT_USER"), getenv("MEEL_RT_PASS"), $db !== "" ? $db : null, $port);
        exit($conn && !$conn->connect_error ? 0 : 1);
    ' >/dev/null 2>&1
}

runtime_service_status() {
    local kind="$1"
    local manager
    manager=$(runtime_service_manager)
    local unit
    if [ "$kind" = "apache" ]; then
        unit=$(runtime_apache_unit)
    else
        unit=$(runtime_db_unit)
    fi
    case "$manager" in
        xampp)
            local bin output
            bin=$(runtime_xampp_bin)
            if [ "$kind" = "apache" ]; then
                output=$("$bin" status 2>/dev/null || true)
                case "$output" in
                    *"Apache is running"*) return 0 ;;
                    *) return 1 ;;
                esac
            else
                runtime_db_ping
            fi
            ;;
        systemd)
            systemctl is-active --quiet "$unit" >/dev/null 2>&1
            ;;
        sysv)
            service "$unit" status >/dev/null 2>&1
            ;;
        openrc)
            rc-service "$unit" status >/dev/null 2>&1
            ;;
        none)
            if [ "$kind" = "apache" ]; then
                runtime_http_probe
            else
                runtime_db_ping
            fi
            ;;
        *)
            return 1
            ;;
    esac
}

runtime_service_start() {
    local kind="$1"
    local manager
    manager=$(runtime_service_manager)
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] would start $kind via $manager"
        return 0
    fi
    if runtime_service_status "$kind"; then
        log_info "$kind already active ($manager)"
        return 0
    fi
    local unit
    if [ "$kind" = "apache" ]; then
        unit=$(runtime_apache_unit)
    else
        unit=$(runtime_db_unit)
    fi
    case "$manager" in
        xampp)
            local bin action
            bin=$(runtime_xampp_bin)
            if [ "$kind" = "apache" ]; then action="startapache"; else action="startmysql"; fi
            sudo_cmd_arr "Starting XAMPP $kind" "$bin" "$action" || { log_fail "Failed to start $kind via $bin $action"; return 1; }
            ;;
        systemd)
            sudo_cmd_arr "Starting $unit" systemctl start "$unit" || { log_fail "Failed to start $unit"; return 1; }
            ;;
        sysv)
            sudo_cmd_arr "Starting $unit" service "$unit" start || { log_fail "Failed to start $unit"; return 1; }
            ;;
        openrc)
            sudo_cmd_arr "Starting $unit" rc-service "$unit" start || { log_fail "Failed to start $unit"; return 1; }
            ;;
        none)
            log_fail "No usable service manager for $kind"
            return 1
            ;;
        *)
            log_fail "Unknown service manager: $manager"
            return 1
            ;;
    esac
    local attempt=0
    while [ "$attempt" -lt 10 ]; do
        if runtime_service_status "$kind"; then
            log_ok "$kind started ($manager)"
            return 0
        fi
        attempt=$((attempt + 1))
        sleep 1
    done
    log_fail "$kind start command succeeded but service is not active"
    return 1
}

runtime_service_restart() {
    local kind="$1"
    local manager
    manager=$(runtime_service_manager)
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] would restart $kind via $manager"
        return 0
    fi
    local unit
    if [ "$kind" = "apache" ]; then
        unit=$(runtime_apache_unit)
    else
        unit=$(runtime_db_unit)
    fi
    case "$manager" in
        xampp)
            local bin
            bin=$(runtime_xampp_bin)
            sudo_cmd_arr "Restarting XAMPP Apache" "$bin" restartapache || { log_fail "XAMPP Apache restart failed"; return 1; }
            ;;
        systemd)
            sudo_cmd_arr "Restarting $unit" systemctl restart "$unit" || { log_fail "Restart of $unit failed"; return 1; }
            ;;
        sysv)
            sudo_cmd_arr "Restarting $unit" service "$unit" restart || { log_fail "Restart of $unit failed"; return 1; }
            ;;
        openrc)
            sudo_cmd_arr "Restarting $unit" rc-service "$unit" restart || { log_fail "Restart of $unit failed"; return 1; }
            ;;
        none)
            log_fail "No usable service manager for $kind restart"
            return 1
            ;;
        *)
            log_fail "Unknown service manager: $manager"
            return 1
            ;;
    esac
    local attempt=0
    while [ "$attempt" -lt 10 ]; do
        if runtime_service_status "$kind"; then
            log_ok "$kind restarted ($manager)"
            return 0
        fi
        attempt=$((attempt + 1))
        sleep 1
    done
    log_fail "$kind restart command succeeded but service is not active"
    return 1
}

runtime_service_enable() {
    local kind="$1"
    local manager
    manager=$(runtime_service_manager)
    [ "$manager" = "systemd" ] || [ "$manager" = "openrc" ] || return 0
    [ "${DRY_RUN:-false}" = "true" ] && { log_verbose "[DRY-RUN] would enable $kind at boot"; return 0; }
    local unit
    if [ "$kind" = "apache" ]; then
        unit=$(runtime_apache_unit)
    else
        unit=$(runtime_db_unit)
    fi
    if [ "$manager" = "systemd" ]; then
        if systemctl is-enabled --quiet "$unit" >/dev/null 2>&1; then
            log_info "$unit already enabled at boot"
            return 0
        fi
        sudo_cmd_arr "Enabling $unit at boot" systemctl enable "$unit" || {
            log_warn "Could not enable $unit at boot"
            return 1
        }
    else
        sudo_cmd_arr "Enabling $unit at boot" rc-update add "$unit" default || {
            log_warn "Could not enable $unit at boot"
            return 1
        }
    fi
    return 0
}

runtime_db_wait_ready() {
    local host="${1:-${DB_HOST:-localhost}}" port="${2:-${DB_PORT:-3306}}"
    local user="${3:-${DB_USER:-root}}" pass="${4:-${DB_PASS:-}}"
    local db="${5:-${DB_NAME:-}}"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] would wait for database at $host:$port"
        return 0
    fi
    local attempts="${MEEL_DB_WAIT_ATTEMPTS:-30}"
    local delay="${MEEL_DB_WAIT_DELAY:-2}"
    local attempt=1
    while [ "$attempt" -le "$attempts" ]; do
        if runtime_db_ping "$host" "$port" "$user" "$pass" "$db"; then
            log_ok "Database ready at $host:$port"
            return 0
        fi
        log_verbose "Database not ready ($attempt/$attempts) at $host:$port"
        attempt=$((attempt + 1))
        [ "$attempt" -le "$attempts" ] && sleep "$delay"
    done
    log_fail "Database did not become ready within $((attempts * delay))s at $host:$port"
    return 1
}

runtime_php_version_ok() {
    local version="${PHP_VERSION:-missing}"
    [ "$version" = "missing" ] && return 1
    [ "$(printf '%s\n%s\n' '8.2' "$version" | sort -V | head -n1)" = "8.2" ]
}

runtime_required_ext_missing() {
    local ext missing=""
    for ext in mysqli pdo_mysql fileinfo mbstring intl gd zip xml curl; do
        if ! printf '%s\n' "${PHP_MODULES:-}" | grep -qiw "$ext"; then
            missing="$missing $ext"
        fi
    done
    [ -z "$missing" ] || printf '%s\n' "${missing# }"
}

runtime_preflight() {
    log_step "Phase 0 — Environment Preflight"
    local manager
    manager=$(runtime_service_manager)
    log_info "OS: ${OS_PRETTY:-unknown} (${OS_ID:-unknown} ${OS_VERSION:-unknown})"
    log_info "Package manager: ${PKG_MGR:-unknown} | privilege: ${CAN_ELEVATE:-false}"
    log_info "Service manager: $manager"

    if runtime_php_version_ok; then
        log_ok "PHP ${PHP_VERSION} at ${PHP_BIN}"
    else
        log_warn "PHP ${PHP_VERSION:-missing} at ${PHP_BIN:-unknown} — required minimum is 8.2"
        if [ "$manager" = "xampp" ]; then
            log_info "XAMPP/LAMPP PHP terlalu lama: upgrade PHP bawaan XAMPP atau pakai stack Apache/PHP 8.2+ lain."
        fi
    fi
    local missing
    missing=$(runtime_required_ext_missing)
    if [ -n "$missing" ]; then
        log_warn "PHP extensions missing:$missing"
    else
        log_ok "PHP extensions: mysqli pdo_mysql fileinfo mbstring intl gd zip xml curl"
    fi

    if [ -n "${APACHE_BIN:-}" ] && [ -x "${APACHE_BIN}" ]; then
        log_ok "Apache ${APACHE_VERSION:-unknown} at ${APACHE_BIN}"
    else
        log_warn "Apache binary not found"
    fi
    local handler="unknown"
    if [ "$manager" = "xampp" ]; then
        handler="xampp"
    elif printf '%s\n' "${APACHE_MODULES:-}" | grep -qi 'php'; then
        handler="mod_php/php-module"
    elif command -v php-fpm >/dev/null 2>&1 || compgen -G '/usr/sbin/php-fpm*' >/dev/null 2>&1; then
        handler="php-fpm"
    fi
    log_info "Apache PHP handler: $handler"
    if [ -n "${MARIADB_BIN:-}" ] && [ -x "${MARIADB_BIN}" ]; then
        log_ok "DB client ${MARIADB_VERSION:-unknown} at ${MARIADB_BIN}"
    else
        log_warn "DB client not found"
    fi
    if runtime_is_db_remote "${DB_HOST:-localhost}"; then
        log_info "Database mode: remote (${DB_HOST:-unknown})"
    else
        log_info "Database mode: local (${DB_HOST:-localhost})"
    fi
    local svc
    for svc in apache db; do
        if runtime_service_status "$svc"; then
            log_ok "$(printf '%s' "$svc" | tr '[:lower:]' '[:upper:]') service: active"
        else
            log_warn "$(printf '%s' "$svc" | tr '[:lower:]' '[:upper:]') service: inactive or unavailable"
        fi
    done
    local tool
    for tool in ffmpeg ffprobe yt-dlp node composer; do
        if command -v "$tool" >/dev/null 2>&1; then
            log_ok "Optional ${tool}: $(command -v "$tool")"
        else
            log_info "Optional ${tool}: missing"
        fi
    done
    return 0
}

runtime_services_skipped() {
    [ "${MEEL_INSTALL_SKIP_RUNTIME_SERVICES:-false}" = "true" ]
}

runtime_validate_required() {
    local failed=0
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_info "DRY-RUN — dependency validation reported above, no changes made"
        return 0
    fi
    runtime_php_version_ok || { log_fail "PHP ${PHP_VERSION:-missing} at ${PHP_BIN:-unknown} — 8.2+ is required"; failed=1; }
    local missing
    missing=$(runtime_required_ext_missing)
    [ -z "$missing" ] || { log_fail "Missing required PHP extensions:$missing"; failed=1; }
    if runtime_services_skipped; then
        log_warn "MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true — Apache, DB client, and service manager checks skipped"
    else
        [ -n "${APACHE_BIN:-}" ] && [ -x "${APACHE_BIN}" ] || {
            if [ "$(runtime_service_manager)" != "xampp" ]; then
                log_fail "Apache runtime is required"
                failed=1
            fi
        }
        [ -n "${MARIADB_BIN:-}" ] && [ -x "${MARIADB_BIN}" ] || { log_fail "MariaDB/MySQL client is required"; failed=1; }
        [ "$(runtime_service_manager)" != "none" ] || { log_fail "No usable service manager detected"; failed=1; }
    fi
    [ "$failed" -eq 0 ] || return 1
    return 0
}

runtime_runtime_verify() {
    local failed=0
    local svc
    for svc in apache db; do
        if runtime_service_status "$svc"; then
            log_ok "$svc service active"
        else
            log_fail "$svc service inactive"
            failed=1
        fi
    done
    if runtime_db_ping; then
        log_ok "Database connection verified"
    else
        log_fail "Database connection failed"
        failed=1
    fi
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] skipped HTTP probe"
    elif runtime_http_probe; then
        log_ok "Apache HTTP probe passed"
    else
        log_fail "Apache HTTP probe failed"
        failed=1
    fi
    [ "$failed" -eq 0 ] || return 1
    return 0
}

runtime_bootstrap_services() {
    log_step "Phase 2 — Runtime Service Bootstrap"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_info "DRY-RUN — service start and verification skipped"
        return 0
    fi
    if runtime_services_skipped; then
        log_warn "MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true — service start and verification skipped"
        return 0
    fi
    runtime_service_start apache || return 1
    if runtime_is_db_remote "${DB_HOST:-localhost}"; then
        log_info "Remote database — local MariaDB startup skipped"
    else
        runtime_service_start db || return 1
    fi
    runtime_db_wait_ready \
        "${DB_HOST:-localhost}" "${DB_PORT:-3306}" \
        "${DB_USER:-root}" "${DB_PASS:-}" "${DB_NAME:-}" || return 1
    runtime_runtime_verify || return 1
    runtime_service_enable apache || return 1
    if ! runtime_is_db_remote "${DB_HOST:-localhost}"; then
        runtime_service_enable db || return 1
    fi
    return 0
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f runtime_systemd_operational runtime_xampp_bin runtime_service_manager 2>/dev/null || true
    export -f runtime_apache_unit runtime_db_unit runtime_is_db_remote runtime_http_probe 2>/dev/null || true
    export -f runtime_db_ping runtime_service_status runtime_service_start runtime_service_restart runtime_service_enable 2>/dev/null || true
    export -f runtime_db_wait_ready runtime_php_version_ok runtime_required_ext_missing runtime_services_skipped 2>/dev/null || true
    export -f runtime_preflight runtime_validate_required runtime_runtime_verify runtime_bootstrap_services 2>/dev/null || true
fi
