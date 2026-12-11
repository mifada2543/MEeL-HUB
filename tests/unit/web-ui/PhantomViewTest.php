<?php
use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/tests/unit/support/MysqlFake.php';
require_once MEEL_ROOT . '/controllers/api/WatchController.php';

/**
 * @coversNothing
 */
class PhantomViewTest extends TestCase
{
    protected function tearDown(): void
    {
        $_POST = [];
        parent::tearDown();
    }

    /**
     * Pasang MediaViewer spy pada controller. Kita menguji orkestrasi controller:
     * kapan recordView() dipanggil, bukan SQL internal MediaViewer (sudah diuji di MediaViewerTest).
     */
    private function injectSpyViewer(AbstractWatchController $ctrl, ?array $mediaRow): stdClass
    {
        $counter = new stdClass();
        $counter->calls = 0;

        $viewer = $this->createMock(MediaViewer::class);
        $viewer->method('getMediaData')->willReturn($mediaRow);
        $viewer->method('recordView')->willReturnCallback(static function () use ($counter) {
            $counter->calls++;
            return true;
        });

        $prop = new \ReflectionProperty(AbstractWatchController::class, 'viewer');
        $prop->setAccessible(true);
        $prop->setValue($ctrl, $viewer);
        return $counter;
    }

    public function testHandleRequestDoesNotLogPhantomViewForMissingVideoId(): void
    {
        $_POST = [];
        $ctrl = new VideoWatchController(new FakeMysqli(), null, 387); // id 387 tidak punya baris video
        $counter = $this->injectSpyViewer($ctrl, null);

        $ctrl->handleRequest();

        $this->assertSame(
            0,
            $counter->calls,
            'handleRequest() tidak boleh memanggil recordView() sebelum keberadaan media dikonfirmasi.'
        );
    }

    public function testRequireMediaStillLogsViewForExistingVideoId(): void
    {
        $_POST = [];
        $ctrl = new VideoWatchController(new FakeMysqli(), null, 7);
        $counter = $this->injectSpyViewer($ctrl, ['id' => '7', 'title' => 'Video']);

        $ctrl->requireMedia();

        $this->assertSame(
            1,
            $counter->calls,
            'Video yang benar-benar ada tetap harus mencatat view seperti sebelumnya.'
        );
    }

    public function testMusicRequireMediaStillLogsViewForExistingId(): void
    {
        $_POST = [];
        $ctrl = new MusicWatchController(new FakeMysqli(), null, 9, 3);
        $counter = $this->injectSpyViewer($ctrl, ['id' => '9', 'title' => 'Lagu']);

        $ctrl->requireMedia();

        $this->assertSame(1, $counter->calls, 'MusicWatchController juga tetap harus mencatat view.');
    }

    public function testRecordViewLivesAfterMediaCheckInBothControllers(): void
    {
        $src = (string) file_get_contents(MEEL_ROOT . '/controllers/api/WatchController.php');

        $handle = $this->methodBody($src, 'handleRequest');
        $this->assertStringNotContainsString(
            'recordView',
            $handle,
            'recordView() tidak lagi dipanggil dari handleRequest().'
        );

        foreach (['VideoWatchController', 'MusicWatchController'] as $class) {
            $require = $this->methodBody($this->classBody($src, $class), 'requireMedia');
            $this->assertStringContainsString(
                '$this->viewer->recordView();',
                $require,
                "$class::requireMedia() harus memanggil recordView()."
            );

            $assignPos = strpos($require, '$this->mediaData = $v;');
            $recordPos = strpos($require, '$this->viewer->recordView();');
            $this->assertNotFalse($assignPos, "$class harus menyimpan data media terlebih dahulu.");
            $this->assertNotFalse($recordPos);
            $this->assertGreaterThan(
                $assignPos,
                $recordPos,
                "$class::requireMedia() hanya boleh mencatat view setelah media ditemukan."
            );
        }
    }

    private function classBody(string $src, string $class): string
    {
        $needle = 'class ' . $class;
        $pos = strpos($src, $needle);
        $this->assertNotFalse($pos, "Class $class tidak ditemukan.");
        return $this->braceBody($src, $pos + strlen($needle));
    }

    private function methodBody(string $src, string $method): string
    {
        $pattern = '/function\s+' . preg_quote($method, '/') . '\s*\([^)]*\)\s*(?::\s*[^\{]+)?\{/';
        if (!preg_match($pattern, $src, $m, PREG_OFFSET_CAPTURE)) {
            $this->fail("Method $method() tidak ditemukan.");
        }
        return $this->braceBody($src, $m[0][1] + strlen($m[0][0]) - 1);
    }

    private function braceBody(string $src, int $openPos): string
    {
        $open = strpos($src, '{', $openPos);
        $this->assertNotFalse($open);
        $depth = 1;
        $len = strlen($src);
        for ($i = $open + 1; $i < $len && $depth > 0; $i++) {
            if ($src[$i] === '{') {
                $depth++;
            } elseif ($src[$i] === '}') {
                $depth--;
            }
        }
        $this->assertSame(0, $depth, 'Badan tidak seimbang.');
        return substr($src, $open + 1, $i - $open - 2);
    }
}
/* reference build: MEeL-C8H11NO2 [phantom-view-test] */
