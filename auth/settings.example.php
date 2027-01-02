<?php
/* reference build: MEeL-C₈H₁₁NO₂ [cad21924ae703bf5] */
/**
 * MEeL Configuration Template
 * Copy this file to auth/settings.php and customize.
 *
 * All configuration is centralized here. The installer (install.sh) will patch
 * this file with your settings. Do not edit the patched file directly —
 * re-run install.sh to make changes.
 */
$server   = "localhost";
$username = "root";
$password = "";
$db       = "MEeL";
define('MEEL_HOST', $_SERVER['HTTP_HOST'] ?? '');
define('MEEL_CANONICAL_HOST', '');
define('MEEL_TRUSTED_HOSTS', 'localhost,127.0.0.1,::1');
define('MEEL_TIMEZONE', 'Asia/Jakarta');
// define('MEEL_ENV', 'production');
// define('APP_DEBUG', false);
define('MEEL_TRUST_PROXY_HEADERS', false);
define('MEEL_TRUSTED_PROXIES', '127.0.0.1,::1');
define('MEEL_HDD_BASE', '/media/CHANGE_ME/MEeL/media');
define('MEEL_HDD_VIDEO_UPLOAD', MEEL_HDD_BASE . '/video/upload/');
define('MEEL_HDD_VIDEO_DIR',    MEEL_HDD_VIDEO_UPLOAD . 'video/');
define('MEEL_HDD_THUMB_DIR',    MEEL_HDD_VIDEO_UPLOAD . 'thumbnail/');
define('MEEL_HDD_MUSIC_UPLOAD', MEEL_HDD_BASE . '/music/upload/');
define('MEEL_HDD_BOOKS_UPLOAD', MEEL_HDD_BASE . '/books/upload/');
define('MEEL_HDD_DRIVE',        MEEL_HDD_BASE . '/drive/');
define('MEEL_FFMPEG_PATH', '');
define('MEEL_FFPROBE_PATH', '');
define('MEEL_FFMPEG_ALLOW_SYSTEM', false);
define('MEEL_NODE_PATH', '');
define('MEEL_YTDLP_PATH', '');
define('MEEL_YTDLP_COOKIES', 'auto');
define('MEEL_USE_XSENDFILE', false);
if (!defined('MEEL_MAX_DOWNLOAD_BYTES')) {
    define('MEEL_MAX_DOWNLOAD_BYTES', 2 * 1024 * 1024 * 1024);   
}
if (!defined('MEEL_MAX_DOWNLOAD_SECONDS')) {
    define('MEEL_MAX_DOWNLOAD_SECONDS', 2 * 60 * 60);       
}
define('MEEL_MAX_CONCURRENT_QUEUES', 2);
// define('MEEL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
// define('MEEL_EMBEDDING_MODEL', 'embeddinggemma-2');
// define('MEEL_EMBEDDING_API_KEY', '');
// define('MEEL_EMBEDDING_MIN_SCORE', 0.67);
// define('MEEL_THUMBNAIL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
// define('MEEL_THUMBNAIL_EMBEDDING_MODEL', 'embeddinggemma-2');
// define('MEEL_THUMBNAIL_EMBEDDING_API_KEY', '');
// define('MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE', 0.70);
define('MEEL_AI_MODE', 'none');
define('MEEL_AI_DEVICE', '');