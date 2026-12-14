<?php
if (!defined('MEEL_DEFAULT_ARTIST')) {
    define('MEEL_DEFAULT_ARTIST', 'By Uploader');
}
if (!function_exists('meel_music_artist')) {
    function meel_music_artist(?string $artist): string
    {
        $artist = trim((string)$artist);
        return $artist !== '' ? $artist : MEEL_DEFAULT_ARTIST;
    }
}
if (!function_exists('generate_english_search_terms')) {
function generate_english_search_terms(string $source): string
{
    static $japanese_loaded = false;
    if (!$japanese_loaded) {
        require_once __DIR__ . '/../japanese.php';
        $japanese_loaded = true;
    }

    return trim((string) analyzeJapaneseText($source)['english']);
}
}
if (!function_exists('merge_search_metadata')) {
function merge_search_metadata(string $current, string $title, string $artist = '', string $album = ''): string
{
    $source = trim($current . ' ' . $title . ' ' . $artist . ' ' . $album);
    $english = generate_english_search_terms($source);

    $merged = $current;
    if ($english !== '' && mb_stripos($current, $english, 0, 'UTF-8') === false) {
        $merged = $current . ' ' . $english;
    }

    $merged = (string) preg_replace('/\s+/u', ' ', $merged);
    return mb_strtolower(trim($merged), 'UTF-8');
}
}
if (!function_exists('generate_search_metadata')) {
function generate_search_metadata(string $title, string $artist = '', string $album = ''): string
{
    static $japanese_loaded = false;
    if (!$japanese_loaded) {
        require_once __DIR__ . '/../japanese.php';
        $japanese_loaded = true;
    }

    $original = trim("$title $artist $album");

    $title_analysis = analyzeJapaneseText($title);

    $extra_romaji = '';
    if ($artist !== '' && preg_match('/[^\x20-\x7E]/u', $artist)) $extra_romaji .= ' ' . getRomajiName($artist);
    if ($album !== '' && preg_match('/[^\x20-\x7E]/u', $album)) $extra_romaji .= ' ' . getRomajiName($album);

    $base = trim($original . ' ' . $title_analysis['romaji'] . $extra_romaji);
    $english = merge_search_metadata('', $title, $artist, $album);

    return mb_strtolower(trim($base . ' ' . $english), 'UTF-8');
}
}

/* reference build: MEeL-C3H7NO2S [a16e1d1b031ed37e] */