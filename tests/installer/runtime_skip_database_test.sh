#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/runtime.sh
source "$ROOT/lib/install/runtime.sh"
# shellcheck source=../../lib/install/database.sh
source "$ROOT/lib/install/database.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
mkdir -p "$PROJECT_ROOT"
export PROJECT_ROOT
DRY_RUN=false
export DRY_RUN
DB_HOST=127.0.0.1
DB_NAME=meel_skip_database_test
DB_USER=root
DB_PASS=""
ADMIN_USER=installer-admin
ADMIN_PASS=InstallerPass123!
CREATE_APP_USER=false
ASSUME_YES=true
export DB_HOST DB_NAME DB_USER DB_PASS ADMIN_USER ADMIN_PASS CREATE_APP_USER ASSUME_YES

SERVICE_START_MARKER="$TMP/service-start-called"
runtime_service_start() {
    : > "$SERVICE_START_MARKER"
    return 1
}
runtime_db_wait_ready() {
    return 0
}
db_test_connection() {
    return 0
}
db_exists_and_populated() {
    return 0
}
db_import_schema() {
    return 0
}
db_create_admin_user() {
    return 0
}

MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true
export MEEL_INSTALL_SKIP_RUNTIME_SERVICES

if ! database_run >/dev/null 2>&1; then
    echo "database step failed with runtime services skipped" >&2
    exit 1
fi
[ ! -e "$SERVICE_START_MARKER" ] || {
    echo "database step attempted to start a service while skipped" >&2
    exit 1
}

MEEL_INSTALL_SKIP_RUNTIME_SERVICES=false
export MEEL_INSTALL_SKIP_RUNTIME_SERVICES

if database_run >/dev/null 2>&1; then
    echo "database step passed without a running service and without skip" >&2
    exit 1
fi
[ -e "$SERVICE_START_MARKER" ] || {
    echo "database step did not attempt to start the service without skip" >&2
    exit 1
}

echo "runtime skip database: OK"
