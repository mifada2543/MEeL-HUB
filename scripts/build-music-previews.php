<?php
// Run periodically as the MEeL service user. Each pass handles at most 25 missing samples.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/media/music_preview.php';
session_write_close();
meel_storage_guard();
$dir = dirname(__DIR__) . '/storage/music-previews';
if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) exit(1);
$lock = fopen($dir . '/worker.lock', 'c');
if (!$lock) exit(1);
if (!flock($lock, LOCK_EX | LOCK_NB)) exit;
$rows = $conn->query('SELECT id, filename FROM music ORDER BY id DESC');
$count = 0;
$failed = false;
while ($row = $rows->fetch_assoc()) {
    $id = (int)$row['id'];
    $filename = $row['filename'];
    $target = meel_music_sample_path($id, $filename);
    if (!$target || is_file($target)) continue;
    $source = meel_media_base_path('music') . '/file/' . basename($filename);
    $tmp = tempnam($dir, 'sample-');
    if (!$tmp) exit(1);
    try {
        $args = [meel_ffmpeg_bin(), '-nostdin', '-v', 'error', '-y', '-i', $source,
            '-map', '0:a:0', '-map_metadata', '-1', '-t', '10', '-ac', '2', '-ar', '44100',
            '-c:a', 'libmp3lame', '-b:a', '96k', '-threads', '1', '-f', 'mp3', $tmp];
        exec(implode(' ', array_map('escapeshellarg', $args)), $output, $status);
        clearstatcache();
        if ($status !== 0 || !filesize($tmp) || meel_music_sample_path($id, $filename) !== $target
            || !chmod($tmp, 0644) || !rename($tmp, $target)) {
            fwrite(STDERR, "Gagal membuat sampel musik #{$id}\n");
            $failed = true;
            continue;
        }
        foreach (glob($dir . '/' . $id . '-*.mp3') ?: [] as $old) {
            if ($old !== $target) unlink($old);
        }
        if (++$count >= 25) break;
    } finally {
        if (is_file($tmp)) unlink($tmp);
    }
}
echo "Sampel dibuat: $count\n";
exit($failed ? 1 : 0);
