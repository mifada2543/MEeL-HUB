#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)

# shellcheck source=common.sh
source "$HERE/common.sh"
# shellcheck source=../../lib/install/common.sh
source "$ROOT/lib/install/common.sh"
# shellcheck source=../../lib/install/runtime.sh
source "$ROOT/lib/install/runtime.sh"
# shellcheck source=../../lib/install/deps.sh
source "$ROOT/lib/install/deps.sh"
# shellcheck source=../../lib/install/apache.sh
source "$ROOT/lib/install/apache.sh"

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

PROJECT_ROOT="$TMP/project"
mkdir -p "$PROJECT_ROOT"
export PROJECT_ROOT
DRY_RUN=false
export DRY_RUN
APACHE_MODULES=""
export APACHE_MODULES
runtime_service_manager() {
    printf 'systemd\n'
}

MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true
export MEEL_INSTALL_SKIP_RUNTIME_SERVICES

if ! OUTPUT=$(deps_verify_apache 2>&1); then
    echo "dependency Apache verification failed instead of skipping" >&2
    printf '%s\n' "$OUTPUT" >&2
    exit 1
fi
case "$OUTPUT" in
    *"MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true"*"skipped"*) ;;
    *) echo "dependency Apache verification did not report skipping" >&2; exit 1 ;;
esac

if ! OUTPUT=$(apache_run 2>&1); then
    echo "Apache configuration step failed instead of skipping" >&2
    printf '%s\n' "$OUTPUT" >&2
    exit 1
fi
case "$OUTPUT" in
    *"MEEL_INSTALL_SKIP_RUNTIME_SERVICES=true"*"skipped"*) ;;
    *) echo "Apache configuration step did not report skipping" >&2; exit 1 ;;
esac

MEEL_INSTALL_SKIP_RUNTIME_SERVICES=false
export MEEL_INSTALL_SKIP_RUNTIME_SERVICES

if deps_verify_apache >/dev/null 2>&1; then
    echo "Apache verification passed without modules and without skip" >&2
    exit 1
fi

echo "runtime skip apache: OK"
