<?php
/* reference build: MEeL-C₅H₉NO₂ [299940a0e7741e48] */
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class HealthEndpointTest extends TestCase
{
    private function read(string $relative): string
    {
        $path = MEEL_ROOT . '/' . $relative;
        $this->assertFileExists($path, "File tidak ditemukan: $relative");
        return (string) file_get_contents($path);
    }

    public function testRouteAndRewriteExist(): void
    {
        $router = $this->read('modules/core/Router.php');
        $this->assertStringContainsString("'api/health' => ['handler' => 'controllers/api/health.php'", $router);
        $htaccess = $this->read('.htaccess');
        $this->assertStringContainsString('/controllers/api/health\\.php$', $htaccess);
        $this->assertStringContainsString('/api/health [R=301,L,QSA]', $htaccess);
    }

    public function testHealthEndpointChecksCoreDependenciesWithoutSecrets(): void
    {
        $src = $this->read('controllers/api/health.php');
        foreach (['database', 'storage', 'ffmpeg', 'ffprobe', 'meel_storage_ready()', 'http_response_code($healthy ? 200 : 503)', "Cache-Control: no-store"] as $needle) {
            $this->assertStringContainsString($needle, $src);
        }
        foreach (['$password', '$username', '$server'] as $secret) {
            $this->assertStringNotContainsString($secret, $src);
        }
    }
}
