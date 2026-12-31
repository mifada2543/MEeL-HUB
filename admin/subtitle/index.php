<?php
/* reference build: MEeL-C8H11NO2 [bd5706c440091d12] */
require_once __DIR__ . '/../../modules/core/helpers.php';
meel_boot_session();
require_once __DIR__ . '/../../auth/config.php';
require_once __DIR__ . '/../../auth/auth.php';
require_once __DIR__ . '/../../modules/media/MediaAdminRepository.php';
$_SUBTITLE_CONTEXT = $_SUBTITLE_CONTEXT ?? 'admin';
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . base_url('/auth/login'));
    exit;
}
$user_id = (int)$_SESSION['user_id'];
$is_admin = is_admin($conn);
$video_id = (int)($_GET['v'] ?? 0);
if ($video_id <= 0) {
    header('Location: ' . base_url('/video/beranda'));
    exit;
}
if ($_SUBTITLE_CONTEXT === 'admin' && !$is_admin) {
    header('Location: ' . base_url('/profile/subtitle?v=' . $video_id));
    exit;
}
if ($_SUBTITLE_CONTEXT === 'owner' && $is_admin) {
    header('Location: ' . base_url('/admin/subtitle?v=' . $video_id));
    exit;
}
$adminMedia = new MediaAdminRepository($conn);
$video = $adminMedia->getMedia('video', $video_id);
if (!$video) {
    header('Location: ' . base_url('/err/?code=not_found'));
    exit;
}
$is_owner = (int)$video['user_id'] === $user_id;
if (!$is_admin && !$is_owner) {
    header('Location: ' . base_url('/err/?code=denied'));
    exit;
}
$context = $_SUBTITLE_CONTEXT === 'admin' ? 'admin' : 'profile';
$edit_video_url = base_url('/' . $context . '/edit-video?id=' . $video_id);
$edit_url = base_url('/' . $context . '/subtitle/edit?v=' . $video_id);
$error_message = '';
$status = '';
if (isset($_POST['delete_subtitle_lang'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_message = meel_t('admin.subtitle_page.csrf_invalid');
    } else {
        $lang = meel_video_subtitle_language((string)$_POST['delete_subtitle_lang']);
        $path = meel_video_subtitle_path($video, $lang);
        if (meel_video_subtitle_language((string)$_POST['delete_subtitle_lang']) === (string)$_POST['delete_subtitle_lang'] && is_file($path) && @unlink($path)) {
            log_activity($conn, $user_id, 'delete_video_subtitle', 'video', $video_id);
            $status = 'deleted';
        } else {
            $error_message = meel_t('admin.subtitle_page.delete_failed');
        }
    }
}
$subtitles = meel_video_subtitle_files($video);
$saved_lang = ($_GET['saved'] ?? '') === '1' ? meel_video_subtitle_language((string)($_GET['lang'] ?? '')) : '';
$clear_draft_key = $saved_lang !== '' ? 'meel.subtitle.draft.' . $video_id . '.' . $saved_lang : '';
if ($saved_lang !== '') {
    $status = 'saved';
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <?php $_META_TITLE = meel_t('admin.subtitle_page.title'); $_META_DESC = meel_t('admin.subtitle_page.description'); include __DIR__ . '/../../partials/link.php'; ?>
    <link rel="stylesheet" href="../../assets/css/shared/design-tokens.css<?= meel_asset_version('assets/css/shared/design-tokens.css') ?>">
    <?php meel_css_links('admin', '../../assets/css/admin'); ?>
    <link rel="stylesheet" href="../../assets/css/admin/subtitle/main.css<?= meel_asset_version('assets/css/admin/subtitle/main.css') ?>">
</head>
<body class="theme-video subtitle-shell">
<?php if ($clear_draft_key !== ''): ?><script>try { localStorage.removeItem(<?= json_encode($clear_draft_key, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>); } catch (e) {}</script><?php endif; ?>
<div class="page-wrap subtitle-page">
    <header class="subtitle-topbar">
        <a href="<?= htmlspecialchars($edit_video_url, ENT_QUOTES, 'UTF-8') ?>" class="subtitle-back"><span aria-hidden="true">←</span><?= meel_te('admin.subtitle_page.back') ?></a>
        <div class="subtitle-header-copy"><span class="subtitle-kicker"><?= meel_te('admin.subtitle_page.kicker') ?></span><h1><?= htmlspecialchars((string)$video['title'], ENT_QUOTES, 'UTF-8') ?></h1><div class="subtitle-header-meta"><span>#<?= $video_id ?></span><span><?= meel_te($_SUBTITLE_CONTEXT === 'admin' ? 'admin.subtitle_page.admin_workspace' : 'admin.subtitle_page.owner_workspace') ?></span></div></div>
    </header>
    <?php if ($error_message !== ''): ?><div class="subtitle-alert is-error"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></div><?php elseif ($status === 'deleted'): ?><div class="subtitle-alert"><?= meel_te('admin.subtitle_page.deleted') ?></div><?php elseif ($status === 'saved'): ?><div class="subtitle-alert"><?= meel_te('admin.subtitle_page.saved') ?></div><?php endif; ?>
    <main>
        <section class="subtitle-intro"><div><span class="subtitle-section-label"><?= meel_te('admin.subtitle_page.caption_library') ?></span><p><?= meel_te('admin.subtitle_page.intro') ?></p></div><div class="subtitle-count"><strong><?= count($subtitles) ?></strong><span><?= meel_te('admin.subtitle_page.track_count') ?></span></div></section>
        <?php if (!$subtitles): ?>
            <section class="subtitle-empty"><div class="subtitle-empty-icon" aria-hidden="true"><span>CC</span><i></i></div><span class="subtitle-section-label"><?= meel_te('admin.subtitle_page.clean_slate') ?></span><h2><?= meel_te('admin.subtitle_page.empty_title') ?></h2><p><?= meel_te('admin.subtitle_page.empty_body') ?></p><a class="subtitle-primary" href="<?= htmlspecialchars($edit_url, ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">＋</span><?= meel_te('admin.subtitle_page.create') ?></a></section>
        <?php else: ?>
            <div class="subtitle-list">
                <?php foreach ($subtitles as $lang => $file): ?>
                    <article class="subtitle-card"><div class="subtitle-card-mark" aria-hidden="true"><span>CC</span><i></i></div><div class="subtitle-card-copy"><div class="subtitle-card-heading"><strong><?= htmlspecialchars(subtitle_lang_label($lang), ENT_QUOTES, 'UTF-8') ?></strong><span class="subtitle-status"><?= meel_te('admin.subtitle_page.ready') ?></span></div><span class="subtitle-card-file"><?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?></span><span class="subtitle-card-code"><?= htmlspecialchars(strtoupper($lang), ENT_QUOTES, 'UTF-8') ?> · <?= meel_te('admin.subtitle_page.webvtt_sidecar') ?></span></div><div class="subtitle-card-actions"><a class="subtitle-action-edit" href="<?= htmlspecialchars(base_url('/' . $context . '/subtitle/edit?v=' . $video_id . '&lang=' . rawurlencode($lang)), ENT_QUOTES, 'UTF-8') ?>"><span aria-hidden="true">↗</span><?= meel_te('admin.subtitle_page.edit') ?></a><form method="post" data-subtitle-delete><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="delete_subtitle_lang" value="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>"><button type="submit" class="subtitle-action-delete"><span aria-hidden="true">×</span><?= meel_te('admin.subtitle_page.delete') ?></button></form></div></article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</div>
<?php include __DIR__ . '/../../partials/footer.php'; ?>
<?php $scripts_root = '../../'; include __DIR__ . '/../../partials/scripts.php'; ?>
<script src="../../assets/js/admin/subtitle/index.js<?= meel_asset_version('assets/js/admin/subtitle/index.js') ?>"></script>
</body>
</html>
