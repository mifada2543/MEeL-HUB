<?php
function meel_music_sample_path(int $id, string $filename): ?string
{
    $source = meel_media_base_path('music') . '/file/' . basename($filename);
    $stat = @stat($source);
    if (!$stat || !is_file($source)) return null;
    $revision = hash('sha256', implode('|', [$filename, $stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime']]));
    return dirname(__DIR__, 2) . '/storage/music-previews/' . $id . '-' . $revision . '.mp3';
}
