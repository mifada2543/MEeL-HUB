<?php
/* reference build: MEeL-C3H7NO2S [ffd332a] */
require_once __DIR__ . '/modules/core/helpers.php';
error_reporting(E_ALL);
ini_set('display_errors', 0);
ignore_user_abort(true);
set_time_limit(0);
putenv("LD_LIBRARY_PATH=/usr/lib/x86_64-linux-gnu:/usr/local/lib");
putenv("PATH=/usr/local/bin:/usr/bin:/bin");
require_once __DIR__ . '/auth/auth.php';
require_once __DIR__ . '/auth/config.php';
require_once __DIR__ . '/modules/core/activity_logger.php';
require_once __DIR__ . '/modules/core/Transcoder.php';
require_once __DIR__ . '/modules/core/BrowserProgressObserver.php';
require_once __DIR__ . '/modules/core/GarbageCollector.php';
require_once __DIR__ . '/modules/media/MediaLibrary.php';
require_once __DIR__ . '/modules/core/MeelCoin.php';
require_once __DIR__ . '/modules/core/Notification.php';
meel_storage_guard();
GarbageCollector::run();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return false;
    if (strpos($errfile, 'node_modules') !== false || strpos($errfile, 'vendor') !== false) return false;
    error_log('[MEeL-Upload] ' . $errfile . ':' . $errline . ' - ' . $errstr);
    if (connection_aborted() || connection_status() !== CONNECTION_NORMAL) return true;
    $safe_msg = basename($errfile) . ": $errstr (Line $errline)";
    $js = 'if(typeof meelError==="function"){meelError(' . json_encode($safe_msg, JSON_HEX_TAG | JSON_HEX_AMP) . ')}';
    echo '<script>' . $js . '</script>';
    echo str_repeat(' ', 1024);
    flush();
    return true;
});
register_shutdown_function(function () {
    if (connection_aborted() || connection_status() !== CONNECTION_NORMAL) return;
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        error_log('[MEeL-Upload] Fatal: ' . ($error['message'] ?? '') . ' in ' . ($error['file'] ?? '') . ':' . ($error['line'] ?? 0));
        $js = 'if(typeof meelError==="function"){meelError(' . json_encode($error['message'], JSON_HEX_TAG | JSON_HEX_AMP) . ')}';
        echo '<script>' . $js . '</script>';
        echo str_repeat(' ', 1024);
        flush();
    }
});
$message = "";
$rate_limit_msg = "";
require_once __DIR__ . '/modules/core/System.php';
$sys = new System($conn);
$is_busy = $sys->isServerBusy();
$user_role = get_user_role($conn, (int)$_SESSION['user_id']);
require_upload_role($user_role);
$is_admin = ($user_role === 'admin');
$get_queue_status = function(int $uid, string $type): ?string {
    global $conn;
    $safe_type = $conn->real_escape_string($type === 'music' ? 'music' : 'video');
    $q = $conn->query(
        "SELECT status FROM upload_queue WHERE user_id = {$uid} AND media_type = '{$safe_type}' ORDER BY id DESC LIMIT 1"
    );
    if (!$q) return null;
    $row = $q->fetch_assoc();
    return $row['status'] ?? null;
};
$transcoder = new Transcoder($conn, $_SESSION['user_id'], new BrowserProgressObserver($is_admin));
register_shutdown_function([$transcoder, 'terminateAllProcesses']);
GarbageCollector::releaseStaleQueueRowsThrottled($conn, 5, ['upload_queue']);
if (!$is_admin) {
    GarbageCollector::sweepUploadAccounting($conn);
}
$q_active = $conn->query("SELECT COUNT(*) FROM upload_queue WHERE status='processing'");
$active_count = $q_active ? (int)$q_active->fetch_row()[0] : 0;
$meelcoin_enabled = MeelCoin::isEnabled($conn);
$coin_balance = 0;
$coin_held = 0;
$coin_available = 0;
$coin_max = 0;
$coin_cost = 0;
$coin_countdown = 0;
$upload_max = 0;
$quota_video_used = 0;
$quota_music_used = 0;
$quota_video_remaining = 0;
$quota_music_remaining = 0;
if ($meelcoin_enabled) {
    if (!$is_admin) {
        MeelCoin::refill($conn, (int)$_SESSION['user_id'], $user_role);
    }
    $coin_balance = $is_admin ? -1 : MeelCoin::getBalance($conn, (int)$_SESSION['user_id']);
    if (!$is_admin) {
        $coin_summary = MeelCoin::getBalanceSummary($conn, (int)$_SESSION['user_id']);
        $coin_balance = $coin_summary['total'];
        $coin_held = $coin_summary['held'];
        $coin_available = $coin_summary['available'];
    }
    $coin_max = $is_admin ? -1 : MeelCoin::getMax($conn, $user_role);
    $coin_cost = MeelCoin::getCost($conn, 'advanced');
    $coin_countdown = $is_admin ? 0 : MeelCoin::getRefillCountdown($conn, (int)$_SESSION['user_id'], $user_role);
} else {
    $upload_max = get_upload_hourly_limit($user_role);
    $quota_video_used = ($user_role === 'admin') ? 0 : get_hourly_upload_count($conn, (int)$_SESSION['user_id'], 'video');
    $quota_music_used = ($user_role === 'admin') ? 0 : get_hourly_upload_count($conn, (int)$_SESSION['user_id'], 'music');
    $quota_video_remaining = ($user_role === 'admin') ? -1 : $upload_max - $quota_video_used;
    $quota_music_remaining = ($user_role === 'admin') ? -1 : $upload_max - $quota_music_used;
}
$coin_active = $meelcoin_enabled && !$is_admin && $coin_cost > 0;
$upload_attempt_token = '';
$upload_attempt_id = 0;
$coin_hold_id = 0;
if ($coin_active && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $new_attempt = UploadAttempt::create($conn, (int)$_SESSION['user_id'], 'advanced');
    if ($new_attempt !== null) {
        $upload_attempt_id = (int)$new_attempt['id'];
        $upload_attempt_token = (string)$new_attempt['token'];
    }
}
$fail_upload_attempt = static function (string $reason) use (&$upload_attempt_id, $conn): void {
    if ($upload_attempt_id > 0) {
        UploadAttempt::fail($conn, $upload_attempt_id, $reason);
    }
};
$complete_upload_attempt = static function () use (&$upload_attempt_id, $conn): void {
    if ($upload_attempt_id > 0) {
        UploadAttempt::complete($conn, $upload_attempt_id);
    }
};
$send_coin_notification = static function (string $detail) use ($conn, $coin_cost): void {
    if (!class_exists('Notification')) {
        return;
    }
    try {
        $summary = MeelCoin::getBalanceSummary($conn, (int)$_SESSION['user_id']);
        Notification::create(
            $conn,
            (int)$_SESSION['user_id'],
            'meelcoin',
            meel_t('upload_advanced.coin_usage_title'), meel_t('upload_advanced.coin_usage_body', ['detail' => $detail, 'cost' => $coin_cost, 'total' => $summary['total'], 'available' => $summary['available']])
        );
    } catch (\Throwable $e) {
        error_log('[MEeL-Upload] Gagal membuat notifikasi MEeLCoin: ' . $e->getMessage());
    }
};
$is_confirmed_download_failure = static function (string $msg): bool {
    if ($msg === '' || $msg === 'DISCONNECTED') return true;
    foreach (['Download gagal', 'Download failed', 'File audio tidak ditemukan', 'The audio file was not found'] as $prefix) {
        if (str_starts_with($msg, $prefix)) return true;
    }
    return false;
};
if (isset($_GET['success'])) {
    $message = 'success';
    MediaLibrary::clearCountsCache();
    log_activity($conn, (int)$_SESSION['user_id'], 'upload_url', 'media');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['url'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $message = 'csrf_invalid';
    } elseif ($is_busy) {
        $message = 'busy';
    } else {
        if ($coin_active) {
            if ($coin_available < $coin_cost) {
                $message = 'rate_limit';
                $rate_limit_msg = meel_t('upload_advanced.coin_not_enough', ['needed' => $coin_cost, 'available' => $coin_available, 'total' => $coin_balance, 'held' => $coin_held]);
            }
        }
        if ($message === '') {
            if ($coin_active) {
                $post_token = trim((string)($_POST['upload_attempt'] ?? ''));
                $attempt = UploadAttempt::findActiveByToken($conn, $post_token, (int)$_SESSION['user_id']);
                if ($attempt === null) {
                    $new_attempt = UploadAttempt::create($conn, (int)$_SESSION['user_id'], 'advanced');
                    if ($new_attempt !== null) {
                        $attempt = UploadAttempt::get($conn, (int)$new_attempt['id']);
                        $upload_attempt_token = (string)$new_attempt['token'];
                    }
                } else {
                    $upload_attempt_token = $post_token;
                }
                if ($attempt === null) {
                    $message = 'rate_limit';
                    $rate_limit_msg = meel_t('upload_advanced.rate_limit_session_invalid');
                } else {
                    $upload_attempt_id = (int)$attempt['id'];
                    $hold = MeelCoin::hold($conn, (int)$_SESSION['user_id'], $coin_cost, 'upload_advanced', 'advanced');
                    if (!$hold['ok']) {
                        UploadAttempt::fail($conn, $upload_attempt_id, 'hold_failed');
                        $message = 'rate_limit';
                        $rate_limit_msg = $hold['error'];
                    } else {
                        $coin_hold_id = (int)$hold['hold_id'];
                        if (!UploadAttempt::attachHold($conn, $upload_attempt_id, $coin_hold_id, (int)$_SESSION['user_id'])) {
                            MeelCoin::releaseHold($conn, $coin_hold_id, 'attempt_bind_failed');
                            UploadAttempt::fail($conn, $upload_attempt_id, 'attempt_bind_failed');
                            $coin_hold_id = 0;
                            $message = 'rate_limit';
                            $rate_limit_msg = meel_t('upload_advanced.rate_limit_bind_failed');
                        } else {
                            UploadAttempt::registerShutdownGuard($conn, $upload_attempt_id);
                            UploadAttempt::setStage($conn, $upload_attempt_id, 'starting');
                            DownloadService::setPendingCoinCost($coin_cost);
                            DownloadService::setPendingCoinHold($coin_hold_id);
                            DownloadService::setPendingAttemptId($upload_attempt_id);
                        }
                    }
                }
            }
        }
        if ($message === '') {
            $coin_deducted = $coin_hold_id > 0;
            $type = $_POST['type'] ?? '';
            if (!$meelcoin_enabled) {
                $limit_table = ($type === 'music') ? 'music' : 'video';
                $limit = $sys->checkRateLimit($_SESSION['user_id'], $limit_table, $user_role);
                if (!$limit['allowed']) {
                    $message = 'rate_limit';
                    $rate_limit_msg = meel_t('upload_advanced.rate_limit_upload', ['minutes' => $limit['minutes']]);
                }
            }
            if ($message === '') {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                try {
                    $url = trim($_POST['url']);
                    $message = $transcoder->processDownload($url, $type);
                if (is_string($message) && str_starts_with($message, 'ENCODE_MUSIC:')) {
                    $encodePayload = substr($message, strlen('ENCODE_MUSIC:'));
                    $payloadParts = explode('|', $encodePayload, 2);
                    $temp_file = $payloadParts[0];
                    $payloadMeta = null;
                    if (isset($payloadParts[1]) && $payloadParts[1] !== '') {
                        $decodedMeta = json_decode((string) base64_decode($payloadParts[1], true), true);
                        if (is_array($decodedMeta)) {
                            $payloadMeta = $decodedMeta;
                        }
                    }
                    while (ob_get_level()) {
                        ob_end_clean();
                    }
                    echo '<script>if(typeof meelPhase==="function"){meelPhase("encode");}</script>';
                    echo str_repeat(' ', 1024);
                    flush();
                    $meta_key = pathinfo($temp_file, PATHINFO_FILENAME);
                    $pending = $payloadMeta ?? (is_array($_SESSION['meel_pending_music'] ?? null)
                        ? ($_SESSION['meel_pending_music'][$meta_key] ?? null)
                        : null);
                    $enc_title = (string)($pending['title'] ?? 'Unknown');
                    $enc_artist = meel_music_artist($pending['artist'] ?? null);
                    $enc_album = (string)($pending['album'] ?? 'Single');
                    $enc_duration = (int)($pending['duration'] ?? 0);
                    $enc_desc = (string)($pending['description'] ?? 'Upload by MEeL Engine');
                    $queue_id = $transcoder->getLastQueueId();
                        try {
                            $result = $transcoder->encodeMusic(
                                $temp_file, $enc_title, $enc_artist, $enc_album, $enc_duration, $enc_desc,
                                $coin_hold_id, $upload_attempt_id, $queue_id
                            );
                    } catch (\Throwable $e) {
                        error_log('[MEeL-Upload] encodeMusic exception: ' . $e->getMessage());
                        $result = ['status' => 'error', 'msg' => meel_t('upload_advanced.encode_failed', ['message' => $e->getMessage()])];
                    }
                    if ($result['status'] === 'success') {
                        $already_processed = !empty($result['already_processed']);
                        if ($coin_active && !$already_processed) {
                            $hold = MeelCoin::getHold($conn, $coin_hold_id);
                            if ($hold === null || (string)$hold['status'] !== 'captured') {
                                $fail_upload_attempt('coin_not_captured');
                                $err_msg = json_encode(meel_t('upload_advanced.coin_not_captured'), JSON_HEX_TAG | JSON_HEX_AMP);
                                echo '<script>if(typeof meelError==="function"){meelError(' . $err_msg . ');}</script>';
                                echo str_repeat(' ', 1024);
                                flush();
                                exit;
                            }
                        }
                        $complete_upload_attempt();
                        if ($coin_active && !$already_processed) {
                            $send_coin_notification('Upload URL musik "' . $enc_title . '".');
                        }
                        try {
                            MediaLibrary::clearCountsCache();
                            log_activity($conn, (int)$_SESSION['user_id'], 'upload_music', 'music');
                        } catch (\Throwable $e) {
                            error_log('[MEeL-Upload] Musik tersimpan tetapi logging gagal: ' . $e->getMessage());
                        }
                        $done_title = json_encode($enc_title, JSON_HEX_TAG | JSON_HEX_AMP);
                        echo '<script>'
                           . 'if(typeof meelDone==="function"){meelDone(' . $done_title . ',"music/index.php");}'
                           . 'else{window.location.href="upload?success=1&file="+encodeURIComponent(' . json_encode($result['filename'], JSON_HEX_TAG | JSON_HEX_AMP) . ');}'
                           . '</script>';
                    } else {
                        $fail_upload_attempt('encode_failed');
                        $err_msg = json_encode($result['msg'] ?? meel_t('upload_advanced.encode_failed_generic'), JSON_HEX_TAG | JSON_HEX_AMP);
                        echo '<script>'
                           . 'if(typeof meelError==="function"){meelError(' . $err_msg . ');}'
                           . 'else{document.open();document.write("<pre style=\\"padding:2em;font:13px/1.6 monospace;color:#e55;background:#1a0000;white-space:pre-wrap;word-break:break-all\\">"+"<b style=\\"color:#f44\\">⚠ ' . meel_t('upload_advanced.encode_failed_label') . '</b><br><br>"+document.createTextNode(' . $err_msg . ').textContent.replace(/&/g,"&amp;").replace(/</g,"&lt;")+"</pre>");document.close();}'
                           . '</script>';
                    }
                    echo str_repeat(' ', 1024);
                    flush();
                    exit;
                }
                if (is_string($message) && str_starts_with($message, 'REDIRECT:')) {
                    $target = substr($message, strlen('REDIRECT:'));
                    while (ob_get_level()) {
                        ob_end_clean();
                    }
                    $target_attr = htmlspecialchars($target, ENT_QUOTES);
                    $target_js = json_encode($target, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
                    echo '<meta http-equiv="refresh" content="0;url=' . $target_attr . '">'
                       . '<script>'
                       . 'if (typeof window.meelRedirect === "function") { window.meelRedirect(' . $target_js . '); }'
                       . 'else { window.location.replace(' . $target_js . '); }'
                       . '</script></body></html>';
                    exit;
                }
                if (is_string($message) && str_starts_with($message, 'DONE:')) {
                    $done_title = substr($message, strlen('DONE:'));
                    if ($coin_active) {
                        $hold = MeelCoin::getHold($conn, $coin_hold_id);
                        if ($hold === null || (string)$hold['status'] !== 'captured') {
                            $fail_upload_attempt('coin_not_captured');
                            while (ob_get_level()) {
                                ob_end_clean();
                            }
                            $err_msg = json_encode('Upload video tidak dapat diverifikasi; MEeLCoin tidak dipotong.', JSON_HEX_TAG | JSON_HEX_AMP);
                            echo '<script>if(typeof meelError==="function"){meelError(' . $err_msg . ');}</script>';
                            echo str_repeat(' ', 1024);
                            flush();
                            exit;
                        }
                        $send_coin_notification('Upload URL video "' . $done_title . '".');
                    }
                    $complete_upload_attempt();
                    try {
                        MediaLibrary::clearCountsCache();
                        log_activity($conn, (int)$_SESSION['user_id'], 'upload_video', 'video');
                    } catch (\Throwable $e) {
                        error_log('[MEeL-Upload] Video tersimpan tetapi logging gagal: ' . $e->getMessage());
                    }
                    while (ob_get_level()) {
                        ob_end_clean();
                    }
                    $done_title_js = json_encode($done_title, JSON_HEX_TAG | JSON_HEX_AMP);
                    echo '<script>'
                       . 'if(typeof meelDone==="function"){meelDone(' . $done_title_js . ',"video/index.php");}'
                       . 'else{window.location.href="upload?success=1";}'
                       . '</script>';
                    echo str_repeat(' ', 1024);
                    flush();
                    exit;
                }
                if ($coin_deducted) {
                    $fail_upload_attempt('download_failed');
                }
                if (is_string($message) && $message === 'DISCONNECTED') {
                    $err_msg = json_encode(meel_t('upload_advanced.download_disconnected'), JSON_HEX_TAG | JSON_HEX_AMP);
                    echo '<script>'
                       . 'if(typeof meelError==="function"){meelError(' . $err_msg . ',"upload_advanced.php");}'
                       . 'else{document.open();document.write("<pre style=\\"padding:2em;font:13px/1.6 monospace;color:#e55;background:#1a0000;white-space:pre-wrap;word-break:break-all\\">"+"<b style=\\"color:#f44\\">⚠ ' . meel_t('upload_advanced.download_disconnected_label') . '</b><br><br>"+document.createTextNode(' . $err_msg . ').textContent.replace(/&/g,"&amp;").replace(/</g,"&lt;")+"</pre>");document.close();}'
                       . '</script>';
                    echo str_repeat(' ', 1024);
                    flush();
                    exit;
                }
                $err_msg = $message !== '' ? json_encode($message, JSON_HEX_TAG | JSON_HEX_AMP) : json_encode(meel_t('upload_advanced.download_failed'), JSON_HEX_TAG | JSON_HEX_AMP);
                $err_label = meel_t('upload_advanced.download_failed_label');
                echo '<script>'
                   . 'if(typeof meelError==="function"){meelError(' . $err_msg . ');}'
                   . 'else{document.open();document.write("<pre style=\\"padding:2em;font:13px/1.6 monospace;color:#e55;background:#1a0000;white-space:pre-wrap;word-break:break-all\\">"+"<b style=\\"color:#f44\\">⚠ ' . $err_label . '</b><br><br>"+document.createTextNode(' . $err_msg . ').textContent.replace(/&/g,"&amp;").replace(/</g,"&lt;")+"</pre>");document.close();}'
                   . '</script>';
                echo str_repeat(' ', 1024);
                flush();
                exit;
            } catch (Exception $e) {
                error_log('[MEeL-Upload] ' . $e->getMessage());
                if ($coin_active) {
                    $fail_upload_attempt('upload_exception');
                }
                if ($is_admin) {
                    $msg = $e->getMessage();
                    $json_msg = json_encode($msg, JSON_HEX_TAG | JSON_HEX_AMP);
                    echo '<script>if(typeof meelError==="function"){meelError(' . $json_msg . ')}else{document.open();document.write("<pre style=\"padding:2em;font:13px/1.6 monospace;color:#e55;background:#1a0000;white-space:pre-wrap;word-break:break-all\">"+"<b style=\"color:#f44\">⚠ ' . meel_t('upload_advanced.download_failed_label') . '</b><br><br>"+document.createTextNode(' . $json_msg . ').textContent.replace(/&/g,"&amp;").replace(/</g,"&lt;")+"</pre>");document.close();}</script>';
                } else {
                    header('Location: err/index.php?code=server_error');
                    exit;
                }
                echo str_repeat(' ', 1024);
                flush();
                exit;
            } catch (Throwable $e) {
                error_log('[MEeL-Upload] ' . $e->getMessage());
                if ($coin_active) {
                    $fail_upload_attempt('upload_exception');
                }
                if ($is_admin) {
                    $msg = $e->getMessage();
                    $json_msg = json_encode($msg, JSON_HEX_TAG | JSON_HEX_AMP);
                    echo '<script>if(typeof meelError==="function"){meelError(' . $json_msg . ')}else{document.open();document.write("<pre style=\"padding:2em;font:13px/1.6 monospace;color:#e55;background:#1a0000;white-space:pre-wrap;word-break:break-all\">"+"<b style=\"color:#f44\">⚠ ' . meel_t('upload_advanced.download_failed_label') . '</b><br><br>"+document.createTextNode(' . $json_msg . ').textContent.replace(/&/g,"&amp;").replace(/</g,"&lt;")+"</pre>");document.close();}</script>';
                } else {
                    header('Location: err/index.php?code=server_error');
                    exit;
                }
                echo str_repeat(' ', 1024);
                flush();
                exit;
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
<?php
$_META_TITLE = meel_t('upload_advanced.meta_title');
$_META_DESC = meel_t('upload_advanced.meta_desc');
include __DIR__ . '/partials/link.php';
$scripts_root = '';
include __DIR__ . '/partials/scripts.php';
?>
    <link rel="stylesheet" href="assets/css/up.css<?= meel_asset_version('assets/css/up.css') ?>">
    <?php meel_css_links('up', 'assets/css/up'); ?>
    <link rel="stylesheet" href="assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/light-theme.css') ?>">
</head>

<body class="min-h-screen flex flex-col">
<?php include __DIR__ . '/partials/skip-link.php'; ?>
    <?php if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $message === 'busy' || $message === 'rate_limit'): ?>
        <?php include __DIR__ . '/partials/ui.php'; ?>
    <?php endif; ?>
    <main class="flex-grow" style="position:relative;z-index:1;">
        <div class="wrap">
            <div class="masthead">
                <a href="./" class="masthead-logo">
                    <img src="assets/MEeL.png" alt="MEeL">
                </a>
                <div>
                    <div class="masthead-title"><?= meel_te('upload_advanced.masthead_title') ?><span><?= meel_te('upload_advanced.masthead_span') ?></span></div>
                    <div class="masthead-sub"><?= meel_te('upload_advanced.masthead_sub') ?></div>
                </div>
                <div class="masthead-meta">
                    <div><?= htmlspecialchars($_SESSION['username'] ?? '—') ?></div>
                    <div style="color:<?= $is_admin ? 'var(--orange)' : 'var(--muted)' ?>">
                        <?= htmlspecialchars(strtoupper($user_role)) ?>
                    </div>
                    <div><?= date('d M Y') ?></div>
                </div>
            </div>
            <?php if ($is_admin): ?>
                <div class="admin-bar">
                    <span class="admin-badge">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                        </svg>
                        <?= meel_te('upload_advanced.admin_mode') ?>
                    </span>
                    <span style="font-family:var(--font-mono);font-size:.6rem;color:var(--muted);letter-spacing:.1em;">
                        <?= meel_te('upload_advanced.admin_note') ?>
                    </span>
                    <a href="admin/beranda" class="admin-btn" style="margin-left:auto;">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7" />
                            <rect x="14" y="3" width="7" height="7" />
                            <rect x="14" y="14" width="7" height="7" />
                            <rect x="3" y="14" width="7" height="7" />
                        </svg>
                        <?= meel_te('upload_advanced.dashboard') ?>
                    </a>
                </div>
            <?php endif; ?>
            <div class="page-grid">
                <div>
                    <?php if ($message === 'success'): ?>
                        <div class="alert-banner alert-success">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" style="flex-shrink:0;margin-top:1px">
                                <polyline points="20 6 9 17 4 12" />
                            </svg>
                            <div>
                                <div style="font-weight:700;letter-spacing:.1em;margin-bottom:3px;"><?= meel_te('upload_advanced.done_title') ?></div>
                                <div style="color:rgba(74,222,128,.7);"><?= meel_te('upload_advanced.done_desc') ?></div>
                            </div>
                        </div>
                    <?php elseif ($message === 'busy'): ?>
                        <div class="alert-banner alert-busy">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" style="flex-shrink:0;margin-top:1px">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                            <div>
                                <div style="font-weight:700;letter-spacing:.1em;margin-bottom:3px;"><?= meel_te('upload_advanced.busy_title') ?></div>
                                <div style="color:rgba(251,146,60,.7);"><?= meel_te('upload_advanced.busy_desc') ?></div>
                            </div>
                        </div>
                    <?php elseif ($message === 'rate_limit'): ?>
                        <div class="alert-banner alert-busy">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" style="flex-shrink:0;margin-top:1px">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                            <div>
                                <div style="font-weight:700;letter-spacing:.1em;margin-bottom:3px;"><?= meel_te('upload_advanced.rate_limit_title') ?></div>
                                <div style="color:rgba(251,146,60,.7);"><?= htmlspecialchars($rate_limit_msg) ?></div>
                            </div>
                        </div>
                    <?php elseif ($message === 'csrf_invalid'): ?>
                        <div class="alert-banner alert-error">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" style="flex-shrink:0;margin-top:1px">
                                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                                <line x1="12" y1="9" x2="12" y2="13"/>
                                <line x1="12" y1="17" x2="12.01" y2="17"/>
                            </svg>
                            <div>
                                <div style="font-weight:700;letter-spacing:.1em;margin-bottom:3px;"><?= meel_te('upload_advanced.csrf_title') ?></div>
                                <div style="color:rgba(248,113,113,.7);"><?= meel_te('upload_advanced.csrf_desc') ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="form-card">
                        <div class="form-card-header">
                            <div>
                                <div style="font-family:var(--font-mono);font-size:.6rem;letter-spacing:.22em;text-transform:uppercase;color:var(--muted);margin-bottom:.4rem;">
                                    <?= meel_te('upload_advanced.engine_label') ?>
                                </div>
                                <div style="font-family:var(--font-display);font-size:1.4rem;letter-spacing:.06em;color:var(--white);line-height:1.1;">
                                    <?= meel_te('upload_advanced.card_title') ?> <span style="color:#3b82f6;"><?= meel_te('upload_advanced.card_title_span') ?></span>
                                </div>
                            </div>
                            <div class="queue-chip" style="<?= $is_busy
                                                                ? 'background:rgba(249,115,22,.08);border:1px solid rgba(249,115,22,.2);color:#f97316;'
                                                                : 'background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);color:#22c55e;' ?>">
                                <div class="status-dot <?= $is_busy ? 'dot-orange' : 'dot-green' ?>"></div>
                                <?= $is_busy ? meel_te('upload_advanced.busy') : meel_te('upload_advanced.ready') ?>
                            </div>
                        </div>
                        <div class="form-card-body">
                            <form method="POST" onsubmit="return startAdvancedUpload(this)" style="display:flex;flex-direction:column;gap:1.25rem;">
                                <?php if (isset($_SESSION['csrf_token'])): ?>
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES) ?>">
                                <?php endif; ?>
                                <input type="hidden" name="upload_attempt" id="upload-attempt"
                                    value="<?= htmlspecialchars($upload_attempt_token, ENT_QUOTES) ?>"
                                    data-heartbeat-url="api/upload-heartbeat">
                                <div>
                                    <label class="f-label"><?= meel_te('upload_advanced.url_label') ?></label>
                                    <div class="url-wrap">
                                        <i data-lucide="link-2" class="url-icon" style="width:16px;height:16px;"></i>
                                        <input type="url" name="url" id="url-input"
                                            placeholder="https://youtube.com/watch?v=..."
                                            required class="url-input"
                                            <?= $is_busy ? 'disabled' : '' ?>>
                                    </div>
                                    <div id="url-preview" style="display:none;margin-top:8px;padding:8px 12px;border-radius:10px;background:rgba(59,130,246,.06);border:1px solid rgba(59,130,246,.15);font-family:var(--font-mono);font-size:.65rem;color:#60a5fa;word-break:break-all;"></div>
                                </div>
                                <div>
                                    <label class="f-label"><?= meel_te('upload_advanced.media_type') ?></label>
                                    <div class="type-grid">
                                        <label class="type-label video-label">
                                            <input type="radio" name="type" value="video" checked>
                                            <div class="type-icon-wrap">
                                                <i data-lucide="clapperboard" style="width:20px;height:20px;color:#ef4444;"></i>
                                            </div>
                                            <div class="type-label-text"><?= meel_te('upload_advanced.video') ?></div>
                                            <div class="type-ext">MP4 → HLS</div>
                                        </label>
                                        <label class="type-label music-label">
                                            <input type="radio" name="type" value="music">
                                            <div class="type-icon-wrap">
                                                <i data-lucide="music-2" style="width:20px;height:20px;color:#f97316;"></i>
                                            </div>
                                            <div class="type-label-text"><?= meel_te('upload_advanced.music') ?></div>
                                            <div class="type-ext">Audio → Opus</div>
                                        </label>
                                    </div>
                                </div>
                                <button type="submit" class="submit-btn" id="submit-btn"
                                    <?= $is_busy ? 'disabled' : '' ?>>
                                    <i data-lucide="download-cloud" style="width:16px;height:16px;"></i>
                                    <?= $is_busy ? meel_te('upload_advanced.server_busy') : meel_te('upload_advanced.start_process') ?>
                                </button>
                            </form>
                        </div>
                    </div>
                    <div class="entry" style="margin-top:1rem;padding:1.5rem 1.75rem;">
                        <div style="font-family:var(--font-mono);font-size:.6rem;letter-spacing:.22em;text-transform:uppercase;color:var(--muted);margin-bottom:1rem;display:flex;align-items:center;gap:.5rem;">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="16" x2="12" y2="12" />
                                <line x1="12" y1="8" x2="12.01" y2="8" />
                            </svg>
                            <?= meel_te('upload_advanced.important_notes') ?>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:.65rem;">
                            <?php
                            $tips = [
                                ['icon' => 'wifi', 'text' => meel_t('upload_advanced.tip_internet')],
                                ['icon' => 'clock', 'text' => meel_t('upload_advanced.tip_duration')],
                                ['icon' => 'shield-alert', 'text' => meel_t('upload_advanced.tip_keep_open')],
                                ['icon' => 'layers', 'text' => meel_t('upload_advanced.tip_hls')],
                                ['icon' => 'circle-alert', 'text' => meel_t('upload_advanced.tip_incompatible')]
                            ];
                            foreach ($tips as $tip): ?>
                                <div style="display:flex;align-items:flex-start;gap:.65rem;">
                                    <div style="width:22px;height:22px;border-radius:7px;background:rgba(59,130,246,.08);border:1px solid rgba(59,130,246,.15);display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">
                                        <i data-lucide="<?= $tip['icon'] ?>" style="width:11px;height:11px;color:#60a5fa;"></i>
                                    </div>
                                    <span style="font-family:var(--font-mono);font-size:.72rem;line-height:1.7;color:var(--text);"><?= $tip['text'] ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <aside>
                    <div class="side-card">
                        <div class="side-card-header">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="2" y="2" width="20" height="8" rx="2" />
                                <rect x="2" y="14" width="20" height="8" rx="2" />
                                <line x1="6" y1="6" x2="6.01" y2="6" />
                                <line x1="6" y1="18" x2="6.01" y2="18" />
                            </svg>
                            <?= meel_te('upload_advanced.server_status') ?>
                        </div>
                        <div class="side-card-body" style="display:flex;flex-direction:column;gap:.85rem;">
                            <div style="display:flex;align-items:center;justify-content:space-between;">
                                <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.engine') ?></span>
                                <span style="font-family:var(--font-mono);font-size:.7rem;color:#22c55e;display:flex;align-items:center;gap:5px;">
                                    <div class="status-dot dot-green"></div> <?= meel_te('upload_advanced.online') ?>
                                </span>
                            </div>
                            <div style="display:flex;align-items:center;justify-content:space-between;">
                                <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.active_queue') ?></span>
                                <span style="font-family:var(--font-mono);font-size:.7rem;color:<?= $active_count > 0 ? '#f97316' : 'var(--muted)' ?>;">
                                    <?= meel_te('upload_advanced.processes', ['n' => $active_count]) ?>
                                </span>
                            </div>
                            <div style="display:flex;align-items:center;justify-content:space-between;">
                                <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.status') ?></span>
                                <span style="font-family:var(--font-mono);font-size:.7rem;color:<?= $is_busy ? '#f97316' : '#22c55e' ?>;">
                                    <?= $is_busy ? meel_te('upload_advanced.busy') : meel_te('upload_advanced.ready_process') ?>
                                </span>
                            </div>
                            <div style="height:1px;background:var(--border);"></div>
                            <div>
                                <?php if ($meelcoin_enabled): ?>
                                    <div style="font-family:var(--font-mono);font-size:.55rem;letter-spacing:.18em;text-transform:uppercase;color:var(--muted);margin-bottom:.5rem;">
                                        MEeLCoin
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:.6rem;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;">
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.balance') ?></span>
                                            <span id="coin-balance"
                                                data-coin-api="<?= htmlspecialchars(meel_base_url_path(), ENT_QUOTES) ?>/api/meelcoin"
                                                data-coin-user="<?= (int)($_SESSION['user_id'] ?? 0) ?>"
                                                style="font-family:var(--font-mono);font-size:.85rem;color:#facc15;font-weight:700;cursor:help;"
                                                title="<?= $is_admin ? '' : ($coin_balance >= $coin_max ? meel_te('upload_advanced.balance_full') : ($coin_countdown > 0 ? meel_te('upload_advanced.next_refill', ['time' => floor($coin_countdown / 3600) . 'j ' . floor(($coin_countdown % 3600) / 60) . 'm']) : meel_te('upload_advanced.refill_ready'))) ?>"
                                            ><?= $is_admin ? '∞' : $coin_balance ?></span>
                                        </div>
                                        <?php if (!$is_admin): ?>
                                        <div style="display:flex;align-items:center;justify-content:space-between;">
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.held') ?></span>
                                            <span id="coin-held" style="font-family:var(--font-mono);font-size:.7rem;color:#fb923c;"><?= meel_te('upload_advanced.coin_unit', ['n' => (int)$coin_held]) ?></span>
                                        </div>
                                        <div style="display:flex;align-items:center;justify-content:space-between;">
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.available') ?></span>
                                            <span id="coin-available" style="font-family:var(--font-mono);font-size:.7rem;color:#4ade80;"><?= meel_te('upload_advanced.coin_unit', ['n' => (int)$coin_available]) ?></span>
                                        </div>
                                        <div style="display:flex;align-items:center;justify-content:space-between;">
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.cost') ?></span>
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:#f97316;"><?= meel_te('upload_advanced.coin_unit', ['n' => $coin_cost]) ?></span>
                                        </div>
                                        <div style="display:flex;align-items:center;justify-content:space-between;">
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.max') ?></span>
                                            <span style="font-family:var(--font-mono);font-size:.7rem;color:var(--muted);"><?= meel_te('upload_advanced.coin_unit', ['n' => $coin_max]) ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div style="font-family:var(--font-mono);font-size:.55rem;letter-spacing:.18em;text-transform:uppercase;color:var(--muted);margin-bottom:.5rem;">
                                        <?= meel_te('upload_advanced.quota_left') ?> <?= $user_role === 'admin' ? meel_te('upload_advanced.unlimited') : meel_te('upload_advanced.uploads_per_hour', ['n' => $upload_max]) ?>
                                    </div>
                                    <div style="display:flex;flex-direction:column;gap:.4rem;">
                                        <?php
                                        $quotas = [
                                            ['label' => meel_t('upload_advanced.video'), 'used' => $quota_video_used, 'remaining' => $quota_video_remaining, 'color' => '#ef4444'],
                                            ['label' => meel_t('upload_advanced.music_label'), 'used' => $quota_music_used, 'remaining' => $quota_music_remaining, 'color' => '#f97316'],
                                        ];
                                        foreach ($quotas as $q):
                                            $pct = ($user_role !== 'admin' && $upload_max > 0) ? round(($q['used'] / $upload_max) * 100) : 0;
                                            $stat = $user_role === 'admin' ? '∞' : ($q['remaining'] > 0 ? "{$q['used']}/{$upload_max}" : meel_t('upload_advanced.quota_full'));
                                            $stat_color = $user_role === 'admin' ? 'var(--muted)' : ($q['remaining'] <= 0 ? '#ef4444' : '#4ade80');
                                        ?>
                                            <div>
                                                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:3px;">
                                                    <span style="font-family:var(--font-mono);font-size:.58rem;color:<?= $q['color'] ?>;"><?= $q['label'] ?></span>
                                                    <span style="font-family:var(--font-mono);font-size:.58rem;color:<?= $stat_color ?>;"><?= $stat ?></span>
                                                </div>
                                                <?php if ($user_role !== 'admin'): ?>
                                                    <div style="height:3px;border-radius:3px;background:rgba(255,255,255,.04);overflow:hidden;">
                                                        <div style="height:100%;width:<?= min($pct, 100) ?>%;border-radius:3px;background:<?= $q['remaining'] <= 0 ? '#ef4444' : $q['color'] ?>;transition:width .3s;"></div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($is_admin): ?>
                                <div style="height:1px;background:var(--border);"></div>
                                <a href="admin/beranda#queues" style="font-family:var(--font-mono);font-size:.62rem;letter-spacing:.14em;text-transform:uppercase;color:var(--orange);text-decoration:none;display:flex;align-items:center;gap:.4rem;opacity:.8;" onmouseover="this.style.opacity=1" onmouseout="this.style.opacity=.8">
                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                        <path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6" />
                                        <polyline points="15 3 21 3 21 9" />
                                        <line x1="10" y1="14" x2="21" y2="3" />
                                    </svg>
                                    <?= meel_te('upload_advanced.manage_queue') ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="side-card">
                        <div class="side-card-header">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                            </svg>
                            <?= meel_te('upload_advanced.supported_sources') ?>
                        </div>
                        <div class="side-card-body">
                            <?php
                            $sources = [
                                ['name' => 'YouTube', 'badge' => meel_t('upload_advanced.badge_video_audio'), 'bc' => 'rgba(239,68,68,.1)', 'tc' => '#ef4444'],
                                ['name' => 'SoundCloud', 'badge' => meel_t('upload_advanced.badge_audio'), 'bc' => 'rgba(249,115,22,.1)', 'tc' => '#f97316'],
                                ['name' => 'Twitter/X', 'badge' => meel_t('upload_advanced.badge_video'), 'bc' => 'rgba(59,130,246,.1)', 'tc' => '#60a5fa'],
                                ['name' => 'Instagram', 'badge' => meel_t('upload_advanced.badge_video'), 'bc' => 'rgba(168,85,247,.1)', 'tc' => '#c084fc'],
                                ['name' => 'yt-dlp compatible', 'badge' => meel_t('upload_advanced.badge_sites'), 'bc' => 'rgba(34,197,94,.1)', 'tc' => '#4ade80'],
                            ];
                            foreach ($sources as $s): ?>
                                <div class="support-row">
                                    <span><?= $s['name'] ?></span>
                                    <span class="support-badge" style="background:<?= $s['bc'] ?>;color:<?= $s['tc'] ?>;border:1px solid <?= $s['tc'] ?>33;">
                                        <?= $s['badge'] ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="side-card">
                        <div class="side-card-header">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                            </svg>
                            <?= meel_te('upload_advanced.output_format') ?>
                        </div>
                        <div class="side-card-body" style="display:flex;flex-direction:column;gap:.85rem;">
                            <div>
                                <div style="font-family:var(--font-mono);font-size:.58rem;letter-spacing:.18em;text-transform:uppercase;color:#ef4444;margin-bottom:.5rem;"><?= meel_te('upload_advanced.output_video') ?></div>
                                <div style="font-family:var(--font-mono);font-size:.7rem;color:var(--text);line-height:1.7;">
                                    <?= meel_te('upload_advanced.output_video_desc') ?>
                                </div>
                            </div>
                            <div style="height:1px;background:var(--border);"></div>
                            <div>
                                <div style="font-family:var(--font-mono);font-size:.58rem;letter-spacing:.18em;text-transform:uppercase;color:#f97316;margin-bottom:.5rem;"><?= meel_te('upload_advanced.output_audio') ?></div>
                                <div style="font-family:var(--font-mono);font-size:.7rem;color:var(--text);line-height:1.7;">
                                    <?= meel_te('upload_advanced.output_audio_desc') ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div style="display:flex;gap:.6rem;flex-wrap:wrap;">
                        <a href="./" class="check-btn" style="flex:1;">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <path d="M3 12L12 3l9 9" />
                                <path d="M9 21V12h6v9" />
                            </svg>
                            <?= meel_te('upload_advanced.portal') ?>
                        </a>
                        <a href="video/beranda" class="check-btn" style="flex:1;">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <polygon points="23 7 16 12 23 17 23 7" />
                                <rect x="1" y="5" width="15" height="14" rx="2" />
                            </svg>
                            Video
                        </a>
                        <a href="music/beranda" class="check-btn" style="flex:1;">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <path d="M9 18V5l12-2v13" />
                                <circle cx="6" cy="18" r="3" />
                                <circle cx="18" cy="16" r="3" />
                            </svg>
                            <?= meel_te('upload_advanced.music_nav') ?>
                        </a>
                    </div>
                </aside>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/partials/footer.php'; ?>
    <script src="assets/js/shared/upload-heartbeat.js<?= meel_asset_version('assets/js/shared/upload-heartbeat.js') ?>"></script>
    <script src="assets/js/up/main.js<?= meel_asset_version('assets/js/up/main.js') ?>"></script>
</body>

</html>
