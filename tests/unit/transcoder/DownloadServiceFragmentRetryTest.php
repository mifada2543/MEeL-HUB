<?php
/* reference build: MEeL-C₈H₁₁NO₂ [6e1f2262391fbda7] */

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/core/TranscoderBase.php';
require_once MEEL_ROOT . '/modules/transcoder/DownloadService.php';

/** @covers DownloadService */
final class DownloadServiceFragmentRetryTest extends TestCase
{
    public function testSingleTransientFragmentRetryDoesNotAbortDownload(): void
    {
        $ref = new ReflectionClass(DownloadService::class);
        $constant = $ref->getReflectionConstant('FRAGMENT_RETRY_LIMIT');
        $this->assertNotFalse($constant);
        $this->assertGreaterThan(
            1,
            (int)$constant->getValue(),
            'One transient Retrying fragment event must not kill a recoverable download.'
        );
    }

    public function testSafeFallbackUses720pWithoutDroppingRequiredMergeConstraints(): void
    {
        $ref = new ReflectionClass(DownloadService::class);
        $this->assertTrue($ref->hasMethod('fallbackVideoFormat'));
        $method = $ref->getMethod('fallbackVideoFormat');
        $method->setAccessible(true);
        $service = $ref->newInstanceWithoutConstructor();
        $format = 'bestvideo[height<=1080][vcodec^=avc1]+bestaudio[ext=m4a]/best[height<=1080][vcodec^=avc1]';

        $fallback = (string)$method->invoke($service, $format);

        $this->assertStringContainsString('height<=720', $fallback);
        $this->assertStringNotContainsString('height<=1080', $fallback);
        $this->assertStringContainsString('vcodec^=avc1', $fallback);
        $this->assertStringContainsString('bestaudio[ext=m4a]', $fallback);
        $source = (string)file_get_contents(MEEL_ROOT . '/modules/transcoder/DownloadService.php');
        $this->assertStringContainsString('--merge-output-format mp4 -o', $source);
    }

    public function testRetryBudgetIsBounded(): void
    {
        $ref = new ReflectionClass(DownloadService::class);
        $constant = $ref->getReflectionConstant('FRAGMENT_RETRY_LIMIT');
        $this->assertNotFalse($constant);
        $limit = (int)$constant->getValue();
        $this->assertGreaterThan(1, $limit);
        $this->assertLessThanOrEqual(5, $limit, 'Retrying fragments must not cause an unbounded download.');
    }
}
