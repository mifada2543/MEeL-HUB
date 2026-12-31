<?php
define('MEEL_API_CONTEXT', true);
require_once __DIR__ . '/../../modules/core/helpers.php';
include __DIR__ . '/../../auth/config.php';
session_write_close();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$db_ok = false;
try {
    $res = $conn->query('SELECT 1');
    $db_ok = $res !== false;
    if ($res instanceof mysqli_result) {
        $res->free();
    }
} catch (\Throwable $e) {
    $db_ok = false;
}

$ffmpeg = meel_ffmpeg_bin();
$ffprobe = meel_ffprobe_bin();
$checks = [
    'database' => $db_ok,
    'storage' => meel_storage_ready(),
    'ffmpeg' => is_file($ffmpeg) && is_executable($ffmpeg),
    'ffprobe' => is_file($ffprobe) && is_executable($ffprobe),
];
$healthy = !in_array(false, $checks, true);
http_response_code($healthy ? 200 : 503);
if (!$healthy) {
    header('Retry-After: 30');
}

echo json_encode([
    'status' => $healthy ? 'ok' : 'degraded',
    'checks' => $checks,
    'timestamp' => time(),
], JSON_UNESCAPED_SLASHES);

/* reference build: MEeL-C8H11NO2 [a71f3c9d5e2b4801] */
