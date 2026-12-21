<?php
/* reference build: MEeL-C₉H₁₁NO₂ [a471d465ff8a462f] */

use PHPUnit\Framework\TestCase;

final class VideoRepairRequestConfirmationTest extends TestCase
{
    public function testConfirmationCardRequiresExplicitIyaWithFiveSecondCancelCountdown(): void
    {
        $root = MEEL_ROOT;
        $edit = (string)file_get_contents($root . '/admin/edit-video.php');
        $js = (string)file_get_contents($root . '/assets/js/admin/edit/video-repair-request.js');

        $this->assertStringContainsString('video-repair-request.js', $edit);
        $this->assertStringContainsString('id="repair-request-trigger"', $edit);
        $this->assertStringContainsString('name="request_video_repair"', $edit);

        foreach ([
            "I18N.js('js.repair_request.title', 'Ingin lanjutkan permintaan perbaikan ke admin?')",
            "confirmButtonText: I18N.js('js.repair_request.confirm', 'Iya')",
            "cancelButtonText: I18N.js('js.repair_request.cancel', 'Batal')",
            "confirmButtonColor: yellow",
            "var yellow = '#facc15';",
            'var countdownMs = 5000;',
            'timer: countdownMs',
            'repair-cancel-progress',
            'repair-cancel-seconds',
            'result.isConfirmed',
            'event.preventDefault',
        ] as $needle) {
            $this->assertStringContainsString($needle, $js, $needle);
        }
        $idCatalog = (string) file_get_contents(MEEL_ROOT . '/lang/id/js.php');
        $enCatalog = (string) file_get_contents(MEEL_ROOT . '/lang/en/js.php');
        $this->assertStringContainsString("'title' => 'Ingin lanjutkan permintaan perbaikan ke admin?'", $idCatalog);
        $this->assertStringContainsString("'confirm' => 'Iya'", $idCatalog);
        $this->assertStringContainsString("'cancel' => 'Batal'", $idCatalog);
        $this->assertStringContainsString("'confirm' => 'Yes'", $enCatalog);
    }

    public function testSuccessfulRepairActionsUsePostRedirectGet(): void
    {
        $actions = (string)file_get_contents(MEEL_ROOT . '/controllers/admin/admin_actions.php');
        foreach ([
            "meel_base_url_path() . '/admin'",
            'publish_verified_video',
            'repair_video_encode',
            'delete_verified_video',
        ] as $needle) {
            $this->assertStringContainsString($needle, $actions);
        }

        $edit = (string)file_get_contents(MEEL_ROOT . '/admin/edit-video.php');
        $this->assertStringContainsString("header('Location: ' . \$repairEditUrl);", $edit);
    }

    public function testVerifyPageLoadsAdminCssAndBackgroundWorkerReadsNoStdin(): void
    {
        $verify = (string)file_get_contents(MEEL_ROOT . '/admin/verify-video.php');
        $this->assertStringContainsString("meel_css_links('admin', '../assets/css/admin')", $verify);

        $actions = (string)file_get_contents(MEEL_ROOT . '/controllers/admin/admin_actions.php');
        $this->assertStringContainsString('2>&1 < /dev/null &', $actions);
    }
}
