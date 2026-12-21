<?php
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class VideoNowPlayingTest extends TestCase
{
    private function readSource(string $relative): string
    {
        $path = MEEL_ROOT . '/' . $relative;
        $this->assertFileExists($path, "File tidak ditemukan: $relative");
        $content = file_get_contents($path);
        $this->assertNotFalse($content, "Gagal membaca: $relative");
        return $content;
    }

    public function testVideoCardsCarryIdAndNowPlayingBadge(): void
    {
        $src = $this->readSource('video/cards.php');
        $this->assertStringContainsString('data-video-id=', $src);
        $this->assertStringContainsString('data-video-title=', $src);
        $this->assertStringContainsString('meel-now-playing-badge', $src);
        $this->assertStringContainsString("meel_te('video.card.now_playing')", $src);
        $this->assertStringContainsString("'now_playing' => 'Sedang diputar'", $this->readSource('lang/id/video.php'));
    }

    public function testSharedStateModuleExposesRequiredApi(): void
    {
        $src = $this->readSource('assets/js/shared/video-mini-state.js');
        foreach (['write', 'clear', 'savePosition', 'syncCards', 'setActive', 'isActive'] as $method) {
            $this->assertStringContainsString($method . ':', $src, "API $method tidak ditemukan");
        }
        $this->assertStringContainsString('meel:videomini:change', $src);
        $this->assertStringContainsString('MEEL_KEYS.VIDEO_NOW_PLAYING', $src);
        $this->assertStringNotContainsString('"meel_video_now_playing"', $src);
    }

    public function testPagesLoadNowPlayingScripts(): void
    {
        $index = $this->readSource('video/index.php');
        $this->assertStringContainsString('assets/js/shared/video-mini-state.js', $index);
        $this->assertStringContainsString('assets/js/shared/media-preview.js', $index);
        $this->assertStringNotContainsString('assets/js/video/index/mini-player.js', $index);

        $watch = $this->readSource('video/watch.php');
        $this->assertStringContainsString('assets/js/shared/video-mini-state.js', $watch);
    }

    public function testBerandaClearsStaleNowPlayingWithoutMiniPlayer(): void
    {
        $src = $this->readSource('assets/js/shared/video-mini-state.js');
        $this->assertStringContainsString('document.getElementById("mini-player-shell")', $src);
        $this->assertMatchesRegularExpression('/function boot\(\)[\s\S]{0,500}clear\(\);/', $src);
        $this->assertFileDoesNotExist(MEEL_ROOT . '/assets/js/video/index/mini-player.js');
    }

    public function testPreviewYieldsToActiveMiniPlayer(): void
    {
        $src = $this->readSource('assets/js/shared/media-preview.js');
        $this->assertStringContainsString('function miniPlayerActive()', $src);
        $this->assertStringContainsString('meel:videomini:change', $src);
        $this->assertMatchesRegularExpression('/pointerover[\s\S]{0,220}miniPlayerActive\(\)/', $src);
    }

    public function testMusicPreviewIsFullyRemoved(): void
    {
        $this->assertStringNotContainsString('data-sample', $this->readSource('music/cards.php'));
        $this->assertStringNotContainsString('meel-preview-hint', $this->readSource('music/cards.php'));
        $this->assertStringNotContainsString('data-sample', $this->readSource('music/view_playlist.php'));
        $this->assertStringNotContainsString('sample=1', $this->readSource('music/stream.php'));
        $this->assertStringNotContainsString('musicPreview', $this->readSource('assets/js/music/shared/mini-player.js'));
        $this->assertStringNotContainsString('meelStopMusicPreview', $this->readSource('assets/js/shared/view-router.js'));
        $this->assertFileDoesNotExist(MEEL_ROOT . '/modules/media/music_preview.php');
        $this->assertFileDoesNotExist(MEEL_ROOT . '/scripts/build-music-previews.php');
    }
}
/* reference build: MEeL-C8H11NO2 [video-now-playing-test] */
