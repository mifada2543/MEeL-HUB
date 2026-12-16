<?php
/* reference build: MEeL-C₈H₁₁NO₂ [8c51f1ea37728849] */

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/core/TranscoderBase.php';
require_once MEEL_ROOT . '/modules/transcoder/DownloadService.php';

/** @covers DownloadService */
final class DownloadServiceFractionalDurationTest extends TestCase
{
    public function testFractionalDurationDoesNotGetImplicitlyConvertedToInteger(): void
    {
        $method = new ReflectionMethod(DownloadService::class, 'runParallelFfmpeg');
        $parameters = $method->getParameters();
        $this->assertCount(3, $parameters);
        $type = $parameters[2]->getType();
        $this->assertNotNull($type);
        $this->assertSame('float', $type->getName());
    }

    public function testFractionalDurationTimeoutUsesExplicitCeilWithoutTruncatingProgressDuration(): void
    {
        $source = (string)file_get_contents(MEEL_ROOT . '/modules/transcoder/DownloadService.php');
        $this->assertStringContainsString('max(120, (int)ceil($file_dur * 2))', $source);
        $this->assertStringNotContainsString('max(120, (int)($file_dur * 2))', $source);
    }

    public function testFfmpegProgressEmitterKeepsFractionalDurationType(): void
    {
        $method = new ReflectionMethod(DownloadService::class, 'emitFfmpegProgress');
        $parameters = $method->getParameters();
        $this->assertCount(3, $parameters);
        $type = $parameters[1]->getType();
        $this->assertNotNull($type);
        $this->assertSame('float', $type->getName());
    }

    public function testFfmpegProgressEmitterComputesFractionalProgressWithoutDeprecation(): void
    {
        $service = (new ReflectionClass(DownloadService::class))->newInstanceWithoutConstructor();
        $progress = [];
        $service->setProgressListener(static function (string $stage, array $data) use (&$progress): void {
            $progress[] = [$stage, $data['pct'] ?? null];
        });

        $deprecations = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$deprecations): bool {
            if ($errno === E_DEPRECATED && str_contains($errstr, 'Implicit conversion from float')) {
                $deprecations[] = $errstr;
            }
            return true;
        });

        try {
            $method = new ReflectionMethod(DownloadService::class, 'emitFfmpegProgress');
            $method->invoke(
                $service,
                'frame= 42 fps=0.0 q=28.0 size= 0kB time=00:00:01.00 bitrate=0.0kbits/s',
                1.5,
                99
            );
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
        $this->assertSame([['transcode_progress', 67]], $progress);
    }
}
