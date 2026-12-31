<?php

trait DownloadMetadataTrait
{
    private function parseYtdlpMetadata(string $output): ?array
    {
        $start = strpos($output, '{');
        $end = strrpos($output, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $data = json_decode(substr($output, $start, ($end - $start) + 1), true);
        return is_array($data) && $data !== [] ? $data : null;
    }

    private function cookiePolicy(): string
    {
        $policy = defined('MEEL_YTDLP_COOKIES') ? strtolower(trim((string) MEEL_YTDLP_COOKIES)) : 'auto';
        return in_array($policy, ['auto', 'always', 'never'], true) ? $policy : 'auto';
    }

    private function metadataCookieSequence(): array
    {
        if (!$this->cookieJarEnabled()) {
            return [false];
        }
        return match ($this->cookiePolicy()) {
            'never' => [false],
            'always' => [true, false],
            default => [false, true],
        };
    }

    private function shouldTryNextYtdlpMode(string $output, bool $currentWithCookies, bool $nextWithCookies): bool
    {
        if ($nextWithCookies) {
            return $this->isAuthRequiredYtdlpError($output);
        }
        if ($currentWithCookies) {
            return $this->isCookieProblemYtdlpError($output) || $this->isTransientYtdlpError($output);
        }
        return false;
    }

    private function normalizeYtdlpError(string $output): string
    {
        return strtolower(str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ["'", "'", '"', '"'], $output));
    }

    private function isAuthRequiredYtdlpError(string $output): bool
    {
        $lower = $this->normalizeYtdlpError($output);
        foreach ([
            'confirm your age',
            'age-restricted',
            'age restricted',
            'private video',
            'members-only',
            'members only',
            'join this channel',
            'login required',
            'requires authentication',
            "sign in to confirm you're not a bot",
            'the page needs to be reloaded',
            'this video is only available to',
            'requires payment',
        ] as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }
        return false;
    }

    private function isCookieProblemYtdlpError(string $output): bool
    {
        $lower = $this->normalizeYtdlpError($output);
        foreach ([
            'the page needs to be reloaded',
            'cookies are no longer valid',
            'cookies have been rotated',
            'failed to decrypt',
            "sign in to confirm you're not a bot",
        ] as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }
        return false;
    }

    private function isTransientYtdlpError(string $output): bool
    {
        $lower = $this->normalizeYtdlpError($output);
        foreach ([
            'the page needs to be reloaded',
            "sign in to confirm you're not a bot",
            'http error 429',
            'http error 500',
            'http error 502',
            'http error 503',
            'http error 504',
            'timed out',
            'temporary failure',
            'connection reset',
            'connection aborted',
            'unable to download webpage',
        ] as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }
        return false;
    }

    private function fallbackVideoFormat(string $format): string
    {
        if (!str_contains($format, 'height<=1080')) {
            return $format;
        }
        return str_replace('height<=1080', 'height<=720', $format);
    }

    private function resolveVideoFormat(string $url): string
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
        if (strpos($host, 'youtube.com') !== false || strpos($host, 'youtu.be') !== false) {
            return "bestvideo[height<=1080][vcodec^=avc1]+bestaudio[ext=m4a]/best[height<=1080][vcodec^=avc1]";
        }
        if (strpos($host, 'nicovideo.jp') !== false || strpos($host, 'nico.ms') !== false) {
            return "bestvideo[height<=1080]+bestaudio/best";
        }
        if (strpos($host, 'tiktok.com') !== false) {
            return "bestvideo+bestaudio/best";
        }
        return "bestvideo[height<=1080]+bestaudio/best";
    }

    private function assertWithinDownloadLimits(array $meta, string $url): void
    {
        $maxSeconds = defined('MEEL_MAX_DOWNLOAD_SECONDS') ? (int) MEEL_MAX_DOWNLOAD_SECONDS : 7200;
        $maxBytes = defined('MEEL_MAX_DOWNLOAD_BYTES') ? (int) MEEL_MAX_DOWNLOAD_BYTES : (2 * 1024 * 1024 * 1024);
        $duration = (int) ($meta['duration'] ?? 0);
        if ($duration > $maxSeconds) {
            throw new DownloadException(
                meel_t_or('upload.download.duration_limit', 'Durasi {duration} detik melebihi batas {max} detik.', ['duration' => $duration, 'max' => $maxSeconds]),
                $url,
                'limits'
            );
        }
        $filesize = (int) ($meta['filesize'] ?? ($meta['filesize_approx'] ?? 0));
        if ($filesize > $maxBytes) {
            throw new DownloadException(
                meel_t_or('upload.download.size_limit', 'Ukuran {size} melebihi batas {max}.', ['size' => self::formatBytes($filesize), 'max' => self::formatBytes($maxBytes)]),
                $url,
                'limits'
            );
        }
    }

    private static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        return round($value, $i === 0 ? 0 : 1) . ' ' . $units[$i];
    }

    private function resolveTrackMetadata(array $meta): array
    {
        $title_candidates = array_values(array_filter(
            [$meta['title'] ?? '', $meta['fulltitle'] ?? '', $meta['alt_title'] ?? '', $meta['track'] ?? ''],
            fn($t) => $t !== '' && mb_substr(trim($t), -3) !== '...'
        ));
        usort($title_candidates, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        return [
            'title' => $title_candidates[0] ?? $meta['title'] ?? "Upload_" . time(),
            'artist' => $meta['artist'] ?? ($meta['uploader'] ?? 'Unknown Artist'),
            'album' => $meta['album'] ?? 'Single',
            'duration' => (int)($meta['duration'] ?? 0),
            'description' => !empty($meta['description']) ? $meta['description'] : 'Upload by MEeL Engine',
        ];
    }
}

/* reference build: MEeL-C8H11NO2 [split-download-2.7.4] */
