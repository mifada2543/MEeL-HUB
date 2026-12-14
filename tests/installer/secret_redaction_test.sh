#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/log.sh
source "$ROOT/lib/install/log.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
mkdir -p "$PROJECT_ROOT"
export PROJECT_ROOT
INSTALL_LOG_DIR="$TMP/logs"
export INSTALL_LOG_DIR
DRY_RUN=false
export DRY_RUN

DB_PASS="SuperSecretPass123"
ADMIN_PASS="AdminSecret456"
APP_USER_PASS="AppSecret789"
export DB_PASS ADMIN_PASS APP_USER_PASS

install_log_init >/dev/null
install_log_attach

RESULT=$(install_log_redact "connect with SuperSecretPass123 and AdminSecret456 and AppSecret789")
case "$RESULT" in
    *SuperSecretPass123*|*AdminSecret456*|*AppSecret789*)
        echo "secret not redacted" >&2
        exit 1
        ;;
esac
case "$RESULT" in
    *"***"*) ;;
    *) echo "redaction marker missing" >&2; exit 1 ;;
esac

install_log_note "$(install_log_redact "db password SuperSecretPass123")"
if grep -q "SuperSecretPass123" "$INSTALL_LOG_FILE"; then
    echo "secret written to log file" >&2
    exit 1
fi

PERMS=$(stat -c '%a' "$INSTALL_LOG_FILE")
[ "$PERMS" = "640" ] || { echo "log permissions: $PERMS" >&2; exit 1; }
DIR_PERMS=$(stat -c '%a' "$INSTALL_LOG_DIR")
[ "$DIR_PERMS" = "750" ] || { echo "log dir permissions: $DIR_PERMS" >&2; exit 1; }

echo "secret redaction: OK"
