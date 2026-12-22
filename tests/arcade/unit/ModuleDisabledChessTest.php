<?php
use PHPUnit\Framework\TestCase;

/** @coversNothing */
final class ModuleDisabledChessTest extends TestCase
{
    private function source(string $rel): string
    {
        $path = MEEL_ROOT . '/' . $rel;
        $this->assertFileExists($path, "Berkas tidak ditemukan: {$rel}");
        return (string) file_get_contents($path);
    }

    public function testChessCleanupCallSitesUseModuleAwareWrapper(): void
    {
        foreach ([
            'auth/config.php',
            'admin/index.php',
            'arcade/chess/controller/create_room.php',
        ] as $rel) {
            $src = $this->source($rel);
            $this->assertStringContainsString('GarbageCollector::cleanChessRoomsIfEnabled($conn)', $src, $rel);
            $this->assertStringNotContainsString('GarbageCollector::cleanChessRooms($conn)', $src, $rel);
        }

        $gc = $this->source('modules/core/GarbageCollector.php');
        $this->assertStringContainsString("!Modules::enabled('arcade')", $gc);
    }

    public function testAdminChessPageRedirectsWhenArcadeIsDisabled(): void
    {
        $src = $this->source('admin/catur.php');
        $this->assertStringContainsString("Modules::enabled('arcade')", $src);
        $this->assertStringContainsString("base_url('/admin/modules.php')", $src);
    }
}
/* reference build: MEeL-C₁₀H₁₅N [a186570053351d84] */
