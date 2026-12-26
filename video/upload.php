<?php
/* reference build: MEeL-C2H5NO2 [e1adc0928ab7ba85] */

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
    $hour_count = get_hourly_upload_count($conn, $user_id, 'video');
    $hourly_limit = $is_admin ? '∞' : get_upload_hourly_limit($user_role);
}

$coin_active = $meelcoin_enabled && !$is_admin && $coin_cost > 0;
$upload_attempt_token = '';
if ($coin_active && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $new_attempt = UploadAttempt::create($conn, (int)$user_id, 'video');
    if ($new_attempt !== null) {
        $upload_attempt_token = (string)$new_attempt['token'];
    }
}

$total_uploads = get_total_upload_count($conn, $user_id, 'video');

$uploader = new Uploader($conn, $user_id, $user);

if (isset($_POST['upload'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $alert_message = 'CSRF token tidak valid. Silakan muat ulang halaman lalu coba lagi.';
    } else {
        $upload_result = meel_handle_upload($conn, 'video', function ($post, $files, $holdId = 0, $attemptId = 0) use ($uploader) {
            return $uploader->processVideo($post, $files, $holdId, $attemptId);
        }, 'upload_video');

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
            $new_attempt = UploadAttempt::create($conn, (int)$user_id, 'video');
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
    <meta name="description" content="<?= meel_te('video.upload.meta_desc') ?>">
    <meta property="og:title" content="<?= meel_te('video.upload.meta_title') ?>">
    <meta property="og:description" content="<?= meel_te('video.upload.meta_og_desc') ?>">
    <title><?= meel_te('video.upload.meta_title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('video', '../assets/css/video'); ?>
    <link rel="stylesheet" href="../assets/css/font.css?v=<?= filemtime(__DIR__ . '/../assets/css/font.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/design-tokens.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/design-tokens.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/upload-form.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/upload-form.css') ?>">
    <link rel="stylesheet" href="../assets/css/video/upload/main.css?v=<?= filemtime(__DIR__ . '/../assets/css/video/upload/main.css') ?>">
</head>

<body>
    <div class="page-wrap">

        <nav class="top-nav">
            <a href="../" class="nav-brand">MEeL<span>Video</span></a>
            <div class="nav-sep"></div>
            <a href="beranda" class="nav-crumb"><?= meel_te('video.collection') ?></a>
            <span class="nav-chevron">›</span>
            <span class="nav-crumb-current"><?= meel_te('video.upload.crumb') ?></span>
            <?php if ($is_admin): ?>
                <span class="admin-badge"><i data-lucide="shield" style="width:10px;height:10px;"></i> Admin</span>
            <?php endif; ?>
        </nav>

        <div class="upload-layout">

            <aside class="sidebar-panel">

                <div class="hero-icon">
                    <div class="hero-icon-ring">
                        <i data-lucide="clapperboard" style="width:28px;height:28px;color:var(--accent);"></i>
                    </div>
                    <div style="position:relative;z-index:1;text-align:center;">
                        <div style="font-family:'Syne',sans-serif;font-size:13px;font-weight:800;color:#e2e6ef;text-transform:uppercase;letter-spacing:.1em;"><?= meel_te('video.upload.heading') ?></div>
                        <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#455060;margin-top:3px;">MP4 · WEBM · MKV</div>
                    </div>
                </div>

                <div class="stats-strip">
                    <?php if ($meelcoin_enabled): ?>
                        <div class="stat-chip" style="grid-column:1/-1;">
                            <div class="stat-number" style="font-size:15px;color:#facc15;<?= $is_admin ? '' : 'cursor:help;' ?>"
                                <?php if (!$is_admin): ?>
                                    title="<?= htmlspecialchars($coin_balance >= $coin_max ? meel_t('video.upload.balance_full') : ($coin_countdown > 0 ? meel_t('video.upload.refill_next', ['time' => meel_t('video.upload.refill_time', ['h' => floor($coin_countdown / 3600), 'm' => floor(($coin_countdown % 3600) / 60)])]) : meel_t('video.upload.refill_ready')), ENT_QUOTES, 'UTF-8') ?>"
                                <?php endif; ?>
                            ><?= $is_admin ? '∞' : htmlspecialchars((string) $coin_balance) ?></div>
                            <div class="stat-label">MEeLCoin</div>
                            <?php if (!$is_admin): ?>
                                <div class="stat-label" style="font-size:8px;letter-spacing:.08em;margin-top:2px;">
                                    <?= meel_te('video.upload.stat_held') ?> <span id="coin-held"><?= (int)$coin_held ?></span> · <?= meel_te('video.upload.stat_available') ?> <span id="coin-available"><?= (int)$coin_available ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$is_admin): ?>
                            <div class="stat-chip">
                                <div class="stat-number" style="font-size:11px;color:#f97316;"><?= htmlspecialchars((string) $coin_cost) ?></div>
                                <div class="stat-label"><?= meel_te('video.upload.stat_cost') ?></div>
                            </div>
                            <div class="stat-chip">
                                <div class="stat-number" style="font-size:11px;"><?= htmlspecialchars((string) $total_uploads) ?></div>
                                <div class="stat-label"><?= meel_te('video.upload.stat_total') ?></div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="stat-chip">
                            <div class="stat-number"><?= htmlspecialchars((string) $hour_count) ?></div>
                            <div class="stat-label"><?= meel_te('video.upload.stat_hour') ?></div>
                        </div>
                        <div class="stat-chip">
                            <div class="stat-number"><?= htmlspecialchars((string) $total_uploads) ?></div>
                            <div class="stat-label"><?= meel_te('video.upload.stat_total') ?></div>
                        </div>
                        <div class="stat-chip">
                            <div class="stat-number" style="font-size:15px;"><?= htmlspecialchars((string) $hourly_limit) ?></div>
                            <div class="stat-label"><?= meel_te('video.upload.stat_hourly_limit') ?></div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="guide-list">
                    <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#455060;padding-left:2px;"><?= meel_te('video.upload.guide_heading') ?></div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="file-video" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title"><?= meel_te('video.upload.guide_format_title') ?></div>
                            <div class="guide-desc"><?= meel_te('video.upload.guide_format_desc') ?></div>
                        </div>
                    </div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="image" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title">Thumbnail</div>
                            <div class="guide-desc"><?= meel_te('video.upload.guide_thumb_desc') ?></div>
                        </div>
                    </div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="clock" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title"><?= meel_te('video.upload.guide_process_title') ?></div>
                            <div class="guide-desc"><?= meel_te('video.upload.guide_process_desc') ?></div>
                        </div>
                    </div>
                    <?php if ($is_admin): ?>
                        <div class="guide-item" style="border-color:var(--accent-border);background:var(--accent-dim);">
                            <div class="guide-icon"><i data-lucide="shield" style="width:13px;height:13px;color:var(--accent);"></i></div>
                            <div>
                                <div class="guide-title" style="color:var(--accent);"><?= meel_te('video.upload.guide_admin_title') ?></div>
                                <div class="guide-desc"><?= meel_te('video.upload.guide_admin_desc') ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

            </aside>

            <section class="form-panel">
                <div class="form-header">
                    <div>
                        <h1 class="form-title"><?= meel_te('video.upload.greeting') ?> <span><?= htmlspecialchars($user) ?></span></h1>
                        <p class="form-subtitle"><?= meel_te('video.upload.form_subtitle') ?></p>
                    </div>
                    <i data-lucide="upload-cloud" style="width:36px;height:36px;color:var(--accent);opacity:.3;flex-shrink:0;margin-top:4px;"></i>
                </div>

                <?php if ($status === "success"): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" style="width:15px;height:15px;flex-shrink:0;"></i>
                        <?= meel_te('video.upload.upload_success') ?>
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
                            <label class="field-label" for="f-title"><?= meel_te('video.upload.title_label') ?></label>
                            <button type="button" id="btn-auto-meta" class="btn-auto"
                                onclick="autoFillMetadata()"
                                title="<?= meel_te('video.upload.auto_title') ?>">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4V2"/><path d="M15 16V8"/><path d="M9 10V2"/><path d="M9 22V16"/><path d="M12 10h.01"/><path d="M12 16h.01"/></svg>
                                Auto
                            </button>
                        </div>
                        <input type="text" id="f-title" name="title" required
                            placeholder="<?= meel_te('video.upload.title_placeholder') ?>"
                            class="field-input">
                    </div>

                    <div class="field-group" style="flex:1;display:flex;flex-direction:column;">
                        <label class="field-label" for="f-desc"><?= meel_te('video.upload.desc_label') ?></label>
                        <textarea id="f-desc" name="description"
                            placeholder="<?= meel_te('video.upload.desc_placeholder') ?>"
                            class="field-input" style="flex:1;min-height:100px;resize:none;"></textarea>
                    </div>

                    <div class="divider" style="margin:0;"></div>

                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <label class="field-label"><?= meel_te('video.upload.file_label') ?></label>
                        <div class="drop-grid">

                            <div class="drop-zone" id="video-zone">
                                <input type="file" name="video" accept=".mp4,.webm,.mkv" required
                                    id="video-input" onchange="handleVideoFile(this)" aria-label="<?= meel_te('video.upload.video_input_aria') ?>">
                                <div class="drop-zone-icon">
                                    <i data-lucide="file-video" style="width:18px;height:18px;color:var(--accent);"></i>
                                </div>
                                <div class="drop-zone-label" id="video-label"><?= meel_te('video.upload.video_drop') ?></div>
                                <div class="drop-zone-sub">MP4 · WEBM · MKV</div>
                            </div>

                            <div class="drop-zone" id="thumb-zone">
                                <input type="file" name="thumbnail" accept=".jpg,.jpeg,.png,.webp,.gif,.avif,.bmp,.ico,image/*"
                                    id="thumb-input" onchange="handleThumbFile(this)" aria-label="<?= meel_te('video.upload.thumb_input_aria') ?>">
                                <img id="thumb-preview" class="thumb-mini" alt="<?= meel_te('video.upload.thumb_preview_alt') ?>">
                                <div class="drop-zone-icon" id="thumb-icon-wrap">
                                    <i data-lucide="image" style="width:18px;height:18px;color:#4a5568;"></i>
                                </div>
                                <div class="drop-zone-label" id="thumb-label">Thumbnail</div>
                                <div class="drop-zone-sub" id="thumb-sub"><?= meel_te('video.upload.thumb_sub') ?></div>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <label class="field-label"><?= meel_te('video.upload.subtitle_label') ?></label>

                        <div class="drop-zone drop-zone-subtitle" id="subtitle-zone">
                            <input type="file" name="subtitle" accept=".vtt,.srt"
                                id="subtitle-input" onchange="handleSubtitleFile(this)" aria-label="<?= meel_te('video.upload.subtitle_input_aria') ?>">
                            <div class="drop-zone-icon">
                                <i data-lucide="captions" style="width:18px;height:18px;color:var(--accent);"></i>
                            </div>
                            <div class="drop-zone-text">
                                <div class="drop-zone-label" id="subtitle-label">Subtitle</div>
                                <div class="drop-zone-sub" id="subtitle-sub"><?= meel_te('video.upload.subtitle_sub') ?></div>
                            </div>
                        </div>

                        <div class="field-group" id="subtitle-lang-wrap" style="display:none;">
                            <label class="field-label" for="f-subtitle-lang-trigger"><?= meel_te('video.upload.subtitle_lang') ?></label>
                            <div class="lang-dropdown" id="f-subtitle-lang-dropdown" data-name="subtitle_lang">
                                <button type="button" class="lang-trigger" id="f-subtitle-lang-trigger"
                                    aria-haspopup="listbox" aria-expanded="false">
                                    <span class="lang-trigger-label" id="f-subtitle-lang-label"><?= htmlspecialchars(lang_map()['id'] ?? 'Indonesia') ?></span>
                                    <i data-lucide="chevron-down" class="lang-trigger-chevron"></i>
                                </button>
                                <div class="lang-options hidden" role="listbox" aria-label="<?= meel_te('video.upload.subtitle_lang_aria') ?>">
                                    <?php foreach (lang_map() as $_lang_code => $_lang_label): ?>
                                        <button type="button" class="lang-option<?= $_lang_code === 'id' ? ' active' : '' ?>"
                                            data-lang="<?= htmlspecialchars($_lang_code) ?>" role="option"
                                            aria-selected="<?= $_lang_code === 'id' ? 'true' : 'false' ?>"><?= htmlspecialchars($_lang_label) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="subtitle_lang" id="f-subtitle-lang" value="id">
                        </div>
                    </div>

                    <div style="margin-top:auto;">
                        <button type="submit" name="upload" id="btn-upload" class="btn-primary">
                            <i data-lucide="upload" style="width:15px;height:15px;"></i>
                            <?= meel_te('video.upload.start_upload') ?>
                        </button>
                    </div>

                    <div class="footer-links">
                        <a href="beranda" class="footer-link"><?= meel_te('video.collection') ?></a>
                        <a href="../" class="footer-link"><?= meel_te('video.upload.portal') ?></a>
                        <a href="../music/upload" class="footer-link accent"><?= meel_te('video.upload.open_music') ?></a>
                        <a href="../upload" class="footer-link"
                            onclick="return meelAlertRedirect({ title:<?= htmlspecialchars(json_encode(meel_t('video.upload.advanced_title')), ENT_QUOTES, 'UTF-8') ?>, text:<?= htmlspecialchars(json_encode(meel_t('video.upload.advanced_text')), ENT_QUOTES, 'UTF-8') ?>, icon:'info', redirectUrl:'../upload' })">
                            <?= meel_te('video.upload.advanced_upload') ?>
                        </a>
                    </div>
                </form>
            </section>

        </div>

    </div>

    <?php include __DIR__ . '/../partials/footer.php'; ?>

    <div id="upload-overlay">
        <div class="overlay-card">
            <div class="upload-ring">
                <div class="upload-ring-inner"></div>
            </div>
            <div style="width:100%;text-align:center;display:flex;flex-direction:column;gap:8px;">
                <div class="overlay-title"><?= meel_te('video.upload.overlay_title') ?></div>
                <div class="overlay-filename" id="overlay-filename"><?= meel_te('video.upload.overlay_preparing') ?></div>
            </div>
            <div style="width:100%;display:flex;flex-direction:column;gap:8px;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <div class="overlay-status" id="overlay-status"><?= meel_te('video.upload.overlay_sending') ?></div>
                    <div id="overlay-pct" style="font-family:'Syne',sans-serif;font-size:13px;font-weight:800;color:#e2e6ef;">0%</div>
                </div>
                <div class="progress-track">
                    <div class="progress-bar" id="progress-bar"></div>
                </div>
            </div>
            <div class="overlay-note">
                <?= meel_te('video.upload.overlay_note1') ?><br>
                <?= meel_te('video.upload.overlay_note2') ?>
            </div>
        </div>
    </div>
    <script src="../assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>"></script>
    <script src="../assets/js/compatibilitas/script.min.js<?= meel_asset_version('assets/js/compatibilitas/script.min.js') ?>"></script>
    <script src="../assets/js/shared/lang-dropdown.js<?= meel_asset_version('assets/js/shared/lang-dropdown.js') ?>"></script>
    <script src="../assets/js/shared/htmx-lucide.js<?= meel_asset_version('assets/js/shared/htmx-lucide.js') ?>"></script>
    <script>
        <?php if ($alert_message !== ""): ?>
            meelAlertRedirect({
                title: <?= json_encode(meel_t('video.upload.heading')) ?>,
                text: <?= json_encode($alert_message) ?>,
                icon: 'warning',
                redirectUrl: 'upload'
            });
        <?php endif; ?>
        <?php if ($status === "success"): ?>
            Swal.fire({
                title: <?= json_encode(meel_t('video.upload.success_title')) ?>,
                text: <?= json_encode(meel_t('video.upload.success_text')) ?>,
                icon: 'success',
                confirmButtonColor: '#dc2626',
                background: '#0e1118',
                color: '#fff'
            });
        <?php endif; ?>
    </script>
    <script src="../assets/js/shared/upload-progress.js<?= meel_asset_version('assets/js/shared/upload-progress.js') ?>"></script>
    <script src="../assets/js/shared/upload-heartbeat.js<?= meel_asset_version('assets/js/shared/upload-heartbeat.js') ?>"></script>
    <script src="../assets/js/shared/upload-preview.js<?= meel_asset_version('assets/js/shared/upload-preview.js') ?>"></script>
    <script src="../assets/js/video/upload/upload.js<?= meel_asset_version('assets/js/video/upload/upload.js') ?>"></script>
</body>

</html>
