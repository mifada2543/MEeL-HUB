#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

UI_WIDTH="${UI_WIDTH:-58}"

ui_no_color() {
    [ "${UI_NO_COLOR:-0}" = "1" ] || [ "${NO_COLOR:-}" != "" ]
}

ui_paint() {
    local color="$1"
    shift
    if ui_no_color; then
        printf '%s' "$*"
    else
        printf '%b%s%b' "$color" "$*" "$C_RESET"
    fi
}

ui_rule() {
    local char="${1:-─}"
    local line=""
    local i
    for ((i = 0; i < UI_WIDTH; i++)); do
        line+="$char"
    done
    printf '%s\n' "$line"
}

ui_box() {
    local title="$1"
    local subtitle="${2:-}"
    local pad
    ui_rule "═"
    pad=$(( (UI_WIDTH - ${#title}) / 2 ))
    [ "$pad" -lt 0 ] && pad=0
    printf '%*s%s\n' "$pad" '' "$(ui_paint "$C_BOLD" "$title")"
    if [ -n "$subtitle" ]; then
        pad=$(( (UI_WIDTH - ${#subtitle}) / 2 ))
        [ "$pad" -lt 0 ] && pad=0
        printf '%*s%s\n' "$pad" '' "$(ui_paint "$C_DIM" "$subtitle")"
    fi
    ui_rule "═"
}

ui_section() {
    printf '\n%s %s\n' "$(ui_paint "$C_CYAN" "==>")" "$(ui_paint "$C_BOLD" "$1")"
}

ui_state_tag() {
    case "$1" in
        AVAILABLE) ui_paint "$C_GREEN" "AVAILABLE" ;;
        READY) ui_paint "$C_GREEN" "READY" ;;
        MISSING) ui_paint "$C_RED" "MISSING" ;;
        FAILED) ui_paint "$C_RED" "FAILED" ;;
        INACTIVE) ui_paint "$C_YELLOW" "INACTIVE" ;;
        INCOMPATIBLE) ui_paint "$C_RED" "INCOMPATIBLE" ;;
        WARNING) ui_paint "$C_YELLOW" "WARNING" ;;
        UNKNOWN) ui_paint "$C_DIM" "UNKNOWN" ;;
        SKIPPED) ui_paint "$C_DIM" "SKIPPED" ;;
        RUNNING) ui_paint "$C_CYAN" "RUNNING" ;;
        DONE) ui_paint "$C_GREEN" "DONE" ;;
        WAITING) ui_paint "$C_DIM" "WAITING" ;;
        *) printf '%s' "$1" ;;
    esac
}

ui_row() {
    local label="$1"
    local value="$2"
    local state="${3:-}"
    printf '  %-18s %-24s %s\n' "$label" "$value" "$(ui_state_tag "$state")"
}

ui_kv() {
    printf '  %-18s %s\n' "$1" "$2"
}

ui_note() {
    printf '  %s %s\n' "$(ui_paint "$C_DIM" "•")" "$1"
}

ui_stage() {
    local number="$1" total="$2" name="$3" state="$4" duration="${5:-}"
    printf '  [%s/%s] %-30s %s %s\n' "$number" "$total" "$name" "$(ui_state_tag "$state")" "$duration"
}

ui_plan_line() {
    local marker="$1"
    local text="$2"
    local color="$C_RESET"
    case "$marker" in
        "+") color="$C_GREEN" ;;
        "~") color="$C_YELLOW" ;;
        "=") color="$C_DIM" ;;
        "!") color="$C_RED" ;;
    esac
    printf '  %s %s\n' "$(ui_paint "$color" "$marker")" "$text"
}
