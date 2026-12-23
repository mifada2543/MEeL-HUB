<?php
/* reference build: MEeL-C₈H₁₁NO₂ [cafa520082e225b1] */
use PHPUnit\Framework\TestCase;

/** @coversNothing */
class ChessBootConfigTest extends TestCase
{
    protected function setUp(): void
    {
        if (!is_file(MEEL_ROOT . '/arcade/chess/controller/boot_config.php')) {
            $this->markTestSkipped('Modul arcade chess tidak terpasang.');
        }
        require_once MEEL_ROOT . '/arcade/chess/controller/boot_config.php';
    }

    /**
     * @dataProvider configProvider
     */
    public function testBootConfig(array $query, bool $loggedIn, array $expected): void
    {
        $actual = chess_boot_config($query, $loggedIn);
        foreach ($expected as $key => $value) {
            $this->assertSame($value, $actual[$key], "Kunci {$key}");
        }
    }

    public static function configProvider(): array
    {
        return [
            'default lokal' => [
                [],
                false,
                ['mode' => 'local', 'difficulty' => 'easy', 'lan' => false, 'room' => null, 'requiresLogin' => false],
            ],
            'bot hard' => [
                ['bot' => 'hard'],
                false,
                ['mode' => 'ai', 'difficulty' => 'hard', 'loggedIn' => false],
            ],
            'bot mudah alias' => [
                ['bot' => 'Mudah'],
                false,
                ['mode' => 'ai', 'difficulty' => 'easy'],
            ],
            'bot normal alias' => [
                ['bot' => 'normal'],
                false,
                ['mode' => 'ai', 'difficulty' => 'medium'],
            ],
            'bot sukar alias' => [
                ['bot' => 'sukar'],
                false,
                ['mode' => 'ai', 'difficulty' => 'hard'],
            ],
            'bot expert' => [
                ['bot' => 'expert'],
                false,
                ['mode' => 'ai', 'difficulty' => 'expert'],
            ],
            'bot ahli alias' => [
                ['bot' => 'Ahli'],
                false,
                ['mode' => 'ai', 'difficulty' => 'expert'],
            ],
            'bot master alias' => [
                ['bot' => 'master'],
                false,
                ['mode' => 'ai', 'difficulty' => 'expert'],
            ],
            'bot extreme' => [
                ['bot' => 'extreme'],
                false,
                ['mode' => 'ai', 'difficulty' => 'extreme'],
            ],
            'bot expert-upgrade' => [
                ['bot' => 'expert-upgrade'],
                false,
                ['mode' => 'ai', 'difficulty' => 'expert-upgrade'],
            ],
            'bot extreme-upgrade' => [
                ['bot' => 'extreme-upgrade'],
                false,
                ['mode' => 'ai', 'difficulty' => 'extreme-upgrade'],
            ],
            'bot berbahaya alias' => [
                ['bot' => 'Berbahaya'],
                false,
                ['mode' => 'ai', 'difficulty' => 'extreme'],
            ],
            'bot ekstrem alias' => [
                ['bot' => 'ekstrem'],
                false,
                ['mode' => 'ai', 'difficulty' => 'extreme'],
            ],
            'bot invalid fallback' => [
                ['bot' => 'grandmaster'],
                false,
                ['mode' => 'ai', 'difficulty' => 'easy'],
            ],
            'bot tanpa nilai' => [
                ['bot' => ''],
                false,
                ['mode' => 'ai', 'difficulty' => 'easy'],
            ],
            'lan menu kosong' => [
                ['lan' => ''],
                false,
                ['mode' => 'lan', 'lan' => true, 'room' => null, 'error' => null, 'requiresLogin' => true],
            ],
            'lan menu angka 1' => [
                ['lan' => '1'],
                true,
                ['mode' => 'lan', 'room' => null, 'requiresLogin' => false],
            ],
            'lan menu teks' => [
                ['lan' => 'menu'],
                true,
                ['mode' => 'lan', 'room' => null],
            ],
            'lan kode langsung' => [
                ['lan' => 'ab12cd'],
                true,
                ['mode' => 'lan', 'room' => 'AB12CD', 'error' => null],
            ],
            'lan kode dengan pemisah' => [
                ['lan' => 'ab-12 cd'],
                true,
                ['mode' => 'lan', 'room' => 'AB12CD'],
            ],
            'lan kode lewat parameter code' => [
                ['lan' => '1', 'code' => 'zz99yy'],
                true,
                ['mode' => 'lan', 'room' => 'ZZ99YY'],
            ],
            'lan kode invalid' => [
                ['lan' => '!!'],
                true,
                ['mode' => 'lan', 'room' => null, 'error' => 'Kode room tidak valid.'],
            ],
            'lan menang atas bot' => [
                ['lan' => '1', 'bot' => 'hard'],
                true,
                ['mode' => 'lan', 'difficulty' => 'easy', 'room' => null],
            ],
        ];
    }
}
