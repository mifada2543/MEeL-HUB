<?php
/* reference build: MEeL-C10H12N2O [f9b944f7b0bccea9] */
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class UploadMetadataClientTest extends TestCase
{
    private static function nodeAvailable(): bool
    {
        static $available = null;
        if ($available === null) {
            $output = [];
            $code = 0;
            exec('node --version 2>&1', $output, $code);
            $available = ($code === 0);
        }
        return $available;
    }

    private function runHarness(string $relativePath): array
    {
        if (!self::nodeAvailable()) {
            $this->markTestSkipped('Node.js tidak tersedia di lingkungan ini.');
        }
        $harness = MEEL_ROOT . '/' . ltrim($relativePath, '/');
        $this->assertFileExists($harness, 'Harness tidak ditemukan.');
        $output = [];
        $exit = 0;
        exec('node ' . escapeshellarg($harness) . ' 2>&1', $output, $exit);
        $this->assertSame(0, $exit, 'Harness gagal: ' . implode("\n", $output));
        $decoded = json_decode((string) end($output), true);
        $this->assertIsArray($decoded, 'Output harness bukan JSON: ' . implode("\n", $output));
        return $decoded;
    }

    public function testUploadFlowHarness(): void
    {
        $result = $this->runHarness('tests/js/upload-metadata.harness.js');
        $this->assertTrue($result['ok'] ?? false);
        $this->assertContains('music-server-metadata', $result['scenarios'] ?? []);
        $this->assertContains('music-connection-error', $result['scenarios'] ?? []);
        $this->assertContains('video-server-metadata', $result['scenarios'] ?? []);
        $this->assertContains('video-preserve-manual-thumbnail', $result['scenarios'] ?? []);
    }

    public function testUploadPagesUseServerEndpointOnly(): void
    {
        foreach (['music/upload.php', 'video/upload.php'] as $page) {
            $src = (string) file_get_contents(MEEL_ROOT . '/' . $page);
            $this->assertStringNotContainsString('media-metadata.mjs', $src, $page . ' tidak boleh memuat modul metadata lokal.');
            $this->assertStringContainsString('upload/upload.js', $src, $page . ' harus memuat upload.js.');
        }
        foreach (['assets/js/music/upload/upload.js', 'assets/js/video/upload/upload.js'] as $script) {
            $src = (string) file_get_contents(MEEL_ROOT . '/' . $script);
            $this->assertStringContainsString('../api/auto-metadata', $src, $script . ' harus memakai endpoint auto-metadata.');
            $this->assertStringNotContainsString('MEEL_MEDIA_METADATA', $src, $script . ' tidak boleh memakai parser metadata lokal.');
        }
    }

    public function testNoLocalMetadataVendorOrModule(): void
    {
        $this->assertFileDoesNotExist(MEEL_ROOT . '/assets/js/compatibilitas/mediabunny.mjs');
        $this->assertFileDoesNotExist(MEEL_ROOT . '/assets/js/compatibilitas/mediabunny-LICENSE');
        $this->assertFileDoesNotExist(MEEL_ROOT . '/assets/js/shared/media-metadata.mjs');
        $htaccess = (string) file_get_contents(MEEL_ROOT . '/.htaccess');
        $this->assertStringNotContainsString('text/javascript .mjs', $htaccess);
        $this->assertStringNotContainsString('mediabunny', strtolower((string) file_get_contents(MEEL_ROOT . '/NOTICE')));
        $this->assertStringNotContainsString('mediabunny', strtolower((string) file_get_contents(MEEL_ROOT . '/assets/README.md')));
    }

    public function testEndpointHardensUploadErrorsAndCleanup(): void
    {
        $src = (string) file_get_contents(MEEL_ROOT . '/controllers/api/auto_metadata.php');
        $tooLargePos = strpos($src, 'meel_post_upload_too_large()');
        $csrfPos = strpos($src, 'verify_csrf_token(');
        $this->assertNotFalse($tooLargePos, 'Endpoint harus memeriksa post_max_size sebelum CSRF.');
        $this->assertNotFalse($csrfPos, 'Endpoint harus memeriksa CSRF.');
        $this->assertLessThan($csrfPos, $tooLargePos, 'Pemeriksaan post_max_size harus sebelum CSRF.');
        $this->assertStringContainsString('meel_upload_error_message(', $src, 'Pesan error upload harus memakai helper bersama.');
        $this->assertStringContainsString('UPLOAD_ERR_OK', $src, 'Error upload harus dicek sebelum tmp_name.');
        $this->assertSame(1, substr_count($src, 'get_user_role('), 'Role user cukup diambil sekali.');
        $this->assertMatchesRegularExpression(
            '/finally\s*\{.*?@unlink\(\$temp_file\).*?@rmdir\(\$temp_dir\)/s',
            $src,
            'File dan folder sementara wajib dibersihkan di finally.'
        );
        $this->assertStringContainsString("'cover_mime'", $src, 'Respons harus menyertakan cover_mime.');
        $this->assertStringNotContainsString('$upload_errors =', $src, 'Array error upload lama harus diganti helper.');
        $this->assertStringContainsString('413', $src, 'Request terlalu besar harus mengembalikan 413.');
    }
}
