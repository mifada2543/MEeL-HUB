<?php
error_reporting(0);
if (is_file(__DIR__ . '/../auth/settings.php')) {
    require_once __DIR__ . '/../auth/settings.php';
}
require_once __DIR__ . '/../modules/core/helpers.php';

if (isset($_GET['preview'])) {
    require_once __DIR__ . '/../auth/config.php';
    $id = (int)$_GET['preview'];
    if ($id <= 0 || ($_SESSION['video_previews'][$id] ?? 0) < time() - 43200) {
        session_write_close();
        http_response_code(403);
        exit;
    }
    $stmt = $conn->prepare('SELECT filename FROM video WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $file = $row['filename'] ?? '';
    if (!preg_match('~^video/[^/]+/[^/]+\.m3u8$~iD', $file)) {
        session_write_close();
        http_response_code(404);
        exit;
    }
    authorize_stream($id);
    meel_register_stream_path($file, $id);
    session_write_close();

    $path = implode('/', array_map('rawurlencode', explode('/', $file)));
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    echo json_encode(['url' => base_url('/video/upload/' . $path)]);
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