<?php

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/media/VideoSemanticSearch.php';

class VideoEmbeddingsIntegrationTest extends TestCase
{
    private const DB_NAME = 'MEeL-emb-test';
    private const STUB_PORT = 8091;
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

        $this->tmpRoot = MEEL_ROOT . '/temp/embstub_' . bin2hex(random_bytes(6));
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
        // Bentuk array menghindari wrapper `sh -c`, sehingga proc_terminate
        // benar-benar menghentikan proses server PHP (bukan shell-nya saja).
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

    // Konstanta proses tidak bisa didefinisikan ulang, jadi kedua mode dibuat
    // lewat reflection terhadap constructor private.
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

    private function stubEmbeddingLength(string $input): int
    {
        $curl = curl_init('http://127.0.0.1:' . self::STUB_PORT . '/v1/embeddings');
        if ($curl === false) {
            $this->fail('Gagal membuat request mentah ke stub embedding.');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['model' => self::MODEL, 'input' => $input]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
            CURLOPT_TIMEOUT_MS => 2000,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        $decoded = is_string($body) ? json_decode($body, true) : null;
        $vector = is_array($decoded) ? ($decoded['data'][0]['embedding'] ?? null) : null;
        $this->assertSame(200, $status, 'stub harus merespons 200');
        $this->assertIsArray($vector, 'stub harus mengembalikan array embedding');
        return count($vector);
    }

    private function configuredOutcomeInProcess(int $outputDimensions): string
    {
        $code = 'define("MEEL_EMBEDDING_URL", "http://127.0.0.1:8091/v1/embeddings");'
            . 'define("MEEL_EMBEDDING_MODEL", ' . var_export(self::MODEL, true) . ');'
            . 'define("MEEL_EMBEDDING_OUTPUT_DIMENSIONS", ' . $outputDimensions . ');'
            . 'require ' . var_export(MEEL_ROOT . '/modules/media/EmbeddingGemmaClient.php', true) . ';'
            . 'echo EmbeddingGemmaClient::configured() === null ? "NULL" : "CLIENT";';
        $process = proc_open(
            ['/usr/bin/php', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            MEEL_ROOT
        );
        $this->assertTrue(is_resource($process), 'subprocess konfigurasi harus bisa dijalankan');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = proc_close($process);
        $this->assertSame(0, $rc, 'subprocess konfigurasi gagal: ' . $stderr);
        return trim((string) $stdout);
    }

    private function embeddingRowsForVersion(string $version): array
    {
        $stmt = $this->conn->prepare(
            'SELECT video_id, LENGTH(embedding) AS blob_bytes FROM media_embeddings
             WHERE video_id IS NOT NULL AND index_version = ?'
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
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE video_id IS NOT NULL'
        )->fetch_assoc()['c'];
    }

    private function searchIds(string $query, int $exclude = 0): array
    {
        $rows = (new VideoSemanticSearch($this->conn, $this->model()))->search($query, $exclude);
        return array_map('intval', array_column($rows, 'id'));
    }

    private function seedVideos(bool $withCluster = false): void
    {
        $this->conn->query(
            "INSERT INTO users (id, username, role, password, is_active) VALUES (1, 'emb_user', 'user', 'x', 1)"
        );
        $videos = [
            [1, 'Kopi Susu Spesial', 'A sweet coffee drink with milk.', 1],
            [2, 'Coffee Recipe', 'Learn how to brew the perfect coffee at home with this simple recipe.', 1],
            [3, 'Kucing Tidur', 'A cat sleeping on a comfortable sofa.', 1],
            [4, 'Tari Tradisional', 'A traditional dance performance on stage.', 1],
            [5, 'Musik Indie', 'An indie music playlist for a quiet afternoon.', 1],
            // FK video.user_id menolak user yang tidak ada, jadi dimasukkan dengan FK checks mati.
            [6, 'Kopi Yatim', 'A coffee clip with a missing uploader.', 999999],
        ];
        if ($withCluster) {
            for ($id = 10; $id <= 16; $id++) {
                $videos[] = [$id, 'Kopi Hari Ini ' . $id, 'A cup of coffee to start the morning.', 1];
            }
        }
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 0');
        $stmt = $this->conn->prepare(
            'INSERT INTO video (id, title, description, filename, search_metadata, user_id) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($videos as [$id, $title, $description, $userId]) {
            $filename = 'emb_' . $id . '.mp4';
            $metadata = $title . ' ' . $description;
            $stmt->bind_param('issssi', $id, $title, $description, $filename, $metadata, $userId);
            $stmt->execute();
        }
        $stmt->close();
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function hasCascadeFk(): bool
    {
        $name = self::DB_NAME;
        $row = $this->conn->query(
            "SELECT COUNT(*) AS c FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = '$name' AND TABLE_NAME = 'media_embeddings'
               AND CONSTRAINT_NAME = 'media_embeddings_video_fk' AND DELETE_RULE = 'CASCADE'"
        )->fetch_assoc();
        return (int) ($row['c'] ?? 0) === 1;
    }

    public function testAutoIndexAfterUploadEmbedsOnlyTheNewVideo(): void
    {
        $this->assertTrue(class_exists('MediaAutoIndex'), 'MediaAutoIndex harus tersedia untuk auto-index upload.');
        $this->seedVideos();
        $thumb = 'auto_index_test.png';
        $thumbDir = meel_media_base_path('video') . '/thumbnail';
        if (!is_dir($thumbDir)) {
            @mkdir($thumbDir, 0777, true);
        }
        $thumbPath = $thumbDir . '/' . $thumb;
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        imagepng($image, $thumbPath);
        imagedestroy($image);
        $this->conn->query("UPDATE video SET thumbnail = '{$thumb}' WHERE id = 1");

        try {
            $model = $this->model();
            MediaAutoIndex::video($this->conn, 1, $model, $model);

            $text = (int) $this->conn->query(
                'SELECT COUNT(*) AS c FROM media_embeddings WHERE video_id = 1'
            )->fetch_assoc()['c'];
            $visual = (int) $this->conn->query(
                'SELECT COUNT(*) AS c FROM video_thumbnail_embeddings WHERE video_id = 1'
            )->fetch_assoc()['c'];
            $other = (int) $this->conn->query(
                'SELECT COUNT(*) AS c FROM media_embeddings WHERE video_id = 2'
            )->fetch_assoc()['c'];
            $this->assertSame(1, $text, 'embedding teks video baru harus tersimpan');
            $this->assertSame(1, $visual, 'embedding thumbnail video baru harus tersimpan');
            $this->assertSame(0, $other, 'video lain tidak boleh ikut diindeks');
        } finally {
            @unlink($thumbPath);
        }
    }

    public function testFreshSchemaHasEmbeddingsTableWithCascadeFk(): void
    {
        $row = $this->conn->query(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = '" . self::DB_NAME . "' AND TABLE_NAME = 'media_embeddings'"
        )->fetch_assoc();
        $this->assertSame(1, (int) $row['c'], 'schema.sql harus membuat tabel media_embeddings');
        $this->assertTrue($this->hasCascadeFk(), 'FK media_embeddings.video_id harus ON DELETE CASCADE');

        $id = $this->conn->query(
            "SELECT COLUMN_KEY, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = '" . self::DB_NAME . "' AND TABLE_NAME = 'media_embeddings' AND COLUMN_NAME = 'id'"
        )->fetch_assoc();
        $this->assertSame('PRI', $id['COLUMN_KEY'] ?? null, 'id harus primary key');
        $this->assertStringContainsString(
            'auto_increment',
            strtolower((string)($id['EXTRA'] ?? '')),
            'id harus AUTO_INCREMENT'
        );

        $unique = $this->conn->query(
            "SELECT NON_UNIQUE FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = '" . self::DB_NAME . "' AND TABLE_NAME = 'media_embeddings'
               AND INDEX_NAME = 'uq_media_embeddings_video' AND COLUMN_NAME = 'video_id' AND SEQ_IN_INDEX = 1"
        )->fetch_assoc();
        $this->assertSame(0, (int)($unique['NON_UNIQUE'] ?? -1), 'video_id harus UNIQUE');

        $check = $this->conn->query(
            "SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = '" . self::DB_NAME . "' AND CONSTRAINT_NAME = 'chk_media_embeddings_target'"
        )->fetch_assoc();
        $this->assertNotNull($check, 'harus ada CHECK XOR video_id/music_id');
        $this->assertStringContainsString('video_id', (string)($check['CHECK_CLAUSE'] ?? ''));
        $this->assertStringContainsString('music_id', (string)($check['CHECK_CLAUSE'] ?? ''));
    }

    public function testCheckAndUniqueConstraintsOnSharedTable(): void
    {
        $this->seedVideos();
        $this->conn->query(
            "INSERT INTO music (id, title, filename, user_id) VALUES (1, 'Seed', 'seed.mp3', 1)"
        );
        $insert = $this->conn->prepare(
            "INSERT INTO media_embeddings (index_version, content_hash, embedding, video_id, music_id)
             VALUES ('" . str_repeat('a', 64) . "', X'" . str_repeat('00', 32) . "',
                     X'" . str_repeat('00', 1024) . "', ?, ?)"
        );
        $videoId = 1;
        $musicId = null;
        $insert->bind_param('ii', $videoId, $musicId);

        $insert->execute();
        $this->assertSame(1, $this->totalEmbeddingRows(), 'baris dengan hanya video_id harus diterima');

        try {
            $insert->execute();
            $this->fail('video_id harus UNIQUE');
        } catch (mysqli_sql_exception $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        $videoId = 2;
        $musicId = 1;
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

    public function testMigrationRecreatesDroppedTableAndRecordsVersion11(): void
    {
        $this->conn->query('DROP TABLE media_embeddings');
        $creds = self::creds();
        $env = getenv();
        $env['MEEL_DB_NAME'] = self::DB_NAME;
        $env['MEEL_DB_HOST'] = $creds['host'];
        $env['MEEL_DB_USER'] = $creds['user'];
        $env['MEEL_DB_PASS'] = $creds['pass'];

        $command = 'MEEL_DB_NAME=' . escapeshellarg(self::DB_NAME)
            . ' /usr/bin/php database/migrate.php';
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, MEEL_ROOT, $env);
        $this->assertTrue(is_resource($process), 'migrate.php harus bisa dijalankan sebagai subprocess');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = proc_close($process);
        $output = $stdout . "\n" . $stderr;

        $this->assertSame(0, $rc, "migrate.php gagal:\n" . $output);
        $this->assertStringContainsString('Migrasi v11', $output);
        $this->assertStringContainsString('Migrasi v12', $output);
        $version = $this->conn->query('SELECT MAX(version) AS v FROM db_version')->fetch_assoc();
        $this->assertGreaterThanOrEqual(12, (int) $version['v'], 'db_version harus mencapai v12 atau lebih baru');
        $this->assertTrue($this->hasCascadeFk(), 'migrasi v11/v12 harus membuat FK ON DELETE CASCADE');
    }

    public function testIndexBackfillIncrementalAndCascadeDelete(): void
    {
        $this->seedVideos();
        $search = new VideoSemanticSearch($this->conn, $this->model());

        $this->stubGet('/__reset');
        $this->assertSame(5, $search->index(), 'backfill harus mengindeks 5 video dengan user valid');
        $this->assertSame(5, $this->stubCount(), 'satu request embedding per video yang diindeks');
        $this->assertSame(0, (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE video_id = 6'
        )->fetch_assoc()['c'], 'video dengan user yatim tidak boleh terindeks');

        $this->assertSame(0, $search->index(), 'run kedua tidak boleh mengubah apa pun');
        $this->assertSame(5, $this->stubCount(), 'run kedua tidak boleh memanggil stub lagi');

        $before = $this->conn->query('SELECT video_id, content_hash FROM media_embeddings WHERE video_id IS NOT NULL ORDER BY video_id')
            ->fetch_all(MYSQLI_ASSOC);
        $this->conn->query("UPDATE video SET title = 'Coffee Recipe Special' WHERE id = 2");
        $this->assertSame(1, $search->index(), 'hanya video yang diedit boleh dihitung ulang');
        $this->assertSame(6, $this->stubCount());
        $last = file($this->stubLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertNotFalse($last);
        $this->assertStringContainsString('Coffee Recipe Special', (string) end($last));
        $after = $this->conn->query('SELECT video_id, content_hash FROM media_embeddings WHERE video_id IS NOT NULL ORDER BY video_id')
            ->fetch_all(MYSQLI_ASSOC);
        $this->assertSame(
            count($before),
            count($after),
            'jumlah baris embedding tidak boleh berubah setelah edit'
        );
        $beforeHash = array_column($before, 'content_hash', 'video_id');
        $afterHash = array_column($after, 'content_hash', 'video_id');
        $this->assertNotSame($beforeHash[2], $afterHash[2], 'hash video yang diedit harus berubah');
        foreach ([1, 3, 4, 5] as $id) {
            $this->assertSame($beforeHash[$id], $afterHash[$id], "video #$id tidak boleh dihitung ulang");
        }

        $this->conn->query('DELETE FROM video WHERE id = 1');
        $this->assertSame(0, (int) $this->conn->query(
            'SELECT COUNT(*) AS c FROM media_embeddings WHERE video_id = 1'
        )->fetch_assoc()['c'], 'baris embedding harus hilang lewat cascade saat video dihapus');
    }

    public function testSearchExactTitleAndIndonesianParaphraseOfEnglishDescription(): void
    {
        $this->seedVideos();
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $this->model()))->index());

        $exact = $this->searchIds('Kopi Susu Spesial');
        $this->assertNotEmpty($exact);
        $this->assertSame(1, $exact[0], 'judul persis harus menjadi hasil pertama');

        $paraphrase = $this->searchIds('resep kopi rumahan');
        $this->assertNotEmpty($paraphrase);
        $this->assertSame(2, $paraphrase[0], 'parafrasa Indonesia harus menemukan deskripsi Inggris');
        $this->assertNotContains(6, $paraphrase, 'video dengan user yatim tidak boleh muncul');
    }

    public function testIrrelevantQueryAndEmptyIndexReturnNoResults(): void
    {
        $this->assertSame([], $this->searchIds('kopi susu'), 'indeks kosong harus mengembalikan []');

        $this->seedVideos();
        (new VideoSemanticSearch($this->conn, $this->model()))->index();
        $this->assertSame([], $this->searchIds('kucing peliharaan'), 'kueri irrelevan harus mengembalikan []');
    }

    public function testAliasMismatchAndDeadStubReturnNoResults(): void
    {
        $this->seedVideos();
        (new VideoSemanticSearch($this->conn, $this->model()))->index();

        $this->stopStub();
        $this->startStub(true);
        $this->assertSame([], $this->searchIds('kopi susu'), 'model alias salah harus mengembalikan []');

        $this->stopStub();
        $this->assertSame([], $this->searchIds('kopi susu'), 'stub mati harus mengembalikan []');
    }

    public function testSearchHonorsExcludeLimitAndSkipsOrphanVideo(): void
    {
        $this->seedVideos(true);
        (new VideoSemanticSearch($this->conn, $this->model()))->index();

        $excluded = $this->searchIds('kopi', 1);
        $this->assertNotEmpty($excluded);
        $this->assertNotContains(1, $excluded, 'exclude harus dihormati');
        $this->assertNotContains(6, $excluded, 'video user yatim tidak boleh muncul');

        $limited = $this->searchIds('kopi');
        $this->assertGreaterThanOrEqual(5, count($limited), 'pencarian semantik tidak dibatasi 5 hasil');
        $this->assertNotContains(6, $limited);
    }

    public function test512ModeStubReturns512NumbersAndClientAcceptsThem(): void
    {
        $this->stopStub();
        $this->startStub(false, 512);

        $this->assertSame(512, $this->stubEmbeddingLength('kopi'), 'stub mode 512 harus mengembalikan 512 angka');

        $client512 = $this->clientForDimensions(512);
        $client768 = $this->clientForDimensions(768);

        $vector = $client512->embedVideo('Kopi Susu Spesial', 'A sweet coffee drink with milk.');
        $this->assertNotNull($vector, 'klien 512 harus menerima vektor dari stub');
        $this->assertCount(EmbeddingGemmaClient::DIMENSIONS, $vector, 'klien memotong vektor menjadi 256 dimensi');
        $this->assertSame(1.0, round($vector[0], 6), 'sumbu konsep kopi tetap di indeks 0');
        $this->assertNull(
            $client768->embedVideo('Kopi Susu Spesial', 'A sweet coffee drink with milk.'),
            'klien 768 harus menolak vektor 512 dimensi'
        );

        $this->assertNotSame($client512->indexVersion(), $client768->indexVersion(), 'versi indeks 512 dan 768 harus berbeda');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $client512->indexVersion());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $client768->indexVersion());
    }

    public function testBothModesStore256DimensionalEmbeddings(): void
    {
        $this->seedVideos();

        $client768 = $this->clientForDimensions(768);
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $client768))->index());
        $rows = $this->embeddingRowsForVersion($client768->indexVersion());
        $this->assertCount(5, $rows);
        foreach ($rows as $row) {
            $this->assertSame(
                EmbeddingGemmaClient::DIMENSIONS * 4,
                (int) $row['blob_bytes'],
                'embedding mode 768 harus tersimpan sebagai 256 float32 (1024 byte)'
            );
        }

        $this->stopStub();
        $this->startStub(false, 512);
        $client512 = $this->clientForDimensions(512);
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $client512))->index());
        $rows = $this->embeddingRowsForVersion($client512->indexVersion());
        $this->assertCount(5, $rows);
        foreach ($rows as $row) {
            $this->assertSame(
                EmbeddingGemmaClient::DIMENSIONS * 4,
                (int) $row['blob_bytes'],
                'embedding mode 512 harus tersimpan sebagai 256 float32 (1024 byte)'
            );
        }
    }

    public function testSwitchingOutputDimensionsMigratesAllRowsWithoutMixingVersions(): void
    {
        $this->seedVideos();
        $client768 = $this->clientForDimensions(768);
        $version768 = $client768->indexVersion();
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $client768))->index());
        $this->assertSame(5, $this->totalEmbeddingRows());
        $this->assertCount(5, $this->embeddingRowsForVersion($version768));

        $this->stopStub();
        $this->startStub(false, 512);
        $client512 = $this->clientForDimensions(512);
        $version512 = $client512->indexVersion();
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $client512))->index());
        $this->assertSame(5, $this->totalEmbeddingRows(), 'jumlah baris tidak boleh berubah saat ganti mode');
        $this->assertCount(5, $this->embeddingRowsForVersion($version512));
        $this->assertSame([], $this->embeddingRowsForVersion($version768), 'tidak boleh ada baris versi 768 tersisa');

        $this->stopStub();
        $this->startStub();
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $this->clientForDimensions(768)))->index());
        $this->assertSame(5, $this->totalEmbeddingRows());
        $this->assertCount(5, $this->embeddingRowsForVersion($version768));
        $this->assertSame([], $this->embeddingRowsForVersion($version512), 'tidak boleh ada baris versi 512 tersisa');
    }

    public function testInvalidOutputDimensionsConfigurationReturnsNullClient(): void
    {
        $this->assertSame('NULL', $this->configuredOutcomeInProcess(257), 'dimensi 257 harus ditolak configured()');
        $this->assertSame('CLIENT', $this->configuredOutcomeInProcess(512), 'dimensi 512 harus diterima configured()');
        $this->assertSame('CLIENT', $this->configuredOutcomeInProcess(768), 'dimensi 768 harus diterima configured()');
    }
}
/* reference build: MEeL-NaCl [DNChhjJQ6QbNOxuR] */
