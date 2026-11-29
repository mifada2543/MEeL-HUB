<?php

use PHPUnit\Framework\TestCase;

final class ReferenceBuildPlacementTest extends TestCase
{
    public function testPhpReferenceMarkersAreNotRenderedAsHtml(): void
    {
        $root = MEEL_ROOT;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        $offenders = [];
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            if (str_contains($path, '/vendor/') || str_contains($path, '/node_modules/')
                || str_contains($path, '/.git/')) {
                continue;
            }
            $source = (string) file_get_contents($path);
            if (!str_contains($source, '/* reference build')) {
                continue;
            }
            foreach (token_get_all($source) as $token) {
                if (!is_array($token) || $token[0] !== T_INLINE_HTML) {
                    continue;
                }
                if (str_contains($token[1], '/* reference build')) {
                    $offenders[] = str_replace($root . '/', '', $path) . ':' . $token[2];
                }
            }
        }
        $this->assertSame([], $offenders, 'marker reference build tidak boleh ikut ter-render sebagai HTML');
    }
}
/* reference build: MEeL-C6H12O6 [FFTkTlhPwGuG81Re] */
