<?php
/* reference build: MEeL-C₄H₉NO₂ [eab1e6c354762097] */
use PHPUnit\Framework\TestCase;

/** @coversNothing */
final class TangkapPukulGameTest extends TestCase
{
    private const RUNTIME_FILES = [
        'arcade/tangkap-pukul/index.html',
        'arcade/tangkap-pukul/costumes.html',
        'arcade/tangkap-pukul/assets/css/index.css',
        'arcade/tangkap-pukul/assets/js/audio.js',
        'arcade/tangkap-pukul/assets/js/config.js',
        'arcade/tangkap-pukul/assets/js/costumes.js',
        'arcade/tangkap-pukul/assets/js/difficulty.js',
        'arcade/tangkap-pukul/assets/js/game.js',
        'arcade/tangkap-pukul/assets/js/index.js',
        'arcade/tangkap-pukul/assets/js/input.js',
        'arcade/tangkap-pukul/assets/js/scoring.js',
        'arcade/tangkap-pukul/assets/js/skins.js',
        'arcade/tangkap-pukul/assets/js/spawner.js',
        'arcade/tangkap-pukul/assets/js/storage.js',
        'arcade/tangkap-pukul/assets/js/ui.js',
    ];

    private function source(string $relative): string
    {
        $path = MEEL_ROOT . '/' . $relative;
        $this->assertFileExists($path, "Berkas tidak ditemukan: {$relative}");
        return (string) file_get_contents($path);
    }

    public function testCatalogEntryMatchesApprovedIntegration(): void
    {
        $catalog = $this->source('arcade/index.php');
        $entry = '';
        foreach (explode("\n", $catalog) as $line) {
            if (str_contains($line, '"id" => 10')) {
                $entry = $line;
                break;
            }
        }

        $this->assertNotSame('', $entry, 'Entri katalog id=10 harus ada.');
        $this->assertStringContainsString('"title" => "Tangkap Pukul"', $entry);
        $this->assertStringContainsString('"developer" => "MEeL Teams"', $entry);
        $this->assertStringContainsString('"year" => 2026', $entry);
        $this->assertStringContainsString('"category" => "Rhythm"', $entry);
        $this->assertStringContainsString('"controls" => "Mouse, Tap & 1-9 Keys"', $entry);
        $this->assertStringContainsString('"maxPlayers" => "1 Players"', $entry);
        $this->assertStringContainsString('"rating" => 4.8', $entry);
        $this->assertStringContainsString('"favorite" => false', $entry);
        $this->assertStringContainsString('"image" => "tangkap-pukul/assets/img/logo.svg"', $entry);
        $this->assertStringContainsString('"play_url" => "tangkap-pukul/"', $entry);
        $this->assertStringContainsString('"imageFit" => "contain"', $entry);
        $this->assertStringContainsString("meel_t('arcade.hub.game_10')", $entry);
        $this->assertStringContainsString('tikus', strtolower($this->source('lang/id/arcade.php')));

        preg_match_all('/"id"\s*=>\s*(\d+)/', $catalog, $matches);
        $this->assertSame(range(1, 10), array_map('intval', $matches[1]));

        $this->assertStringContainsString(
            "(\$game['imageFit'] ?? 'cover') === 'contain'",
            $catalog,
            'Kartu katalog harus memakai contain untuk logo persegi.'
        );
        $this->assertStringContainsString(
            'g.imageFit === "contain"',
            $catalog,
            'Modal katalog harus memakai contain untuk logo persegi.'
        );
    }

    public function testRuntimeFilesAssetsAndMarkersInstalled(): void
    {
        foreach (self::RUNTIME_FILES as $relative) {
            $content = $this->source($relative);
            $hash = substr(md5($relative), 0, 16);
            $this->assertSame(1, substr_count($content, 'reference build: MEeL-'), $relative);
            $this->assertStringContainsString('[' . $hash . ']', $content, $relative);

            if (str_ends_with($relative, '.js') || str_ends_with($relative, '.css')) {
                $firstLine = preg_split('/\R/', $content)[0] ?? '';
                $this->assertStringStartsWith('/* reference build: MEeL-', $firstLine, $relative);
            }
        }

        $assets = [
            'LICENSE',
            'assets/img/logo.svg',
            'assets/img/favicon.svg',
            'assets/img/icons/ic-arrow-up.svg',
            'assets/img/icons/ic-check.svg',
            'assets/img/icons/ic-lock.svg',
            'assets/img/icons/ic-preview.svg',
            'assets/img/icons/ic-sparkles.svg',
            'assets/img/icons/ic-trophy.svg',
            'assets/img/accessories/antenna.svg',
            'assets/img/accessories/crown.svg',
            'assets/img/accessories/flame.svg',
            'assets/img/accessories/fuse.svg',
            'assets/img/accessories/gem.svg',
            'assets/img/accessories/hat.svg',
            'assets/img/accessories/headband.svg',
            'assets/img/accessories/knife.svg',
            'assets/img/accessories/skull.svg',
            'assets/img/accessories/star.svg',
            'assets/img/accessories/tie.svg',
        ];
        foreach ($assets as $relative) {
            $this->assertFileExists(MEEL_ROOT . '/arcade/tangkap-pukul/' . $relative);
        }
        foreach (['package.json', 'README.md', 'Gemfile', '_config.yml', 'tests'] as $devArtifact) {
            $this->assertFileDoesNotExist(MEEL_ROOT . '/arcade/tangkap-pukul/' . $devArtifact);
        }
    }

    public function testPagesUseSharedAssetsMetadataAndArcadeBackLinks(): void
    {
        foreach (['index.html', 'costumes.html'] as $page) {
            $html = $this->source('arcade/tangkap-pukul/' . $page);
            $this->assertStringContainsString('<html lang="id">', $html);
            $this->assertStringContainsString('rel="manifest" href="../../assets/manifest.json"', $html);
            $this->assertStringContainsString('rel="icon" type="image/png" href="../../assets/MEeL.png"', $html);
            $this->assertStringContainsString('href="../../assets/css/tailwind.min.css"', $html);
            $this->assertStringContainsString('href="../../assets/css/font.css"', $html);
            $this->assertStringContainsString('href="assets/css/index.css"', $html);
            $this->assertStringContainsString('property="og:image" content="https://meel.my.id/assets/og-image.png"', $html);
            $this->assertStringContainsString('name="theme-color" content="#080b11"', $html);
            $this->assertStringContainsString('<header class="game-topbar">', $html);
            $this->assertMatchesRegularExpression(
                '/<a class="game-back" href="\.\.\/" aria-label="Kembali ke MEeL Arcade">/',
                $html,
                "{$page} harus punya tautan kembali ke Arcade."
            );
            $this->assertStringNotContainsString('#ffd98a', $html);
        }

        $index = $this->source('arcade/tangkap-pukul/index.html');
        $this->assertStringContainsString('<title>MEeL — Tangkap Pukul</title>', $index);
        $this->assertStringContainsString('property="og:url" content="https://meel.my.id/arcade/tangkap-pukul/"', $index);
        $this->assertStringContainsString('property="og:title" content="MEeL — Tangkap Pukul"', $index);

        $costumes = $this->source('arcade/tangkap-pukul/costumes.html');
        $this->assertStringContainsString('<title>MEeL — Kostum Tikus | Tangkap Pukul</title>', $costumes);
        $this->assertStringContainsString('href="index.html"', $costumes);
    }

    public function testThemeUsesArcadeDarkPalette(): void
    {
        $css = $this->source('arcade/tangkap-pukul/assets/css/index.css');
        $this->assertStringContainsString('#080b11', $css);
        $this->assertStringContainsString('#0f172a', $css);
        $this->assertStringContainsString('#ec4899', $css);
        $this->assertStringContainsString('#3b82f6', $css);
        $this->assertStringContainsString('.game-topbar', $css);
        $this->assertStringContainsString('.game-back', $css);
        $this->assertStringNotContainsString('#fff1c4', $css);
        $this->assertStringNotContainsString('#d4471f', $css);
        $this->assertStringNotContainsString('Trebuchet MS', $css);
    }

    public function testScoringRemainsLocalStorageOnly(): void
    {
        $storage = $this->source('arcade/tangkap-pukul/assets/js/storage.js');
        $this->assertStringContainsString("const PREFIX = 'whack.';", $storage);
        $this->assertStringNotContainsString('fetch(', $storage);
        foreach (self::RUNTIME_FILES as $relative) {
            if (!str_ends_with($relative, '.js')) {
                continue;
            }
            $this->assertStringNotContainsString('fetch(', $this->source($relative), $relative);
        }
    }

    public function testDocumentationReflectsTenthGame(): void
    {
        $this->assertStringContainsString('10 mini-game:', $this->source('README.md'));
        $this->assertStringContainsString('<strong>Tangkap Pukul</strong>', $this->source('README.md'));
        $this->assertStringContainsString('10 mini-games:', $this->source('README-en.md'));
        $this->assertStringContainsString('<strong>Tangkap Pukul</strong>', $this->source('README-en.md'));

        $modulesId = $this->source('docs/id/modules.md');
        $this->assertStringContainsString('menyediakan **10 game** — 8 game', $modulesId);
        $this->assertStringContainsString('| Tangkap Pukul | `arcade/tangkap-pukul/` | Statis |', $modulesId);

        $modulesEn = $this->source('docs/en/modules.md');
        $this->assertStringContainsString('provides **10 games** — 8 static', $modulesEn);
        $this->assertStringContainsString('| Tangkap Pukul | `arcade/tangkap-pukul/` | Static |', $modulesEn);

        $arcadeId = $this->source('docs/id/arcade-optional.md');
        $this->assertStringContainsString('Arcade (10 mini-game:', $arcadeId);
        $this->assertStringContainsString('Tangkap Pukul', $arcadeId);
        $this->assertStringContainsString('9 halaman game', $arcadeId);

        $arcadeEn = $this->source('docs/en/arcade-optional.md');
        $this->assertStringContainsString('Arcade (10 mini-games:', $arcadeEn);
        $this->assertStringContainsString('Tangkap Pukul', $arcadeEn);
        $this->assertStringContainsString('9 game pages', $arcadeEn);

        $admin = $this->source('admin/modules.php');
        $this->assertStringContainsString("meel_t('admin.modules_page.arcade_desc')", $admin);
        $adminLang = $this->source('lang/id/admin.php');
        $this->assertStringContainsString('Koleksi 10 mini-game', $adminLang);
        $this->assertStringContainsString('Tangkap Pukul', $adminLang);

        $changelog = $this->source('CHANGELOG-arcade.md');
        $this->assertStringContainsString('(10 game:', $changelog);
        $this->assertStringContainsString('**Tangkap Pukul:**', $changelog);
    }

    public function testGitignoreAllowsCostumesPage(): void
    {
        $gitignore = $this->source('.gitignore');
        $this->assertStringContainsString("!arcade/tangkap-pukul/costumes.html\n", $gitignore);
    }

    public function testLocalSitemapIncludesGameWhenPresent(): void
    {
        $path = MEEL_ROOT . '/sitemap.php';
        if (!is_file($path)) {
            $this->markTestSkipped('sitemap.php lokal tidak tersedia.');
        }
        $this->assertStringContainsString("'tangkap-pukul'", (string) file_get_contents($path));
    }
}
