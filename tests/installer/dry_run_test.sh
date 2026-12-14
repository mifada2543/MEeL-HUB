#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"

HOST="${MEEL_TEST_DB_HOST:-127.0.0.1}"
USER="${MEEL_TEST_DB_USER:-root}"
PASS="${MEEL_TEST_DB_PASS:-}"
DB=$(meel_test_db_name)

TMP=$(mktemp -d)
PROJECT="$TMP/project"
HDD="$TMP/hdd"
BIN="$TMP/bin"
LOG="$TMP/dry-run.log"

cleanup() {
    meel_test_db_drop "$HOST" "$USER" "$PASS" "$DB" >/dev/null 2>&1 || true
    rm -rf "$TMP"
}
trap cleanup EXIT

meel_test_copy_tree "$PROJECT"
meel_test_prepare_bin "$BIN"
mkdir -p "$HDD"
meel_test_db_create "$HOST" "$USER" "$PASS" "$DB"

rm -f "$PROJECT/auth/settings.php"

set +e
(
    cd "$PROJECT" || exit 1
    PATH="$BIN:$PATH" \
    MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true \
    PHP_BIN="$(command -v php)" \
    ./install.sh --dry-run --yes --skip-apt --skip-ytdlp \
        --db-host="$HOST" --db-name="$DB" --db-user="$USER" \
        --hdd="$HDD" --web-user="$(id -un)" \
        --admin-user=dryrun-admin --admin-pass='DryRunPass123!' \
        --no-create-app-user --verify-no-color >"$LOG" 2>&1
)
RC=$?
set -e

if [ "$RC" -ne 0 ]; then
    echo "dry-run failed" >&2
    tail -60 "$LOG" >&2
    exit 1
fi

grep -q '\[DRY-RUN\]' "$LOG" || { echo "dry-run produced no dry-run markers" >&2; exit 1; }
grep -q 'INSTALLATION PLAN' "$LOG" || { echo "dry-run skipped the plan" >&2; exit 1; }
[ ! -f "$PROJECT/auth/settings.php" ] || { echo "dry-run wrote auth/settings.php" >&2; exit 1; }
[ ! -d "$PROJECT/logs/installation" ] || {
    if [ -n "$(find "$PROJECT/logs/installation" -type f -print -quit 2>/dev/null)" ]; then
        echo "dry-run wrote installation logs" >&2
        exit 1
    fi
}

TABLES=$(meel_test_mysql "$HOST" "$USER" "$PASS" -N -B \
    -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB';")
[ "$TABLES" = "0" ] || { echo "dry-run changed the database ($TABLES tables)" >&2; exit 1; }

echo "dry-run: OK"
