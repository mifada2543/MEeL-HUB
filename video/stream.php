<?php
error_reporting(0);
if (is_file(__DIR__ . '/../auth/settings.php')) {
    require_once __DIR__ . '/../auth/settings.php';
}
require_once __DIR__ . '/../modules/core/helpers.php';
require_once __DIR__ . '/../modules/core/helpers/storage_repair.php';

if (isset($_GET['preview'])) {
    require_once __DIR__ . '/../auth/config.php';
    $id = (int)$_GET['preview'];
    if ($id <= 0 || ($_SESSION['video_previews'][$id] ?? 0) < time() - 43200) {
        session_write_close();
        http_response_code(403);
        exit;
    }
    $stmt = $conn->prepare('SELECT filename, encode_status, repair_request_status, user_id FROM video WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $file = $row['filename'] ?? '';
    // Media yang belum lolos verifikasi tidak boleh keluar lewat pratinjau publik.
    $is_admin = is_admin($conn);
    if (($row['encode_status'] ?? 'ok') !== 'ok' && !$is_admin) {
        session_write_close();
        http_response_code(403);
        exit;
    }
    $viewer_id = (int)($_SESSION['user_id'] ?? 0);
    $is_owner = (int)($row['user_id'] ?? 0) === $viewer_id && $viewer_id > 0;
    if (
        in_array($row['repair_request_status'] ?? 'idle', ['pending', 'processing'], true)
        && !$is_owner
        && !$is_admin
    ) {
        session_write_close();
        http_response_code(403);
        exit;
    }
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
$__isVideo = str_starts_with($__rel, 'video/') || str_contains($__rel, '/video/');
if ($__isVideo) {
    require_once __DIR__ . '/../auth/config.php';
}

$__allowed = meel_stream_path_allowed($f) && meel_video_repair_stream_allowed($f, $conn ?? null);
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