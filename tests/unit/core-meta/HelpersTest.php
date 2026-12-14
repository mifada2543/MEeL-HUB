<?php
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class HelpersTest extends TestCase
{
    /** @dataProvider bytesProvider */
    public function testFormatBytes(int|float $bytes, int $precision, string $expected): void
    {
        $this->assertSame($expected, format_bytes($bytes, $precision));
    }
    public static function bytesProvider(): array
    {
        return [
            'zero bytes' => [0, 2, '0 B'],
            'bytes' => [500, 0, '500 B'],
            'KB' => [2048, 2, '2 KB'],
            'MB' => [5 * 1024 * 1024, 2, '5 MB'],
            'GB' => [3 * 1024 * 1024 * 1024, 2, '3 GB'],
            'TB' => [2 * 1024 * 1024 * 1024 * 1024, 2, '2 TB'],
            'precision 0 MB' => [7 * 1024 * 1024 + 512 * 1024, 0, '8 MB'],
            'negative clamped' => [-100, 2, '0 B'],
            'large GB' => [10.5 * 1024 * 1024 * 1024, 1, '10.5 GB'],
        ];
    }
    /** @dataProvider timeAgoProvider */
    public function testTimeAgo(int $secondsAgo, string $expectedRegex): void
    {
        $timestamp = time() - $secondsAgo;
        $result = time_ago($timestamp);
        $this->assertMatchesRegularExpression($expectedRegex, $result);
    }
    public static function timeAgoProvider(): array
    {
        return [
            'just now' => [0, '/Baru saja/'],
            'seconds' => [5, '/5 detik yang lalu/'],
            'minutes' => [120, '/2 menit yang lalu/'],
            'hours' => [3600 * 3, '/3 jam yang lalu/'],
            'days' => [86400 * 7, '/7 hari yang lalu/'],
            'months' => [2592000 * 2, '/2 bulan yang lalu/'],
            'years' => [31104000 * 1, '/1 tahun yang lalu/'],
        ];
    }
    /** @dataProvider mimeTypeProvider */
    public function testGetAudioMimeType(string $ext, string $expected): void
    {
        $this->assertSame($expected, get_audio_mime_type($ext));
    }
    public static function mimeTypeProvider(): array
    {
        return [
            'mp3' => ['mp3', 'audio/mpeg'],
            'm4a' => ['m4a', 'audio/mp4'],
            'ogg' => ['ogg', 'audio/ogg'],
            'opus' => ['opus', 'audio/ogg'],
            'flac' => ['flac', 'audio/flac'],
            'wav' => ['wav', 'audio/wav'],
            'uppercase MP3' => ['MP3', 'audio/mpeg'],
            'unknown' => ['aac', 'audio/ogg'],
        ];
    }
    /** @dataProvider formatLabelProvider */
    public function testGetAudioFormatLabel(string $ext, string $expected): void
    {
        $this->assertSame($expected, get_audio_format_label($ext));
    }
    public static function formatLabelProvider(): array
    {
        return [
            'mp3' => ['mp3', 'MP3'],
            'ogg' => ['ogg', 'OPUS'],
            'opus' => ['opus', 'OPUS'],
            'flac' => ['flac', 'FLAC'],
            'wav' => ['wav', 'WAV'],
            'm4a' => ['m4a', 'M4A'],
        ];
    }
    /** @dataProvider formatDescriptionProvider */
    public function testGetAudioFormatDescription(string $ext, string $expectedContains): void
    {
        $result = get_audio_format_description($ext);
        $this->assertStringContainsString($expectedContains, $result);
        $this->assertStringContainsString('codec', $result);
    }
    public static function formatDescriptionProvider(): array
    {
        return [
            'ogg' => ['ogg', 'modern'],
            'opus' => ['opus', 'modern'],
            'm4a' => ['m4a', 'kompatibilitas'],
            'mp3' => ['mp3', 'populer'],
            'flac' => ['flac', 'terbaik'],
        ];
    }
    public function testDetectProtocolDefaultHttp(): void
    {
        $origHttps = $_SERVER['HTTPS'] ?? null;
        $origForwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;

        unset($_SERVER['HTTPS']);
        unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
        unset($_SERVER['HTTP_CF_VISITOR']);
        $protocol = detectProtocol();
        $this->assertSame('http', $protocol);
        if ($origHttps !== null) $_SERVER['HTTPS'] = $origHttps;
        if ($origForwardedProto !== null) $_SERVER['HTTP_X_FORWARDED_PROTO'] = $origForwardedProto;
    }
    public function testBaseUrl(): void
    {
        $result = base_url('index.php');
        $this->assertStringEndsWith('index.php', $result);

        $result2 = base_url();
        $this->assertStringEndsWith('/', $result2);

        $result3 = base_url('css/style.css');
        $this->assertStringEndsWith('/css/style.css', $result3);
    }
    public function testBaseUrlFallbackFromProjectRoot(): void
    {
        $helpers = MEEL_ROOT . '/modules/core/helpers.php';

        $projectRoot = rtrim(str_replace('\\', '/', MEEL_ROOT), '/');
        $docRoot = dirname($projectRoot);
        $expected = '/' . basename($projectRoot);

        $code = '$_SERVER["SCRIPT_NAME"]=' . var_export($expected . '/admin/index.php', true) . ';'
            . '$_SERVER["DOCUMENT_ROOT"]=' . var_export($docRoot, true) . ';'
            . 'require ' . var_export($helpers, true) . ';'
            . 'echo base_url("/auth/login.php?next=x");';

        $output = [];
        $exit = 0;
        exec(PHP_BINARY . ' -d display_errors=0 -r ' . escapeshellarg($code) . ' 2>&1', $output, $exit);
        $this->assertSame(0, $exit, 'Subprocess helpers gagal: ' . implode("\n", $output));
        $this->assertCount(1, $output, 'Output subprocess tidak valid: ' . implode("\n", $output));
        $this->assertSame($expected . '/auth/login.php?next=x', trim($output[0]));
    }
    /**
     * CI meng-checkout repo ke folder "MEeL-HUB", bukan "MEeL". Base path
     * harus mengikuti nama direktori apa pun, bukan hardcoded.
     */
    public function testBaseUrlPathFollowsAnyDirectoryName(): void
    {
        $tmp = MEEL_ROOT . '/temp/base_url_ci_' . bin2hex(random_bytes(4));
        $fakeCore = $tmp . '/MEeL-HUB/modules/core';
        @mkdir($fakeCore, 0777, true);
        copy(MEEL_ROOT . '/modules/core/base_url.php', $fakeCore . '/base_url.php');
        try {
            $code = '$_SERVER["DOCUMENT_ROOT"]=' . var_export($tmp, true) . ';'
                . 'require ' . var_export($fakeCore . '/base_url.php', true) . ';'
                . 'echo meel_base_url_path();';
            $output = [];
            $exit = 0;
            exec(PHP_BINARY . ' -d display_errors=0 -r ' . escapeshellarg($code) . ' 2>&1', $output, $exit);

            $this->assertSame(0, $exit, 'Subprocess base_url gagal: ' . implode("\n", $output));
            $this->assertSame('/MEeL-HUB', trim(implode("\n", $output)));
        } finally {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($tmp, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $file) {
                $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
            @rmdir($tmp);
        }
    }
    public function testCheckDiskSpaceOnExistingPath(): void
    {
        $result = check_disk_space(1, MEEL_ROOT);
        $this->assertArrayHasKey('ok', $result);
        $this->assertArrayHasKey('free', $result);
        $this->assertArrayHasKey('required', $result);
        $this->assertArrayHasKey('path', $result);
        $this->assertSame(1, $result['required']);
    }
    public function testCheckDiskSpaceOnNonExistentPath(): void
    {
        $result = check_disk_space(100, '/nonexistent/path/that/doesnt/exist');
        $this->assertArrayHasKey('ok', $result);
        $this->assertArrayHasKey('free', $result);
        $this->assertArrayHasKey('path', $result);
    }
    public function testCsrfTokenFunctions(): void
    {
        $_SESSION['csrf_token'] = 'test_token_123';
        $this->assertSame('test_token_123', get_csrf_token());

        $this->assertTrue(verify_csrf_token('test_token_123'));
        $this->assertFalse(verify_csrf_token('wrong_token'));
    }
    public function testDirSizeOnNonExistentPath(): void
    {
        $size = dir_size('/nonexistent/path/xxx');
        $this->assertSame(0.0, $size);
    }
    public function testDirSizeOnExistingDirectory(): void
    {
        $testDir = MEEL_ROOT . '/temp/dirsize_test';
        if (!is_dir($testDir)) {
            @mkdir($testDir, 0755, true);
        }
        file_put_contents($testDir . '/test.txt', str_repeat('A', 100));

        $size = dir_size($testDir, 1);
        $this->assertGreaterThan(0, $size);

        @unlink($testDir . '/test.txt');
        @rmdir($testDir);
    }
    public function testGenerateSearchMetadataWithAliases(): void
    {
        if (!function_exists('meel_mecab_available') || !meel_mecab_available()) {
            $this->markTestSkipped('mecab tidak tersedia — bagian romaji di-skip');
        }
        $result = generate_search_metadata('プロジェクトセカイ カラフルステージ!');
        $this->assertStringContainsString('project sekai', $result);
        $this->assertStringContainsString('colorful stage', $result);
        $this->assertStringContainsString('purojekutosekai', $result);
        $this->assertSame(mb_strtolower($result, 'UTF-8'), $result);
    }
    public function testGenerateSearchMetadataPlainText(): void
    {
        $result = generate_search_metadata('Hello World Test');
        $this->assertStringContainsString('hello world test', $result);
        $this->assertSame(mb_strtolower($result, 'UTF-8'), $result);
    }
    public function testLangMapHasAllLanguages(): void
    {
        $map = lang_map();
        $this->assertCount(15, $map);
        $this->assertSame('Indonesia', $map['id']);
        $this->assertSame('English', $map['en']);
        $this->assertSame('日本語', $map['ja']);
        $this->assertArrayHasKey('vi', $map);
    }
    public function testLangLabelKnownLanguage(): void
    {
        $this->assertSame('Indonesia', lang_label('id'));
        $this->assertSame('English', lang_label('EN'));
        $this->assertSame('日本語', lang_label('ja'));
    }
    public function testLangLabelUnknownFallsBackToUppercase(): void
    {
        $this->assertSame('XX', lang_label('xx'));
        $this->assertSame('PT-BR', lang_label('pt-br'));
    }
    public function testLangLabelConsistentWithMap(): void
    {
        foreach (lang_map() as $code => $label) {
            $this->assertSame($label, lang_label($code));
        }
    }
    public function testSubtitleAliasesMatchGeneric(): void
    {
        $this->assertSame(lang_map(), subtitle_lang_map());
        $this->assertSame(lang_label('ja'), subtitle_lang_label('ja'));
        $this->assertSame(lang_label('pt-br'), subtitle_lang_label('pt-br'));
    }

    public function testGenerateSearchMetadataOdoryanseTitleIncludesEnglishAliases(): void
    {
        $result = generate_search_metadata('おどりゃんせ / Leo/need × KAITO【3DMV】');
        $this->assertStringContainsString('3d music video', $result);
        $this->assertStringContainsString('dance', $result);
        $this->assertSame(mb_strtolower($result, 'UTF-8'), $result);
    }

    public function testGenerateSearchMetadataIncludesArtistAlbumEnglishGlosses(): void
    {
        $result = generate_search_metadata('Test Song', 'プロジェクトセカイ カラフルステージ!');
        $this->assertStringContainsString('project sekai', $result);
        $this->assertStringContainsString('colorful stage', $result);
        $this->assertSame(mb_strtolower($result, 'UTF-8'), $result);
    }

    public function testGenerateEnglishSearchTermsReturnsTrimmedEnglishGloss(): void
    {
        $terms = generate_english_search_terms('おどりゃんせ');
        $this->assertSame("Odoryanse (Let's Dance)", $terms);
        $this->assertSame(trim($terms), $terms);
    }

    public function testMergeSearchMetadataPreservesCurrentAndAppendsEnglish(): void
    {
        $current = 'current token tsukuyomi yurrycanon single original dance';
        $result = merge_search_metadata(
            $current,
            '【オリジナル】 おどりゃんせ - Odoryanse / YurryCanon feat.MIKU&GUMI'
        );
        foreach (explode(' ', $current) as $token) {
            $this->assertStringContainsString($token, $result);
        }
        $this->assertStringContainsString('hatsune miku and gumi', $result);
        $this->assertSame(mb_strtolower($result, 'UTF-8'), $result);
    }

    public function testMergeSearchMetadataDoesNotDuplicateExistingEnglishPhrase(): void
    {
        $current = "odoryanse (let's dance)";
        $result = merge_search_metadata($current, 'おどりゃんせ');
        $this->assertSame(1, substr_count($result, 'odoryanse'));
        $this->assertSame($current, $result);
    }
    }
/* reference build: MEeL-C4H9NO2 [8ace15947c86ea7b] */