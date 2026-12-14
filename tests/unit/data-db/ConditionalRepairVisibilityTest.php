<?php
/* reference build: MEeL-C₁₀H₁₅N [0146877970ddfcbc] */

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/media/MediaLibrary.php';
require_once MEEL_ROOT . '/modules/media/SearchEngine.php';
require_once MEEL_ROOT . '/modules/transcoder/VideoRepairService.php';
require_once MEEL_ROOT . '/modules/core/helpers/storage_repair.php';

final class ConditionalRepairVisibilityTest extends TestCase
{
    private DbTestHelper $db;
    private MediaLibrary $library;
    private int $id;
    private int $owner;

    protected function setUp(): void
    {
        DbTestHelper::skipIfUnavailable();
        $this->db = new DbTestHelper();
        $conn = $this->db->getConnection();
        $this->library = new MediaLibrary($conn);
        $this->owner = DbTestHelper::MEMBER_USER_ID;
        $stmt = $conn->prepare(
            "INSERT INTO video (title, description, filename, thumbnail, user_id, encode_status, repair_request_status)
             VALUES ('Conditional repair visibility', '', 'video/conditional-repair/conditional-repair.m3u8', '', ?, 'ok', 'idle')"
        );
        $stmt->bind_param('i', $this->owner);
        $stmt->execute();
        $this->id = (int)$stmt->insert_id;
        $stmt->close();
        $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
    }

    protected function tearDown(): void
    {
        unset($_SESSION['user_id']);
        if (isset($this->db)) {
            $this->db->rollback();
        }
    }

    private function setRequestStatus(string $status): void
    {
        $stmt = $this->db->getConnection()->prepare('UPDATE video SET repair_request_status = ? WHERE id = ?');
        $stmt->bind_param('si', $status, $this->id);
        $stmt->execute();
        $stmt->close();
    }

    /** @return int[] */
    private function visibleIds(): array
    {
        $result = $this->library->getVideos(1000, 0);
        $ids = [];
        while ($row = $result->fetch_assoc()) $ids[] = (int)$row['id'];
        return $ids;
    }

    private function visibleCount(): int
    {
        return $this->library->countVideos();
    }

    public function testPendingAndProcessingHideFromOthersButNotOwnerUntilRepairCloses(): void
    {
        $idleCount = $this->visibleCount();
        $this->assertContains($this->id, $this->visibleIds());

        foreach (['pending', 'processing'] as $status) {
            $this->setRequestStatus($status);
            $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
            $this->assertNotContains($this->id, $this->visibleIds(), $status . ' hidden for other user');
            $this->assertSame($idleCount - 1, $this->visibleCount(), $status . ' count hidden for other user');

            $_SESSION['user_id'] = $this->owner;
            $this->assertContains($this->id, $this->visibleIds(), $status . ' visible for uploader');
            $this->assertSame($idleCount, $this->visibleCount(), $status . ' count visible for uploader');

            $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
        }

        foreach (['cancelled', 'completed', 'idle'] as $status) {
            $this->setRequestStatus($status);
            $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
            $this->assertContains($this->id, $this->visibleIds(), $status . ' visible');
            $this->assertSame($idleCount, $this->visibleCount(), $status . ' count visible');
        }
    }

    public function testSearchExcludesHiddenVideoForOthersButKeepsItForOwner(): void
    {
        $this->setRequestStatus('pending');
        $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
        $this->assertSame(0, $this->library->countSearchVideo('Conditional repair visibility', 0, true));
        $result = $this->library->searchVideo('Conditional repair visibility', 0, false, 0, 50, true);
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $ids = array_map(static fn($row): int => (int)$row['id'], $rows);
        $this->assertNotContains($this->id, $ids);

        $_SESSION['user_id'] = $this->owner;
        $this->assertGreaterThan(0, $this->library->countSearchVideo('Conditional repair visibility', 0, true));
    }

    public function testRequestRepairHidesAndCancelRestoresWithoutCrossViewerCacheLeaks(): void
    {
        $service = new VideoRepairService($this->db->getConnection());
        $engine = new SearchEngine($this->db->getConnection());
        $params = [
            'query' => 'Conditional repair visibility',
            'exclude' => 0,
            'offset' => 0,
            'sidebar' => false,
            'valid' => true,
        ];
        /** @return int[] */
        $ids = static function (array $result): array {
            return array_map(static fn(array $row): int => (int)$row['id'], $result['results']);
        };

        $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
        $this->assertContains($this->id, $ids($engine->searchVideo($params)));
        $_SESSION['user_id'] = $this->owner;
        $this->assertContains($this->id, $ids($engine->searchVideo($params)));

        $this->assertTrue($service->requestRepair($this->id, $this->owner)['ok']);

        $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
        $this->assertNotContains($this->id, $ids($engine->searchVideo($params)));
        $_SESSION['user_id'] = $this->owner;
        $this->assertContains($this->id, $ids($engine->searchVideo($params)));

        $this->assertTrue($service->cancelRepairRequest($this->id, $this->owner));
        $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
        $this->assertContains($this->id, $ids($engine->searchVideo($params)));
    }

    public function testStreamFindsPlaylistWhenPlaylistNameDiffersFromFolder(): void
    {
        $this->setRequestStatus('pending');
        $conn = $this->db->getConnection();
        $filename = 'video/conditional-repair/different.m3u8';
        $stmt = $conn->prepare('UPDATE video SET filename = ? WHERE id = ?');
        $stmt->bind_param('si', $filename, $this->id);
        $stmt->execute();
        $stmt->close();

        $previousConn = $GLOBALS['conn'] ?? null;
        $GLOBALS['conn'] = $conn;
        try {
            $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
            $this->assertFalse(meel_video_repair_stream_allowed('video/conditional-repair/different_000.ts'));
            $_SESSION['user_id'] = $this->owner;
            $this->assertTrue(meel_video_repair_stream_allowed('video/conditional-repair/different_000.ts'));
        } finally {
            if ($previousConn === null) unset($GLOBALS['conn']); else $GLOBALS['conn'] = $previousConn;
        }
    }

    public function testStreamBlocksPendingOrProcessingForOthersButAllowsUploader(): void
    {
        $this->setRequestStatus('pending');
        $m3u8 = 'video/conditional-repair/conditional-repair.m3u8';
        $segment = 'video/conditional-repair/conditional-repair_000.ts';
        $previousConn = $GLOBALS['conn'] ?? null;
        $GLOBALS['conn'] = $this->db->getConnection();

        try {
            $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
            $this->assertFalse(meel_video_repair_stream_allowed($m3u8));
            $this->assertFalse(meel_video_repair_stream_allowed($segment));

            $_SESSION['user_id'] = $this->owner;
            $this->assertTrue(meel_video_repair_stream_allowed($m3u8));
            $this->assertTrue(meel_video_repair_stream_allowed($segment));

            $this->setRequestStatus('processing');
            $_SESSION['user_id'] = DbTestHelper::REGULAR_USER_ID;
            $this->assertFalse(meel_video_repair_stream_allowed($m3u8));
        } finally {
            if ($previousConn === null) unset($GLOBALS['conn']); else $GLOBALS['conn'] = $previousConn;
        }
    }
}
