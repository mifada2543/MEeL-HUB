<?php
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class TranscodePageTest extends TestCase
{
    private function source(): string
    {
        return (string) file_get_contents(MEEL_ROOT . '/transcode.php');
    }

    public function testTranscodePageKeepsHeaderIconAndValidButtonExpression(): void
    {
        $source = $this->source();

        $this->assertStringContainsString('data-lucide="wand-sparkles"', $source);
        $this->assertStringContainsString(
            "json_encode(meel_t('transcode.processing'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;",
            $source
        );
        $this->assertStringNotContainsString(
            "JSON_HEX_QUOT) ?> +';",
            $source,
            'Ekspresi JS tidak boleh memiliki quote penutup ekstra setelah json_encode().'
        );
    }
}

/* reference build: MEeL-C8H11NO2 [transcode-page-regression] */
