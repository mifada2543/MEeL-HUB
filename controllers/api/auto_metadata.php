<?php
define('MEEL_API_CONTEXT', true);
require_once __DIR__ . '/../../modules/core/helpers.php';
require_once __DIR__ . '/../../auth/config.php';
require_once __DIR__ . '/../../modules/auth/helpers/user.php';
require_once __DIR__ . '/../../modules/auth/RateLimiter.php';

header('Content-Type: application/json');

include __DIR__ . '/../../auth/auth.php';
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.session_invalid')]);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.csrf_invalid_lower')]);
    exit;
}

$rateKey = 'user_' . ($_SESSION['user_id'] ?? 0);
$rateRole = get_user_role($conn, (int)$_SESSION['user_id']);
$rateCheck = RateLimiter::check($rateKey, 'auto_metadata', $rateRole);
if (!$rateCheck['allowed']) {
    http_response_code(429);
    echo json_encode(['status' => 'error', 'message' => 'Terlalu banyak request. Coba lagi dalam ' . $rateCheck['retry_after'] . ' detik.']);
    exit;
}

$is_video = !empty($_FILES['video']['tmp_name']);
$file_key = $is_video ? 'video' : 'audio';

if (empty($_FILES[$file_key]['tmp_name']) || !is_uploaded_file($_FILES[$file_key]['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.no_file')]);
    exit;
}

if (isset($_FILES[$file_key]['error']) && (int)$_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    $upload_errors = [
        UPLOAD_ERR_INI_SIZE => meel_t('common.api.upload_too_large_server'),
        UPLOAD_ERR_FORM_SIZE => meel_t('common.api.upload_too_large_form'),
        UPLOAD_ERR_PARTIAL => meel_t('common.api.upload_partial'),
    ];
    echo json_encode(['status' => 'error', 'message' => $upload_errors[(int)$_FILES[$file_key]['error']] ?? meel_t('common.api.upload_failed')]);
    exit;
}

$ext = strtolower(pathinfo($_FILES[$file_key]['name'], PATHINFO_EXTENSION));
$audio_allowed = ['mp3', 'flac', 'ogg', 'm4a', 'wav', 'opus'];
$video_allowed = ['mp4', 'webm', 'mkv'];
$allowed = $is_video ? $video_allowed : $audio_allowed;
if (!in_array($ext, $allowed, true)) {
    http_response_code(400);
    $fmt_label = $is_video ? 'video' : 'audio';
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.format_unsupported', ['label' => $fmt_label])]);
    exit;
}

$user_role = get_user_role($conn, (int)$_SESSION['user_id']);
$max_size = $is_video
    ? MEEL_MAX_DOWNLOAD_BYTES
    : (($user_role === 'admin') ? 200 * 1024 * 1024 : 50 * 1024 * 1024);
if ((int)($_FILES[$file_key]['size'] ?? 0) > $max_size) {
    http_response_code(413);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.file_too_large_meta')]);
    exit;
}

$ffprobe = meel_ffprobe_bin();
$ffmpeg = meel_ffmpeg_bin();
$ffmpeg_ok = meel_media_binary_info('ffmpeg')['runnable'];

if (!meel_media_binary_info('ffprobe')['runnable']) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.no_ffprobe')]);
    exit;
}

$temp_dir = sys_get_temp_dir() . '/meel_auto_meta';
if (!is_dir($temp_dir)) @mkdir($temp_dir, 0755, true);

$temp_file = $temp_dir . '/' . uniqid('meta_', true) . '.' . $ext;
if (!move_uploaded_file($_FILES[$file_key]['tmp_name'], $temp_file)) {
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.temp_save_failed')]);
    exit;
}

$xmp = meel_xmp_extract($temp_file);

$meta_cmd = 'export LD_LIBRARY_PATH=\'\'; '
    . escapeshellarg($ffprobe)
    . ' -v error -show_entries format_tags:stream_tags:format=duration'
    . ' -of json '
    . escapeshellarg($temp_file) . ' 2>/dev/null';

$meta_json = shell_exec($meta_cmd);
$probe = $meta_json ? json_decode($meta_json, true) : null;
$meta = meel_metadata_resolve(is_array($probe) ? $probe : [], $is_video, $xmp);

$cover_b64 = '';
if ($ffmpeg_ok) {
    if ($is_video) {
        $cover_path = $temp_dir . '/' . uniqid('thumb_', true) . '.jpg';
        $cover_cmd = 'export LD_LIBRARY_PATH=\'\'; ' . escapeshellarg($ffmpeg)
            . ' -y -i ' . escapeshellarg($temp_file)
            . ' -ss 00:00:01 -vframes 1'
            . ' -vf "scale=640:360:force_original_aspect_ratio=decrease,pad=640:360:(ow-iw)/2:(oh-ih)/2"'
            . ' -c:v mjpeg -q:v 4 '
            . escapeshellarg($cover_path) . ' 2>/dev/null';
    } else {
        $cover_path = $temp_dir . '/' . uniqid('cover_', true) . '.jpg';
        $cover_cmd = 'export LD_LIBRARY_PATH=\'\'; ' . escapeshellarg($ffmpeg)
            . ' -y -i ' . escapeshellarg($temp_file)
            . ' -an -vframes 1'
            . ' -vf "scale=500:500:force_original_aspect_ratio=decrease,pad=500:500:(ow-iw)/2:(oh-ih)/2"'
            . ' -c:v mjpeg -q:v 5 '
            . escapeshellarg($cover_path) . ' 2>/dev/null';
    }

    exec($cover_cmd, $cover_out, $cover_ret);
    if ($cover_ret === 0 && file_exists($cover_path) && filesize($cover_path) > 0) {
        $cover_b64 = base64_encode(file_get_contents($cover_path));
    }
}

@unlink($temp_file);
if (!empty($cover_path) && file_exists($cover_path)) @unlink($cover_path);
@rmdir($temp_dir);

echo json_encode([
    'status' => 'success',
    'title' => $meta['title'],
    'artist' => $meta['artist'],
    'album' => $meta['album'],
    'description' => $meta['description'],
    'cover' => $cover_b64,
    'duration' => $meta['duration'],
    'is_video' => $is_video,
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

/* reference build: MEeL-C4H9NO2 [69636e4692103c24] */