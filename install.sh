#!/usr/bin/env bash
# shellcheck shell=bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$SCRIPT_DIR"
export PROJECT_ROOT
source "$SCRIPT_DIR/lib/install/common.sh"
source "$SCRIPT_DIR/lib/install/detect.sh"
source "$SCRIPT_DIR/lib/install/runtime.sh"
source "$SCRIPT_DIR/lib/install/ui.sh"
source "$SCRIPT_DIR/lib/install/log.sh"
source "$SCRIPT_DIR/lib/install/ai.sh"
source "$SCRIPT_DIR/lib/install/preflight.sh"
source "$SCRIPT_DIR/lib/install/plan.sh"
source "$SCRIPT_DIR/lib/install/state.sh"
source "$SCRIPT_DIR/lib/install/database.sh"
parse_args() {
    MODE="quick"
    MODE_SET=false
    RESUME=false
    UI_NO_COLOR=0
    ASSUME_YES=false
    QUICK_DEFAULTS=false
    SKIP_APT=false
    SKIP_YTDLP=false
    DRY_RUN=false
    VERBOSE=false
    STEP=0
    RESUME_FROM=1
    HDD_OVERRIDE=""
    XSENDFILE_OVERRIDE=""
    ENV_OVERRIDE=""
    TRUST_PROXY_OVERRIDE=""
    VHOST_OVERRIDE=""
    WEB_USER_OVERRIDE=""
    DB_HOST_OVERRIDE=""
    DB_NAME_OVERRIDE=""
    DB_USER_OVERRIDE=""
    DB_PASS_OVERRIDE=""
    ADMIN_USER_OVERRIDE=""
    ADMIN_PASS_OVERRIDE=""
    CREATE_APP_USER_OVERRIDE=""
    ENABLE_REWRITE_OVERRIDE=""
    VERIFY_URL_OVERRIDE=""
    VERIFY_HDD_OVERRIDE=""
    VERIFY_NO_COLOR_OVERRIDE=""
    USE_SYSTEM_FFMPEG=false
    FFMPEG_PATH=""
    FFPROBE_PATH=""
    AI_MODE="none"
    AI_MODE_SET=false
    AI_RESOLVED_MODE=""
    AI_DEVICE=""
    AI_DOWNLOAD_BASE="${AI_DOWNLOAD_BASE:-https://github.com/ggml-org/llama.cpp/releases/download/b12774}"
    while [ $# -gt 0 ]; do
        case "$1" in
            --yes|-y) ASSUME_YES=true ;;
            --quick) MODE="quick"; MODE_SET=true ;;
            --advanced) MODE="advanced"; MODE_SET=true ;;
            --mode=*) MODE="${1#--mode=}"; MODE_SET=true ;;
            --resume) RESUME=true ;;
            --no-color) UI_NO_COLOR=1 ;;
            --skip-apt) SKIP_APT=true ;;
            --skip-ytdlp) SKIP_YTDLP=true ;;
            --dry-run) DRY_RUN=true; VERBOSE=true ;;
            --verbose|-v) VERBOSE=true ;;
            --step=*) STEP="${1#--step=}" ;;
            --resume-from=*) RESUME_FROM="${1#--resume-from=}" ;;
            --hdd=*) HDD_OVERRIDE="${1#--hdd=}" ;;
            --xsendfile) XSENDFILE_OVERRIDE=1 ;;
            --no-xsendfile) XSENDFILE_OVERRIDE=0 ;;
            --env=*) ENV_OVERRIDE="${1#--env=}" ;;
            --trust-proxy) TRUST_PROXY_OVERRIDE=1 ;;
            --no-trust-proxy) TRUST_PROXY_OVERRIDE=0 ;;
            --vhost=*) VHOST_OVERRIDE="${1#--vhost=}" ;;
            --web-user=*) WEB_USER_OVERRIDE="${1#--web-user=}" ;;
            --db-host=*) DB_HOST_OVERRIDE="${1#--db-host=}" ;;
            --db-name=*) DB_NAME_OVERRIDE="${1#--db-name=}" ;;
            --db-user=*) DB_USER_OVERRIDE="${1#--db-user=}" ;;
            --db-pass=*) DB_PASS_OVERRIDE="${1#--db-pass=}" ;;
            --admin-user=*) ADMIN_USER_OVERRIDE="${1#--admin-user=}" ;;
            --admin-pass=*) ADMIN_PASS_OVERRIDE="${1#--admin-pass=}" ;;
            --create-app-user) CREATE_APP_USER_OVERRIDE=1 ;;
            --no-create-app-user) CREATE_APP_USER_OVERRIDE=0 ;;
            --enable-rewrite) ENABLE_REWRITE_OVERRIDE=1 ;;
            --disable-rewrite) ENABLE_REWRITE_OVERRIDE=0 ;;
            --verify-url=*) VERIFY_URL_OVERRIDE="${1#--verify-url=}" ;;
            --verify-hdd=*) VERIFY_HDD_OVERRIDE="${1#--verify-hdd=}" ;;
            --verify-no-color) VERIFY_NO_COLOR_OVERRIDE=true ;;
            --use-system-ffmpeg) USE_SYSTEM_FFMPEG=true ;;
            --ffmpeg=*) FFMPEG_PATH="${1#--ffmpeg=}" ;;
            --ffprobe=*) FFPROBE_PATH="${1#--ffprobe=}" ;;
            --with-ai=*) AI_MODE="${1#--with-ai=}"; AI_MODE_SET=true ;;
            --ai-base=*) AI_DOWNLOAD_BASE="${1#--ai-base=}" ;;
            --help|-h)
                show_help
                exit 0
                ;;
            *)
                log_die "Unknown argument: $1 (see --help)"
                ;;
        esac
        shift
    done
    case "$MODE" in
        quick|advanced) ;;
        *) log_die "--mode must be quick or advanced (got: $MODE)" ;;
    esac
    export MODE MODE_SET RESUME UI_NO_COLOR
    export ASSUME_YES QUICK_DEFAULTS SKIP_APT SKIP_YTDLP DRY_RUN VERBOSE STEP RESUME_FROM
    export HDD_OVERRIDE XSENDFILE_OVERRIDE ENV_OVERRIDE TRUST_PROXY_OVERRIDE
    export VHOST_OVERRIDE WEB_USER_OVERRIDE DB_HOST_OVERRIDE DB_NAME_OVERRIDE
    export DB_USER_OVERRIDE DB_PASS_OVERRIDE ADMIN_USER_OVERRIDE ADMIN_PASS_OVERRIDE
    export CREATE_APP_USER_OVERRIDE ENABLE_REWRITE_OVERRIDE
    export VERIFY_URL_OVERRIDE VERIFY_HDD_OVERRIDE VERIFY_NO_COLOR_OVERRIDE
    export USE_SYSTEM_FFMPEG FFMPEG_PATH FFPROBE_PATH
    export AI_MODE AI_MODE_SET AI_RESOLVED_MODE AI_DEVICE AI_DOWNLOAD_BASE
}
show_help() {
    cat <<'HELP'
MEeL Installer — Modular, idempotent, testable

Usage: ./install.sh [OPTIONS]

Options:
  --quick                      Beginner mode with safe defaults (default)
  --advanced                   Show technical options before install
  --mode=quick|advanced        Select install mode explicitly
  --resume                     Continue from the last successful stage
  --no-color                   Plain output without ANSI colors
  --yes, -y                    Non-interactive, accept plan and defaults
  --skip-apt                   Skip system package installation
  --skip-ytdlp                 Skip automatic yt-dlp download
  --dry-run                    Print actions without executing (implies --verbose)
  --verbose, -v                Verbose output (show commands before execution)
  --step=N                     Run only step N (1=deps, 2=db, 3=config, 4=storage,
                               5=apache, 6=hardening, 7=migrate, 8=verify)
  --resume-from=N              Resume from step N (skip completed steps)
  --hdd=PATH                   Override MEEL_HDD_BASE (storage location)
  --xsendfile                  Enable MEEL_USE_XSENDFILE (requires mod_xsendfile)
  --no-xsendfile               Disable MEEL_USE_XSENDFILE
  --env=production|development Set MEEL_ENV
  --trust-proxy                Enable MEEL_TRUST_PROXY_HEADERS
  --no-trust-proxy             Disable MEEL_TRUST_PROXY_HEADERS
  --vhost=DOMAIN               Create VirtualHost for DOMAIN
  --web-user=USER              Override detected web server user
  --db-host=HOST               Database host (default: localhost)
  --db-name=NAME               Database name (default: MEeL)
  --db-user=USER               Database user (default: root)
  --db-pass=PASS               Database password (default: empty)
  --admin-user=USER            Admin username (required in --yes mode)
  --admin-pass=PASS            Admin password (required in --yes mode)
  --create-app-user            Create dedicated DB user (default: yes if root)
  --no-create-app-user         Skip dedicated DB user creation
  --enable-rewrite             Enable mod_rewrite (default: yes)
  --disable-rewrite            Disable mod_rewrite
  --verify-url=URL             URL for deployment verification (default: auto)
  --verify-hdd=PATH            Override HDD for verification
  --verify-no-color            Disable colors in verification output
  --use-system-ffmpeg          Use system ffmpeg/ffprobe (explicit opt-in, skips bundled)
  --ffmpeg=PATH                Custom ffmpeg binary path
  --ffprobe=PATH               Custom ffprobe binary path
  --with-ai=auto|cpu|vulkan|none  AI semantic search backend (default: none)
  --ai-base=URL                Override AI download base URL (default: GitHub b12774)
  --help, -h                   Show this help

Steps:
  1. deps       — System dependencies (PHP, extensions, MariaDB, optional tools)
  2. database   — Database setup, schema import, admin user creation
  3. config     — auth/settings.php & auth/config.php configuration
  4. storage    — Storage directories, permissions, .htaccess (no symlinks)
  5. apache     — mod_rewrite, VirtualHost, mod_xsendfile hints
  6. hardening  — Security hardening (.htaccess deny for sensitive dirs)
  7. migrate    — Core + Arcade database migrations
  8. verify     — Deployment health check (tools/check_deploy.php)

Examples:
  ./install.sh                           # Interactive
  ./install.sh --yes                     # Non-interactive with defaults
  ./install.sh --yes --hdd=/mnt/media    # Non-interactive with custom storage
  ./install.sh --step=3                  # Run only config step
  ./install.sh --resume-from=4           # Resume from storage step
  ./install.sh --dry-run --yes           # Preview what would be done

HELP
}
run_step() {
    local step_num="$1"
    local step_name="$2"
    local module_func="$3"
    if [ "$STEP" -gt 0 ] && [ "$STEP" -ne "$step_num" ]; then
        log_info "Skipping step $step_num: $step_name (--step=$STEP)"
        return 0
    fi
    if [ "$step_num" -lt "$RESUME_FROM" ]; then
        log_info "Skipping step $step_num: $step_name (--resume-from=$RESUME_FROM)"
        return 0
    fi
    ui_stage "$step_num" "8" "$step_name" "RUNNING"
    log_step "$step_num/8 — $step_name"
    local started module_file
    started=$(date +%s)
    module_file="$SCRIPT_DIR/lib/install/${module_func%%_*}.sh"
    if [ -f "$module_file" ]; then
        # shellcheck source=/dev/null
        source "$module_file"
    else
        log_fail "Module file not found: $module_file"
        return 1
    fi
    if ! declare -f "$module_func" >/dev/null; then
        log_fail "Function $module_func not found after sourcing $module_file"
        return 1
    fi
    if [ "${VERBOSE:-false}" = "true" ]; then
        log_verbose "Calling $module_func..."
    fi

    if $module_func; then
        log_ok "Step $step_num ($step_name) completed"
        ui_stage "$step_num" "8" "$step_name" "DONE" "$(( $(date +%s) - started ))s"
        state_mark_done "$step_num" "$step_name"
        return 0
    else
        local rc=$?
        log_fail "Step $step_num ($step_name) failed with exit code $rc"
        ui_stage "$step_num" "8" "$step_name" "FAILED" "$(( $(date +%s) - started ))s"
        state_mark_failed "$step_num" "$step_name" "exit code $rc"
        return 1
    fi
}
print_completion() {
    local url="${VERIFY_URL:-}"
    if [ -z "$url" ] && [ -n "${PHP_BIN:-}" ] && [ -x "${PHP_BIN}" ]; then
        url=$("$PHP_BIN" -r '
            $helpers = getcwd() . "/modules/core/helpers.php";
            if (!is_file($helpers)) { exit(1); }
            require_once $helpers;
            echo function_exists("meel_base_url_path") ? meel_base_url_path() : "";
        ' 2>/dev/null || true)
        [ -n "$url" ] && url="http://localhost$url"
    fi
    [ -n "$url" ] || url="http://localhost/"
    ui_box "MEeL INSTALLATION COMPLETE" "Terima kasih sudah mencoba MEeL"
    ui_kv "Status" "SUCCESS"
    ui_kv "Mode" "${MODE:-quick}"
    ui_kv "PHP" "${PHP_VERSION:-ready}"
    ui_kv "Database" "${DB_NAME:-MEeL}@${DB_HOST:-localhost}"
    ui_kv "Storage" "${HDD_BASE:-tidak diketahui}"
    ui_kv "Akses MEeL" "$url"
    ui_kv "Log instalasi" "${INSTALL_LOG_FILE:-tidak tersedia}"
    printf '\n'
    ui_note "Warning non-fatal ada di ringkasan verifikasi di atas."
    ui_note "Untuk melanjutkan setelah gagal: ./install.sh --resume"
}

main() {
    parse_args "$@"

    install_log_init
    install_log_attach

    print_banner

    detect_environment

    if [ "$USE_SYSTEM_FFMPEG" = "true" ]; then
        [ -z "$FFMPEG_PATH" ] && FFMPEG_PATH="$(command -v ffmpeg 2>/dev/null || true)"
        [ -z "$FFPROBE_PATH" ] && FFPROBE_PATH="$(command -v ffprobe 2>/dev/null || true)"
        if [ -z "$FFMPEG_PATH" ] || [ -z "$FFPROBE_PATH" ]; then
            log_die "--use-system-ffmpeg requires ffmpeg and ffprobe in PATH"
        fi
        export FFMPEG_PATH FFPROBE_PATH
        export FFMPEG_ALLOW_SYSTEM=true
        log_info "Using system FFmpeg: $FFMPEG_PATH"
        log_info "Using system FFprobe: $FFPROBE_PATH"
    fi

    if [ -n "$WEB_USER_OVERRIDE" ]; then
        WEB_USER="$WEB_USER_OVERRIDE"
        log_verbose "Web user override: $WEB_USER"
    fi

    [ -n "$DB_HOST_OVERRIDE" ] && export DB_HOST="$DB_HOST_OVERRIDE"
    [ -n "$DB_NAME_OVERRIDE" ] && export DB_NAME="$DB_NAME_OVERRIDE"
    [ -n "$DB_USER_OVERRIDE" ] && export DB_USER="$DB_USER_OVERRIDE"
    [ -n "$DB_PASS_OVERRIDE" ] && export DB_PASS="$DB_PASS_OVERRIDE"
    [ -n "$ADMIN_USER_OVERRIDE" ] && export ADMIN_USER="$ADMIN_USER_OVERRIDE"
    [ -n "$ADMIN_PASS_OVERRIDE" ] && export ADMIN_PASS="$ADMIN_PASS_OVERRIDE"
    if [ -n "$CREATE_APP_USER_OVERRIDE" ]; then
        if [ "$CREATE_APP_USER_OVERRIDE" = "1" ]; then
            CREATE_APP_USER=true
        else
            CREATE_APP_USER=false
        fi
        export CREATE_APP_USER
    fi
    if [ -n "$ENABLE_REWRITE_OVERRIDE" ]; then
        if [ "$ENABLE_REWRITE_OVERRIDE" = "1" ]; then
            ENABLE_REWRITE=true
        else
            ENABLE_REWRITE=false
        fi
        export ENABLE_REWRITE
    fi
    [ -n "$VERIFY_URL_OVERRIDE" ] && export VERIFY_URL="$VERIFY_URL_OVERRIDE"
    [ -n "$VERIFY_HDD_OVERRIDE" ] && export VERIFY_HDD_OVERRIDE="$VERIFY_HDD_OVERRIDE"
    [ -n "$VERIFY_NO_COLOR_OVERRIDE" ] && export VERIFY_NO_COLOR="$VERIFY_NO_COLOR_OVERRIDE"

    case "$AI_MODE" in
        auto|cpu|vulkan|none) ;;
        *) log_die "--with-ai must be auto, cpu, vulkan, or none (got: $AI_MODE)" ;;
    esac
    export AI_MODE AI_MODE_SET

    [ "$VERBOSE" = "true" ] && export VERBOSE=true
    [ "$DRY_RUN" = "true" ] && export DRY_RUN=true

    if [ "$MODE" = "advanced" ] && [ "$RESUME" != "true" ] \
        && { [ "$STEP" -eq 0 ] || [ "$STEP" -eq 2 ]; } && [ "$RESUME_FROM" -le 2 ]; then
        database_prompt_credentials || log_die "Kredensial database tidak lengkap"
    fi

    preflight_run

    if [ "$RESUME" = "true" ]; then
        local resume_step
        if ! resume_step=$(state_resume_step); then
            log_die "Tidak ada checkpoint instalasi. Jalankan ./install.sh tanpa --resume."
        fi
        RESUME_FROM="$resume_step"
        export RESUME_FROM
        log_info "Melanjutkan dari tahap $RESUME_FROM (checkpoint terakhir)"
        state_show_failure
    else
        plan_build
        plan_render
        if ! plan_confirm; then
            log_info "Instalasi dibatalkan oleh pengguna"
            exit 0
        fi
        plan_review_risks || log_die "Persetujuan risiko tidak diberikan"
        plan_write
        state_init
        if [ "$MODE" = "quick" ] && [ "${ASSUME_YES:-false}" != "true" ]; then
            QUICK_DEFAULTS=true
            export QUICK_DEFAULTS
            log_info "Quick mode: plan disetujui, langkah rutin memakai default aman; akun admin tetap ditanyakan"
        fi
    fi

    runtime_preflight

    run_step 1 "System Dependencies" "deps_run" || { state_show_failure; exit 1; }

    log_step "Phase 1 — Dependency Validation"
    runtime_validate_required || { state_show_failure; log_die "Required runtime dependencies are missing"; }

    runtime_bootstrap_services || { state_show_failure; log_die "Runtime service bootstrap failed"; }

    run_step 2 "Database Setup" "database_run" || { state_show_failure; exit 1; }
    run_step 3 "Application Config" "config_run" || { state_show_failure; exit 1; }
    log_verbose "DEBUG: HDD_BASE after config = ${HDD_BASE:-not set}"
    run_step 4 "Storage & Upload Dirs" "storage_run" || { state_show_failure; exit 1; }
    run_step 5 "Apache Configuration" "apache_run" || { state_show_failure; exit 1; }
    run_step 6 "Security Hardening" "hardening_run" || { state_show_failure; exit 1; }
    run_step 7 "Database Migrations" "migrate_run" || { state_show_failure; exit 1; }
    run_step 8 "Deployment Verification" "verify_run" || { state_show_failure; exit 1; }

    state_clear_failure
    print_completion
}

main "$@"