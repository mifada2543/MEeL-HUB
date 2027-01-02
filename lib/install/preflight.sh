#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

preflight_port_open() {
    local port="$1"
    (exec 3<>"/dev/tcp/127.0.0.1/$port") >/dev/null 2>&1 || return 1
    exec 3<&- 3>&- 2>/dev/null || true
    return 0
}

preflight_disk_free_gb() {
    local path="$1"
    df -Pk "$path" 2>/dev/null | awk 'NR==2 { printf "%.1f", $4/1048576 }'
}

preflight_ram_mb() {
    awk '/MemTotal/ { printf "%d", $2/1024 }' /proc/meminfo 2>/dev/null
}

preflight_binary_state() {
    local name="$1"
    if command -v "$name" >/dev/null 2>&1; then
        printf 'AVAILABLE\n'
    else
        printf 'MISSING\n'
    fi
}

preflight_ext_missing() {
    local ext missing=""
    for ext in mysqli pdo_mysql fileinfo mbstring intl gd zip xml curl; do
        printf '%s\n' "${PHP_MODULES:-}" | grep -qiw "$ext" || missing="$missing $ext"
    done
    printf '%s\n' "${missing# }"
}

preflight_existing_settings() {
    local root="${PROJECT_ROOT:-$(pwd)}"
    [ -f "$root/auth/settings.php" ]
}

preflight_settings_customized() {
    local root="${PROJECT_ROOT:-$(pwd)}"
    local settings="$root/auth/settings.php"
    local template="$root/auth/settings.example.php"
    [ -f "$settings" ] || return 1
    [ -f "$template" ] || return 0
    ! cmp -s "$settings" "$template"
}

preflight_settings_value() {
    local constant="$1"
    local root="${PROJECT_ROOT:-$(pwd)}"
    local php="${PHP_BIN:-php}"
    [ -f "$root/auth/settings.php" ] || return 1
    command -v "$php" >/dev/null 2>&1 || return 1
    "$php" -r '
        $file = $argv[1];
        $name = $argv[2];
        require_once $file;
        if (!defined($name)) { exit(1); }
        echo constant($name);
    ' "$root/auth/settings.php" "$constant" 2>/dev/null
}

preflight_db_server_state() {
    if preflight_port_open "${DB_PORT:-3306}"; then
        printf 'AVAILABLE\n'
    elif [ -n "${MARIADB_BIN:-}" ] && [ -x "${MARIADB_BIN}" ]; then
        printf 'INACTIVE\n'
    else
        printf 'MISSING\n'
    fi
}

preflight_run() {
    ui_section "Environment Inspection"
    PRE_LINES=()

    local arch
    arch=$(uname -m 2>/dev/null || echo unknown)
    ui_row "Operating System" "${OS_PRETTY:-unknown}" "UNKNOWN"
    ui_row "Architecture" "$arch" "UNKNOWN"
    PRE_LINES+=("OS: ${OS_PRETTY:-unknown} ($arch)")

    local free_gb ram_mb
    free_gb=$(preflight_disk_free_gb "${PROJECT_ROOT:-$(pwd)}")
    ram_mb=$(preflight_ram_mb)
    ui_row "Disk free" "${free_gb:-unknown} GB" "UNKNOWN"
    ui_row "Memory" "${ram_mb:-unknown} MB" "UNKNOWN"
    PRE_LINES+=("Disk free: ${free_gb:-unknown} GB" "Memory: ${ram_mb:-unknown} MB")

    ui_row "Package manager" "${PKG_MGR:-none}" "$([ "${PKG_MGR:-none}" = "none" ] && echo MISSING || echo AVAILABLE)"
    ui_row "Privilege" "$([ "${CAN_ELEVATE:-false}" = "true" ] && echo root/sudo || echo limited)" "$([ "${CAN_ELEVATE:-false}" = "true" ] && echo AVAILABLE || echo WARNING)"
    ui_row "Service manager" "$(runtime_service_manager)" "$([ "$(runtime_service_manager)" = "none" ] && echo WARNING || echo AVAILABLE)"
    PRE_LINES+=("Package manager: ${PKG_MGR:-none}" "Service manager: $(runtime_service_manager)")

    printf '\n'
    local php_state
    if [ "${PHP_VERSION:-missing}" = "missing" ]; then
        php_state="MISSING"
    elif runtime_php_version_ok; then
        php_state="AVAILABLE"
    else
        php_state="INCOMPATIBLE"
    fi
    ui_row "PHP CLI" "${PHP_VERSION:-missing}" "$php_state"
    PRE_LINES+=("PHP: ${PHP_VERSION:-missing} ($php_state)")

    local ext_missing
    ext_missing=$(preflight_ext_missing)
    if [ -z "$ext_missing" ]; then
        ui_row "PHP extensions" "all required" "AVAILABLE"
        PRE_LINES+=("PHP extensions: complete")
    else
        ui_row "PHP extensions" "$ext_missing" "MISSING"
        PRE_LINES+=("PHP extensions missing:$ext_missing")
    fi

    local apache_state="MISSING" apache_display="${APACHE_VERSION:-missing}"
    if [ -n "${APACHE_BIN:-}" ] && [ -x "${APACHE_BIN}" ]; then
        apache_state="AVAILABLE"
    elif [ "$(runtime_service_manager)" = "xampp" ]; then
        apache_state="AVAILABLE"
        apache_display="XAMPP bundled"
    fi
    ui_row "Apache" "$apache_display" "$apache_state"
    PRE_LINES+=("Apache: $apache_display ($apache_state)")

    local handler="unknown"
    if [ "$(runtime_service_manager)" = "xampp" ]; then
        handler="xampp"
    elif printf '%s\n' "${APACHE_MODULES:-}" | grep -qi 'php'; then
        handler="mod_php"
    elif command -v php-fpm >/dev/null 2>&1 || compgen -G '/usr/sbin/php-fpm*' >/dev/null 2>&1; then
        handler="php-fpm"
    fi
    ui_row "Apache PHP handler" "$handler" "$([ "$handler" = "unknown" ] && echo WARNING || echo AVAILABLE)"
    PRE_LINES+=("Apache PHP handler: $handler")

    ui_row "MariaDB/MySQL" "${MARIADB_VERSION:-missing}" "$(preflight_db_server_state)"
    PRE_LINES+=("MariaDB client: ${MARIADB_VERSION:-missing}" "DB server: $(preflight_db_server_state)")

    local binary state
    for binary in ffmpeg ffprobe yt-dlp node composer; do
        if command -v "$binary" >/dev/null 2>&1; then
            state="AVAILABLE"
        else
            state="MISSING"
        fi
        ui_row "$binary" "$(command -v "$binary" 2>/dev/null || echo 'not found')" "$state"
        PRE_LINES+=("$binary: $state")
    done

    if [ -x "${MEEL_XAMPP_BIN:-/opt/lampp/lampp}" ]; then
        ui_row "XAMPP" "${MEEL_XAMPP_BIN:-/opt/lampp/lampp}" "AVAILABLE"
        PRE_LINES+=("XAMPP: available")
    else
        ui_row "XAMPP" "not detected" "MISSING"
        PRE_LINES+=("XAMPP: not detected")
    fi

    printf '\n'
    if preflight_existing_settings; then
        ui_row "Existing MEeL" "auth/settings.php found" "WARNING"
        PRE_LINES+=("Existing MEeL settings: found")
        if preflight_settings_customized; then
            ui_row "Existing settings" "differs from template" "WARNING"
            PRE_LINES+=("Existing settings: customized (differs from template)")
            log_warn "auth/settings.php berbeda dari template — konfigurasi kustom dapat ditimpa (backup .bak dibuat)"
        else
            ui_row "Existing settings" "matches template" "AVAILABLE"
            PRE_LINES+=("Existing settings: matches template")
        fi
        local hdd
        hdd=$(preflight_settings_value MEEL_HDD_BASE 2>/dev/null || true)
        [ -n "$hdd" ] && ui_row "Existing storage" "$hdd" "$([ -d "$hdd" ] && echo AVAILABLE || echo WARNING)"
        PRE_LINES+=("Existing storage: ${hdd:-unknown}")
    else
        ui_row "Existing MEeL" "not detected" "AVAILABLE"
        PRE_LINES+=("Existing MEeL settings: none")
    fi

    local port
    for port in 80 443 3306; do
        if preflight_port_open "$port"; then
            ui_row "Port $port" "listening" "AVAILABLE"
            PRE_LINES+=("Port $port: listening")
        else
            ui_row "Port $port" "free" "WARNING"
            PRE_LINES+=("Port $port: free")
        fi
    done

    ui_note "Environment inspection completed."
    PRE_LINES+=("Inspection completed: $(date '+%Y-%m-%d %H:%M:%S')")
    install_log_write "environment-report.txt" "# MEeL environment report" "${PRE_LINES[@]}"
    return 0
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f preflight_port_open preflight_disk_free_gb preflight_ram_mb preflight_binary_state 2>/dev/null || true
    export -f preflight_ext_missing preflight_existing_settings preflight_settings_customized preflight_settings_value 2>/dev/null || true
    export -f preflight_db_server_state preflight_run 2>/dev/null || true
fi
