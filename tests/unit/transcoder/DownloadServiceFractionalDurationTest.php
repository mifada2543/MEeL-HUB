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
}
