#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

state_file() {
    printf '%s/state.env\n' "${INSTALL_LOG_DIR:-${PROJECT_ROOT:-$(pwd)}/logs/installation}"
}

state_set() {
    local key="$1" value="$2" file
    file=$(state_file)
    mkdir -p "$(dirname "$file")" 2>/dev/null || return 0
    if [ -f "$file" ]; then
        grep -v "^${key}=" "$file" > "$file.tmp" 2>/dev/null || true
        mv "$file.tmp" "$file" 2>/dev/null || true
    fi
    printf '%s=%s\n' "$key" "$value" >> "$file"
    chmod 640 "$file" 2>/dev/null || true
}

state_get() {
    local key="$1" file value
    file=$(state_file)
    [ -f "$file" ] || return 1
    value=$(grep "^${key}=" "$file" 2>/dev/null | tail -n1 | cut -d= -f2-)
    [ -n "$value" ] || return 1
    printf '%s\n' "$value"
}

state_init() {
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    local file
    file=$(state_file)
    rm -f "$file"
    state_set "MODE" "${MODE:-quick}"
    state_set "STARTED" "$(date '+%Y-%m-%d %H:%M:%S')"
}

state_mark_done() {
    local step="$1" name="$2"
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    state_set "LAST_DONE_STEP" "$step"
    state_set "LAST_DONE_NAME" "$name"
    state_set "LAST_DONE_AT" "$(date '+%Y-%m-%d %H:%M:%S')"
    install_log_note "stage done: $step $name"
}

state_mark_failed() {
    local step="$1" name="$2" reason="$3"
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    state_set "FAILED_STEP" "$step"
    state_set "FAILED_NAME" "$name"
    state_set "FAILED_REASON" "$reason"
    install_log_note "stage failed: $step $name ($reason)"
}

state_clear_failure() {
    local file
    file=$(state_file)
    [ -f "$file" ] || return 0
    grep -v -E '^(FAILED_STEP|FAILED_NAME|FAILED_REASON)=' "$file" > "$file.tmp" 2>/dev/null || true
    mv "$file.tmp" "$file" 2>/dev/null || true
}

state_resume_step() {
    local last
    last=$(state_get "LAST_DONE_STEP") || return 1
    [[ "$last" =~ ^[1-7]$ ]] || return 1
    printf '%s\n' $((last + 1))
}

state_show_failure() {
    local step name reason
    step=$(state_get "FAILED_STEP" 2>/dev/null || true)
    [ -n "$step" ] || return 0
    name=$(state_get "FAILED_NAME" 2>/dev/null || true)
    reason=$(state_get "FAILED_REASON" 2>/dev/null || true)
    ui_box "INSTALASI TERHENTI"
    ui_kv "Tahap gagal" "${name:-tidak diketahui} ($step)"
    ui_kv "Sebab" "${reason:-tidak diketahui}"
    ui_note "Tidak ada reset database atau penghapusan media."
    ui_note "Jalankan ./install.sh --resume untuk melanjutkan, atau --step=$step."
}

if [ -n "${BASH_VERSION:-}" ]; then
    export -f state_file state_set state_get state_init 2>/dev/null || true
    export -f state_mark_done state_mark_failed state_clear_failure state_resume_step state_show_failure 2>/dev/null || true
fi
