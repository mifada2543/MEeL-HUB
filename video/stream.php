<?php
error_reporting(0);
if (is_file(__DIR__ . '/../auth/settings.php')) {
    require_once __DIR__ . '/../auth/settings.php';
}
require_once __DIR__ . '/../modules/core/helpers.php';

if (isset($_GET['preview'])) {
    require_once __DIR__ . '/../auth/config.php';
    $id = (int)$_GET['preview'];
    $allowed = ($_SESSION['storyboards'][$id] ?? 0) >= time() - 43200;
    session_write_close();
    if (!$allowed) {
        http_response_code(403);
        exit;
    }
    $stmt = $conn->prepare('SELECT filename FROM video WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $file = $row['filename'] ?? '';
    if (!preg_match('~^video/[^/]+/[^/]+\.m3u8$~iD', $file)) {
        http_response_code(404);
        exit;
    }
    $asset = ($_GET['image'] ?? '') === '1' ? 'thumb_sprite.webp' : 'thumbnails.vtt';
    meel_storage_guard('binary');
    $target = meel_resolve_media_path('video', dirname($file) . '/' . $asset);
    header('Content-Type: ' . ($asset === 'thumbnails.vtt' ? 'text/vtt' : 'image/webp'));
    header('Cache-Control: private, max-age=300');
    readfile($target['realFull']);
    exit;
}

$f = isset($_GET['f']) ? (string) $_GET['f'] : '';
if ($f === '') {
    http_response_code(400);
    exit('Parameter f wajib diisi.');
}

// Thumbnail bersifat publik; jangan buka session agar response tidak
// membawa Set-Cookie/Pragma/Expires yang menghalangi cache browser.
$__rel = ltrim(str_replace('\\', '/', $f), '/');
if (!str_starts_with($__rel, 'thumbnail/')) {
    meel_boot_session();
}

$__allowed = meel_stream_path_allowed($f);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if (!$__allowed) {
    $__script = $_SERVER['SCRIPT_NAME'] ?? '';
    $__base = rtrim(dirname(dirname($__script)), '/');
    header('Location: ' . $__base . '/err/?code=denied');
    exit;
}

meel_serve_media_file('video', $f, ['hls_gate' => true]);

/* reference build: MEeL-C9H11NO2 [340dc45202aa2d75] */