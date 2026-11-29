<?php
error_reporting(0);

require_once __DIR__ . '/../modules/core/helpers.php';
meel_boot_session();

$referer = $_SERVER['HTTP_REFERER'] ?? '';
$currentHost = $_SERVER['HTTP_HOST'] ?? '';
$refererOk = false;

if ($referer !== '' && $currentHost !== '') {
    $refParts = parse_url($referer);
    if ($refParts && isset($refParts['host'])) {
        $currentHostNorm = strtolower(parse_url('http://' . $currentHost, PHP_URL_HOST) ?: $currentHost);
        if (strtolower($refParts['host']) === $currentHostNorm) {
            $refPath = $refParts['path'] ?? '';
            if (preg_match('#/(?:music|admin|profile)(?:/|$)#i', $refPath)) {
                $refererOk = true;
            }
        }
    }
}
if (!$refererOk) {
    header("Location: ../err/?code=denied");
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    exit("ID Media tidak valid.");
}

if (!is_stream_authorized($id)) {
    header("Location: ../err/?code=denied");
    exit;
}

include __DIR__ . '/../auth/config.php';
include __DIR__ . '/../modules/media/MediaViewer.php';

$viewer = new MediaViewer($conn, $_SESSION['user_id'], 'music', $id);
$v = $viewer->getMediaData();

if (!$v || empty($v['filename'])) {
    http_response_code(404);
    exit("Data audio tidak ditemukan.");
}

session_write_close();

if (($_GET['sample'] ?? '') === '1') {
    require_once __DIR__ . '/../modules/media/music_preview.php';
    meel_storage_guard('binary');
    $sample = meel_music_sample_path($id, $v['filename']);
    if (!$sample || !is_readable($sample)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: audio/mpeg');
    header('Cache-Control: private, no-store');
    header('Content-Length: ' . filesize($sample));
    readfile($sample);
    exit;
}

meel_serve_media_file('music', 'file/' . basename($v['filename']));

/* reference build: MEeL-C5H5N5O [4793cbd93fe21682] */