<?php

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/media/MusicSemanticSearch.php';

class MusicEmbeddingsIntegrationTest extends TestCase
{
    private const DB_NAME = 'MEeL-music-emb-test';
    private const STUB_PORT = 8092;
    private const MODEL = 'embeddinggemma-2-q8_0';

    private static ?array $creds = null;
    private ?mysqli $admin = null;
    private ?mysqli $conn = null;
    private $stubProc = null;
    private array $stubPipes = [];
    private string $stubScript = '';
    private string $stubLog = '';
    private string $tmpRoot = '';

    private static function creds(): array
    {
        return self::$creds ??= [
            'host' => getenv('MEEL_TEST_DB_HOST') ?: 'localhost',
            'user' => getenv('MEEL_TEST_DB_USER') ?: 'root',
            'pass' => getenv('MEEL_TEST_DB_PASS') ?: '',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $creds = self::creds();
        $this->admin = @new mysqli($creds['host'], $creds['user'], $creds['pass']);
        if ($this->admin->connect_error) {
            $this->markTestSkipped('MySQL tidak tersedia: ' . $this->admin->connect_error);
        }
        $this->admin->set_charset('utf8mb4');

        $this->dropDatabase();
        $this->importSchema();

        $this->conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], self::DB_NAME);
        if ($this->conn->connect_error) {
            $this->fail('Gagal membuka koneksi database uji: ' . $this->conn->connect_error);
        }
        $this->conn->set_charset('utf8mb4');

        $this->tmpRoot = MEEL_ROOT . '/temp/musicembstub_' . bin2hex(random_bytes(6));
        @mkdir($this->tmpRoot, 0777, true);
        $this->stubScript = MEEL_ROOT . '/tests/fixtures/embedding-stub.php';
        $this->stubLog = $this->tmpRoot . '/requests.log';
        $this->startStub();
    }

    protected function tearDown(): void
    {
        $this->stopStub();
        if ($this->conn !== null) {
            $this->conn->close();
            $this->conn = null;
        }
        $this->dropDatabase();
        if ($this->admin !== null) {
            $this->admin->close();
            $this->admin = null;
        }
        if ($this->tmpRoot !== '' && is_dir($this->tmpRoot)) {
            foreach (glob($this->tmpRoot . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpRoot);
        }
        parent::tearDown();
    }

    private function dropDatabase(): void
    {
        if ($this->admin !== null) {
            $this->admin->query('DROP DATABASE IF EXISTS `' . self::DB_NAME . '`');
        }
    }

    private function importSchema(): void
    {
        $this->admin->query(
            'CREATE DATABASE `' . self::DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci'
        );
        if ($this->admin->error) {
            $this->fail('Gagal membuat database uji: ' . $this->admin->error);
        }
        if (!$this->admin->select_db(self::DB_NAME)) {
            $this->fail('Gagal memilih database uji: ' . $this->admin->error);
        }
        $schema = (string) file_get_contents(MEEL_ROOT . '/database/schema.sql');
        if (!$this->admin->multi_query($schema)) {
            $this->fail('Gagal impor schema: ' . $this->admin->error);
        }
        do {
            if ($this->admin->error) {
                $this->fail('Gagal impor schema: ' . $this->admin->error);
            }
            if (!$this->admin->more_results()) {
                break;
            }
            $this->admin->next_result();
        } while (true);
        if ($this->admin->error) {
            $this->fail('Gagal impor schema: ' . $this->admin->error);
        }
    }

    private function startStub(bool $badAlias = false, int $outputDimensions = 768): void
    {
        $env = getenv();
        $env['MEEL_STUB_LOG'] = $this->stubLog;
        if ($badAlias) {
            $env['MEEL_STUB_BAD_ALIAS'] = '1';
        } else {
            unset($env['MEEL_STUB_BAD_ALIAS']);
        }
        if ($outputDimensions === 512 || $outputDimensions === 768) {
            $env['MEEL_STUB_OUTPUT_DIMENSIONS'] = (string) $outputDimensions;
        } else {
            unset($env['MEEL_STUB_OUTPUT_DIMENSIONS']);
        }
        // Array menghindari wrapper `sh -c` agar proc_terminate menghentikan
        // proses server PHP, bukan shell-nya saja.
        $command = ['/usr/bin/php', '-S', '127.0.0.1:' . self::STUB_PORT, $this->stubScript];
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', $this->tmpRoot . '/stub.err', 'a'],
        ];
        $this->stubProc = proc_open($command, $descriptors, $this->stubPipes, MEEL_ROOT, $env);
        if (!is_resource($this->stubProc)) {
            $this->fail('Gagal menjalankan server stub embedding.');
        }
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            $status = proc_get_status($this->stubProc);
            if (!$status['running']) {
                break;
            }
            $socket = @fsockopen('127.0.0.1', self::STUB_PORT, $errno, $errstr, 0.1);
            if ($socket !== false) {
                fclose($socket);
                $ready = true;
                break;
            }
            usleep(50000);
        }
        if (!$ready || $this->stubGet('/__count') === null) {
            $stderr = is_file($this->tmpRoot . '/stub.err')
                ? (string) file_get_contents($this->tmpRoot . '/stub.err') : '';
            $this->stopStub();
            $this->fail('Stub embedding tidak siap di port ' . self::STUB_PORT . ': ' . $stderr);
        }
    }

    private function stopStub(): void
    {
        if (is_resource($this->stubProc)) {
            proc_terminate($this->stubProc, 15);
            for ($i = 0; $i < 100; $i++) {
                $status = proc_get_status($this->stubProc);
                if (!$status['running']) {
                    break;
                }
                usleep(20000);
            }
            $status = proc_get_status($this->stubProc);
            if ($status['running']) {
                proc_terminate($this->stubProc, 9);
            }
            proc_close($this->stubProc);
            $this->stubProc = null;
        }
        $this->stubPipes = [];
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', self::STUB_PORT, $errno, $errstr, 0.05);
            if ($socket === false) {
                return;
            }
            fclose($socket);
            usleep(20000);
        }
    }

    private function stubGet(string $path): ?array
    {
        $curl = curl_init('http://127.0.0.1:' . self::STUB_PORT . $path);
        if ($curl === false) {
            return null;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => 2000,
            CURLOPT_CONNECTTIMEOUT_MS => 500,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($body === false || $status !== 200) {
            return null;
        }
        $decoded = json_decode((string) $body, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function stubCount(): int
    {
        return (int) ($this->stubGet('/__count')['count'] ?? 0);
    }

    private function model(): EmbeddingGemmaClient
    {
        return $this->clientForDimensions(768);
    }

    /** @return EmbeddingGemmaClient */
    private function clientForDimensions(int $outputDimensions): EmbeddingGemmaClient
    {
        $reflection = new ReflectionClass(EmbeddingGemmaClient::class);
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            $this->fail('EmbeddingGemmaClient harus memiliki constructor.');
        }
        $constructor->setAccessible(true);
        /** @var EmbeddingGemmaClient $client */
        $client = $reflection->newInstanceWithoutConstructor();
        $constructor->invokeArgs($client, [
            'http://127.0.0.1:' . self::STUB_PORT . '/v1/embeddings',
            self::MODEL,
            '',
            $outputDimensions,
        ]);
        return $client;
    }

    private function musicVersion(EmbeddingGemmaClient $client): string
    {
        return hash('sha256', 'music-metadata-v1:' . $client->indexVersion());
    }

    private function embeddingRowsForVersion(string $version): array
    {
        $stmt = $this->conn->prepare(
            'SELECT music_id, LENGTH(embedding) AS blob_bytes FROM media_embeddings
             WHERE music_id IS NOT NULL AND index_version = ?'
        );
        $stmt->bind_param('s', $version);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function totalEmbeddingRows(): int
    {
        return (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE music_id IS NOT NULL'
        )->fetch_assoc()['c'];
    }

    private function searchRows(string $query, int $exclude = 0): array
    {
        return (new MusicSemanticSearch($this->conn, $this->model()))->search($query, $exclude);
    }

    private function searchIds(string $query, int $exclude = 0): array
    {
        return array_map('intval', array_column($this->searchRows($query, $exclude), 'id'));
    }

    private function seedMusic(bool $withCluster = false): void
    {
        $this->conn->query(
            "INSERT INTO users (id, username, role, password, is_active) VALUES (1, 'mus_user', 'user', 'x', 1)"
        );
        $tracks = [
            // Judul/artist/album/deskripsi Inggris; sumbu konsep stub: kopi, tari, resep, musik.
            [1, 'Coffee at Dawn', 'Morning Brew', 'Slow Mornings', 'A soft acoustic tune to start the day.', 1],
            [2, 'Home Brew', 'Recipe Notes', 'Coffee Kitchen', 'Follow the recipe to brew coffee at home.', 1],
            [3, 'Dance in the Rain', 'Stage Lights', 'Live Performance', 'An energetic dance track recorded on stage.', 1],
            [4, 'Guitar Lullaby', 'Quiet Strings', 'Evening Songs', 'A calm instrumental guitar piece for relaxation.', 1],
            [5, 'Melody Box', 'Piano House', 'Soft Keys', 'A piano melody for a quiet afternoon.', 1],
            // FK music.user_id menolak user yang tidak ada, jadi dimasukkan dengan FK checks mati.
            [6, 'Coffee with Stranger', 'Lost Coffee', 'Unknown Album', 'A coffee song with a missing uploader.', 999999],
        ];
        if ($withCluster) {
            for ($id = 10; $id <= 16; $id++) {
                $tracks[] = [$id, 'Coffee Morning ' . $id, 'Coffee Beans', 'Daily Coffee',
                    'A cup of coffee to start the morning.', 1];
            }
        }
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 0');
        $stmt = $this->conn->prepare(
            'INSERT INTO music (id, title, artist, album, description, filename, search_metadata, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($tracks as [$id, $title, $artist, $album, $description, $userId]) {
            $filename = 'emb_' . $id . '.mp3';
            $metadata = implode(' ', [$title, $artist, $album, $description]);
            $stmt->bind_param('issssssi', $id, $title, $artist, $album, $description, $filename, $metadata, $userId);
            $stmt->execute();
        }
        $stmt->close();
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function hasCascadeFk(string $constraint): bool
    {
        $name = self::DB_NAME;
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) AS c FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = 'media_embeddings'
               AND CONSTRAINT_NAME = ? AND DELETE_RULE = 'CASCADE'"
        );
        $stmt->bind_param('ss', $name, $constraint);
        $stmt->execute();
        $c = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt->close();
        return $c === 1;
    }

    public function testAutoIndexAfterUploadEmbedsOnlyTheNewMusic(): void
    {
        $this->assertTrue(class_exists('MediaAutoIndex'), 'MediaAutoIndex harus tersedia untuk auto-index upload.');
        $this->seedMusic();
        $model = $this->model();
        MediaAutoIndex::music($this->conn, 1, $model);

        $indexed = (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE music_id = 1'
        )->fetch_assoc()['c'];
        $other = (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE music_id = 2'
        )->fetch_assoc()['c'];
        $this->assertSame(1, $indexed, 'embedding musik baru harus tersimpan');
        $this->assertSame(0, $other, 'musik lain tidak boleh ikut diindeks');
    }

    public function testFreshSchemaHasSharedEmbeddingsTableWithConstraints(): void
    {
        $row = $this->conn->query(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = '" . self::DB_NAME . "' AND TABLE_NAME = 'media_embeddings'"
        )->fetch_assoc();
        $this->assertSame(1, (int) $row['c'], 'schema.sql harus membuat tabel media_embeddings');
        $this->assertTrue(
            $this->hasCascadeFk('media_embeddings_music_fk'),
            'FK media_embeddings.music_id harus ON DELETE CASCADE'
        );
        $this->assertTrue(
            $this->hasCascadeFk('media_embeddings_video_fk'),
            'tabel bersama tetap punya FK video ON DELETE CASCADE'
        );

        $id = $this->conn->query(
            "SELECT COLUMN_KEY, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = '" . self::DB_NAME . "' AND TABLE_NAME = 'media_embeddings' AND COLUMN_NAME = 'id'"
        )->fetch_assoc();
        $this->assertSame('PRI', $id['COLUMN_KEY'] ?? null, 'id harus primary key');
        $this->assertStringContainsString('auto_increment', strtolower((string)($id['EXTRA'] ?? '')));

        $unique = $this->conn->query(
            "SELECT NON_UNIQUE FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = '" . self::DB_NAME . "' AND TABLE_NAME = 'media_embeddings'
               AND INDEX_NAME = 'uq_media_embeddings_music' AND COLUMN_NAME = 'music_id' AND SEQ_IN_INDEX = 1"
        )->fetch_assoc();
        $this->assertSame(0, (int)($unique['NON_UNIQUE'] ?? -1), 'music_id harus UNIQUE');

        $check = $this->conn->query(
            "SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = '" . self::DB_NAME . "' AND CONSTRAINT_NAME = 'chk_media_embeddings_target'"
        )->fetch_assoc();
        $this->assertNotNull($check, 'harus ada CHECK XOR video_id/music_id');
        $this->assertStringContainsString('video_id', (string)($check['CHECK_CLAUSE'] ?? ''));
        $this->assertStringContainsString('music_id', (string)($check['CHECK_CLAUSE'] ?? ''));
    }

    public function testCheckAndUniqueConstraintsAcceptOnlyOneMusicTarget(): void
    {
        $this->seedMusic();
        $this->conn->query(
            "INSERT INTO video (id, title, filename, user_id) VALUES (1, 'Seed Clip', 'seed.mp4', 1)"
        );
        $insert = $this->conn->prepare(
            "INSERT INTO media_embeddings (index_version, content_hash, embedding, video_id, music_id)
             VALUES ('" . str_repeat('a', 64) . "', X'" . str_repeat('00', 32) . "',
                     X'" . str_repeat('00', 1024) . "', ?, ?)"
        );
        $videoId = null;
        $musicId = 1;
        $insert->bind_param('ii', $videoId, $musicId);
        $insert->execute();
        $this->assertSame(1, $this->totalEmbeddingRows(), 'baris dengan hanya music_id harus diterima');

        try {
            $insert->execute();
            $this->fail('music_id harus UNIQUE');
        } catch (mysqli_sql_exception $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        $videoId = 1;
        $musicId = 2;
        $insert->bind_param('ii', $videoId, $musicId);
        try {
            $insert->execute();
            $this->fail('CHECK XOR harus menolak baris dengan dua target');
        } catch (mysqli_sql_exception $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        $videoId = null;
        $musicId = null;
        $insert->bind_param('ii', $videoId, $musicId);
        try {
            $insert->execute();
            $this->fail('CHECK XOR harus menolak baris tanpa target');
        } catch (mysqli_sql_exception $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
        $this->assertSame(1, $this->totalEmbeddingRows(), 'baris invalid tidak boleh tersimpan');
    }

    public function testBackfillIsIncrementalAndCascadeDeletesEmbedding(): void
    {
        $this->seedMusic();
        $search = new MusicSemanticSearch($this->conn, $this->model());

        $this->stubGet('/__reset');
        $this->assertSame(5, $search->index(), 'backfill harus mengindeks 5 lagu dengan user valid');
        $this->assertSame(5, $this->stubCount(), 'satu request embedding per lagu yang diindeks');
        $this->assertSame(0, (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE music_id = 6'
        )->fetch_assoc()['c'], 'lagu dengan user yatim tidak boleh terindeks');

        $this->assertSame(0, $search->index(), 'run kedua tidak boleh mengubah apa pun');
        $this->assertSame(5, $this->stubCount(), 'run kedua tidak boleh memanggil stub lagi');

        $before = $this->conn->query(
            'SELECT music_id, content_hash FROM media_embeddings WHERE music_id IS NOT NULL ORDER BY music_id'
        )->fetch_all(MYSQLI_ASSOC);
        $this->conn->query("UPDATE music SET title = 'Home Brew Special' WHERE id = 2");
        $this->assertSame(1, $search->index(), 'hanya lagu yang diedit boleh dihitung ulang');
        $this->assertSame(6, $this->stubCount());
        $last = file($this->stubLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertNotFalse($last);
        $this->assertStringContainsString('Home Brew Special', (string) end($last));
        $after = $this->conn->query(
            'SELECT music_id, content_hash FROM media_embeddings WHERE music_id IS NOT NULL ORDER BY music_id'
        )->fetch_all(MYSQLI_ASSOC);
        $this->assertSame(count($before), count($after), 'jumlah baris embedding tidak boleh berubah');
        $beforeHash = array_column($before, 'content_hash', 'music_id');
        $afterHash = array_column($after, 'content_hash', 'music_id');
        $this->assertNotSame($beforeHash[2], $afterHash[2], 'hash lagu yang diedit harus berubah');
        foreach ([1, 3, 4, 5] as $id) {
            $this->assertSame($beforeHash[$id], $afterHash[$id], "lagu #$id tidak boleh dihitung ulang");
        }

        $this->conn->query('DELETE FROM music WHERE id = 1');
        $this->assertSame(0, (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE music_id = 1'
        )->fetch_assoc()['c'], 'baris embedding harus hilang lewat cascade saat lagu dihapus');
    }

    public function testExactTitleAndIndonesianParaphraseOfEnglishMetadata(): void
    {
        $this->seedMusic();
        $this->assertSame(5, (new MusicSemanticSearch($this->conn, $this->model()))->index());

        $exact = $this->searchRows('Coffee at Dawn');
        $this->assertNotEmpty($exact);
        $this->assertSame(1, (int) $exact[0]['id'], 'judul persis harus menjadi hasil pertama');
        $this->assertSame('mus_user', $exact[0]['uploader'], 'hasil harus membawa alias uploader');

        $paraphrase = $this->searchIds('resep kopi rumahan');
        $this->assertNotEmpty($paraphrase);
        $this->assertSame(2, $paraphrase[0], 'parafrasa Indonesia harus menemukan artist/deskripsi Inggris');
        $this->assertNotContains(6, $paraphrase, 'lagu dengan user yatim tidak boleh muncul');
    }

    public function testIrrelevantQueryAndEmptyIndexReturnNoResults(): void
    {
        $this->assertSame([], $this->searchIds('kopi susu'), 'indeks kosong harus mengembalikan []');

        $this->seedMusic();
        (new MusicSemanticSearch($this->conn, $this->model()))->index();
        $this->assertSame([], $this->searchIds('kucing peliharaan'), 'kueri irrelevan harus mengembalikan []');
    }

    public function testAliasMismatchAndDeadStubReturnNoResults(): void
    {
        $this->seedMusic();
        (new MusicSemanticSearch($this->conn, $this->model()))->index();

        $this->stopStub();
        $this->startStub(true);
        $this->assertSame([], $this->searchIds('kopi susu'), 'model alias salah harus mengembalikan []');

        $this->stopStub();
        $this->assertSame([], $this->searchIds('kopi susu'), 'stub mati harus mengembalikan []');
    }

    public function testSearchHonorsExcludeLimitAndSkipsOrphanTrack(): void
    {
        $this->seedMusic(true);
        (new MusicSemanticSearch($this->conn, $this->model()))->index();

        $excluded = $this->searchIds('kopi', 1);
        $this->assertNotEmpty($excluded);
        $this->assertNotContains(1, $excluded, 'exclude harus dihormati');
        $this->assertNotContains(6, $excluded, 'lagu user yatim tidak boleh muncul');

        $limited = $this->searchIds('kopi');
        $this->assertGreaterThanOrEqual(5, count($limited), 'pencarian semantik musik tidak dibatasi 5 hasil');
        $this->assertNotContains(6, $limited);
    }

    public function testMusicIndexVersionDiffersFromVideoIndexVersion(): void
    {
        $this->seedMusic();
        $client = $this->model();
        $videoVersion = $client->indexVersion();
        $musicVersion = $this->musicVersion($client);
        $this->assertNotSame($videoVersion, $musicVersion, 'versi indeks musik harus berbeda dari video');

        $this->assertSame(5, (new MusicSemanticSearch($this->conn, $client))->index());
        $this->assertCount(5, $this->embeddingRowsForVersion($musicVersion));
        $this->assertSame([], $this->embeddingRowsForVersion($videoVersion), 'versi video tidak boleh dipakai musik');

        // Kedua versi boleh hidup berdampingan di tabel yang sama.
        $this->conn->query(
            "INSERT INTO video (id, title, filename, user_id) VALUES (1, 'Seed Clip', 'seed.mp4', 1)"
        );
        $this->conn->query(
            "INSERT INTO media_embeddings (index_version, content_hash, embedding, video_id)
             VALUES ('" . $videoVersion . "', X'" . str_repeat('00', 32) . "',
                     X'" . str_repeat('00', 1024) . "', 1)"
        );
        $this->assertSame(5, $this->totalEmbeddingRows());
        $this->assertSame(1, $this->countRowsForVersion($videoVersion), 'baris video memakai versi video');
    }

    private function countRowsForVersion(string $version): int
    {
        $stmt = $this->conn->prepare('SELECT COUNT(*) AS c FROM media_embeddings WHERE index_version = ?');
        $stmt->bind_param('s', $version);
        $stmt->execute();
        $c = (int) $stmt->get_result()->fetch_assoc()['c'];
        $stmt->close();
        return $c;
    }

    public function testSwitchingOutputDimensionsMigratesAllRowsWithoutMixingVersions(): void
    {
        $this->seedMusic();
        $client768 = $this->clientForDimensions(768);
        $version768 = $this->musicVersion($client768);
        $this->assertSame(5, (new MusicSemanticSearch($this->conn, $client768))->index());
        $this->assertSame(5, $this->totalEmbeddingRows());
        $this->assertCount(5, $this->embeddingRowsForVersion($version768));
        foreach ($this->embeddingRowsForVersion($version768) as $row) {
            $this->assertSame(
                EmbeddingGemmaClient::DIMENSIONS * 4,
                (int) $row['blob_bytes'],
                'embedding mode 768 harus tersimpan sebagai 256 float32 (1024 byte)'
            );
        }

        $this->stopStub();
        $this->startStub(false, 512);
        $client512 = $this->clientForDimensions(512);
        $version512 = $this->musicVersion($client512);
        $this->assertNotSame($version768, $version512, 'versi musik 512 dan 768 harus berbeda');
        $this->assertSame(5, (new MusicSemanticSearch($this->conn, $client512))->index());
        $this->assertSame(5, $this->totalEmbeddingRows(), 'jumlah baris tidak boleh berubah saat ganti mode');
        $this->assertCount(5, $this->embeddingRowsForVersion($version512));
        $this->assertSame([], $this->embeddingRowsForVersion($version768), 'tidak boleh ada baris versi 768 tersisa');
        foreach ($this->embeddingRowsForVersion($version512) as $row) {
            $this->assertSame(EmbeddingGemmaClient::DIMENSIONS * 4, (int) $row['blob_bytes']);
        }

        $this->stopStub();
        $this->startStub();
        $this->assertSame(5, (new MusicSemanticSearch($this->conn, $this->clientForDimensions(768)))->index());
        $this->assertSame(5, $this->totalEmbeddingRows());
        $this->assertCount(5, $this->embeddingRowsForVersion($version768));
        $this->assertSame([], $this->embeddingRowsForVersion($version512), 'tidak boleh ada baris versi 512 tersisa');
    }

    public function test512StubIsAcceptedBy512ClientAndRejectedBy768Client(): void
    {
        $this->stopStub();
        $this->startStub(false, 512);

        $document = $this->model()->buildDocument('Coffee at Dawn', 'A soft acoustic tune.');
        $client512 = $this->clientForDimensions(512);
        $client768 = $this->clientForDimensions(768);

        $vectors = $client512->embedMany([1 => $document]);
        $this->assertArrayHasKey(1, $vectors);
        $this->assertCount(EmbeddingGemmaClient::DIMENSIONS, $vectors[1], 'klien 512 memotong menjadi 256 dimensi');

        try {
            $client768->embedMany([2 => $document]);
            $this->fail('klien 768 harus menolak vektor 512 dimensi');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('2', $exception->getMessage(), 'pesan error menyebut id dokumen');
        }
    }
}
/* reference build: MEeL-C4H9NO2 [F9biwOKsfX2Y3scM] */
