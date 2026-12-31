<?php

trait DownloadPipelineHelpersTrait
{
    private function readDownloadInfoJson(array $ctx): ?array
    {
        $stem = $ctx['download_stem'] ?? $ctx['temp_id'] ?? null;
        if ($stem === null || $stem === '') {
            return null;
        }
        $dir = $ctx['staging_dir'] ?? $ctx['shm_temp'] ?? null;
        if ($dir === null || $dir === '') {
            return null;
        }
        $files = glob(rtrim((string) $dir, '/') . '/' . $stem . '.info.json') ?: [];
        if (empty($files)) {
            return null;
        }
        $raw = @file_get_contents($files[0], false, null, 0, self::METADATA_CACHE_MAX_BYTES * 4);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) && $data !== [] ? $data : null;
    }

    private function promoteStagedArtifacts(array $ctx, array $track): string
    {
        $dir = rtrim((string) $ctx['staging_dir'], '/');
        $stem = (string) ($ctx['download_stem'] ?? '');
        $basename = getRomajiName((string) $track['title']);
        if ($basename === '') {
            $basename = 'video';
        }
        if ($stem === '' || $stem === $basename) {
            return $basename;
        }
        if (file_exists($dir . '/' . $basename . '.mp4')) {
            $basename .= '-' . substr(md5(uniqid('', true)), -4);
        }
        foreach (glob($dir . '/' . $stem . '.*') ?: [] as $file) {
            $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));
            if ($ext === 'json') {
                @unlink($file);
                continue;
            }
            if (!@rename($file, $dir . '/' . $basename . '.' . $ext)) {
                @unlink($file);
            }
        }
        return $basename;
    }

    private function reportDownloadProgress(string $line): void
    {
        if (preg_match('/\[download\]\s+(\d+(?:\.\d+)?)%\s+of\s+([\d.]+\s*\S+)\s+at\s+([\d.]+\s*\S+\/s)(?:\s+ETA\s+([\d:]+))?(?:\s+\(frag\s+(\d+)\/(\d+)\))?/', $line, $m)) {
            $pct = min(100, (float) $m[1]);
            $this->emit('download_progress', [
                'pct' => (int) round($pct),
                'eta' => isset($m[4]) ? 'ETA ' . $m[4] : '',
                'speed' => $m[3] ?? '',
                'size' => $m[2] ?? '',
                'frag' => (isset($m[5], $m[6]) && $m[6]) ? $m[5] . ' / ' . $m[6] : '',
            ]);
            return;
        }
        if (preg_match('/\[download\]\s+(\d+(?:\.\d+)?)%/', $line, $m)) {
            $pct = min(100, (float) $m[1]);
            $this->emit('download_progress', ['pct' => (int) round($pct)]);
        }
    }

    private function cleanStagedArtifacts(array $ctx): void
    {
        if ($ctx['type'] === 'music' && !empty($ctx['temp_id'])) {
            foreach (glob($ctx['shm_temp'] . "/" . $ctx['temp_id'] . ".*") ?: [] as $f) {
                $this->removeFile($f);
            }
            return;
        }
        if ($ctx['type'] === 'video' && !empty($ctx['basename'])) {
            foreach (glob($ctx['staging_dir'] . $ctx['basename'] . ".*") ?: [] as $f) {
                $this->removeFile($f);
            }
        }
    }

    private function describeDownloadFailure(string $error_log, bool $frag_retry_abort): string
    {
        if ($frag_retry_abort) {
            return meel_t_or('upload.download.fragment_retry_timeout', 'Timeout: yt-dlp gagal mengunduh fragment berulang kali (retry 1/10, 2/10, dst). Proses dihentikan otomatis. Coba lagi nanti atau gunakan URL lain.');
        }
        $lines = array_filter(explode("\n", $error_log), fn($l) => $l !== '');
        $lines = array_slice($lines, -10);
        $detail = trim(implode("\n", $lines));
        return $detail !== ''
            ? meel_t_or('upload.download.failed_detail', "Download gagal:\n{detail}", ['detail' => $detail])
            : meel_t_or('upload.download.failed_no_detail', 'Download gagal tanpa detail error.');
    }

    private function findDownloadedThumbnail(string $shm_temp, string $basename): ?string
    {
        foreach (glob("$shm_temp/{$basename}.*") as $f) {
            $ext = pathinfo($f, PATHINFO_EXTENSION);
            if (in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                return $f;
            }
        }
        return null;
    }

    private function prepareWorkFolder(string $basename): array
    {
        $flock_path = sys_get_temp_dir() . '/meel_transcode_folder.lock';
        $lock_fp = fopen($flock_path, 'c');
        $locked = $lock_fp !== false && flock($lock_fp, LOCK_EX);
        $folder_name = meel_allocate_unique_dir(MEEL_HDD_VIDEO_DIR, $basename);
        $db_filename = "video/{$folder_name}/{$folder_name}.m3u8";
        $shm_temp = $this->getShmTempPath();
        $work_folder = "$shm_temp/{$folder_name}/";
        if (!is_dir($work_folder)) {
            $this->ensureDir($work_folder);
        }
        if ($locked) {
            flock($lock_fp, LOCK_UN);
            fclose($lock_fp);
        }
        return [
            'folder_name' => $folder_name,
            'db_filename' => $db_filename,
            'work_folder' => $work_folder,
        ];
    }

    /**
     * @param string[] $paths
     * @return string[]
     */
    private function safeCleanupPaths(array $paths): array
    {
        $safe = [];
        foreach ($paths as $path) {
            if (!is_string($path) || trim($path) === '') {
                continue;
            }
            if (is_dir($path)) {
                continue;
            }
            $safe[] = $path;
        }
        return $safe;
    }

    private function prepareSpriteFolder(): array
    {
        $shm_base = (is_writable('/dev/shm') ? '/dev/shm' : sys_get_temp_dir());
        $ram_folder = $shm_base . '/meel_sprite_' . uniqid() . '/';
        if (!is_dir($ram_folder)) {
            $this->ensureDir($ram_folder, 0777);
        }
        return [
            'folder' => $ram_folder,
            'sprite' => $ram_folder . 'thumb_sprite.webp',
            'vtt' => $ram_folder . 'thumbnails.vtt',
        ];
    }

    private function hlsJobEnv(): array
    {
        $lib_path = '/usr/lib/x86_64-linux-gnu:/usr/local/lib';
        return [
            'LD_LIBRARY_PATH' => $lib_path,
            'PATH' => '/usr/local/bin:/usr/bin:/bin',
            'LC_ALL' => 'en_US.UTF-8',
        ];
    }

    private function buildParallelJobs(
        string $folder_name,
        int $queue_id,
        string $work_folder,
        string $staging_mp4,
        string $work_m3u8,
        ?array $sprite_data
    ): array {
        $hls_env = $this->hlsJobEnv();
        $hls_cmd = $this->buildHlsCommand($folder_name, $work_folder, $staging_mp4, $work_m3u8);
        $jobs = [
            'hls' => [
                'cmd' => $hls_cmd,
                'env' => $hls_env,
                'label' => 'ffmpeg HLS (' . $folder_name . ')',
                'task_type' => 'transcode_dl',
                'queue_id' => $queue_id,
                'pid_file' => true,
                'required' => true,
                'progress' => true,
                'max_pct' => 99,
            ],
        ];
        if ($sprite_data) {
            $jobs['sprite'] = [
                'cmd' => $sprite_data['cmd'],
                'env' => $sprite_data['env'],
                'label' => 'ffmpeg sprite (' . $folder_name . ')',
                'task_type' => '',
                'queue_id' => 0,
                'pid_file' => false,
                'required' => false,
                'progress' => false,
                'max_pct' => 99,
            ];
        }
        return $jobs;
    }

    private function collectSpriteArtifacts(?array $sprite_data, string $sprite_file, string $vtt_file, string $work_folder): void
    {
        if ($sprite_data && file_exists($sprite_file) && filesize($sprite_file) > 0) {
            $this->generateVTT(
                $vtt_file,
                $sprite_data['total_frames'],
                $sprite_data['interval'],
                $sprite_data['duration'],
                $sprite_data['w'],
                $sprite_data['cols']
            );
        } else {
            error_log("[MEeL] WARN: sprite webp tidak terbentuk — skip VTT generation");
        }
        if (file_exists($sprite_file)) {
            if (!$this->moveFile($sprite_file, $work_folder . 'thumb_sprite.webp')) {
                error_log("[MEeL] WARN: Gagal move thumb_sprite.webp dari RAM ke: $work_folder");
            }
        }
        if (file_exists($vtt_file)) {
            if (!$this->moveFile($vtt_file, $work_folder . 'thumbnails.vtt')) {
                error_log("[MEeL] WARN: Gagal move thumbnails.vtt dari RAM ke: $work_folder");
            }
        }
    }

    private function closePipes(array $s): void
    {
        if (!isset($s['pipes']) || !is_array($s['pipes'])) {
            return;
        }
        foreach ($s['pipes'] as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
    }

    private function rollbackFinalizeVideo(
        string $hdd_target_folder,
        string $db_thumb,
        bool $thumb_generated
    ): void {
        if (is_dir($hdd_target_folder)) {
            $this->removeDir($hdd_target_folder);
        }
        if ($thumb_generated && $db_thumb !== '' && !meel_is_default_thumbnail($db_thumb)) {
            $this->removeFile(MEEL_HDD_THUMB_DIR . $db_thumb);
        }
    }
}

/* reference build: MEeL-C8H11NO2 [split-download-2.7.4] */
