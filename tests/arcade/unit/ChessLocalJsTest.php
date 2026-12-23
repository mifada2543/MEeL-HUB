<?php
/* reference build: MEeL-C₂H₅NO₂ [b0a199b51b754530] */
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class ChessLocalJsTest extends TestCase
{
    public function testChessLocalHarness(): void
    {
        if (!is_file(MEEL_ROOT . '/arcade/chess/assets/js/chess-db.js')) {
            $this->markTestSkipped('Modul arcade chess tidak terpasang.');
        }
        exec('node --version 2>&1', $version, $available);
        if ($available !== 0) {
            $this->markTestSkipped('Node.js tidak tersedia di lingkungan ini.');
        }
        $harness = MEEL_ROOT . '/tests/arcade/js/chess-local.harness.js';
        exec('node ' . escapeshellarg($harness) . ' 2>&1', $output, $exit);
        $log = implode("\n", $output);
        $decoded = json_decode($output ? (string) end($output) : '', true);
        $this->assertIsArray($decoded, 'Output harness bukan JSON: ' . $log);
        $this->assertSame(0, $decoded['fail'] ?? null, $log);

        $scenarios = [
            'memory-history',
            'memory-settings',
            'history-status',
            'history-limit',
            'engine-cache-unsupported',
            'engine-cache-files',
            'engine-cache-save-remove-flow',
            'full-local-direct-flow',
            'local-cache-first-fallback-flow',
            'undo-flow',
            'pgn-export-flow',
            'resign-local-ai-flow',
            'meel-upgrade-modes',
            'no-engine-cache-ui',
            'load-last-game-blocked-after-game-over',
            'custom-select-accessibility',
            'bot-model-and-review-engines',
            'last-game-localstorage',
            'learn-fallback-flow',
            'learn-engine-selection',
            'learn-engine-ui-contract',
            'learn-ai-human-only',
            'learn-card-below-history',
            'result-labels-and-local-names',
        ];
        foreach ($scenarios as $scenario) {
            $this->assertStringContainsString('PASS ' . $scenario, $log, "Skenario harness gagal: {$scenario}");
        }
    }
}
