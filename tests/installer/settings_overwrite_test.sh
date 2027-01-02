#!/usr/bin/env bash
# reference build: MEeL-C₈H₁₁NO₂ [cc9c13b497f8924b]
# shellcheck disable=SC2034
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/ui.sh
source "$ROOT/lib/install/ui.sh"
# shellcheck source=../../lib/install/log.sh
source "$ROOT/lib/install/log.sh"
# shellcheck source=../../lib/install/preflight.sh
source "$ROOT/lib/install/preflight.sh"
# shellcheck source=../../lib/install/plan.sh
source "$ROOT/lib/install/plan.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
mkdir -p "$PROJECT_ROOT/auth"
export PROJECT_ROOT
UI_NO_COLOR=1
export UI_NO_COLOR
DRY_RUN=false
export DRY_RUN
MODE=quick
SKIP_APT=false
DB_HOST=127.0.0.1
DB_NAME=meel_settings_test
DB_USER=root
DB_PASS=""
VHOST_OVERRIDE=""
HDD_OVERRIDE=""
AI_MODE=none
APACHE_BIN=/usr/sbin/apache2
APACHE_VERSION=2.4.0
PHP_MODULES="mysqli pdo_mysql fileinfo mbstring intl gd zip xml curl"

plan_db_table_count() {
    printf '0\n'
}
runtime_service_manager() {
    printf 'systemd\n'
}
runtime_is_db_remote() {
    return 1
}
preflight_db_server_state() {
    printf 'AVAILABLE\n'
}
runtime_php_version_ok() {
    return 0
}

TEMPLATE="$PROJECT_ROOT/auth/settings.example.php"
SETTINGS="$PROJECT_ROOT/auth/settings.php"

printf '<?php\n// template\n' > "$TEMPLATE"
cp "$TEMPLATE" "$SETTINGS"
if preflight_settings_customized; then
    echo "identical template reported as customized" >&2
    exit 1
fi

printf '<?php\n// customized\n' > "$SETTINGS"
preflight_settings_customized || { echo "customized settings not detected" >&2; exit 1; }

plan_build
[ "${PLAN_RISK_SETTINGS:-false}" = "true" ] || { echo "settings overwrite not flagged as risk" >&2; exit 1; }
[ "${PLAN_RISK_SETTINGS_CUSTOM:-false}" = "true" ] || { echo "customized settings not flagged" >&2; exit 1; }
COMBINED=$(printf '%s\n' "${PLAN_LINES[@]}")
case "$COMBINED" in
    *"!"*"auth/settings.php berbeda dari template"*) ;;
    *) echo "plan lacks customized settings warning" >&2; exit 1 ;;
esac

if printf 'no\n' | plan_review_risks >/dev/null 2>&1; then
    echo "risk review accepted 'no'" >&2
    exit 1
fi
printf 'yes\n' | plan_review_risks >/dev/null
MEEL_NONINTERACTIVE_RISK_OK=true plan_review_risks >/dev/null
DRY_RUN=true plan_review_risks >/dev/null

DRY_RUN=false
cp "$TEMPLATE" "$SETTINGS"
plan_build
[ "${PLAN_RISK_SETTINGS_CUSTOM:-false}" = "false" ] || { echo "template copy flagged customized" >&2; exit 1; }
COMBINED=$(printf '%s\n' "${PLAN_LINES[@]}")
case "$COMBINED" in
    *"auth/settings.php berbeda dari template"*) echo "template copy has customized warning" >&2; exit 1 ;;
esac

printf '<?php\n// customized\n' > "$SETTINGS"
STEP=8
RESUME_FROM=1
plan_build
[ "${PLAN_RISK_SETTINGS_CUSTOM:-false}" = "false" ] || { echo "skipped config step flagged customized settings" >&2; exit 1; }
STEP=0
RESUME_FROM=8
plan_build
[ "${PLAN_RISK_SETTINGS_CUSTOM:-false}" = "false" ] || { echo "resumed past config flagged customized settings" >&2; exit 1; }
STEP=0
RESUME_FROM=1
rm -f "$SETTINGS"
plan_build
[ "${PLAN_RISK_SETTINGS:-false}" = "false" ] || { echo "fresh install flagged settings risk" >&2; exit 1; }
[ "${PLAN_RISK_SETTINGS_CUSTOM:-false}" = "false" ] || { echo "fresh install flagged customization" >&2; exit 1; }

mkdir -p "$TMP/logs"
INSTALL_LOG_DIR="$TMP/logs"
export INSTALL_LOG_DIR
OS_PRETTY="Test Linux"
PKG_MGR=apt
CAN_ELEVATE=false
PHP_VERSION=8.4.0
PHP_BIN="$(command -v php)"
APACHE_MODULES="rewrite php"
MARIADB_VERSION=10.4
WEB_USER="$(id -un)"
cp "$TEMPLATE" "$SETTINGS"
printf '<?php\n// custom warning check\n' > "$SETTINGS"
PRE_OUTPUT=$(preflight_run)
case "$PRE_OUTPUT" in
    *"differs from template"*"konfigurasi kustom dapat ditimpa"*) ;;
    *) echo "preflight lacks customized settings warning" >&2; exit 1 ;;
esac

echo "settings overwrite protection: OK"
