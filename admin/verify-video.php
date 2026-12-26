<?php
/**
 * Panel verifikasi admin untuk video dengan encode_status selain 'ok'.
 * Pemutar ini sengaja minimal: tanpa komentar, rekomendasi, bagikan,
 * pencatatan tayangan, atau interaksi sosial.
 *
 * @var \mysqli $conn
 */
include __DIR__ . '/../auth/config.php';
include __DIR__ . '/../auth/auth.php';
include_once __DIR__ . '/../modules/core/helpers.php';
include_once __DIR__ . '/../modules/core/activity_logger.php';
require_admin($conn);
define('MEEL_ADMIN_CONTEXT', true);
include __DIR__ . '/../controllers/admin/admin_actions.php';
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: ' . base_url('/admin#video_repair'));
    exit;
}
$stmt = $conn->prepare(
    'SELECT v.*, u.username AS uploader_name, requester.username AS repair_requested_by_name
     FROM video v
     LEFT JOIN users u ON u.id = v.user_id
     LEFT JOIN users requester ON requester.id = v.repair_requested_by
     WHERE v.id = ? LIMIT 1'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$v = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$v || empty($v['filename'])) {
    header('Location: ' . base_url('/err/?code=not_found'));
    exit;
}
$encode_status = (string)($v['encode_status'] ?? 'ok');
$video_path = implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', (string)$v['filename']))));
$video_src = base_url('/video/upload/' . $video_path);
$is_hls = strtolower(pathinfo((string)$v['filename'], PATHINFO_EXTENSION)) === 'm3u8';
$__thumb_name = basename((string)($v['thumbnail'] ?? ''));
$__thumb_path = video_thumbnail_url($__thumb_name, base_url('/video/upload/thumbnail/'), false);
authorize_stream($id);
meel_register_stream_path((string)$v['filename'], $id);
if ($is_hls) {
    if (!isset($_SESSION['video_previews']) || !is_array($_SESSION['video_previews'])) {
        $_SESSION['video_previews'] = [];
    }
    $_SESSION['video_previews'][$id] = time();
    if (count($_SESSION['video_previews']) > 500) {
        unset($_SESSION['video_previews'][array_key_first($_SESSION['video_previews'])]);
    }
}
session_write_close();
$msg = (string)($_GET['msg'] ?? '');
$repairRequestStatus = (string)($v['repair_request_status'] ?? 'idle');
$repairRequestLabels = [
    'idle' => meel_t('admin.verify_video_page.repair_idle'),
    'pending' => meel_t('admin.verify_video_page.repair_pending'),
    'processing' => meel_t('admin.verify_video_page.repair_processing'),
    'completed' => meel_t('admin.verify_video_page.repair_completed'),
    'cancelled' => meel_t('admin.verify_video_page.repair_cancelled'),
];
$repairRequestLabel = $repairRequestLabels[$repairRequestStatus] ?? meel_t('admin.verify_video_page.repair_idle');
$repairRequested = in_array($repairRequestStatus, ['pending', 'processing', 'completed'], true);
$uploaderName = trim((string)($v['uploader_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $_META_TITLE = meel_t('admin.verify_video_page.meta_title');
    $_META_DESC = meel_t('admin.verify_video_page.meta_desc');
    include __DIR__ . '/../partials/link.php';
    $scripts_root = '../';
    include __DIR__ . '/../partials/scripts.php';
    ?>
    <?php meel_css_links('admin', '../assets/css/admin'); ?>
    <?php meel_css_links('video', '../assets/css/video'); ?>
    <link rel="stylesheet" href="../assets/css/plyr.css<?= meel_asset_version('assets/css/plyr.css') ?>">
    <link rel="stylesheet" href="../assets/css/video/watch/main.css<?= meel_asset_version('assets/css/video/watch/main.css') ?>">
    <?php if ($is_hls): ?>
        <script src="../assets/js/compatibilitas/hls.js<?= meel_asset_version('assets/js/compatibilitas/hls.js') ?>" defer></script>
    <?php endif; ?>
</head>

<body class="text-gray-300 min-h-screen">
    <?php
    $is_admin = true;
    $page_title = meel_t('admin.verify_video_page.page_title');
    $media_type = 'video';
    $back_url = base_url('/admin#video_repair');
    include __DIR__ . '/header-admin.php';
    ?>
    <main id="verify-video-page" class="max-w-4xl mx-auto px-4 md:px-8 py-8">
        <div class="flex items-center gap-4 mb-8">
            <div class="w-12 h-12 rounded-2xl bg-yellow-500/15 border border-yellow-500/25 flex items-center justify-center shrink-0">
                <i data-lucide="wrench" class="w-5 h-5 text-yellow-400"></i>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold text-white leading-tight"><?= meel_te('admin.verify_video_page.heading') ?></h1>
                <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400 mt-1"><?= meel_te('admin.verify_video_page.subtitle', ['id' => $id]) ?></p>
            </div>
            <span class="ml-auto text-[10px] font-black uppercase tracking-wider px-3 py-1.5 rounded-lg border <?= $encode_status === 'ok' ? 'bg-green-500/10 border-green-500/25 text-green-400' : 'bg-yellow-500/10 border-yellow-500/25 text-yellow-400' ?>">
                <?= htmlspecialchars($encode_status, ENT_QUOTES, 'UTF-8') ?>
            </span>
        </div>
        <?php if ($msg === 'published'): ?>
            <div class="mb-6 p-3 rounded-xl bg-green-500/10 border border-green-500/20 text-[11px] font-bold text-green-400" role="status"><?= meel_te('admin.verify_video_page.msg_published') ?></div>
        <?php elseif ($msg === 'no_change'): ?>
            <div class="mb-6 p-3 rounded-xl bg-blue-500/10 border border-blue-500/20 text-[11px] font-bold text-blue-400" role="status"><?= meel_te('admin.verify_video_page.msg_no_change') ?></div>
        <?php elseif ($msg === 'queued'): ?>
            <div class="mb-6 p-3 rounded-xl bg-green-500/10 border border-green-500/20 text-[11px] font-bold text-green-400" role="status"><?= meel_te('admin.verify_video_page.msg_queued') ?></div>
        <?php elseif ($msg === 'queued_cli'): ?>
            <div class="mb-6 p-3 rounded-xl bg-blue-500/10 border border-blue-500/20 text-[11px] font-bold text-blue-400" role="status"><?= meel_te('admin.verify_video_page.msg_queued_cli') ?></div>
        <?php elseif (in_array($msg, ['invalid', 'upload_error', 'bad_source', 'schedule_error'], true)): ?>
            <div class="mb-6 p-3 rounded-xl bg-red-500/10 border border-red-500/20 text-[11px] font-bold text-red-400" role="status"><?= meel_te('admin.verify_video_page.msg_schedule_error') ?></div>
        <?php endif; ?>
        <?php if ($repairRequested): ?>
            <div class="glass p-4 rounded-2xl border border-yellow-500/25 bg-yellow-500/5 mb-6" id="repair-request-notice">
                <p class="text-[12px] text-yellow-300 font-bold leading-relaxed m-0">
                    <?= meel_te('admin.verify_video_page.requested_by') ?>
                    <span class="text-white">@<?= htmlspecialchars($uploaderName !== '' ? $uploaderName : meel_t('admin.verify_video_page.unknown_uploader'), ENT_QUOTES, 'UTF-8') ?></span>
                </p>
                <p class="text-[10px] text-gray-400 mt-2 mb-0"><?= meel_te('admin.verify_video_page.request_status', ['status' => $repairRequestLabel]) ?></p>
                <?php if (!empty($v['repair_admin_comment'])): ?>
                    <p class="text-[11px] text-gray-300 mt-2 mb-0"><?= meel_te('admin.verify_video_page.verify_video') ?> <?= htmlspecialchars((string)$v['repair_admin_comment'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <section class="glass p-5 rounded-3xl border border-white/5 mb-6" id="repair-rules">
            <h2 class="text-sm font-bold text-white mb-3"><?= meel_te('admin.verify_video_page.rules_title') ?></h2>
            <ul class="list-disc pl-5 space-y-1.5 text-[11px] leading-relaxed text-gray-400 m-0">
                <li><?= meel_te('admin.verify_video_page.rules_0') ?></li>
                <li><?= meel_te('admin.verify_video_page.rules_1') ?></li>
                <li><?= meel_te('admin.verify_video_page.rules_2') ?></li>
                <li><?= meel_te('admin.verify_video_page.rules_3') ?></li>
                <li><?= meel_te('admin.verify_video_page.rules_4') ?></li>
            </ul>
        </section>
        <div class="glass rounded-3xl overflow-hidden mb-6 border border-white/5">
            <div id="video-glow-container" class="relative w-full bg-black">
                <div id="main-video-wrapper" class="relative bg-black w-full" data-video-aspect="1.7778" style="--meel-video-ar: 1.7778;">
                    <video id="main-video" playsinline controls preload="metadata"
                        poster="<?= htmlspecialchars($__thumb_path, ENT_QUOTES, 'UTF-8') ?>"
                        data-poster="<?= htmlspecialchars($__thumb_path, ENT_QUOTES, 'UTF-8') ?>"
                        data-src="<?= htmlspecialchars($video_src, ENT_QUOTES, 'UTF-8') ?>"
                        data-ishls="<?= $is_hls ? 'true' : 'false' ?>"
                        data-vtt=""
                        aria-label="<?= meel_te('admin.verify_video_page.player_aria', ['title' => (string)($v['title'] ?? '')]) ?>"
                        class="w-full block">
                        <?php if (!$is_hls): ?>
                            <source src="<?= htmlspecialchars($video_src, ENT_QUOTES, 'UTF-8') ?>" type="video/mp4">
                        <?php endif; ?>
                    </video>
                </div>
            </div>
            <div class="p-6">
                <h2 class="text-lg font-bold text-white mb-1"><?= htmlspecialchars((string)($v['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h2>
                <?php if (!empty($v['repair_note'])): ?>
                    <p class="text-[11px] text-yellow-400/80 mb-1"><?= meel_te('admin.verify_video_page.repair_note', ['note' => htmlspecialchars((string)$v['repair_note'], ENT_QUOTES, 'UTF-8')]) ?></p>
                <?php endif; ?>
                <p class="text-[10px] text-gray-500 font-mono"><?= meel_te('admin.verify_video_page.archive') ?> <?= htmlspecialchars((string)$v['filename'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>
        <div class="glass p-6 rounded-3xl border border-white/5 flex flex-wrap items-center gap-3">
            <form method="POST" class="m-0" style="min-width:min(100%,320px);">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="video_id" value="<?= $id ?>">
                <label class="inline-flex flex-col gap-1 text-[9px] font-bold uppercase tracking-wider text-gray-400 mb-2 w-full">
                    <?= meel_te('admin.verify_video_page.admin_reason') ?>
                    <textarea name="admin_reason" rows="2" maxlength="4000" class="bg-gray-800 text-gray-300 text-[10px] border border-white/10 rounded-lg px-3 py-2 outline-none normal-case tracking-normal" placeholder="<?= meel_te('admin.verify_video_page.reason_placeholder') ?>"></textarea>
                </label>
                <button type="submit" name="publish_verified_video" value="1"
                    class="bg-green-600 hover:bg-green-500 text-white text-[11px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl transition-all border-none cursor-pointer"
                    title="<?= meel_te('admin.verify_video_page.publish_title') ?>" <?= $encode_status === 'ok' && $repairRequestStatus === 'completed' ? 'disabled' : '' ?>>
                    <?= meel_te('admin.verify_video_page.publish') ?>
                </button>
                <p class="text-[9px] text-gray-500 mt-1 mb-0 normal-case tracking-normal"><?= meel_te('admin.verify_video_page.notify') ?></p>
            </form>
            <form method="POST" class="m-0" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="video_id" value="<?= $id ?>">
                <label class="inline-flex items-center gap-2 text-[9px] font-bold uppercase tracking-wider text-gray-400">
                    Engine
                    <select name="engine_requested" class="bg-gray-800 text-gray-300 text-[10px] border border-white/10 rounded-lg px-2 py-2 outline-none">
                        <option value="gpu" selected>GPU (QSV → VAAPI → CPU)</option>
                        <option value="vaapi">VAAPI → CPU</option>
                        <option value="cpu">CPU</option>
                        <option value="auto">Auto (GPU default)</option>
                    </select>
                </label>
                <label class="inline-flex items-center gap-2 text-[9px] font-bold uppercase tracking-wider text-gray-400">
                    <?= meel_te('admin.verify_video_page.original_file') ?>
                    <input type="file" name="source_upload_file" accept=".mp4,.webm,.mkv,video/mp4,video/webm,video/x-matroska" class="max-w-[220px] text-[10px] text-gray-400">
                </label>
                <button type="submit" name="repair_video_encode" value="1"
                    class="bg-yellow-600/20 hover:bg-yellow-600/30 text-yellow-400 text-[11px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl border border-yellow-500/25 transition-all cursor-pointer"
                    title="<?= meel_te('admin.verify_video_page.start_process_title') ?>" id="mulai-proses">
                    <?= meel_te('admin.verify_video_page.start_process') ?>
                </button>
            </form>
            <form method="POST" class="m-0 ml-auto" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.verify_video_page.delete_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_t('admin.verify_video_page.delete_confirm_text')), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.verify_video_page.delete_confirm_button')), ENT_QUOTES, 'UTF-8') ?> });">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="video_id" value="<?= $id ?>">
                <button type="submit" name="delete_verified_video" value="1"
                    class="bg-red-600/10 hover:bg-red-600 text-red-400 hover:text-white text-[11px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl border border-red-500/25 transition-all cursor-pointer"
                    title="<?= meel_te('admin.verify_video_page.delete_title') ?>">
                    <?= meel_te('admin.verify_video_page.delete') ?>
                </button>
            </form>
        </div>
    </main>

    <script>
        window.playerConfig = <?= json_encode([
            'videoSrc' => $video_src,
            'isHls' => (bool)$is_hls,
            'vttSrc' => '',
            'id' => $id,
            'title' => (string)($v['title'] ?? ''),
            'uploader' => '',
            'uploaderPfp' => '',
            'thumbnail' => $__thumb_path,
            'startAt' => 0,
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    </script>
    <script src="../assets/js/shared/format-time.js<?= meel_asset_version('assets/js/shared/format-time.js') ?>"></script>
    <script src="../assets/js/shared/plyr-config.js<?= meel_asset_version('assets/js/shared/plyr-config.js') ?>"></script>
    <script src="../assets/js/shared/keyboard.js<?= meel_asset_version('assets/js/shared/keyboard.js') ?>"></script>
    <script src="../assets/js/shared/temp-index.js<?= meel_asset_version('assets/js/shared/temp-index.js') ?>"></script>
    <script src="../assets/js/shared/recovery-manager.js<?= meel_asset_version('assets/js/shared/recovery-manager.js') ?>"></script>
    <script src="../assets/js/compatibilitas/plyr.min.js<?= meel_asset_version('assets/js/compatibilitas/plyr.min.js') ?>"></script>
    <script src="../assets/js/video/watch/main.js<?= meel_asset_dir_version('assets/js/video/watch') ?>"></script>
    <script src="../assets/js/admin/shared/modal.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/modal.js') ?>"></script>
</body>

</html>
<!-- reference build: MEeL-C10H15N [admin-verify-video] -->