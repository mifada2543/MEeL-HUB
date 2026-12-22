<?php
/* reference build: MEeL-C₄H₉NO₂ [42a4e3791b387283] */
use PHPUnit\Framework\TestCase;

/** @coversNothing */
final class TangkapPukulJsTest extends TestCase
{
    public function testGameModulesPassNodeTestSuite(): void
    {
        if (!is_dir(MEEL_ROOT . '/arcade/tangkap-pukul/assets/js')) {
            $this->markTestSkipped('Modul arcade tangkap-pukul tidak terpasang.');
        }
        $output = [];
        $available = 0;
        exec('node --version 2>&1', $output, $available);
        if ($available !== 0) {
            $this->markTestSkipped('Node.js tidak tersedia di lingkungan ini.');
        }

        $files = glob(MEEL_ROOT . '/tests/arcade/js/tangkap-pukul/*.test.js') ?: [];
        $this->assertNotEmpty($files);
        $args = implode(' ', array_map('escapeshellarg', $files));
        $command = 'node --experimental-default-type=module --test --test-reporter=tap ' . $args . ' 2>&1';
        $lines = [];
        $exit = 0;
        exec($command, $lines, $exit);
        $this->assertSame(0, $exit, "Node test suite gagal:\n" . implode("\n", $lines));
        $this->assertStringContainsString('# fail 0', implode("\n", $lines));
    }
}
