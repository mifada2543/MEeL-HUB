#!/usr/bin/env bash
# Regression test: llama-server AI add-on is downloaded on demand from the
# manifest, checksum-verified, and only its keep-list is installed.
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/deps.sh
source "$ROOT/lib/install/deps.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

ASSET_DIR="$TMP/assets"
PROJECT_ROOT="$TMP/project"
DEST_REL="tools/llama/llama-b12774"
mkdir -p "$ASSET_DIR" "$PROJECT_ROOT/tools/llama" "$TMP/pkg/llama-b12774"
export PROJECT_ROOT
export AI_DOWNLOAD_BASE="file://$ASSET_DIR"
export AI_MODE=cpu

ASSET="llama-b12774-bin-ubuntu-x64.tar.gz"
FILES="llama-server libllama-server-impl.so libllama-common.so.1 libmtmd.so.1 libllama.so.1 libggml.so.1 libggml-base.so.1 libggml-cpu-x64.so LICENSE"

cat > "$TMP/pkg/llama-b12774/llama-server" <<'EOF'
#!/usr/bin/env bash
echo "version: test-b12774"
EOF
chmod +x "$TMP/pkg/llama-b12774/llama-server"
for f in $FILES; do
    [ "$f" = "llama-server" ] && continue
    printf 'stub %s\n' "$f" > "$TMP/pkg/llama-b12774/$f"
done
# File yang tidak termasuk keep-list harus diabaikan.
printf 'stub\n' > "$TMP/pkg/llama-b12774/llama-cli"

tar -czf "$ASSET_DIR/$ASSET" -C "$TMP/pkg" llama-b12774
EXPECTED="$(deps_sha256 "$ASSET_DIR/$ASSET")"

MANIFEST="$PROJECT_ROOT/tools/llama/manifest.json" ASSET="$ASSET" EXPECTED="$EXPECTED" \
DEST_REL="$DEST_REL" FILES="$FILES" php -r '
    file_put_contents(getenv("MANIFEST"), json_encode([
        "modes" => ["cpu" => [
            "asset" => getenv("ASSET"),
            "sha256" => getenv("EXPECTED"),
            "size" => 1234,
            "dest" => getenv("DEST_REL"),
            "files" => preg_split("/\s+/", getenv("FILES")),
        ]],
    ]));
'

# Dry-run must not download or install anything.
DRY_ROOT="$TMP/dry-project"
mkdir -p "$DRY_ROOT/tools/llama"
cp "$PROJECT_ROOT/tools/llama/manifest.json" "$DRY_ROOT/tools/llama/manifest.json"
DRY_RUN=true PROJECT_ROOT="$DRY_ROOT" deps_install_ai cpu >/dev/null
[ ! -e "$DRY_ROOT/$DEST_REL" ] || { echo "dry-run memasang binary" >&2; exit 1; }

DEST="$PROJECT_ROOT/$DEST_REL"
deps_install_ai cpu
[ -x "$DEST/llama-server" ] || { echo "llama-server tidak terpasang" >&2; exit 1; }
[ "$("$DEST/llama-server" --version)" = "version: test-b12774" ] || { echo "versi llama-server salah" >&2; exit 1; }
[ -e "$DEST/libggml-cpu-x64.so" ] || { echo "backend CPU tidak ikut terpasang" >&2; exit 1; }
[ ! -e "$DEST/llama-cli" ] || { echo "file di luar keep-list ikut terpasang" >&2; exit 1; }

# Idempotent: installing again must not fail.
deps_install_ai cpu

# Tampered asset must be rejected and must not leave a partial install.
rm -rf "$DEST"
printf 'tampered\n' >> "$ASSET_DIR/$ASSET"
if deps_install_ai cpu; then
    echo "checksum rusak seharusnya ditolak" >&2
    exit 1
fi
[ ! -e "$DEST/llama-server" ] || { echo "binary rusak tetap terpasang" >&2; exit 1; }

# --with-ai=none must do nothing.
AI_MODE=none deps_install_ai none >/dev/null

echo "ai installer: OK"
