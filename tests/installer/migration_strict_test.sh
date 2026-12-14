#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"

HOST="${MEEL_TEST_DB_HOST:-127.0.0.1}"
USER="${MEEL_TEST_DB_USER:-root}"
PASS="${MEEL_TEST_DB_PASS:-}"
PHP_BIN="${PHP_BIN:-$(command -v php)}"

SETTINGS_FILE="$ROOT/auth/settings.php"
SETTINGS_CREATED=false
if [ ! -f "$SETTINGS_FILE" ]; then
    cp "$ROOT/auth/settings.example.php" "$SETTINGS_FILE"
    SETTINGS_CREATED=true
fi

DB_OK=$(meel_test_db_name)
DB_FAIL=$(meel_test_db_name)
DB_ARC=$(meel_test_db_name)
cleanup() {
    if [ "$SETTINGS_CREATED" = "true" ]; then
        rm -f "$SETTINGS_FILE"
    fi
    for DB in "$DB_OK" "$DB_FAIL" "$DB_ARC"; do
        meel_test_db_drop "$HOST" "$USER" "$PASS" "$DB" >/dev/null 2>&1 || true
    done
}
trap cleanup EXIT

for DB in "$DB_OK" "$DB_FAIL" "$DB_ARC"; do
    meel_test_db_create "$HOST" "$USER" "$PASS" "$DB"
    meel_test_mysql "$HOST" "$USER" "$PASS" "$DB" < "$ROOT/database/schema.sql"
done

run_migration() {
    local db="$1" script="$2" log="$3"
    set +e
    (
        cd "$ROOT" || exit 1
        MEEL_DB_HOST="$HOST" MEEL_DB_USER="$USER" MEEL_DB_PASS="$PASS" MEEL_DB_NAME="$db" \
            "$PHP_BIN" "$script" >"$log" 2>&1
    )
    local rc=$?
    set -e
    return "$rc"
}

version_of() {
    local db="$1" table="$2"
    meel_test_mysql "$HOST" "$USER" "$PASS" -N -B "$db" \
        -e "SELECT COALESCE(MAX(version),0) FROM \`$table\`;"
}

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"; cleanup' EXIT

run_migration "$DB_OK" database/migrate.php "$TMP/core-1.log" || { cat "$TMP/core-1.log" >&2; exit 1; }
V1=$(version_of "$DB_OK" db_version)
[ "$V1" -gt 0 ] || { echo "core migration recorded no version" >&2; cat "$TMP/core-1.log" >&2; exit 1; }

run_migration "$DB_OK" database/migrate.php "$TMP/core-2.log" || { cat "$TMP/core-2.log" >&2; exit 1; }
V2=$(version_of "$DB_OK" db_version)
[ "$V2" = "$V1" ] || { echo "core migration not idempotent" >&2; exit 1; }

meel_test_mysql "$HOST" "$USER" "$PASS" "$DB_FAIL" -e "
DROP TABLE IF EXISTS db_version;
CREATE TABLE db_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version INT NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TRIGGER meel_block_core_version BEFORE INSERT ON db_version
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced core version failure';
"
if run_migration "$DB_FAIL" database/migrate.php "$TMP/core-fail.log"; then
    echo "core migration succeeded despite version write failure" >&2
    cat "$TMP/core-fail.log" >&2
    exit 1
fi
[ "$(version_of "$DB_FAIL" db_version)" = "0" ] || {
    echo "core version advanced after failed migration" >&2
    exit 1
}
grep -qi 'Gagal\|gagal\|error' "$TMP/core-fail.log" || {
    echo "core failure log lacks clear error" >&2
    exit 1
}

meel_test_mysql "$HOST" "$USER" "$PASS" "$DB_FAIL" -e 'DROP TRIGGER meel_block_core_version;'
run_migration "$DB_FAIL" database/migrate.php "$TMP/core-retry.log" || {
    echo "core retry after fix failed" >&2
    cat "$TMP/core-retry.log" >&2
    exit 1
}
[ "$(version_of "$DB_FAIL" db_version)" -gt 0 ] || {
    echo "core retry recorded no version" >&2
    exit 1
}

meel_test_mysql "$HOST" "$USER" "$PASS" "$DB_ARC" -e "
CREATE TABLE arcade_db_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version INT NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TRIGGER meel_block_arcade_version BEFORE INSERT ON arcade_db_version
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced arcade version failure';
"
if run_migration "$DB_ARC" arcade/migrate.php "$TMP/arc-fail.log"; then
    echo "arcade migration succeeded despite version write failure" >&2
    cat "$TMP/arc-fail.log" >&2
    exit 1
fi
[ "$(version_of "$DB_ARC" arcade_db_version)" = "0" ] || {
    echo "arcade version advanced after failed migration" >&2
    exit 1
}

meel_test_mysql "$HOST" "$USER" "$PASS" "$DB_ARC" -e 'DROP TRIGGER meel_block_arcade_version;'
run_migration "$DB_ARC" arcade/migrate.php "$TMP/arc-retry.log" || {
    echo "arcade retry after fix failed" >&2
    cat "$TMP/arc-retry.log" >&2
    exit 1
}
[ "$(version_of "$DB_ARC" arcade_db_version)" -gt 0 ] || {
    echo "arcade retry recorded no version" >&2
    exit 1
}

echo "strict migrations: OK"
