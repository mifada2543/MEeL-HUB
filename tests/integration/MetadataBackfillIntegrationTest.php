<?php

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/core/helpers/metadata.php';

/**
 * Regresi kontrak merge_search_metadata yang dipakai database/backfill_english_metadata.php.
 *
 * Baris disisipkan ke DB uji MEeL-test lewat DbTestHelper dan di-rollback di
 * tearDown(), mengikuti konvensi ConditionalRepairVisibilityTest. DB produksi
 * tidak pernah disentuh.
 *
 * Batasan: CLI backfill tidak diuji lewat subprocess di sini. Skrip mengambil
 * koneksi dari auth/config.php (DB produksi) dan baris yang disisipkan test
 * berada di dalam transaction yang belum di-commit, sehingga subprocess tidak
 * akan melihatnya. Menredirect subprocess ke DB uji berisiko salah arah ke DB
 * produksi. Test ini dengan demikian berfokus pada kontrak merge; argumen CLI
 * divalidasi terpisah lewat contoh pemakaian yang didokumentasikan di skrip.
 */
final class MetadataBackfillIntegrationTest extends TestCase
{
    private DbTestHelper $db;

    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('meel_mecab_available') && !meel_mecab_available()) {
            $this->markTestSkipped('mecab tidak tersedia — gloss English dari teks Jepang tidak dihasilkan');
        }
        $this->db = new DbTestHelper();
        $this->db->getConnection();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->rollback();
        }
        parent::tearDown();
    }

    private function insertVideo(string $title, string $searchMetadata): int
    {
        $conn = $this->db->getConnection();
        $stmt = $conn->prepare(
            'INSERT INTO video (title, filename, user_id, search_metadata) VALUES (?, ?, ?, ?)'
        );
        $owner = DbTestHelper::MEMBER_USER_ID;
        $filename = 'metadata-backfill/' . bin2hex(random_bytes(6)) . '.m3u8';
        $stmt->bind_param('ssis', $title, $filename, $owner, $searchMetadata);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    }

    private function insertMusic(string $title, string $artist, string $album, string $searchMetadata): int
    {
        $conn = $this->db->getConnection();
        $stmt = $conn->prepare(
            'INSERT INTO music (title, artist, album, filename, user_id, search_metadata) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $owner = DbTestHelper::MEMBER_USER_ID;
        $filename = 'metadata-backfill/' . bin2hex(random_bytes(6)) . '.mp3';
        $stmt->bind_param('ssssis', $title, $artist, $album, $filename, $owner, $searchMetadata);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    }

    public function testMergePreservesOriginalTokensAndAppendsEnglishTerms(): void
    {
        $original = 'tsukuyomi single プロジェクトセカイ カラフルステージ!';
        $title = 'プロジェクトセカイ カラフルステージ! Colorful Stage';
        $this->insertVideo($title, $original);

        $merged = merge_search_metadata($original, $title);

        // Token lama tidak boleh hilang — backfill bukan regenerasi title-only.
        foreach (['tsukuyomi', 'single', 'プロジェクトセカイ', 'カラフルステージ'] as $token) {
            $this->assertStringContainsString($token, $merged, 'Token lama hilang: ' . $token);
        }
        // English terms dari title wajib ditambahkan bila belum ada.
        foreach (['colorful', 'stage'] as $term) {
            $this->assertStringContainsString($term, $merged, 'English term belum ditambahkan: ' . $term);
        }
        $this->assertNotSame($original, $merged);
        $this->assertSame(mb_strtolower($merged, 'UTF-8'), $merged, 'Hasil merge harus lowercase UTF-8');
    }

    public function testMergeIsIdempotent(): void
    {
        $original = 'tsukuyomi single プロジェクトセカイ カラフルステージ!';
        $title = 'プロジェクトセカイ カラフルステージ! Colorful Stage';
        $this->insertVideo($title, $original);

        $first = merge_search_metadata($original, $title);
        $second = merge_search_metadata($first, $title);

        $this->assertSame($first, $second, 'Merge terhadap hasil merge harus idempoten');
        $this->assertSame(
            substr_count($first, 'colorful'),
            substr_count($second, 'colorful'),
            'Frasa English yang sudah ditambahkan tidak boleh duplikat'
        );
    }

    public function testMergeWithMusicRowAddsEnglishFromArtistAndAlbum(): void
    {
        $original = 'tsukuyomi single 月読み';
        $title = '月読み';
        // English terms dihasilkan dari analisis teks Jepang, jadi pakai
        // artist/album Jepang yang punya gloss bahasa Inggris yang dikenal.
        $artist = 'プロジェクトセカイ';
        $album = 'カラフルステージ';
        $this->insertMusic($title, $artist, $album, $original);

        $merged = merge_search_metadata($original, $title, $artist, $album);

        foreach (['tsukuyomi', 'single', '月読み'] as $token) {
            $this->assertStringContainsString($token, $merged, 'Token lama hilang: ' . $token);
        }
        foreach (['project', 'sekai', 'colorful', 'stage', 'moon'] as $term) {
            $this->assertStringContainsString($term, $merged, 'English term belum ditambahkan: ' . $term);
        }
        $this->assertSame(
            $merged,
            merge_search_metadata($merged, $title, $artist, $album),
            'Merge dengan artist/album juga harus idempoten'
        );
    }
}
