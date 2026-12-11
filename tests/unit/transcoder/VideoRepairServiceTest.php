<?php
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class VideoRepairServiceTest extends TestCase
{
    private string $dir;
    private $db;
    private $service;
    private array $commands = [];
    private array $failEngines = [];

    protected function setUp(): void
    {
        $file = MEEL_ROOT . '/modules/transcoder/VideoRepairService.php';
        $this->assertFileExists($file, 'Manual repair service must exist.');
        require_once $file;
        $this->dir = MEEL_ROOT . '/temp/video-repair-test-' . bin2hex(random_bytes(5));
        mkdir($this->dir . '/videos/movie', 0755, true);
        file_put_contents($this->dir . '/videos/movie/movie.m3u8', "#EXTM3U\n#EXTINF:1,\nsecond.ts\n#EXTINF:1,\nfirst.ts\n#EXT-X-ENDLIST\n");
        file_put_contents($this->dir . '/videos/movie/first.ts', 'first');
        file_put_contents($this->dir . '/videos/movie/second.ts', 'second');
        file_put_contents($this->dir . '/videos/movie/subtitle.vtt', 'WEBVTT');
        file_put_contents($this->dir . '/videos/movie/thumb_sprite.webp', 'sprite');
        file_put_contents($this->dir . '/videos/movie/thumbnails.vtt', 'WEBVTT thumbnails');
        $this->db = new RepairMemoryDb();
        $runner = function (array $args, string $log): int {
            $this->commands[] = $args;
            $engine = in_array('hevc_vaapi', $args, true) ? 'vaapi' : (in_array('hevc_qsv', $args, true) ? 'qsv' : 'cpu');
            if (in_array($engine, $this->failEngines, true)) {
                return 1;
            }
            $playlist = end($args);
            $index = array_search('-hls_segment_filename', $args, true);
            if ($index !== false) {
                $segment = sprintf($args[$index + 1], 0);
                file_put_contents($segment, 'hevc encoded');
                file_put_contents($playlist, "#EXTM3U\n#EXTINF:2,\n" . basename($segment) . "\n#EXT-X-ENDLIST\n");
            } else {
                file_put_contents($playlist, 'joined source');
            }
            return 0;
        };
        $this->service = new class($this->db, $runner, $this->dir) extends VideoRepairService {
            private string $root;
            public bool $valid = true;
            public bool $validateReal = false;
            public bool $qsvSuccess = false;
            public array $qsvInputs = [];
            public function __construct($db, $runner, string $root) {
                $this->root = $root;
                parent::__construct($db, $runner);
            }
            protected function videoRoot(): string { return $this->root . '/videos'; }
            protected function workRoot(): string { return $this->root . '/jobs'; }
            protected function backupRoot(): string { return $this->root . '/backups'; }
            protected function runEncGpuQsv(string $input, callable $run): string {
                $this->qsvInputs[] = $input;
                if ($this->qsvSuccess) {
                    $output = dirname($input) . '/source_gpu-qsv.mp4';
                    file_put_contents($output, 'qsv output');
                    return $output;
                }
                return '';
            }
            protected function validateRepairOutput(string $folder, string $prefix): bool {
                return $this->validateReal ? parent::validateRepairOutput($folder, $prefix) : $this->valid;
            }
            public function validateOutput(string $folder, string $prefix): bool {
                return parent::validateRepairOutput($folder, $prefix);
            }
        };
    }

    protected function tearDown(): void
    {
        if (!isset($this->dir)) { return; }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    public function testScheduleDeduplicatesAndKeepsVideoHidden(): void
    {
        $first = $this->service->schedule(['video_id' => 7, 'created_by' => 1]);
        $second = $this->service->schedule(['video_id' => 7, 'engine_requested' => 'cpu']);
        $this->assertSame($first['job_id'], $second['job_id']);
        $this->assertCount(1, $this->db->jobs);
        $this->assertSame('gpu', $this->db->jobs[1]['engine_requested']);
        $this->assertSame('repairing', $this->db->video['encode_status']);
        $this->assertSame(1, $this->service->status(7)['id']);
    }

    public function testGpuFailureFallsBackThroughVaapiToHevcCpuAndPreservesAssets(): void
    {
        $this->failEngines = ['vaapi'];
        $job = $this->service->schedule(['video_id' => 7]);
        $this->assertTrue($this->service->run($job['job_id']));
        $this->assertCount(1, $this->service->qsvInputs);
        $this->assertSame('completed', $this->db->jobs[1]['status']);
        $this->assertSame('cpu', $this->db->jobs[1]['engine_used']);
        $this->assertSame('repairing', $this->db->video['encode_status']);
        $this->assertSame('encoded_pending_verification', $this->db->video['repair_note']);
        $this->assertSame('thumbnail/existing.jpg', $this->db->video['thumbnail']);
        $this->assertSame('WEBVTT', file_get_contents($this->dir . '/videos/movie/subtitle.vtt'));
        $this->assertSame('sprite', file_get_contents($this->dir . '/videos/movie/thumb_sprite.webp'));
        $this->assertSame('WEBVTT thumbnails', file_get_contents($this->dir . '/videos/movie/thumbnails.vtt'));
        $this->assertStringContainsString('_repair_', file_get_contents($this->dir . '/videos/movie/movie.m3u8'));
        $this->assertCount(1, glob($this->dir . '/backups/*/first.ts'));
        $concat = file_get_contents($this->dir . '/jobs/job-1/concat.txt');
        $this->assertLessThan(strpos($concat, 'first.ts'), strpos($concat, 'second.ts'));
        $cpu = $this->commands[count($this->commands) - 1];
        $this->assertContains('libx265', $cpu);
        foreach (['-g' => '48', '-keyint_min' => '48', '-sc_threshold' => '0', '-flags' => '+cgop', '-hls_time' => '10'] as $flag => $value) {
            $this->assertSame($value, $cpu[array_search($flag, $cpu, true) + 1]);
        }
    }

    public function testCpuSelectionDoesNotTryGpuAndUsesUploadedSource(): void
    {
        $source = $this->dir . '/uploaded movie.mp4';
        file_put_contents($source, 'upload');
        $job = $this->service->schedule(['video_id' => 7, 'engine_requested' => 'cpu', 'source_upload' => $source]);
        $this->assertTrue($this->service->run($job['job_id']));
        $this->assertSame([], $this->service->qsvInputs);
        $this->assertCount(1, $this->commands);
        $this->assertContains($source, $this->commands[0]);
        $this->assertSame('upload', file_get_contents($source));
    }

    public function testValidationFailureNeverSwapsOriginal(): void
    {
        $this->service->valid = false;
        $job = $this->service->schedule(['video_id' => 7, 'engine_requested' => 'cpu']);
        $this->assertFalse($this->service->run($job['job_id']));
        $this->assertSame('failed', $this->db->video['encode_status']);
        $this->assertSame('failed', $this->db->jobs[1]['status']);
        $this->assertFileExists($this->dir . '/videos/movie/first.ts');
        $this->assertStringNotContainsString('_repair_', file_get_contents($this->dir . '/videos/movie/movie.m3u8'));
    }

    public function testDatabaseFailureAfterSwapRollsBackOriginal(): void
    {
        $job = $this->service->schedule(['video_id' => 7, 'engine_requested' => 'cpu']);
        $this->db->failCompletion = true;
        $this->assertFalse($this->service->run($job['job_id']));
        $this->assertSame('first', file_get_contents($this->dir . '/videos/movie/first.ts'));
        $this->assertSame('failed', $this->db->video['encode_status']);
    }

    public function testPlaylistTraversalIsRejectedBeforeScheduling(): void
    {
        file_put_contents($this->dir . '/videos/movie/movie.m3u8', "#EXTM3U\n../other.ts\n");
        $this->expectException(RuntimeException::class);
        $this->service->schedule(['video_id' => 7]);
    }

    public function testVaapiSelectionStartsThereAndFallsBackToCpu(): void
    {
        $this->failEngines = ['vaapi'];
        $job = $this->service->schedule(['video_id' => 7, 'engine_requested' => 'vaapi']);
        $this->assertTrue($this->service->run($job['job_id']));
        $this->assertSame([], $this->service->qsvInputs);
        $this->assertContains('hevc_vaapi', $this->commands[0]);
        $this->assertContains('libx265', $this->commands[1]);
    }

    public function testSuccessfulQsvEnforcesClosedGopWithoutTryingOtherEngines(): void
    {
        $this->service->qsvSuccess = true;
        $job = $this->service->schedule(['video_id' => 7]);
        $this->assertTrue($this->service->run($job['job_id']));
        $this->assertSame('qsv', $this->db->jobs[1]['engine_used']);
        $this->assertCount(2, $this->commands);
        $this->assertContains('hevc_qsv', $this->commands[1]);
        $this->assertContains('-init_hw_device', $this->commands[1]);
        $this->assertContains('qsv=qs:hw,child_device=/dev/dri/renderD128', $this->commands[1]);
        $this->assertContains('+cgop', $this->commands[1]);
        $this->assertContains('1', $this->commands[1]);
    }

    public function testDuplicateRunDoesNotEncodeAgain(): void
    {
        $job = $this->service->schedule(['video_id' => 7, 'engine_requested' => 'cpu']);
        $this->assertTrue($this->service->run($job['job_id']));
        $this->assertFalse($this->service->run($job['job_id']));
        $this->assertCount(1, $this->commands);
    }

    public function testInvalidUploadDoesNotQueueJob(): void
    {
        try {
            $this->service->schedule(['video_id' => 7, 'source_upload' => $this->dir . '/missing.mp4']);
            $this->fail('Missing upload must be rejected.');
        } catch (RuntimeException $error) {
            $this->assertSame([], $this->db->jobs);
            $this->assertSame('needs_repair', $this->db->video['encode_status']);
        }
    }

    public function testDecodeValidationRejectsH264EvenWhenSegmentsDecode(): void
    {
        if (!is_executable('/usr/bin/ffmpeg') || !is_executable('/usr/bin/ffprobe')) {
            $this->markTestSkipped('System ffmpeg and ffprobe required.');
        }
        $output = $this->dir . '/validation';
        mkdir($output);
        $this->service->schedule(['video_id' => 7, 'engine_requested' => 'cpu']);
        $code = $this->externalCommand(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'color=size=64x64:rate=24:duration=1', '-c:v', 'libx264', '-f', 'hls', '-hls_segment_filename', $output . '/movie_repair_1_%03d.ts', $output . '/movie.m3u8']);
        $this->assertSame(0, $code);
        $this->assertFalse($this->service->validateOutput($output, 'movie_repair_1'));
    }

    public function testRealCpuRepairProducesStandaloneHevcAndKeepsOriginalBackup(): void
    {
        if (!is_executable('/usr/bin/ffmpeg') || !is_executable('/usr/bin/ffprobe')) {
            $this->markTestSkipped('System ffmpeg and ffprobe required.');
        }
        $source = $this->dir . '/source.mp4';
        $this->assertSame(0, $this->externalCommand(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi', '-i', 'color=size=64x64:rate=24:duration=11', '-c:v', 'libx264', $source]));
        $service = new class($this->db, $this->dir) extends VideoRepairService {
            private string $root;
            public function __construct($db, string $root) { $this->root = $root; parent::__construct($db); }
            protected function videoRoot(): string { return $this->root . '/videos'; }
            protected function workRoot(): string { return $this->root . '/jobs'; }
            protected function backupRoot(): string { return $this->root . '/backups'; }
        };
        $job = $service->schedule(['video_id' => 7, 'engine_requested' => 'cpu', 'source_upload' => $source]);
        $this->assertTrue($service->run($job['job_id']), file_get_contents($this->dir . '/jobs/job-1/repair.log'));
        $this->assertSame('cpu', $this->db->jobs[1]['engine_used']);
        $this->assertSame('encoded_pending_verification', $this->db->video['repair_note']);
        $this->assertCount(2, glob($this->dir . '/videos/movie/*_repair_*.ts'));
        $this->assertStringContainsString('independently decoded and probed as HEVC', file_get_contents($this->dir . '/jobs/job-1/repair.log'));
        $this->assertCount(1, glob($this->dir . '/backups/*/first.ts'));
    }

    private function externalCommand(array $command): int
    {
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $this->dir . '/fixture.log', 'a'], 2 => ['file', $this->dir . '/fixture.log', 'a']], $pipes, null, ['PATH' => '/usr/bin:/bin', 'LD_LIBRARY_PATH' => '']);
        return is_resource($process) ? proc_close($process) : 1;
    }

    public function testConcurrentWorkerCannotClaimLockedVideo(): void
    {
        $job = $this->service->schedule(['video_id' => 7]);
        $lock = fopen($this->dir . '/jobs/video-7.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $this->assertFalse($this->service->run($job['job_id']));
            $this->assertSame('pending', $this->db->jobs[1]['status']);
            $this->assertSame([], $this->commands);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

class RepairMemoryDb
{
    public array $video = ['id' => 7, 'filename' => 'video/movie/movie.m3u8', 'encode_status' => 'needs_repair', 'repair_note' => '', 'thumbnail' => 'thumbnail/existing.jpg'];
    public array $jobs = [];
    public bool $failCompletion = false;
    public function prepare(string $sql) { return new RepairMemoryStatement($this, $sql); }
}

class RepairMemoryStatement
{
    private $db;
    private string $sql;
    private array $params = [];
    private array $rows = [];
    public int $insert_id = 0;
    public function __construct($db, string $sql) { $this->db = $db; $this->sql = $sql; }
    public function bind_param(string $types, &...$params): bool { $this->params = $params; return true; }
    public function execute(): bool
    {
        $p = $this->params;
        if (strpos($this->sql, 'SELECT') === 0) {
            if (strpos($this->sql, 'FROM video_encode_jobs') !== false) {
                $jobs = array_values($this->db->jobs);
                if (strpos($this->sql, 'video_id = ?') !== false) {
                    $jobs = array_filter($jobs, fn($j) => $j['video_id'] === $p[0]);
                } elseif (strpos($this->sql, 'id = ?') !== false) {
                    $jobs = array_filter($jobs, fn($j) => $j['id'] === $p[0]);
                }
                if (strpos($this->sql, "status IN ('pending','processing')") !== false) {
                    $jobs = array_filter($jobs, fn($j) => in_array($j['status'], ['pending', 'processing'], true));
                }
                $this->rows = array_values($jobs);
            } else { $this->rows = $p[0] === 7 ? [$this->db->video] : []; }
        } elseif (strpos($this->sql, 'INSERT INTO video_encode_jobs') === 0) {
            $this->insert_id = count($this->db->jobs) + 1;
            $this->db->jobs[$this->insert_id] = ['id' => $this->insert_id, 'video_id' => $p[0], 'engine_requested' => $p[1], 'created_by' => $p[2], 'status' => 'pending', 'progress' => 0, 'engine_used' => null];
        } elseif (strpos($this->sql, 'UPDATE video_encode_jobs') === 0) {
            if ($this->db->failCompletion && $p[0] === 'completed') { throw new RuntimeException('Database completion failed'); }
            [$status, $progress, $engine, $log, $id] = $p;
            $this->db->jobs[$id] = array_merge($this->db->jobs[$id], ['status' => $status, 'progress' => $progress, 'engine_used' => $engine, 'log_path' => $log]);
        } elseif (strpos($this->sql, 'UPDATE video SET repair_request_status') === 0) {
            $this->db->video['repair_request_status'] = 'processing';
        } elseif (strpos($this->sql, 'UPDATE video SET encode_status') === 0 || strpos($this->sql, 'UPDATE video SET') === 0) {
            // Video repair state updates are keyed by query shape; legacy tests only inspect encode fields.
            if (strpos($this->sql, 'UPDATE video SET repair_request_status') !== 0) {
                $this->db->video['encode_status'] = $p[0];
                $this->db->video['repair_note'] = $p[1];
            }
        }
        return true;
    }
    public function get_result() { return new class($this->rows) {
        private array $rows;
        public function __construct(array $rows) { $this->rows = $rows; }
        public function fetch_assoc() { return array_shift($this->rows); }
    }; }
    public function close(): void {}
}
