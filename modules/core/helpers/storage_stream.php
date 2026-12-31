<?php
require_once __DIR__ . '/i18n.php';
if (!function_exists('meel_cache_is_fresh')) {
    function meel_cache_is_fresh(array $server, string $etag, int $mtime): bool
    {
        $ifNoneMatch = trim((string)($server['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($ifNoneMatch === '*') {
            return true;
        }
        if ($ifNoneMatch !== '') {
            foreach (explode(',', $ifNoneMatch) as $candidate) {
                $candidate = trim($candidate);
                if ($candidate === $etag || $candidate === 'W/' . $etag) {
                    return true;
                }
            }
        }
        $ifModifiedSince = trim((string)($server['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        if ($ifModifiedSince !== '') {
            $since = strtotime($ifModifiedSince);
            if ($since !== false && $mtime <= $since) {
                return true;
            }
        }
        return false;
    }
}
if (!function_exists('meel_media_etag')) {
    function meel_media_etag(string $realPath, int $size, int $mtime): string
    {
        return '"' . substr(md5($realPath . '|' . $size . '|' . $mtime), 0, 32) . '"';
    }
}
if (!function_exists('meel_media_cache_control')) {
    function meel_media_cache_control(string $ext, bool $public = true): string
    {
        $images = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
        if (in_array(strtolower($ext), $images, true)) {
            $scope = $public ? 'public' : 'private';
            return $scope . ', max-age=604800, stale-while-revalidate=86400';
        }
        return $ext === 'm3u8'
            ? 'private, no-cache'
            : 'private, max-age=31536000, immutable';
    }
}
if (!function_exists('meel_media_type_map')) {
    function meel_media_type_map(): array
    {
        return [
            'm3u8' => 'application/vnd.apple.mpegurl',
            'ts' => 'video/mp2t',
            'vtt' => 'text/vtt',
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mkv' => 'video/x-matroska',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'mp3' => 'audio/mpeg',
            'ogg' => 'audio/ogg',
            'm4a' => 'audio/mp4',
            'flac' => 'audio/flac',
            'wav' => 'audio/wav',
            'opus' => 'audio/ogg',
        ];
    }
}
if (!function_exists('meel_resolve_media_path')) {
    function meel_resolve_media_path(string $module, string $relPath): array
    {
        $base = meel_media_base_path($module);
        $baseReal = realpath($base);
        if ($baseReal === false) {
            http_response_code(503);
            exit(meel_t_or('upload.storage.unavailable', 'Storage tidak tersedia.'));
        }
        $relPath = str_replace('\\', '/', (string) $relPath);
        $relPath = ltrim($relPath, '/');
        if ($relPath === '' || str_contains($relPath, '..') || str_contains($relPath, "\0")) {
            http_response_code(403);
            exit(meel_t_or('upload.storage.access_denied', 'Akses ditolak.'));
        }
        $full = $base . '/' . $relPath;
        $realFull = realpath($full);
        if ($realFull === false || !str_starts_with($realFull, $baseReal . DIRECTORY_SEPARATOR)) {
            http_response_code(404);
            exit(meel_t_or('upload.storage.file_not_found', 'File tidak ditemukan.'));
        }
        if (!is_file($realFull) || !is_readable($realFull)) {
            http_response_code(404);
            exit(meel_t_or('upload.storage.file_not_found', 'File tidak ditemukan.'));
        }

        return ['relPath' => $relPath, 'realFull' => $realFull];
    }
}
if (!function_exists('meel_apply_hls_gate')) {
    function meel_apply_hls_gate(string $relPath, array $opts): void
    {
        if (empty($opts['hls_gate'])) {
            return;
        }
        if (!str_starts_with($relPath, 'video/') && !str_contains($relPath, '/video/')) {
            return;
        }

        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $refOk = false;
        if ($referer !== '' && $host !== '') {
            $parts = parse_url($referer);
            $hostNorm = strtolower(parse_url('http://' . $host, PHP_URL_HOST) ?: $host);
            if ($parts && isset($parts['host']) && strtolower($parts['host']) === $hostNorm) {
                $refPath = $parts['path'] ?? '';
                $refOk = preg_match('#/video(?:/(?:watch(?:\.php)?|index(?:\.php)?|beranda))?(?:[?\#]|/?$)#i', $refPath) === 1
                    || preg_match('#/(?:admin|profile)/subtitle(?:/edit)?(?:\.php)?(?:[?\#]|/?$)#i', $refPath) === 1
                    || preg_match('#/admin/verify-video(?:\.php)?(?:[?\#]|/?$)#i', $refPath) === 1;
            }
        }
        if ($refOk) {
            return;
        }

        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $basePath = rtrim(dirname(dirname($script)), '/');
        header('Location: ' . $basePath . '/err/?code=denied');
        exit;
    }
}
if (!function_exists('meel_resolve_byte_range')) {
    function meel_resolve_byte_range(int $size): array
    {
        $start = 0;
        $end = $size - 1;
        $range = $_SERVER['HTTP_RANGE'] ?? '';
        $isPartial = false;
        if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
            $rStart = $m[1] !== '' ? (int) $m[1] : null;
            $rEnd = $m[2] !== '' ? (int) $m[2] : null;
            if ($rStart === null && $rEnd === null) {
                $rStart = 0;
            }
            if ($rStart !== null) {
                $start = max(0, $rStart);
                $end = ($rEnd !== null && $rEnd < $size) ? $rEnd : ($size - 1);
                if ($start > $end) {
                    header('HTTP/1.1 416 Requested Range Not Satisfiable');
                    header('Content-Range: bytes */' . $size);
                    exit;
                }
                $isPartial = true;
            } elseif ($rEnd !== null) {
                $start = max(0, $size - $rEnd);
                $end = $size - 1;
                $isPartial = true;
            }
        }

        return ['start' => $start, 'end' => $end, 'isPartial' => $isPartial];
    }
}
if (!function_exists('meel_stream_media_bytes')) {
    function meel_stream_media_bytes(string $realFull, int $start, int $end): void
    {
        set_time_limit(0);
        ignore_user_abort(false);
        while (@ob_get_level()) {
            @ob_end_clean();
        }
        @ob_implicit_flush(true);
        $fp = @fopen($realFull, 'rb');
        if ($fp === false) {
            http_response_code(500);
            exit(meel_t_or('upload.storage.open_failed', 'Gagal membuka file.'));
        }
        if ($start > 0) {
            fseek($fp, $start);
        }
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, min(8192, $remaining));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
            flush();
        }
        fclose($fp);
    }
}
if (!function_exists('meel_serve_media_file')) {
    function meel_serve_media_file(string $module, string $relPath, array $opts = []): void
    {
        meel_storage_guard('binary');

        $target = meel_resolve_media_path($module, $relPath);
        $relPath = $target['relPath'];
        $realFull = $target['realFull'];

        $ext = strtolower(pathinfo($realFull, PATHINFO_EXTENSION));
        $mimeMap = meel_media_type_map();
        if (!isset($mimeMap[$ext])) {
            http_response_code(403);
            exit(meel_t_or('upload.storage.type_not_allowed', 'Tipe file tidak diizinkan.'));
        }
        $mime = $mimeMap[$ext];

        $size = (int) @filesize($realFull);
        $mtime = (int) @filemtime($realFull);
        if ($mtime <= 0) {
            $mtime = time();
        }
        $etag = meel_media_etag($realFull, $size, $mtime);
        $lastModified = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
        $cacheControl = meel_media_cache_control($ext, $module !== 'books');

        if (!headers_sent()) {
            header_remove('Pragma');
            header_remove('Expires');
        }

        meel_apply_hls_gate($relPath, $opts);

        if (meel_xsendfile_ready($realFull)) {
            header('Content-Type: ' . $mime);
            header('Accept-Ranges: bytes');
            header('Cache-Control: ' . $cacheControl);
            header('ETag: ' . $etag);
            header('Last-Modified: ' . $lastModified);
            header('X-Sendfile: ' . meel_xsendfile_header($realFull));
            exit;
        }

        $range = meel_resolve_byte_range($size);
        $start = $range['start'];
        $end = $range['end'];
        $isPartial = $range['isPartial'];

        if (!$isPartial && meel_cache_is_fresh($_SERVER, $etag, $mtime)) {
            http_response_code(304);
            header('ETag: ' . $etag);
            header('Last-Modified: ' . $lastModified);
            header('Cache-Control: ' . $cacheControl);
            exit;
        }
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($end - $start + 1));
        header('ETag: ' . $etag);
        header('Last-Modified: ' . $lastModified);
        header('Cache-Control: ' . $cacheControl);
        if ($isPartial) {
            header('HTTP/1.1 206 Partial Content');
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }

        meel_stream_media_bytes($realFull, $start, $end);
        exit;
    }
}

/* reference build: MEeL-C9H5N2 [storage-split] */
