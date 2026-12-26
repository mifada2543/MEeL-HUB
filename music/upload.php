<?php
require_once __DIR__ . '/../modules/core/helpers.php';
include __DIR__ . '/../auth/auth.php';
include __DIR__ . '/../modules/core/Uploader.php';
require_once __DIR__ . '/../modules/core/GarbageCollector.php';
require_once __DIR__ . '/../modules/media/MediaLibrary.php';
require_once __DIR__ . '/../modules/core/MeelCoin.php';
require_once __DIR__ . '/../modules/core/Notification.php';
$conn = $GLOBALS['conn'] ?? null;
meel_storage_guard();
GarbageCollector::run();
GarbageCollector::sweepUploadAccounting($conn);
ignore_user_abort(true);
set_time_limit(0);
$status = "";
$user = $_SESSION['username'];
$user_id = $_SESSION['user_id'];
$alert_message = "";
$user_role = get_user_role($conn, $user_id);
require_upload_role($user_role);
$is_admin = ($user_role === 'admin');
$meelcoin_enabled = MeelCoin::isEnabled($conn);
$hour_count = 0;
$hourly_limit = '∞';
$coin_held = 0;
$coin_available = 0;
if ($meelcoin_enabled) {
    if (!$is_admin) {
        MeelCoin::refill($conn, $user_id, $user_role);
    }
    $coin_balance = $is_admin ? -1 : MeelCoin::getBalance($conn, $user_id);
    if (!$is_admin) {
        $coin_summary = MeelCoin::getBalanceSummary($conn, $user_id);
        $coin_balance = $coin_summary['total'];
        $coin_held = $coin_summary['held'];
        $coin_available = $coin_summary['available'];
    }
    $coin_max = $is_admin ? -1 : MeelCoin::getMax($conn, $user_role);
    $coin_cost = MeelCoin::getCost($conn, 'upload');
    $coin_countdown = $is_admin ? 0 : MeelCoin::getRefillCountdown($conn, $user_id, $user_role);
} else {
    $hour_count = get_hourly_upload_count($conn, $user_id, 'music');
    $hourly_limit = $is_admin ? '∞' : get_upload_hourly_limit($user_role);
}
$coin_active = $meelcoin_enabled && !$is_admin && $coin_cost > 0;
$upload_attempt_token = '';
if ($coin_active && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $new_attempt = UploadAttempt::create($conn, (int)$user_id, 'music');
    if ($new_attempt !== null) {
        $upload_attempt_token = (string)$new_attempt['token'];
    }
}
$total_uploads = get_total_upload_count($conn, $user_id, 'music');
$uploader = new Uploader($conn, $user_id, $user);
if (isset($_POST['upload'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $alert_message = 'CSRF token tidak valid. Silakan muat ulang halaman lalu coba lagi.';
    } else {
        $upload_result = meel_handle_upload($conn, 'music', function ($post, $files, $holdId = 0, $attemptId = 0) use ($uploader) {
            $music_base = dirname(meel_media_base_path('music')) . '/';
            return $uploader->processMusic($post, $files, $music_base, $holdId, $attemptId);
        }, 'upload_music');
        $status = $upload_result['status'];
        $alert_message = $upload_result['alert_message'];
        if (isset($upload_result['extra']['coin_balance'])) {
            $coin_balance = $upload_result['extra']['coin_balance'];
            $coin_held = $upload_result['extra']['coin_held'] ?? $coin_held;
            $coin_available = $upload_result['extra']['coin_available'] ?? $coin_available;
        } elseif ($upload_result['status'] === 'success') {
            $hour_count = $upload_result['extra']['hour_count'] ?? $hour_count;
        }
        $total_uploads = $upload_result['extra']['total_uploads'] ?? $total_uploads;
        if ($coin_active) {
            $new_attempt = UploadAttempt::create($conn, (int)$user_id, 'music');
            $upload_attempt_token = $new_attempt !== null ? (string)$new_attempt['token'] : '';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $_META_TITLE = meel_t('music.upload.meta_title');
    $_META_DESC = meel_t('music.upload.meta_desc');
    ?>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('music', '../assets/css/music'); ?>
    <link rel="stylesheet" href="../assets/css/font.css?v=<?= filemtime(__DIR__ . '/../assets/css/font.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/design-tokens.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/design-tokens.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/upload-form.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/upload-form.css') ?>">
    <link rel="stylesheet" href="../assets/css/music/upload/main.css?v=<?= filemtime(__DIR__ . '/../assets/css/music/upload/main.css') ?>">
</head>

<body>
<?php include __DIR__ . '/../partials/skip-link.php'; ?>
    <div class="page-wrap">
        <nav class="top-nav">
            <a href="../" class="nav-brand">MEeL<span>Musik</span></a>
            <div class="nav-sep"></div>
            <a href="beranda" class="nav-crumb"><?= meel_te('music.collection') ?></a>
            <span class="nav-chevron">›</span>
            <span class="nav-crumb-current"><?= meel_te('music.upload.crumb') ?></span>
            <?php if ($is_admin): ?>
                <span class="admin-badge"><i data-lucide="shield" style="width:10px;height:10px;"></i> Admin</span>
            <?php endif; ?>
        </nav>
        <main>
            <div class="upload-layout">
            <aside class="sidebar-panel">
                <div class="hero-waveform">
                    <div class="waveform-bars">
                        <span></span><span></span><span></span><span></span>
                        <span></span><span></span><span></span><span></span>
                        <span></span><span></span><span></span><span></span>
                    </div>
                    <div style="position:relative;z-index:1;text-align:center;">
                        <div style="font-family:'Syne',sans-serif;font-size:13px;font-weight:800;color:#e2e6ef;text-transform:uppercase;letter-spacing:.1em;"><?= meel_te('music.upload.heading') ?></div>
                        <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#cbd5e1;margin-top:3px;">FLAC · MP3 · WAV · OPUS</div>
                    </div>
                </div>
                <div class="stats-strip">
                    <?php if ($meelcoin_enabled): ?>
                        <div class="stat-chip" style="grid-column:1/-1;">
                            <div class="stat-number" style="font-size:15px;color:#facc15;<?= $is_admin ? '' : 'cursor:help;' ?>"
                                <?php if (!$is_admin): ?>
                                    title="<?= htmlspecialchars($coin_balance >= $coin_max ? meel_t('music.upload.balance_full') : ($coin_countdown > 0 ? meel_t('music.upload.refill_next', ['time' => meel_t('music.upload.refill_time', ['h' => floor($coin_countdown / 3600), 'm' => floor(($coin_countdown % 3600) / 60)])]) : meel_t('music.upload.refill_ready')), ENT_QUOTES, 'UTF-8') ?>"
                                <?php endif; ?>
                            ><?= $is_admin ? '∞' : htmlspecialchars((string) $coin_balance) ?></div>
                            <div class="stat-label">MEeLCoin</div>
                            <?php if (!$is_admin): ?>
                                <div class="stat-label" style="font-size:8px;letter-spacing:.08em;margin-top:2px;">
                                    <?= meel_te('music.upload.stat_held') ?> <span id="coin-held"><?= (int)$coin_held ?></span> · <?= meel_te('music.upload.stat_available') ?> <span id="coin-available"><?= (int)$coin_available ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$is_admin): ?>
                            <div class="stat-chip">
                                <div class="stat-number" style="font-size:11px;color:#f97316;"><?= htmlspecialchars((string) $coin_cost) ?></div>
                                <div class="stat-label"><?= meel_te('music.upload.stat_cost') ?></div>
                            </div>
                            <div class="stat-chip">
                                <div class="stat-number" style="font-size:11px;"><?= htmlspecialchars((string) $total_uploads) ?></div>
                                <div class="stat-label"><?= meel_te('music.upload.stat_total') ?></div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="stat-chip">
                            <div class="stat-number"><?= htmlspecialchars((string) $hour_count) ?></div>
                            <div class="stat-label"><?= meel_te('music.upload.stat_hour') ?></div>
                        </div>
                        <div class="stat-chip">
                            <div class="stat-number"><?= htmlspecialchars((string) $total_uploads) ?></div>
                            <div class="stat-label"><?= meel_te('music.upload.stat_total') ?></div>
                        </div>
                        <div class="stat-chip">
                            <div class="stat-number" style="font-size:15px;"><?= htmlspecialchars((string) $hourly_limit) ?></div>
                            <div class="stat-label"><?= meel_te('music.upload.stat_hourly_limit') ?></div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="guide-list">
                    <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#455060;padding-left:2px;"><?= meel_te('music.upload.guide_heading') ?></div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="file-audio" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title"><?= meel_te('music.upload.guide_audio_title') ?></div>
                            <div class="guide-desc"><?= meel_te('music.upload.guide_audio_desc') ?></div>
                        </div>
                    </div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="image" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title">Cover Art</div>
                            <div class="guide-desc"><?= meel_te('music.upload.guide_cover_desc') ?></div>
                        </div>
                    </div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="clock" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title"><?= meel_te('music.upload.guide_duration_title') ?></div>
                            <div class="guide-desc"><?= $is_admin ? meel_te('music.upload.guide_duration_admin') : meel_te('music.upload.guide_duration_user') ?></div>
                        </div>
                    </div>
                    <?php if ($is_admin): ?>
                        <div class="guide-item" style="border-color:var(--accent-border);background:var(--accent-dim);">
                            <div class="guide-icon"><i data-lucide="shield" style="width:13px;height:13px;color:var(--accent);"></i></div>
                            <div>
                                <div class="guide-title" style="color:var(--accent);"><?= meel_te('music.upload.guide_admin_title') ?></div>
                                <div class="guide-desc"><?= meel_te('music.upload.guide_admin_desc') ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>
            <section class="form-panel">
                <div class="form-header">
                    <div>
                        <h1 class="form-title"><?= meel_te('music.upload.form_title') ?> <span><?= meel_te('music.upload.form_title_accent') ?></span></h1>
                        <p class="form-subtitle"><?= meel_te('music.upload.form_subtitle') ?></p>
                    </div>
                    <i data-lucide="music-2" style="width:36px;height:36px;color:var(--accent);opacity:.3;flex-shrink:0;margin-top:4px;"></i>
                </div>
                <?php if ($status === "success"): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" style="width:15px;height:15px;flex-shrink:0;"></i>
                        <?= meel_te('music.upload.upload_success') ?>
                    </div>
                <?php endif; ?>
                <form method="POST" enctype="multipart/form-data" onsubmit="handleSubmit()" style="display:flex;flex-direction:column;gap:20px;flex:1;">
                    <?php if (isset($_SESSION['csrf_token'])): ?>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <?php endif; ?>
                    <input type="hidden" name="upload_attempt" id="upload-attempt"
                        value="<?= htmlspecialchars($upload_attempt_token, ENT_QUOTES, 'UTF-8') ?>"
                        data-heartbeat-url="../api/upload-heartbeat">
                    <div class="field-group">
                        <div style="display:flex;align-items:center;justify-content:space-between;">
                            <label class="field-label" for="f-title"><?= meel_te('music.upload.title_label') ?></label>
                            <button type="button" id="btn-auto-meta" class="btn-auto"
                                onclick="autoFillMetadata()"
                                title="<?= meel_te('music.upload.auto_title') ?>">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4V2"/><path d="M15 16V8"/><path d="M9 10V2"/><path d="M9 22V16"/><path d="M12 10h.01"/><path d="M12 16h.01"/></svg>
                                Auto
                            </button>
                        </div>
                        <input type="text" id="f-title" name="title" required
                            placeholder="<?= meel_te('music.upload.title_placeholder') ?>"
                            class="field-input">
                    </div>
                    <div class="two-col">
                        <div class="field-group">
                            <label class="field-label" for="f-artist"><?= meel_te('music.upload.artist_label') ?></label>
                            <input type="text" id="f-artist" name="artist" required
                                placeholder="<?= meel_te('music.upload.artist_placeholder') ?>" class="field-input">
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="f-album"><?= meel_te('music.upload.album_label') ?></label>
                            <input type="text" id="f-album" name="album"
                                placeholder="<?= meel_te('music.upload.album_placeholder') ?>" class="field-input">
                        </div>
                    </div>
                    <div class="field-group" style="flex:1;display:flex;flex-direction:column;">
                        <label class="field-label" for="f-desc"><?= meel_te('music.upload.desc_label') ?></label>
                        <textarea id="f-desc" name="description"
                            placeholder="<?= meel_te('music.upload.desc_placeholder') ?>"
                            class="field-input" style="flex:1;min-height:100px;resize:none;"></textarea>
                    </div>
                    <div class="divider" style="margin:0;"></div>
                    <div class="field-group">
                        <label class="field-label"><?= meel_te('music.upload.lyrics_label') ?></label>
                        <div class="drop-grid">
                            <div class="drop-zone" id="lyrics-zone">
                                <input type="file" name="lyrics" accept=".lrc,.txt"
                                    id="lyrics-input" onchange="handleLyricsFile(this)" aria-label="<?= meel_te('music.upload.lyrics_input_aria') ?>">
                                <div class="drop-zone-icon">
                                    <i data-lucide="file-text" style="width:18px;height:18px;color:var(--accent);"></i>
                                </div>
                                <div class="drop-zone-label" id="lyrics-label"><?= meel_te('music.upload.lyrics_drop') ?></div>
                                <div class="drop-zone-sub"><?= meel_te('music.upload.lyrics_format') ?></div>
                            </div>
                            <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:8px;">
                                <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:#455060;"><?= meel_te('music.upload.lyrics_paste_heading') ?></div>
                                <textarea name="lyrics_text" id="lyrics-text"
                                    placeholder="<?= meel_te('music.upload.lyrics_paste_placeholder') ?>"
                                    class="field-input" style="flex:1;min-height:80px;resize:none;font-size:12px;"></textarea>
                            </div>
                        </div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <label class="field-label"><?= meel_te('music.upload.files_label') ?></label>
                        <div class="drop-grid">
                            <div class="drop-zone" id="audio-zone">
                                <input type="file" name="media" accept=".flac,.mp3,.wav,.opus,.ogg,.m4a" required
                                    id="audio-input" onchange="handleAudioFile(this)" aria-label="<?= meel_te('music.upload.audio_input_aria') ?>">
                                <div class="drop-zone-icon">
                                    <i data-lucide="file-audio" style="width:18px;height:18px;color:var(--accent);"></i>
                                </div>
                                <div class="drop-zone-label" id="audio-label"><?= meel_te('music.upload.audio_drop') ?></div>
                                <div class="drop-zone-sub">FLAC · MP3 · WAV · OPUS</div>
                            </div>
                            <div class="drop-zone" id="cover-zone">
                                <input type="file" name="thumbnail" accept=".jpg,.jpeg,.png,.webp,.gif,.avif,.bmp,.ico,image/*"
                                    id="cover-input" onchange="handleCoverFile(this)" aria-label="<?= meel_te('music.upload.cover_input_aria') ?>">
                                <img id="cover-preview" class="thumb-mini" alt="<?= meel_te('music.upload.cover_preview_alt') ?>">
                                <div class="drop-zone-icon" id="cover-icon-wrap">
                                    <i data-lucide="image" style="width:18px;height:18px;color:#4a5568;"></i>
                                </div>
                                <div class="drop-zone-label" id="cover-label"><?= meel_te('music.upload.cover_label') ?></div>
                                <div class="drop-zone-sub" id="cover-sub"><?= meel_te('music.upload.cover_sub') ?></div>
                            </div>
                        </div>
                    </div>
                    <?php if ($is_admin): ?>
                        <div class="toggle-card">
                            <div>
                                <div style="font-size:11px;font-weight:700;color:var(--accent);text-transform:uppercase;letter-spacing:.1em;">Anti Transcode</div>
                                <div style="font-size:10px;color:#cbd5e1;margin-top:2px;"><?= meel_te('music.upload.anti_transcode_desc') ?></div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="skip_transcode">
                                <div class="toggle-track"></div>
                            </label>
                        </div>
                    <?php endif; ?>
                    <div style="margin-top:auto;">
                        <button type="submit" name="upload" id="btn-upload" class="btn-primary">
                            <i data-lucide="upload" style="width:15px;height:15px;"></i>
                            <?= meel_te('music.upload.submit_button') ?>
                        </button>
                    </div>
                    <div class="footer-links">
                        <a href="beranda" class="footer-link"><?= meel_te('music.collection') ?></a>
                        <a href="../" class="footer-link"><?= meel_te('music.upload.portal') ?></a>
                        <a href="../video/upload" class="footer-link accent"><?= meel_te('music.upload.open_video') ?></a>
                        <a href="../upload" class="footer-link"
                            onclick="return meelAlertRedirect({ title:<?= htmlspecialchars(json_encode(meel_t('music.upload.advanced_title')), ENT_QUOTES, 'UTF-8') ?>, text:<?= htmlspecialchars(json_encode(meel_t('music.upload.advanced_text')), ENT_QUOTES, 'UTF-8') ?>, icon:'info', redirectUrl:'../upload' })">
                            <?= meel_te('music.upload.advanced_upload') ?>
                        </a>
                    </div>
                </form>
            </section>
            </div>
        </main>
    </div>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <div id="upload-overlay">
        <div class="overlay-card">
            <div class="upload-wave">
                <span></span><span></span><span></span><span></span><span></span>
                <span></span><span></span><span></span><span></span><span></span>
            </div>
            <div style="width:100%;text-align:center;display:flex;flex-direction:column;gap:8px;">
                <div class="overlay-title"><?= meel_te('music.upload.overlay_title') ?></div>
                <div class="overlay-filename" id="overlay-filename"><?= meel_te('music.upload.overlay_preparing') ?></div>
            </div>
            <div style="width:100%;display:flex;flex-direction:column;gap:8px;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <div class="overlay-status" id="overlay-status"><?= meel_te('music.upload.overlay_sending') ?></div>
                    <div id="overlay-pct" style="font-family:'Syne',sans-serif;font-size:13px;font-weight:800;color:#e2e6ef;">0%</div>
                </div>
                <div class="progress-track">
                    <div class="progress-bar" id="progress-bar"></div>
                </div>
            </div>
            <div class="overlay-note">
                <?= meel_te('music.upload.overlay_note1') ?><br>
                <?= meel_te('music.upload.overlay_note2') ?>
            </div>
        </div>
    </div>
    <script src="../assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>"></script>
    <script src="../assets/js/compatibilitas/script.min.js<?= meel_asset_version('assets/js/compatibilitas/script.min.js') ?>"></script>
    <script src="../assets/js/shared/htmx-lucide.js<?= meel_asset_version('assets/js/shared/htmx-lucide.js') ?>"></script>
    <script>
        <?php if ($alert_message !== ""): ?>
            meelAlertRedirect({
                title: 'Upload Music',
                text: <?= json_encode($alert_message) ?>,
                icon: 'warning',
                redirectUrl: 'upload'
            });
        <?php endif; ?>
        <?php if ($status === "success"): ?>
            Swal.fire({
                title: <?= json_encode(meel_t('music.upload.success_title')) ?>,
                text: <?= json_encode(meel_t('music.upload.success_text')) ?>,
                icon: 'success',
                confirmButtonColor: '#c2410c',
                background: '#0e1118',
                color: '#fff'
            });
        <?php endif; ?>
    </script>
    <script src="../assets/js/shared/upload-progress.js<?= meel_asset_version('assets/js/shared/upload-progress.js') ?>"></script>
    <script src="../assets/js/shared/upload-heartbeat.js<?= meel_asset_version('assets/js/shared/upload-heartbeat.js') ?>"></script>
    <script src="../assets/js/shared/upload-preview.js<?= meel_asset_version('assets/js/shared/upload-preview.js') ?>"></script>
    <script src="../assets/js/music/upload/upload.js<?= meel_asset_version('assets/js/music/upload/upload.js') ?>"></script>
    <script>
        function handleLyricsFile(input) {
            var label = document.getElementById('lyrics-label');
            if (input.files && input.files.length > 0) {
                var f = input.files[0];
                var ext = f.name.split('.').pop().toLowerCase();
                if (['lrc', 'txt'].indexOf(ext) === -1) {
                    meelAlertRedirect({ title: <?= json_encode(meel_t('music.upload.unsupported_format')) ?>, text: <?= json_encode(meel_t('music.upload.use_lrc_txt')) ?>, icon: 'warning', redirectUrl: 'upload' });
                    input.value = '';
                    return;
                }
                if (f.size > 2 * 1024 * 1024) {
                    meelAlertRedirect({ title: <?= json_encode(meel_t('music.upload.file_too_large')) ?>, text: <?= json_encode(meel_t('music.upload.max_2mb')) ?>, icon: 'warning', redirectUrl: 'upload' });
                    input.value = '';
                    return;
                }
                if (label) label.textContent = f.name;
            } else {
                if (label) label.textContent = <?= json_encode(meel_t('music.upload.lyrics_drop')) ?>;
            }
        }
    </script>
</body>

</html>

<!-- reference build: MEeL-C5H9NO2 [e157f88ec2f9b5d2] -->
