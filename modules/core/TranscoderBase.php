<?php
if (!defined('MEEL_HDD_BASE')) {
    define('MEEL_HDD_BASE', '/path/to/your/media');
    define('MEEL_HDD_VIDEO_UPLOAD', MEEL_HDD_BASE . '/video/upload/');
    define('MEEL_HDD_VIDEO_DIR', MEEL_HDD_VIDEO_UPLOAD . 'video/');
    define('MEEL_HDD_THUMB_DIR', MEEL_HDD_VIDEO_UPLOAD . 'thumbnail/');
    define('MEEL_HDD_MUSIC_UPLOAD', MEEL_HDD_BASE . '/music/upload/');
    define('MEEL_HDD_BOOKS_UPLOAD', MEEL_HDD_BASE . '/books/upload/');
    define('MEEL_HDD_DRIVE', MEEL_HDD_BASE . '/drive/');
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/japanese.php';
require_once __DIR__ . '/GarbageCollector.php';
require_once __DIR__ . '/../transcoder/FfmpegUtils.php';
require_once __DIR__ . '/../exceptions/ProcessException.php';
require_once __DIR__ . '/../exceptions/DownloadException.php';
require_once __DIR__ . '/../exceptions/TranscodeException.php';
require_once __DIR__ . '/ProgressObserver.php';
require_once __DIR__ . '/../auth/SsrfGuard.php';
require_once __DIR__ . '/../auth/ValidatingProxy.php';

class TranscoderBase
{
    use FfmpegUtils;
    protected \mysqli $conn;
    protected int $user_id;
    protected string $user_role;
    protected string $base_path;
    protected string $cookies_path;
    protected string $user_agent;
    protected string $base_cmd;
    protected string $ffmpeg_bin;
    protected string $ffprobe_bin;
    protected string $ytdlp_bin;
    protected bool $ytdlp_available = false;

    protected ?ProgressObserver $progressObserver = null;

    protected ?ValidatingProxy $validatingProxy = null;

    protected string $proxyArgs = '';

    protected array $childProcesses = [];

    /** @var string[] */
    protected array $cookieTempFiles = [];

    protected const FFMPEG_THREADS = 8;

    protected const HLS_SEGMENT_DURATION = 10;

    protected const DOWNLOAD_TIMEOUT = 900;

    protected const FRAGMENT_RETRY_LIMIT = 1;

    protected const TRANSCODE_AUDIO_TIMEOUT = 600;

    protected const FFMPEG_LIB_PATH = '/usr/lib/x86_64-linux-gnu:/usr/local/lib';

    protected const ENV_PREFIX = "export LD_LIBRARY_PATH='/usr/lib/x86_64-linux-gnu:/usr/local/lib'; export PATH=/usr/local/bin:/usr/bin:/bin; export LC_ALL=en_US.UTF-8; ";

    public function __construct(
        \mysqli $db_connection,
        int $session_user_id,
        callable|ProgressObserver|null $progressListener = null
    ) {
        $this->conn = $db_connection;
        $this->user_id = (int)$session_user_id;
        $this->base_path = dirname(__DIR__, 2);
        $this->cookies_path = $this->base_path . "/temp/cookies.txt";
        $legacy_cookies = $this->base_path . "/cookies.txt";
        if (!is_file($this->cookies_path) && is_file($legacy_cookies)) {
            @rename($legacy_cookies, $this->cookies_path);
        }
        @chmod($this->cookies_path, 0600);
        $this->user_agent = "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36";
        $this->ffmpeg_bin = meel_ffmpeg_bin();
        $this->ffprobe_bin = meel_ffprobe_bin();

        $this->user_role = get_user_role($this->conn, $this->user_id);

        $ytdlp_bin = resolve_ytdlp_binary();
        $this->ytdlp_bin = $ytdlp_bin;
        $this->ytdlp_available = binary_is_runnable($ytdlp_bin);
        $node_bin = defined('MEEL_NODE_PATH') && MEEL_NODE_PATH !== ''
            ? MEEL_NODE_PATH
            : '/usr/bin/node';

        $maxBytes = defined('MEEL_MAX_DOWNLOAD_BYTES') ? (int) MEEL_MAX_DOWNLOAD_BYTES : (2 * 1024 * 1024 * 1024);
        $maxSeconds = defined('MEEL_MAX_DOWNLOAD_SECONDS') ? (int) MEEL_MAX_DOWNLOAD_SECONDS : 7200;

        if ($this->ytdlp_available) {
            $this->base_cmd = "export PATH=/usr/local/bin:/usr/bin:/bin; export LC_ALL=en_US.UTF-8;"
                . " " . escapeshellarg($ytdlp_bin) . " --js-runtime " . escapeshellarg($node_bin)
                . " --remote-components ejs:github"
                . " --no-warnings --restrict-filenames"
                . " --max-filesize " . escapeshellarg((string) $maxBytes)
                . " --match-filter " . escapeshellarg('duration < ' . $maxSeconds)
                . " --user-agent " . escapeshellarg($this->user_agent)
                . " --referer " . escapeshellarg("https://www.youtube.com/") . " ";
        } else {
            $this->base_cmd = '';
        }

        register_shutdown_function(function (): void {
            foreach ($this->cookieTempFiles as $file) {
                if (is_string($file) && $file !== '') {
                    @unlink($file);
                }
            }
            $this->cookieTempFiles = [];
        });

        $this->setProgressListener($progressListener);
    }

    protected function requireYtdlp(bool $withCookies = false): string
    {
        if (!$this->ytdlp_available) {
            throw new DownloadException(
                meel_t_or('upload.download.ytdlp_missing', 'yt-dlp tidak ditemukan. Pasang yt-dlp atau set MEEL_YTDLP_PATH di auth/settings.php.'),
                '',
                'dependency'
            );
        }
        if (!$withCookies) {
            return $this->base_cmd;
        }
        return $this->base_cmd . $this->ytdlpCookieArgs();
    }

    protected function cookieJarEnabled(): bool
    {
        return is_file($this->cookies_path)
            && is_readable($this->cookies_path)
            && (int) @filesize($this->cookies_path) > 0;
    }

    protected function ytdlpCookieArgs(): string
    {
        if (!$this->cookieJarEnabled()) {
            return '';
        }
        $dir = $this->base_path . '/temp';
        if (!is_dir($dir) || !is_writable($dir)) {
            $dir = sys_get_temp_dir();
        }
        $copy = @tempnam($dir, 'meelcookies_');
        if ($copy === false) {
            error_log('[MEeL] Gagal membuat salinan sementara cookie jar yt-dlp.');
            return '';
        }
        @chmod($copy, 0600);
        if (!@copy($this->cookies_path, $copy)) {
            @unlink($copy);
            error_log('[MEeL] Gagal menyalin cookie jar yt-dlp.');
            return '';
        }
        $this->cookieTempFiles[] = $copy;
        return ' --cookies ' . escapeshellarg($copy) . ' ';
    }

    public function __destruct()
    {
        $this->validatingProxy?->stop();
        $this->terminateAllProcesses();
    }

    public function setProgressListener(callable|ProgressObserver|null $listener): void
    {
        if ($listener instanceof ProgressObserver) {
            $this->progressObserver = $listener;
        } elseif (is_callable($listener)) {
            $this->progressObserver = new CallableProgressObserver($listener);
        } else {
            $this->progressObserver = null;
        }
    }

    public function getProgressObserver(): ?ProgressObserver
    {
        return $this->progressObserver;
    }
    public function getUserRole(): string
    {
        return $this->user_role;
    }

    protected function emit(string $stage, array $data = []): void
    {
        try {
            $this->progressObserver?->onProgress($stage, $data);
        } catch (\Throwable $e) {
            error_log(sprintf(
                '[MEeL] ProgressObserver error pada stage "%s": %s',
                $stage,
                $e->getMessage()
            ));
        }
    }

    protected function isClientConnected(): bool
    {
        return !connection_aborted() && connection_status() === CONNECTION_NORMAL;
    }

    /**
     * Kirim beberapa byte spasi agar status koneksi diperbarui dan proxy tidak
     * memutus respons yang sedang menunggu proses panjang. Hanya untuk endpoint
     * upload lanjutan yang memang sudah streaming progress.
     */
    protected function keepConnectionAlive(): bool
    {
        if (PHP_SAPI !== 'cli') {
            echo ' ';
            @flush();
        }
        return $this->isClientConnected();
    }

    protected function trackChildProcess(int $pid, bool $processGroup, string $label): void
    {
        if ($pid > 0) {
            $this->childProcesses[] = [
                'pid' => $pid,
                'group' => $processGroup,
                'label' => $label,
                'started' => time(),
            ];
        }
    }

    protected function untrackChildProcess(int $pid): void
    {
        foreach ($this->childProcesses as $i => $proc) {
            if ($proc['pid'] === $pid) {
                unset($this->childProcesses[$i]);
            }
        }
        $this->childProcesses = array_values($this->childProcesses);
    }

    protected function terminateChildProcess(int $pid, string $label, bool $processGroup = false): void
    {
        if ($pid <= 0) {
            return;
        }

        $target = $processGroup ? -$pid : $pid;
        $prefix = $processGroup ? '-' : '';
        $termSent = false;

        if (function_exists('posix_kill')) {
            $termSent = posix_kill($target, SIGTERM);
        }
        if (!$termSent) {
            shell_exec('kill -TERM -- ' . $prefix . $pid . ' 2>/dev/null');
        }

        usleep(300000);

        if (function_exists('posix_kill')) {
            posix_kill($target, SIGKILL);
        } else {
            shell_exec('kill -KILL -- ' . $prefix . $pid . ' 2>/dev/null');
        }

        error_log(sprintf(
            '[MEeL] Terminated %s%s (%s)',
            $label,
            $processGroup ? ' process group' : '',
            $pid
        ));
    }

    public function terminateAllProcesses(): void
    {
        foreach ($this->childProcesses as $proc) {
            $this->terminateChildProcess($proc['pid'], $proc['label'], $proc['group']);
        }
        $this->childProcesses = [];
    }

    protected function isProcessAlive(int $pid): bool
    {
        return self::pidIsAlive($pid);
    }

    /**
     * Varian statik dari `isProcessAlive()`.
     *
     * Dipisah karena `cleanupStalePidFiles()` adalah `static` dan tidak
     * punya `$this`. Daripada mengubah method instance yang sudah dipakai
     * jadi static, keduanya berbagi implementasi ini.
     */
    protected static function pidIsAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return posix_kill($pid, 0);
        }
        return (bool) @shell_exec("kill -0 $pid 2>/dev/null");
    }

    protected function writePidFile(string $taskType, int $queueId, int $pid): void
    {
        $file = meel_pid_filename($taskType, $queueId);
        if ($file === '') {
            return;
        }
        $path = meel_pid_dir() . '/' . $file;
        if (is_link($path)) {
            @unlink($path);
        }
        if (@file_put_contents($path, (string)$pid, LOCK_EX) === false) {
            error_log('[MEeL] writePidFile GAGAL: ' . $path);
        }
    }

    protected function removePidFile(string $taskType, int $queueId): void
    {
        $file = meel_pid_filename($taskType, $queueId);
        if ($file === '') {
            return;
        }
        foreach (meel_pid_dir_candidates() as $dir) {
            $path = $dir . '/' . $file;
            if (is_file($path) || is_link($path)) {
                @unlink($path);
            }
        }
    }
    private static ?bool $procAvailableOverride = null;
    private static function procAvailable(): bool
    {
        if (self::$procAvailableOverride !== null) {
            return self::$procAvailableOverride;
        }
        static $available = null;
        if ($available === null) {
            $available = is_dir('/proc')
                && is_readable('/proc/self/cmdline')
                && is_readable('/proc/1/cmdline');
        }
        return $available;
    }
    public static function setProcAvailableOverride(?bool $value): void
    {
        self::$procAvailableOverride = $value;
    }
    /** @return bool|null   */
    private static function pidLooksLikeTranscoder(int $pid): ?bool
    {
        if (!self::procAvailable()) {
            return null;
        }
        $cmdlinePath = '/proc/' . $pid . '/cmdline';
        if (!is_readable($cmdlinePath)) {
            return false;
        }
        $cmdline = @file_get_contents($cmdlinePath);
        if ($cmdline === false || $cmdline === '') {
            return false;
        }
        foreach (['ffmpeg', 'ffprobe', 'yt-dlp', 'youtube-dl', 'setsid'] as $needle) {
            if (stripos($cmdline, $needle) !== false) {
                return true;
            }
        }
        return (bool) preg_match('/(^|\x00)([^\x00]*\/)?sh(\x00|$)/', $cmdline);
    }
    public static function hadPidFile(string $taskType, int $queueId): bool
    {
        $file = meel_pid_filename($taskType, $queueId);
        if ($file === '') {
            return false;
        }
        foreach (meel_pid_dir_candidates() as $dir) {
            if (is_file($dir . '/' . $file)) {
                return true;
            }
        }
        return false;
    }
    public static function killByPidFile(string $taskType, int $queueId): bool
    {
        $file = meel_pid_filename($taskType, $queueId);
        if ($file === '') {
            return false;
        }
        $path = '';
        foreach (meel_pid_dir_candidates() as $dir) {
            $candidate = $dir . '/' . $file;
            if (is_file($candidate)) {
                $path = $candidate;
                break;
            }
        }
        if ($path === '') {
            return false;
        }
        if (is_link($path)) {
            @unlink($path);
            return false;
        }
        $pid = (int)@file_get_contents($path);
        @unlink($path);
        if ($pid <= 0) {
            return false;
        }
        $verdict = self::pidLooksLikeTranscoder($pid);
        if ($verdict === false) {
            error_log("[MEeL] killByPidFile: PID {$pid} untuk {$taskType}#{$queueId} gagal diverifikasi (cmdline tidak cocok), dilewati.");
            return false;
        }
        if ($verdict === null) {
            error_log("[MEeL] killByPidFile: /proc tidak tersedia, verifikasi PID dilewati untuk {$taskType}#{$queueId} (PID {$pid}).");
        }
        $isGroupLeader = function_exists('posix_getpgid') && @posix_getpgid($pid) === $pid;
        $target = $isGroupLeader ? -$pid : $pid;

        $termSent = false;
        if (function_exists('posix_kill')) {
            $termSent = posix_kill($target, SIGTERM);
        }
        if (!$termSent) {
            @shell_exec('kill -TERM -- ' . $target . ' 2>/dev/null');
        }
        usleep(500000);
        if (function_exists('posix_kill')) {
            @posix_kill($target, SIGKILL);
        } else {
            @shell_exec('kill -KILL -- ' . $target . ' 2>/dev/null');
        }
        error_log("[MEeL] killByPidFile: killed {$taskType}#{$queueId} (PID {$pid}" . ($isGroupLeader ? ', process group' : '') . ')');
        return true;
    }
    /**
     * @return int jumlah berkas yang dibersihkan
     */
    public static function cleanupStalePidFiles(int $maxAgeSeconds = 1800): int
    {
        $cleaned = 0;
        foreach (meel_pid_dir_candidates() as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*.pid') ?: [] as $file) {
                if ((time() - (int) @filemtime($file)) <= $maxAgeSeconds) {
                    continue;
                }

                $raw = trim((string) @file_get_contents($file));
                if ($raw !== '' && ctype_digit($raw) && self::pidIsAlive((int) $raw)) {
                    continue;
                }

                if (@unlink($file)) {
                    $cleaned++;
                }
            }
        }
        return $cleaned;
    }
    protected function resolveShmPath(string $subdir): string
    {
        GarbageCollector::run();
        static $resolved = [];
        if (!isset($resolved[$subdir])) {
            $shm_path = '/dev/shm';
            $use_shm = false;

            if (is_dir($shm_path) && is_writable($shm_path)) {
                $free = disk_free_space($shm_path);
                if ($free !== false && $free >= 512 * 1024 * 1024) {
                    $use_shm = true;
                }
            }
            $resolved[$subdir] = $use_shm
                ? "$shm_path/meel/$subdir"
                : dirname(__DIR__, 2) . '/temp/' . $subdir;

            if (!is_dir($resolved[$subdir])) {
                $this->ensureDir($resolved[$subdir]);
            }
        }
        return $resolved[$subdir];
    }
    protected function getShmTempPath(): string
    {
        return $this->resolveShmPath('temp');
    }
    protected function getShmTranscodePath(): string
    {
        return $this->resolveShmPath('transcode');
    }
    public function getTranscodeFilePath(string $filename): ?string
    {
        $path = $this->getShmTranscodePath() . '/' . $filename;
        return file_exists($path) ? $path : null;
    }
    public function resolveMusicInputPath(string $tempFile): ?string
    {
        if ($tempFile === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $tempFile) || str_contains($tempFile, '..')) {
            return null;
        }
        $tempDirReal = realpath($this->getShmTempPath());
        if ($tempDirReal === false) {
            return null;
        }
        $candidate = $tempDirReal . '/' . $tempFile;
        $real = realpath($candidate);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            return null;
        }
        if (!str_starts_with($real, $tempDirReal . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $real;
    }
}
/* reference build: MEeL-C10H15N [ffd332a] */
