#!/usr/bin/env bash
set -euo pipefail

HERE=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

for TEST in \
    fpm_detection_test.sh \
    database_admin_test.sh \
    migration_version_failure_test.sh \
    plan_test.sh \
    settings_overwrite_test.sh \
    dry_run_test.sh \
    preflight_test.sh \
    runtime_skip_apache_test.sh \
    runtime_skip_database_test.sh \
    state_resume_test.sh \
    secret_redaction_test.sh \
    migration_strict_test.sh \
    storage_no_symlink_test.sh \
    hardening_missing_dirs_test.sh \
    log_placeholders_test.sh \
    ytdlp_install_test.sh \
    ai_install_test.sh \
    ai_hardware_test.sh \
    config_ai_test.sh \
    searchai_config_test.sh \
    backup_script_test.sh \
    deployment_safety_test.sh \
    install_clean_test.sh; do
    echo "==> $TEST"
    bash "$HERE/$TEST"
done
