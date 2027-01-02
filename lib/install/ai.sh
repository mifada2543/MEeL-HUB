#!/usr/bin/env bash
# reference build: MEeL-C₈H₁₁NO₂ [36e3990caa4ff279]
# shellcheck shell=bash
# shellcheck disable=SC2034

ai_platform_supported() {
    case "$(uname -m 2>/dev/null)" in
        x86_64|amd64) return 0 ;;
        *) return 1 ;;
    esac
}

ai_vulkan_candidate() {
    ai_platform_supported || return 1

    local has_loader=false
    if command -v ldconfig >/dev/null 2>&1 \
        && ldconfig -p 2>/dev/null | grep -qE 'libvulkan\.so\.1([[:space:]]|$)'; then
        has_loader=true
    fi
    if [ "$has_loader" = "false" ]; then
        compgen -G '/usr/lib/*/libvulkan.so.1' >/dev/null 2>&1 && has_loader=true
    fi
    [ "$has_loader" = "true" ] || return 1

    if ! compgen -G '/usr/share/vulkan/icd.d/*.json' >/dev/null 2>&1 \
        && ! compgen -G '/usr/local/share/vulkan/icd.d/*.json' >/dev/null 2>&1 \
        && ! compgen -G '/etc/vulkan/icd.d/*.json' >/dev/null 2>&1; then
        return 1
    fi

    compgen -G '/dev/dri/renderD*' >/dev/null 2>&1
}

ai_vulkan_devices() {
    local binary="$1" output
    output="$("$binary" --list-devices 2>/dev/null)" || return 1
    printf '%s\n' "$output" \
        | awk '/^[[:space:]]*Vulkan[0-9]+:/ { sub(/:$/, "", $1); print $1 }'
}

ai_validate_dir() {
    local dir="$1" mode="$2"
    [ -x "$dir/llama-server" ] || return 1
    "$dir/llama-server" --version >/dev/null 2>&1 || return 1
    if [ "$mode" = "vulkan" ]; then
        local devices
        devices="$(ai_vulkan_devices "$dir/llama-server")" || return 1
        [ -n "$devices" ] || return 1
        printf '%s\n' "$devices"
    fi
    return 0
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f ai_platform_supported ai_vulkan_candidate ai_vulkan_devices ai_validate_dir 2>/dev/null || true
fi
