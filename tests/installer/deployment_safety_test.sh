#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)
PHP_BIN=$(command -v php)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

source "$ROOT/lib/install/common.sh"
source "$ROOT/lib/install/database.sh"
source "$ROOT/lib/install/deps.sh"
source "$ROOT/lib/install/migrate.sh"
source "$ROOT/lib/install/apache.sh"

fail() {
  printf 'deployment safety test failed: %s\n' "$*" >&2
  exit 1
}

SECRET_OUT="$(
  export ASSUME_YES=false QUICK_DEFAULTS=true
  printf 'secret123\n' | ask_secret "Password" "" 2>"$TMP/ask.err"
)"
[ "$SECRET_OUT" = "secret123" ] || fail "ask_secret output polluted: [$SECRET_OUT]"
grep -q 'Password:' "$TMP/ask.err" || fail "ask_secret prompt missing from stderr"

if ( export ASSUME_YES=false QUICK_DEFAULTS=true; confirm "Continue with default N?" N ); then
  fail "quick defaults confirm ignored N"
fi
( export ASSUME_YES=false QUICK_DEFAULTS=true; confirm "Continue with default Y?" Y ) || fail "quick defaults confirm rejected Y"

ASK_OUT="$(export ASSUME_YES=false QUICK_DEFAULTS=true; ask "Name" "default-name")"
[ "$ASK_OUT" = "default-name" ] || fail "quick defaults ask ignored non-empty default"
ASK_OUT="$(export ASSUME_YES=false QUICK_DEFAULTS=true; printf 'typed-name\n' | ask "Admin" "")"
[ "$ASK_OUT" = "typed-name" ] || fail "quick defaults ask skipped empty default prompt"

PROMPT_OUT="$(
  export MODE=advanced ASSUME_YES=false DRY_RUN=false QUICK_DEFAULTS=false
  unset DB_PROMPTED DB_HOST_OVERRIDE DB_NAME_OVERRIDE DB_USER_OVERRIDE DB_PASS_OVERRIDE
  unset DB_HOST DB_NAME DB_USER DB_PASS
  printf 'db.example\nappdb\nappuser\napppass\n' | {
    database_prompt_credentials
    printf '%s|%s|%s|%s|%s\n' "$DB_HOST" "$DB_NAME" "$DB_USER" "$DB_PASS" "${DB_PROMPTED:-}"
  } 2>/dev/null
)"
[ "$PROMPT_OUT" = "db.example|appdb|appuser|apppass|true" ] || fail "advanced DB prompt result: $PROMPT_OUT"

PROMPT_OUT="$(
  export MODE=advanced ASSUME_YES=false DRY_RUN=false QUICK_DEFAULTS=false
  export DB_HOST_OVERRIDE=cli-host DB_NAME_OVERRIDE=cli-db
  export DB_USER_OVERRIDE=cli-user DB_PASS_OVERRIDE=cli-pass
  unset DB_PROMPTED DB_HOST DB_NAME DB_USER DB_PASS
  database_prompt_credentials </dev/null
  printf '%s|%s|%s|%s|%s\n' "$DB_HOST" "$DB_NAME" "$DB_USER" "$DB_PASS" "${DB_PROMPTED:-}"
)"
[ "$PROMPT_OUT" = "cli-host|cli-db|cli-user|cli-pass|true" ] || fail "advanced DB CLI overrides still prompted: $PROMPT_OUT"

runtime_service_manager() { printf 'xampp\n'; }
PKG_MGR=apt
[ -z "$(deps_required_packages)" ] || fail "XAMPP apt filter left required packages"
PKG_MGR=pacman
[ -z "$(deps_required_packages)" ] || fail "XAMPP pacman filter left required packages"
runtime_service_manager() { printf 'systemd\n'; }
PKG_MGR=apt
APT_PKGS="$(deps_required_packages)"
for pkg in apache2 php-cli mariadb-server; do
  grep -qw "$pkg" <<<"$APT_PKGS" || fail "non-XAMPP apt packages missing $pkg"
done

cat > "$TMP/bin-mysqldump" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$*" > "$FAKE_BACKUP_LOG.args"
printf '%s' "${MYSQL_PWD:-__UNSET__}" > "$FAKE_BACKUP_LOG.env"
printf 'Warning: fake migration warning\n' >&2
printf 'CREATE TABLE `probe` (id INT);\n'
SH
chmod +x "$TMP/bin-mysqldump"
PROJECT_ROOT="$TMP/project"
INSTALL_LOG_DIR="$TMP/project/logs/installation"
DB_HOST="db.example"
DB_USER="dbuser"
DB_PASS="dbpass"
DB_NAME="dbname"
MEEL_MYSQLDUMP_BIN="$TMP/bin-mysqldump"
export PROJECT_ROOT INSTALL_LOG_DIR DB_HOST DB_USER DB_PASS DB_NAME MEEL_MYSQLDUMP_BIN
export FAKE_BACKUP_LOG="$TMP/backup-fake"
migrate_backup_before_core >"$TMP/backup.log" 2>&1 || fail "pre-migration backup failed"
grep -q 'Backup database sebelum migrasi' "$TMP/backup.log" || fail "pre-migration backup not logged"
grep -q 'peringatan mysqldump sebelum migrasi' "$TMP/backup.log" || fail "pre-migration warning hidden"
mapfile -t PREBAK < <(find "$INSTALL_LOG_DIR" -maxdepth 1 -name 'pre-migrate-*.sql' -print)
[ "${#PREBAK[@]}" -eq 1 ] || fail "pre-migration backup count: ${#PREBAK[@]}"
[ "$(stat -c '%a' "${PREBAK[0]}")" = "600" ] || fail "pre-migration backup mode is not 600"
grep -q 'CREATE TABLE' "${PREBAK[0]}" || fail "pre-migration backup content missing"
[ "$(cat "$FAKE_BACKUP_LOG.env")" = "dbpass" ] || fail "pre-migration backup password env mismatch"
grep -q -- '-h db.example' "$FAKE_BACKUP_LOG.args" || fail "pre-migration backup host mismatch"
grep -q 'dbname' "$FAKE_BACKUP_LOG.args" || fail "pre-migration backup database mismatch"
if grep -qE '(^| )-p' "$FAKE_BACKUP_LOG.args"; then
  fail "pre-migration backup uses password argv"
fi
[ -z "$(find "$INSTALL_LOG_DIR" -maxdepth 1 -name '.pre-migrate-*' -print)" ] || fail "pre-migration temp files left behind"

mkdir -p "$TMP/project/database" "$TMP/project/arcade"
printf '<?php exit(7);\n' > "$TMP/project/database/migrate.php"
touch "$TMP/project/arcade/migrate.php"
PHP_BIN="$PHP_BIN"
DRY_RUN=false
DB_PREEXISTING_POPULATED=false
export PHP_BIN DRY_RUN DB_PREEXISTING_POPULATED
set +e
(cd "$TMP/project" && migrate_run_core) >"$TMP/core-fail.log" 2>&1
CORE_RC=$?
set -e
[ "$CORE_RC" -ne 0 ] || fail "core migration failure was treated as success"
grep -q 'exit code 7' "$TMP/core-fail.log" || fail "core migration exit code lost: $(cat "$TMP/core-fail.log")"

cat > "$TMP/bin-mysql-verify" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
args="$*"
if [[ "$args" == *"FROM arcade_db_version"* ]]; then
  printf '3\n'
elif [[ "$args" == *"FROM db_version"* ]]; then
  printf '5\n'
elif [[ "$args" == *"SELECT COUNT(*)"* ]]; then
  printf '1\n'
elif [[ "$args" == *"SELECT 1"* ]]; then
  printf '1\n'
fi
SH
chmod +x "$TMP/bin-mysql-verify"
(cd "$TMP/project" && DRY_RUN=false DB_HOST=x DB_USER=u DB_PASS=p DB_NAME=d \
  MYSQL_BIN="$TMP/bin-mysql-verify" ARCADE_MIGRATION_STATUS=enabled migrate_verify) >"$TMP/verify.log" 2>&1 \
  || { cat "$TMP/verify.log" >&2; fail "migration verify with fake client failed"; }
grep -q 'Arcade version 3 and tables present' "$TMP/verify.log" || fail "arcade version uses wrong query result"
if grep -q 'Arcade version 1 and tables present' "$TMP/verify.log"; then
  fail "arcade version still reports table count"
fi

mkdir -p "$TMP/vhost" "$TMP/project/arcade"
printf 'old-vhost\n' > "$TMP/vhost/meel.conf"
PROJECT_ROOT="$TMP/project"
VHOST_DOMAIN="meel.test"
APACHE_VHOST_DIR="$TMP/vhost"
PHP_FPM_SOCKET=""
PHP_FPM_PORT="9000"
CAN_ELEVATE=true
SUDO=""
HAS_A2ENSITE=false
HDD_BASE="$TMP/hdd"
USE_XSENDFILE=true
apache_create_vhost >"$TMP/vhost.log" 2>&1 || { cat "$TMP/vhost.log" >&2; fail "vhost creation failed"; }
[ -f "$TMP/vhost/meel.conf.bak" ] || fail "existing vhost not backed up"
[ "$(cat "$TMP/vhost/meel.conf.bak")" = "old-vhost" ] || fail "vhost backup content mismatch"
grep -q 'Options -Indexes +FollowSymLinks' "$TMP/vhost/meel.conf" || fail "directory listing not disabled"
if grep -q 'Options Indexes FollowSymLinks' "$TMP/vhost/meel.conf"; then
  fail "vhost still enables directory listing"
fi
APACHE_MODULES="php_module (shared)"
MOD_PHP_VHOST="$(apache_generate_vhost)"
if grep -q 'ProxyPassMatch' <<<"$MOD_PHP_VHOST"; then
  fail "mod_php vhost still proxies PHP to FPM"
fi
unset APACHE_MODULES
apache_get_modules() { printf 'xsendfile\n'; }
apache_check_xsendfile >"$TMP/xsendfile.log" 2>&1 || { cat "$TMP/xsendfile.log" >&2; fail "xsendfile check aborted"; }
grep -q "XSendFilePath \"$TMP/hdd\"" "$TMP/xsendfile.log" || { cat "$TMP/xsendfile.log" >&2; fail "xsendfile hdd hint missing"; }
grep -q "XSendFilePath \"$TMP/project\"" "$TMP/xsendfile.log" || { cat "$TMP/xsendfile.log" >&2; fail "xsendfile project hint missing"; }

echo "deployment safety: OK"
