<?php
/* reference build: MEeL-C₁₀H₁₂N₂O [3f61baec6de7a984] */

use PHPUnit\Framework\TestCase;

final class AdminRepairStatusSyncTest extends TestCase
{
    private function read(string $relative): string
    {
        return (string)file_get_contents(MEEL_ROOT . '/' . $relative);
    }

    public function testInvalidEncodingAndUploaderRequestAreSeparateButBothVisible(): void
    {
        $edit = $this->read('admin/edit-video.php');
        foreach ([
            '$encodeStatus',
            '$videoNeedsRepair',
            'encode_status',
        ] as $needle) {
            $this->assertStringContainsString($needle, $edit, 'Edit video harus menampilkan ' . $needle . '.');
        }
        $editLang = $this->read('lang/id/admin.php');
        foreach (['Status video:', 'Status permintaan uploader:', 'Video perlu perbaikan; siap meminta verifikasi admin.'] as $needle) {
            $this->assertStringContainsString($needle, $editLang, 'Katalog edit video harus memuat ' . $needle . '.');
        }

        $index = $this->read('admin/index.php');
        $this->assertStringContainsString('repair_request_status', $index);
        $this->assertStringContainsString("meel_te('admin.index_page.video_repair')", $index);
        $this->assertStringContainsString('Video Perlu Perbaikan', $this->read('lang/id/admin.php'));

        $data = $this->read('controllers/admin/admin_data.php');
        $this->assertStringContainsString('repair_request_status', $data);
    }

    public function testAdminStatsNeedsRepairIncludesInvalidHlsEvenWithoutUploaderRequest(): void
    {
        $stats = $this->read('admin/stats.php');
        $this->assertMatchesRegularExpression(
            '/needs_repair.*?\s*=>|needs_repair.*?Needs Repair/s',
            $stats
        );
        $this->assertStringContainsString("\$row['encode_status'] ?? 'ok'", $stats);
        $this->assertStringContainsString("encode_status IN ('needs_repair', 'repairing', 'failed')", $stats);
        $this->assertStringContainsString("repair_request_status IN ('pending', 'processing', 'completed')", $stats);
    }

    public function testNeedRepairAliasesAndExistingAdminPanelsRemainAvailable(): void
    {
        $stats = $this->read('admin/stats.php');
        foreach (['need-repair', 'need-repairs', 'need_repair', 'needs-repair', 'needs_repair'] as $alias) {
            $this->assertStringContainsString($alias, $stats, 'Alias filter dibutuhkan: ' . $alias);
        }

        $index = $this->read('admin/index.php');
        $this->assertStringContainsString('id="video_repair"', $index);
        $this->assertStringContainsString("meel_te('admin.index_page.video_repair')", $index);
        $this->assertStringContainsString('Video Perlu Perbaikan', $this->read('lang/id/admin.php'));
    }
}
