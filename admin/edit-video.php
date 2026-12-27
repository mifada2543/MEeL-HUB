<?php
/**
 * @var \mysqli $conn
 */
include __DIR__ . '/../auth/config.php';
include __DIR__ . '/../auth/auth.php';
include_once __DIR__ . '/../modules/core/helpers.php';
require_once __DIR__ . '/../modules/core/japanese.php';
require_once __DIR__ . '/includes/media_editor.php';
meel_storage_guard();
$_EDIT_CONTEXT = $_EDIT_CONTEXT ?? 'admin';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login");
    exit();
}
$user_id = $_SESSION['user_id'];
$curr_role = get_user_role($conn, (int)$user_id);
$is_admin = is_admin($conn);
if ($curr_role === 'guest') {
    header("Location: ../");
    exit();
}
$edit_id = (int)($_GET['id'] ?? 0);
meel_editor_context_redirect('video', $edit_id, $is_admin, $_EDIT_CONTEXT);
$back_url = meel_back_url(
    $_EDIT_CONTEXT === 'admin' ? base_url('/admin/stats') : base_url('/profile/manage')
);
require_once __DIR__ . '/../modules/media/MediaAdminRepository.php';
require_once __DIR__ . '/../modules/transcoder/VideoRepairService.php';
$adminMedia = new MediaAdminRepository($conn);
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$video = $adminMedia->getMedia('video', $id);
if (!$video) {
    header("Location: ../err/?code=not_found");
    exit;
}
$is_owner = ((int)$video['user_id'] === (int)$user_id);
if (!$is_admin && !$is_owner) {
    header("Location: ../err/?code=denied");
    exit();
}
$status = "";
$error_message = "";
if (meel_post_upload_too_large()) {
    $error_message = meel_t('admin.edit_video_page.post_max_size', ['size' => ini_get('post_max_size')]);
}
$cfg = meel_editor_media_config('video');
$repairEditUrl = meel_base_url_path()
    . ($_EDIT_CONTEXT === 'admin' ? '/admin/edit-video' : '/profile/edit-video')
    . '?id=' . $id;
if (isset($_POST['request_video_repair'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_message = meel_t('admin.edit_video_page.csrf_invalid');
    } elseif (!($is_owner || $is_admin)) {
        $error_message = meel_t('admin.edit_video_page.repair_not_allowed');
    } else {
        try {
            $repairService = new VideoRepairService($conn);
            $requested = $repairService->requestRepair($id, (int)$user_id, $is_admin);
            if (!$requested['ok']) {
                $error_message = meel_t('admin.edit_video_page.repair_cannot_create', ['status' => (string)$requested['status']]);
            } else {
                log_activity($conn, (int)$user_id, 'request_video_repair', 'video', $id);
                header('Location: ' . $repairEditUrl);
                exit();
            }
        } catch (Throwable $e) {
            error_log('[MEeL] Request video repair failed: ' . $e->getMessage());
            $error_message = meel_t('admin.edit_video_page.repair_send_failed');
        }
    }
} elseif (isset($_POST['cancel_video_repair'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_message = meel_t('admin.edit_video_page.csrf_invalid');
    } elseif (!($is_owner || $is_admin)) {
        $error_message = meel_t('admin.edit_video_page.cancel_not_allowed');
    } else {
        try {
            $repairService = new VideoRepairService($conn);
            if (!$repairService->cancelRepairRequest($id, (int)$user_id, $is_admin)) {
                $error_message = meel_t('admin.edit_video_page.cancel_cannot');
            } else {
                log_activity($conn, (int)$user_id, 'cancel_video_repair', 'video', $id);
                header('Location: ' . $repairEditUrl);
                exit();
            }
        } catch (Throwable $e) {
            error_log('[MEeL] Cancel video repair failed: ' . $e->getMessage());
            $error_message = meel_t('admin.edit_video_page.cancel_failed');
        }
    }
} elseif (isset($_POST['update'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_message = meel_t('admin.edit_video_page.csrf_invalid');
    } else {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $old_thumb_name = $video['thumbnail'];
        $thumbnail_url = $old_thumb_name;
        $thumb_upload = meel_editor_upload_thumbnail($_FILES, $cfg, $title, $old_thumb_name, $error_message);
        $thumbnail_url = $thumb_upload['url'];
        if ($thumb_upload['error'] !== '') {
            $error_message = $thumb_upload['error'];
        }
        if ($title === '') {
            $error_message = meel_t('admin.edit_video_page.title_required');
        } elseif ($error_message === '') {
            $meta = merge_search_metadata((string)($video['search_metadata'] ?? ''), $title);
            if ($adminMedia->updateVideo($id, $title, $description, $thumbnail_url, $meta)) {
                $status = "success";
                $video['title'] = $title;
                $video['description'] = $description;
                $video['thumbnail'] = $thumbnail_url;
                if (
                    $thumbnail_url !== $old_thumb_name
                    && !empty($old_thumb_name)
                    && !meel_is_default_thumbnail($old_thumb_name)
                ) {
                    $old_path = meel_media_base_path('video') . '/thumbnail/' . basename($old_thumb_name);
                    if (is_file($old_path)) @unlink($old_path);
                    $old_sm = video_thumbnail_sm_name($old_thumb_name);
                    if ($old_sm !== '' && !meel_is_default_thumbnail($old_sm)) {
                        $old_sm_path = meel_media_base_path('video') . '/thumbnail/' . $old_sm;
                        if (is_file($old_sm_path)) @unlink($old_sm_path);
                    }
                }
            } else {
                $error_message = meel_t('admin.edit_video_page.save_failed');
            }
        }
        if ($error_message !== '' && $thumbnail_url !== $video['thumbnail']) {
            $orphan_thumb = meel_media_base_path('video') . '/thumbnail/' . basename($thumbnail_url);
            if (is_file($orphan_thumb)) {
                @unlink($orphan_thumb);
            }
        }
    }
}
$subtitle_manager_url = base_url('/' . ($_EDIT_CONTEXT === 'admin' ? 'admin' : 'profile') . '/subtitle?v=' . $id);
$record = $video;
$thumb_src = !empty($video['thumbnail'])
    ? video_thumbnail_url($video['thumbnail'], '../video/upload/thumbnail/', false)
    : '';
if ($thumb_src === '') {
    $thumb_src = '../assets/img/placeholder-video.svg';
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <?php
    $_META_TITLE = meel_t('admin.edit_video_page.meta_title');
    $_META_DESC = meel_t('admin.edit_video_page.meta_desc');
    include __DIR__ . '/../partials/link.php';
    ?>
    <link rel="stylesheet" href="../assets/css/shared/design-tokens.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/design-tokens.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/upload-form.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/upload-form.css') ?>">
    <?php meel_css_links('admin', '../assets/css/admin'); ?>
    <link rel="stylesheet" href="../assets/css/admin/edit/shared/main.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin/edit/shared/main.css') ?>">
    <link rel="stylesheet" href="../assets/css/admin/edit/video/main.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin/edit/video/main.css') ?>">
</head>

<body class="theme-video">
    <div class="page-wrap">
        <?php
        $page_title = meel_t('admin.edit_video_page.page_title');
        $media_type = 'video';
        include __DIR__ . '/header-admin.php';
        ?>
        <div class="edit-layout">
            <aside class="sidebar-panel">
                <div class="thumb-wrap" id="thumb-wrap">
                    <img src="<?= htmlspecialchars($thumb_src, ENT_QUOTES, 'UTF-8') ?>"
                        alt="<?= meel_te('admin.edit_video_page.alt_thumbnail', ['title' => $video['title']]) ?>"
                        class="thumb-img"
                        id="thumb-preview">
                    <div class="thumb-overlay">
                        <div class="thumb-overlay-icon">
                            <i data-lucide="image" style="width:22px;height:22px;color:#fff;"></i>
                        </div>
                        <div class="thumb-overlay-text"><?= meel_te('admin.edit_video_page.thumb_overlay') ?></div>
                    </div>
                    <span class="thumb-label" id="thumb-label"><?= meel_te('admin.edit_video_page.thumb_current') ?></span>
                    <span class="thumb-changed-badge" id="thumb-changed-badge"><?= meel_te('admin.edit_video_page.thumb_new') ?></span>
                </div>
                <?php include __DIR__ . '/partials/edit_media_uploader_card.php'; ?>
                <div class="meta-info">
                    <div class="meta-row">
                        <div class="meta-row-icon">
                            <i data-lucide="film" style="width:13px;height:13px;color:var(--accent)"></i>
                        </div>
                        <div>
                            <div class="meta-label"><?= meel_te('admin.edit_video_page.meta_video_title') ?></div>
                            <div class="meta-value" id="sidebar-title"><?= htmlspecialchars($video['title']) ?></div>
                        </div>
                    </div>
                    <div class="meta-row">
                        <div class="meta-row-icon">
                            <i data-lucide="calendar" style="width:13px;height:13px;color:var(--accent)"></i>
                        </div>
                        <div>
                            <div class="meta-label"><?= meel_te('admin.edit_video_page.meta_upload_date') ?></div>
                            <div class="meta-value"><?= !empty($video['upload_date']) ? date('d M Y', strtotime($video['upload_date'])) : '—' ?></div>
                        </div>
                    </div>
                </div>
                <?php include __DIR__ . '/partials/edit_media_stats.php'; ?>
                <div style="display:flex;flex-direction:column;gap:8px;margin-top:auto;">
                    <a href="<?= base_url('/video/watch?v=' . (int)$id) ?>" class="btn-secondary" style="justify-content:center;">
                        <i data-lucide="arrow-left" style="width:13px;height:13px;"></i> <?= meel_te('admin.edit_video_page.view_video') ?>
                    </a>
                    <?php if ($is_admin): ?>
                        <a href="." class="btn-secondary" style="justify-content:center;">
                            <i data-lucide="layout-dashboard" style="width:13px;height:13px;"></i> <?= meel_te('admin.edit_video_page.admin_dashboard') ?>
                        </a>
                    <?php else: ?>
                        <a href="../profile/<?= $_SESSION['username'] ?>" class="btn-secondary" style="justify-content:center;">
                            <i data-lucide="user" style="width:13px;height:13px;"></i> <?= meel_te('admin.edit_video_page.my_profile') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </aside>
            <section class="form-panel">
                <div class="form-header">
                    <div>
                        <h1 class="form-title"><?= meel_te('admin.edit_video_page.form_title') ?> <span><?= meel_te('admin.edit_video_page.form_title_accent') ?></span></h1>
                        <p class="form-subtitle"><?= $is_admin && !$is_owner ? meel_te('admin.edit_video_page.subtitle_admin', ['uploader' => $video['uploader']]) : meel_t('admin.edit_video_page.subtitle') ?></p>
                    </div>
                    <i data-lucide="video" style="width:36px;height:36px;color:var(--accent);opacity:.3;flex-shrink:0;margin-top:4px;"></i>
                </div>

                <?php if ($status === "success"): ?>
                    <div class="alert alert-success" style="margin-bottom:20px;">
                        <i data-lucide="check-circle" style="width:15px;height:15px;flex-shrink:0;"></i>
                        <?= meel_te('admin.edit_video_page.success_alert') ?>
                    </div>
                <?php endif; ?>
                <?php if ($error_message !== ""): ?>
                    <div class="alert alert-error" style="margin-bottom:20px;">
                        <i data-lucide="alert-triangle" style="width:15px;height:15px;flex-shrink:0;"></i>
                        <?= htmlspecialchars($error_message) ?>
                    </div>
                <?php endif; ?>
                <?php
                $encodeStatus = (string)($video['encode_status'] ?? 'ok');
                $encodeStatusLabels = [
                    'ok' => meel_t('admin.edit_video_page.encode_ok'),
                    'needs_repair' => meel_t('admin.edit_video_page.encode_needs_repair'),
                    'repairing' => meel_t('admin.edit_video_page.encode_repairing'),
                    'failed' => meel_t('admin.edit_video_page.encode_failed'),
                ];
                $encodeStatusLabel = $encodeStatusLabels[$encodeStatus] ?? $encodeStatus;
                $videoNeedsRepair = in_array($encodeStatus, ['needs_repair', 'repairing', 'failed'], true);
                $repairRequestStatus = (string)($video['repair_request_status'] ?? 'idle');
                $repairRequestLabels = [
                    'idle' => meel_t('admin.edit_video_page.repair_idle'),
                    'pending' => meel_t('admin.edit_video_page.repair_pending'),
                    'processing' => meel_t('admin.edit_video_page.repair_processing'),
                    'completed' => meel_t('admin.edit_video_page.repair_completed'),
                    'cancelled' => meel_t('admin.edit_video_page.repair_cancelled'),
                ];
                $repairRequestLabel = $repairRequestLabels[$repairRequestStatus] ?? meel_t('admin.edit_video_page.repair_idle');
                ?>
                <?php if ($is_owner || $is_admin): ?>
                    <section class="field-group" id="video-repair-request" style="margin-bottom:20px;padding:14px;border:1px solid var(--admin-border,rgba(255,255,255,.1));border-radius:12px;">
                        <label class="field-label"><?= meel_te('admin.edit_video_page.repair_label') ?></label>
                        <div style="font-size:12px;margin:6px 0 12px;color:var(--admin-muted);display:flex;flex-direction:column;gap:5px;">
                            <p class="m-0">
                                <strong><?= meel_te('admin.edit_video_page.status_video') ?></strong>
                                <span class="<?= $videoNeedsRepair ? 'text-yellow-400' : 'text-green-400' ?>">
                                    <?= htmlspecialchars($encodeStatusLabel, ENT_QUOTES, 'UTF-8') ?>
                                </span>
                                <span style="font-size:10px;"><?= htmlspecialchars($encodeStatus, ENT_QUOTES, 'UTF-8') ?></span>
                            </p>
                            <?php if ($videoNeedsRepair): ?>
                                <p class="m-0" style="color:#facc15;"><?= meel_te('admin.edit_video_page.needs_repair_hint') ?></p>
                            <?php endif; ?>
                            <p class="m-0">
                                <strong><?= meel_te('admin.edit_video_page.uploader_status') ?></strong>
                                <?= htmlspecialchars($repairRequestLabel, ENT_QUOTES, 'UTF-8') ?>
                            </p>
                            <?php if (!empty($video['repair_note'])): ?>
                                <p class="m-0" style="font-size:10px;"><?= meel_te('admin.edit_video_page.repair_note', ['note' => htmlspecialchars((string)$video['repair_note'], ENT_QUOTES, 'UTF-8')]) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($repairRequestStatus === 'completed' && !empty($video['repair_admin_comment'])): ?>
                            <p style="font-size:11px;margin:0 0 12px;color:var(--admin-muted);">
                                <?= meel_te('admin.edit_video_page.verify_video') ?> <?= htmlspecialchars((string)$video['repair_admin_comment'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        <?php endif; ?>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;">
                            <?php if (!in_array($repairRequestStatus, ['pending', 'processing'], true)): ?>
                                <form method="POST" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" name="request_video_repair" value="1" class="btn-secondary" id="repair-request-trigger">
                                        <i data-lucide="wrench" style="width:15px;height:15px;"></i> <?= meel_te('admin.edit_video_page.request_repair') ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($repairRequestStatus === 'pending'): ?>
                                <form method="POST" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" name="cancel_video_repair" value="1" class="btn-secondary">
                                        <?= meel_te('admin.edit_video_page.cancel_request') ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($repairRequestStatus === 'processing'): ?>
                                <span style="font-size:11px;color:var(--admin-muted);"><?= meel_te('admin.edit_video_page.processing_note') ?></span>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <form id="edit-form" method="POST" enctype="multipart/form-data" onsubmit="handleSubmit()" style="display:flex;flex-direction:column;gap:20px;flex:1;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
                    <input type="file" name="thumbnail"
                        accept=".jpg,.jpeg,.png,.webp,.gif,.avif,.bmp,.ico,image/*"
                        id="thumb-file-hidden" style="display:none">
                    <div class="field-group">
                        <label class="field-label" for="f-title"><?= meel_te('admin.edit_video_page.field_title') ?></label>
                        <input type="text" id="f-title" name="title" placeholder="<?= meel_te('admin.edit_video_page.title_placeholder') ?>"
                            required class="field-input"
                            value="<?= htmlspecialchars($video['title']) ?>"
                            oninput="document.getElementById('sidebar-title').textContent = this.value || '—'">
                    </div>
                    <div class="field-group" style="flex:1;display:flex;flex-direction:column;">
                        <label class="field-label" for="f-desc"><?= meel_te('admin.edit_video_page.field_desc') ?></label>
                        <textarea id="f-desc" name="description"
                            placeholder="<?= meel_te('admin.edit_video_page.desc_placeholder') ?>"
                            class="field-input" style="flex:1;min-height:120px;resize:none;"><?= htmlspecialchars($video['description'] ?? '') ?></textarea>
                    </div>
                    <div class="field-group" style="gap:10px;">
                        <label class="field-label"><?= meel_te('admin.edit_video_page.field_subtitle') ?></label>
                        <a class="btn-secondary" href="<?= htmlspecialchars($subtitle_manager_url, ENT_QUOTES, 'UTF-8') ?>" style="justify-content:center;">
                            <i data-lucide="captions" style="width:15px;height:15px;"></i> <?= meel_te('admin.edit_video_page.manage_subtitles') ?>
                        </a>
                    </div>
                    <div class="form-actions">
                        <button type="submit" name="update" id="btn-save" class="btn-primary">
                            <i data-lucide="save" style="width:15px;height:15px;"></i>
                            <?= meel_te('admin.edit_video_page.save') ?>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <?php $scripts_root = '../';
    include __DIR__ . '/../partials/scripts.php'; ?>
    <script src="../assets/js/admin/edit/video-repair-request.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/edit/video-repair-request.js') ?>"></script>
    <script src="../assets/js/admin/edit/shared/form.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/edit/shared/form.js') ?>"></script>
    <script src="../assets/js/admin/edit/shared/thumbnail.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/edit/shared/thumbnail.js') ?>"></script>
    <script src="../assets/js/admin/edit/shared/dragdrop.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/edit/shared/dragdrop.js') ?>"></script>
    <script src="../assets/js/admin/edit/video.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/edit/video.js') ?>"></script>
    <script src="../assets/js/shared/lang-dropdown.js?v=<?= filemtime(__DIR__ . '/../assets/js/shared/lang-dropdown.js') ?>"></script>
    <script>
        <?php if ($status === "success"): ?>
            Swal.fire({
                title: <?= json_encode(meel_t('admin.edit_video_page.success_title')) ?>,
                text: <?= json_encode(meel_t('admin.edit_video_page.success_text')) ?>,
                icon: 'success',
                confirmButtonColor: '#dc2626',
                background: '#0e1118',
                color: '#fff'
            });
        <?php endif; ?>
    </script>
</body>

</html>
<!-- reference build: MEeL-C8H11NO2 [1e3a187567818dfa] -->