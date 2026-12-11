<?php
use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/autoload.php';
require_once MEEL_ROOT . '/modules/transcoder/FfmpegUtils.php';

/** @coversNothing */
class VideoEncoderFfmpegTest extends TestCase
{
    public function testBundledFfmpegHasNoVideoEncoder(): void
    {
        $encoder = MEEL_ROOT . '/tools/ffmpeg-lite/ffmpeg';
        if (!is_executable($encoder)) {
            $this->markTestSkipped('Bundled ffmpeg tidak tersedia.');
        }
        $stub = new class($encoder) {
            use FfmpegUtils;
            protected string $ffmpeg_bin;
            public function __construct(string $bin) { $this->ffmpeg_bin = $bin; }
            public function supports(string $encoder): bool
            {
                return $this->ffmpegSupportsEncoder($this->ffmpeg_bin, $encoder);
            }
            public function resolve(): string
            {
                return $this->videoEncoderFfmpegBin();
            }
        };
        $this->assertFalse($stub->supports('libx264'));
        $this->assertTrue($stub->supports('aac'));
        if (is_executable('/usr/bin/ffmpeg')) {
            $this->assertSame('/usr/bin/ffmpeg', $stub->resolve());
        }
    }

    public function testForcedReencodeCommandsUseSystemFfmpeg(): void
    {
        if (!is_executable('/usr/bin/ffmpeg')) {
            $this->markTestSkipped('System ffmpeg tidak tersedia.');
        }
        $uploader = (new ReflectionClass(Uploader::class))->newInstanceWithoutConstructor();
        $bin = new ReflectionProperty(Uploader::class, 'ffmpeg_bin');
        $bin->setAccessible(true);
        $bin->setValue($uploader, MEEL_ROOT . '/tools/ffmpeg-lite/ffmpeg');
        // Cek binary tanpa menjalankan encode: method akan gagal menjalankan
        // binary bundle, jadi cukup cek resolver yang dipakai method tersebut.
        $resolve = new ReflectionMethod(Uploader::class, 'videoEncoderFfmpegBin');
        $resolve->setAccessible(true);
        $this->assertSame('/usr/bin/ffmpeg', $resolve->invoke($uploader));

        $service = (new ReflectionClass(DownloadService::class))->newInstanceWithoutConstructor();
        $bin = new ReflectionProperty(TranscoderBase::class, 'ffmpeg_bin');
        $bin->setAccessible(true);
        $bin->setValue($service, MEEL_ROOT . '/tools/ffmpeg-lite/ffmpeg');
        $resolve = new ReflectionMethod(DownloadService::class, 'videoEncoderFfmpegBin');
        $resolve->setAccessible(true);
        $this->assertSame('/usr/bin/ffmpeg', $resolve->invoke($service));
    }
}
