#!/usr/bin/env bash
# reference build: MEeL-C₈H₁₁NO₂ [5ff01e1c7d64e884]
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
mkdir -p "$ASSET_DIR"
export AI_DOWNLOAD_BASE="file://$ASSET_DIR"
export DRY_RUN=false

make_asset() {
    local mode="$1" asset="$2" devices="$3"
    local build="$TMP/build-$mode-$(date +%s%N)" pkg
    pkg="$build/llama-b12774"
    mkdir -p "$pkg"
    cat > "$pkg/llama-server" <<EOF
#!/usr/bin/env bash
case "\${1:-}" in
    --version) echo "version: test-b12774" ;;
    --list-devices)
        echo "Available devices:"
        printf '%s\n' "$devices"
        ;;
esac
EOF
    chmod +x "$pkg/llama-server"
    local files="llama-server libllama-server-impl.so libllama-common.so.1 libmtmd.so.1 libllama.so.1 libggml.so.1 libggml-base.so.1 libggml-cpu-x64.so"
    if [ "$mode" = vulkan ]; then
        files="$files libggml-vulkan.so"
    fi
    local file
    for file in $files; do
        [ "$file" = llama-server ] && continue
        printf 'stub\n' > "$pkg/$file"
    done
    printf 'stub\n' > "$pkg/LICENSE"
    tar -czf "$ASSET_DIR/$asset" -C "$build" llama-b12774
    printf '%s' "$(deps_sha256 "$ASSET_DIR/$asset")"
}

CPU_ASSET="test-cpu.tar.gz"
VULKAN_ASSET="test-vulkan.tar.gz"
NO_GPU_ASSET="test-vulkan-nogpu.tar.gz"
CPU_SHA="$(make_asset cpu "$CPU_ASSET" "  (none)")"
VULKAN_SHA="$(make_asset vulkan "$VULKAN_ASSET" "  Vulkan0: Test GPU")"
NO_GPU_SHA="$(make_asset vulkan "$NO_GPU_ASSET" "  (none)")"

write_manifest() {
    local project_root="$1" vulkan_asset="$2" vulkan_sha="$3"
    mkdir -p "$project_root/tools/llama"
    MANIFEST="$project_root/tools/llama/manifest.json" \
    CPU_ASSET="$CPU_ASSET" CPU_SHA="$CPU_SHA" \
    VULKAN_ASSET="$vulkan_asset" VULKAN_SHA="$vulkan_sha" \
    php -r '
        $files = ["llama-server", "libllama-server-impl.so", "libllama-common.so.1", "libmtmd.so.1", "libllama.so.1", "libggml.so.1", "libggml-base.so.1", "libggml-cpu-x64.so", "LICENSE"];
        $vulkanFiles = $files;
        array_splice($vulkanFiles, 8, 0, "libggml-vulkan.so");
        file_put_contents(getenv("MANIFEST"), json_encode(["modes" => [
            "cpu" => [
                "asset" => getenv("CPU_ASSET"),
                "sha256" => getenv("CPU_SHA"),
                "size" => 1,
                "dest" => "tools/llama/llama-b12774",
                "files" => $files,
            ],
            "vulkan" => [
                "asset" => getenv("VULKAN_ASSET"),
                "sha256" => getenv("VULKAN_SHA"),
                "size" => 1,
                "dest" => "tools/llama-vulkan/llama-b12774",
                "files" => $vulkanFiles,
            ],
        ]]));
    '
}

ai_vulkan_candidate() {
    return 0
}

PROJECT_ROOT="$TMP/project-auto"
write_manifest "$PROJECT_ROOT" "$VULKAN_ASSET" "$VULKAN_SHA"
export PROJECT_ROOT
deps_install_ai auto
[ "${AI_RESOLVED_MODE:-}" = vulkan ] || {
    echo "auto seharusnya memilih Vulkan: ${AI_RESOLVED_MODE:-}" >&2
    exit 1
}
[ "${AI_DEVICE:-}" = Vulkan0 ] || {
    echo "device Vulkan tidak tersimpan: ${AI_DEVICE:-}" >&2
    exit 1
}
[ -x "$PROJECT_ROOT/tools/llama-vulkan/llama-b12774/llama-server" ] || {
    echo "backend Vulkan tidak terpasang" >&2
    exit 1
}

PROJECT_ROOT="$TMP/project-fallback"
write_manifest "$PROJECT_ROOT" "$NO_GPU_ASSET" "$NO_GPU_SHA"
export PROJECT_ROOT
deps_install_ai auto
[ "${AI_RESOLVED_MODE:-}" = cpu ] || {
    echo "auto tanpa GPU seharusnya memakai CPU: ${AI_RESOLVED_MODE:-}" >&2
    exit 1
}
[ -x "$PROJECT_ROOT/tools/llama/llama-b12774/llama-server" ] || {
    echo "backend CPU tidak terpasang" >&2
    exit 1
}
[ ! -e "$PROJECT_ROOT/tools/llama-vulkan/llama-b12774/llama-server" ] || {
    echo "backend Vulkan gagal tetap terpasang" >&2
    exit 1
}

PROJECT_ROOT="$TMP/project-explicit"
write_manifest "$PROJECT_ROOT" "$NO_GPU_ASSET" "$NO_GPU_SHA"
export PROJECT_ROOT
if deps_install_ai vulkan; then
    echo "mode vulkan eksplisit seharusnya gagal tanpa perangkat" >&2
    exit 1
fi
[ ! -e "$PROJECT_ROOT/tools/llama-vulkan/llama-b12774/llama-server" ] || {
    echo "mode vulkan eksplisit tetap memasang binary tanpa perangkat" >&2
    exit 1
}

ai_vulkan_candidate() {
    return 1
}
PROJECT_ROOT="$TMP/project-explicit-nogpu"
write_manifest "$PROJECT_ROOT" "$VULKAN_ASSET" "$VULKAN_SHA"
export PROJECT_ROOT
if deps_install_ai vulkan; then
    echo "mode vulkan eksplisit lolos tanpa kandidat Vulkan" >&2
    exit 1
fi
[ ! -e "$PROJECT_ROOT/tools/llama-vulkan/llama-b12774/llama-server" ] || {
    echo "kandidat Vulkan kosong tetap memasang binary" >&2
    exit 1
}
if AI_MODE=vulkan deps_offer_ai >/dev/null 2>&1; then
    echo "deps_offer_ai menelan kegagalan Vulkan eksplisit" >&2
    exit 1
fi

AI_MODE=none deps_install_ai none >/dev/null
[ "${AI_RESOLVED_MODE:-}" = none ] || {
    echo "mode none tidak mengosongkan resolved mode" >&2
    exit 1
}

echo "ai hardware selection: OK"
