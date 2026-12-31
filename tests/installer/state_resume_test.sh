#!/usr/bin/env bash
# shellcheck disable=SC2034
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/ui.sh
source "$ROOT/lib/install/ui.sh"
# shellcheck source=../../lib/install/log.sh
source "$ROOT/lib/install/log.sh"
# shellcheck source=../../lib/install/state.sh
source "$ROOT/lib/install/state.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
mkdir -p "$PROJECT_ROOT"
export PROJECT_ROOT
INSTALL_LOG_DIR="$TMP/logs"
export INSTALL_LOG_DIR
DRY_RUN=false
export DRY_RUN
MODE=quick
UI_NO_COLOR=1
export UI_NO_COLOR

state_init >/dev/null
[ -f "$INSTALL_LOG_DIR/state.env" ] || { echo "state file missing" >&2; exit 1; }

state_mark_done 3 "Application Config"
[ "$(state_resume_step)" = "4" ] || { echo "resume step wrong" >&2; exit 1; }

state_mark_failed 4 "Storage" "disk full"
FAIL=$(state_get FAILED_REASON)
[ "$FAIL" = "disk full" ] || { echo "failure reason missing" >&2; exit 1; }
OUTPUT=$(state_show_failure)
case "$OUTPUT" in
    *"Storage"*) ;;
    *) echo "failure screen lacks stage" >&2; exit 1 ;;
esac

state_clear_failure
if state_get FAILED_REASON >/dev/null 2>&1; then
    echo "failure state not cleared" >&2
    exit 1
fi

state_init >/dev/null
state_mark_done 7 "Database Migrations"
[ "$(state_resume_step)" = "8" ] || { echo "second resume step wrong" >&2; exit 1; }

state_mark_done 8 "Deployment Verification"
if state_resume_step >/dev/null 2>&1; then
    echo "completed install must not resume" >&2
    exit 1
fi
state_init >/dev/null
if state_resume_step >/dev/null 2>&1; then
    echo "fresh install did not reset previous checkpoint" >&2
    exit 1
fi
state_set "LAST_DONE_STEP" "abc"
if state_resume_step >/dev/null 2>&1; then
    echo "non-numeric checkpoint accepted" >&2
    exit 1
fi
state_init >/dev/null
state_set "LAST_DONE_STEP" "0"
if state_resume_step >/dev/null 2>&1; then
    echo "out-of-range checkpoint accepted" >&2
    exit 1
fi
state_init >/dev/null
state_mark_done 7 "Database Migrations"
[ "$(state_resume_step)" = "8" ] || { echo "third resume step wrong" >&2; exit 1; }

PERMS=$(stat -c '%a' "$INSTALL_LOG_DIR/state.env")
[ "$PERMS" = "640" ] || { echo "state permissions: $PERMS" >&2; exit 1; }

echo "state resume: OK"
