#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

install_log_init() {
    local root="${PROJECT_ROOT:-$(pwd)}"
    INSTALL_LOG_DIR="${INSTALL_LOG_DIR:-$root/logs/installation}"
    INSTALL_LOG_TIME=$(date +%Y%m%d-%H%M%S)
    INSTALL_LOG_FILE="$INSTALL_LOG_DIR/install-$INSTALL_LOG_TIME.log"
    export INSTALL_LOG_DIR INSTALL_LOG_TIME INSTALL_LOG_FILE
    if [ "${DRY_RUN:-false}" = "true" ]; then
        return 0
    fi
    mkdir -p "$INSTALL_LOG_DIR" || return 1
    chmod 750 "$INSTALL_LOG_DIR" 2>/dev/null || true
    : > "$INSTALL_LOG_FILE" || return 1
    chmod 640 "$INSTALL_LOG_FILE" 2>/dev/null || true
    printf '# MEeL installer log\n# started: %s\n# mode: %s\n\n' \
        "$(date '+%Y-%m-%d %H:%M:%S')" "${MODE:-quick}" >> "$INSTALL_LOG_FILE"
}

install_log_attach() {
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    [ -n "${INSTALL_LOG_FILE:-}" ] || return 0
    [ -f "$INSTALL_LOG_FILE" ] || return 0
    exec > >(tee -a "$INSTALL_LOG_FILE") 2> >(tee -a "$INSTALL_LOG_FILE" >&2)
}

install_log_write() {
    local name="$1"
    shift
    [ -n "${INSTALL_LOG_DIR:-}" ] || return 0
    [ "${DRY_RUN:-false}" = "true" ] && return 0
    local target="$INSTALL_LOG_DIR/$name"
    mkdir -p "$INSTALL_LOG_DIR" 2>/dev/null || return 0
    printf '%s\n' "$@" > "$target" 2>/dev/null || return 0
    chmod 640 "$target" 2>/dev/null || true
}

install_log_note() {
    [ -n "${INSTALL_LOG_FILE:-}" ] || return 0
    [ -f "$INSTALL_LOG_FILE" ] || return 0
    printf '[%s] %s\n' "$(date '+%H:%M:%S')" "$*" >> "$INSTALL_LOG_FILE" 2>/dev/null || true
}

install_log_redact() {
    local text="$*"
    local secret
    for secret in "${DB_PASS:-}" "${ADMIN_PASS:-}" "${APP_USER_PASS:-}"; do
        [ -n "$secret" ] || continue
        text="${text//"$secret"/"***"}"
    done
    printf '%s\n' "$text"
}

install_log_command() {
    local desc="$1"
    shift
    install_log_note "command: $desc"
    install_log_note "exec: $(install_log_redact "$*")"
    local output rc
    output=$("$@" 2>&1)
    rc=$?
    [ -n "$output" ] && install_log_note "$(install_log_redact "$output")"
    if [ "$rc" -ne 0 ] && [ -n "$output" ]; then
        printf '%s\n' "$output" | tail -n 8 >&2
    fi
    return "$rc"
}
