<?php
/* reference build: MEeL-C₁₀H₁₅N [f1dd9f83453f3b78] */
use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/tests/unit/support/MysqlFake.php';
require_once MEEL_ROOT . '/modules/media/MediaLibrary.php';
require_once MEEL_ROOT . '/modules/media/ProfileRepository.php';

/**
 * Public video queries must never expose videos whose encode is not ok.
 * Music and books are intentionally left untouched.
 *
 * @coversNothing
 */
class EncodeStatusVisibilityTest extends TestCase
{
    private function source(string $rel): string
    {
        $src = @file_get_contents(MEEL_ROOT . '/' . $rel);
        $this->assertNotFalse($src, "File tidak terbaca: {$rel}");
        return (string)$src;
    }

    /** @return string[] */
    private function sqlsContaining(FakeMysqli $conn, string $needle): array
    {
        return array_values(array_filter(
            $conn->sqls,
            static fn(string $sql): bool => stripos($sql, $needle) !== false
        ));
    }

    private function stmtWithCount(string $total): FakeMysqliStmt
    {
        $stmt = new FakeMysqliStmt();
        $stmt->result = new FakeMysqliResult([['c' => $total]]);
        return $stmt;
    }

    private function countingConn(): FakeMysqli
    {
        $conn = new FakeMysqli();
        $conn->onPrepare = static function (string $sql): FakeMysqliStmt {
            $stmt = new FakeMysqliStmt();
            if (stripos($sql, 'COUNT(*)') !== false) {
                $stmt->result = new FakeMysqliResult([['total' => '9']]);
            }
            return $stmt;
        };
        return $conn;
    }

    public function testMigrationV13DeclaresStatusColumnsJobsAndIndexes(): void
    {
        $src = $this->source('database/migrate.php');
        $start = strpos($src, '    13 => [');
        $this->assertNotFalse($start, 'migrasi v13 tidak ditemukan');
        $block = substr($src, (int)$start);

        $this->assertStringContainsString("meel_mig_has_column(\$conn, 'video', 'encode_status')", $block);
        $this->assertStringContainsString("ENUM('ok','needs_repair','repairing','failed') NOT NULL DEFAULT 'ok'", $block);
        $this->assertStringContainsString("meel_mig_has_column(\$conn, 'video', 'repair_note')", $block);
        $this->assertStringContainsString('repair_note TEXT NULL', $block);
        $this->assertStringContainsString(
            "meel_mig_add_index(\$conn, 'video', 'idx_video_encode_status', 'encode_status')",
            $block
        );
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS video_encode_jobs', $block);
        $this->assertStringContainsString("ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending'", $block);
        $this->assertStringContainsString('INDEX idx_repair_jobs_video (video_id)', $block);
        $this->assertStringContainsString('INDEX idx_repair_jobs_status (status)', $block);
    }

    public function testGetVideosFiltersNonPublicStatuses(): void
    {
        $conn = new FakeMysqli();
        (new MediaLibrary($conn))->getVideos(15, 0);

        $sqls = $this->sqlsContaining($conn, 'FROM video');
        $this->assertCount(1, $sqls);
        $this->assertStringContainsString("encode_status = 'ok'", $sqls[0]);
        $this->assertStringContainsString("repair_request_status", $sqls[0]);
    }

    public function testCountVideosFiltersNonPublicStatuses(): void
    {
        $conn = new FakeMysqli();
        $stmt = $this->stmtWithCount('42');
        $conn->onPrepare = static fn(string $sql): FakeMysqliStmt => $stmt;

        $this->assertSame(42, (new MediaLibrary($conn))->countVideos());
        $sqls = $this->sqlsContaining($conn, 'FROM video');
        $this->assertCount(1, $sqls);
        $this->assertStringContainsString("encode_status = 'ok'", $sqls[0]);
    }

    /** @dataProvider videoSearchCases */
    public function testSearchQueriesFilterNonPublicStatuses(string $query, bool $likeOnly): void
    {
        $conn = $this->countingConn();
        (new MediaLibrary($conn))->searchVideo($query, 7, false, 0, 21, $likeOnly);
        (new MediaLibrary($conn))->countSearchVideo($query, 7, $likeOnly);

        $sqls = $this->sqlsContaining($conn, 'FROM video');
        $this->assertNotEmpty($sqls);
        foreach ($sqls as $sql) {
            $this->assertStringContainsString("v.encode_status = 'ok'", $sql);
            $this->assertStringContainsString('repair_request_status', $sql);
        }
    }

    public function videoSearchCases(): array
    {
        return [
            'empty query' => ['', false],
            'fulltext' => ['espresso', false],
            'like only' => ['espresso', true],
        ];
    }

    public function testMusicSearchDoesNotGainVideoStatusFilter(): void
    {
        $conn = $this->countingConn();
        $library = new MediaLibrary($conn);
        $library->searchMusic('espresso', 7, false, 0, 21, false);
        $library->countSearchMusic('espresso', 7, false);
        $library->getMusicList('all', 'all', 10, 0);
        $library->countMusic('all', 'all');

        foreach ($conn->sqls as $sql) {
            $this->assertStringNotContainsString('encode_status', $sql);
        }
    }

    public function testProfileVideoQueriesFilterAndMusicQueriesDoNot(): void
    {
        $conn = $this->countingConn();
        $repo = new ProfileRepository($conn);

        $repo->getVideosPaginated(3, 10, 0);
        $repo->countVideo(3);
        $repo->getMusicPaginated(3, 10, 0);
        $repo->countMusic(3);
        $repo->getFeedPaginated(3, 10, 0);

        $videoSqls = $this->sqlsContaining($conn, 'FROM video');
        $this->assertNotEmpty($videoSqls);
        foreach ($videoSqls as $sql) {
            $this->assertStringContainsString("encode_status = 'ok'", $sql);
            $this->assertStringContainsString('repair_request_status', $sql);
        }

        foreach ($conn->sqls as $sql) {
            if (stripos($sql, 'FROM music') === false || stripos($sql, 'UNION ALL') !== false) {
                continue;
            }
            $this->assertStringNotContainsString('encode_status', $sql);
        }

        $feed = $this->sqlsContaining($conn, 'UNION ALL');
        $this->assertCount(1, $feed);
        $this->assertStringContainsString("FROM video WHERE user_id = ?", $feed[0]);
        $this->assertStringContainsString("video.encode_status = 'ok'", $feed[0]);
        $this->assertStringContainsString('repair_request_status', $feed[0]);
        $this->assertMatchesRegularExpression('/FROM music WHERE user_id = \?\s+ORDER BY/', $feed[0]);
    }

    public function testSitemapOnlyListsPublicVideos(): void
    {
        if (!is_file(MEEL_ROOT . '/sitemap.php')) {
            $this->markTestSkipped('sitemap.php tidak disertakan dalam paket rilis (berkas gitignored).');
        }
        $src = $this->source('sitemap.php');
        $this->assertStringContainsString('MediaLibrary::publicVideoCondition(\'\', 0)', $src);
        $this->assertStringContainsString('ORDER BY id ASC', $src);
        $this->assertStringContainsString('SELECT id, upload_date FROM music ORDER BY id ASC', $src);
    }

    public function testSemanticSearchQueriesFilterNonPublicVideos(): void
    {
        $src = $this->source('modules/media/VideoSemanticSearch.php');
        $this->assertGreaterThanOrEqual(3, substr_count($src, 'MediaLibrary::publicVideoCondition(\'v\')'));
        $this->assertStringContainsString('AND $publicCondition', $src);
    }

    public function testThumbnailIndexQueriesFilterNonPublicVideos(): void
    {
        $src = $this->source('modules/media/VideoThumbnailIndexer.php');
        $this->assertGreaterThanOrEqual(2, substr_count($src, '$publicCondition'));
    }
}
