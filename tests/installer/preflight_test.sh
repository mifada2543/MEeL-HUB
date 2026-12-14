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

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
mkdir -p "$PROJECT_ROOT"
export PROJECT_ROOT
INSTALL_LOG_DIR="$TMP/logs"
export INSTALL_LOG_DIR
UI_NO_COLOR=1
export UI_NO_COLOR
DRY_RUN=false
export DRY_RUN

PHP_MODULES="mysqli pdo_mysql fileinfo mbstring gd zip xml curl"
export PHP_MODULES
RESULT=$(preflight_ext_missing)
[ "$RESULT" = "intl" ] || { echo "missing extension detection wrong: $RESULT" >&2; exit 1; }

PHP_MODULES="mysqli pdo_mysql fileinfo mbstring intl gd zip xml curl"
export PHP_MODULES
RESULT=$(preflight_ext_missing)
[ -z "$RESULT" ] || { echo "complete extensions reported missing: $RESULT" >&2; exit 1; }

if preflight_port_open 59999; then
    echo "closed port reported open" >&2
    exit 1
fi

OS_PRETTY="Test Linux"
OS_ID="test"
OS_VERSION=1
PKG_MGR=apt
CAN_ELEVATE=true
PHP_VERSION=8.4.0
PHP_BIN="$(command -v php)"
APACHE_BIN=/usr/sbin/apache2
APACHE_VERSION=2.4.0
APACHE_MODULES="rewrite headers php"
MARIADB_BIN="$(command -v mysql || true)"
MARIADB_VERSION=10.4
WEB_USER=www-data
runtime_service_manager() {
    printf 'systemd\n'
}
runtime_php_version_ok() {
    return 0
}
preflight_db_server_state() {
    printf 'AVAILABLE\n'
}

OUTPUT=$(preflight_run)
case "$OUTPUT" in
    *"Environment Inspection"*) ;;
    *) echo "preflight header missing" >&2; exit 1 ;;
esac
[ -f "$INSTALL_LOG_DIR/environment-report.txt" ] || {
    echo "environment report not written" >&2
    exit 1
}
PERMS=$(stat -c '%a' "$INSTALL_LOG_DIR/environment-report.txt")
[ "$PERMS" = "640" ] || { echo "environment report permissions: $PERMS" >&2; exit 1; }

echo "preflight: OK"
