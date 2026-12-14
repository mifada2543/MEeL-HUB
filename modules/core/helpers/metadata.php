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
if (!function_exists('meel_metadata_normalize_text')) {
    /**
     * @param mixed $value
     */
    function meel_metadata_normalize_text($value, bool $multiline = false): string
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                $text = meel_metadata_normalize_text($item, $multiline);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
            return implode(', ', $parts);
        }
        if (!is_scalar($value)) {
            return '';
        }
        $text = trim((string)$value);
        if ($text === '') {
            return '';
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = (string)mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        if ($multiline) {
            $lines = array_map('rtrim', explode("\n", str_replace(["\r\n", "\r"], "\n", $text)));
            return trim(implode("\n", $lines), "\n");
        }
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }
}
if (!function_exists('meel_metadata_is_noise')) {
    function meel_metadata_is_noise(string $value): bool
    {
        return (bool)preg_match('/^(?:iTun(?:NORM|SMPB)|ID3v1 Comment|Lav[fc]\d)/i', $value);
    }
}
if (!function_exists('meel_metadata_collect_tags')) {
    /**
     * @return array<string, string[]>
     */
    function meel_metadata_collect_tags(array $probe, bool $is_video): array
    {
        $tags = [];
        $merge = static function ($source) use (&$tags): void {
            if (!is_array($source)) {
                return;
            }
            foreach ($source as $key => $value) {
                $name = strtolower(trim((string)$key));
                if ($name === '') {
                    continue;
                }
                $text = meel_metadata_normalize_text($value, true);
                if ($text === '') {
                    continue;
                }
                $tags[$name][] = $text;
            }
        };
        $merge($probe['format']['tags'] ?? []);
        foreach (($probe['streams'] ?? []) as $stream) {
            if (!is_array($stream)) {
                continue;
            }
            if (!$is_video && ($stream['codec_type'] ?? '') !== 'audio') {
                continue;
            }
            $merge($stream['tags'] ?? []);
        }
        return $tags;
    }
}
if (!function_exists('meel_metadata_pick')) {
    /**
     * @param array<string, string[]> $tags
     * @param string[] $keys
     */
    function meel_metadata_pick(array $tags, array $keys, bool $multiline = false): string
    {
        foreach ($keys as $key) {
            $wildcard = substr($key, -1) === '*';
            $name = $wildcard ? substr($key, 0, -1) : $key;
            foreach ($tags[$name] ?? [] as $value) {
                $text = meel_metadata_normalize_text($value, $multiline);
                if ($text !== '' && !meel_metadata_is_noise($text)) {
                    return $text;
                }
            }
            if (!$wildcard) {
                continue;
            }
            foreach ($tags as $tag_name => $values) {
                if (!str_starts_with($tag_name, $name)) {
                    continue;
                }
                foreach ($values as $value) {
                    $text = meel_metadata_normalize_text($value, $multiline);
                    if ($text !== '' && !meel_metadata_is_noise($text)) {
                        return $text;
                    }
                }
            }
        }
        return '';
    }
}
if (!function_exists('meel_metadata_resolve')) {
    /**
     * @param array $probe
     * @param array $xmp
     * @return array{title:string,artist:string,album:string,description:string,duration:float}
     */
    function meel_metadata_resolve(array $probe, bool $is_video, array $xmp = []): array
    {
        $tags = meel_metadata_collect_tags($probe, $is_video);
        $append = static function (string $name, $value) use (&$tags): void {
            if (!is_scalar($value)) {
                return;
            }
            $text = (string)$value;
            if (trim($text) !== '') {
                $tags[$name][] = $text;
            }
        };
        $append('title', $xmp['title'] ?? '');
        $append('artist', $xmp['creator'] ?? '');
        $append('description', $xmp['description'] ?? '');

        return [
            'title' => meel_metadata_pick($tags, ['title']),
            'artist' => meel_metadata_pick($tags, ['artist', 'album_artist', 'performer']),
            'album' => meel_metadata_pick($tags, ['album']),
            'description' => meel_metadata_pick($tags, [
                'description', 'synopsis', 'longdesc', 'ldes', 'desc', 'desc*',
                'summary', 'abstract', 'comment', 'comments', 'comment*',
                'subtitle', 'tit3', 'grouping', 'tit1', 'lyrics*',
            ], true),
            'duration' => (float)($probe['format']['duration'] ?? 0),
        ];
    }
}
if (!function_exists('meel_xmp_parse_packet')) {
    /**
     * @return array{description:string,title:string,creator:string}
     */
    function meel_xmp_parse_packet(string $packet): array
    {
        $result = ['description' => '', 'title' => '', 'creator' => ''];
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($packet, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return $result;
        }
        $xml->registerXPathNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $xml->registerXPathNamespace('rdf', 'http://www.w3.org/1999/02/22-rdf-syntax-ns#');
        foreach (['description', 'title', 'creator'] as $name) {
            foreach ($xml->xpath('//dc:' . $name . '//rdf:li') ?: [] as $node) {
                $value = meel_metadata_normalize_text((string)$node, $name === 'description');
                if ($value !== '') {
                    $result[$name] = $value;
                    break;
                }
            }
        }
        return $result;
    }
}
if (!function_exists('meel_xmp_extract')) {
    /**
     * @return array{description:string,title:string,creator:string}
     */
    function meel_xmp_extract(string $path): array
    {
        $result = ['description' => '', 'title' => '', 'creator' => ''];
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return $result;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return $result;
        }
        $buffer = '';
        $chunk_size = 4 * 1024 * 1024;
        $keep = 2 * 1024 * 1024;
        $open = '<x:xmpmeta';
        $close = '</x:xmpmeta>';
        while (!feof($handle)) {
            $buffer .= (string)fread($handle, $chunk_size);
            while (($start = strpos($buffer, $open)) !== false) {
                $end = strpos($buffer, $close, $start);
                if ($end === false) {
                    $buffer = substr($buffer, $start);
                    break;
                }
                $packet = substr($buffer, $start, $end - $start + strlen($close));
                foreach (meel_xmp_parse_packet($packet) as $name => $value) {
                    if ($value !== '' && $result[$name] === '') {
                        $result[$name] = $value;
                    }
                }
                $buffer = substr($buffer, $end + strlen($close));
            }
            if (strlen($buffer) > $keep) {
                $buffer = substr($buffer, -$keep);
            }
            if ($result['description'] !== '' || ($result['title'] !== '' && $result['creator'] !== '')) {
                break;
            }
        }
        fclose($handle);
        return $result;
    }
}

/* reference build: MEeL-C3H7NO2S [a16e1d1b031ed37e] */