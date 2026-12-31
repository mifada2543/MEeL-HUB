#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)
PHP_BIN=$(command -v php)

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT="$TMP/project"
OUT="$TMP/out"
FAKE_LOG="$TMP/fake"
mkdir -p "$PROJECT/scripts" "$PROJECT/auth" "$TMP/bin" "$OUT"
cp "$ROOT/scripts/backup.sh" "$PROJECT/scripts/backup.sh"
chmod +x "$PROJECT/scripts/backup.sh"

cat > "$PROJECT/auth/settings.php" <<'PHP'
<?php
$server = 'filehost';
$username = 'fileuser';
$password = 'file\'pass\\x';
$db = 'filedb';
define('MEEL_HDD_BASE', '/tmp/unused-meel-backup');
PHP

cat > "$TMP/bin/mysqldump" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$*" > "$FAKE_LOG.dump.args"
printf '%s' "${MYSQL_PWD:-__UNSET__}" > "$FAKE_LOG.dump.env"
if [ -n "${FAKE_DUMP_FAIL:-}" ]; then
  printf 'fake dump failure\n' >&2
  exit 1
fi
if [ -n "${FAKE_DUMP_WARN:-}" ]; then
  printf 'Warning: fake warning\n' >&2
fi
for i in $(seq 1 20); do
  printf 'CREATE TABLE `t%s` (id INT);\n' "$i"
done
SH

cat > "$TMP/bin/mysql" <<'SH'
#!/usr/bin/env bash
set -euo pipefail
args="$*"
printf '%s\n' "$args" >> "$FAKE_LOG.mysql.args"
printf '%s\n' "${MYSQL_PWD:-__UNSET__}" >> "$FAKE_LOG.mysql.env"
if [[ "$args" == *"SELECT COUNT("* ]]; then
  printf '20\n'
elif [[ "$args" == *"CREATE DATABASE"* ]]; then
  :
elif [[ "$args" == *"DROP DATABASE"* ]]; then
  :
elif [[ "$args" == *"SELECT 1"* ]]; then
  :
else
  cat >/dev/null
  if [ -n "${FAKE_RESTORE_FAIL:-}" ]; then
    printf 'fake restore failure\n' >&2
    exit 1
  fi
fi
SH
chmod +x "$TMP/bin/mysqldump" "$TMP/bin/mysql"

fail() {
  printf 'backup test failed: %s\n' "$*" >&2
  exit 1
}

HELP_OUT="$(MEEL_PHP="$PHP_BIN" bash "$ROOT/scripts/backup.sh" --help)"
case "$HELP_OUT" in
  *"Pemakaian: scripts/backup.sh"*) ;;
  *) fail "--help does not print usage" ;;
esac
case "$HELP_OUT" in
  *"set -uo pipefail"*) fail "--help leaks script code" ;;
esac

set +e
MEEL_PHP="$PHP_BIN" bash "$ROOT/scripts/backup.sh" --keep >"$TMP/missing-keep.out" 2>&1
RC=$?
set -e
[ "$RC" -ne 0 ] || fail "missing --keep value was accepted"
grep -q -- '--keep membutuhkan nilai' "$TMP/missing-keep.out" || fail "missing --keep message unclear"

export FAKE_LOG
OUT_SETTINGS="$TMP/out-settings"
set +e
(
  cd "$PROJECT" || exit 1
  env -u MEEL_DB_HOST -u MEEL_DB_USER -u MEEL_DB_PASS -u MEEL_DB_NAME \
  MEEL_PHP="$PHP_BIN" \
  MEEL_MYSQL_BIN="$TMP/bin/mysql" \
  MEEL_MYSQLDUMP_BIN="$TMP/bin/mysqldump" \
  bash scripts/backup.sh --to "$OUT_SETTINGS" --keep 0 --no-verify
) >"$TMP/dump-settings.log" 2>&1
RC=$?
set -e
if [ "$RC" -ne 0 ]; then
  cat "$TMP/dump-settings.log" >&2
  fail "backup using escaped settings.php password failed"
fi
[ "$(cat "$FAKE_LOG.dump.env")" = "file'pass\\x" ] || fail "escaped settings.php password was truncated"
grep -q -- '-h filehost -u fileuser' "$FAKE_LOG.dump.args" || fail "settings.php host/user changed"
grep -q -- ' filedb$' "$FAKE_LOG.dump.args" || fail "settings.php db changed"

set +e
(
  cd "$PROJECT" || exit 1
  MEEL_PHP="$PHP_BIN" \
  MEEL_MYSQL_BIN="$TMP/bin/mysql" \
  MEEL_MYSQLDUMP_BIN="$TMP/bin/mysqldump" \
  MEEL_DB_HOST="envhost" MEEL_DB_USER="envuser" \
  MEEL_DB_PASS="envpass" MEEL_DB_NAME="envdb" \
  FAKE_DUMP_WARN=1 \
  bash scripts/backup.sh --to "$OUT" --keep 0
) >"$TMP/dump.log" 2>&1
RC=$?
set -e
if [ "$RC" -ne 0 ]; then
  cat "$TMP/dump.log" >&2
  fail "backup with warning stderr failed"
fi
grep -q 'peringatan mysqldump: Warning: fake warning' "$TMP/dump.log" || fail "warning not reported"
grep -q 'Restore OK: 20 tabel' "$TMP/dump.log" || fail "post-backup verification did not run"
mapfile -t DUMPS < <(find "$OUT" -maxdepth 1 -name 'MEeL-*.sql' -print)
[ "${#DUMPS[@]}" -eq 1 ] || fail "expected one backup file, got ${#DUMPS[@]}"
[ "$(stat -c '%a' "${DUMPS[0]}")" = "600" ] || fail "backup file mode is not 600"
[ -z "$(find "$OUT" -maxdepth 1 -name '.tmp_*' -print)" ] || fail "temporary files left behind"
[ "$(cat "$FAKE_LOG.dump.env")" = "envpass" ] || fail "mysqldump password env mismatch"
grep -q -- '-h envhost' "$FAKE_LOG.dump.args" || fail "MEEL_DB_HOST override ignored"
grep -q -- '-u envuser' "$FAKE_LOG.dump.args" || fail "MEEL_DB_USER override ignored"
grep -q 'envdb' "$FAKE_LOG.dump.args" || fail "MEEL_DB_NAME override ignored"
if grep -qE '(^| )-p' "$FAKE_LOG.dump.args" "$FAKE_LOG.mysql.args"; then
  fail "password passed on command line"
fi
if grep -qvx 'envpass' "$FAKE_LOG.mysql.env"; then
  fail "mysql verification password env mismatch"
fi
grep -Eq 'CREATE DATABASE `meel_backup_verify_[0-9]+_[0-9]+`' "$FAKE_LOG.mysql.args" || fail "verification database not unique"
grep -Eq 'DROP DATABASE `meel_backup_verify_[0-9]+_[0-9]+`' "$FAKE_LOG.mysql.args" || fail "verification database not dropped"
if grep -q 'DROP DATABASE IF EXISTS `meel_backup_verify' "$FAKE_LOG.mysql.args"; then
  fail "verification still drops a fixed database name"
fi
grep -q '20 tabel' "$TMP/dump.log" || fail "backup output lacks table count"

set +e
(
  cd "$PROJECT" || exit 1
  MEEL_PHP="$PHP_BIN" \
  MEEL_MYSQL_BIN="$TMP/bin/mysql" \
  MEEL_MYSQLDUMP_BIN="$TMP/bin/mysqldump" \
  MEEL_DB_HOST="envhost" MEEL_DB_USER="envuser" \
  MEEL_DB_PASS="envpass" MEEL_DB_NAME="envdb" \
  FAKE_DUMP_FAIL=1 \
  bash scripts/backup.sh --to "$OUT" --keep 0 --no-verify
) >"$TMP/dump-fail.log" 2>&1
RC=$?
set -e
[ "$RC" -ne 0 ] || fail "failed mysqldump was accepted"
grep -q 'mysqldump gagal' "$TMP/dump-fail.log" || fail "failed mysqldump message missing"
[ "$(find "$OUT" -maxdepth 1 -name 'MEeL-*.sql' | wc -l)" -eq 1 ] || fail "failed dump left a backup file"
[ -z "$(find "$OUT" -maxdepth 1 -name '.tmp_*' -print)" ] || fail "failed dump left temp files"

: > "$FAKE_LOG.mysql.args"
: > "$FAKE_LOG.mysql.env"
set +e
(
  cd "$PROJECT" || exit 1
  MEEL_PHP="$PHP_BIN" \
  MEEL_MYSQL_BIN="$TMP/bin/mysql" \
  MEEL_DB_HOST="envhost" MEEL_DB_USER="envuser" \
  MEEL_DB_PASS="envpass" MEEL_DB_NAME="envdb" \
  FAKE_RESTORE_FAIL=1 \
  bash scripts/backup.sh --to "$OUT" --verify-only
) >"$TMP/verify-fail.log" 2>&1
RC=$?
set -e
[ "$RC" -ne 0 ] || fail "failed restore verification was accepted"
grep -q 'RESTORE GAGAL' "$TMP/verify-fail.log" || fail "failed restore message missing"
grep -Eq 'CREATE DATABASE `meel_backup_verify_[0-9]+_[0-9]+`' "$FAKE_LOG.mysql.args" || fail "failed verify did not create temp database"
grep -Eq 'DROP DATABASE IF EXISTS `meel_backup_verify_[0-9]+_[0-9]+`' "$FAKE_LOG.mysql.args" || fail "failed verify did not clean temp database"

echo "backup script: OK"
