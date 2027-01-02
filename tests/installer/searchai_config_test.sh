#!/usr/bin/env bash
# reference build: MEeL-C₈H₁₁NO₂ [5bd901687962c729]
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

mkdir -p "$TMP/scripts" "$TMP/auth" "$TMP/assets/models/search" \
    "$TMP/tools/llama-vulkan/llama-b12774" "$TMP/tools/llama/llama-b12774"
cp "$ROOT/scripts/searchai.sh" "$TMP/scripts/searchai.sh"
printf 'stub\n' > "$TMP/assets/models/search/embeddinggemma-2-Q8_0.gguf"
printf 'stub\n' > "$TMP/assets/models/search/mmproj-embeddinggemma-2-Q8_0.gguf"
cat > "$TMP/auth/settings.php" <<'EOF'
<?php
define('MEEL_AI_MODE', 'vulkan');
define('MEEL_AI_DEVICE', 'Vulkan0');
EOF
cat > "$TMP/tools/llama-vulkan/llama-b12774/llama-server" <<'EOF'
#!/usr/bin/env bash
if [ "${1:-}" = --list-devices ]; then
    echo "Available devices:"
    echo "  Vulkan0: Test GPU"
    exit 0
fi
printf 'ICD=%s\n' "${VK_ICD_FILENAMES:-unset}"
printf '%s\n' "$@"
EOF
cat > "$TMP/tools/llama/llama-b12774/llama-server" <<'EOF'
#!/usr/bin/env bash
printf 'CPU\n'
printf '%s\n' "$@"
EOF
chmod +x "$TMP/tools/llama-vulkan/llama-b12774/llama-server" \
    "$TMP/tools/llama/llama-b12774/llama-server"

OUTPUT=$(bash "$TMP/scripts/searchai.sh" 2>/dev/null)
case "$OUTPUT" in
    *"ICD=unset"*) ;;
    *) echo "searchai masih mematok ICD: $OUTPUT" >&2; exit 1 ;;
esac
case "$OUTPUT" in
    *"--device"*"Vulkan0"*) ;;
    *) echo "searchai tidak memakai device tersimpan: $OUTPUT" >&2; exit 1 ;;
esac

OUTPUT=$(bash "$TMP/scripts/searchai.sh" --cpu 2>/dev/null)
case "$OUTPUT" in
    *"Vulkan0"*) echo "override --cpu masih membawa device Vulkan" >&2; exit 1 ;;
    *) ;;
esac

cat > "$TMP/auth/settings.php" <<'EOF'
<?php
define('MEEL_AI_MODE', 'vulkan');
define('MEEL_AI_DEVICE', 'Vulkan1');
EOF
if bash "$TMP/scripts/searchai.sh" >/dev/null 2>&1; then
    echo "device tersimpan yang hilang seharusnya ditolak" >&2
    exit 1
fi

cat > "$TMP/auth/settings.php" <<'EOF'
<?php
define('MEEL_AI_MODE', 'cpu');
define('MEEL_AI_DEVICE', '');
EOF
OUTPUT=$(bash "$TMP/scripts/searchai.sh" 2>/dev/null)
case "$OUTPUT" in
    CPU*) ;;
    *) echo "backend CPU tersimpan tidak dipakai: $OUTPUT" >&2; exit 1 ;;
esac
case "$OUTPUT" in
    *"--device"*|*"Vulkan"*) echo "mode CPU tersimpan membawa argumen Vulkan: $OUTPUT" >&2; exit 1 ;;
    *) ;;
esac

echo "searchai config: OK"
