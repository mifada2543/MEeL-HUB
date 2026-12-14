<?php
/* reference build: MEeL-C₄H₉NO₂ [11982488ad1f5639] */

use PHPUnit\Framework\TestCase;

final class AdminVideoColumnExistsTest extends TestCase
{
    public function testColumnCheckUsesStatementsSupportedByMariaDb(): void
    {
        DbTestHelper::skipIfUnavailable();
        if (!defined('MEEL_ADMIN_CONTEXT')) {
            define('MEEL_ADMIN_CONTEXT', true);
        }

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SESSION['user_id'] = DbTestHelper::ADMIN_USER_ID;
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $db = new DbTestHelper();
        $conn = $db->getConnection();

        require_once MEEL_ROOT . '/controllers/admin/admin_actions.php';

        $this->assertTrue(meel_admin_video_column_exists($conn, 'id'));
        $this->assertFalse(meel_admin_video_column_exists($conn, 'meel_column_that_does_not_exist'));
    }
}
