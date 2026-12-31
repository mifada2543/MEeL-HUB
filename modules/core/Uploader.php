<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/japanese.php';
require_once __DIR__ . '/GarbageCollector.php';
require_once __DIR__ . '/../transcoder/FfmpegUtils.php';
class Uploader
{
    use FfmpegUtils;
    private \mysqli $conn;
    private int $user_id;
    private string $user_role;
    private string $base_dir;
    private string $ffmpeg_bin;
    private string $ffprobe_bin;
    private int $coin_hold_id = 0;
    private int $upload_attempt_id = 0;
    public function __construct(\mysqli $db_connection, int $session_user_id, string $session_username)
    {
        $this->conn = $db_connection;
        $this->user_id = (int)$session_user_id;
        $this->base_dir = defined('MEEL_HDD_VIDEO_UPLOAD') ? MEEL_HDD_VIDEO_UPLOAD : "/path/to/your/media/video/upload/";
        $this->ffmpeg_bin = meel_ffmpeg_bin();
        $this->ffprobe_bin = meel_ffprobe_bin();
        $this->user_role = get_user_role($this->conn, $this->user_id);
    }
    private function setAttemptContext(?int $holdId, ?int $attemptId): void
    {
        $this->coin_hold_id = max(0, (int)$holdId);
        $this->upload_attempt_id = max(0, (int)$attemptId);
    }
    private function touchAccounting(string $stage = ''): void
    {
        if ($stage !== '' && $this->upload_attempt_id > 0 && class_exists('UploadAttempt')) {
            UploadAttempt::setStage($this->conn, $this->upload_attempt_id, $stage);
        }
        if ($this->coin_hold_id > 0 && class_exists('MeelCoin')) {
            MeelCoin::touchHold($this->conn, $this->coin_hold_id, $this->upload_attempt_id > 0 ? $this->upload_attempt_id : null);
        }
    }
    /**
     * @param string[] $paths
     */
    private function trackCleanup(array $paths): void
    {
        if ($this->upload_attempt_id > 0 && class_exists('UploadAttempt')) {
            UploadAttempt::addCleanupPaths($this->conn, $this->upload_attempt_id, $paths);
        }
    }
    private function uploadHardTimeout(): int
    {
        $configured = defined('MEEL_UPLOAD_MAX_SECONDS') ? (int)MEEL_UPLOAD_MAX_SECONDS : 21600;
        return max(60, $configured);
    }
    /**
     * @return array<string,string>
     */
    private function processEnv(): array
    {
        return [
            'PATH' => '/usr/local/bin:/usr/bin:/bin',
            'LD_LIBRARY_PATH' => '/usr/lib/x86_64-linux-gnu:/usr/local/lib',
            'LANG' => 'C.UTF-8',
            'LC_ALL' => 'C.UTF-8',
        ];
    }
    /**
     * Jalankan FFmpeg tanpa shell, dengan hard timeout dan heartbeat.
     *
     * @param string[] $args
     * @param string[] $output
     */
    private function runFfmpegCommand(array $args, int $timeoutSeconds, array &$output): int
    {
        $output = [];
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($args, $descriptors, $pipes, null, $this->processEnv());
        if (!is_resource($process)) {
            $output[] = meel_t_or('upload.uploader.ffmpeg_run_failed', 'Gagal menjalankan FFmpeg.');
            return 127;
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $buffer = '';
        $startedAt = microtime(true);
        $lastTouch = 0.0;
        $exitCode = null;
        $timedOut = false;
        while (true) {
            $read = [$pipes[1], $pipes[2]];
            $write = null;
            $except = null;
            $ready = @stream_select($read, $write, $except, 1, 0);
            if ($ready > 0) {
                foreach ($read as $stream) {
                    $chunk = fread($stream, 8192);
                    if ($chunk === false || $chunk === '') {
                        continue;
                    }
                    $buffer .= str_replace("\r", "\n", $chunk);
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $line = trim(substr($buffer, 0, $pos));
                        $buffer = substr($buffer, $pos + 1);
                        if ($line !== '') {
                            $output[] = $line;
                            if (count($output) > 300) {
                                array_shift($output);
                            }
                        }
                    }
                }
            }
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = (int)$status['exitcode'];
                break;
            }
            if ((microtime(true) - $startedAt) > $timeoutSeconds) {
                $timedOut = true;
                @proc_terminate($process, 15);
                usleep(500000);
                $status = proc_get_status($process);
                if ($status['running']) {
                    @proc_terminate($process, 9);
                }
                break;
            }
            if ((microtime(true) - $lastTouch) >= 30) {
                $lastTouch = microtime(true);
                $this->touchAccounting();
            }
        }
        foreach ([1, 2] as $idx) {
            if (isset($pipes[$idx]) && is_resource($pipes[$idx])) {
                $rest = stream_get_contents($pipes[$idx]);
                if (is_string($rest) && $rest !== '') {
                    $buffer .= str_replace("\r", "\n", $rest);
                }
                fclose($pipes[$idx]);
            }
        }
        if ($buffer !== '') {
            $output[] = trim($buffer);
        }
        $closeCode = proc_close($process);
        if ($timedOut) {
            $output[] = 'FFmpeg melewati batas waktu ' . $timeoutSeconds . ' detik dan dihentikan.';
            return 124;
        }
        if ($exitCode === null || $exitCode < 0) {
            $exitCode = $closeCode;
        }
        return (int)$exitCode;
    }
    protected function generateSpriteAndVTT(string $video_path, string $target_folder): void
    {
        $sprite_file = $target_folder . 'thumb_sprite.webp';
        $data = $this->buildSpriteCommand($video_path, $sprite_file);
        if (!$data) {
            return;
        }
        $output = [];
        $code = $this->runFfmpegCommand($data['cmd'], $this->uploadHardTimeout(), $output);
        if ($code !== 0 || !is_file($sprite_file) || filesize($sprite_file) === 0) {
            error_log('[MEeL] ERROR: Sprite gagal. Output: ' . implode(' | ', array_slice($output, -10)));
            return;
        }
        $this->generateVTT(
            $target_folder . 'thumbnails.vtt',
            $data['total_frames'],
            $data['interval'],
            $data['duration'],
            $data['w'],
            $data['cols']
        );
    }
    private function verifyHlsArtifacts(
        string $hdd_target_folder,
        string $folder_name,
        string $thumb_dir,
        string $thumb_name
    ): bool {
        if (!meel_storage_ready()) {
            return false;
        }
        $playlist = $hdd_target_folder . $folder_name . '.m3u8';
        if (!is_file($playlist) || filesize($playlist) < 1) {
            return false;
        }
        $segments = glob($hdd_target_folder . $folder_name . '_*.ts') ?: [];
        if (empty($segments)) {
            return false;
        }
        foreach ($segments as $segment) {
            if (!is_file($segment) || filesize($segment) < 1) {
                return false;
            }
        }
        if ($thumb_name !== '' && !meel_is_default_thumbnail($thumb_name)) {
            $thumb = $thumb_dir . $thumb_name;
            if (!is_file($thumb) || filesize($thumb) < 1) {
                return false;
            }
        }
        return true;
    }
    private function checkRateLimit(string $table): array
    {
        require_once __DIR__ . '/System.php';
        $sys = new System($this->conn);
        return $sys->checkRateLimit($this->user_id, $table, $this->user_role);
    }
    private function validateVideoMagicBytes(string $filePath): bool
    {
        return meel_magic_extension_ok($filePath, 'mp4', 'video') === '';
    }
    private function validateVideoCodec(string $filePath): string
    {
        return meel_validate_video_codec($filePath, $this->ffprobe_bin, $this->getEnvPrefix());
    }
    private function validateAudioCodec(string $filePath): array
    {
        return meel_validate_audio_codec($filePath, $this->ffprobe_bin, $this->getEnvPrefix());
    }
    private function checkActiveUploadLimit(): bool
    {
        $lock_file = sys_get_temp_dir() . '/meel_upload_counter.lock';
        $counter_file = sys_get_temp_dir() . '/meel_upload_count.dat';
        $fp = fopen($lock_file, 'c');
        if (!$fp) return true;
        flock($fp, LOCK_EX);
        if (file_exists($counter_file) && (time() - filemtime($counter_file)) > 300) {
            $this->removeFile($counter_file);
        }
        $current = (int)(is_file($counter_file) ? file_get_contents($counter_file) : 0);
        if ($current >= 3) {
            flock($fp, LOCK_UN);
            fclose($fp);
            return false;
        }
        file_put_contents($counter_file, $current + 1);
        flock($fp, LOCK_UN);
        fclose($fp);
        register_shutdown_function(function () use ($lock_file, $counter_file) {
            $fp2 = fopen($lock_file, 'c');
            if ($fp2) {
                flock($fp2, LOCK_EX);
                $count = max(0, (int)(is_file($counter_file) ? file_get_contents($counter_file) : 0) - 1);
                file_put_contents($counter_file, $count);
                flock($fp2, LOCK_UN);
                fclose($fp2);
            }
        });
        return true;
    }
    private function getUniqueFilename(string $clean_name, string $ext, string $target_dir): string
    {
        $clean = meel_sanitize_clean_name($clean_name, 120);
        if ($clean === '') {
            $clean = 'file';
        }
        $reserved = meel_reserve_unique_filename($target_dir, $clean, $ext);
        if ($reserved === null) {
            throw new \RuntimeException(meel_t_or('upload.uploader.unique_filename_failed', 'Gagal membuat nama file unik. Cek izin folder penyimpanan.'));
        }
        return $reserved;
    }
    public function processMusic(
        array $post,
        array $files,
        string $base_dir,
        ?int $holdId = null,
        ?int $attemptId = null
    ): array {
        $this->setAttemptContext($holdId, $attemptId);
        GarbageCollector::run();
        if (($err = $this->assertMusicUploadAllowed($base_dir)) !== null) {
            return $err;
        }
        $title = trim($post['title'] ?? '');
        $artist = meel_music_artist($post['artist'] ?? null);
        $album = trim($post['album'] ?? 'Single');
        $description = trim($post['description'] ?? '');
        $max_size = ($this->user_role === 'admin') ? 200 * 1024 * 1024 : 50 * 1024 * 1024;
        $check = $this->validateMusicUpload($files, $max_size);
        if (isset($check['error'])) {
            return $check['error'];
        }
        $staged = $this->stageMusicFile($files, $check['clean_name'], $check['ext'], $base_dir, $max_size);
        if (isset($staged['error'])) {
            return $staged['error'];
        }
        $file_name = $staged['filename'];
        $target_file = $staged['path'];
        $duration = (int) ($staged['duration'] ?? 0);
        $this->trackCleanup([$target_file]);
        $this->touchAccounting('music_staged');
        $thumb_name = $this->buildMusicThumbnail($files, $file_name, $target_file, $base_dir);
        if ($thumb_name !== 'music_default.png') {
            $this->trackCleanup([$base_dir . "upload/thumbnail/" . $thumb_name]);
        }
        try {
            $file_name = $this->maybeTranscodeToOgg($post, $file_name, $target_file, $base_dir);
        } catch (\Throwable $e) {
            $this->removeFile($target_file);
            if ($thumb_name !== 'music_default.png') {
                $this->removeFile($base_dir . 'upload/thumbnail/' . $thumb_name);
            }
            error_log('[MEeL] Konversi upload musik gagal: ' . $e->getMessage());
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.opus_convert_failed', 'Gagal mengonversi audio ke Opus. Upload dibatalkan; silakan coba lagi.'), 'alert' => true];
        }
        $target_file = $base_dir . "upload/file/" . $file_name;
        $this->trackCleanup([$target_file]);
        if (!meel_storage_ready()) {
            $this->removeFile($target_file);
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.music_storage_unready', 'Storage musik tidak siap (HDD terlepas?). Upload dibatalkan.'), 'alert' => true];
        }
        if (!is_file($target_file) || filesize($target_file) < 1) {
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.music_final_missing', 'File musik final tidak ditemukan setelah upload.'), 'alert' => true];
        }
        if ($thumb_name !== 'music_default.png') {
            $thumb_path = $base_dir . "upload/thumbnail/" . $thumb_name;
            if (!is_file($thumb_path) || filesize($thumb_path) < 1) {
                $this->removeFile($target_file);
                return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.music_thumbnail_missing', 'Thumbnail musik tidak ditemukan setelah upload.'), 'alert' => true];
            }
        }
        $meta = generate_search_metadata($title, $artist, $album);
        $this->conn->begin_transaction();
        try {
            $ins = meel_insert_music_row(
                $this->conn,
                $this->user_id,
                $title,
                $artist,
                $album,
                $description,
                $meta,
                $file_name,
                $thumb_name,
                $duration > 0 ? $duration : null
            );
            if (!(($ins[0] ?? false))) {
                throw new \RuntimeException((string) ($ins[1] ?? meel_t_or('upload.uploader.insert_music_failed', 'Insert musik gagal.')));
            }
            $music_id = (int)$this->conn->insert_id;
            if ($this->coin_hold_id > 0) {
                $capture = MeelCoin::captureHoldInTransaction(
                    $this->conn,
                    $this->coin_hold_id,
                    $this->user_id,
                    'upload',
                    $this->upload_attempt_id > 0 ? $this->upload_attempt_id : null,
                    'music',
                    $music_id
                );
                if (!$capture['ok']) {
                    throw new \RuntimeException($capture['error']);
                }
            }
            $this->conn->commit();
        } catch (\Throwable $e) {
            $this->conn->rollback();
            $this->removeFile($target_file);
            if ($thumb_name !== 'music_default.png') {
                $this->removeFile($base_dir . "upload/thumbnail/" . $thumb_name);
            }
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.music_verify_failed', 'Upload musik gagal diverifikasi: {message}', ['message' => $e->getMessage()])];
        }
        try {
            if ($music_id > 0) {
                $this->processMusicLyrics($music_id, $post, $files);
            }
        } catch (\Throwable $e) {
            error_log('[MEeL] Lirik gagal disimpan setelah upload music #' . $music_id . ': ' . $e->getMessage());
        }
        return ['status' => 'success', 'id' => $music_id, 'filename' => $file_name];
    }
    private function assertMusicUploadAllowed(string $base_dir): ?array
    {
        $limit = $this->checkRateLimit('music');
        if (!$limit['allowed']) {
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.upload_limit_reached', 'Batas upload tercapai! Tunggu {minutes} menit lagi.', ['minutes' => $limit['minutes']]), 'alert' => true];
        }
        if (!$this->checkActiveUploadLimit()) {
            return ['status' => 'error', 'msg' => 'Terlalu banyak proses upload bersamaan. Coba lagi nanti.', 'alert' => true];
        }
        try {
            require_disk_space(500 * 1024 * 1024, $base_dir . 'upload/file/', 'storage musik HDD');
        } catch (\RuntimeException $e) {
            return ['status' => 'error', 'msg' => $e->getMessage(), 'alert' => true];
        }
        return null;
    }
    private function validateMusicUpload(array $files, int $max_size): array
    {
        if (empty($files['media']['name'])) {
            return ['error' => ['status' => 'no_file', 'msg' => meel_t_or('upload.uploader.audio_file_missing', 'File audio tidak ditemukan.')]];
        }
        $raw_filename = pathinfo($files['media']['name'], PATHINFO_FILENAME);
        $ext = strtolower(pathinfo($files['media']['name'], PATHINFO_EXTENSION));
        $clean_name = getRomajiName($raw_filename);
        $allowed_ext = ['mp3', 'opus', 'ogg', 'm4a', 'wav', 'flac'];
        if (!in_array($ext, $allowed_ext, true) || preg_match('/\.(php\d?|phtml|sh)(\.|$)/i', $files['media']['name']) || str_contains($files['media']['name'], "\0")) {
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.security_format_rejected', 'Security Error / Format ditolak!')]];
        }
        if ((int)($files['media']['size'] ?? 0) > $max_size) {
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.file_too_large', 'File terlalu besar!'), 'alert' => true]];
        }
        $magic_err = meel_magic_extension_ok($files['media']['tmp_name'], $ext, 'audio');
        if ($magic_err !== '') {
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.invalid_audio', 'File tidak valid sebagai audio.'), 'alert' => true]];
        }

        return ['ext' => $ext, 'clean_name' => $clean_name];
    }
    private function stageMusicFile(array $files, string $clean_name, string $ext, string $base_dir, int $max_size): array
    {
        $file_name = $this->getUniqueFilename($clean_name, $ext, $base_dir . "upload/file/");
        $target_file = $base_dir . "upload/file/" . $file_name;
        if (!move_uploaded_file($files['media']['tmp_name'], $target_file)) {
            @unlink($target_file);
            return ['error' => ['status' => 'upload_failed', 'msg' => meel_t_or('upload.uploader.move_upload_failed', 'Gagal memindahkan file upload ke server.')]];
        }
        if (filesize($target_file) > $max_size) {
            unlink($target_file);
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.file_too_large', 'File terlalu besar!'), 'alert' => true]];
        }
        $duration = $this->probeDuration($target_file);
        if ($duration <= 0) {
            unlink($target_file);
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.duration_verify_failed', 'Gagal memverifikasi durasi file. File mungkin korup atau tidak valid.'), 'alert' => true]];
        }
        $max_dur = ($this->user_role === 'admin') ? 3600 : 300;
        if ($duration > $max_dur) {
            unlink($target_file);
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.max_duration', 'Durasi maksimal {minutes} menit!', ['minutes' => (int) round($max_dur / 60)]), 'alert' => true]];
        }
        return ['filename' => $file_name, 'path' => $target_file, 'duration' => (int) round($duration)];
    }
    private function buildMusicThumbnail(array $files, string $file_name, string $target_file, string $base_dir): string
    {
        $thumb_name = "music_default.png";
        $thumb_base = getRomajiName(pathinfo($file_name, PATHINFO_FILENAME));
        $thumb_dir = $base_dir . "upload/thumbnail/";
        if (!empty($files['thumbnail']['name']) && !empty($files['thumbnail']['tmp_name']) && is_uploaded_file($files['thumbnail']['tmp_name']) && ($files['thumbnail']['error'] ?? -1) === UPLOAD_ERR_OK) {
            if (!meel_image_source_ok($files['thumbnail']['tmp_name'])) {
                error_log("[MEeL] Music upload: thumbnail user ditolak (format tidak didukung): " . ($files['thumbnail']['name'] ?? 'unknown'));
            } else {
                $thumb_candidate = $this->getUniqueFilename($thumb_base, "thumb.webp", $thumb_dir);
                $abs_out = $thumb_dir . $thumb_candidate;
                if (meel_convert_image_to_webp($files['thumbnail']['tmp_name'], $abs_out, 256, 256, false, $this->ffmpeg_bin, $this->getEnvPrefix())) {
                    $thumb_name = $thumb_candidate;
                } else {
                    $this->removeFile($abs_out);
                }
            }
        }
        if ($thumb_name === "music_default.png") {
            $thumb_candidate = $this->getUniqueFilename($thumb_base, "thumb.webp", $thumb_dir);
            $abs_out = $thumb_dir . $thumb_candidate;
            if (meel_ffmpeg_thumbnail_webp($this->ffmpeg_bin, $target_file, $abs_out, 256, '-an -vframes 1', $this->getEnvPrefix())) {
                $thumb_name = $thumb_candidate;
            } else {
                $this->removeFile($abs_out);
            }
        }

        return $thumb_name;
    }
    private function maybeTranscodeToOgg(array $post, string $file_name, string $target_file, string $base_dir): string
    {
        $skip_transcode = (isset($post['skip_transcode']) && $this->user_role === 'admin');
        if ($skip_transcode) {
            return $file_name;
        }
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if (in_array($ext, ['ogg', 'opus'], true) && $this->isVerifiedMusicOpus($target_file)) {
            return $file_name;
        }
        $opus_base = pathinfo($file_name, PATHINFO_FILENAME);
        $opus_file = $this->getUniqueFilename($opus_base, 'ogg', $base_dir . "upload/file/");
        $opus_path = $base_dir . "upload/file/" . $opus_file;
        $this->trackCleanup([$opus_path]);
        $this->touchAccounting('encoding_music');
        try {
            $output = [];
            $ret = $this->runFfmpegCommand([
                $this->ffmpeg_bin, '-nostdin', '-y', '-i', $target_file,
                '-map', '0:a:0', '-vn', '-sn', '-dn',
                '-c:a', 'libopus', '-vbr', 'on', '-compression_level', '10', $opus_path,
            ], min(7200, $this->uploadHardTimeout()), $output);
            clearstatcache(true, $opus_path);
            if ($ret !== 0 || !$this->isVerifiedMusicOpus($opus_path)) {
                error_log('[MEeL] Encode Opus gagal (' . $ret . '): ' . substr(implode("\n", $output), -1000));
                throw new \RuntimeException('Hasil konversi musik bukan Opus yang valid.');
            }
            $this->removeFile($target_file);
            return $opus_file;
        } catch (\Throwable $e) {
            $this->removeFile($opus_path);
            throw $e;
        }
    }
    private function isVerifiedMusicOpus(string $path): bool
    {
        if (!is_file($path) || filesize($path) < 47) {
            return false;
        }
        $head = meel_read_magic_bytes($path, 512);
        if (substr($head, 0, 5) !== "OggS\0") {
            return false;
        }
        $packetOffset = 27 + ord($head[26]);
        if (substr($head, $packetOffset, 8) !== 'OpusHead') {
            return false;
        }
        $output = [];
        $exit = $this->runFfmpegCommand([
            $this->ffprobe_bin, '-v', 'error', '-show_entries',
            'format=format_name:stream=codec_type,codec_name', '-of', 'json', $path,
        ], 30, $output);
        $probe = json_decode(implode("\n", $output), true);
        if ($exit !== 0 || ($probe['format']['format_name'] ?? '') !== 'ogg' || empty($probe['streams'])) {
            return false;
        }
        foreach ($probe['streams'] as $stream) {
            if (($stream['codec_type'] ?? '') !== 'audio' || ($stream['codec_name'] ?? '') !== 'opus') {
                return false;
            }
        }
        return true;
    }
    private function processMusicLyrics(int $music_id, array $post, array $files): void
    {
        $lyrics_lang = sanitize_subtitle_lang($post['lyrics_lang'] ?? 'id');
        if (
            !empty($files['lyrics']['tmp_name'])
            && is_uploaded_file($files['lyrics']['tmp_name'])
            && ($files['lyrics']['error'] ?? -1) === UPLOAD_ERR_OK
        ) {
            $ext = strtolower(pathinfo($files['lyrics']['name'] ?? '', PATHINFO_EXTENSION));
            if (in_array($ext, ['lrc', 'txt'], true) && validate_lyrics_file($files['lyrics']['tmp_name'])) {
                $content = (string)@file_get_contents($files['lyrics']['tmp_name']);
                if ($content !== '') {
                    save_music_lyrics($music_id, $lyrics_lang, $content);
                }
            }
        } elseif (!empty($post['lyrics_text'])) {
            $text = trim($post['lyrics_text']);
            if ($text !== '') {
                save_music_lyrics($music_id, $lyrics_lang, $text);
            }
        }
    }
    public function processVideo(
        array $post,
        array $files,
        ?int $holdId = null,
        ?int $attemptId = null
    ): array {
        $this->setAttemptContext($holdId, $attemptId);
        GarbageCollector::run();
        if (($err = $this->assertVideoUploadAllowed()) !== null) {
            return $err;
        }
        if (empty($files['video']['tmp_name']) || !is_uploaded_file($files['video']['tmp_name'])) {
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.no_video_file', 'Tidak ada file video yang diterima.'), 'alert' => true];
        }
        $video_name_orig = $files['video']['name'];
        $ext = strtolower(pathinfo($video_name_orig, PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm', 'mkv'], true)) {
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.video_format_unsupported', 'Format video tidak didukung! Gunakan MP4, WebM, atau MKV.'), 'alert' => true];
        }
        $temp_video = $files['video']['tmp_name'];
        $codec = $this->inspectVideoCodecs($temp_video);
        if ($codec['error'] !== '') {
            return ['status' => 'error', 'msg' => $codec['error'], 'alert' => true];
        }
        $clean_name = $this->buildVideoCleanName($video_name_orig);
        $work = $this->prepareVideoWorkFolder($clean_name);
        if (isset($work['error'])) {
            return $work['error'];
        }
        $folder_name = $work['folder_name'];
        $work_folder = $work['work_folder'];
        $hdd_video_dir = $this->base_dir . "video/";
        $hdd_thumb_dir = $this->base_dir . "thumbnail/";
        $this->trackCleanup([$work_folder]);
        $staged_video = $work_folder . $clean_name . "_staged." . $ext;
        if (!copy($temp_video, $staged_video)) {
            $this->removeDir($work_folder);
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.copy_staging_failed', 'Gagal menyalin file upload ke staging area.'), 'alert' => true];
        }
        $this->touchAccounting('video_copied');
        $thumb = $this->buildVideoThumbnail($files, $folder_name, $work_folder, $staged_video);
        $thumb_name = $thumb['thumb_name'];
        $sm_name = $thumb['sm_name'];
        $thumb_from_user = $thumb['from_user'];
        if ($thumb_name !== '' && ($thumb_from_user || !meel_is_default_thumbnail($thumb_name))) {
            $this->trackCleanup([$hdd_thumb_dir . $thumb_name]);
        }
        if ($sm_name !== '' && !meel_is_default_thumbnail($sm_name)) {
            $this->trackCleanup([$hdd_thumb_dir . $sm_name, $work_folder . $sm_name]);
        }
        $work_m3u8 = $work_folder . $folder_name . ".m3u8";
        $db_filename = "video/" . $folder_name . "/" . $folder_name . ".m3u8";
        $hdd_target_folder = $hdd_video_dir . $folder_name . "/";
        $this->trackCleanup([$hdd_target_folder]);
        $this->touchAccounting('video_transcoding');
        $transcode = $this->runVideoHlsTranscode(
            $staged_video,
            $work_folder,
            $folder_name,
            $work_m3u8,
            $codec['has_audio'],
            $codec['needs_audio_transcode'],
            $codec['needs_video_reencode']
        );
        $result = $transcode['result'];
        $needs_repair = false;
        $repair_note = null;
        if (
            $result === 0
            && !$this->hlsSegmentsAreSelfContained($work_folder, $folder_name, $this->getEnvPrefix())
        ) {
            $needs_repair = true;
            $repair_note = meel_t_or('upload.uploader.hls_repair_note', 'Segmen HLS tidak dapat di-decode mandiri (tidak self-contained); perlu perbaikan manual.');
            error_log("[MEeL] Segmen HLS tidak self-contained untuk {$folder_name}; ditandai needs_repair untuk perbaikan manual.");
        }

        if ($result === 0) {
            $this->generateSpriteAndVTT($staged_video, $work_folder);
        }
        $this->stageVideoSubtitle($files, $post, $work_folder, $folder_name, $result);
        $this->removeFile($staged_video);
        if ($result !== 0) {
            $this->removeDir($work_folder);
            if ($thumb_name !== '' && !meel_is_default_thumbnail($thumb_name)) {
                $this->removeFile($hdd_thumb_dir . $thumb_name);
            }
            if ($sm_name !== '' && !meel_is_default_thumbnail($sm_name)) {
                $this->removeFile($hdd_thumb_dir . $sm_name);
            }
            return ['status' => 'error', 'msg' => 'FFmpeg Error: ' . implode("\n", $transcode['output'])];
        }
        $this->touchAccounting('video_moving');
        if (!meel_storage_ready()) {
            $this->removeDir($work_folder);
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.video_storage_unready', 'Storage video tidak siap (HDD terlepas?). Upload dibatalkan.'), 'alert' => true];
        }
        if (!$this->moveVideoFilesToHdd($work_folder, $hdd_target_folder, $hdd_thumb_dir, $thumb_name, $sm_name, $thumb_from_user)) {
            $this->removeDir($hdd_target_folder);
            if ($thumb_name !== '' && !meel_is_default_thumbnail($thumb_name)) {
                $this->removeFile($hdd_thumb_dir . $thumb_name);
            }
            if ($sm_name !== '' && !meel_is_default_thumbnail($sm_name)) {
                $this->removeFile($hdd_thumb_dir . $sm_name);
            }
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.move_storage_failed', 'Gagal memindahkan file ke storage. Cek permission HDD.'), 'alert' => true];
        }
        if (!$this->verifyHlsArtifacts($hdd_target_folder, $folder_name, $hdd_thumb_dir, $thumb_name)) {
            $this->removeDir($hdd_target_folder);
            if ($thumb_name !== '' && !meel_is_default_thumbnail($thumb_name)) {
                $this->removeFile($hdd_thumb_dir . $thumb_name);
            }
            if ($sm_name !== '' && !meel_is_default_thumbnail($sm_name)) {
                $this->removeFile($hdd_thumb_dir . $sm_name);
            }
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.hls_verify_failed', 'Verifikasi file HLS gagal setelah pemindahan ke storage. Upload dibatalkan.'), 'alert' => true];
        }
        $title = trim($post['title'] ?? 'Untitled Video');
        $description = trim($post['description'] ?? '');
        $db_result = $this->insertVideoRecord(
            $title,
            $description,
            $db_filename,
            $thumb_name,
            'ok',
            $repair_note
        );
        if ($db_result['status'] !== 'success') {
            $this->removeDir($hdd_target_folder);
            if ($thumb_name !== '' && !meel_is_default_thumbnail($thumb_name)) {
                $this->removeFile($hdd_thumb_dir . $thumb_name);
            }
            if ($sm_name !== '' && !meel_is_default_thumbnail($sm_name)) {
                $this->removeFile($hdd_thumb_dir . $sm_name);
            }
            return $db_result;
        }
        $response = ['status' => 'success', 'id' => (int)($db_result['id'] ?? 0)];
        if ($needs_repair) {
            $response['warning'] = $repair_note;
        }
        return $response;
    }
    private function assertVideoUploadAllowed(): ?array
    {
        $limit = $this->checkRateLimit('video');
        if (!$limit['allowed']) {
            return ['status' => 'error', 'msg' => meel_t_or('upload.uploader.upload_limit_reached', 'Batas upload tercapai! Tunggu {minutes} menit lagi.', ['minutes' => $limit['minutes']]), 'alert' => true];
        }
        if (!$this->checkActiveUploadLimit()) {
            return ['status' => 'error', 'msg' => 'Terlalu banyak proses upload bersamaan. Coba lagi nanti.', 'alert' => true];
        }
        try {
            require_disk_space(1024 * 1024 * 1024, $this->base_dir . 'video/', 'storage video HDD');
            $shm_path = '/dev/shm';
            if (is_dir($shm_path) && is_writable($shm_path)) {
                require_disk_space(512 * 1024 * 1024, $shm_path, 'RAM disk (/dev/shm)');
            }
        } catch (\RuntimeException $e) {
            return ['status' => 'error', 'msg' => $e->getMessage(), 'alert' => true];
        }
        return null;
    }
    private function inspectVideoCodecs(string $temp_video): array
    {
        if (!$this->validateVideoMagicBytes($temp_video)) {
            return ['error' => meel_t_or('upload.helper.invalid_video_magic', 'File tidak valid sebagai video (magic bytes mismatch).')];
        }
        $codec_error = $this->validateVideoCodec($temp_video);
        if ($codec_error !== '') {
            return ['error' => $codec_error];
        }
        $audio_result = $this->validateAudioCodec($temp_video);
        if ($audio_result['error'] !== '') {
            return ['error' => $audio_result['error']];
        }
        return [
            'error' => '',
            'has_audio' => $audio_result['has_audio'],
            'needs_audio_transcode' => $audio_result['needs_audio_transcode'],
            'needs_video_reencode' => meel_video_needs_reencode($temp_video, $this->ffprobe_bin, $this->getEnvPrefix()),
        ];
    }
    private function buildVideoCleanName(string $video_name_orig): string
    {
        $raw_clean_name = pathinfo($video_name_orig, PATHINFO_FILENAME);
        $clean_name = getRomajiName($raw_clean_name);
        $clean_name = substr($clean_name, 0, 60);
        $clean_name = trim($clean_name, '-');
        if ($clean_name === '') {
            $clean_name = 'video-' . time();
        }

        return $clean_name;
    }
    private function prepareVideoWorkFolder(string $clean_name): array
    {
        $lock_file = sys_get_temp_dir() . '/meel_upload_video.lock';
        $lock_fp = fopen($lock_file, 'c');
        if (!$lock_fp) {
            return ['error' => ['status' => 'error', 'msg' => meel_t_or('upload.uploader.lock_init_failed', 'Gagal menginisialisasi lock file.'), 'alert' => true]];
        }
        flock($lock_fp, LOCK_EX);
        try {
            $folder_name = meel_allocate_unique_dir($this->base_dir . "video/", $clean_name);
            $shm_path = '/dev/shm';
            $use_shm = false;
            if (is_dir($shm_path) && is_writable($shm_path)) {
                $free = disk_free_space($shm_path);
                if ($free !== false && $free >= 512 * 1024 * 1024) {
                    $use_shm = true;
                }
            }
            $meel_base = $use_shm ? ($shm_path . '/meel/upload') : (dirname(__DIR__, 2) . '/temp');
            if (!is_dir($meel_base)) {
                $this->ensureDir($meel_base);
            }
            $work_folder = $meel_base . '/' . $folder_name . '/';
            $this->ensureDir($work_folder);
        } finally {
            flock($lock_fp, LOCK_UN);
            fclose($lock_fp);
        }
        return ['folder_name' => $folder_name, 'work_folder' => $work_folder];
    }

    private function buildVideoThumbnail(array $files, string $folder_name, string $work_folder, string $staged_video): array
    {
        $thumb_dir = $this->base_dir . "thumbnail/";
        $thumb_name = "";
        $thumb_from_user = false;
        $sm_name = $folder_name . "_thumb_sm.webp";
        $sm_done = false;
        if (
            !empty($files['thumbnail']['tmp_name']) && is_uploaded_file($files['thumbnail']['tmp_name'])
            && $files['thumbnail']['error'] === UPLOAD_ERR_OK
        ) {
            if (!meel_image_source_ok($files['thumbnail']['tmp_name'])) {
                error_log("[MEeL] Video upload: thumbnail ditolak (format tidak didukung): " . ($files['thumbnail']['name'] ?? 'unknown'));
            } else {
                $t_name = $folder_name . "_thumb.webp";
                $t_dst = $thumb_dir . $t_name;
                if (meel_convert_image_to_webp($files['thumbnail']['tmp_name'], $t_dst, 1280, 1280, false, $this->ffmpeg_bin, $this->getEnvPrefix())) {
                    $thumb_name = $t_name;
                    $thumb_from_user = true;
                } else {
                    $this->removeFile($t_dst);
                }
                if ($thumb_from_user) {
                    $sm_done = meel_ffmpeg_thumbnail_webp(
                        $this->ffmpeg_bin,
                        $t_dst,
                        $thumb_dir . $sm_name,
                        256,
                        '',
                        $this->getEnvPrefix()
                    );
                    if (!$sm_done || !meel_is_valid_webp($thumb_dir . $sm_name)) {
                        $this->removeFile($thumb_dir . $sm_name);
                        $sm_done = false;
                    }
                }
            }
        }
        if (!$thumb_from_user) {
            $thumb_name = $folder_name . "_thumb.webp";
            $work_thumb = $work_folder . $thumb_name;
            $thumb_generated = meel_ffmpeg_thumbnail_webp($this->ffmpeg_bin, $staged_video, $work_thumb, 1280, '-ss 00:00:05 -vframes 1', $this->getEnvPrefix());
            if (!$thumb_generated || !meel_is_valid_webp($work_thumb)) {
                $this->removeFile($work_thumb);
                $thumb_generated = meel_ffmpeg_thumbnail_webp($this->ffmpeg_bin, $staged_video, $work_thumb, 1280, '-ss 00:00:01 -vframes 1', $this->getEnvPrefix());
            }
            if (!$thumb_generated || !meel_is_valid_webp($work_thumb)) {
                $this->removeFile($work_thumb);
                $thumb_generated = meel_ffmpeg_thumbnail_webp($this->ffmpeg_bin, $staged_video, $work_thumb, 1280, '-ss 00:00:00 -vframes 1', $this->getEnvPrefix());
            }
            if (!$thumb_generated || !meel_is_valid_webp($work_thumb)) {
                $this->removeFile($work_thumb);
                $thumb_name = meel_resolve_fallback_thumbnail();
            } else {
                $sm_done = meel_ffmpeg_thumbnail_webp(
                    $this->ffmpeg_bin,
                    $work_thumb,
                    $work_folder . $sm_name,
                    256,
                    '',
                    $this->getEnvPrefix()
                );
                if (!$sm_done || !meel_is_valid_webp($work_folder . $sm_name)) {
                    $this->removeFile($work_folder . $sm_name);
                    $sm_done = false;
                }
            }
        }
        if (!$sm_done && !$thumb_from_user) {
            $this->removeFile($work_folder . $sm_name);
        }
        return [
            'thumb_name' => $thumb_name,
            'sm_name' => $sm_name,
            'from_user' => $thumb_from_user,
        ];
    }
    private function runVideoHlsTranscode(
        string $staged_video,
        string $work_folder,
        string $folder_name,
        string $work_m3u8,
        bool $has_audio,
        bool $needs_audio_transcode,
        bool $force_video_reencode = false
    ): array {
        $args = [$this->ffmpeg_bin, '-i', $staged_video, '-map', '0:v:0'];
        if ($has_audio) {
            $args[] = '-map';
            $args[] = '0:a:0';
        }
        if ($force_video_reencode) {
            $args[0] = $this->videoEncoderFfmpegBin();
            array_push(
                $args,
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22',
                '-pix_fmt', 'yuv420p', '-g', '48', '-keyint_min', '48',
                '-sc_threshold', '0', '-flags', '+cgop',
                '-hls_flags', 'independent_segments'
            );
        } else {
            array_push($args, '-c:v', 'copy');
        }
        if ($needs_audio_transcode) {
            array_push($args, '-c:a', 'aac', '-b:a', '128k');
        } else {
            array_push($args, '-c:a', 'copy');
        }
        array_push(
            $args,
            '-sn',
            '-start_number', '0',
            '-hls_time', '10',
            '-hls_list_size', '0',
            '-hls_segment_filename', $work_folder . $folder_name . '_%03d.ts',
            '-f', 'hls',
            $work_m3u8
        );

        $output = [];
        $result = $this->runFfmpegCommand($args, $this->uploadHardTimeout(), $output);
        return ['result' => $result, 'output' => $output];
    }
    private function stageVideoSubtitle(array $files, array $post, string $work_folder, string $folder_name, int $result): void
    {
        if (
            $result !== 0
            || empty($files['subtitle']['tmp_name'])
            || !is_uploaded_file($files['subtitle']['tmp_name'])
            || $files['subtitle']['error'] !== UPLOAD_ERR_OK
        ) {
            return;
        }
        $sub_ext = strtolower(pathinfo($files['subtitle']['name'] ?? '', PATHINFO_EXTENSION));
        $sub_lang = sanitize_subtitle_lang($post['subtitle_lang'] ?? 'id');
        $sub_allowed = ['vtt', 'srt'];
        if (in_array($sub_ext, $sub_allowed, true) && validate_subtitle_file($files['subtitle']['tmp_name'])) {
            $sub_content = (string) file_get_contents($files['subtitle']['tmp_name']);
            if ($sub_content !== '') {
                if ($sub_ext === 'srt') {
                    $sub_content = convert_srt_to_vtt($sub_content);
                }
                $sub_content = strip_utf8_bom($sub_content);
                $sub_target = $work_folder . $folder_name . '.' . $sub_lang . '.vtt';
                if (file_put_contents($sub_target, $sub_content, LOCK_EX) === false) {
                    error_log("[MEeL] Gagal menulis subtitle ke work_folder: " . $sub_target);
                }
            }
        } else {
            error_log("[MEeL] Subtitle ditolak (format/validasi): " . ($files['subtitle']['name'] ?? 'unknown'));
        }
    }
    private function moveVideoFilesToHdd(
        string $work_folder,
        string $hdd_target_folder,
        string $hdd_thumb_dir,
        string $thumb_name,
        string $sm_name,
        bool $thumb_from_user
    ): bool {
        $lock_move = fopen(sys_get_temp_dir() . '/meel_move_hdd.lock', 'c');
        $move_locked = $lock_move && flock($lock_move, LOCK_EX);
        if (!is_dir($hdd_target_folder)) {
            mkdir($hdd_target_folder, 0755, true);
        }

        $move_failed = false;
        $work_files = glob($work_folder . "*") ?: [];
        if (empty($work_files)) {
            $move_failed = true;
        }
        foreach ($work_files as $work_file) {
            $filename = basename($work_file);
            $is_thumb_file = $thumb_name !== '' && $filename === $thumb_name;
            $is_sm_file = $sm_name !== '' && $filename === $sm_name;
            if (!$thumb_from_user && ($is_thumb_file || $is_sm_file)) {
                if (!rename($work_file, $hdd_thumb_dir . $filename)) {
                    $move_failed = true;
                    break;
                }
                continue;
            }
            if (!rename($work_file, $hdd_target_folder . $filename)) {
                $move_failed = true;
                break;
            }
        }
        if ($move_locked) {
            flock($lock_move, LOCK_UN);
            fclose($lock_move);
        }
        $this->removeDir($work_folder);
        return !$move_failed;
    }
    private function insertVideoRecord(
        string $title,
        string $description,
        string $db_filename,
        string $thumb_name,
        string $encode_status = 'ok',
        ?string $repair_note = null
    ): array {
        $meta = generate_search_metadata($title);
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO video (title, description, filename, thumbnail, search_metadata, user_id, upload_date, encode_status, repair_note)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)"
            );
            if (!$stmt) {
                throw new \RuntimeException('Prepare gagal: ' . $this->conn->error);
            }
            $stmt->bind_param(
                "sssssiss",
                $title, $description, $db_filename, $thumb_name, $meta, $this->user_id, $encode_status, $repair_note
            );

            if (!$stmt->execute()) {
                throw new \RuntimeException('Execute gagal: ' . $stmt->error);
            }
            $videoId = (int)$this->conn->insert_id;
            $stmt->close();
            if ($this->coin_hold_id > 0) {
                $capture = MeelCoin::captureHoldInTransaction(
                    $this->conn,
                    $this->coin_hold_id,
                    $this->user_id,
                    'upload',
                    $this->upload_attempt_id > 0 ? $this->upload_attempt_id : null,
                    'video',
                    $videoId
                );
                if (!$capture['ok']) {
                    throw new \RuntimeException($capture['error']);
                }
            }
            $this->conn->commit();
            if (function_exists('meel_invalidate_media_stats_cache')) {
                meel_invalidate_media_stats_cache('video');
            }
            return ['status' => 'success', 'id' => $videoId];
        } catch (\Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'msg' => 'Database error! [' . $e->getMessage() . '] | title_len=' . strlen($title) . ' meta_len=' . strlen($meta) . ' filename=' . $db_filename];
        }
    }
}
/* reference build: MEeL-C6H9N3O3 [b178bfe8f6240912] */
