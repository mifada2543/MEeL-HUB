#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/storage.sh
source "$ROOT/lib/install/storage.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
HDD_BASE="$TMP/hdd"
export PROJECT_ROOT HDD_BASE
DRY_RUN=false
export DRY_RUN

mkdir -p "$PROJECT_ROOT/data_drive" "$PROJECT_ROOT/video" "$PROJECT_ROOT/music" "$PROJECT_ROOT/books"
cp "$ROOT/data_drive/.htaccess" "$PROJECT_ROOT/data_drive/.htaccess"

storage_create_dirs >/dev/null
storage_copy_htaccess >/dev/null

for DIR in video/upload music/upload books/upload data_drive/public; do
    [ -d "$PROJECT_ROOT/$DIR" ] || { echo "missing real dir: $DIR" >&2; exit 1; }
    [ ! -L "$PROJECT_ROOT/$DIR" ] || { echo "unexpected symlink: $DIR" >&2; exit 1; }
done

storage_create_symlinks >/dev/null 2>&1 || true

for DIR in video/upload music/upload books/upload data_drive/public; do
    [ -d "$PROJECT_ROOT/$DIR" ] || { echo "dir removed: $DIR" >&2; exit 1; }
    [ ! -L "$PROJECT_ROOT/$DIR" ] || { echo "installer created symlink: $DIR" >&2; exit 1; }
done

for DIR in video/upload music/upload books/upload; do
    [ -f "$HDD_BASE/$DIR/.htaccess" ] || { echo "missing hardened .htaccess: $HDD_BASE/$DIR/.htaccess" >&2; exit 1; }
done
[ -f "$HDD_BASE/drive/public/.htaccess" ] || { echo "missing hardened drive .htaccess" >&2; exit 1; }

storage_verify >/dev/null || { echo "storage_verify rejected real dirs" >&2; exit 1; }

UNRELATED="$HDD_BASE/drive/private_admins"
rm -rf "$PROJECT_ROOT/video/upload"
ln -s "$UNRELATED" "$PROJECT_ROOT/video/upload"
storage_create_symlinks >/dev/null 2>&1 || true
[ "$(readlink "$PROJECT_ROOT/video/upload")" = "$UNRELATED" ] || {
    echo "installer overwrote an unrelated symlink" >&2
    exit 1
}

grep -Eq '^[[:space:]]*RewriteRule[[:space:]]+\^data_drive/public/\(\.\+\)\$[[:space:]]+drive/public\.php' \
    "$ROOT/.htaccess" || { echo "missing drive public rewrite" >&2; exit 1; }
[ -f "$ROOT/drive/public.php" ] || { echo "missing drive/public.php endpoint" >&2; exit 1; }

echo "storage zero-symlink: OK"
