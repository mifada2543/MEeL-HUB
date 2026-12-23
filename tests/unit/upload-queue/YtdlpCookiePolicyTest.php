<?php
/* reference build: MEeL-C₉H₁₁NO₂ [ef84d65724d3dbca] */
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class YtdlpCookiePolicyTest extends TestCase
{
    private string $sandbox = '';
    private string $cookieFile = '';

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir() . '/meel-cookie-policy-' . bin2hex(random_bytes(4));
        mkdir($this->sandbox . '/temp', 0700, true);
        $this->cookieFile = $this->sandbox . '/temp/cookies.txt';
        file_put_contents(
            $this->cookieFile,
            "# Netscape HTTP Cookie File\n.youtube.com\tTRUE\t/\tTRUE\t0\tTEST\tvalue\n"
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->sandbox . '/temp/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->sandbox . '/temp');
        @rmdir($this->sandbox);
    }

    private function service(): DownloadService
    {
        require_once MEEL_ROOT . '/modules/core/TranscoderBase.php';
        require_once MEEL_ROOT . '/modules/transcoder/DownloadService.php';

        $service = (new ReflectionClass(DownloadService::class))->newInstanceWithoutConstructor();
        $values = [
            'base_path' => $this->sandbox,
            'cookies_path' => $this->cookieFile,
            'ytdlp_bin' => '/usr/local/bin/yt-dlp',
            'ytdlp_available' => true,
            'base_cmd' => 'YTDLP_BASE ',
            'user_agent' => 'test',
            'user_id' => 0,
            'user_role' => 'admin',
        ];
        foreach ($values as $name => $value) {
            $property = new ReflectionProperty(TranscoderBase::class, $name);
            $property->setAccessible(true);
            $property->setValue($service, $value);
        }
        return $service;
    }

    public function testBaseCommandDoesNotForceCookieJar(): void
    {
        $src = (string) file_get_contents(MEEL_ROOT . '/modules/core/TranscoderBase.php');
        $start = strpos($src, 'public function __construct');
        $end = strpos($src, 'protected function requireYtdlp');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $constructor = substr($src, (int) $start, (int) $end - (int) $start);
        $this->assertStringNotContainsString(
            '--cookies',
            $constructor,
            'cookie jar tidak boleh dipaksa di base_cmd; tambahkan hanya lewat requireYtdlp(true)'
        );
    }

    public function testCookieSequenceFollowsConfiguredPolicy(): void
    {
        $service = $this->service();
        $method = new ReflectionMethod(DownloadService::class, 'metadataCookieSequence');
        $method->setAccessible(true);

        $policy = defined('MEEL_YTDLP_COOKIES') ? strtolower(trim((string) MEEL_YTDLP_COOKIES)) : 'auto';
        $expected = match ($policy) {
            'never' => [false],
            'always' => [true, false],
            default => [false, true],
        };
        $this->assertSame($expected, $method->invoke($service));
    }

    public function testCookieJarIsCopiedAndOnlyAddedOnRequest(): void
    {
        $service = $this->service();
        $method = new ReflectionMethod(TranscoderBase::class, 'requireYtdlp');
        $method->setAccessible(true);

        $plain = $method->invoke($service, false);
        $this->assertStringNotContainsString('--cookies', $plain, 'mode anonim tidak boleh mengirim cookie');

        $withCookies = $method->invoke($service, true);
        $this->assertStringContainsString('--cookies', $withCookies);
        $this->assertMatchesRegularExpression("/--cookies '([^']+)'/", $withCookies);
        preg_match("/--cookies '([^']+)'/", $withCookies, $matches);
        $copy = $matches[1] ?? '';

        $this->assertNotSame($this->cookieFile, $copy, 'yt-dlp harus memakai salinan, bukan cookie jar asli');
        $this->assertStringStartsWith($this->sandbox . '/temp/', $copy);
        $this->assertSame(file_get_contents($this->cookieFile), file_get_contents($copy));
        clearstatcache(true, $copy);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($copy)), -4));

        foreach ((new ReflectionProperty(TranscoderBase::class, 'cookieTempFiles'))->getValue($service) as $file) {
            @unlink($file);
        }
    }

    public function testBotErrorWithTypographicApostropheTriggersCookieRetry(): void
    {
        $service = $this->service();
        $shouldRetry = new ReflectionMethod(DownloadService::class, 'shouldTryNextYtdlpMode');
        $shouldRetry->setAccessible(true);
        $transient = new ReflectionMethod(DownloadService::class, 'isTransientYtdlpError');
        $transient->setAccessible(true);

        $typographic = "ERROR: [youtube] 6jM_1a9iVZE: Sign in to confirm you\u{2019}re not a bot. Use --cookies-from-browser or --cookies for the authentication.";
        $ascii = "ERROR: [youtube] 6jM_1a9iVZE: Sign in to confirm you're not a bot.";
        $reload = 'ERROR: [youtube] 6jM_1a9iVZE: The page needs to be reloaded.';
        $this->assertTrue($shouldRetry->invoke($service, $reload, false, true));
        $this->assertTrue($shouldRetry->invoke($service, $reload, true, false));

        $this->assertTrue($shouldRetry->invoke($service, $typographic, false, true));
        $this->assertTrue($shouldRetry->invoke($service, $ascii, false, true));
        $this->assertTrue($shouldRetry->invoke($service, $typographic, true, false));
        $this->assertTrue($shouldRetry->invoke($service, $ascii, true, false));
        $this->assertTrue($transient->invoke($service, $typographic));
        $this->assertTrue($transient->invoke($service, $ascii));
    }

    public function testMetadataCacheRemembersCookieMode(): void
    {
        $service = $this->service();
        $cacheFlag = new ReflectionProperty(DownloadService::class, 'useCookiesForDownload');
        $cacheFlag->setAccessible(true);
        $write = new ReflectionMethod(DownloadService::class, 'writeCachedMetadata');
        $write->setAccessible(true);
        $read = new ReflectionMethod(DownloadService::class, 'readCachedMetadata');
        $read->setAccessible(true);

        $url = 'https://example.com/watch?v=test';
        $cacheFlag->setValue($service, true);
        $write->invoke($service, $url, ['id' => 'test', 'title' => 'Contoh']);

        $cacheFlag->setValue($service, false);
        $meta = $read->invoke($service, $url);

        $this->assertSame('test', $meta['id'] ?? null);
        $this->assertArrayNotHasKey('_meel_cookies', $meta, 'flag internal tidak boleh bocor ke metadata');
        $this->assertTrue($cacheFlag->getValue($service), 'mode cookie harus dipulihkan dari cache');
    }
}
