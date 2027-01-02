#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

plan_add() {
    local marker="$1"
    local text="$2"
    PLAN_LINES+=("$marker|$text")
}

plan_db_table_count() {
    local host="${DB_HOST:-localhost}" user="${DB_USER:-root}" pass="${DB_PASS:-}" db="${DB_NAME:-MEeL}"
    local mysql_bin="${MYSQL_BIN:-}"
    [ -n "$mysql_bin" ] && [ -x "$mysql_bin" ] || mysql_bin="$(command -v mysql 2>/dev/null || true)"
    [ -n "$mysql_bin" ] || { printf '0\n'; return 0; }
    local mysql_cmd=("$mysql_bin" -h "$host" -u "$user")
    MYSQL_PWD="$pass" "${mysql_cmd[@]}" -N -B -e \
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db';" 2>/dev/null || printf '0\n'
}

plan_build() {
    PLAN_LINES=()
    PLAN_RISK_DB=false
    PLAN_RISK_SETTINGS=false
    PLAN_RISK_SETTINGS_CUSTOM=false
    PLAN_RISK_VHOST=false

    local ext_missing
    ext_missing=$(preflight_ext_missing)
    if [ -n "$ext_missing" ]; then
        if [ "${SKIP_APT:-false}" = "true" ]; then
            plan_add "!" "Ekstensi PHP belum lengkap dan --skip-apt aktif:$ext_missing"
        else
            plan_add "+" "Pasang ekstensi PHP yang hilang:$ext_missing"
        fi
    else
        plan_add "=" "Ekstensi PHP wajib sudah lengkap"
    fi
    if [ "$(runtime_service_manager)" = "xampp" ]; then
        plan_add "=" "Memakai stack XAMPP yang terdeteksi (tanpa Apache sistem kedua)"
    elif [ -n "${APACHE_BIN:-}" ] && [ -x "${APACHE_BIN}" ]; then
        plan_add "=" "Apache ${APACHE_VERSION:-unknown} sudah terpasang"
    else
        plan_add "+" "Pasang Apache dan modul PHP"
    fi

    local db_state
    db_state=$(preflight_db_server_state)
    if runtime_is_db_remote "${DB_HOST:-localhost}"; then
        plan_add "=" "Database remote: ${DB_HOST} (tanpa start MariaDB lokal)"
    elif [ "$db_state" = "AVAILABLE" ]; then
        plan_add "=" "MariaDB lokal sudah aktif"
    else
        plan_add "+" "Nyalakan MariaDB lokal lalu tunggu sampai siap"
    fi

    local tables
    tables=$(plan_db_table_count)
    if [ "${tables:-0}" -gt 0 ]; then
        plan_add "!" "Database '${DB_NAME:-MEeL}' sudah berisi $tables tabel — migrasi idempotent, tanpa hapus data"
        PLAN_RISK_DB=true
    else
        plan_add "+" "Buat database '${DB_NAME:-MEeL}' lalu impor skema"
    fi
    plan_add "+" "Buat akun admin (password tidak ditampilkan dan tidak dicatat)"
    plan_add "+" "Jalankan migrasi core"

    local storage_path="${HDD_OVERRIDE:-}"
    if [ -z "$storage_path" ]; then
        storage_path=$(preflight_settings_value MEEL_HDD_BASE 2>/dev/null || true)
    fi
    if [ -n "$storage_path" ]; then
        plan_add "=" "Storage media: $storage_path"
    else
        plan_add "+" "Siapkan storage media bawaan proyek"
    fi
    plan_add "+" "Buat folder upload dan data_drive sebagai folder nyata (tanpa symlink)"
    plan_add "~" "Set permission hanya di folder runtime (tidak di luar target)"

    local config_will_run=false
    if { [ "${STEP:-0}" -eq 0 ] || [ "${STEP:-0}" -eq 3 ]; } && [ "${RESUME_FROM:-1}" -le 3 ]; then
        config_will_run=true
    fi
    if [ "$config_will_run" = "true" ]; then
        if preflight_existing_settings; then
            PLAN_RISK_SETTINGS=true
            if preflight_settings_customized; then
                plan_add "!" "auth/settings.php berbeda dari template — konfigurasi kustom dapat ditimpa (backup .bak dibuat)"
                PLAN_RISK_SETTINGS_CUSTOM=true
            else
                plan_add "~" "Tulis ulang auth/settings.php (backup .bak dibuat lebih dulu)"
            fi
        else
            plan_add "+" "Buat auth/settings.php dari template"
        fi
    fi
    if [ -n "${VHOST_OVERRIDE:-}" ] && [ -f "${APACHE_VHOST_DIR:-/nonexistent}/meel.conf" ]; then
        plan_add "!" "VirtualHost ${VHOST_OVERRIDE} sudah ada — file lama dicadangkan .bak lalu ditimpa hanya setelah persetujuan"
        PLAN_RISK_VHOST=true
    elif [ -n "${VHOST_OVERRIDE:-}" ]; then
        plan_add "+" "Buat VirtualHost ${VHOST_OVERRIDE}"
    fi

    if [ "${AI_MODE:-none}" = "auto" ]; then
        plan_add "+" "Deteksi perangkat lalu pasang llama-server (Vulkan bila lolos uji, selain itu CPU)"
    elif [ "${AI_MODE:-none}" != "none" ]; then
        plan_add "+" "Unduh llama-server (${AI_MODE}) untuk pencarian semantik"
    fi
    if [ -d "${PROJECT_ROOT:-.}/arcade" ]; then
        plan_add "~" "Migrasi Arcade (opsional, ditanyakan saat eksekusi)"
    fi
    plan_add "+" "Verifikasi deployment (check_deploy + probe HTTP)"
}

plan_render() {
    ui_box "INSTALLATION PLAN" "The following changes will be performed"
    local line marker text
    for line in "${PLAN_LINES[@]}"; do
        marker="${line%%|*}"
        text="${line#*|}"
        ui_plan_line "$marker" "$text"
    done
    printf '\n'
    ui_note "Tidak ada penghapusan database, VirtualHost, atau data media."
    ui_note "Mode: ${MODE:-quick}${DRY_RUN:+$([ "${DRY_RUN:-false}" = "true" ] && echo ' (dry-run)')}"
}

plan_write() {
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    local lines=("# MEeL installation plan" "# mode: ${MODE:-quick}" "# created: $(date '+%Y-%m-%d %H:%M:%S')" "")
    local line marker text
    for line in "${PLAN_LINES[@]}"; do
        marker="${line%%|*}"
        text="${line#*|}"
        lines+=("[$marker] $text")
    done
    install_log_write "installation-plan.txt" "${lines[@]}"
}

plan_confirm() {
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_info "DRY-RUN — plan ditampilkan, tidak ada perubahan sistem"
        return 0
    fi
    if [ "${ASSUME_YES:-false}" = "true" ]; then
        log_info "Plan disetujui (--yes)"
        return 0
    fi
    local reply
    while true; do
        printf '  Proceed with installation? [Y] Continue  [N] Cancel  [D] Details: '
        read -r reply || reply="N"
        case "${reply:-Y}" in
            Y|y|"") return 0 ;;
            N|n) return 1 ;;
            D|d) plan_render ;;
            *) ui_note "Pilih Y, N, atau D." ;;
        esac
    done
}

plan_require_consent() {
    local title="$1"
    shift
    ui_box "$title"
    local line
    for line in "$@"; do
        printf '  %s\n' "$line"
    done
    if [ "${MEEL_NONINTERACTIVE_RISK_OK:-false}" = "true" ]; then
        log_warn "Persetujuan risiko diterima lewat MEEL_NONINTERACTIVE_RISK_OK"
        return 0
    fi
    local reply
    printf '  Ketik "yes" untuk melanjutkan: '
    read -r reply || reply=""
    [ "$reply" = "yes" ]
}

plan_review_risks() {
    if [ "${PLAN_RISK_DB:-false}" = "true" ]; then
        ui_note "Database sudah berisi data: migrasi idempotent, tanpa penghapusan."
    fi
    if [ "${PLAN_RISK_SETTINGS_CUSTOM:-false}" = "true" ]; then
        if [ "${DRY_RUN:-false}" = "true" ]; then
            ui_note "DRY-RUN: auth/settings.php berbeda dari template; tidak ada file yang diubah."
        else
            plan_require_consent "AUTH/SETTINGS.PHP SUDAH DIKONFIGURASI" \
                "auth/settings.php berbeda dari auth/settings.example.php." \
                "Menjalankan ulang installer dapat menimpa nilai yang sudah Anda sesuaikan." \
                "Salinan lama dibuat ke auth/settings.php.bak (0600) sebelum ditimpa." || return 1
        fi
    elif [ "${PLAN_RISK_SETTINGS:-false}" = "true" ]; then
        ui_note "auth/settings.php ditulis ulang dengan backup .bak."
    fi
    if [ "${PLAN_RISK_VHOST:-false}" = "true" ]; then
        plan_require_consent "VIRTUALHOST SUDAH ADA" \
            "VirtualHost ${VHOST_OVERRIDE:-} sudah ada." \
            "Installer akan menimpa file konfigurasi MEeL untuk domain itu." \
            "VirtualHost lain tidak disentuh." || return 1
    fi
    return 0
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f plan_add plan_db_table_count plan_build plan_render plan_write plan_confirm 2>/dev/null || true
    export -f plan_require_consent plan_review_risks 2>/dev/null || true
fi
