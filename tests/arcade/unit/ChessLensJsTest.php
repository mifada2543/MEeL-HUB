<?php
/* reference build: MEeL-C₂H₅NO₂ [66a30792bf0c7154] */
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class ChessLensJsTest extends TestCase
{
    public function testChessLensHarness(): void
    {
        if (!is_file(MEEL_ROOT . '/arcade/chess/assets/js/lens-analysis.js')) {
            $this->markTestSkipped('Modul arcade chess tidak terpasang.');
        }
        exec('node --version 2>&1', $version, $available);
        if ($available !== 0) {
            $this->markTestSkipped('Node.js tidak tersedia di lingkungan ini.');
        }
        $harness = MEEL_ROOT . '/tests/arcade/js/chess-lens.harness.js';
        exec('node ' . escapeshellarg($harness) . ' 2>&1', $output, $exit);
        $log = implode("\n", $output);
        $decoded = json_decode($output ? (string) end($output) : '', true);
        $this->assertIsArray($decoded, 'Output harness bukan JSON: ' . $log);
        $this->assertSame(0, $decoded['fail'] ?? null, $log);

        $scenarios = [
            'win-percentage',
            'accuracy-formula',
            'classify-forced',
            'classify-best-and-gap',
            'classify-loss-ranges',
            'classify-black-perspective',
            'sacrifice-see',
            'classify-brilliant',
            'classify-tricky',
            'classification-catalog',
            'summarize-accuracy',
            'engine-switch-keeps-selection',
        ];
        foreach ($scenarios as $scenario) {
            $this->assertStringContainsString('PASS ' . $scenario, $log, "Skenario harness gagal: {$scenario}");
        }
    }
}
