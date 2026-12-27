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

if (meel_post_upload_too_large()) {
    http_response_code(413);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.upload_too_large_server')]);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.csrf_invalid_lower')]);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$user_role = get_user_role($conn, $user_id);
$rateKey = 'user_' . $user_id;
$rateCheck = RateLimiter::check($rateKey, 'auto_metadata', $user_role);
if (!$rateCheck['allowed']) {
    http_response_code(429);
    echo json_encode(['status' => 'error', 'message' => 'Terlalu banyak request. Coba lagi dalam ' . $rateCheck['retry_after'] . ' detik.']);
    exit;
}

$is_video = isset($_FILES['video'])
    && (int)($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
$file_key = $is_video ? 'video' : 'audio';
$upload = $_FILES[$file_key] ?? null;
$upload_error = is_array($upload)
    ? (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE)
    : UPLOAD_ERR_NO_FILE;

if (!is_array($upload) || $upload_error === UPLOAD_ERR_NO_FILE) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.no_file')]);
    exit;
}

if ($upload_error !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => meel_upload_error_message($upload_error)]);
    exit;
}

if (empty($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.no_file')]);
    exit;
}

$ext = strtolower(pathinfo((string)($upload['name'] ?? ''), PATHINFO_EXTENSION));
$audio_allowed = ['mp3', 'flac', 'ogg', 'm4a', 'wav', 'opus'];
$video_allowed = ['mp4', 'webm', 'mkv'];
$allowed = $is_video ? $video_allowed : $audio_allowed;
if (!in_array($ext, $allowed, true)) {
    http_response_code(400);
    $fmt_label = $is_video ? 'video' : 'audio';
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.format_unsupported', ['label' => $fmt_label])]);
    exit;
}

$max_size = $is_video
    ? MEEL_MAX_DOWNLOAD_BYTES
    : (($user_role === 'admin') ? 200 * 1024 * 1024 : 50 * 1024 * 1024);
if ((int)($upload['size'] ?? 0) > $max_size) {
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

$temp_dir = rtrim(sys_get_temp_dir(), '/\\') . '/meel_auto_meta';
if (!is_dir($temp_dir) && !@mkdir($temp_dir, 0755, true) && !is_dir($temp_dir)) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.temp_save_failed')]);
    exit;
}

$temp_file = $temp_dir . '/' . uniqid('meta_', true) . '.' . $ext;
if (!move_uploaded_file($upload['tmp_name'], $temp_file)) {
    @unlink($temp_file);
    @rmdir($temp_dir);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => meel_t('common.api.temp_save_failed')]);
    exit;
}

$cover_path = '';
$cover_b64 = '';
$cover_out = [];
$cover_ret = 1;
try {
    $xmp = meel_xmp_extract($temp_file);

    $meta_cmd = 'export LD_LIBRARY_PATH=\'\'; '
        . escapeshellarg($ffprobe)
        . ' -v error -show_entries format_tags:stream_tags:format=duration'
        . ' -of json '
        . escapeshellarg($temp_file) . ' 2>/dev/null';

    $meta_json = shell_exec($meta_cmd);
    $probe = $meta_json ? json_decode($meta_json, true) : null;
    $meta = meel_metadata_resolve(is_array($probe) ? $probe : [], $is_video, $xmp);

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
            $cover_b64 = base64_encode((string)file_get_contents($cover_path));
        }
    }

    echo json_encode([
        'status' => 'success',
        'title' => $meta['title'],
        'artist' => $meta['artist'],
        'album' => $meta['album'],
        'description' => $meta['description'],
        'cover' => $cover_b64,
        'cover_mime' => $cover_b64 !== '' ? 'image/jpeg' : '',
        'duration' => $meta['duration'],
        'is_video' => $is_video,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} finally {
    @unlink($temp_file);
    if ($cover_path !== '') @unlink($cover_path);
    @rmdir($temp_dir);
}

/* reference build: MEeL-C4H9NO2 [69636e4692103c24] */