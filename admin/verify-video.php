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

// Sama seperti watch.php: daftarkan path & otorisasi stream sebelum merender pemutar.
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
    'idle' => 'Belum ada permintaan',
    'pending' => 'Menunggu antrean',
    'processing' => 'Sedang diproses',
    'completed' => 'Selesai',
    'cancelled' => 'Dibatalkan',
];
$repairRequestLabel = $repairRequestLabels[$repairRequestStatus] ?? 'Belum ada permintaan';
$repairRequested = in_array($repairRequestStatus, ['pending', 'processing', 'completed'], true);
$uploaderName = trim((string)($v['uploader_name'] ?? ''));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $_META_TITLE = 'Verifikasi Video | Admin MEeL';
    $_META_DESC = 'Pemutar verifikasi internal untuk video yang memerlukan perbaikan encode.';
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
    $page_title = 'Verifikasi Video';
    $media_type = 'video';
    $back_url = base_url('/admin#video_repair');
    include __DIR__ . '/header-admin.php';
    ?>
    <main class="max-w-4xl mx-auto px-4 md:px-8 py-8">
        <div class="flex items-center gap-4 mb-8">
            <div class="w-12 h-12 rounded-2xl bg-yellow-500/15 border border-yellow-500/25 flex items-center justify-center shrink-0">
                <i data-lucide="wrench" class="w-5 h-5 text-yellow-400"></i>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold text-white leading-tight">Verifikasi Video</h1>
                <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400 mt-1">Pemutar internal admin · #<?= $id ?></p>
            </div>
            <span class="ml-auto text-[10px] font-black uppercase tracking-wider px-3 py-1.5 rounded-lg border <?= $encode_status === 'ok' ? 'bg-green-500/10 border-green-500/25 text-green-400' : 'bg-yellow-500/10 border-yellow-500/25 text-yellow-400' ?>">
                <?= htmlspecialchars($encode_status, ENT_QUOTES, 'UTF-8') ?>
            </span>
        </div>

        <?php if ($msg === 'published'): ?>
            <div class="mb-6 p-3 rounded-xl bg-green-500/10 border border-green-500/20 text-[11px] font-bold text-green-400" role="status">Video ditandai lolos dan dipublikasikan.</div>
        <?php elseif ($msg === 'no_change'): ?>
            <div class="mb-6 p-3 rounded-xl bg-blue-500/10 border border-blue-500/20 text-[11px] font-bold text-blue-400" role="status">Status video sudah diperbarui sebelumnya.</div>
        <?php elseif ($msg === 'queued'): ?>
            <div class="mb-6 p-3 rounded-xl bg-green-500/10 border border-green-500/20 text-[11px] font-bold text-green-400" role="status">Job encode ulang masuk antrean.</div>
        <?php elseif ($msg === 'queued_cli'): ?>
            <div class="mb-6 p-3 rounded-xl bg-blue-500/10 border border-blue-500/20 text-[11px] font-bold text-blue-400" role="status">Job tersimpan. Jalankan <code>php scripts/video_repair_worker.php</code> untuk memproses.</div>
        <?php elseif (in_array($msg, ['invalid', 'upload_error', 'bad_source', 'schedule_error'], true)): ?>
            <div class="mb-6 p-3 rounded-xl bg-red-500/10 border border-red-500/20 text-[11px] font-bold text-red-400" role="status">Permintaan encode ulang belum bisa dijadwalkan. Periksa log admin.</div>
        <?php endif; ?>

        <?php if ($repairRequested): ?>
            <div class="glass p-4 rounded-2xl border border-yellow-500/25 bg-yellow-500/5 mb-6" id="repair-request-notice">
                <p class="text-[12px] text-yellow-300 font-bold leading-relaxed m-0">
                    Video ini direquest untuk diperbaiki oleh uploader
                    <span class="text-white">@<?= htmlspecialchars($uploaderName !== '' ? $uploaderName : 'uploader tidak diketahui', ENT_QUOTES, 'UTF-8') ?></span>
                </p>
                <p class="text-[10px] text-gray-400 mt-2 mb-0">Status permintaan: <?= htmlspecialchars($repairRequestLabel, ENT_QUOTES, 'UTF-8') ?></p>
                <?php if (!empty($v['repair_admin_comment'])): ?>
                    <p class="text-[11px] text-gray-300 mt-2 mb-0">Verify video: <?= htmlspecialchars((string)$v['repair_admin_comment'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="glass p-5 rounded-3xl border border-white/5 mb-6" id="repair-rules">
            <h2 class="text-sm font-bold text-white mb-3">Aturan verifikasi</h2>
            <ul class="list-disc pl-5 space-y-1.5 text-[11px] leading-relaxed text-gray-400 m-0">
                <li>Pastikan playlist `.m3u8`, segmen `.ts`, audio, subtitle, thumbnail, dan metadata dapat dibuka; semua `.ts` harus dapat didecode secara independen, IDR/keyframe + header codec lengkap, tanpa error PPS/SPS; `EXT-X-ENDLIST` valid.</li>
                <li>Perbaikan output wajib <strong>HEVC/H.265 <code>hvc1</code>, bukan H.264</strong>; QSV → VAAPI → CPU (libx265); GOP 48 closed, segment 10 detik; nama `_repair_` mencegah cache lama; `.m3u8` name tidak berubah.</li>
                <li>Source awal segmen `.ts` lama berurutan; file asli opsional; backup aman di `_repair_backups`, swap + rollback; jangan publish sebelum verifikasi.</li>
                <li>Hanya admin memulai <strong>Mulai Proses</strong>, memilih engine + source, dan memeriksa hasil; uploader hanya meminta/membatalkan saat <em>Menunggu antrean</em>; kirim komentar <code>Verify video: {alasan admin}</code> bila selesai.</li>
                <li>Cek error log FFmpeg/HLS, `non-existing PPS`, `decode_slice_header`, `no frame`, kualitas, durasi, cache `.ts` immutable + `.m3u8` no-cache; jangan biarkan staging/orphan.</li>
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
                        aria-label="Pemutar verifikasi: <?= htmlspecialchars((string)($v['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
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
                    <p class="text-[11px] text-yellow-400/80 mb-1">Catatan perbaikan: <?= htmlspecialchars((string)$v['repair_note'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <p class="text-[10px] text-gray-500 font-mono">Arsip: <?= htmlspecialchars((string)$v['filename'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <div class="glass p-6 rounded-3xl border border-white/5 flex flex-wrap items-center gap-3">
            <form method="POST" class="m-0" style="min-width:min(100%,320px);">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="video_id" value="<?= $id ?>">
                <label class="inline-flex flex-col gap-1 text-[9px] font-bold uppercase tracking-wider text-gray-400 mb-2 w-full">
                    Alasan admin
                    <textarea name="admin_reason" rows="2" maxlength="4000" class="bg-gray-800 text-gray-300 text-[10px] border border-white/10 rounded-lg px-3 py-2 outline-none normal-case tracking-normal" placeholder="Contoh: HEVC + audio + subtitle valid; tidak ada artifact."></textarea>
                </label>
                <button type="submit" name="publish_verified_video" value="1"
                    class="bg-green-600 hover:bg-green-500 text-white text-[11px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl transition-all border-none cursor-pointer"
                    title="Tandai video sudah valid dan kembalikan ke status ok" <?= $encode_status === 'ok' && $repairRequestStatus === 'completed' ? 'disabled' : '' ?>>
                    Tandai lolos &amp; publikasikan
                </button>
                <p class="text-[9px] text-gray-500 mt-1 mb-0 normal-case tracking-normal">Notifikasi uploader: <code>Verify video: {alasan admin}</code></p>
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
                    File asli (opsional)
                    <input type="file" name="source_upload_file" accept=".mp4,.webm,.mkv,video/mp4,video/webm,video/x-matroska" class="max-w-[220px] text-[10px] text-gray-400">
                </label>
                <button type="submit" name="repair_video_encode" value="1"
                    class="bg-yellow-600/20 hover:bg-yellow-600/30 text-yellow-400 text-[11px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl border border-yellow-500/25 transition-all cursor-pointer"
                    title="Jadwalkan encode ulang manual" id="mulai-proses">
                    Mulai Proses
                </button>
            </form>
            <form method="POST" class="m-0 ml-auto" onsubmit="return meelConfirmForm(event, { title: 'Hapus Video', text: 'Hapus baris video beserta file medianya?', confirmButtonText: 'HAPUS' });">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="video_id" value="<?= $id ?>">
                <button type="submit" name="delete_verified_video" value="1"
                    class="bg-red-600/10 hover:bg-red-600 text-red-400 hover:text-white text-[11px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl border border-red-500/25 transition-all cursor-pointer"
                    title="Hapus video beserta file dan cache terkait">
                    Hapus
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
