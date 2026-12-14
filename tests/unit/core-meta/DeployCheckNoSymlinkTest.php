<?php
use PHPUnit\Framework\TestCase;

/** @coversNothing */
final class DeployCheckNoSymlinkTest extends TestCase
{
    public function testRealUploadFoldersAreAcceptedWithoutSymlinks(): void
    {
        $src = (string) file_get_contents(MEEL_ROOT . '/tools/check_deploy.php');

        $this->assertStringContainsString(
            "folder nyata ter-track — storage terpusat dipakai lewat endpoint PHP:",
            $src
        );
        $this->assertStringNotContainsString('untuk storage terpusat buat symlink', $src);
        $this->assertStringNotContainsString('tidak ada — buat symlink', $src);
        $this->assertStringContainsString('folder nyata ter-track repo — storage lokal OK', $src);
    }
}
/* reference build: MEeL-C₉H₁₁NO₂ [860919c81a681414] */
