<?php
/* reference build: MEeL-C₄H₉NO₂ [07e64869b0705930] */
use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/transcoder/FfmpegUtils.php';

/** @coversNothing */
class EncGpuQsvTest extends TestCase
{
    private string $dir;
    private $encoder;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/meel_qsv_' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->encoder = new class {
            use FfmpegUtils;
            public string $bin = '/bin/true';
            protected function encgpuQsvBin(): string { return $this->bin; }
            public function encode(string $input, callable $runner): string
            {
                return $this->runEncGpuQsv($input, $runner);
            }
        };
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testPassesScriptAndInputAsSeparateArguments(): void
    {
        $input = $this->dir . '/input with spaces.mp4';
        $output = $this->dir . '/input with spaces_gpu-qsv.mp4';
        file_put_contents($output, 'stale');
        $result = $this->encoder->encode($input, function (array $args) use ($input, $output): int {
            $this->assertSame(['/bin/true', $input], $args);
            $this->assertFileDoesNotExist($output);
            file_put_contents($output, 'encoded');
            return 0;
        });
        $this->assertSame($output, $result);
        $this->assertSame('encoded', file_get_contents($output));
    }

    public function testFailedRunnerRemovesPartialOutput(): void
    {
        $output = $this->dir . '/input_gpu-qsv.mp4';
        $result = $this->encoder->encode($this->dir . '/input.mp4', function () use ($output): int {
            file_put_contents($output, 'partial');
            return 124;
        });
        $this->assertSame('', $result);
        $this->assertFileDoesNotExist($output);
    }

    public function testSuccessWithoutOutputIsRejected(): void
    {
        $this->assertSame('', $this->encoder->encode($this->dir . '/input.mp4', fn() => 0));
    }

    public function testMissingScriptDoesNotCallRunner(): void
    {
        $this->encoder->bin = $this->dir . '/missing';
        $this->assertSame('', $this->encoder->encode($this->dir . '/input.mp4', function (): int {
            $this->fail('Runner must not run when script is missing.');
            return 0;
        }));
    }
}
