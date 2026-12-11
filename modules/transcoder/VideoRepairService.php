<?php
require_once __DIR__ . '/FfmpegUtils.php';

class VideoRepairService
{
    use FfmpegUtils;

    private $conn;
    private $runner;
    protected string $ffmpeg_bin = '/usr/bin/ffmpeg';
    protected string $ffprobe_bin = '/usr/bin/ffprobe';
    private string $logPath = '';

    public function __construct($conn, ?callable $runner = null)
    {
        $this->conn = $conn;
        $this->runner = $runner;
    }

    public function schedule(array $params): array
    {
        $videoId = (int)($params['video_id'] ?? $params['id'] ?? 0);
        $engine = (string)($params['engine_requested'] ?? $params['engine'] ?? 'gpu');
        if ($videoId < 1 || !in_array($engine, ['gpu', 'auto', 'vaapi', 'cpu'], true)) {
            throw new InvalidArgumentException('Invalid video id or repair engine.');
        }
        $lock = $this->lockVideo($videoId);
        if ($lock === false) {
            $existing = $this->activeJob($videoId);
            if ($existing) {
                return ['ok' => true, 'job_id' => (int)$existing['id'], 'existing' => true];
            }
            throw new RuntimeException('Video repair is already locked.');
        }
        try {
            $existing = $this->activeJob($videoId);
            if ($existing) {
                return ['ok' => true, 'job_id' => (int)$existing['id'], 'existing' => true];
            }
            $video = $this->video($videoId);
            $playlist = $this->playlistPath($video);
            $source = trim((string)($params['source_upload'] ?? ''));
            if ($source !== '') {
                $source = $this->readableSource($source);
            } else {
                $this->playlistSegments($playlist);
            }
            $createdBy = (int)($params['created_by'] ?? $params['user_id'] ?? ($_SESSION['user_id'] ?? 0));
            $stmt = $this->statement(
                'INSERT INTO video_encode_jobs (video_id, engine_requested, created_by) VALUES (?, ?, ?)',
                [$videoId, $engine, $createdBy]
            );
            $jobId = (int)$stmt->insert_id;
            $stmt->close();
            $jobDir = $this->jobDir($jobId);
            $this->logPath = $jobDir . '/repair.log';
            try {
                if (file_put_contents($jobDir . '/options.json', json_encode(['source_upload' => $source], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                    throw new RuntimeException('Cannot persist repair source.');
                }
                $this->log('Scheduled HEVC repair; requested engine=' . $engine);
                $this->jobState($jobId, 'pending', 0);
                $this->videoState($videoId, 'repairing', 'repair_queued');
                $this->markRepairRequestProcessing($videoId, $createdBy);
            } catch (Throwable $error) {
                $this->jobState($jobId, 'failed', 0);
                throw $error;
            }
            return ['ok' => true, 'job_id' => $jobId, 'existing' => false];
        } finally {
            $this->unlock($lock);
        }
    }

    public function status(int $videoId): ?array
    {
        return $this->row('SELECT * FROM video_encode_jobs WHERE video_id = ? ORDER BY id DESC LIMIT 1', [$videoId]);
    }

    public function run(int $jobId): bool
    {
        $job = $jobId > 0
            ? $this->row('SELECT * FROM video_encode_jobs WHERE id = ? LIMIT 1', [$jobId])
            : $this->row("SELECT * FROM video_encode_jobs WHERE status = 'pending' ORDER BY id ASC LIMIT 1");
        if (!$job || $job['status'] !== 'pending') {
            return false;
        }
        $jobId = (int)$job['id'];
        $videoId = (int)$job['video_id'];
        $lock = $this->lockVideo($videoId);
        if ($lock === false) {
            return false;
        }
        $original = $staging = $backup = '';
        $swapped = false;
        try {
            $job = $this->row('SELECT * FROM video_encode_jobs WHERE id = ? LIMIT 1', [$jobId]);
            if (!$job || $job['status'] !== 'pending') {
                return false;
            }
            $work = $this->jobDir($jobId);
            $this->logPath = $work . '/repair.log';
            $this->jobState($jobId, 'processing', 5);
            $this->videoState($videoId, 'repairing', 'repair_encoding');
            $playlist = $this->playlistPath($this->video($videoId));
            $original = dirname($playlist);
            $staging = dirname($original) . '/.repair-' . $jobId . '-' . bin2hex(random_bytes(5));
            $this->directory($staging);
            $input = $this->sourceInput($playlist, $work);
            $prefix = pathinfo($playlist, PATHINFO_FILENAME) . '_repair_' . $jobId . '_' . bin2hex(random_bytes(4));
            $used = $this->encode($job, $input, $staging, basename($playlist), $prefix, $work);
            $this->copySidecars($original, $staging);
            $this->jobState($jobId, 'processing', 90, $used);
            $this->directory($this->backupRoot());
            $backup = $this->backupRoot() . '/' . basename($original) . '_' . gmdate('Ymd_His') . '_' . $jobId . '_' . bin2hex(random_bytes(3));
            if (!rename($original, $backup)) {
                throw new RuntimeException('Cannot move original to backup; original was not replaced.');
            }
            $this->log('Original backed up to ' . $backup);
            if (!rename($staging, $original)) {
                throw new RuntimeException('Cannot swap staged repair into place.');
            }
            $swapped = true;
            $this->videoState($videoId, 'repairing', 'encoded_pending_verification');
            $this->jobState($jobId, 'completed', 100, $used);
            $this->log('Encoded HEVC successfully; admin verification required. Backup=' . $backup);
            $this->invalidateVideoCache();
            return true;
        } catch (Throwable $error) {
            $message = $error->getMessage();
            $rollbackSafe = true;
            if ($backup !== '' && is_dir($backup)) {
                if ($swapped && !rename($original, $staging)) {
                    $rollbackSafe = false;
                    $message .= '; ROLLBACK FAILED: cannot move replacement; backup=' . $backup;
                } elseif (!rename($backup, $original)) {
                    $rollbackSafe = false;
                    $message .= '; ROLLBACK FAILED: original backup=' . $backup;
                } else {
                    $this->log('Original restored from backup.');
                }
            }
            if ($rollbackSafe && $staging !== '' && is_dir($staging)) {
                $this->removeDirectoryTree($staging);
            }
            $this->log('FAILED: ' . $message);
            $this->videoState($videoId, 'failed', substr($message, 0, 6000));
            $this->jobState($jobId, 'failed', 0);
            try {
                $reset = $this->statement(
                    "UPDATE video SET repair_request_status = 'pending'
                     WHERE id = ? AND repair_request_status = 'processing'",
                    [$videoId]
                );
                $reset->close();
            } catch (Throwable $resetError) {
                error_log('[MEeL repair] Cannot reset repair request after failure: ' . $resetError->getMessage());
            }
            $this->invalidateVideoCache();
            return false;
        } finally {
            // Logs retained; staging is removed only after safe rollback; originals are never discarded.
            $this->unlock($lock);
        }
    }

    protected function videoRoot(): string
    {
        return rtrim(defined('MEEL_HDD_VIDEO_DIR') ? MEEL_HDD_VIDEO_DIR : meel_media_base_path('video') . '/video/', '/');
    }

    protected function workRoot(): string
    {
        return dirname(__DIR__, 2) . '/temp/video_repair';
    }

    protected function backupRoot(): string
    {
        return rtrim(defined('MEEL_HDD_BASE') ? MEEL_HDD_BASE : dirname($this->videoRoot(), 3), '/') . '/video/_repair_backups';
    }

    private function activeJob(int $videoId): ?array
    {
        return $this->row("SELECT * FROM video_encode_jobs WHERE video_id = ? AND status IN ('pending','processing') ORDER BY id DESC LIMIT 1", [$videoId]);
    }

    private function video(int $videoId): array
    {
        $video = $this->row('SELECT * FROM video WHERE id = ? LIMIT 1', [$videoId]);
        if (!$video) {
            throw new RuntimeException('Video not found.');
        }
        return $video;
    }

    private function playlistPath(array $video): string
    {
        $filename = (string)$video['filename'];
        if (!preg_match('#^video/([^/]+)/([^/]+\.m3u8)$#D', $filename, $parts)
            || strpos($filename, '..') !== false || strpos($filename, '\\') !== false || strpos($filename, "\0") !== false) {
            throw new RuntimeException('Repair requires a safe video/folder/playlist.m3u8 filename.');
        }
        $root = realpath($this->videoRoot());
        $folder = realpath($this->videoRoot() . '/' . $parts[1]);
        $path = realpath($this->videoRoot() . '/' . $parts[1] . '/' . $parts[2]);
        if (!$root || !$folder || !$path || dirname($folder) !== $root || dirname($path) !== $folder
            || is_link($this->videoRoot() . '/' . $parts[1]) || is_link($folder . '/' . $parts[2])) {
            throw new RuntimeException('Video playlist is outside storage or unavailable.');
        }
        return $this->readableSource($path);
    }

    private function readableSource(string $path): string
    {
        $real = realpath($path);
        if (strpos($path, "\0") !== false || !$real || !is_file($real) || !is_readable($real) || filesize($real) < 1) {
            throw new RuntimeException('Repair source is missing, empty or unreadable.');
        }
        return $real;
    }

    private function playlistSegments(string $playlist): array
    {
        $segments = [];
        foreach (file($playlist, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                if (strpos($line, '#EXT-X-KEY:') === 0 || strpos($line, '#EXT-X-MAP:') === 0) {
                    throw new RuntimeException('Encrypted or fragmented playlists are not supported for TS repair.');
                }
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9_. -]+\.ts$/D', $line) || strpos($line, '..') !== false) {
                throw new RuntimeException('Unsafe or unsupported playlist segment.');
            }
            $path = $this->readableSource(dirname($playlist) . '/' . $line);
            if (dirname($path) !== dirname($playlist) || is_link(dirname($playlist) . '/' . $line)) {
                throw new RuntimeException('Playlist segment escapes video directory.');
            }
            $segments[] = $path;
        }
        if (!$segments) {
            throw new RuntimeException('Playlist contains no readable TS segments.');
        }
        return $segments;
    }

    private function sourceInput(string $playlist, string $work): array
    {
        $optionsPath = $work . '/options.json';
        if (!is_file($optionsPath)) {
            throw new RuntimeException('Repair options are missing; reschedule the job.');
        }
        $options = json_decode(file_get_contents($optionsPath), true, 512, JSON_THROW_ON_ERROR);
        if (!empty($options['source_upload'])) {
            return ['-i', $this->readableSource((string)$options['source_upload'])];
        }
        $lines = ["ffconcat version 1.0"];
        foreach ($this->playlistSegments($playlist) as $segment) {
            if (strpbrk($segment, "\r\n") !== false) {
                throw new RuntimeException('Invalid newline in source path.');
            }
            $lines[] = "file '" . str_replace("'", "'\\''", $segment) . "'";
        }
        $concat = $work . '/concat.txt';
        if (file_put_contents($concat, implode("\n", $lines) . "\n") === false) {
            throw new RuntimeException('Cannot write ordered concat source.');
        }
        return ['-f', 'concat', '-safe', '0', '-i', $concat];
    }

    private function encode(array $job, array $input, string $staging, string $playlist, string $prefix, string $work): string
    {
        $engines = ['gpu' => ['qsv', 'vaapi', 'cpu'], 'auto' => ['qsv', 'vaapi', 'cpu'], 'vaapi' => ['vaapi', 'cpu'], 'cpu' => ['cpu']];
        if (!isset($engines[$job['engine_requested']])) {
            throw new RuntimeException('Unsupported requested engine.');
        }
        foreach ($engines[$job['engine_requested']] as $engine) {
            $this->log('Trying HEVC engine=' . $engine);
            try {
                $engineInput = $engine === 'qsv' ? $this->qsvInput($input, $work) : $input;
                if ($engineInput === []) {
                    continue;
                }
                $command = $this->repairHevcHlsCommand($engineInput, $engine, $staging . '/' . $playlist, $staging . '/' . $prefix . '_%03d.ts');
                if ($this->runCommand($command) === 0 && $this->validateRepairOutput($staging, $prefix)) {
                    return $engine;
                }
                $this->log('Engine failed encoding or standalone HEVC validation: ' . $engine);
            } catch (Throwable $error) {
                $this->log('Engine ' . $engine . ' failed: ' . $error->getMessage());
            }
            foreach (glob($staging . '/*') ?: [] as $file) {
                $this->removeFile($file);
            }
        }
        throw new RuntimeException('All requested HEVC repair engines failed. See repair log.');
    }

    private function qsvInput(array $input, string $work): array
    {
        $source = $work . '/source.ts';
        $command = array_merge(['/usr/bin/ffmpeg', '-hide_banner', '-nostdin', '-y'], $input, ['-map', '0:v:0', '-map', '0:a?', '-c', 'copy', $source]);
        if ($this->runCommand($command) !== 0) {
            $this->log('Cannot prepare private source for encgpu-qsv.');
            return [];
        }
        $encoded = $this->runEncGpuQsv($source, function (array $command): int { return $this->runCommand($command); });
        if ($encoded === '') {
            $this->log('encgpu-qsv failed; continuing HEVC fallback chain.');
            return [];
        }
        // The external script has no GOP controls. Re-encode with QSV to enforce closed 48-frame GOPs.
        $this->log('encgpu-qsv succeeded; enforcing closed GOP with hevc_qsv HLS encode.');
        return ['-i', $encoded];
    }

    protected function validateRepairOutput(string $folder, string $prefix): bool
    {
        $playlists = glob($folder . '/*.m3u8') ?: [];
        if (count($playlists) !== 1 || strpos((string)file_get_contents($playlists[0]), '#EXT-X-ENDLIST') === false) {
            return false;
        }
        $segments = $this->playlistSegments($playlists[0]);
        if (!$this->hlsSegmentsAreSelfContained($folder, $prefix, $this->getEnvPrefix())) {
            return false;
        }
        if (!is_executable($this->ffprobe_bin)) {
            $this->log('LIMITATION: ffprobe unavailable; standalone decode validation only, HEVC not independently probed.');
            return true;
        }
        foreach ($segments as $segment) {
            $lines = [];
            $code = -1;
            exec($this->getEnvPrefix() . escapeshellarg($this->ffprobe_bin)
                . ' -v error -select_streams v:0 -show_entries stream=codec_name -of csv=p=0 '
                . escapeshellarg($segment) . ' 2>>' . escapeshellarg($this->logPath), $lines, $code);
            $codecs = array_values(array_filter(array_map('trim', $lines)));
            if ($code !== 0 || !$codecs) {
                return false;
            }
            foreach ($codecs as $codec) {
                if (trim($codec, ',') !== 'hevc') {
                    $this->log('Rejected non-HEVC segment codec=' . $codec);
                    return false;
                }
            }
        }
        $this->log('All TS segments independently decoded and probed as HEVC.');
        return true;
    }

    private function copySidecars(string $original, string $staging): void
    {
        $files = array_unique(array_merge(glob($original . '/*.vtt') ?: [], [$original . '/thumb_sprite.webp']));
        foreach ($files as $file) {
            if (is_file($file) && (is_link($file) || !copy($file, $staging . '/' . basename($file)))) {
                throw new RuntimeException('Cannot preserve video sidecar: ' . basename($file));
            }
        }
    }

    private function runCommand(array $command): int
    {
        $this->log('Command: ' . implode(' ', array_map('escapeshellarg', $command)));
        if ($this->runner !== null) {
            return (int)($this->runner)($command, $this->logPath);
        }
        $environment = getenv();
        $environment['LD_LIBRARY_PATH'] = '';
        $environment['PATH'] = '/usr/bin:/usr/local/bin:/bin';
        $environment['LC_ALL'] = 'C';
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $this->logPath, 'a'], 2 => ['file', $this->logPath, 'a']], $pipes, null, $environment);
        return is_resource($process) ? proc_close($process) : 1;
    }

    private function jobState(int $id, string $status, int $progress, ?string $engine = null): void
    {
        $stmt = $this->statement('UPDATE video_encode_jobs SET status = ?, progress = ?, engine_used = COALESCE(?, engine_used), log_path = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$status, $progress, $engine, $this->logPath, $id]);
        $stmt->close();
    }

    private function videoState(int $id, string $status, string $note): void
    {
        $stmt = $this->statement('UPDATE video SET encode_status = ?, repair_note = ? WHERE id = ?', [$status, $note, $id]);
        $stmt->close();
        $this->invalidateVideoCache();
    }

    private function statement(string $sql, array $params = [])
    {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Cannot prepare repair database query.');
        }
        if ($params) {
            $types = implode('', array_map(static function ($value): string { return is_int($value) ? 'i' : 's'; }, $params));
            if (!$stmt->bind_param($types, ...$params)) {
                throw new RuntimeException('Cannot bind repair query.');
            }
        }
        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Cannot execute repair database query.');
        }
        return $stmt;
    }

    private function row(string $sql, array $params = []): ?array
    {
        $stmt = $this->statement($sql, $params);
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /** @return array{ok:bool,status:string,existing?:bool,error?:string} */
    public function requestRepair(int $videoId, int $userId, bool $isAdmin = false): array
    {
        if ($videoId < 1 || $userId < 1) {
            return ['ok' => false, 'status' => 'idle', 'error' => 'invalid'];
        }
        $video = $this->row(
            'SELECT id, user_id, title, repair_request_status FROM video WHERE id = ? LIMIT 1',
            [$videoId]
        );
        if (!$video) {
            return ['ok' => false, 'status' => 'idle', 'error' => 'not_found'];
        }
        $status = (string)($video['repair_request_status'] ?? 'idle');
        if (!$isAdmin && (int)($video['user_id'] ?? 0) !== $userId) {
            return ['ok' => false, 'status' => $status, 'error' => 'forbidden'];
        }
        if (in_array($status, ['pending', 'processing'], true)) {
            return ['ok' => true, 'status' => $status, 'existing' => true];
        }

        $stmt = $this->statement(
            "UPDATE video
                SET repair_request_status = 'pending',
                    repair_requested_by = ?,
                    repair_requested_at = CURRENT_TIMESTAMP,
                    repair_admin_comment = NULL,
                    repair_completed_at = NULL
              WHERE id = ?",
            [$userId, $videoId]
        );
        $stmt->close();
        $this->invalidateVideoCache();
        $this->notifyRepair(
            $videoId,
            (int)($video['user_id'] ?? 0),
            'Permintaan perbaikan video',
            'Menunggu antrean: permintaan perbaikan video Anda sedang menunggu proses admin.',
            $userId
        );
        return ['ok' => true, 'status' => 'pending'];
    }

    public function cancelRepairRequest(int $videoId, int $userId, bool $isAdmin = false): bool
    {
        if ($videoId < 1 || $userId < 1) {
            return false;
        }
        $video = $this->row(
            'SELECT id, user_id, title, repair_request_status FROM video WHERE id = ? LIMIT 1',
            [$videoId]
        );
        if (!$video || (string)($video['repair_request_status'] ?? 'idle') !== 'pending') {
            return false;
        }
        if (!$isAdmin && (int)($video['user_id'] ?? 0) !== $userId) {
            return false;
        }

        $stmt = $this->statement(
            "UPDATE video SET repair_request_status = 'cancelled' WHERE id = ? AND repair_request_status = 'pending'",
            [$videoId]
        );
        $affected = $stmt->affected_rows;
        $stmt->close();
        if ($affected < 1) {
            return false;
        }
        $this->invalidateVideoCache();
        $this->notifyRepair(
            $videoId,
            (int)($video['user_id'] ?? 0),
            'Permintaan perbaikan dibatalkan',
            'Permintaan perbaikan video Anda telah dibatalkan saat masih menunggu antrean.',
            $userId
        );
        return true;
    }

    public function markRepairRequestProcessing(int $videoId, int $adminId = 0): bool
    {
        if ($videoId < 1) {
            return false;
        }
        $video = $this->row(
            'SELECT id, user_id, title, repair_request_status FROM video WHERE id = ? LIMIT 1',
            [$videoId]
        );
        if (!$video) {
            return false;
        }
        $wasProcessing = (string)($video['repair_request_status'] ?? 'idle') === 'processing';
        $stmt = $this->statement(
            "UPDATE video
                SET repair_request_status = 'processing',
                    repair_admin_comment = NULL,
                    repair_completed_at = NULL
              WHERE id = ?",
            [$videoId]
        );
        $stmt->close();
        $this->invalidateVideoCache();
        if (!$wasProcessing) {
            $this->notifyRepair(
                $videoId,
                (int)($video['user_id'] ?? 0),
                'Sedang diproses',
                'Video Anda sedang diproses untuk perbaikan.',
                $adminId > 0 ? $adminId : null
            );
        }
        return true;
    }

    public function markRepairRequestCompleted(int $videoId, int $adminId = 0, string $reason = ''): bool
    {
        if ($videoId < 1) {
            return false;
        }
        $video = $this->row(
            'SELECT id, user_id, title, repair_request_status FROM video WHERE id = ? LIMIT 1',
            [$videoId]
        );
        if (!$video) {
            return false;
        }
        $reason = trim($reason);
        if (function_exists('mb_substr')) {
            $reason = mb_substr($reason, 0, 4000);
        } else {
            $reason = substr($reason, 0, 4000);
        }
        $stmt = $this->statement(
            "UPDATE video
                SET repair_request_status = 'completed',
                    repair_admin_comment = ?,
                    repair_completed_at = CURRENT_TIMESTAMP
              WHERE id = ?",
            [$reason, $videoId]
        );
        $stmt->close();
        $this->invalidateVideoCache();
        $messageReason = $reason !== '' ? $reason : 'lolos verifikasi admin';
        $this->notifyRepair(
            $videoId,
            (int)($video['user_id'] ?? 0),
            'Selesai',
            'Verify video: ' . $messageReason,
            $adminId > 0 ? $adminId : null
        );
        return true;
    }

    private function notifyRepair(int $videoId, int $userId, string $title, string $message, ?int $actorUserId = null): void
    {
        if ($userId < 1 || !($this->conn instanceof \mysqli)) {
            return;
        }
        try {
            require_once __DIR__ . '/../core/Notification.php';
            Notification::create($this->conn, $userId, 'system', $title, $message, $videoId, 'video', $actorUserId);
        } catch (Throwable $error) {
            error_log('[MEeL repair] Cannot create repair notification: ' . $error->getMessage());
        }
    }

    private function removeDirectoryTree(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectoryTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function lockVideo(int $videoId)
    {
        $this->directory($this->workRoot());
        $lock = fopen($this->workRoot() . '/video-' . $videoId . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open video repair lock.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return false;
        }
        return $lock;
    }

    private function unlock($lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    private function jobDir(int $jobId): string
    {
        $dir = $this->workRoot() . '/job-' . $jobId;
        $this->directory($dir);
        return $dir;
    }

    private function directory(string $path): void
    {
        if (!$this->ensureDir($path)) {
            throw new RuntimeException('Cannot create repair directory: ' . $path);
        }
    }

    private function log(string $message): void
    {
        if ($this->logPath !== '' && file_put_contents($this->logPath, '[' . gmdate('c') . '] ' . $message . "\n", FILE_APPEND | LOCK_EX) === false) {
            error_log('[MEeL repair] Cannot append repair log: ' . $message);
        }
    }

    private function invalidateVideoCache(): void
    {
        if (function_exists('meel_invalidate_media_stats_cache')) {
            meel_invalidate_media_stats_cache('video');
        }
        require_once __DIR__ . '/../media/SearchEngine.php';
        SearchEngine::clearCache();
        if (class_exists('MediaLibrary')) {
            MediaLibrary::clearCountsCache();
        } else {
            require_once __DIR__ . '/../media/MediaLibrary.php';
            MediaLibrary::clearCountsCache();
        }
    }
}
