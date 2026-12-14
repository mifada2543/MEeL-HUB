<?php

require_once MEEL_ROOT . '/modules/media/VideoSemanticSearch.php';
require_once MEEL_ROOT . '/modules/media/MusicSemanticSearch.php';
require_once __DIR__ . '/support/IntegrationTestCase.php';
require_once __DIR__ . '/support/HttpEndpointStubTrait.php';

/**
 * Regresi pencarian semantik pada endpoint watch (sidebar rekomendasi).
 *
 * Menjalankan endpoint asli lewat PHP built-in server dengan router sementara:
 *   /MEeL/video/search -> video/search_video.php
 *   /MEeL/music/search -> music/search_music.php
 * Model embedding diganti stub lokal (port 8093), database memakai DB uji
 * sendiri, sehingga DB MEeL utama dan llama-server (8081) tidak tersentuh.
 */
class WatchSearchSemanticIntegrationTest extends IntegrationTestCase
{
    use HttpEndpointStubTrait;

    protected const DB_NAME = 'MEeL-watch-emb-test';
    private const STUB_PORT = 8093;
    private const SERVER_PORT = 8094;
    private const MODEL = 'embeddinggemma-2-q8_0';
    private const VIDEO_TARGET = 'recommendation-column';
    private const MUSIC_TARGET = 'music-recommendation-column';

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

        $this->tmpRoot = MEEL_ROOT . '/temp/watchsem_' . bin2hex(random_bytes(6));
        @mkdir($this->tmpRoot, 0777, true);
        $this->stubScript = MEEL_ROOT . '/tests/fixtures/embedding-stub.php';
        $this->stubLog = $this->tmpRoot . '/requests.log';
        $this->routerScript = $this->tmpRoot . '/router.php';
        $this->writeRouter();
        $this->clearRateLimits();
        $this->startStub();
        $this->startWebServer();
    }

    /**
     * auth/settings.php mengarahkan embedding ke KoboldCpp (8081). Router
     * mendefinisikan konstanta lebih dulu supaya endpoint memakai stub 8093.
     * Peringatan "constant already defined" dari settings.php dibungkam,
     * warning lain tetap tampak di respons.
     */
    private function writeRouter(): void
    {
        $root = var_export(MEEL_ROOT, true);
        $model = var_export(self::MODEL, true);
        $stubPort = self::STUB_PORT;
        $router = <<<PHP
<?php
\$__map = [
    '/MEeL/video/search' => $root . '/video/search_video.php',
    '/MEeL/music/search' => $root . '/music/search_music.php',
];
\$__path = parse_url(\$_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (\$__path === '/__preflight') {
    echo 'ok';
    return true;
}
if (!isset(\$__map[\$__path])) {
    http_response_code(404);
    echo 'not_found';
    return false;
}
if (!defined('MEEL_EMBEDDING_URL')) {
    define('MEEL_EMBEDDING_URL', 'http://127.0.0.1:$stubPort/v1/embeddings');
}
if (!defined('MEEL_EMBEDDING_MODEL')) {
    define('MEEL_EMBEDDING_MODEL', $model);
}
if (!defined('MEEL_EMBEDDING_OUTPUT_DIMENSIONS')) {
    define('MEEL_EMBEDDING_OUTPUT_DIMENSIONS', 512);
}
set_error_handler(static function (int \$errno, string \$errstr): bool {
    return \$errno === E_WARNING && str_contains(\$errstr, 'already defined');
});
\$_SERVER['SCRIPT_NAME'] = \$__path === '/MEeL/video/search'
    ? '/MEeL/video/search_video.php'
    : '/MEeL/music/search_music.php';
require \$__map[\$__path];
PHP;
        file_put_contents($this->routerScript, $router . "\n");
    }

    private function clearRateLimits(): void
    {
        $dir = MEEL_ROOT . '/temp/ratelimit';
        foreach (['semantic_video', 'semantic_music'] as $endpoint) {
            $path = $dir . '/' . md5('127.0.0.1_' . $endpoint) . '.cache';
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function startWebServer(): void
    {
        $creds = self::creds();
        $env = getenv();
        $env['MEEL_DB_HOST'] = $creds['host'];
        $env['MEEL_DB_USER'] = $creds['user'];
        $env['MEEL_DB_PASS'] = $creds['pass'];
        $env['MEEL_DB_NAME'] = self::DB_NAME;

        $command = ['/usr/bin/php', '-S', '127.0.0.1:' . self::SERVER_PORT, $this->routerScript];
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $this->tmpRoot . '/web.log', 'a'],
            2 => ['file', $this->tmpRoot . '/web.err', 'a'],
        ];
        $this->webProc = proc_open($command, $descriptors, $this->webPipes, MEEL_ROOT, $env);
        if (!is_resource($this->webProc)) {
            $this->fail('Gagal menjalankan server endpoint watch.');
        }
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            $status = proc_get_status($this->webProc);
            if (!$status['running']) {
                break;
            }
            $socket = @fsockopen('127.0.0.1', self::SERVER_PORT, $errno, $errstr, 0.1);
            if ($socket !== false) {
                fclose($socket);
                $ready = true;
                break;
            }
            usleep(50000);
        }
        if (!$ready) {
            $stderr = is_file($this->tmpRoot . '/web.err')
                ? (string) file_get_contents($this->tmpRoot . '/web.err') : '';
            $this->stopWebServer();
            $this->fail('Server endpoint tidak siap di port ' . self::SERVER_PORT . ': ' . $stderr);
        }

        $probeUrl = 'http://127.0.0.1:' . self::SERVER_PORT . '/__preflight';
        $curl = curl_init($probeUrl);
        if ($curl === false) {
            $this->stopWebServer();
            $this->fail('Preflight endpoint watch: curl tidak tersedia.');
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => 15000,
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
        ]);
        $body = (string) curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($code !== 200 || trim($body) === '') {
            $stderr = is_file($this->tmpRoot . '/web.err')
                ? (string) file_get_contents($this->tmpRoot . '/web.err') : '';
            $this->stopWebServer();
            $this->fail('Preflight endpoint watch gagal: http=' . $code
                . ' body=' . substr($body, 0, 160) . ' stderr=' . $stderr);
        }
    }

    private function indexBoth(): void
    {
        $client = $this->model();
        $this->assertSame(5, (new VideoSemanticSearch($this->conn, $client))->index());
        $this->assertSame(5, (new MusicSemanticSearch($this->conn, $client))->index());
    }

    private function request(string $path, string $target = ''): array
    {
        $headers = ['HX-Request: true', 'Accept: text/html'];
        if ($target !== '') {
            $headers[] = 'HX-Target: ' . $target;
        }
        $curl = curl_init('http://127.0.0.1:' . self::SERVER_PORT . $path);
        if ($curl === false) {
            $this->fail('Gagal membuat request ke endpoint watch.');
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT_MS => 10000,
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        $this->assertIsString($body, 'Endpoint watch harus merespons: ' . $error);
        $this->assertSame(200, $status, 'Endpoint watch harus merespons 200. Respons: ' . (string) $body);
        return ['status' => $status, 'body' => (string) $body];
    }

    private function itemCount(string $body): int
    {
        return substr_count($body, 'rekomendasi-item');
    }

    private function seedFixtures(): void
    {
        $this->conn->query(
            "INSERT INTO users (id, username, role, password, is_active) VALUES (1, 'watch_user', 'user', 'x', 1)"
        );
        $videos = [
            [1, 'Coffee Recipe', 'Learn how to brew the perfect coffee at home.', 1],
            [2, 'Morning Brew', 'A cup of coffee with milk in the morning.', 1],
            [3, 'Coffee Art', 'Latte foam patterns shown on a quiet table.', 1],
            [4, 'Dance Performance', 'A traditional dance performed on stage.', 1],
            [5, 'Indie Guitar Music', 'An indie music playlist for a quiet afternoon.', 1],
            [6, 'Coffee Stranger', 'A coffee clip with a missing uploader.', 999999],
        ];
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 0');
        $stmt = $this->conn->prepare(
            'INSERT INTO video (id, title, description, filename, search_metadata, user_id) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($videos as [$id, $title, $description, $userId]) {
            $filename = 'watch_' . $id . '.mp4';
            $metadata = $title . ' ' . $description;
            $stmt->bind_param('issssi', $id, $title, $description, $filename, $metadata, $userId);
            $stmt->execute();
        }
        $stmt->close();

        $tracks = [
            [1, 'Coffee at Dawn', 'Morning Brew', 'Slow Mornings', 'A soft acoustic tune to start the day.', 1],
            [2, 'Home Brew', 'Recipe Notes', 'Coffee Kitchen', 'Follow the recipe to brew coffee at home.', 1],
            [3, 'Dance in the Rain', 'Stage Lights', 'Live Performance', 'An energetic dance track recorded on stage.', 1],
            [4, 'Guitar Lullaby', 'Quiet Strings', 'Evening Songs', 'A calm instrumental guitar piece for relaxation.', 1],
            [5, 'Melody Box', 'Piano House', 'Soft Keys', 'A piano melody for a quiet afternoon.', 1],
            [6, 'Lost Coffee', 'Unknown Artist', 'Unknown Album', 'A coffee song with a missing uploader.', 999999],
        ];
        $stmt = $this->conn->prepare(
            'INSERT INTO music (id, title, artist, album, description, filename, search_metadata, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($tracks as [$id, $title, $artist, $album, $description, $userId]) {
            $filename = 'watch_' . $id . '.mp3';
            $metadata = implode(' ', [$title, $artist, $album, $description]);
            $stmt->bind_param('issssssi', $id, $title, $artist, $album, $description, $filename, $metadata, $userId);
            $stmt->execute();
        }
        $stmt->close();
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function testWatchVideoSemanticSearchRendersSidebarHeadingAndCards(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        $expected = count((new VideoSemanticSearch($this->conn, $this->model()))->search('espresso', 0, 0.0));
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        $response = $this->request(
            '/MEeL/video/search?search=espresso&semantic=1&sidebar=1',
            self::VIDEO_TARGET
        );
        $body = $response['body'];

        $this->assertStringContainsString('Video terkait', $body);
        $items = $this->itemCount($body);
        $this->assertGreaterThan(0, $items, 'kartu rekomendasi video harus dirender');
        $this->assertSame($expected, $items, 'semantic search tidak dibatasi 5 hasil; semua hasil relevan dirender');
        $this->assertStringContainsString('htmx-added', $body, 'kartu sidebar harus memakai renderer htmx');
        $this->assertGreaterThan($before, $this->stubCount(), 'stub embedding harus dipanggil');
        $this->assertStringNotContainsString('Fatal error', $body);
    }

    public function testWatchMusicSemanticSearchRendersSidebarHeadingAndCards(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        $expected = count((new MusicSemanticSearch($this->conn, $this->model()))->search('espresso', 0, 0.0));
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        $response = $this->request(
            '/MEeL/music/search?search=espresso&semantic=1&sidebar=1',
            self::MUSIC_TARGET
        );
        $body = $response['body'];

        $this->assertStringContainsString('Lagu terkait', $body);
        $items = $this->itemCount($body);
        $this->assertGreaterThan(0, $items, 'kartu rekomendasi musik harus dirender');
        $this->assertSame($expected, $items, 'semantic search musik tidak dibatasi 5 hasil; semua hasil relevan dirender');
        $this->assertStringContainsString('htmx-added', $body, 'kartu sidebar harus memakai renderer htmx');
        $this->assertGreaterThan($before, $this->stubCount(), 'stub embedding harus dipanggil');
        $this->assertStringNotContainsString('Fatal error', $body);
    }

    public function testKeywordMatchSkipsSemanticOnBothWatchEndpoints(): void
    {
        $this->seedFixtures();
        $before = $this->stubCount();

        $video = $this->request(
            '/MEeL/video/search?search=Recipe&semantic=1&sidebar=1',
            self::VIDEO_TARGET
        )['body'];
        $this->assertStringNotContainsString('Video terkait', $video);
        $this->assertGreaterThan(0, $this->itemCount($video), 'hasil keyword tetap dirender sebagai kartu');

        $music = $this->request(
            '/MEeL/music/search?search=Recipe&semantic=1&sidebar=1',
            self::MUSIC_TARGET
        )['body'];
        $this->assertStringNotContainsString('Lagu terkait', $music);
        $this->assertGreaterThan(0, $this->itemCount($music), 'hasil keyword tetap dirender sebagai kartu');

        $this->assertSame($before, $this->stubCount(), 'keyword match tidak boleh memanggil model');
    }

    public function testSentinelsNeverCallTheModel(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        $cases = [
            ['/MEeL/video/search?search=&semantic=1&sidebar=1', self::VIDEO_TARGET, 'Video terkait'],
            ['/MEeL/video/search?search=espresso&offset=15&sidebar=1&semantic=1', self::VIDEO_TARGET, 'Video terkait'],
            ['/MEeL/music/search?search=&semantic=1&sidebar=1', self::MUSIC_TARGET, 'Lagu terkait'],
            ['/MEeL/music/search?search=espresso&offset=15&sidebar=1&semantic=1', self::MUSIC_TARGET, 'Lagu terkait'],
            ['/MEeL/video/search?search=espresso&sidebar=1&semantic=1', 'some-other-column', 'Video terkait'],
            ['/MEeL/music/search?search=espresso&sidebar=1&semantic=1', 'some-other-column', 'Lagu terkait'],
        ];
        foreach ($cases as [$path, $target, $heading]) {
            $body = $this->request($path, $target)['body'];
            $this->assertStringNotContainsString($heading, $body, 'sentinel tidak boleh memunculkan heading: ' . $path);
            $this->assertStringNotContainsString('Fatal error', $body);
        }
        $this->assertSame($before, $this->stubCount(), 'sentinel tidak boleh memanggil model');
    }

    public function testSemanticFallbackRanksLowScoringVideosInsteadOfEmpty(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        $model = $this->model();
        $vector = $model->embedQuery('prabowo');
        $expected = (new VideoSemanticSearch($this->conn, $model))
            ->searchWithVector($vector, 0, PHP_INT_MAX, 0.0);
        $this->assertGreaterThan(0, count($expected), 'stub harus memberi peringkat untuk kueri tanpa konsep');

        $body = $this->request('/MEeL/video/search?search=prabowo&semantic=1', self::VIDEO_TARGET)['body'];

        $this->assertStringNotContainsString('Video tidak ditemukan.', $body);
        $this->assertSame(count($expected), $this->itemCount($body));
        preg_match_all('/data-id="(\d+)"/', $body, $matches);
        $this->assertSame(
            array_map(static fn (array $v): int => (int)$v['id'], $expected),
            array_map('intval', $matches[1]),
            'kartu harus diurutkan dari paling relevan ke kurang relevan'
        );
    }

    public function testSemanticFallbackRanksLowScoringMusicInsteadOfEmpty(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        $model = $this->model();
        $vector = $model->embedQuery('prabowo');
        $expected = (new MusicSemanticSearch($this->conn, $model))
            ->searchWithVector($vector, 0, PHP_INT_MAX, 0.0);
        $this->assertGreaterThan(0, count($expected), 'stub harus memberi peringkat untuk kueri tanpa konsep');

        $body = $this->request('/MEeL/music/search?search=prabowo&semantic=1', self::MUSIC_TARGET)['body'];

        $this->assertStringNotContainsString('Tidak ada lagu ditemukan.', $body);
        $this->assertSame(count($expected), $this->itemCount($body));
        preg_match_all('/data-id="(\d+)"/', $body, $matches);
        $this->assertSame(
            array_map(static fn (array $v): int => (int)$v['id'], $expected),
            array_map('intval', $matches[1]),
            'kartu musik harus diurutkan dari paling relevan ke kurang relevan'
        );
    }

    public function testBadAliasAndDeadStubFallBackWithoutFatalError(): void
    {
        $this->seedFixtures();
        $this->indexBoth();

        $this->stopStub();
        $this->startStub(true);

        $video = $this->request(
            '/MEeL/video/search?search=espresso&semantic=1&sidebar=1',
            self::VIDEO_TARGET
        )['body'];
        $this->assertStringNotContainsString('Video terkait', $video);
        $this->assertStringNotContainsString('Fatal error', $video);
        $this->assertStringContainsString('Video tidak ditemukan.', $video);

        $music = $this->request(
            '/MEeL/music/search?search=espresso&semantic=1&sidebar=1',
            self::MUSIC_TARGET
        )['body'];
        $this->assertStringNotContainsString('Lagu terkait', $music);
        $this->assertStringNotContainsString('Fatal error', $music);
        $this->assertStringContainsString('Tidak ada lagu ditemukan.', $music);

        $this->stopStub();

        $videoDead = $this->request(
            '/MEeL/video/search?search=espresso&semantic=1&sidebar=1',
            self::VIDEO_TARGET
        )['body'];
        $this->assertStringNotContainsString('Video terkait', $videoDead);
        $this->assertStringNotContainsString('Fatal error', $videoDead);
        $this->assertStringContainsString('Video tidak ditemukan.', $videoDead);

        $musicDead = $this->request(
            '/MEeL/music/search?search=espresso&semantic=1&sidebar=1',
            self::MUSIC_TARGET
        )['body'];
        $this->assertStringNotContainsString('Lagu terkait', $musicDead);
        $this->assertStringNotContainsString('Fatal error', $musicDead);
        $this->assertStringContainsString('Tidak ada lagu ditemukan.', $musicDead);
    }
}
/* reference build: MEeL-C5H5N5O [I9Q1TrmR9+OW2xmD] */
