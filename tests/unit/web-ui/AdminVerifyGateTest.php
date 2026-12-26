<?php
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class AdminVerifyGateTest extends TestCase
{
    private function read(string $rel): string
    {
        $path = MEEL_ROOT . '/' . ltrim($rel, '/');
        $this->assertFileExists($path, "Berkas tidak ditemukan: {$rel}");
        return (string) file_get_contents($path);
    }

    public function testPanelPerbaikanTampilDanUiOrphanTetapUtuh(): void
    {
        $src = $this->read('admin/index.php');
        foreach (['id="video_repair"', "meel_te('admin.index_page.video_repair')", 'verify-video.php?id=', '$needs_repair_count'] as $needle) {
            $this->assertStringContainsString($needle, $src, "Dasbor harus memuat {$needle}.");
        }
        $this->assertStringContainsString('Video Perlu Perbaikan', $this->read('lang/id/admin.php'));
        foreach (['id="system_check"', 'clean_orphans', 'recheck_orphans'] as $needle) {
            $this->assertStringContainsString($needle, $src, "UI orphan tidak boleh dihapus: {$needle}.");
        }
    }

    public function testInlineEventAttributesEscapeJsonOutput(): void
    {
        foreach ([
            'admin/catur.php',
            'admin/partials/activity_log_log.php',
            'admin/partials/activity_log_uploads.php',
            'admin/partials/live-monitor-manage.php',
            'admin/user-management.php',
            'admin/verify-video.php',
            'drive/templates/file_grid.php',
            'music/upload.php',
            'music/view_playlist.php',
            'video/upload.php',
        ] as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bon(?:click|submit|change|input|keydown|load|error|focus|blur|mouseover|mouseout|dblclick)\s*=\s*["\'][^\n]*?<?=\s*json_encode\(/',
                $this->read($file),
                "Inline event attribute harus meng-escape json_encode(): {$file}"
            );
        }
    }

    public function testUploaderRepairRequestsAndAdminStatsEntryPoints(): void
    {
        $edit = $this->read('admin/edit-video.php');
        foreach (['request_video_repair', 'cancel_video_repair', '$is_owner', '$is_admin', 'admin.edit_video_page.repair_pending', 'admin.edit_video_page.repair_processing', 'admin.edit_video_page.repair_completed'] as $needle) {
            $this->assertStringContainsString($needle, $edit, 'Edit video harus memuat ' . $needle . '.');
        }

        $verify = $this->read('admin/verify-video.php');
        foreach (['repair-request-notice', 'admin.verify_video_page.requested_by', '$uploaderName', 'repair-rules', 'admin.verify_video_page.rules_title', 'mulai-proses', 'admin.verify_video_page.start_process', 'admin_reason', 'admin.verify_video_page.notify'] as $needle) {
            $this->assertStringContainsString($needle, $verify, 'Verify video harus memuat ' . $needle . '.');
        }
        $this->assertStringContainsString('name="repair_video_encode"', $verify);
        $this->assertMatchesRegularExpression('/id="mulai-proses"[\s\S]*?meel_te\(\'admin\.verify_video_page\.start_process\'\)\s*\?>\s*<\/button>/', $verify);

        $stats = $this->read('admin/stats.php');
        foreach (['needs_repair', 'chip_needs_repair', 'repair_request_status', 'repair_requested_by_name', 'verify-video?id=', "'pending', 'processing', 'completed'"] as $needle) {
            $this->assertStringContainsString($needle, $stats, 'Admin stats harus memuat ' . $needle . '.');
        }

        $index = $this->read('admin/index.php');
        $this->assertStringContainsString('id="video_repair"', $index, 'Admin index tetap menyimpan panel invalid HLS.');
    }

    public function testVerifyVideoRoutesAreRegistered(): void
    {
        require_once MEEL_ROOT . '/modules/core/Router.php';

        foreach (['admin/verify-video', 'admin/verify-video.php'] as $path) {
            $route = MeelRouter::routeFor($path);
            $this->assertIsArray($route, $path . ' harus memiliki rute.');
            $this->assertSame('admin/verify-video.php', $route['handler']);
        }
    }

    public function testVideoNeedsRepairTidakDimasukkanDaftarOrphan(): void
    {
        $src = $this->read('controllers/admin/admin_data.php');
        $this->assertMatchesRegularExpression(
            '/SELECT filename, thumbnail FROM video(?!\s*WHERE)/i',
            $src,
            'Scan orphan harus membaca semua baris video tanpa filter status.'
        );
        $this->assertStringContainsString(
            "encode_status IN ('needs_repair','repairing','failed')",
            $src,
            'Daftar perbaikan harus diambil terpisah dari scan orphan.'
        );
        $this->assertStringContainsString(
            'db_data[\'video_folders\'][$folder]',
            $src,
            'Folder video tetap didaftarkan sebagai milik DB agar tidak dihapus.'
        );
    }

    public function testGateHlsMengizinkanPanelVerifikasiSecaraSempit(): void
    {
        $src = $this->read('modules/core/helpers/storage_stream.php');
        $this->assertStringContainsString(
            '/admin/verify-video',
            $src,
            'Gate harus mengenali referer halaman verifikasi admin.'
        );
        $adminVerifyPattern = '#/admin/verify-video(?:\.php)?(?:[?\#]|/?$)#i';
        $this->assertMatchesRegularExpression($adminVerifyPattern, '/admin/verify-video?id=1');
        $this->assertDoesNotMatchRegularExpression($adminVerifyPattern, '/admin/index.php');
        $this->assertStringContainsString($adminVerifyPattern, $src);
        $this->assertStringContainsString(
            '/video(?:/(?:watch',
            $src,
            'Referer pemutar publik harus tetap diizinkan.'
        );
        $this->assertStringContainsString(
            "header('Location: ' . \$basePath . '/err/?code=denied');",
            $src,
            'Gate penolakan harus tetap aktif untuk referer lain.'
        );
    }

    public function testPreviewMenolakVideoBelumOkUntukPublik(): void
    {
        $src = $this->read('video/stream.php');
        foreach ([
            'SELECT filename, encode_status, repair_request_status, user_id FROM video WHERE id = ?',
            "(\$row['encode_status'] ?? 'ok') !== 'ok' && !\$is_admin",
            'http_response_code(403)',
            "\$_SESSION['video_previews'][\$id]",
        ] as $needle) {
            $this->assertStringContainsString($needle, $src, "Preview harus memuat {$needle}.");
        }
    }

    public function testWatchMemblokirNonAdminDanMengarahkanAdminKeVerifikasi(): void
    {
        $src = $this->read('video/watch.php');
        foreach ([
            'SELECT encode_status, repair_request_status, user_id FROM video WHERE id = ?',
            "(\$status_row['encode_status'] ?? 'ok') !== 'ok'",
            'is_admin($conn)',
            '/admin/verify-video?id=',
            '/err?code=denied',
            'meel_register_stream_path((string) $v[\'filename\'], $id)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $src, "watch.php harus memuat {$needle}.");
        }
    }

    public function testAksiAdminMempunyaiPublikasiHapusDanCatatanAktivitas(): void
    {
        $src = $this->read('controllers/admin/admin_actions.php');
        foreach ([
            'verify_csrf_token($_POST[\'csrf_token\'] ?? null)',
            'publish_verified_video',
            'delete_verified_video',
            "encode_status = 'ok'",
            'repair_note = NULL',
            'log_activity(',
            'meel_admin_remove_dir(',
            'DELETE FROM video_encode_jobs WHERE video_id = ?',
            "related_slug = 'video'",
            "meel_invalidate_media_stats_cache('video')",
        ] as $needle) {
            $this->assertStringContainsString($needle, $src, "admin_actions.php harus memuat {$needle}.");
        }
    }

    public function testHalamanVerifikasiKhususAdminDanMinimal(): void
    {
        $src = $this->read('admin/verify-video.php');
        foreach ([
            'require_admin($conn)',
            'authorize_stream($id)',
            'meel_register_stream_path((string)$v[\'filename\'], $id)',
            "\$_SESSION['video_previews'][\$id] = time()",
            'hls.js',
            'plyr.min.js',
            'video/watch/main.js',
            'name="csrf_token"',
            'admin.verify_video_page.publish',
            'admin.verify_video_page.start_process',
            'name="delete_verified_video"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $src, "verify-video.php harus memuat {$needle}.");
        }
        foreach ([
            'comment-section',
            'meel-share-btn',
            'recommendation-column',
            'VideoWatchController',
            'recordView(',
            'like_dislike',
        ] as $needle) {
            $this->assertStringNotContainsString(
                $needle,
                $src,
                "Pemutar verifikasi tidak boleh memuat {$needle}."
            );
        }
    }
}
/* reference build: MEeL-C10H15N [admin-verify-gate-test] */
