#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"

HOST="${MEEL_TEST_DB_HOST:-127.0.0.1}"
USER="${MEEL_TEST_DB_USER:-root}"
PASS="${MEEL_TEST_DB_PASS:-}"
DB=$(meel_test_db_name)
PHP_BIN="${PHP_BIN:-$(command -v php)}"
SETTINGS_FILE="$ROOT/auth/settings.php"
SETTINGS_CREATED=false
TMP=$(mktemp -d)

if [ ! -f "$SETTINGS_FILE" ]; then
    cp "$ROOT/auth/settings.example.php" "$SETTINGS_FILE"
    SETTINGS_CREATED=true
fi

cleanup() {
    if [ "$SETTINGS_CREATED" = "true" ]; then
        rm -f "$SETTINGS_FILE"
    fi
    meel_test_db_drop "$HOST" "$USER" "$PASS" "$DB" >/dev/null 2>&1 || true
    rm -rf "$TMP"
}
trap cleanup EXIT

meel_test_db_create "$HOST" "$USER" "$PASS" "$DB"
meel_test_mysql "$HOST" "$USER" "$PASS" "$DB" < "$ROOT/database/schema.sql"
meel_test_mysql "$HOST" "$USER" "$PASS" "$DB" -e "
CREATE TRIGGER meel_block_core_version BEFORE INSERT ON db_version
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced core version failure';
CREATE TABLE arcade_db_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version INT NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TRIGGER meel_block_arcade_version BEFORE INSERT ON arcade_db_version
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='forced arcade version failure';
"

run_migration() {
    local script="$1" log="$2"
    set +e
    (
        cd "$ROOT" || exit 1
        MEEL_DB_HOST="$HOST" MEEL_DB_USER="$USER" MEEL_DB_PASS="$PASS" MEEL_DB_NAME="$DB" \
            "$PHP_BIN" "$script" >"$log" 2>&1
    )
    local rc=$?
    set -e
    return "$rc"
}

for migration in database/migrate.php arcade/migrate.php; do
    name=${migration#*/}
    name=${name%.php}
    log="$TMP/$name.log"
    if run_migration "$migration" "$log"; then
        echo "$migration succeeded despite version write failure" >&2
        cat "$log" >&2
        exit 1
    fi
    version_table=db_version
    [ "$migration" = "arcade/migrate.php" ] && version_table=arcade_db_version
    version=$(meel_test_mysql "$HOST" "$USER" "$PASS" "$DB" -N -B \
        -e "SELECT COALESCE(MAX(version), 0) FROM \`$version_table\`;")
    [ "$version" = "0" ] || {
        echo "$migration advanced its version after a failed write" >&2
        exit 1
    }
    grep -qi 'GAGAL.*menulis' "$log" || {
        echo "$migration failure log lacks a clear error" >&2
        cat "$log" >&2
        exit 1
    }
done

echo "migration version failure reporting: OK"
