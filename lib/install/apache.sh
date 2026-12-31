#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034
apache_enable_rewrite() {
    [ "$(runtime_service_manager)" != "xampp" ] || { log_info "mod_rewrite provided by XAMPP stack"; return 0; }
    if [ "${HAS_A2ENMOD:-false}" = "true" ] && [ "${CAN_ELEVATE:-true}" = "true" ]; then
        if sudo_cmd "a2enmod rewrite" "Enable mod_rewrite"; then
            log_ok "mod_rewrite enabled"
        else
            log_warn "Failed to enable mod_rewrite via a2enmod"
        fi
    else
        log_warn "a2enmod not available or no sudo — enable mod_rewrite manually"
    fi
}
apache_enable_headers() {
    [ "$(runtime_service_manager)" != "xampp" ] || { log_info "mod_headers provided by XAMPP stack"; return 0; }
    if [ "${HAS_A2ENMOD:-false}" = "true" ] && [ "${CAN_ELEVATE:-true}" = "true" ]; then
        if sudo_cmd "a2enmod headers" "Enable mod_headers"; then
            log_ok "mod_headers enabled"
        else
            log_warn "Failed to enable mod_headers via a2enmod"
        fi
    else
        log_warn "a2enmod not available or no sudo — enable mod_headers manually"
    fi
}
apache_check_project_location() {
    local root="${PROJECT_ROOT:-$PWD}"
    local base
    for base in /var/www /opt/lampp/htdocs /srv/www /srv/http /usr/local/apache2/htdocs /Library/WebServer/Documents; do
        case "$root" in
            "$base"|"$base"/*) return 0 ;;
        esac
    done
    log_warn "Project root ($root) is not under a common web root."
    log_info "MEeL derives its base URL from its physical path minus DOCUMENT_ROOT."
    log_info "Place/clone it inside DocumentRoot (e.g. /var/www/html/MEeL) or use --vhost=DOMAIN."
    log_info "Do NOT symlink the project into the web root."
}
apache_configtest() {
    local bin="${APACHE_BIN:-}"
    [ -n "$bin" ] && [ -x "$bin" ] || {
        log_fail "Apache binary not found — cannot validate configuration"
        return 1
    }
    if "$bin" -t >/dev/null 2>&1; then
        log_ok "Apache configuration syntax valid"
        return 0
    fi
    log_fail "Apache configtest failed: $bin -t"
    return 1
}
apache_verify_modules() {
    if [ "$(runtime_service_manager)" = "xampp" ]; then
        log_info "Apache modules managed by XAMPP"
        return 0
    fi
    local modules="${APACHE_MODULES:-}"
    local missing=""
    printf '%s\n' "$modules" | grep -qi 'rewrite' || missing="mod_rewrite"
    printf '%s\n' "$modules" | grep -qi 'headers' || missing="$missing mod_headers"
    printf '%s\n' "$modules" | grep -qiE 'php|fpm|proxy_fcgi' || missing="$missing php-handler"
    if [ -n "$missing" ]; then
        if [ "${DRY_RUN:-false}" = "true" ]; then
            log_warn "Apache modules incomplete:$missing (dry-run: configuration unchanged)"
            return 0
        fi
        log_fail "Apache modules missing:$missing"
        return 1
    fi
    log_ok "Apache modules verified: rewrite, headers, PHP handler"
    return 0
}
apache_restart() {
    if runtime_service_restart apache; then
        return 0
    fi
    log_fail "Apache restart failed"
    return 1
}
apache_generate_vhost() {
    local domain="${VHOST_DOMAIN:-}"
    local project_root="${PROJECT_ROOT:-}"
    local php_fpm_socket="${PHP_FPM_SOCKET:-}"
    local php_fpm_port="${PHP_FPM_PORT:-9000}"
    [ -z "$domain" ] || [ -z "$project_root" ] && return 1
    local use_fpm=true
    if printf '%s\n' "${APACHE_MODULES:-}" | grep -qiE 'php[0-9.]*_module'; then
        use_fpm=false
    fi
    if declare -F runtime_service_manager >/dev/null 2>&1 && [ "$(runtime_service_manager)" = "xampp" ]; then
        use_fpm=false
    fi
    local fpm_config="" php_block=""
    if [ "$use_fpm" = "true" ]; then
        if [ -n "$php_fpm_socket" ] && [ -S "$php_fpm_socket" ]; then
            fpm_config="ProxyPassMatch ^/(.*\.php(/.*)?)$ unix:$php_fpm_socket|fcgi://localhost$project_root/"
        elif [ -n "$php_fpm_port" ]; then
            fpm_config="ProxyPassMatch ^/(.*\.php(/.*)?)$ fcgi://127.0.0.1:$php_fpm_port$project_root/"
        else
            fpm_config="ProxyPassMatch ^/(.*\.php(/.*)?)$ fcgi://127.0.0.1:9000$project_root/"
        fi
        php_block="    ${fpm_config}"$'\n'
    fi
    cat <<VHOSTEOF
<VirtualHost *:80>
    ServerName ${domain}
    UseCanonicalName On
    DocumentRoot ${project_root}
${php_block}    <Directory ${project_root}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    # Deny access to sensitive directories
    <Directory ${project_root}/vendor>
        Require all denied
    </Directory>
    <Directory ${project_root}/node_modules>
        Require all denied
    </Directory>
    <Directory ${project_root}/tools>
        Require all denied
    </Directory>
    <Directory ${project_root}/storage>
        Require all denied
    </Directory>
    <Directory ${project_root}/assets/dict>
        Require all denied
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/meel-error.log
    CustomLog \${APACHE_LOG_DIR}/meel-access.log combined
</VirtualHost>
VHOSTEOF
}
apache_create_vhost() {
    local domain="${VHOST_DOMAIN:-}"
    local vhost_file="${APACHE_VHOST_DIR:-/etc/apache2/sites-available}/meel.conf"
    [ -z "$domain" ] && return 1
    log_step "Creating VirtualHost for ${domain}"
    local vhost_config
    vhost_config=$(apache_generate_vhost "$domain")
    if [ "${CAN_ELEVATE:-true}" = "true" ]; then
        if [ -f "$vhost_file" ]; then
            if ! $SUDO cp -p "$vhost_file" "${vhost_file}.bak"; then
                log_fail "Gagal mencadangkan VirtualHost lama: ${vhost_file}.bak"
                return 1
            fi
            log_info "VirtualHost lama dicadangkan ke ${vhost_file}.bak"
        fi
        if ! printf '%s\n' "$vhost_config" | $SUDO tee "$vhost_file" >/dev/null; then
            log_fail "Gagal menulis VirtualHost ke $vhost_file"
            return 1
        fi
        log_ok "VirtualHost written to $vhost_file"

        if [ "${HAS_A2ENSITE:-false}" = "true" ]; then
            $SUDO a2ensite meel >/dev/null 2>&1 || true
            log_ok "Site enabled"
        fi
    else
        log_warn "Cannot write VirtualHost (no sudo) — manual config needed:"
        echo ""
        printf '%s\n' "$vhost_config"
        echo ""
        log_info "Save to: $vhost_file"
        log_info "Then: a2ensite meel && systemctl restart apache2"
        return 1
    fi
}
apache_check_xsendfile() {
    if [ "${USE_XSENDFILE:-false}" != "true" ]; then
        return 0
    fi
    log_step "Checking mod_xsendfile configuration"
    local project_root="${PROJECT_ROOT:-$PWD}"
    local mod_out
    mod_out=$(apache_get_modules 2>/dev/null || true)

    if echo "$mod_out" | grep -qi xsendfile; then
        log_ok "mod_xsendfile module loaded"
    else
        log_warn "mod_xsendfile NOT loaded — streaming will use PHP fallback"
        log_info "To enable: compile mod_xsendfile and add to Apache config"
    fi

    local hdd_base="${HDD_BASE:-}"
    if [ -n "$hdd_base" ]; then
        log_info "Required XSendFilePath directives for Apache config:"
        log_info "  XSendFilePath \"${hdd_base}\""
        log_info "  XSendFilePath \"${project_root}\""
        log_info "  XSendFilePath \"/dev/shm/meel\"  # transcode output"
    fi
}

apache_get_modules() {
    local bin
    for bin in "/opt/lampp/bin/apachectl" "/opt/lampp/bin/httpd" "apache2ctl" "apachectl" "httpd"; do
        if [ -x "$bin" ]; then
            "$bin" -M 2>/dev/null && return 0
        fi
    done
    return 1
}
apache_verify_pwa() {
    local url="${1:-http://localhost/}"
    local probe_url="${url%/}/sw.js"
    log_step "Verifying Apache + mod_rewrite (PWA)"
    local htaccess_file="${PROJECT_ROOT:-}/.htaccess"
    if [ -f "$htaccess_file" ]; then
        if grep -q "RewriteEngine On" "$htaccess_file" && grep -q "sw.js.php" "$htaccess_file"; then
            log_ok ".htaccess has PWA rewrite rules"
        else
            log_warn ".htaccess missing PWA rewrite rules"
        fi
    fi
    if [ -n "$url" ] && command -v curl >/dev/null 2>&1; then
        local response
        response=$(curl -sS -w '\nHTTP:%{http_code}\nCT:%{content_type}' --max-time 5 "$probe_url" 2>/dev/null || true)
        local http_code
        http_code=$(printf '%s\n' "$response" | grep '^HTTP:' | cut -d: -f2 || true)
        local content_type
        content_type=$(printf '%s\n' "$response" | grep '^CT:' | cut -d: -f2 || true)

        if [ "$http_code" = "200" ] && echo "$content_type" | grep -qi javascript; then
            log_ok "PWA rewrite working: $probe_url → HTTP 200 (JavaScript)"
        elif [ -n "$http_code" ]; then
            log_warn "PWA probe: $probe_url → HTTP $http_code (Content-Type: $content_type)"
        fi
    fi
}
apache_default_probe_url() {
    local root="${PROJECT_ROOT:-$PWD}" base rel
    for base in /var/www/html /opt/lampp/htdocs /srv/www/htdocs /srv/http /var/www /usr/local/apache2/htdocs; do
        case "$root" in
            "$base") echo "http://localhost/"; return 0 ;;
            "$base"/*)
                rel="${root#"$base"/}"
                echo "http://localhost/${rel}/"
                return 0
                ;;
        esac
    done
    echo "http://localhost/"
}
apache_run() {
    local vhost_domain="${VHOST_OVERRIDE:-}"
    local enable_rewrite="${ENABLE_REWRITE:-true}"
    local changed=false
    log_step "Configuring Apache"
    if runtime_services_skipped; then
        log_warn "MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true — Apache configuration, reload, and HTTP probe skipped"
        return 0
    fi
    apache_verify_modules || return 1
    if [ "$enable_rewrite" = "true" ]; then
        if [ "${ASSUME_YES:-false}" = "true" ] || confirm "Enable mod_rewrite and restart Apache?" Y; then
            apache_enable_rewrite || return 1
            apache_enable_headers || return 1
            changed=true
        fi
    fi
    if [ -z "$vhost_domain" ]; then
        apache_check_project_location
    fi
    if [ -n "$vhost_domain" ]; then
        apache_create_vhost "$vhost_domain" || return 1
        changed=true
        log_info "Add to /etc/hosts: 127.0.0.1 $vhost_domain"
    else
        log_info "VirtualHost skipped — access via DocumentRoot/subfolder (e.g., http://host/MEeL)"
    fi
    if [ "${USE_XSENDFILE:-false}" = "true" ]; then
        apache_check_xsendfile || return 1
    fi
    if [ "$changed" = "true" ]; then
        apache_configtest || return 1
        apache_restart || return 1
    elif [ "${DRY_RUN:-false}" != "true" ] && ! runtime_service_status apache; then
        runtime_service_start apache || return 1
    fi
    if [ "${DRY_RUN:-false}" != "true" ] && ! runtime_http_probe; then
        log_fail "Apache HTTP probe failed"
        return 1
    fi
    apache_verify_pwa "${VERIFY_URL:-$(apache_default_probe_url)}"
    return 0
}
if [ -n "${BASH_VERSION:-}" ]; then
    export -f apache_default_probe_url apache_enable_rewrite apache_enable_headers apache_configtest apache_verify_modules apache_check_project_location apache_restart apache_generate_vhost 2>/dev/null || true
    export -f apache_create_vhost apache_check_xsendfile apache_get_modules 2>/dev/null || true
    export -f apache_verify_pwa apache_run 2>/dev/null || true
fi