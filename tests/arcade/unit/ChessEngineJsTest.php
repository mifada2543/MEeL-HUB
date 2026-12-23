<?php
/* reference build: MEeL-C₅H₅N₅O [855140b6688d32f2] */
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class ChessEngineJsTest extends TestCase
{
    public function testChessEngineHarness(): void
    {
        if (!is_file(MEEL_ROOT . '/arcade/chess/assets/model-chess/meel-default/engine.js')) {
            $this->markTestSkipped('Modul arcade chess tidak terpasang.');
        }
        exec('node --version 2>&1', $version, $available);
        if ($available !== 0) {
            $this->markTestSkipped('Node.js tidak tersedia di lingkungan ini.');
        }
        $harness = MEEL_ROOT . '/tests/arcade/js/chess-engine.harness.js';
        exec('node ' . escapeshellarg($harness) . ' 2>&1', $output, $exit);
        $log = implode("\n", $output);
        $decoded = json_decode($output ? (string) end($output) : '', true);
        $this->assertIsArray($decoded, 'Output harness bukan JSON: ' . $log);
        $this->assertSame(0, $decoded['fail'] ?? null, $log);

        $scenarios = [
            'perft-start',
            'perft-kiwipete',
            'ai-mate-in-1',
            'ai-free-queen',
            'ai-legal-each-level',
            'castling-through-check',
            'en-passant',
            'promotion',
            'draw-status',
            'zobrist-incremental',
            'search-tt',
            'search-null-move',
            'search-lmr',
            'search-killer-history',
            'ai-expert-depth',
            'ai-easy-pool',
            'promotion-validation',
            'fen-export',
            'eval-pawn-structure',
            'eval-king-safety',
            'eval-mobility',
            'ai-search-score',
            'search-pvs',
            'tt-verification',
            'search-node-limit',
            'see-exchange',
            'see-ordering',
            'search-aspiration',
            'ai-easy-window',
            'ai-hard-deadline',
            'ai-repetition-root',
            'ai-difficulty-depth',
            'ai-opening-book',
        ];
        foreach ($scenarios as $scenario) {
            $this->assertStringContainsString('PASS ' . $scenario, $log, "Skenario harness gagal: {$scenario}");
        }
    }
}
