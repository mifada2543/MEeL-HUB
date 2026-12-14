<?php
/* reference build: MEeL-C₃H₇NO₂S [eebb741eb66d7b43] */

use PHPUnit\Framework\TestCase;

final class VideoRepairRequestTest extends TestCase
{
    private DbTestHelper $dbHelper;
    private mysqli $conn;
    private VideoRepairService $service;

    protected function setUp(): void
    {
        DbTestHelper::skipIfUnavailable();
        require_once MEEL_ROOT . '/modules/transcoder/VideoRepairService.php';
        require_once MEEL_ROOT . '/modules/core/Notification.php';
        $this->dbHelper = new DbTestHelper();
        $this->conn = $this->dbHelper->getConnection();
        $this->service = new VideoRepairService($this->conn);
    }

    protected function tearDown(): void
    {
        if (isset($this->dbHelper)) {
            $this->dbHelper->rollback();
        }
    }

    private function insertVideo(int $ownerId = DbTestHelper::MEMBER_USER_ID): int
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO video (title, description, filename, thumbnail, user_id, encode_status, repair_note)
             VALUES ('Repair request test', '', 'video/repair-request-test/repair-request-test.m3u8', '', ?, 'needs_repair', 'test')"
        );
        $stmt->bind_param('i', $ownerId);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    }

    private function videoState(int $id): array
    {
        $stmt = $this->conn->prepare(
            'SELECT repair_request_status, repair_requested_by, repair_requested_at, repair_admin_comment, repair_completed_at FROM video WHERE id = ?'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    private function notifications(int $userId): array
    {
        return Notification::getList($this->conn, $userId, 50, 'system');
    }

    public function testUploaderCanRequestPendingRepairAndCancelOnlyWhilePending(): void
    {
        $id = $this->insertVideo();
        $requested = $this->service->requestRepair($id, DbTestHelper::MEMBER_USER_ID, false);

        $this->assertTrue($requested['ok']);
        $this->assertSame('pending', $requested['status']);
        $this->assertSame('pending', $this->videoState($id)['repair_request_status']);
        $this->assertSame((string)DbTestHelper::MEMBER_USER_ID, (string)$this->videoState($id)['repair_requested_by']);
        $this->assertNotEmpty($this->videoState($id)['repair_requested_at']);

        $notices = $this->notifications(DbTestHelper::MEMBER_USER_ID);
        $this->assertNotEmpty($notices);
        $this->assertStringContainsString('Menunggu antrean', $notices[0]['title'] . ' ' . $notices[0]['message']);
        $this->assertSame($id, (int)$notices[0]['related_id']);
        $this->assertSame('video', $notices[0]['related_slug']);

        $this->assertTrue($this->service->cancelRepairRequest($id, DbTestHelper::MEMBER_USER_ID, false));
        $this->assertSame('cancelled', $this->videoState($id)['repair_request_status']);
    }

    public function testCannotRequestOrCancelAnotherUploaderVideo(): void
    {
        $id = $this->insertVideo(DbTestHelper::ADMIN2_USER_ID);
        $this->assertFalse($this->service->requestRepair($id, DbTestHelper::MEMBER_USER_ID, false)['ok']);
    }

    public function testCancellationIsRejectedOnceProcessing(): void
    {
        $id = $this->insertVideo();
        $this->service->requestRepair($id, DbTestHelper::MEMBER_USER_ID, false);
        $this->assertTrue($this->service->markRepairRequestProcessing($id, DbTestHelper::ADMIN_USER_ID));
        $this->assertSame('processing', $this->videoState($id)['repair_request_status']);

        $notices = $this->notifications(DbTestHelper::MEMBER_USER_ID);
        $processing = array_values(array_filter($notices, static fn($n): bool => str_contains($n['title'] . $n['message'], 'Sedang diproses')));
        $this->assertNotEmpty($processing);
        $this->assertFalse($this->service->cancelRepairRequest($id, DbTestHelper::MEMBER_USER_ID, false));
        $this->assertSame('processing', $this->videoState($id)['repair_request_status']);
    }

    public function testCompletedRepairSendsVerifyVideoCommentToUploader(): void
    {
        $id = $this->insertVideo();
        $this->service->requestRepair($id, DbTestHelper::MEMBER_USER_ID, false);
        $this->service->markRepairRequestProcessing($id, DbTestHelper::ADMIN_USER_ID);

        $reason = 'Segmen HEVC valid; audio dan subtitle sesuai.';
        $this->assertTrue($this->service->markRepairRequestCompleted($id, DbTestHelper::ADMIN_USER_ID, $reason));
        $state = $this->videoState($id);
        $this->assertSame('completed', $state['repair_request_status']);
        $this->assertSame($reason, $state['repair_admin_comment']);
        $this->assertNotEmpty($state['repair_completed_at']);

        $notices = $this->notifications(DbTestHelper::MEMBER_USER_ID);
        $matches = array_values(array_filter($notices, static fn($n): bool => $n['message'] === 'Verify video: ' . $reason));
        $this->assertNotEmpty($matches);
        $this->assertStringContainsString('Selesai', $matches[0]['title'] . ' ' . $matches[0]['message']);
    }
}
