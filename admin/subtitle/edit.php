<?php
/* reference build: MEeL-C8H11NO2 [684e1807f66c0f65] */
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
$context = $_SUBTITLE_CONTEXT === 'admin' ? 'admin' : 'profile';
if ($_SUBTITLE_CONTEXT === 'admin' && !$is_admin) {
    header('Location: ' . base_url('/profile/subtitle/edit?v=' . $video_id . (!empty($_GET['lang']) ? '&lang=' . rawurlencode((string)$_GET['lang']) : '')));
    exit;
}
if ($_SUBTITLE_CONTEXT === 'owner' && $is_admin) {
    header('Location: ' . base_url('/admin/subtitle/edit?v=' . $video_id . (!empty($_GET['lang']) ? '&lang=' . rawurlencode((string)$_GET['lang']) : '')));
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
$back_url = base_url('/' . $context . '/subtitle?v=' . $video_id);
$lang_param = trim((string)($_GET['lang'] ?? ''));
$subtitle_lang = $lang_param === '' ? '' : meel_video_subtitle_language($lang_param);
if (isset($_POST['choose_language'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_message = meel_t('admin.subtitle_page.csrf_invalid');
    } else {
        $subtitle_lang = meel_video_subtitle_language((string)($_POST['subtitle_lang'] ?? ''));
        header('Location: ' . base_url('/' . $context . '/subtitle/edit?v=' . $video_id . '&lang=' . rawurlencode($subtitle_lang)));
        exit;
    }
}
$error_message = $error_message ?? '';
$status = '';
if ($subtitle_lang !== '' && isset($_POST['save_subtitle'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_message = meel_t('admin.subtitle_page.csrf_invalid');
    } else {
        $content = strip_utf8_bom((string)($_POST['subtitle_content'] ?? ''));
        $posted_lang = (string)($_POST['subtitle_lang'] ?? '');
        if ($posted_lang !== $subtitle_lang) {
            $error_message = meel_t('admin.subtitle_page.invalid_language');
        } elseif (strlen($content) > 2097152) {
            $error_message = meel_t('admin.subtitle_page.too_large');
        } elseif (!meel_webvtt_cues_valid($content)) {
            $error_message = meel_t('admin.subtitle_page.invalid_vtt');
        } else {
            $target_dir = meel_video_subtitle_dir($video);
            $target = meel_video_subtitle_path($video, $subtitle_lang);
            if (!is_dir($target_dir) || !is_writable($target_dir)) {
                $error_message = meel_t('admin.subtitle_page.storage_missing');
            } elseif (@file_put_contents($target, rtrim($content) . "\n", LOCK_EX) === false) {
                $error_message = meel_t('admin.subtitle_page.save_failed');
            } else {
                log_activity($conn, $user_id, 'edit_video_subtitle', 'video', $video_id);
                header('Location: ' . base_url('/' . $context . '/subtitle?v=' . $video_id . '&lang=' . rawurlencode($subtitle_lang) . '&saved=1'));
                exit;
            }
        }
    }
}
$current_content = '';
$subtitle_draft_key = 'meel.subtitle.draft.' . $video_id . '.' . $subtitle_lang;
if ($subtitle_lang !== '') {
    $subtitle_path = meel_video_subtitle_path($video, $subtitle_lang);
    if (is_file($subtitle_path)) {
        $current_content = (string)@file_get_contents($subtitle_path);
    }
}
$video_path = implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', (string)$video['filename']))));
$video_src = base_url('/video/upload/' . $video_path);
$video_folder = basename(dirname(str_replace('\\', '/', (string)$video['filename'])));
$subtitle_track_path = meel_video_subtitle_path($video, $subtitle_lang);
$subtitle_track_exists = $subtitle_lang !== '' && is_file($subtitle_track_path);
$subtitle_track_url = base_url('/video/upload/video/' . rawurlencode($video_folder) . '/' . rawurlencode($video_folder . '.' . $subtitle_lang . '.vtt'));
$is_hls = strtolower(pathinfo((string)$video['filename'], PATHINFO_EXTENSION)) === 'm3u8';
if ($is_hls) {
    authorize_stream($video_id);
    meel_register_stream_path((string)$video['filename'], $video_id);
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <?php $_META_TITLE = meel_t('admin.subtitle_page.editor_title'); $_META_DESC = meel_t('admin.subtitle_page.description'); include __DIR__ . '/../../partials/link.php'; ?>
    <link rel="stylesheet" href="../../assets/css/shared/design-tokens.css<?= meel_asset_version('assets/css/shared/design-tokens.css') ?>">
    <?php meel_css_links('admin', '../../assets/css/admin'); ?>
    <link rel="stylesheet" href="../../assets/css/admin/subtitle/main.css<?= meel_asset_version('assets/css/admin/subtitle/main.css') ?>">
    <link rel="stylesheet" href="../../assets/css/admin/subtitle/editor.css<?= meel_asset_version('assets/css/admin/subtitle/editor.css') ?>">
</head>
<body class="theme-video subtitle-shell">
<div class="page-wrap subtitle-editor-page" data-subtitle-editor>
    <header class="subtitle-topbar"><a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>" class="subtitle-back"><span aria-hidden="true">←</span><?= meel_te('admin.subtitle_page.back') ?></a><div class="subtitle-header-copy"><span class="subtitle-kicker"><?= meel_te('admin.subtitle_page.kicker') ?></span><h1><?= htmlspecialchars((string)$video['title'], ENT_QUOTES, 'UTF-8') ?></h1><div class="subtitle-header-meta"><span>#<?= $video_id ?></span><span><?= $subtitle_lang !== '' ? htmlspecialchars(strtoupper($subtitle_lang), ENT_QUOTES, 'UTF-8') : meel_te('admin.subtitle_page.new_kicker') ?></span></div></div><?php if ($subtitle_lang !== ''): ?><button type="submit" form="subtitle-form" name="save_subtitle" value="1" class="subtitle-primary"><span aria-hidden="true">✓</span><?= meel_te('admin.subtitle_page.save') ?></button><?php endif; ?></header>
    <?php if ($error_message !== ''): ?><div class="subtitle-alert is-error"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($subtitle_lang === ''): ?>
        <main class="subtitle-language-panel"><div class="subtitle-language-art" aria-hidden="true"><span>CC</span><i></i><i></i><i></i></div><div class="subtitle-language-copy"><span class="subtitle-section-label"><?= meel_te('admin.subtitle_page.new_kicker') ?></span><h2><?= meel_te('admin.subtitle_page.choose_language') ?></h2><p><?= meel_te('admin.subtitle_page.choose_language_hint') ?></p><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>"><label for="subtitle-lang"><?= meel_te('admin.subtitle_page.language') ?></label><div class="subtitle-select-wrap"><select id="subtitle-lang" name="subtitle_lang"><?php foreach (lang_map() as $code => $label): ?><option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select><span aria-hidden="true">⌄</span></div><button class="subtitle-primary" type="submit" name="choose_language" value="1"><span aria-hidden="true">→</span><?= meel_te('admin.subtitle_page.continue') ?></button></form></div></main>
    <?php else: ?>
        <?php
        $safe_video_url = htmlspecialchars($video_src, ENT_QUOTES, 'UTF-8');
        $video_json = json_encode($video_src, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        ?>
        <main class="subtitle-editor-layout">
            <section class="subtitle-preview-column"><div class="subtitle-preview-toolbar"><strong><?= htmlspecialchars(subtitle_lang_label($subtitle_lang), ENT_QUOTES, 'UTF-8') ?></strong><div><button type="button" data-subtitle-toggle-preview data-label-hide="<?= htmlspecialchars(meel_te('admin.subtitle_page.hide_preview'), ENT_QUOTES, 'UTF-8') ?>" data-label-show="<?= htmlspecialchars(meel_te('admin.subtitle_page.show_preview'), ENT_QUOTES, 'UTF-8') ?>" aria-expanded="true"><?= meel_te('admin.subtitle_page.hide_preview') ?></button></div></div><div class="subtitle-preview" data-subtitle-preview><video controls playsinline preload="metadata" data-subtitle-video<?= $is_hls ? ' data-hls="1"' : '' ?> data-src="<?= $safe_video_url ?>"><?php if (!$is_hls): ?><source src="<?= $safe_video_url ?>" type="video/mp4"><?php endif; ?><?php if ($subtitle_track_exists): ?><track kind="captions" srclang="<?= htmlspecialchars($subtitle_lang, ENT_QUOTES, 'UTF-8') ?>" label="<?= htmlspecialchars(subtitle_lang_label($subtitle_lang), ENT_QUOTES, 'UTF-8') ?>" src="<?= htmlspecialchars($subtitle_track_url, ENT_QUOTES, 'UTF-8') ?>" default><?php endif; ?></video></div><p><?= meel_te('admin.subtitle_page.preview_note') ?></p></section>
            <section class="subtitle-cue-panel"><form id="subtitle-form" method="post" data-subtitle-form data-subtitle-draft-key="<?= htmlspecialchars($subtitle_draft_key, ENT_QUOTES, 'UTF-8') ?>" data-label-delete="<?= htmlspecialchars(meel_te('admin.subtitle_page.delete_cue'), ENT_QUOTES, 'UTF-8') ?>" data-label-draft-saved="<?= htmlspecialchars(meel_te('admin.subtitle_page.draft_saved'), ENT_QUOTES, 'UTF-8') ?>" data-label-cue-text="<?= htmlspecialchars(meel_te('admin.subtitle_page.cue_text'), ENT_QUOTES, 'UTF-8') ?>" data-label-cue-start="<?= htmlspecialchars(meel_te('admin.subtitle_page.cue_start'), ENT_QUOTES, 'UTF-8') ?>" data-label-cue-end="<?= htmlspecialchars(meel_te('admin.subtitle_page.cue_end'), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="subtitle_lang" value="<?= htmlspecialchars($subtitle_lang, ENT_QUOTES, 'UTF-8') ?>"><textarea name="subtitle_content" data-subtitle-content hidden><?= htmlspecialchars($current_content, ENT_QUOTES, 'UTF-8') ?></textarea><div class="subtitle-cue-heading"><div><span class="subtitle-kicker"><?= $current_content !== '' ? meel_te('admin.subtitle_page.editing_existing') : meel_te('admin.subtitle_page.creating_new') ?></span><h2><?= meel_te('admin.subtitle_page.cues') ?></h2><span class="subtitle-draft-status" data-subtitle-draft-status aria-live="polite"></span></div><label class="subtitle-import"><?= meel_te('admin.subtitle_page.import') ?><input type="file" accept=".vtt,.srt" data-subtitle-import></label></div><div class="subtitle-cue-toolbar"><button type="button" data-subtitle-play><?= meel_te('admin.subtitle_page.play_pause') ?></button><button type="button" data-subtitle-seek="-5"><?= meel_te('admin.subtitle_page.back_five') ?></button><button type="button" data-subtitle-seek="5"><?= meel_te('admin.subtitle_page.forward_five') ?></button><button type="button" data-subtitle-mark="start"><?= meel_te('admin.subtitle_page.mark_start') ?></button><button type="button" data-subtitle-mark="end"><?= meel_te('admin.subtitle_page.mark_end') ?></button><button type="button" data-subtitle-add><?= meel_te('admin.subtitle_page.add_cue') ?></button></div><div class="subtitle-cue-list" data-subtitle-rows data-empty-message="<?= htmlspecialchars(meel_te('admin.subtitle_page.empty_rows'), ENT_QUOTES, 'UTF-8') ?>"></div><div class="subtitle-editor-actions"><a href="<?= htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8') ?>"><?= meel_te('admin.subtitle_page.cancel') ?></a></div></form></section>
        </main>
        <script>window.MEEL_SUBTITLE_CONFIG={hls:<?= $is_hls ? 'true' : 'false' ?>,source:<?= $video_json ?>,csrf:<?= json_encode($_SESSION['csrf_token'] ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>};</script>
        <?php if ($is_hls): ?><script src="../../assets/js/compatibilitas/hls.js<?= meel_asset_version('assets/js/compatibilitas/hls.js') ?>"></script><?php endif; ?>
        <script src="../../assets/js/admin/subtitle/editor.js<?= meel_asset_version('assets/js/admin/subtitle/editor.js') ?>"></script>
        <script src="../../assets/js/admin/subtitle/index.js<?= meel_asset_version('assets/js/admin/subtitle/index.js') ?>"></script>
    <?php endif; ?>
</div>
<?php include __DIR__ . '/../../partials/footer.php'; ?>
<?php $scripts_root = '../../'; include __DIR__ . '/../../partials/scripts.php'; ?>
</body>
</html>
