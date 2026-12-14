#!/usr/bin/env bash
# shellcheck shell=bash
# shellcheck disable=SC2034

storage_create_dirs() {
    local base="${HDD_BASE:-}"
    local project_root="${PROJECT_ROOT:-}"
    [ -z "$base" ] && { log_fail "HDD_BASE not set"; return 1; }
    [ -z "$project_root" ] && { log_fail "PROJECT_ROOT not set"; return 1; }

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would create storage dirs under: $base"
        return 0
    fi

    log_step "Creating storage directories"
    mkdir -p \
        "$base/video/upload/video" \
        "$base/video/upload/thumbnail" \
        "$base/music/upload/file" \
        "$base/music/upload/thumbnail" \
        "$base/books/upload/manga" \
        "$base/books/upload/pdf" \
        "$base/books/upload/thumbnail" \
        "$base/drive/public" \
        "$base/drive/private_admins" \
        "$project_root/video/upload" \
        "$project_root/music/upload" \
        "$project_root/books/upload" \
        "$project_root/data_drive/public" \
        "$project_root/data_drive/private_admins"
    log_ok "Storage directories created at: $base"
}

storage_seed_default_thumbnail() {
    local base="${HDD_BASE:-}"
    local project_root="${PROJECT_ROOT:-}"
    [ -z "$base" ] || [ -z "$project_root" ] && { log_fail "storage_seed_default_thumbnail: base or project_root not set"; return 1; }
    local thumb_dir="$base/video/upload/thumbnail"
    local thumb_file="$thumb_dir/default_thumb.webp"
    local source="$project_root/assets/img/video0.webp"
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would seed default thumbnail: $thumb_file"
        return 0
    fi
    if [ -f "$thumb_file" ]; then
        log_verbose "Default thumbnail already present: $thumb_file"
        return 0
    fi
    if [ ! -f "$source" ] || [ ! -s "$source" ]; then
        log_warn "Default thumbnail source missing or empty: $source"
        log_warn "Fallback thumbnail will be seeded lazily at runtime."
        return 0
    fi
    if [ ! -d "$thumb_dir" ]; then
        log_warn "Video thumbnail directory missing: $thumb_dir"
        log_warn "Fallback thumbnail will be seeded lazily at runtime."
        return 0
    fi
    local tmp="$thumb_file.tmp.$$"
    if ! cp "$source" "$tmp" 2>/dev/null; then
        rm -f "$tmp" 2>/dev/null || true
        log_warn "Failed to stage default thumbnail in: $thumb_dir"
        log_warn "Fallback thumbnail will be seeded lazily at runtime."
        return 0
    fi
    if ! mv -f "$tmp" "$thumb_file" 2>/dev/null; then
        rm -f "$tmp" 2>/dev/null || true
        log_warn "Failed to install default thumbnail: $thumb_file"
        log_warn "Fallback thumbnail will be seeded lazily at runtime."
        return 0
    fi
    log_ok "Default thumbnail seeded: $thumb_file"
    return 0
}
storage_create_mount_marker() {
    local base="${HDD_BASE:-}"
    [ -z "$base" ] && return 1

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would create mount marker: $base/.meel_mount"
        return 0
    fi

    touch "$base/.meel_mount"
    log_ok "Volume marker .meel_mount created"
}
storage_copy_htaccess() {
    local base="${HDD_BASE:-}"
    local project_root="${PROJECT_ROOT:-}"
    [ -z "$base" ] || [ -z "$project_root" ] && { log_fail "storage_copy_htaccess: base or project_root not set"; return 1; }
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would copy .htaccess to storage targets"
        return 0
    fi
    local repo_htaccess="$project_root/data_drive/.htaccess"
    if [ ! -f "$repo_htaccess" ]; then
        log_fail "Source .htaccess not found: $repo_htaccess"
        return 1
    fi
    local target
    for target in \
        "$project_root/video/upload" \
        "$project_root/music/upload" \
        "$project_root/books/upload" \
        "$base/video/upload" \
        "$base/music/upload" \
        "$base/books/upload" \
        "$base/drive/public" \
        "$base/drive/private_admins"; do
        if [ -d "$target" ] && [ ! -f "$target/.htaccess" ]; then
            cp "$repo_htaccess" "$target/.htaccess" 2>/dev/null && \
                log_verbose "Copied .htaccess to $target" || \
                log_warn "Failed to copy .htaccess to $target"
        fi
    done
    local priv_htaccess="$base/drive/private_admins/.htaccess"
    if [ -d "$base/drive/private_admins" ] && [ ! -f "$priv_htaccess" ]; then
        cat > "$priv_htaccess" <<'HTEOF'
Options -Indexes
Require all denied
HTEOF
        log_verbose "Created deny .htaccess for private_admins"
    fi
    return 0
}
storage_create_symlinks() {
    local base="${HDD_BASE:-}"
    local project_root="${PROJECT_ROOT:-}"
    local module link
    [ -z "$base" ] || [ -z "$project_root" ] && return 1
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would ensure real dirs: video/upload, music/upload, books/upload, data_drive/public"
        return 0
    fi
    log_step "Ensuring storage directories (no symlinks)"
    for module in video music books; do
        link="$project_root/${module}/upload"
        if [ -L "$link" ]; then
            log_warn "${module}/upload is a symlink — left unchanged (installer never replaces symlinks)"
            continue
        fi
        mkdir -p "$link" "$base/${module}/upload"
        log_ok "Real dir: ${module}/upload (storage: $base/${module}/upload)"
    done
    local drive_target="$base/drive/public"
    local drive_link="$project_root/data_drive/public"
    if [ -L "$drive_link" ]; then
        log_warn "data_drive/public is a symlink — left unchanged"
    else
        mkdir -p "$drive_link" "$drive_target"
        log_ok "Real dir: data_drive/public (storage: $drive_target)"
    fi
    storage_copy_htaccess
}
storage_create_local_dirs() {
    local project_root="${PROJECT_ROOT:-}"

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would create local dirs: data_drive/public, data_drive/private_admins, temp, profile/upload"
        return 0
    fi
    mkdir -p \
        "$project_root/data_drive/public" \
        "$project_root/data_drive/private_admins" \
        "$project_root/temp" \
        "$project_root/profile/upload"
    log_ok "Local runtime directories created"
}
storage_set_permissions() {
    local base="${HDD_BASE:-}"
    local project_root="${PROJECT_ROOT:-}"
    [ -z "$base" ] || [ -z "$project_root" ] && return 1
    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would set storage permissions"
        return 0
    fi
    if [ "${CAN_ELEVATE:-true}" = "true" ] && id "${WEB_USER:-www-data}" >/dev/null 2>&1; then
        if confirm "Set storage ownership to ${WEB_USER}:${WEB_USER}?" Y; then
            $SUDO chown -R "${WEB_USER}:${WEB_USER}" \
                "$project_root/data_drive" \
                "$project_root/temp" \
                "$project_root/profile/upload" \
                "$base" 2>/dev/null || log_warn "chown failed — set manually"
            local perm_dir
            for perm_dir in \
                "$project_root/data_drive" \
                "$project_root/temp" \
                "$project_root/profile/upload" \
                "$base"; do
                [ -e "$perm_dir" ] || continue
                $SUDO find -P "$perm_dir" -type d -exec chmod 770 {} + 2>/dev/null || true
                $SUDO find -P "$perm_dir" -type f -exec chmod 640 {} + 2>/dev/null || true
            done
            log_ok "Storage ownership & permissions set"
        fi
    else
        log_warn "Cannot set permissions automatically — run manually:"
        log_info "  chown -R ${WEB_USER}:${WEB_USER} data_drive temp profile/upload $base"
        log_info "  find data_drive temp profile/upload $base -type d -exec chmod 770 {} +"
        log_info "  find data_drive temp profile/upload $base -type f -exec chmod 640 {} +"
    fi
    return 0
}
storage_verify() {
    local base="${HDD_BASE:-}"
    local project_root="${PROJECT_ROOT:-}"
    [ -z "$base" ] || [ -z "$project_root" ] && return 1

    if [ "${DRY_RUN:-false}" = "true" ]; then
        log_verbose "[DRY-RUN] Would verify storage setup"
        return 0
    fi
    log_step "Verifying storage setup"
    local failed=0
    local target expected ht subdir module u
    if [ ! -d "$base" ]; then
        log_fail "MEEL_HDD_BASE not a directory: $base"; failed=1
    elif [ ! -r "$base" ] || [ ! -w "$base" ]; then
        log_fail "MEEL_HDD_BASE not readable/writable: $base"; failed=1
    else
        log_ok "MEEL_HDD_BASE OK: $base"
    fi
    [ ! -f "$base/.meel_mount" ] && log_warn "Volume marker missing: $base/.meel_mount"

    for subdir in \
        "music/upload/file" \
        "music/upload/thumbnail" \
        "books/upload/pdf" \
        "books/upload/thumbnail"; do
        [ ! -d "$base/$subdir" ] && { log_fail "Required subdir missing: $base/$subdir"; failed=1; }
    done
    local default_thumb="$base/video/upload/thumbnail/default_thumb.webp"
    if [ ! -f "$default_thumb" ]; then
        log_warn "Default thumbnail missing: $default_thumb (will be seeded at runtime)"
    else
        log_ok "Default thumbnail OK: $default_thumb"
    fi
    for module in video music books; do
        local link="$project_root/${module}/upload"
        if [ -L "$link" ]; then
            target=$(readlink "$link")
            log_warn "${module}/upload is a legacy symlink → $target (endpoint PHP dipakai, symlink tidak wajib)"
            if [ ! -d "$link" ]; then
                log_fail "${module}/upload symlink target missing: $target"
                failed=1
            fi
        elif [ -d "$link" ]; then
            log_ok "${module}/upload is a real directory (no symlink)"
        else
            log_fail "${module}/upload missing: $link"
            failed=1
        fi
    done
    for u in drive/public drive/private_admins; do
        if [ ! -d "$base/$u" ]; then
            log_fail "Required storage dir missing: $base/$u"
            failed=1
        fi
    done
    for u in books/upload music/upload video/upload; do
        ht="$project_root/$u/.htaccess"
        if [ ! -f "$ht" ]; then
            log_fail "$u/.htaccess missing"; failed=1
        elif ! grep -q "php_flag engine off" "$ht" || ! grep -q "ForceType" "$ht" || ! grep -q "Options -Indexes" "$ht"; then
            log_fail "$u/.htaccess missing required directives"; failed=1
        else
            log_ok "$u/.htaccess OK"
        fi
    done
    return $failed
}
storage_run() {
    storage_create_dirs || { log_fail "storage_create_dirs failed"; return 1; }
    storage_seed_default_thumbnail || { log_fail "storage_seed_default_thumbnail failed"; return 1; }
    storage_create_mount_marker || { log_fail "storage_create_mount_marker failed"; return 1; }
    storage_copy_htaccess || { log_fail "storage_copy_htaccess failed"; return 1; }
    storage_create_symlinks || { log_fail "storage_create_symlinks failed"; return 1; }
    storage_create_local_dirs || { log_fail "storage_create_local_dirs failed"; return 1; }
    storage_set_permissions || { log_fail "storage_set_permissions failed"; return 1; }
    storage_verify || { log_fail "storage_verify failed"; return 1; }
}
if [ -n "${BASH_VERSION:-}" ]; then
    export -f storage_create_dirs storage_create_mount_marker storage_copy_htaccess 2>/dev/null || true
    export -f storage_create_symlinks storage_create_local_dirs storage_set_permissions 2>/dev/null || true
    export -f storage_seed_default_thumbnail storage_verify storage_run 2>/dev/null || true
fi