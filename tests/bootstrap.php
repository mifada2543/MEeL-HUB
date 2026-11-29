<?php
define('MEEL_ROOT', dirname(__DIR__));

// Integration test menjalankan endpoint lewat PHP built-in server dan
// subprocess migrate.php. Keduanya memerlukan auth/settings.php, yang sengaja
// tidak masuk Git. Buat dari contoh hanya bila belum ada, lalu hapus lagi saat
// proses PHPUnit selesai — settings.php milik developer tidak pernah disentuh.
$meelSettingsPath = MEEL_ROOT . '/auth/settings.php';
$meelSettingsExample = MEEL_ROOT . '/auth/settings.example.php';
$meelSettingsCreatedByBootstrap = false;
if (!file_exists($meelSettingsPath) && is_file($meelSettingsExample)) {
    $meelSettingsCreatedByBootstrap = @copy($meelSettingsExample, $meelSettingsPath);
}
if ($meelSettingsCreatedByBootstrap) {
    register_shutdown_function(static function () use ($meelSettingsPath): void {
        if (is_file($meelSettingsPath)) {
            @unlink($meelSettingsPath);
        }
    });
}

require_once MEEL_ROOT . '/modules/core/bootstrap.php';
require_once MEEL_ROOT . '/modules/autoload.php';
require_once MEEL_ROOT . '/modules/core/helpers.php';
require_once __DIR__ . '/DbTestHelper.php';
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (!isset($_SERVER['SCRIPT_NAME'])) {
    $_SERVER['SCRIPT_NAME'] = '/MEeL/index.php';
}
if (!isset($_SERVER['DOCUMENT_ROOT'])) {
    $_SERVER['DOCUMENT_ROOT'] = '/opt/lampp/htdocs';
}
if (!isset($_SERVER['REMOTE_ADDR'])) {
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
}

if (!defined('MEEL_HDD_BASE')) {
    define('MEEL_HDD_BASE', MEEL_ROOT . '/temp/media-test');
    define('MEEL_HDD_VIDEO_UPLOAD', MEEL_HDD_BASE . '/video/upload/');
    define('MEEL_HDD_VIDEO_DIR', MEEL_HDD_VIDEO_UPLOAD . 'video/');
    define('MEEL_HDD_THUMB_DIR', MEEL_HDD_VIDEO_UPLOAD . 'thumbnail/');
    define('MEEL_HDD_MUSIC_UPLOAD', MEEL_HDD_BASE . '/music/upload/');
    define('MEEL_HDD_BOOKS_UPLOAD', MEEL_HDD_BASE . '/books/upload/');
    define('MEEL_HDD_DRIVE', MEEL_HDD_BASE . '/drive/');
}
foreach ([
    MEEL_HDD_VIDEO_UPLOAD . 'thumbnail/',
    MEEL_HDD_MUSIC_UPLOAD . 'thumbnail/',
] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

if (!function_exists('meel_mecab_available')) {
    function meel_mecab_available(): bool
    {
        static $available = null;
        if ($available !== null) {
            return $available;
        }
        $candidates = ['/usr/bin/mecab', '/usr/local/bin/mecab'];
        $bin = '';
        foreach ($candidates as $candidate) {
            if (is_executable($candidate)) {
                $bin = $candidate;
                break;
            }
        }
        if ($bin === '') {
            $resolved = trim((string)shell_exec('command -v mecab 2>/dev/null'));
            if ($resolved !== '') {
                $bin = $resolved;
            }
        }
        if ($bin === '') {
            return $available = false;
        }
        $out = [];
        $exit = 1;

        $proc = @proc_open(
            $bin . ' 2>/dev/null',
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($proc)) {
            return $available = false;
        }
        fwrite($pipes[0], "テスト\n");
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        $available = ($exit === 0 && str_contains((string)$stdout, 'EOS'));
        return $available;
    }
}

$tempDirs = [
    MEEL_ROOT . '/temp',
    MEEL_ROOT . '/temp/ratelimit',
    MEEL_ROOT . '/temp/cache',
];
foreach ($tempDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    @chmod($dir, 0777);
}

/* reference build: MEeL-C10H15N [10eafd8bf5fbdde8] */