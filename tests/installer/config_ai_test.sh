#!/usr/bin/env bash
# reference build: MEeL-C₈H₁₁NO₂ [b34f613846eebc5b]
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

SETTINGS="$TMP/settings.php"
grep -vE "^define\('MEEL_AI_(MODE|DEVICE)'" "$ROOT/auth/settings.example.php" > "$SETTINGS"
php "$ROOT/lib/install/php/ConfigPatcher.php" \
    --settings="$SETTINGS" \
    --ai=vulkan \
    --ai-device=Vulkan0 >/dev/null

SETTINGS="$SETTINGS" php -r '
    require getenv("SETTINGS");
    if (constant("MEEL_AI_MODE") !== "vulkan" || constant("MEEL_AI_DEVICE") !== "Vulkan0") { exit(1); }
    if (!defined("MEEL_EMBEDDING_URL")) { exit(2); }
    if ((float) constant("MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE") !== 0.7) { exit(3); }
'
php "$ROOT/lib/install/php/ConfigPatcher.php" \
    --settings="$SETTINGS" \
    --ai=none >/dev/null
SETTINGS="$SETTINGS" php -r '
    require getenv("SETTINGS");
    if (constant("MEEL_AI_MODE") !== "none" || constant("MEEL_AI_DEVICE") !== "") { exit(1); }
    if (defined("MEEL_EMBEDDING_URL")) { exit(2); }
    if (defined("MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE")) { exit(3); }
'

RESUME="$TMP/resume"
mkdir -p "$RESUME/auth" "$RESUME/lib/install/php" "$RESUME/tools/llama/llama-b12774"
grep -vE "^define\('MEEL_AI_(MODE|DEVICE)'" "$ROOT/auth/settings.example.php" > "$RESUME/auth/settings.php"
cp "$ROOT/lib/install/php/ConfigPatcher.php" "$RESUME/lib/install/php/ConfigPatcher.php"
cat > "$RESUME/tools/llama/llama-b12774/llama-server" <<'EOF'
#!/usr/bin/env bash
if [ "${1:-}" = --version ]; then echo "version: test-b12774"; exit 0; fi
exit 1
EOF
chmod +x "$RESUME/tools/llama/llama-b12774/llama-server"
(
    cd "$RESUME"
    source "$ROOT/lib/install/common.sh"
    source "$ROOT/lib/install/ai.sh"
    source "$ROOT/lib/install/config.sh"
    PROJECT_ROOT="$RESUME" AI_MODE_SET=true AI_MODE=auto AI_RESOLVED_MODE="" AI_DEVICE="" \
    PHP_BIN="$(command -v php)" config_patch_settings >/dev/null
)
SETTINGS="$RESUME/auth/settings.php" php -r '
    require getenv("SETTINGS");
    if (constant("MEEL_AI_MODE") !== "cpu" || constant("MEEL_AI_DEVICE") !== "") { exit(1); }
'

echo "config ai: OK"
