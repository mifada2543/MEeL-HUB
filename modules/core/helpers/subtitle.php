<?php
if (!function_exists('convert_srt_to_vtt')) {
function convert_srt_to_vtt(string $srt): string
{
    $srt = strip_utf8_bom($srt);
    $srt = str_replace(["\r\n", "\r"], "\n", $srt);
    $lines = explode("\n", $srt);
    $out = ['WEBVTT', ''];

    foreach ($lines as $line) {
        $trimmed = trim($line);

        if ($trimmed !== '' && ctype_digit($trimmed)) {
            continue;
        }

        if (strpos($line, '-->') !== false) {
            $line = preg_replace('/(\d{1,2}:\d{2}(?::\d{2})?),(\d{3})/', '$1.$2', $line);
        }

        $out[] = $line;
    }

    return implode("\n", $out) . "\n";
}
}

if (!function_exists('strip_utf8_bom')) {
function strip_utf8_bom(string $content): string
{
    return preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
}
}

if (!function_exists('sanitize_subtitle_lang')) {
function sanitize_subtitle_lang(?string $lang, string $default = 'id'): string
{
    $lang = strtolower(trim((string)$lang));
    if (preg_match('/^[a-z]{2,3}(?:-[a-z]{2,8})?$/', $lang)) {
        return $lang;
    }
    return $default;
}
}

if (!function_exists('lang_map')) {
function lang_map(): array
{
    return [
        'id' => 'Indonesia',
        'en' => 'English',
        'ja' => '日本語',
        'zh' => '中文',
        'ko' => '한국어',
        'ms' => 'Melayu',
        'ar' => 'العربية',
        'de' => 'Deutsch',
        'es' => 'Español',
        'fr' => 'Français',
        'it' => 'Italiano',
        'pt' => 'Português',
        'ru' => 'Русский',
        'th' => 'ไทย',
        'vi' => 'Tiếng Việt',
    ];
}
}

if (!function_exists('subtitle_lang_map')) {
function subtitle_lang_map(): array
{
    return lang_map();
}
}

if (!function_exists('lang_label')) {
function lang_label(string $lang): string
{
    $lang = strtolower(trim($lang));
    $labels = lang_map();
    return $labels[$lang] ?? strtoupper($lang);
}
}

if (!function_exists('subtitle_lang_label')) {
function subtitle_lang_label(string $lang): string
{
    return lang_label($lang);
}
}

if (!function_exists('validate_subtitle_file')) {
function validate_subtitle_file(string $tmp_path): bool
{
    return meel_validate_text_upload($tmp_path);
}
}

if (!function_exists('meel_video_subtitle_language')) {
function meel_video_subtitle_language(?string $lang): string
{
    return sanitize_subtitle_lang($lang, 'id');
}
}

if (!function_exists('meel_video_subtitle_dir')) {
function meel_video_subtitle_dir(array $video): string
{
    $filename = str_replace('\\', '/', (string)($video['filename'] ?? ''));
    $folder = basename(dirname($filename));
    if ($folder === '.' || $folder === '/' || $folder === '') {
        return '';
    }
    return meel_media_base_path('video') . '/video/' . $folder . '/';
}
}

if (!function_exists('meel_video_subtitle_path')) {
function meel_video_subtitle_path(array $video, ?string $lang): string
{
    $dir = meel_video_subtitle_dir($video);
    $folder = basename(rtrim($dir, '/\\'));
    return $dir === '' ? '' : $dir . $folder . '.' . meel_video_subtitle_language($lang) . '.vtt';
}
}

if (!function_exists('meel_video_subtitle_files')) {
function meel_video_subtitle_files(array $video): array
{
    $dir = meel_video_subtitle_dir($video);
    $files = [];
    foreach (glob($dir . '*.vtt') ?: [] as $path) {
        $name = basename($path);
        if ($name !== 'thumbnails.vtt' && preg_match('/\.([a-z]{2,3}(?:-[a-z]{2,8})?)\.vtt$/i', $name, $match)) {
            $files[strtolower($match[1])] = $name;
        }
    }
    ksort($files);
    return $files;
}
}

if (!function_exists('meel_parse_webvtt_cues')) {
function meel_parse_webvtt_cues(string $content): array
{
    $content = str_replace(["\r\n", "\r"], "\n", strip_utf8_bom($content));
    if (!preg_match('/^WEBVTT(?:[ \t].*)?(?:\n|$)/', $content)) {
        return [];
    }
    $cues = [];
    $blocks = preg_split('/\n{2,}/', trim($content)) ?: [];
    foreach (array_slice($blocks, 1) as $block) {
        $lines = explode("\n", trim($block));
        $timing_index = null;
        foreach ($lines as $index => $line) {
            if (preg_match('/^(?:\d{2}:)?\d{2}:\d{2}\.\d{3}\s+-->\s+(?:\d{2}:)?\d{2}:\d{2}\.\d{3}(?:\s+.*)?$/', trim($line))) {
                $timing_index = $index;
                break;
            }
        }
        if ($timing_index === null || !isset($lines[$timing_index + 1])) {
            continue;
        }
        $timing = trim($lines[$timing_index]);
        if (!preg_match('/^((?:\d{2}:)?\d{2}:\d{2}\.\d{3})\s+-->\s+((?:\d{2}:)?\d{2}:\d{2}\.\d{3})(?:\s+(.*))?$/', $timing, $match)) {
            continue;
        }
        $to_ms = static function (string $value): int {
            $parts = explode(':', $value);
            $seconds = (float)array_pop($parts);
            $minutes = (int)array_pop($parts);
            $hours = $parts ? (int)array_pop($parts) : 0;
            return (int)round((($hours * 3600) + ($minutes * 60) + $seconds) * 1000);
        };
        $cues[] = [
            'id' => $timing_index > 0 ? trim($lines[0]) : (string)(count($cues) + 1),
            'start' => $to_ms($match[1]),
            'end' => $to_ms($match[2]),
            'settings' => trim($match[3] ?? ''),
            'text' => implode("\n", array_slice($lines, $timing_index + 1)),
        ];
    }
    return $cues;
}
}

if (!function_exists('meel_webvtt_cues_valid')) {
function meel_webvtt_cues_valid(string $content): bool
{
    return str_starts_with(strip_utf8_bom(ltrim($content)), 'WEBVTT')
        && (trim($content) === 'WEBVTT' || meel_parse_webvtt_cues($content) !== []);
}
}

/* reference build: MEeL-C10H12N2O [984ee2f252e59a9b] */