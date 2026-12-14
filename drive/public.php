<?php
/* reference build: MEeL-C5H9NO2 [2e94209a77e650ac] */
error_reporting(0);

if (is_file(__DIR__ . '/../auth/settings.php')) {
    require_once __DIR__ . '/../auth/settings.php';
}
require_once __DIR__ . '/../modules/core/helpers.php';

meel_storage_guard('binary');

$requested = isset($_GET['f']) ? (string) $_GET['f'] : '';
$segments = array_values(array_filter(
    explode('/', str_replace('\\', '/', $requested)),
    static fn(string $part): bool => $part !== ''
));
$allowedTypes = ['video', 'audio', 'dokumen'];

if (count($segments) !== 2 || !in_array($segments[0], $allowedTypes, true)) {
    http_response_code(404);
    exit;
}

$type = $segments[0];
$name = $segments[1];
if ($name !== basename($name) || $name === '.' || $name === '..') {
    http_response_code(404);
    exit;
}

$root = realpath(meel_drive_base_path() . '/public/' . $type);
$path = $root === false ? false : realpath($root . '/' . $name);
if (
    $root === false
    || $path === false
    || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)
    || !is_file($path)
) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$mimeTypes = [
    'mp4' => 'video/mp4',
    'webm' => 'video/webm',
    'mkv' => 'video/x-matroska',
    'mov' => 'video/quicktime',
    'avi' => 'video/x-msvideo',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    'svg' => 'image/svg+xml',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain; charset=utf-8',
];
$audioExts = ['mp3', 'm4a', 'ogg', 'opus', 'flac', 'wav', 'aac'];
$mimeType = $mimeTypes[$ext] ?? (in_array($ext, $audioExts, true) ? get_audio_mime_type($ext) : 'application/octet-stream');

while (@ob_get_level()) {
    @ob_end_clean();
}
@ob_implicit_flush(true);
set_time_limit(0);
ignore_user_abort(false);

$size = (int) filesize($path);
$start = 0;
$end = $size > 0 ? $size - 1 : 0;
$length = $size;

header('Content-Type: ' . $mimeType);
header('Content-Disposition: inline; filename="' . str_replace('"', '', $name) . '"');
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=300');
header('X-Content-Type-Options: nosniff');

if (meel_xsendfile_ready($path)) {
    header('X-Sendfile: ' . meel_xsendfile_header($path));
    exit;
}

if (isset($_SERVER['HTTP_RANGE']) && $size > 0) {
    list(, $range) = explode('=', (string) $_SERVER['HTTP_RANGE'], 2);
    if (strpos($range, ',') !== false) {
        http_response_code(416);
        header("Content-Range: bytes $start-$end/$size");
        exit;
    }
    if ($range === '-') {
        $start = $size - (int) substr($range, 1);
    } else {
        $parts = explode('-', $range);
        $start = (int) $parts[0];
        $end = (isset($parts[1]) && $parts[1] !== '') ? (int) $parts[1] : $size - 1;
    }
    $end = min($end, $size - 1);
    if ($start > $end || $start > $size - 1 || $end < 0) {
        http_response_code(416);
        header("Content-Range: bytes 0-" . ($size - 1) . "/$size");
        exit;
    }
    $length = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}

header('Content-Length: ' . $length);

$fp = @fopen($path, 'rb');
if (!$fp) {
    http_response_code(500);
    exit;
}

const DRIVE_PUBLIC_CHUNK_SIZE = 262144;
@fseek($fp, $start);
while (!@feof($fp) && ($position = @ftell($fp)) <= $end && $position !== false) {
    if (connection_aborted()) {
        break;
    }
    $remaining = $end - $position + 1;
    if ($remaining <= 0) {
        break;
    }
    $chunk = @fread($fp, min($remaining, DRIVE_PUBLIC_CHUNK_SIZE));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    @ob_flush();
    @flush();
}
@fclose($fp);
exit;
