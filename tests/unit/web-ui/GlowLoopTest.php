<?php
use PHPUnit\Framework\TestCase;

/**
 * Regresi: CPU Chrome ~11% (normal 1-3%) dan expand mini-player delay.
 * @coversNothing
 */
class GlowLoopTest extends TestCase
{
    private function read(string $rel): string
    {
        $path = MEEL_ROOT . $rel;
        $this->assertFileExists($path, "Berkas tidak ditemukan: $rel");
        return (string) file_get_contents($path);
    }
    private function runHarness(string $scenario): array
    {
        static $node = null;
        if ($node === null) {
            $out = [];
            $code = 0;
            exec('node --version 2>&1', $out, $code);
            $node = $code === 0;
        }
        if (!$node) {
            $this->markTestSkipped('Node.js tidak tersedia di lingkungan ini.');
        }
        $harness = MEEL_ROOT . '/tests/js/glow-render.harness.js';
        $this->assertFileExists($harness, 'Harness glow tidak ditemukan.');
        $output = [];
        $exit = 0;
        exec('node ' . escapeshellarg($harness) . ' ' . escapeshellarg($scenario) . ' 2>&1', $output, $exit);
        $this->assertSame(0, $exit, 'Harness glow gagal: ' . implode("\n", $output));
        $decoded = json_decode((string) end($output), true);
        $this->assertIsArray($decoded, 'Output harness glow bukan JSON: ' . implode("\n", $output));
        return $decoded;
    }
    public function testGlowLoopStopsWhenCanvasHidden(): void
    {
        $src = $this->read('/assets/js/video/watch/player-events.js');
        $this->assertMatchesRegularExpression(
            '/offsetParent\s*===\s*null[\s\S]{0,220}glowRAF\s*=\s*null/',
            $src,
            'Loop glow harus BERHENTI (glowRAF=null) saat canvas tidak terlihat, '
            . 'bukan reschedule 60fps selamanya.'
        );
    }
    public function testGlowLoopDoesNotRescheduleBlindly(): void
    {
        $src = $this->read('/assets/js/video/watch/player-events.js');
        $this->assertDoesNotMatchRegularExpression(
            '/offsetParent\s*===\s*null[\s\S]{0,160}requestAnimationFrame\s*\(\s*a\s*\)/',
            $src,
            'Loop glow tidak boleh requestAnimationFrame ulang saat offsetParent null.'
        );
    }
    public function testLifecycleDoesNotRestartGlowInMiniPlayer(): void
    {
        $src = $this->read('/assets/js/video/watch/lifecycle.js');
        $this->assertMatchesRegularExpression(
            '/mini-player-shell[\s\S]{0,400}glowStartFn/',
            $src,
            'visibilitychange handler harus memeriksa mini-player aktif sebelum '
            . 'me-restart glow.'
        );
    }
    public function testGlowFrameWorkIsThrottled(): void
    {
        $src = $this->read('/assets/js/video/watch/player-events.js');
        $this->assertStringContainsString(
            'glowImgData',
            $src,
            'Glow harus memakai ulang ImageData (glowImgData) agar tidak alokasi '
            . 'createImageData baru tiap frame.'
        );
    }
    public function testGlowPerimeterRingRoundTrips(): void
    {
        $result = $this->runHarness('perimeter');
        $this->assertTrue($result['ok']);
        $this->assertSame(320, $result['checked']);
    }
    public function testGlowRendererKeepsGlowOutsideVideoAndLocalColors(): void
    {
        $result = $this->runHarness('inline');
        $this->assertTrue($result['ok']);
        $this->assertSame([192, 122], $result['backing']);
        $this->assertGreaterThan($result['alpha']['topFar'] * 2, $result['alpha']['topNear']);
    }
    public function testFullscreenGlowFillsOnlyLetterboxExcess(): void
    {
        $result = $this->runHarness('contain');
        $this->assertTrue($result['ok']);
        $this->assertSame([192, 120], $result['backing']);
        $this->assertGreaterThan(0, $result['alpha']['topEdge']);
        $this->assertGreaterThan(0, $result['alpha']['leftEdge']);
    }
    public function testGlowCssExtendsBeyondFrameAndStaysBelowDetails(): void
    {
        $css = $this->read('/assets/css/video/glow.css');
        $this->assertMatchesRegularExpression('/#video-glow-canvas\s*\{[^}]*top:\s*-16%;[^}]*left:\s*-8%;[^}]*width:\s*116%;[^}]*height:\s*130%;/s', $css);
        $this->assertStringContainsString('isolation: isolate;', $css);
        $this->assertMatchesRegularExpression('/#watch-details-wrapper\s*\{[^}]*position:\s*relative;[^}]*z-index:\s*3;/s', $css);
        $this->assertStringContainsString('clip-path: inset(0);', $css);
        $this->assertStringNotContainsString('blur(60px)', $css);
        $this->assertStringNotContainsString('pixelated', $css);
    }
}
/* reference build: MEeL-T8N8KD6 [glow-loop] */
