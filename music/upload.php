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
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $_META_TITLE = 'Upload | MEeL Music';
    $_META_DESC = 'Upload musik ke MEeL Music Library. Format audio: FLAC, MP3, WAV, OPUS, OGG, M4A.';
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
            <a href="beranda" class="nav-crumb">Koleksi</a>
            <span class="nav-chevron">›</span>
            <span class="nav-crumb-current">Unggah</span>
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
                        <div style="font-family:'Syne',sans-serif;font-size:13px;font-weight:800;color:#e2e6ef;text-transform:uppercase;letter-spacing:.1em;">Unggah Musik</div>
                        <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#cbd5e1;margin-top:3px;">FLAC · MP3 · WAV · OPUS</div>
                    </div>
                </div>
                <div class="stats-strip">
                    <?php if ($meelcoin_enabled): ?>
                        <div class="stat-chip" style="grid-column:1/-1;">
                            <div class="stat-number" style="font-size:15px;color:#facc15;<?= $is_admin ? '' : 'cursor:help;' ?>"
                                <?php if (!$is_admin): ?>
                                    title="<?= htmlspecialchars($coin_balance >= $coin_max ? 'Saldo penuh' : 'Refill berikutnya: ' . ($coin_countdown > 0 ? floor($coin_countdown / 3600) . 'j ' . floor(($coin_countdown % 3600) / 60) . 'm lagi' : 'Siap refill'), ENT_QUOTES, 'UTF-8') ?>"
                                <?php endif; ?>
                            ><?= $is_admin ? '∞' : htmlspecialchars((string) $coin_balance) ?></div>
                            <div class="stat-label">MEeLCoin</div>
                            <?php if (!$is_admin): ?>
                                <div class="stat-label" style="font-size:8px;letter-spacing:.08em;margin-top:2px;">
                                    Ditahan <span id="coin-held"><?= (int)$coin_held ?></span> · Tersedia <span id="coin-available"><?= (int)$coin_available ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$is_admin): ?>
                            <div class="stat-chip">
                                <div class="stat-number" style="font-size:11px;color:#f97316;"><?= htmlspecialchars((string) $coin_cost) ?></div>
                                <div class="stat-label">Biaya</div>
                            </div>
                            <div class="stat-chip">
                                <div class="stat-number" style="font-size:11px;"><?= htmlspecialchars((string) $total_uploads) ?></div>
                                <div class="stat-label">Total</div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="stat-chip">
                            <div class="stat-number"><?= htmlspecialchars((string) $hour_count) ?></div>
                            <div class="stat-label">Jam Ini</div>
                        </div>
                        <div class="stat-chip">
                            <div class="stat-number"><?= htmlspecialchars((string) $total_uploads) ?></div>
                            <div class="stat-label">Total</div>
                        </div>
                        <div class="stat-chip">
                            <div class="stat-number" style="font-size:15px;"><?= htmlspecialchars((string) $hourly_limit) ?></div>
                            <div class="stat-label">Limit/Jam</div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="guide-list">
                    <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.16em;color:#455060;padding-left:2px;">Panduan Unggah</div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="file-audio" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title">Format Audio</div>
                            <div class="guide-desc">FLAC, MP3, WAV, OPUS, OGG, atau M4A. Dikonversi ke Opus; file yang sudah terverifikasi Opus tidak dikonversi ulang. Jika konversi gagal, upload dibatalkan.</div>
                        </div>
                    </div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="image" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title">Cover Art</div>
                            <div class="guide-desc">Opsional. Jika tidak diupload, cover diambil dari metadata file audio (ID3/FLAC).</div>
                        </div>
                    </div>
                    <div class="guide-item">
                        <div class="guide-icon"><i data-lucide="clock" style="width:13px;height:13px;color:var(--accent);"></i></div>
                        <div>
                            <div class="guide-title">Durasi Maks.</div>
                            <div class="guide-desc"><?= $is_admin ? 'Admin: tidak terbatas durasi.' : 'User: maksimal 5 menit (300 detik).' ?></div>
                        </div>
                    </div>
                    <?php if ($is_admin): ?>
                        <div class="guide-item" style="border-color:var(--accent-border);background:var(--accent-dim);">
                            <div class="guide-icon"><i data-lucide="shield" style="width:13px;height:13px;color:var(--accent);"></i></div>
                            <div>
                                <div class="guide-title" style="color:var(--accent);">Mode Admin</div>
                                <div class="guide-desc">Akses Anti Transcode tersedia. Simpan file audio asli tanpa kompresi Opus.</div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </aside>
            <section class="form-panel">
                <div class="form-header">
                    <div>
                        <h1 class="form-title">Tambah <span>Lagu Baru</span></h1>
                        <p class="form-subtitle">Tambahkan lagu ke koleksi musik</p>
                    </div>
                    <i data-lucide="music-2" style="width:36px;height:36px;color:var(--accent);opacity:.3;flex-shrink:0;margin-top:4px;"></i>
                </div>
                <?php if ($status === "success"): ?>
                    <div class="alert alert-success">
                        <i data-lucide="check-circle" style="width:15px;height:15px;flex-shrink:0;"></i>
                        Berhasil ditambahkan ke Music Library!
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
                            <label class="field-label" for="f-title">Judul Lagu</label>
                            <button type="button" id="btn-auto-meta" class="btn-auto"
                                onclick="autoFillMetadata()"
                                title="Isi otomatis dari metadata file audio (ID3/FLAC)">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4V2"/><path d="M15 16V8"/><path d="M9 10V2"/><path d="M9 22V16"/><path d="M12 10h.01"/><path d="M12 16h.01"/></svg>
                                Auto
                            </button>
                        </div>
                        <input type="text" id="f-title" name="title" required
                            placeholder="Judul Lagu..."
                            class="field-input">
                    </div>
                    <div class="two-col">
                        <div class="field-group">
                            <label class="field-label" for="f-artist">Artis</label>
                            <input type="text" id="f-artist" name="artist" required
                                placeholder="Artis..." class="field-input">
                        </div>
                        <div class="field-group">
                            <label class="field-label" for="f-album">Album</label>
                            <input type="text" id="f-album" name="album"
                                placeholder="Album (Opsional)..." class="field-input">
                        </div>
                    </div>
                    <div class="field-group" style="flex:1;display:flex;flex-direction:column;">
                        <label class="field-label" for="f-desc">Deskripsi / Keterangan</label>
                        <textarea id="f-desc" name="description"
                            placeholder="Masukkan deskripsi lagu... (opsional)"
                            class="field-input" style="flex:1;min-height:100px;resize:none;"></textarea>
                    </div>
                    <div class="divider" style="margin:0;"></div>
                    <div class="field-group">
                        <label class="field-label">Lirik (Opsional)</label>
                        <div class="drop-grid">
                            <div class="drop-zone" id="lyrics-zone">
                                <input type="file" name="lyrics" accept=".lrc,.txt"
                                    id="lyrics-input" onchange="handleLyricsFile(this)" aria-label="Pilih file lirik (.lrc atau .txt)">
                                <div class="drop-zone-icon">
                                    <i data-lucide="file-text" style="width:18px;height:18px;color:var(--accent);"></i>
                                </div>
                                <div class="drop-zone-label" id="lyrics-label">Seret &amp; Jatuhkan LRC</div>
                                <div class="drop-zone-sub">Format .lrc atau .txt</div>
                            </div>
                            <div style="flex:1;min-width:0;display:flex;flex-direction:column;gap:8px;">
                                <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:#455060;">Atau paste lirik langsung</div>
                                <textarea name="lyrics_text" id="lyrics-text"
                                    placeholder="Tempel lirik di sini... (opsional, bisa diedit nanti via Penyunting LRC)"
                                    class="field-input" style="flex:1;min-height:80px;resize:none;font-size:12px;"></textarea>
                            </div>
                        </div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <label class="field-label">File Audio & Sampul</label>
                        <div class="drop-grid">
                            <div class="drop-zone" id="audio-zone">
                                <input type="file" name="media" accept=".flac,.mp3,.wav,.opus,.ogg,.m4a" required
                                    id="audio-input" onchange="handleAudioFile(this)" aria-label="Pilih atau jatuhkan file audio untuk mengunggah lagu">
                                <div class="drop-zone-icon">
                                    <i data-lucide="file-audio" style="width:18px;height:18px;color:var(--accent);"></i>
                                </div>
                                <div class="drop-zone-label" id="audio-label">Seret &amp; Jatuhkan Audio</div>
                                <div class="drop-zone-sub">FLAC · MP3 · WAV · OPUS</div>
                            </div>
                            <div class="drop-zone" id="cover-zone">
                                <input type="file" name="thumbnail" accept=".jpg,.jpeg,.png,.webp,.gif,.avif,.bmp,.ico,image/*"
                                    id="cover-input" onchange="handleCoverFile(this)" aria-label="Pilih atau jatuhkan sampul untuk lagu">
                                <img id="cover-preview" class="thumb-mini" alt="pratinjau">
                                <div class="drop-zone-icon" id="cover-icon-wrap">
                                    <i data-lucide="image" style="width:18px;height:18px;color:#4a5568;"></i>
                                </div>
                                <div class="drop-zone-label" id="cover-label">Sampul</div>
                                <div class="drop-zone-sub" id="cover-sub">Opsional · Auto dari ID3</div>
                            </div>
                        </div>
                    </div>
                    <?php if ($is_admin): ?>
                        <div class="toggle-card">
                            <div>
                                <div style="font-size:11px;font-weight:700;color:var(--accent);text-transform:uppercase;letter-spacing:.1em;">Anti Transcode</div>
                                <div style="font-size:10px;color:#cbd5e1;margin-top:2px;">Simpan file asli tanpa konversi ke Opus</div>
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
                            Simpan ke MEeL Musik
                        </button>
                    </div>
                    <div class="footer-links">
                        <a href="beranda" class="footer-link">Koleksi</a>
                        <a href="../" class="footer-link">Portal</a>
                        <a href="../video/upload" class="footer-link accent">Buka Video</a>
                        <a href="../upload" class="footer-link"
                            onclick="return meelAlertRedirect({ title:'Upload Lanjutan', text:'Anda dan Server memerlukan koneksi internet', icon:'info', redirectUrl:'../upload' })">
                            Upload Lanjutan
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
                <div class="overlay-title">Mengupload Musik...</div>
                <div class="overlay-filename" id="overlay-filename">Mempersiapkan file</div>
            </div>
            <div style="width:100%;display:flex;flex-direction:column;gap:8px;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <div class="overlay-status" id="overlay-status">Mengirim ke server</div>
                    <div id="overlay-pct" style="font-family:'Syne',sans-serif;font-size:13px;font-weight:800;color:#e2e6ef;">0%</div>
                </div>
                <div class="progress-track">
                    <div class="progress-bar" id="progress-bar"></div>
                </div>
            </div>
            <div class="overlay-note">
                Jangan tutup atau refresh halaman ini.<br>
                File FLAC besar memerlukan waktu lebih lama.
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
                title: 'Berhasil!',
                text: 'Lagu berhasil ditambahkan ke Music Library.',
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
                    meelAlertRedirect({ title: 'Format Tidak Didukung', text: 'Gunakan file .lrc atau .txt', icon: 'warning', redirectUrl: 'upload' });
                    input.value = '';
                    return;
                }
                if (f.size > 2 * 1024 * 1024) {
                    meelAlertRedirect({ title: 'File Terlalu Besar', text: 'Maksimal 2MB', icon: 'warning', redirectUrl: 'upload' });
                    input.value = '';
                    return;
                }
                if (label) label.textContent = f.name;
            } else {
                if (label) label.textContent = 'Seret & Jatuhkan LRC';
            }
        }
    </script>
</body>

</html>

<!-- reference build: MEeL-C5H9NO2 [e157f88ec2f9b5d2] -->
