<?php
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 *
 * Invalid HLS segments must never trigger reactive GPU/CPU re-encoding.
 * Both pipelines keep the generated media and publish it with encode_status
 * 'ok' plus a repair_note diagnostic so an admin can repair it manually later.
 */
class NoAutoRepairTest extends TestCase
{
    private function source(string $rel): string
    {
        $path = MEEL_ROOT . $rel;
        $this->assertFileExists($path, "Berkas tidak ditemukan: {$rel}");
        return (string) file_get_contents($path);
    }

    /**
     * Return the complete body of a method, braces balanced.
     */
    private function methodBody(string $src, string $method): string
    {
        $start = strpos($src, 'function ' . $method . '(');
        $this->assertNotFalse($start, "function {$method}() tidak ditemukan");

        $brace = strpos($src, '{', $start);
        $this->assertNotFalse($brace, "Kurungawal {$method}() tidak ditemukan");

        $depth = 0;
        $len = strlen($src);
        for ($i = $brace; $i < $len; $i++) {
            if ($src[$i] === '{') {
                $depth++;
            } elseif ($src[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($src, $start, $i - $start + 1);
                }
            }
        }
        $this->fail("function {$method}() tidak tertutup — source rusak?");
    }

    /**
     * Return the braced block that starts at the first occurrence of $needle.
     */
    private function blockAfter(string $body, string $needle): string
    {
        $pos = strpos($body, $needle);
        $this->assertNotFalse($pos, "Pola \"{$needle}\" tidak ditemukan");
        $brace = strpos($body, '{', $pos);
        $this->assertNotFalse($brace, "Kurungawal setelah \"{$needle}\" tidak ditemukan");

        $depth = 0;
        $len = strlen($body);
        for ($i = $brace; $i < $len; $i++) {
            if ($body[$i] === '{') {
                $depth++;
            } elseif ($body[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($body, $pos, $i - $pos + 1);
                }
            }
        }
        $this->fail("Blok setelah \"{$needle}\" tidak tertutup — source rusak?");
    }

    public function testUploaderDoesNotReencodeInvalidSegments(): void
    {
        $body = $this->methodBody($this->source('/modules/core/Uploader.php'), 'processVideo');
        foreach (['encgpu-qsv', 'runEncGpuQsv', 'libx264', 'videoEncoderFfmpegBin', '$cleanStale', '$gpu_output'] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $body,
                "processVideo() tidak boleh memakai \"{$forbidden}\" — encoding hanya manual."
            );
        }
    }

    public function testDownloadServiceDoesNotReencodeInvalidSegments(): void
    {
        $body = $this->methodBody($this->source('/modules/transcoder/DownloadService.php'), 'finalizeVideo');
        foreach (['encgpu-qsv', 'runEncGpuQsv', 'libx264', 'buildHlsCommand(', '$cleanStale', '$runHlsRetry', '$retryOk', '$gpu_output'] as $forbidden) {
            $this->assertStringNotContainsString(
                $forbidden,
                $body,
                "finalizeVideo() tidak boleh memakai \"{$forbidden}\" — encoding hanya manual."
            );
        }
    }

    public function testValidationHelperIsStillCalledInBothPipelines(): void
    {
        $upload = $this->methodBody($this->source('/modules/core/Uploader.php'), 'processVideo');
        $download = $this->methodBody($this->source('/modules/transcoder/DownloadService.php'), 'finalizeVideo');
        $this->assertStringContainsString('hlsSegmentsAreSelfContained(', $upload);
        $this->assertStringContainsString('hlsSegmentsAreSelfContained(', $download);
    }

    public function testInvalidSegmentBranchNeverDeletesGeneratedMedia(): void
    {
        $upload = $this->methodBody($this->source('/modules/core/Uploader.php'), 'processVideo');
        $download = $this->methodBody($this->source('/modules/transcoder/DownloadService.php'), 'finalizeVideo');

        foreach (['upload' => $upload, 'download' => $download] as $label => $body) {
            $block = $this->blockAfter($body, 'hlsSegmentsAreSelfContained(');
            $this->assertStringNotContainsString('removeFile(', $block, "{$label}: media hasil tidak boleh dihapus saat validasi gagal.");
            $this->assertStringNotContainsString('removeDir(', $block, "{$label}: folder hasil tidak boleh dihapus saat validasi gagal.");
            $this->assertStringNotContainsString('encgpu', $block, "{$label}: tidak boleh encode ulang saat validasi gagal.");
            $this->assertStringNotContainsString('libx264', $block, "{$label}: tidak boleh encode ulang saat validasi gagal.");
        }
    }

    public function testNormalStreamCopyIsKept(): void
    {
        $uploader = $this->source('/modules/core/Uploader.php');
        $this->assertStringContainsString("'-c:v', 'copy'", $this->methodBody($uploader, 'runVideoHlsTranscode'));

        $dl = $this->source('/modules/transcoder/DownloadService.php');
        $this->assertStringContainsString("'-codec'", $this->methodBody($dl, 'buildHlsCommand'));
        $this->assertStringContainsString("'copy'", $this->methodBody($dl, 'buildHlsCommand'));
    }

    public function testUploadRecordsPublishedAndReportsSuccessWithWarning(): void
    {
        $body = $this->methodBody($this->source('/modules/core/Uploader.php'), 'processVideo');

        $this->assertStringContainsString('$needs_repair = true;', $body, 'Diagnostik validasi tetap dicatat.');
        $this->assertMatchesRegularExpression('/insertVideoRecord\s*\([\s\S]*?\'ok\'\s*,/', $body);
        $this->assertStringNotContainsString("\$needs_repair ? 'needs_repair' : 'ok'", $body);
        $this->assertStringContainsString("'warning'", $body, 'Upload tetap sukses dengan warning, bukan hard failure.');
        $this->assertMatchesRegularExpression(
            '/\$response\s*=\s*\[\s*\'status\'\s*=>\s*\'success\'/',
            $body,
            'Hasil upload harus success walau segmen perlu perbaikan manual.'
        );
    }

    public function testUploaderInsertWritesRepairColumnsWithBoundParams(): void
    {
        $body = $this->methodBody($this->source('/modules/core/Uploader.php'), 'insertVideoRecord');
        $this->assertMatchesRegularExpression(
            '/INSERT INTO video \([^)]*encode_status[^)]*repair_note[^)]*\)/s',
            $body,
            'INSERT video Uploader harus menyertakan encode_status dan repair_note.'
        );
        $this->assertMatchesRegularExpression(
            '/VALUES \([^)]*\?[^)]*NOW\(\)[^)]*\?[^)]*\?[^)]*\)/s',
            $body,
            'Kedua kolom baru harus di-bind sebagai parameter, bukan disisipkan mentah.'
        );
        $this->assertMatchesRegularExpression(
            '/\$stmt->bind_param\(\s*"sssssiss"/s',
            $body,
            'Delapan parameter harus memiliki delapan tipe bind (sssssiss).'
        );
    }

    public function testDownloadPersistsPublishedAndKeepsQueueCompleted(): void
    {
        $dl = $this->source('/modules/transcoder/DownloadService.php');
        $finalize = $this->methodBody($dl, 'finalizeVideo');
        $persist = $this->methodBody($dl, 'persistVideoToHdd');

        $this->assertStringContainsString('$needs_repair = true;', $finalize, 'Diagnostik validasi tetap dicatat.');
        $this->assertStringContainsString('$needs_repair,', $finalize);
        $this->assertStringContainsString("\$encode_status = 'ok';", $persist);
        $this->assertStringNotContainsString("\$encode_status = \$needs_repair ? 'needs_repair' : 'ok'", $persist);
        $this->assertMatchesRegularExpression(
            '/INSERT INTO video \([^)]*encode_status[^)]*repair_note[^)]*\)/s',
            $persist,
            'INSERT video DownloadService harus menyertakan encode_status dan repair_note.'
        );
        $this->assertStringContainsString("UPDATE upload_queue SET status = 'completed'", $persist);
        $this->assertStringNotContainsString("UPDATE upload_queue SET status = 'failed'", $persist);
    }

    public function testDownloadWarningIsNonFatal(): void
    {
        $body = $this->methodBody($this->source('/modules/transcoder/DownloadService.php'), 'finalizeVideo');
        $block = $this->blockAfter($body, 'hlsSegmentsAreSelfContained(');
        $this->assertStringContainsString("\$this->emit('phase'", $block);
        $this->assertStringNotContainsString("\$this->emit('error'", $block);
        $this->assertStringContainsString('tetap dipublikasikan', $body);
        $this->assertStringNotContainsString('return "";', $block, 'Warning tidak boleh menghentikan finalize.');
    }
}
/* reference build: MEeL-C7H5NO2 [no-auto-repair] */
