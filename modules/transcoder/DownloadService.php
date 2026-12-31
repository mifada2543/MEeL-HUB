<?php
require_once __DIR__ . '/../core/TranscoderBase.php';
require_once __DIR__ . '/../core/MeelCoin.php';
require_once __DIR__ . '/../core/UploadAttempt.php';
require_once __DIR__ . '/DownloadMetadataTrait.php';
require_once __DIR__ . '/DownloadPipelineHelpersTrait.php';
class DownloadService extends TranscoderBase
{
    use DownloadMetadataTrait;
    use DownloadPipelineHelpersTrait;

    protected const FRAGMENT_RETRY_LIMIT = 3;

    private int $currentHoldId = 0;
    private int $currentAttemptId = 0;
    private int $lastQueueId = 0;
    private bool $useCookiesForDownload = false;
    private const METADATA_TIMEOUT = 120;
    private const METADATA_CACHE_TTL = 600;
    private const METADATA_CACHE_MAX_BYTES = 65536;
    private static function singlePassEnabled(): bool
    {
        if (defined('MEEL_SINGLE_PASS_DOWNLOAD') && MEEL_SINGLE_PASS_DOWNLOAD) {
            return true;
        }
        return getenv('MEEL_SINGLE_PASS_DOWNLOAD') === '1';
    }
    private function lockQueue(string $url, string $type): int
    {
        $holdId = self::$pendingHoldId > 0 ? self::$pendingHoldId : 0;
        $attemptId = self::$pendingAttemptId > 0 ? self::$pendingAttemptId : 0;
        $stmt = $this->conn->prepare(
            "INSERT INTO upload_queue (url, media_type, user_id, status, coin_cost, hold_id)
             VALUES (?, ?, ?, 'processing', ?, NULLIF(?, 0))"
        );
        $stmt->bind_param("ssiii", $url, $type, $this->user_id, self::$pendingCoinCost, $holdId);
        $stmt->execute();
        $id = (int)$this->conn->insert_id;
        $stmt->close();
        $this->currentHoldId = $holdId;
        $this->currentAttemptId = $attemptId;
        $this->lastQueueId = $id;
        self::$pendingCoinCost = 0;
        self::$pendingHoldId = 0;
        self::$pendingAttemptId = 0;
        if ($this->currentAttemptId > 0) {
            UploadAttempt::setStage($this->conn, $this->currentAttemptId, 'queue_processing');
        }
        return $id;
    }
    public function getLastQueueId(): int
    {
        return $this->lastQueueId;
    }
    private static int $pendingCoinCost = 0;
    private static int $pendingHoldId = 0;
    private static int $pendingAttemptId = 0;
    public static function setPendingCoinCost(int $amount): void
    {
        self::$pendingCoinCost = $amount > 0 ? $amount : 0;
    }
    public static function setPendingCoinHold(int $holdId): void
    {
        self::$pendingHoldId = $holdId > 0 ? $holdId : 0;
    }
    public static function setPendingAttemptId(int $attemptId): void
    {
        self::$pendingAttemptId = $attemptId > 0 ? $attemptId : 0;
    }
    private function releaseQueue(int $queue_id, string $status = 'failed'): void
    {
        $allowed = ['completed', 'failed'];
        $status = in_array($status, $allowed, true) ? $status : 'failed';
        $stmt = $this->conn->prepare("UPDATE upload_queue SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $queue_id);
        $stmt->execute();
        $stmt->close();
    }
    private function failQueue(int $queue_id): void
    {
        if ($this->currentHoldId > 0) {
            $release = MeelCoin::releaseHold($this->conn, $this->currentHoldId, 'queue_failed', 'released');
            if ($release['ok'] && (string)($release['status'] ?? '') === 'captured') {
                $this->releaseQueue($queue_id, 'completed');
                $this->currentHoldId = 0;
                return;
            }
            if ($release['ok']) {
                $stmt = $this->conn->prepare(
                    "UPDATE upload_queue SET coin_refunded = 1 WHERE id = ? AND hold_id = ?"
                );
                $stmt->bind_param("ii", $queue_id, $this->currentHoldId);
                $stmt->execute();
                $stmt->close();
            }
            $this->currentHoldId = 0;
        }
        $this->releaseQueue($queue_id, 'failed');
    }
    private function touchAccounting(string $stage = ''): void
    {
        if ($stage !== '' && $this->currentAttemptId > 0) {
            UploadAttempt::setStage($this->conn, $this->currentAttemptId, $stage);
        }
        if ($this->currentHoldId > 0) {
            MeelCoin::touchHold($this->conn, $this->currentHoldId, $this->currentAttemptId > 0 ? $this->currentAttemptId : null);
        }
        $this->heartbeatQueue();
    }
    private function heartbeatQueue(): void
    {
        if ($this->lastQueueId <= 0) {
            return;
        }
        $stmt = $this->conn->prepare('UPDATE upload_queue SET updated_at = NOW() WHERE id = ?');
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $this->lastQueueId);
        $stmt->execute();
        $stmt->close();
    }
    private function ensureDownloadProxy(): string
    {
        if ($this->proxyArgs !== '') {
            return $this->proxyArgs;
        }
        $this->validatingProxy = new ValidatingProxy();
        $this->proxyArgs = '--proxy ' . escapeshellarg($this->validatingProxy->url()) . ' ';
        return $this->proxyArgs;
    }
    private function fetchMetadata(string $url, string $extraArgs = ''): ?array
    {
        try {
            (new SsrfGuard())->validate($url);
        } catch (\RuntimeException $e) {
            throw new DownloadException($e->getMessage(), $url, 'validation');
        }
        $proxyArgs = str_contains($extraArgs, '--proxy') ? '' : $this->ensureDownloadProxy();
        $sequence = $this->metadataCookieSequence();
        $transientRetryPending = true;
        $delay = 0;
        $cmd = '';
        $output = '';
        $return_var = 0;
        for ($i = 0; $i < count($sequence); $i++) {
            $withCookies = $sequence[$i];
            if ($delay > 0) {
                sleep($delay);
                $delay = 0;
            }
            $cmd = $this->requireYtdlp($withCookies) . $proxyArgs . $extraArgs
                . "--skip-download --print-json " . escapeshellarg($url) . " 2>&1";
            $output_array = [];
            $return_var = 0;
            exec('timeout ' . self::METADATA_TIMEOUT . ' sh -c ' . escapeshellarg($cmd), $output_array, $return_var);
            if ($return_var === 124) {
                throw new DownloadException(
                    meel_t_or('upload.download.metadata_timeout', 'yt-dlp tidak merespons dalam {seconds} detik saat mengambil metadata. Coba lagi atau pakai URL lain.', ['seconds' => self::METADATA_TIMEOUT]),
                    $url,
                    'metadata'
                );
            }
            $output = implode("\n", $output_array);
            $data = $this->parseYtdlpMetadata($output);
            if ($data !== null) {
                $this->useCookiesForDownload = $withCookies;
                return $data;
            }
            $next = $sequence[$i + 1] ?? null;
            if ($next !== null) {
                if (!$this->shouldTryNextYtdlpMode($output, $withCookies, $next)) {
                    array_splice($sequence, $i + 1);
                } else {
                    $delay = 1;
                }
            }
            if ($i === count($sequence) - 1 && $transientRetryPending && $this->isTransientYtdlpError($output)) {
                $transientRetryPending = false;
                $sequence[] = $withCookies;
                $delay = 4;
            }
        }
        $detail = trim($output);
        $detail = preg_replace('/\s+/', ' ', $detail);
        $detail = mb_substr($detail, 0, 500);
        throw new ProcessException(
            meel_t_or('upload.download.metadata_failed', 'yt-dlp gagal mengambil metadata (exit {code}): {detail}', ['code' => $return_var, 'detail' => $detail ?: '(no output)']),
            $cmd,
            $return_var,
            $output
        );
    }

    public function processDownload(string $url, string $type): string
    {
        $url = trim($url);
        $this->assertDownloadRequest($url, $type);
        $this->currentHoldId = 0;
        $this->currentAttemptId = 0;
        [$dl_url, $dl_extra] = $this->prepareDownloadTarget($url);
        $this->assertDownloadDiskSpace();
        $queue_id = $this->lockQueue($url, $type);
        if (self::singlePassEnabled()) {
            try {
                return $this->processDownloadSinglePass($queue_id, $type, $url, $dl_url, $dl_extra);
            } catch (\Throwable $e) {
                try {
                    $this->failQueue($queue_id);
                } catch (\Throwable $ignore) {
                }
                throw $e;
            }
        }
        try {
            $meta = $this->fetchAndValidateMetadata($dl_url, $dl_extra, $url);
        } catch (Throwable $e) {
            $this->failQueue($queue_id);
            throw $e;
        }
        try {
            $track = $this->resolveTrackMetadata($meta);
            $ctx = $this->buildDownloadContext($type, $track, $url, $dl_url, $dl_extra, false, $this->useCookiesForDownload);
            $originalFormat = $type === 'video' ? $this->resolveVideoFormat($url) : '';
            $fallbackFormat = $originalFormat !== '' ? $this->fallbackVideoFormat($originalFormat) : '';
            $this->touchAccounting('downloading');
            $this->emit('download_start', ['url' => $url]);
            $outcome = $this->runDownloadProcess($ctx, $queue_id);
            if ($outcome['status'] === 'spawn_failed') {
                $this->failQueue($queue_id);
                $this->emit('error', ['message' => meel_t_or('upload.download.ytdlp_run_failed', 'Gagal menjalankan yt-dlp. Cek permission atau install yt-dlp.')]);
                return "";
            }
            if ($outcome['status'] === 'download_failed' && empty($outcome['disconnected'])) {
                $altCookies = !$this->useCookiesForDownload;
                $sequence = $this->metadataCookieSequence();
                if (
                    in_array($altCookies, $sequence, true)
                    && $this->shouldTryNextYtdlpMode((string)($outcome['error_log'] ?? ''), $this->useCookiesForDownload, $altCookies)
                ) {
                    $originalErrorLog = (string)($outcome['error_log'] ?? '');
                    error_log('[MEeL] DownloadService download gagal; retry mode cookies=' . ($altCookies ? '1' : '0') . ': ' . ($ctx['basename'] ?? $ctx['temp_id'] ?? ''));
                    $this->cleanStagedArtifacts($ctx);
                    $this->useCookiesForDownload = $altCookies;
                    $ctx = $this->buildDownloadContext($type, $track, $url, $dl_url, $dl_extra, false, $altCookies);
                    $this->emit('phase', ['phase' => 'download']);
                    $retryOutcome = $this->runDownloadProcess($ctx, $queue_id);
                    $retryOutcome['error_log'] = $originalErrorLog . "\n--- RETRY COOKIES=" . ($altCookies ? '1' : '0') . " ---\n" . (string)($retryOutcome['error_log'] ?? '');
                    $outcome = $retryOutcome;
                    if ($outcome['status'] === 'ok') {
                        $this->writeCachedMetadata($url, $meta);
                    }
                }
            }
            if (
                $outcome['status'] === 'download_failed'
                && $type === 'video'
                && empty($outcome['disconnected'])
                && $fallbackFormat !== ''
                && $fallbackFormat !== $originalFormat
            ) {
                $fallbackCtx = $ctx;
                $fallbackCmd = str_replace(
                    escapeshellarg($originalFormat),
                    escapeshellarg($fallbackFormat),
                    (string)$ctx['cmd']
                );
                if ($fallbackCmd !== $ctx['cmd']) {
                    $originalErrorLog = (string)($outcome['error_log'] ?? '');
                    error_log('[MEeL] DownloadService download gagal pada kualitas 1080p; retry sekali 720p: ' . $ctx['basename']);
                    $this->emit('phase', ['phase' => 'download']);
                    $this->cleanStagedArtifacts($ctx);
                    $fallbackCtx['cmd'] = $fallbackCmd;
                    $retryOutcome = $this->runDownloadProcess($fallbackCtx, $queue_id);
                    $retryOutcome['error_log'] = $originalErrorLog . "\n--- FALLBACK 720P ---\n" . (string)($retryOutcome['error_log'] ?? '');
                    $outcome = $retryOutcome;
                }
            }
            if ($outcome['status'] !== 'ok') {
                $this->failQueue($queue_id);
                error_log('[MEeL] DownloadService download gagal: ' . substr((string) $outcome['error_log'], -2000));
                $this->emit('error', ['message' => $outcome['message']]);
                return $outcome['disconnected'] ? "DISCONNECTED" : (string)($outcome['message'] ?? '');
            }
            if ($type === 'music') {
                $result = $this->finalizeMusic(
                    $ctx['temp_id'],
                    $track['title'],
                    $track['artist'],
                    $track['album'],
                    $track['duration'],
                    $track['description']
                );
                $finalized_ok = str_starts_with($result, 'ENCODE_MUSIC:');
                if (!$finalized_ok) {
                    $this->failQueue($queue_id);
                }
            } else {
                $result = $this->finalizeVideo(
                    $ctx['basename'],
                    $ctx['basename'] . ".webp",
                    $track['title'],
                    $track['duration'],
                    $track['description'],
                    $queue_id,
                    $track['artist'],
                    $track['album']
                );
                $finalized_ok = str_starts_with($result, 'DONE:');
                if ($finalized_ok) {
                    $this->releaseQueue($queue_id, 'completed');
                } else {
                    $this->failQueue($queue_id);
                }
            }
            return $result;
        } catch (\Throwable $e) {
            try {
                $this->failQueue($queue_id);
            } catch (\Throwable $ignore) {
            }
            throw $e;
        }
    }
    private function assertDownloadRequest(string $url, string $type): void
    {
        if (!in_array($type, ['video', 'music'], true)) {
            throw new DownloadException(meel_t_or('upload.download.invalid_media_type', 'Tipe media tidak valid.'), $url, 'validation');
        }
        if (strlen($url) > 500) {
            throw new DownloadException(meel_t_or('upload.download.url_too_long', 'URL terlalu panjang.'), $url, 'validation');
        }
    }
    private function prepareDownloadTarget(string $url): array
    {
        try {
            $ssrf = new SsrfGuard();
            $ssrf->validate($url);
            [$dl_url, $dl_extra] = $ssrf->pinHttpUrl($url);
        } catch (\RuntimeException $e) {
            throw new DownloadException(meel_t_or('upload.download.url_not_allowed', 'URL tidak diizinkan: {message}', ['message' => $e->getMessage()]), $url, 'validation');
        }
        try {
            $dl_extra = $this->ensureDownloadProxy() . $dl_extra;
        } catch (\RuntimeException $e) {
            throw new DownloadException(
                meel_t_or('upload.download.security_unavailable', 'Layanan keamanan download tidak tersedia. Coba lagi nanti.'),
                $url,
                'proxy'
            );
        }
        return [$dl_url, $dl_extra];
    }
    private function assertDownloadDiskSpace(): void
    {
        require_disk_space(512 * 1024 * 1024, $this->getShmTempPath(), 'RAM disk staging');
        $hdd_path = defined('MEEL_HDD_BASE') ? MEEL_HDD_BASE : dirname(__DIR__, 2);
        require_disk_space(2 * 1024 * 1024 * 1024, $hdd_path, 'HDD storage');
    }
    private function fetchAndValidateMetadata(string $dl_url, string $dl_extra, string $url): array
    {
        $cached = $this->readCachedMetadata($url);
        if ($cached !== null) {
            $this->assertWithinDownloadLimits($cached, $url);
            return $cached;
        }
        $meta = $this->fetchMetadata($dl_url, $dl_extra);
        if (!$meta) {
            throw new DownloadException(meel_t_or('upload.download.metadata_fetch_failed', 'Gagal ambil metadata dari yt-dlp.'), $url, 'metadata');
        }
        $this->assertWithinDownloadLimits($meta, $url);
        $this->writeCachedMetadata($url, $meta);
        return $meta;
    }
    private function metadataCacheDir(): string
    {
        if (defined('MEEL_METADATA_CACHE_DIR') && MEEL_METADATA_CACHE_DIR !== '') {
            return rtrim((string) MEEL_METADATA_CACHE_DIR, '/\\');
        }
        return dirname(__DIR__, 2) . '/temp/ytmeta';
    }
    private function metadataCacheFile(string $url): string
    {
        return $this->metadataCacheDir() . '/' . sha1(strtolower(trim($url))) . '.json';
    }
    private function readCachedMetadata(string $url): ?array
    {
        $file = $this->metadataCacheFile($url);
        if (!is_file($file)) {
            return null;
        }
        $mtime = @filemtime($file);
        if ($mtime === false || $mtime < time() - self::METADATA_CACHE_TTL) {
            @unlink($file);
            return null;
        }
        $raw = @file_get_contents($file, false, null, 0, self::METADATA_CACHE_MAX_BYTES);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || $data === []) {
            return null;
        }
        $this->useCookiesForDownload = array_key_exists('_meel_cookies', $data)
            ? (bool) $data['_meel_cookies']
            : ($this->cookiePolicy() === 'always');
        unset($data['_meel_cookies']);
        return $data;
    }
    private function writeCachedMetadata(string $url, array $meta): void
    {
        $meta['_meel_cookies'] = $this->useCookiesForDownload;
        $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '' || strlen($json) > self::METADATA_CACHE_MAX_BYTES) {
            return;
        }
        $dir = $this->metadataCacheDir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }
        $file = $this->metadataCacheFile($url);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $json) !== strlen($json)) {
            @unlink($tmp);
            return;
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
        }
    }
    private function buildDownloadContext(
        string $type,
        array $track,
        string $url,
        string $dl_url,
        string $dl_extra,
        bool $single_pass = false,
        bool $withCookies = false
    ): array {
        $ctx = [
            'type' => $type,
            'shm_temp' => null,
            'temp_id' => null,
            'staging_dir' => null,
            'basename' => null,
            'download_stem' => null,
            'cmd' => '',
        ];
        $info_args = $single_pass ? ' --write-info-json' : '';
        if ($type === 'music') {
            $ctx['shm_temp'] = $this->getShmTempPath();
            $ctx['temp_id'] = "raw_" . time() . "_" . substr(md5(uniqid('', true)), 0, 4);
            $temp_path = $ctx['shm_temp'] . "/" . $ctx['temp_id'] . ".%(ext)s";
            $ctx['cmd'] = $this->requireYtdlp($withCookies) . $dl_extra
                . "-f bestaudio -o " . escapeshellarg($temp_path)
                . " --write-thumbnail --embed-thumbnail"
                . $info_args
                . " --newline " . escapeshellarg($dl_url) . " 2>&1";

            return $ctx;
        }
        $ctx['staging_dir'] = $this->getShmTempPath() . '/';
        if ($single_pass) {
            $ctx['download_stem'] = "raw_" . time() . "_" . substr(md5(uniqid('', true)), 0, 4);
            $ctx['basename'] = $ctx['download_stem'];
        } else {
            $clean = getRomajiName($track['title']);
            $ctx['basename'] = $clean;
        }
        if (file_exists($ctx['staging_dir'] . $ctx['basename'] . ".mp4")) {
            $ctx['basename'] .= "-" . substr(md5(uniqid('', true)), -4);
        }
        $output_tpl = $ctx['staging_dir'] . $ctx['basename'] . ".%(ext)s";
        $format = $this->resolveVideoFormat($url);
        $ctx['cmd'] = $this->requireYtdlp($withCookies) . $dl_extra
            . "-f " . escapeshellarg($format)
            . " --merge-output-format mp4 -o " . escapeshellarg($output_tpl)
            . " --write-thumbnail" . $info_args . " --newline "
            . escapeshellarg($dl_url) . " 2>&1";
        return $ctx;
    }
    private function processDownloadSinglePass(
        int $queue_id,
        string $type,
        string $url,
        string $dl_url,
        string $dl_extra
    ): string {
        $sequence = $this->metadataCookieSequence();
        $ctx = [];
        $outcome = null;
        foreach ($sequence as $i => $withCookies) {
            if ($i > 0) {
                sleep(1);
            }
            $ctx = $this->buildDownloadContext($type, ['title' => ''], $url, $dl_url, $dl_extra, true, $withCookies);
            if ($i === 0) {
                $this->touchAccounting('downloading');
                $this->emit('download_start', ['url' => $url]);
            }
            $outcome = $this->runDownloadProcess($ctx, $queue_id);
            if ($outcome['status'] === 'ok' || $outcome['status'] === 'spawn_failed') {
                break;
            }
            $next = $sequence[$i + 1] ?? null;
            if ($next === null || !$this->shouldTryNextYtdlpMode((string) $outcome['error_log'], $withCookies, $next)) {
                break;
            }
            error_log('[MEeL] DownloadService single-pass retry (cookies=' . ($next ? '1' : '0') . '): ' . ($ctx['basename'] ?? ''));
            $this->cleanStagedArtifacts($ctx);
        }
        if ($outcome === null) {
            $outcome = ['status' => 'download_failed', 'error_log' => '', 'message' => 'Download gagal.', 'disconnected' => false];
        }
        if ($outcome['status'] === 'spawn_failed') {
            $this->failQueue($queue_id);
            $this->emit('error', ['message' => meel_t_or('upload.download.ytdlp_run_failed', 'Gagal menjalankan yt-dlp. Cek permission atau install yt-dlp.')]);
            return '';
        }
        if ($outcome['status'] !== 'ok') {
            $this->failQueue($queue_id);
            error_log('[MEeL] DownloadService single-pass gagal: ' . substr((string) $outcome['error_log'], -2000));
            $this->emit('error', ['message' => $outcome['message']]);
            return $outcome['disconnected'] ? 'DISCONNECTED' : '';
        }
        $meta = $this->readDownloadInfoJson($ctx);
        if ($meta === null) {
            error_log('[MEeL] DownloadService: .info.json tidak ada, fallback metadata-only');
            $meta = $this->fetchAndValidateMetadata($dl_url, $dl_extra, $url);
        } else {
            $this->assertWithinDownloadLimits($meta, $url);
        }
        $track = $this->resolveTrackMetadata($meta);
        if ($type === 'music') {
            $result = $this->finalizeMusic(
                $ctx['temp_id'],
                $track['title'],
                $track['artist'],
                $track['album'],
                $track['duration'],
                $track['description']
            );
            if (!str_starts_with($result, 'ENCODE_MUSIC:')) {
                $this->failQueue($queue_id);
            }
            return $result;
        }
        $ctx['basename'] = $this->promoteStagedArtifacts($ctx, $track);
        $result = $this->finalizeVideo(
            $ctx['basename'],
            $ctx['basename'] . '.webp',
            $track['title'],
            $track['duration'],
            $track['description'],
            $queue_id,
            $track['artist'],
            $track['album']
        );
        if (str_starts_with($result, 'DONE:')) {
            $this->releaseQueue($queue_id, 'completed');
        } else {
            $this->failQueue($queue_id);
        }
        return $result;
    }
    private function runDownloadProcess(array $ctx, int $queue_id): array
    {
        $error_log = "";
        $start = time();
        putenv('PATH=/usr/local/bin:/usr/bin:/bin');
        putenv('LC_ALL=en_US.UTF-8');
        $full_cmd = "exec setsid timeout " . self::DOWNLOAD_TIMEOUT
            . " sh -c " . escapeshellarg($ctx['cmd']);
        $dl_desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $dl_pipes = [];
        $dl_proc = proc_open($full_cmd, $dl_desc, $dl_pipes, null, null);
        if (!is_resource($dl_proc)) {
            return ['status' => 'spawn_failed', 'error_log' => '', 'message' => '', 'disconnected' => false];
        }
        if (isset($dl_pipes[0]) && is_resource($dl_pipes[0])) {
            fclose($dl_pipes[0]);
        }
        if (isset($dl_pipes[2]) && is_resource($dl_pipes[2])) {
            fclose($dl_pipes[2]);
        }
        $dl_status = proc_get_status($dl_proc);
        $dl_pgid = (int)($dl_status['pid'] ?? 0);
        $dl_label = ($ctx['type'] === 'music') ? ($ctx['temp_id'] ?? 'music') : ($ctx['basename'] ?? 'video');
        $this->trackChildProcess($dl_pgid, true, 'yt-dlp download (' . $dl_label . ')');
        $this->writePidFile('download', $queue_id, $dl_pgid);
        $frag_retry_abort = false;
        $php_timeout_abort = false;
        $client_disconnected = false;
        $frag_total = 0;
        $lastTouch = 0;
        $dl_out = $dl_pipes[1];
        while (!feof($dl_out)) {
            if (time() - $start > self::DOWNLOAD_TIMEOUT) {
                $error_log .= "\n[ERROR] Timeout exceeded";
                $php_timeout_abort = true;
                break;
            }
            if (time() - $lastTouch >= 30) {
                $lastTouch = time();
                $this->touchAccounting();
            }
            $line = fgets($dl_out);
            if ($line === false) {
                break;
            }
            if (strlen($error_log) < 65536) {
                $error_log .= $line;
            }
            if (preg_match('/Retrying\s+fragment[s]?\b/i', $line)) {
                $frag_total++;
                if ($frag_total >= self::FRAGMENT_RETRY_LIMIT) {
                    $error_log .= "\n[ERROR] Fragment retry timeout (yt-dlp retrying repeatedly)";
                    $frag_retry_abort = true;
                    break;
                }
            }
            if (!$this->isClientConnected()) {
                $client_disconnected = true;
                $error_log .= "\n[ERROR] Client disconnected";
                error_log("[MEeL] DownloadService: client disconnected; download dibatalkan (queue_id=$queue_id)");
                break;
            }
            $this->reportDownloadProgress($line);
        }
        if ($frag_retry_abort || $php_timeout_abort || $client_disconnected) {
            $this->terminateChildProcess(
                $dl_pgid,
                'yt-dlp ' . ($frag_retry_abort ? 'fragment retry abort' : ($php_timeout_abort ? 'PHP timeout abort' : 'client disconnected')),
                true
            );
            $this->cleanStagedArtifacts($ctx);
        }
        if (is_resource($dl_out)) {
            fclose($dl_out);
        }
        proc_close($dl_proc);
        $this->untrackChildProcess($dl_pgid);
        $this->removePidFile('download', $queue_id);
        if ($this->stagedArtifactsExist($ctx)) {
            return ['status' => 'ok', 'error_log' => $error_log, 'message' => '', 'disconnected' => $client_disconnected];
        }
        return [
            'status' => 'download_failed',
            'error_log' => $error_log,
            'message' => $this->describeDownloadFailure($error_log, $frag_retry_abort),
            'disconnected' => $client_disconnected,
        ];
    }
    private function stagedArtifactsExist(array $ctx): bool
    {
        if ($ctx['type'] === 'music') {
            foreach (glob($ctx['shm_temp'] . "/" . $ctx['temp_id'] . ".*") ?: [] as $file) {
                if (strtolower((string) pathinfo($file, PATHINFO_EXTENSION)) !== 'json') {
                    return true;
                }
            }
            return false;
        }
        $stem = $ctx['download_stem'] ?? $ctx['basename'];
        $expected = $ctx['staging_dir'] . $stem . ".mp4";
        return file_exists($expected) && filesize($expected) > 0;
    }
    private function finalizeMusic(
        string $temp_id,
        string $title,
        string $artist,
        string $album,
        int $duration,
        string $description = 'Upload by MEeL Engine'
    ): string {
        $found = glob($this->getShmTempPath() . "/$temp_id.*") ?: [];
        if (class_exists('UploadAttempt') && $this->currentAttemptId > 0 && !empty($found)) {
            UploadAttempt::addCleanupPaths($this->conn, $this->currentAttemptId, $found);
        }
        $this->touchAccounting('music_downloaded');
        if (!$this->isClientConnected()) {
            foreach ($found as $f) {
                $this->removeFile($f);
            }
            return meel_t_or('upload.download.upload_disconnected_temp', 'Koneksi upload terputus; file sementara dibersihkan.');
        }
        if (empty($found)) {
            error_log("[MEeL] finalizeMusic: Tidak ada file temporary yang ditemukan untuk ID: $temp_id");
            return meel_t_or('upload.download.audio_missing', 'File audio tidak ditemukan setelah download.');
        }
        $raw_file = "";
        foreach ($found as $f) {
            $ext = pathinfo($f, PATHINFO_EXTENSION);
            if (!in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'webp', 'gif', 'json'], true)) {
                if (filesize($f) === 0) {
                    error_log("[MEeL] finalizeMusic: File kosong ditemukan: $f");
                    continue;
                }
                $raw_file = basename($f);
                break;
            }
        }
        if ($raw_file) {
            $meta_key = pathinfo($raw_file, PATHINFO_FILENAME);
            if (!isset($_SESSION['meel_pending_music']) || !is_array($_SESSION['meel_pending_music'])) {
                $_SESSION['meel_pending_music'] = [];
            }
            foreach ($_SESSION['meel_pending_music'] as $k => $v) {
                if (($v['ts'] ?? 0) < time() - 3600) unset($_SESSION['meel_pending_music'][$k]);
            }
            $_SESSION['meel_pending_music'][$meta_key] = [
                'ts' => time(),
                'title' => $title,
                'artist' => $artist,
                'album' => $album,
                'duration' => $duration,
                'description' => $description,
            ];
            $metaPayload = base64_encode(json_encode([
                'title' => $title,
                'artist' => $artist,
                'album' => $album,
                'duration' => $duration,
                'description' => $description,
            ]));
            return 'ENCODE_MUSIC:' . $raw_file . '|' . $metaPayload;
        }
        return meel_t_or('upload.download.audio_missing', 'File audio tidak ditemukan setelah download.');
    }
    private function finalizeVideo(
        string $basename,
        string $db_thumb,
        string $title,
        int $duration,
        string $description = 'Upload by MEeL Engine',
        int $queue_id = 0,
        string $artist = '',
        string $album = ''
    ): string {
        $shm_temp = $this->getShmTempPath();
        $staging_mp4 = "$shm_temp/{$basename}.mp4";
        $dl_thumb_src = $this->findDownloadedThumbnail($shm_temp, $basename);

        if (!file_exists($staging_mp4)) {
            $this->emit('error', ['message' => meel_t_or('upload.download.staging_mp4_missing', 'File MP4 staging tidak ditemukan: {path}', ['path' => $staging_mp4])]);
            return "";
        }
        $this->emit('phase', ['phase' => 'transcode']);
        $work = $this->prepareWorkFolder($basename);
        $folder_name = $work['folder_name'];
        $db_filename = $work['db_filename'];
        $work_folder = $work['work_folder'];
        if (class_exists('UploadAttempt') && $this->currentAttemptId > 0) {
            UploadAttempt::addCleanupPaths($this->conn, $this->currentAttemptId, [$work_folder]);
        }
        $thumb = $this->stageThumbnail($dl_thumb_src, $work_folder, $db_thumb, $staging_mp4);
        $db_thumb = $thumb['db_thumb'];
        $thumb_generated = $thumb['generated'];
        if ($thumb_generated && $db_thumb !== '' && class_exists('UploadAttempt') && $this->currentAttemptId > 0) {
            $cleanup_paths = $this->safeCleanupPaths([
                $work_folder . $db_thumb,
                MEEL_HDD_THUMB_DIR . $db_thumb,
            ]);
            if (!empty($cleanup_paths)) {
                UploadAttempt::addCleanupPaths($this->conn, $this->currentAttemptId, $cleanup_paths);
            }
        }
        $file_dur = $this->probeDuration($staging_mp4);
        $work_m3u8 = $work_folder . $folder_name . ".m3u8";
        $sprite = $this->prepareSpriteFolder();
        $ram_folder = $sprite['folder'];
        $sprite_file = $sprite['sprite'];
        $vtt_file = $sprite['vtt'];
        if (class_exists('UploadAttempt') && $this->currentAttemptId > 0) {
            UploadAttempt::addCleanupPaths($this->conn, $this->currentAttemptId, [$ram_folder]);
        }
        $sprite_data = $this->buildSpriteCommand($staging_mp4, $sprite_file);
        $this->touchAccounting('transcoding');
        $this->emit('phase', ['phase' => 'transcode']);
        $this->emit('sprite_progress', ['pct' => 0, 'label' => 'Memproses HLS & sprite...']);
        $paralel = $this->runParallelFfmpeg(
            $this->buildParallelJobs($folder_name, $queue_id, $work_folder, $staging_mp4, $work_m3u8, $sprite_data),
            max(120, (int)ceil($file_dur * 2)),
            $file_dur
        );
        if (!empty($paralel['_timed_out']) || !empty($paralel['_client_disconnected'])) {
            $this->removeDir($ram_folder);
            $this->removeDir($work_folder);
            $this->removeFile($staging_mp4);
            $reason = !empty($paralel['_timed_out']) ? 'Transcode timeout' : 'Client disconnected';
            $this->emit('error', ['message' => $reason]);
            return "";
        }
        if (!$paralel['hls']['started']) {
            $this->removeDir($ram_folder);
            $this->removeDir($work_folder);
            $this->emit('error', ['message' => meel_t_or('upload.download.ffmpeg_hls_failed', 'Gagal menjalankan ffmpeg untuk transcode HLS. Cek instalasi ffmpeg.')]);
            return "";
        }
        if (array_key_exists('sprite', $paralel) && !$paralel['sprite']['started']) {
            error_log("[MEeL] finalizeVideo: gagal jalankan sprite ffmpeg — melanjutkan tanpa sprite");
            $sprite_data = null;
        }
        $hls_exit = $paralel['hls']['exit'] ?? null;
        $sprite_exit = $paralel['sprite']['exit'] ?? null;
        if (!file_exists($work_m3u8) || filesize($work_m3u8) === 0) {
            $this->removeDir($ram_folder);
            $this->removeDir($work_folder);
            $this->removeFile($staging_mp4);
            $this->emit('error', ['message' => meel_t_or('upload.download.hls_m3u8_missing', 'Transcode HLS gagal. File .m3u8 tidak terbentuk.')]);
            return "";
        }
        if ($hls_exit !== null && $hls_exit !== 0) {
            error_log("[MEeL] finalizeVideo: ffmpeg HLS exit=$hls_exit — m3u8 tetap dipakai karena terbentuk dan tidak kosong");
        }
        $needs_repair = false;
        $repair_note = null;
        if (!$this->hlsSegmentsAreSelfContained($work_folder, $folder_name, self::ENV_PREFIX)) {
            $needs_repair = true;
            $repair_note = meel_t_or('upload.download.hls_repair_note', 'Segmen HLS tidak dapat di-decode mandiri (tidak self-contained); perlu perbaikan manual.');
            error_log("[MEeL] finalizeVideo: segmen HLS tidak self-contained untuk {$folder_name}; tetap dipublikasikan.");
            $this->emit('phase', ['phase' => 'transcode']);
        }
        if ($sprite_data && $sprite_exit !== 0) {
            error_log("[MEeL] finalizeVideo: sprite ffmpeg exit=$sprite_exit — video tetap lanjut tanpa sprite");
        }
        $this->emit('phase', ['phase' => 'sprite']);
        $this->collectSpriteArtifacts($sprite_data, $sprite_file, $vtt_file, $work_folder);
        $this->removeDir($ram_folder);
        $this->emit('sprite_progress', ['pct' => 100, 'label' => 'Sprite & VTT selesai.']);
        $this->removeFile($staging_mp4);
        $hdd_target_folder = MEEL_HDD_VIDEO_DIR . $folder_name . "/";
        if (class_exists('UploadAttempt') && $this->currentAttemptId > 0) {
            UploadAttempt::addCleanupPaths($this->conn, $this->currentAttemptId, [$hdd_target_folder]);
        }
        if (!$this->isClientConnected()) {
            $this->removeDir($ram_folder);
            $this->removeDir($work_folder);
            $this->removeFile($staging_mp4);
            $this->emit('error', ['message' => meel_t_or('upload.download.upload_disconnected_commit', 'Koneksi upload terputus; proses dibatalkan sebelum commit.')]);
            return "";
        }
        if (!$this->persistVideoToHdd(
            $hdd_target_folder,
            $work_folder,
            $db_filename,
            $db_thumb,
            $thumb_generated,
            $title,
            $description,
            $duration,
            $queue_id,
            $artist,
            $album,
            $needs_repair,
            $repair_note
        )) {
            return "";
        }
        $this->emit('done', ['title' => $title, 'url' => 'index.php']);
        return "DONE:" . $title;
    }
    /**
     * @return array{db_thumb:string,generated:bool}
     */
    private function stageThumbnail(?string $dl_thumb_src, string $work_folder, string $db_thumb, string $staged_video): array
    {
        $work_thumb = $work_folder . $db_thumb;
        if ($dl_thumb_src && file_exists($dl_thumb_src)) {
            $thumb_ok = meel_ffmpeg_thumbnail_webp($this->ffmpeg_bin, $dl_thumb_src, $work_thumb, 1280, '', self::ENV_PREFIX, 1);
            if (!$thumb_ok) {
                $this->removeFile($work_thumb);
            }
            $this->removeFile($dl_thumb_src);
        }
        $thumb_generated = meel_is_valid_webp($work_thumb);
        if (!$thumb_generated && $staged_video !== '' && is_file($staged_video)) {
            $seek_options = ['-ss 00:00:05 -vframes 1', '-ss 00:00:01 -vframes 1', '-ss 00:00:00 -vframes 1'];
            foreach ($seek_options as $seek_option) {
                $thumb_ok = meel_ffmpeg_thumbnail_webp($this->ffmpeg_bin, $staged_video, $work_thumb, 1280, $seek_option, self::ENV_PREFIX);
                if ($thumb_ok && meel_is_valid_webp($work_thumb)) {
                    $thumb_generated = true;
                    break;
                }
                $this->removeFile($work_thumb);
            }
        }
        if (!$thumb_generated) {
            $this->removeFile($work_thumb);
            $db_thumb = meel_resolve_fallback_thumbnail();
        }
        return ['db_thumb' => $db_thumb, 'generated' => $thumb_generated];
    }
    /**
     * @return string[]
     */
    private function buildHlsCommand(
        string $folder_name,
        string $work_folder,
        string $staging_mp4,
        string $work_m3u8,
        bool $force_video_reencode = false
    ): array {
        if (!$force_video_reencode) {
            $force_video_reencode = meel_video_needs_reencode($staging_mp4, $this->ffprobe_bin, self::ENV_PREFIX);
        }
        $hls_cmd = [
            $this->ffmpeg_bin,
            '-threads',
            (string)self::FFMPEG_THREADS,
            '-i',
            $staging_mp4,
        ];
        if ($force_video_reencode) {
            $hls_cmd[0] = $this->videoEncoderFfmpegBin();
            array_push(
                $hls_cmd,
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22',
                '-pix_fmt', 'yuv420p', '-g', '48', '-keyint_min', '48',
                '-sc_threshold', '0', '-flags', '+cgop',
                '-hls_flags', 'independent_segments',
                '-c:a', 'aac', '-b:a', '128k'
            );
        } else {
            $hls_cmd[] = '-codec';
            $hls_cmd[] = 'copy';
        }
        array_push(
            $hls_cmd,
            '-start_number',
            '0',
            '-hls_time',
            (string)self::HLS_SEGMENT_DURATION,
            '-hls_list_size',
            '0',
            '-hls_segment_filename',
            $work_folder . $folder_name . '_%03d.ts',
            '-f',
            'hls',
            $work_m3u8
        );
        return $hls_cmd;
    }

    /**
     * Jalankan beberapa proses ffmpeg sekaligus lalu awasi sampai semuanya
     * selesai.
     *
     * Tetap sebagai method, bukan kelas runner terpisah, karena pencatatan PID
     * dan penghentian proses anak harus memakai instance TranscoderBase yang
     * sama agar timeout dan cleanup tetap melacak seluruh proses pekerjaan ini.
     * Pemisahan dari finalizeVideo() menjaga orkestrasi terpisah dari loop proses.
     *
     * @param array<string, array{
     *     cmd: array<int, string>,      // argumen untuk proc_open
     *     env: array<string, string>,   // environment untuk proc_open
     *     label: string,                // untuk log dan terminateAllProcesses()
     *     task_type: string,            // prefix PID file
     *     queue_id: int,                // id antrean untuk PID file
     *     pid_file: bool,               // tulis PID file atau tidak
     *     required: bool,               // gagal start = pekerjaan selesai
     *     progress: bool,               // emit transcode_progress dari stderr
     *     max_pct: int                  // plafon persentase progres
     * }> $jobs
     * @param int $timeoutSeconds batas waktu total semua proses
     * @param float $fileDur durasi media, untuk meng-hitung persen progres
     * @return array<string, array{started: bool, pid: int, exit: int|null}>
     * @see docs/{id,en}/modules.md — bagian "Video finalization in DownloadService"
     */
    private function runParallelFfmpeg(array $jobs, int $timeoutSeconds, float $fileDur): array
    {
        $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $state = [];
        $timedOut = false;
        $clientDisconnected = false;
        foreach ($jobs as $key => $job) {
            $pipes = [];
            $proc = proc_open($job['cmd'], $desc, $pipes, null, $job['env']);
            if (!is_resource($proc)) {
                error_log("[MEeL] runParallelFfmpeg: gagal menjalankan {$job['label']}");
                $state[$key] = ['started' => false, 'pid' => 0, 'exit' => null, 'done' => true];
                if ($job['required']) {
                    break;
                }
                continue;
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                fclose($pipes[1]);
            }
            $stream = $pipes[2];
            stream_set_timeout($stream, 5);
            $pid = (int) (proc_get_status($proc)['pid'] ?? 0);
            $this->trackChildProcess($pid, false, $job['label']);
            if ($job['pid_file']) {
                $this->writePidFile($job['task_type'], $job['queue_id'], $pid);
            }
            $state[$key] = [
                'started' => true,
                'proc' => $proc,
                'pipes' => $pipes,
                'stream' => $stream,
                'pid' => $pid,
                'exit' => null,
                'done' => false,
            ];
        }
        $startAll = time();
        $lastTouch = 0;
        while (true) {
            if (time() - $lastTouch >= 30) {
                $lastTouch = time();
                $this->touchAccounting();
                if (PHP_SAPI !== 'cli' && !$this->keepConnectionAlive()) {
                    error_log('[MEeL] runParallelFfmpeg: client disconnected; transcode dibatalkan');
                    $clientDisconnected = true;
                    foreach ($state as $s) {
                        if (!$s['started'] || $s['done']) {
                            continue;
                        }
                        $this->closePipes($s);
                        $this->terminateChildProcess($s['pid'], $s['label'] . ' client disconnected', false);
                    }
                    break;
                }
            }
            $pending = [];
            foreach ($state as $key => $s) {
                if ($s['started'] && !$s['done']) {
                    $pending[$key] = $s;
                }
            }
            if ($pending === []) {
                break;
            }
            if (time() - $startAll > $timeoutSeconds) {
                error_log("[MEeL] runParallelFfmpeg: parallel processing timeout setelah {$timeoutSeconds}s");
                $timedOut = true;
                foreach ($state as $s) {
                    if (!$s['started'] || $s['done']) {
                        continue;
                    }
                    $this->closePipes($s);
                    $this->terminateChildProcess($s['pid'], $s['label'] . ' timeout', false);
                }
                break;
            }
            $streamToKey = [];
            $read = [];
            foreach ($pending as $key => $s) {
                $streamToKey[(int) $s['stream']] = $key;
                $read[] = $s['stream'];
            }
            $write = $except = null;
            $changed = @stream_select($read, $write, $except, 1);
            if ($changed === false || $changed === 0) {
                foreach ($pending as $key => $s) {
                    if (!$this->isProcessAlive($s['pid'])) {
                        $state[$key]['done'] = true;
                    }
                }
                continue;
            }
            foreach ($read as $stream) {
                $key = $streamToKey[(int) $stream] ?? null;
                if ($key === null) {
                    continue;
                }
                $line = fgets($stream);
                if ($line === false) {
                    $state[$key]['done'] = true;
                    continue;
                }
                if ($jobs[$key]['progress'] ?? false) {
                    $this->emitFfmpegProgress($line, $fileDur, $jobs[$key]['max_pct']);
                }
            }
        }
        $result = [];
        foreach ($state as $key => $s) {
            if (!$s['started']) {
                $result[$key] = ['started' => false, 'pid' => 0, 'exit' => null];
                continue;
            }
            $this->closePipes($s);
            $result[$key] = [
                'started' => true,
                'pid' => $s['pid'],
                'exit' => proc_close($s['proc']),
            ];
            $this->untrackChildProcess($s['pid']);
            if ($jobs[$key]['pid_file']) {
                $this->removePidFile($jobs[$key]['task_type'], $jobs[$key]['queue_id']);
            }
        }
        foreach ($jobs as $key => $unused) {
            $result[$key] ??= ['started' => false, 'pid' => 0, 'exit' => null];
        }

        $result['_timed_out'] = $timedOut;
        $result['_client_disconnected'] = $clientDisconnected;
        return $result;
    }
    private function emitFfmpegProgress(string $line, float $fileDur, int $maxPct): void
    {
        if ($fileDur <= 0) {
            return;
        }
        if (!preg_match('/time=((\d+):(\d+):(\d+)\.(\d+))/', $line, $m)) {
            return;
        }
        $cur = ($m[2] * 3600) + ($m[3] * 60) + $m[4];
        $pct = min($maxPct, (int) round(min(100, ($cur / max(1, $fileDur)) * 100)));
        $this->emit('transcode_progress', ['pct' => $pct]);
    }
    /**
     * @return bool true bila sudah commit, false bila sudah di-rollback
     * @see docs/{id,en}/modules.md
     */
    private function persistVideoToHdd(
        string $hdd_target_folder,
        string $work_folder,
        string $db_filename,
        string $db_thumb,
        bool $thumb_generated,
        string $title,
        string $description,
        int $duration,
        int $queue_id = 0,
        string $artist = '',
        string $album = '',
        bool $needs_repair = false,
        ?string $repair_note = null
    ): bool {
        $this->touchAccounting('persisting');
        if (!$this->isClientConnected()) {
            $this->emit('error', ['message' => meel_t_or('upload.download.upload_disconnected_before_commit', 'Koneksi upload terputus sebelum commit.')]);
            return false;
        }
        $this->conn->begin_transaction();
        try {
            if (!is_dir($hdd_target_folder)) {
                $this->ensureDir($hdd_target_folder);
            }
            if (!is_dir(MEEL_HDD_THUMB_DIR)) {
                $this->ensureDir(MEEL_HDD_THUMB_DIR);
            }
            foreach (glob($work_folder . "*") as $work_file) {
                $filename = basename($work_file);
                $is_thumb = $thumb_generated && $db_thumb !== '' && $filename === $db_thumb;
                if ($is_thumb) {
                    $dest = MEEL_HDD_THUMB_DIR . $filename;
                } else {
                    $dest = $hdd_target_folder . $filename;
                }
                if (!$this->moveFile($work_file, $dest)) {
                    throw new \RuntimeException(
                        meel_t_or('upload.download.move_storage_failed', 'Gagal memindahkan file ke storage: {from} → {to}', ['from' => $work_file, 'to' => $dest])
                    );
                }
            }
            $this->removeDir($work_folder);
            if (!meel_storage_ready()) {
                throw new \RuntimeException(meel_t_or('upload.download.storage_unready_after', 'Storage tidak siap (HDD terlepas?) setelah memindahkan file.'));
            }
            $hdd_m3u8_full = MEEL_HDD_VIDEO_UPLOAD . $db_filename;
            $hdd_thumb_full = $db_thumb !== '' ? MEEL_HDD_THUMB_DIR . $db_thumb : '';
            if (!file_exists($hdd_m3u8_full) || filesize($hdd_m3u8_full) === 0) {
                throw new \RuntimeException(meel_t_or('upload.download.m3u8_missing_hdd', 'File M3U8 tidak ditemukan di HDD setelah dipindahkan: {path}', ['path' => $hdd_m3u8_full]));
            }
            $segments = glob($hdd_target_folder . basename($db_filename, '.m3u8') . '_*.ts') ?: [];
            if (empty($segments)) {
                throw new \RuntimeException(meel_t_or('upload.download.ts_missing_hdd', 'Segmen .ts tidak ditemukan di HDD setelah dipindahkan.'));
            }
            foreach ($segments as $segment) {
                if (!is_file($segment) || filesize($segment) < 1) {
                    throw new \RuntimeException(meel_t_or('upload.download.ts_corrupt_hdd', 'Segmen .ts rusak/kosong: {name}', ['name' => basename($segment)]));
                }
            }
            if ($thumb_generated && $hdd_thumb_full !== '' && (!file_exists($hdd_thumb_full) || filesize($hdd_thumb_full) === 0)) {
                throw new \RuntimeException(meel_t_or('upload.download.thumbnail_missing_hdd', 'Thumbnail tidak ditemukan di HDD setelah dipindahkan: {path}', ['path' => $hdd_thumb_full]));
            }
            $metadata = generate_search_metadata($title, $artist, $album);
            $views = 0;
            $encode_status = 'ok';
            $stmt = $this->conn->prepare(
                "INSERT INTO video (title, description, filename, thumbnail, duration, views, user_id, search_metadata, upload_date, encode_status, repair_note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)"
            );
            if (!$stmt) {
                throw new \RuntimeException("Database prepare error: " . $this->conn->error);
            }
            $stmt->bind_param(
                "ssssiissss",
                $title, $description, $db_filename, $db_thumb, $duration, $views, $this->user_id, $metadata,
                $encode_status, $repair_note
            );
            if (!$stmt->execute()) {
                throw new \RuntimeException("Database insert error: " . $stmt->error);
            }
            $videoId = (int)$this->conn->insert_id;
            $stmt->close();
            if ($this->currentHoldId > 0) {
                $capture = MeelCoin::captureHoldInTransaction(
                    $this->conn,
                    $this->currentHoldId,
                    $this->user_id,
                    'upload_advanced',
                    $this->currentAttemptId > 0 ? $this->currentAttemptId : null,
                    'video',
                    $videoId
                );
                if (!$capture['ok']) {
                    throw new \RuntimeException($capture['error']);
                }
            }
            if ($queue_id > 0) {
                $qStmt = $this->conn->prepare(
                    "UPDATE upload_queue SET status = 'completed' WHERE id = ? AND status IN ('pending', 'processing')"
                );
                if ($qStmt) {
                    $qStmt->bind_param('i', $queue_id);
                    $qStmt->execute();
                    $qStmt->close();
                }
            }
            $this->conn->commit();
            if (function_exists('meel_invalidate_media_stats_cache')) {
                meel_invalidate_media_stats_cache('video');
            }
            if ($videoId > 0) {
                MediaAutoIndex::video($this->conn, $videoId);
            }
            return true;
        } catch (\Throwable $e) {
            $this->conn->rollback();
            $this->rollbackFinalizeVideo($hdd_target_folder, $db_thumb, $thumb_generated);
            $this->removeDir($work_folder);
            error_log("[MEeL] finalizeVideo GAGAL: " . $e->getMessage());
            $this->emit('error', ['message' => $e->getMessage()]);
            return false;
        }
    }
}
/* reference build: MEeL-C2H5NO2 [ffd332a] */
