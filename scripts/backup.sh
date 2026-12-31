#!/usr/bin/env bash

set -uo pipefail
umask 077

REPO="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
SETTINGS="$REPO/auth/settings.php"

PHP_BIN="${MEEL_PHP:-}"
KEEP=30
VERIFY_ONLY=0
LIST_ONLY=0
DEST=""
DO_VERIFY=1
TMP=""
ERR=""
CHECK_DB=""
CHECK_CREATED=0

die() { printf '❌ %s\n' "$*" >&2; exit 1; }
info() { printf '   %s\n' "$*"; }
say()  { printf '%s\n' "$*"; }

usage() {
  cat <<'USAGE'
Pemakaian: scripts/backup.sh [opsi]

Backup database MEeL (khusus database, bukan media) ke folder backup.

Opsi:
  --to DIR         Tujuan backup (default: $MEEL_HDD_BASE/backup)
  --keep HARI      Hapus backup lebih tua dari HARI hari (default: 30, 0 = nonaktif)
  --list           Tampilkan daftar backup tanpa membuat backup baru
  --verify-only    Restore uji backup terbaru ke database sementara lalu hapus
  --no-verify      Lewati restore uji setelah backup
  -h, --help       Tampilkan bantuan ini

Lingkungan:
  MEEL_PHP             Path/command PHP CLI (default: deteksi otomatis)
  MEEL_DB_HOST/USER/PASS/NAME  Override kredensial dari auth/settings.php
  MEEL_MYSQL_BIN       Override path klien mysql/mariadb
  MEEL_MYSQLDUMP_BIN   Override path mysqldump/mariadb-dump

Default tanpa --to membutuhkan MEEL_HDD_BASE terpasang di tabel mount dan
penanda $MEEL_HDD_BASE/.meel_mount. Restore uji membutuhkan hak CREATE/DROP
DATABASE; gunakan --no-verify bila akun database tidak memilikinya.
USAGE
}

cleanup() {
  local rc=$?
  trap - EXIT INT TERM HUP
  [ -z "$TMP" ] || rm -f -- "$TMP"
  [ -z "$ERR" ] || rm -f -- "$ERR"
  if [ "$CHECK_CREATED" -eq 1 ] && [ -n "$CHECK_DB" ]; then
    MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -u "$DB_USER" \
      -e "DROP DATABASE IF EXISTS \`$CHECK_DB\`;" >/dev/null 2>&1 || true
  fi
  exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

while [ $# -gt 0 ]; do
  case "$1" in
    --keep)
      [ "$#" -ge 2 ] || die "--keep membutuhkan nilai (hari)"
      KEEP="$2"
      shift 2
      ;;
    --keep=*)
      KEEP="${1#*=}"
      shift
      ;;
    --to)
      [ "$#" -ge 2 ] || die "--to membutuhkan direktori tujuan"
      [ -n "$2" ] || die "--to tidak boleh kosong"
      DEST="$2"
      shift 2
      ;;
    --to=*)
      DEST="${1#*=}"
      [ -n "$DEST" ] || die "--to tidak boleh kosong"
      shift
      ;;
    --list)        LIST_ONLY=1; shift ;;
    --no-verify)   DO_VERIFY=0; shift ;;
    --verify-only) VERIFY_ONLY=1; shift ;;
    -h|--help)     usage; exit 0 ;;
    *)             die "Argumen tidak dikenal: $1  (--help untuk daftar)" ;;
  esac
done

[[ "$KEEP" =~ ^[0-9]+$ ]] || die "--keep harus bilangan bulat >= 0 (dapat: $KEEP)"

[ -f "$SETTINGS" ] || die "auth/settings.php tidak ditemukan di $REPO"

if [ -z "$PHP_BIN" ]; then
  for candidate in /opt/lampp/bin/php /usr/bin/php /usr/local/bin/php; do
    if [ -x "$candidate" ]; then
      PHP_BIN="$candidate"
      break
    fi
  done
fi
[ -n "$PHP_BIN" ] || PHP_BIN="$(command -v php 2>/dev/null || true)"
if [ -n "$PHP_BIN" ] && [ ! -x "$PHP_BIN" ]; then
  PHP_BIN="$(command -v "$PHP_BIN" 2>/dev/null || true)"
fi
[ -n "$PHP_BIN" ] && [ -x "$PHP_BIN" ] || die "PHP CLI tidak ditemukan (set MEEL_PHP)"

PHP_OUT="$("$PHP_BIN" -r '
$__meel = ["H" => "", "U" => "root", "P" => "", "D" => "", "HDD" => ""];
require $argv[1];
$__meel["H"] = isset($server) ? (string)$server : "";
$__meel["U"] = isset($username) ? (string)$username : "root";
$__meel["P"] = isset($password) ? (string)$password : "";
$__meel["D"] = isset($db) ? (string)$db : "";
if (defined("MEEL_HDD_BASE")) { $__meel["HDD"] = (string)MEEL_HDD_BASE; }
foreach (["MEEL_DB_HOST" => "H", "MEEL_DB_USER" => "U", "MEEL_DB_PASS" => "P", "MEEL_DB_NAME" => "D"] as $env => $k) {
    $v = getenv($env);
    if ($v !== false) { $__meel[$k] = $v; }
}
$names = ["H" => "DB_HOST", "U" => "DB_USER", "P" => "DB_PASS", "D" => "DB_NAME", "HDD" => "SETTING_HDD_BASE"];
foreach ($names as $k => $name) {
    printf("%s=%s\n", $name, escapeshellarg($__meel[$k]));
}
' "$SETTINGS")" || die "gagal membaca kredensial dari settings.php"
eval "$PHP_OUT"

[ -n "${DB_HOST:-}" ] && [ -n "${DB_NAME:-}" ] \
  || die "kredensial DB tidak terbaca dari $SETTINGS (butuh \$server dan \$db)"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"
SETTING_HDD_BASE="${SETTING_HDD_BASE:-}"

find_bin() {
  local name="$1" cand
  for cand in "/opt/lampp/bin/$name" "/usr/bin/$name" "/usr/local/bin/$name"; do
    [ -x "$cand" ] && { printf '%s' "$cand"; return 0; }
  done
  command -v "$name" 2>/dev/null && return 0
  return 1
}

if [ "$LIST_ONLY" -eq 1 ]; then
  if [ -n "$DEST" ]; then
    list_targets=("$DEST")
  else
    [ -n "$SETTING_HDD_BASE" ] || die "MEEL_HDD_BASE tidak terbaca dari settings.php; pakai --to"
    list_targets=("$SETTING_HDD_BASE/backup")
  fi
  for d in "${list_targets[@]}"; do
    if [ ! -d "$d" ]; then
      info "tidak ada direktori backup: $d"
      continue
    fi
    say "── $d"
    ls -la --time-style=long-iso "$d" 2>/dev/null | sed 's/^/   /'
  done
  exit 0
fi

if [ -n "$DEST" ]; then
  DEST="$(mkdir -p "$DEST" 2>/dev/null && cd -- "$DEST" && pwd)" \
    || die "tujuan tidak bisa dibuat: $DEST"
else
  HDD_BASE="$SETTING_HDD_BASE"
  [ -n "$HDD_BASE" ] || die "MEEL_HDD_BASE tidak terbaca dari settings.php; pakai --to"
  DEST="$HDD_BASE/backup"

  MOUNT_SRC="$(findmnt -no SOURCE -T "$HDD_BASE" 2>/dev/null || true)"
  [ -n "$MOUNT_SRC" ] || die "DITOLAK: $HDD_BASE tidak ada di tabel mount.
   Drive media belum terpasang. Dump yang ditulis sekarang akan mendarat di
   disk sistem dan hilang bersama drive. Pasang drive dulu, atau pakai --to."

  [ -f "$HDD_BASE/.meel_mount" ] || die "DITOLAK: sentinel $HDD_BASE/.meel_mount tidak ada.
   Folder media kosong tanpa penanda ini = drive belum terpasang, meski tabel
   mount tampak benar."

  mkdir -p "$DEST" || die "tidak bisa membuat $DEST"
  DEST="$(cd -- "$DEST" && pwd)"
  info "drive media : $MOUNT_SRC -> $HDD_BASE"
fi

if [ "$VERIFY_ONLY" -eq 1 ]; then
  if [ -n "${MEEL_MYSQL_BIN:-}" ]; then
    MYSQL_BIN="$MEEL_MYSQL_BIN"
  else
    MYSQL_BIN="$(find_bin mysql)" || die "klien mysql tidak ditemukan"
  fi
  [ -x "$MYSQL_BIN" ] || die "klien mysql tidak executable: $MYSQL_BIN"
  LATEST="$(ls -1t "$DEST"/MEeL-*.sql 2>/dev/null | head -1 || true)"
  [ -n "$LATEST" ] || die "tidak ada backup di $DEST"
  CHECK_DB="meel_backup_verify_$(date +%Y%m%d%H%M%S)_$$"

  say "── Restore uji: $LATEST"
  [[ "$CHECK_DB" =~ ^meel_backup_verify_[0-9]+_[0-9]+$ ]] || die "nama DB verifikasi tidak aman: $CHECK_DB"

  if ! MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -u "$DB_USER" \
    -e "CREATE DATABASE \`$CHECK_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"; then
    die "gagal menyiapkan database verifikasi $CHECK_DB (butuh hak CREATE/DROP DATABASE; pakai --no-verify atau kredensial admin)"
  fi
  CHECK_CREATED=1

  if ! MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -u "$DB_USER" "$CHECK_DB" < "$LATEST"; then
    die "RESTORE GAGAL — dump ini tidak bisa dipulihkan"
  fi
  N="$(MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -u "$DB_USER" -N -B \
        -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$CHECK_DB';")" \
    || die "gagal menghitung tabel hasil restore"
  if ! MYSQL_PWD="$DB_PASS" "$MYSQL_BIN" -h "$DB_HOST" -u "$DB_USER" \
    -e "DROP DATABASE \`$CHECK_DB\`;"; then
    die "gagal menghapus database verifikasi $CHECK_DB"
  fi
  CHECK_CREATED=0

  if [ "${N:-0}" -lt 20 ]; then
    die "hanya $N tabel hasil restore — dump tidak bisa dianggap benar"
  fi
  say "✅ Restore OK: $N tabel dipulihkan ke $CHECK_DB, lalu database itu dibuang."
  exit 0
fi

if [ -n "${MEEL_MYSQLDUMP_BIN:-}" ]; then
  MYSQLDUMP_BIN="$MEEL_MYSQLDUMP_BIN"
else
  MYSQLDUMP_BIN="$(find_bin mysqldump || find_bin mariadb-dump)" || die "mysqldump/mariadb-dump tidak ditemukan (butuh /opt/lampp/bin)"
fi
[ -x "$MYSQLDUMP_BIN" ] || die "mysqldump tidak executable: $MYSQLDUMP_BIN"

STAMP="$(date +%F_%H%M%S)"
OUT="$DEST/MEeL-$STAMP.sql"
[ ! -e "$OUT" ] || OUT="$DEST/MEeL-${STAMP}_$$.sql"
TMP="$(mktemp "$DEST/.tmp_MEeL-$STAMP.XXXXXX")" || die "gagal membuat file sementara di $DEST"
ERR="$(mktemp "$DEST/.tmp_MEeL-err.XXXXXX")" || die "gagal membuat file error sementara di $DEST"

say "═══ Backup MEeL ═══"
info "tujuan   : $DEST"
info "database : $DB_NAME @ $DB_USER/$DB_HOST"
info "alat     : $MYSQLDUMP_BIN"

RC=0
MYSQL_PWD="$DB_PASS" "$MYSQLDUMP_BIN" -h "$DB_HOST" -u "$DB_USER" \
  --single-transaction --quick --routines --triggers --events \
  --default-character-set=utf8mb4 \
  "$DB_NAME" > "$TMP" 2> "$ERR" || RC=$?

ERRTEXT="$(head -c 400 "$ERR" 2>/dev/null || true)"
rm -f -- "$ERR"
ERR=""
[ "$RC" -eq 0 ] || die "mysqldump gagal (rc=$RC)${ERRTEXT:+: $ERRTEXT}"
[ -s "$TMP" ] || die "dump kosong"

NTABLES="$(grep -c '^CREATE TABLE' "$TMP" 2>/dev/null || true)"
[ "${NTABLES:-0}" -ge 20 ] || die "hanya ${NTABLES:-0} CREATE TABLE — dump tidak layak disimpan"
[ -z "$ERRTEXT" ] || info "peringatan mysqldump: $ERRTEXT"

mv -- "$TMP" "$OUT" || die "gagal memindahkan dump ke nama final"
TMP=""
chmod 600 "$OUT" || die "gagal mengatur permission backup: $OUT"
SIZE="$(stat -c%s "$OUT")"
say "✅ Disimpan: $(basename "$OUT") — $SIZE bytes, $NTABLES tabel"

if [ "$KEEP" -gt 0 ]; then
  REMOVED="$(find "$DEST" -maxdepth 1 -name 'MEeL-*.sql' -mtime "+$KEEP" -print -delete 2>/dev/null | wc -l)"
  [ "$REMOVED" -gt 0 ] && info "rotasi    : $REMOVED file lebih tua dari $KEEP hari dihapus"
fi
info "tersimpan : $(find "$DEST" -maxdepth 1 -name 'MEeL-*.sql' | wc -l) backup di $DEST"

if [ "$DO_VERIFY" -eq 1 ]; then
  "$0" --to "$DEST" --verify-only || exit $?
fi
