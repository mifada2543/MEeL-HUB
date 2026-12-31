#!/usr/bin/env bash
# shellcheck disable=SC2034
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/detect.sh
source "$ROOT/lib/install/detect.sh"
# shellcheck source=../../lib/install/runtime.sh
source "$ROOT/lib/install/runtime.sh"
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
mkdir -p "$PROJECT_ROOT"
export PROJECT_ROOT
DRY_RUN=false
export DRY_RUN
MODE=quick
SKIP_APT=false
DB_NAME=meel_plan_test
DB_HOST=127.0.0.1
DB_USER=root
DB_PASS=""

plan_db_table_count() {
    printf '0\n'
}
runtime_service_manager() {
    printf 'systemd\n'
}
runtime_is_db_remote() {
    return 1
}

APACHE_BIN=/usr/sbin/apache2
APACHE_VERSION=2.4.0
PHP_MODULES="mysqli pdo_mysql fileinfo mbstring intl gd zip xml curl"
export PHP_MODULES

plan_build
[ "${#PLAN_LINES[@]}" -ge 5 ] || { echo "plan has too few entries" >&2; exit 1; }

COMBINED=$(printf '%s\n' "${PLAN_LINES[@]}")
case "$COMBINED" in
    *"Buat database"*) ;;
    *) echo "fresh plan lacks database creation" >&2; exit 1 ;;
esac
case "$COMBINED" in
    *"migrasi core"*) ;;
    *) echo "plan lacks core migration" >&2; exit 1 ;;
esac
case "$COMBINED" in
    *"hapus"*) echo "plan mentions deletion" >&2; exit 1 ;;
    *) ;;
esac

DB_NAME=meel_plan_existing
plan_db_table_count() {
    printf '12\n'
}
plan_build
[ "${PLAN_RISK_DB:-false}" = "true" ] || { echo "existing database not flagged" >&2; exit 1; }

mkdir -p "$PROJECT_ROOT/auth"
printf '<?php\n' > "$PROJECT_ROOT/auth/settings.php"
plan_build
[ "${PLAN_RISK_SETTINGS:-false}" = "true" ] || { echo "existing settings not flagged" >&2; exit 1; }

mkdir -p "$TMP/vhost"
printf '<VirtualHost *:80>\n</VirtualHost>\n' > "$TMP/vhost/meel.conf"
APACHE_VHOST_DIR="$TMP/vhost"
VHOST_OVERRIDE="meel.example.test"
plan_build
[ "${PLAN_RISK_VHOST:-false}" = "true" ] || { echo "existing meel.conf not flagged" >&2; exit 1; }
VHOST_OVERRIDE=""
PLAN_RISK_VHOST=false

install_log_init >/dev/null
plan_write
[ -f "$PROJECT_ROOT/logs/installation/installation-plan.txt" ] || {
    echo "plan report not written" >&2
    exit 1
}

echo "installation plan: OK"
