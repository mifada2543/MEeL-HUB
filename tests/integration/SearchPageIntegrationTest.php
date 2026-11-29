<?php

use PHPUnit\Framework\TestCase;

require_once MEEL_ROOT . '/modules/media/VideoSemanticSearch.php';
require_once MEEL_ROOT . '/modules/media/MusicSemanticSearch.php';
require_once MEEL_ROOT . '/modules/media/UnifiedSearch.php';

/**
 * Regresi halaman pencarian terpadu (/MEeL/search).
 *
 * Endpoint asli dijalankan lewat PHP built-in server dengan router sementara.
 * Model embedding diganti stub lokal (port 8097), database memakai DB uji
 * sendiri, sehingga DB MEeL utama dan KoboldCpp (8081) tidak tersentuh.
 */
class SearchPageIntegrationTest extends TestCase
{
    private const DB_NAME = 'MEeL-search-emb-test';
    private const STUB_PORT = 8097;
    private const SERVER_PORT = 8098;
    private const MODEL = 'embeddinggemma-2-q8_0';
    private const PER_PAGE = 30;
    private const FIXTURES = 35;

    private static ?array $creds = null;
    private ?mysqli $admin = null;
    private ?mysqli $conn = null;
    private $stubProc = null;
    private $webProc = null;
    private array $stubPipes = [];
    private array $webPipes = [];
    private string $tmpRoot = '';
    private string $stubScript = '';
    private string $stubLog = '';
    private string $routerScript = '';
    private string $cookieJar = '';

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

        $this->tmpRoot = MEEL_ROOT . '/temp/searchpage_' . bin2hex(random_bytes(6));
        @mkdir($this->tmpRoot, 0777, true);
        $this->stubScript = MEEL_ROOT . '/tests/fixtures/embedding-stub.php';
        $this->stubLog = $this->tmpRoot . '/requests.log';
        $this->routerScript = $this->tmpRoot . '/router.php';
        $this->cookieJar = $this->tmpRoot . '/cookies.txt';
        $this->writeRouter();
        $this->clearRateLimits();
        $this->startStub();
        $this->startWebServer();
    }

    protected function tearDown(): void
    {
        $this->stopWebServer();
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
        $this->clearRateLimits();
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
        foreach ([MEEL_ROOT . '/database/schema.sql', MEEL_ROOT . '/arcade/schema.sql'] as $schemaPath) {
            $schema = (string) file_get_contents($schemaPath);
            if (!$this->admin->multi_query($schema)) {
                $this->fail('Gagal impor ' . basename($schemaPath) . ': ' . $this->admin->error);
            }
            do {
                if ($this->admin->error) {
                    $this->fail('Gagal impor ' . basename($schemaPath) . ': ' . $this->admin->error);
                }
                if (!$this->admin->more_results()) {
                    break;
                }
                $this->admin->next_result();
            } while (true);
            if ($this->admin->error) {
                $this->fail('Gagal impor ' . basename($schemaPath) . ': ' . $this->admin->error);
            }
        }
    }

    /**
     * auth/settings.php mengarahkan embedding ke KoboldCpp (8081). Router
     * mendefinisikan konstanta lebih dulu supaya halaman memakai stub 8097.
     * Peringatan "constant already defined" dibungkam, warning lain tampak.
     */
    private function writeRouter(): void
    {
        $root = var_export(MEEL_ROOT, true);
        $model = var_export(self::MODEL, true);
        $stubPort = self::STUB_PORT;
        $router = <<<PHP
<?php
\$__map = [
    '/MEeL/search' => $root . '/search.php',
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
\$_SERVER['SCRIPT_NAME'] = '/MEeL/search.php';
require \$__map[\$__path];
PHP;
        file_put_contents($this->routerScript, $router . "\n");
    }

    private function clearRateLimits(): void
    {
        $path = MEEL_ROOT . '/temp/ratelimit/' . md5('127.0.0.1_semantic_unified') . '.cache';
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private function startStub(bool $badAlias = false): void
    {
        $env = getenv();
        $env['MEEL_STUB_LOG'] = $this->stubLog;
        $env['MEEL_STUB_OUTPUT_DIMENSIONS'] = '512';
        if ($badAlias) {
            $env['MEEL_STUB_BAD_ALIAS'] = '1';
        } else {
            unset($env['MEEL_STUB_BAD_ALIAS']);
        }
        $command = ['/usr/bin/php', '-S', '127.0.0.1:' . self::STUB_PORT, $this->stubScript];
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', $this->tmpRoot . '/stub.err', 'a'],
        ];
        $this->stubProc = proc_open($command, $descriptors, $this->stubPipes, MEEL_ROOT, $env);
        if (!is_resource($this->stubProc)) {
            $this->fail('Gagal menjalankan stub embedding.');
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
            $this->fail('Gagal menjalankan server halaman search.');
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
            $this->fail('Server halaman search tidak siap di port ' . self::SERVER_PORT . ': ' . $stderr);
        }

        // Socket terbuka belum cukup: config.php bisa exit(1) tanpa isi response.
        $probeUrl = 'http://127.0.0.1:' . self::SERVER_PORT . '/__preflight';
        $curl = curl_init($probeUrl);
        if ($curl === false) {
            $this->stopWebServer();
            $this->fail('Preflight halaman search: curl tidak tersedia.');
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
            $this->fail('Preflight halaman search gagal: http=' . $code
                . ' body=' . substr($body, 0, 160) . ' stderr=' . $stderr);
        }
    }

    private function stopProcess(&$process, array &$pipes, int $port): void
    {
        if (is_resource($process)) {
            proc_terminate($process, 15);
            for ($i = 0; $i < 100; $i++) {
                if (!proc_get_status($process)['running']) {
                    break;
                }
                usleep(20000);
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
            proc_close($process);
            $process = null;
        }
        $pipes = [];
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.05);
            if ($socket === false) {
                return;
            }
            fclose($socket);
            usleep(20000);
        }
    }

    private function stopStub(): void
    {
        $this->stopProcess($this->stubProc, $this->stubPipes, self::STUB_PORT);
    }

    private function stopWebServer(): void
    {
        $this->stopProcess($this->webProc, $this->webPipes, self::SERVER_PORT);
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
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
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
        // Stub berjalan dengan MEEL_STUB_OUTPUT_DIMENSIONS=512, jadi klien
        // in-process juga dibentuk dengan 512 lewat constructor private.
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
            512,
        ]);
        return $client;
    }

    private function indexBoth(): void
    {
        $client = $this->model();
        $this->assertSame(self::FIXTURES, (new VideoSemanticSearch($this->conn, $client))->index());
        $this->assertSame(self::FIXTURES, (new MusicSemanticSearch($this->conn, $client))->index());
    }

    private function request(string $query): array
    {
        $curl = curl_init('http://127.0.0.1:' . self::SERVER_PORT . '/MEeL/search?' . $query);
        if ($curl === false) {
            $this->fail('Gagal membuat request ke halaman search.');
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Accept: text/html'],
            CURLOPT_COOKIEJAR => $this->cookieJar,
            CURLOPT_COOKIEFILE => $this->cookieJar,
            CURLOPT_TIMEOUT_MS => 15000,
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        $this->assertIsString($body, 'Halaman search harus merespons: ' . $error);
        $this->assertSame(200, $status, 'Halaman search harus merespons 200. Respons: ' . (string) $body);
        return ['status' => $status, 'body' => (string) $body];
    }

    private function cardCount(string $body): int
    {
        return substr_count($body, 'data-kind="');
    }

    /** @return array<int, string> */
    private function cardTitles(string $body): array
    {
        preg_match_all('/search-card-title[^>]*>(.*?)<\/span>/s', $body, $matches);
        return array_map(
            static fn (string $title): string => html_entity_decode(trim($title), ENT_QUOTES, 'UTF-8'),
            $matches[1] ?? []
        );
    }

    /** @return array<int, array{kind: string, id: string, html: string}> */
    private function parseCards(string $body): array
    {
        preg_match_all('/<a\b([^>]*\bclass="search-card group"[^>]*)>(.*?)<\/a>/s', $body, $matches, PREG_SET_ORDER);
        $cards = [];
        foreach ($matches as $match) {
            $kind = preg_match('/\bdata-kind="([^"]+)"/', $match[1], $kindMatch) ? $kindMatch[1] : '';
            $id = preg_match('/\bdata-id="([^"]+)"/', $match[1], $idMatch) ? $idMatch[1] : '';
            $cards[] = ['kind' => $kind, 'id' => $id, 'html' => $match[2]];
        }
        return $cards;
    }

    private function spanText(string $html, string $class): ?string
    {
        $pattern = '/<span class="' . preg_quote($class, '/') . '"[^>]*>(.*?)<\/span>/s';
        if (!preg_match($pattern, $html, $match)) {
            return null;
        }
        return trim(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'));
    }

    /**
     * Kartu baru: thumb + badge + judul + sub (uploader/artist) + tayangan.
     *
     * @return array<int, array{kind: string, id: string, html: string}>
     */
    private function assertCardStructure(string $body): array
    {
        $cards = $this->parseCards($body);
        $this->assertNotEmpty($cards, 'harus ada kartu yang diperiksa');
        $this->assertCount($this->cardCount($body), $cards, 'semua kartu harus terparse');

        foreach ($cards as $index => $card) {
            $label = 'kartu #' . ($index + 1);
            $this->assertContains($card['kind'], ['video', 'music'], $label . ' punya data-kind yang valid');
            $this->assertMatchesRegularExpression('/^\d+$/', $card['id'], $label . ' punya data-id numerik');
            $this->assertStringContainsString('<span class="search-card-thumb">', $card['html'], $label . ' punya .search-card-thumb');
            $this->assertSame(1, preg_match('/<img\b[^>]*>/i', $card['html'], $imgMatch), $label . ' punya gambar');
            $imgTag = $imgMatch[0];
            $this->assertStringContainsString('class="search-card-img"', $imgTag, $label . ' gambar punya .search-card-img');
            $this->assertStringContainsString('width="240"', $imgTag, $label . ' gambar punya width');
            $this->assertStringContainsString('height="135"', $imgTag, $label . ' gambar punya height');
            $expectedBadge = $card['kind'] === 'music' ? 'MUSIK' : 'VIDEO';
            $this->assertSame($expectedBadge, $this->spanText($card['html'], 'search-card-badge'), $label . ' badge sesuai data-kind');
            $title = $this->spanText($card['html'], 'search-card-title');
            $this->assertNotNull($title, $label . ' punya .search-card-title');
            $this->assertNotSame('', $title, $label . ' judul tidak kosong');
            $views = $this->spanText($card['html'], 'search-card-views');
            $this->assertNotNull($views, $label . ' punya .search-card-views');
            $this->assertStringContainsString('tayangan', $views, $label . ' menampilkan jumlah tayangan');

            if ($card['kind'] === 'music') {
                $artist = $this->spanText($card['html'], 'search-card-sub search-card-artist');
                $this->assertNotNull($artist, $label . ' musik punya .search-card-sub.search-card-artist');
                $this->assertStringContainsString('Coffee Artist', $artist, $label . ' menampilkan artist');
            } else {
                $uploader = $this->spanText($card['html'], 'search-card-sub');
                $this->assertNotNull($uploader, $label . ' video punya .search-card-sub');
                $this->assertStringContainsString('search_user', $uploader, $label . ' menampilkan uploader');
                $this->assertStringNotContainsString('Coffee Artist', $uploader, $label . ' video tidak menampilkan artist');
            }
        }

        return $cards;
    }

    /** Urutan relevansi yang diharapkan, dihitung dengan model/koneksi yang sama. */
    private function expectedSemanticTitles(string $query): array
    {
        $engine = new UnifiedSearch($this->conn);
        $items = $engine->semantic(['query' => $query, 'exclude' => 0, 'valid' => true], $this->model(), PHP_INT_MAX, 0.0);
        return array_map(static fn (array $item): string => (string)($item['title'] ?? ''), $items);
    }

    private function seedFixtures(): void
    {
        $this->conn->query(
            "INSERT INTO users (id, username, role, password, is_active) VALUES (1, 'search_user', 'user', 'x', 1)"
        );
        $videos = [[1, 'Coffee', 'A short clip about coffee beans.', 1]];
        for ($id = 2; $id <= self::FIXTURES; $id++) {
            $description = $id % 2 === 0
                ? 'A coffee clip with a dance performance.'
                : 'A cup of coffee brewed at home.';
            $videos[] = [$id, 'Coffee Recipe ' . $id, $description, 1];
        }
        // Pengalih: user yatim, tidak boleh terindeks maupun muncul.
        $videos[] = [36, 'Coffee Stranger', 'A coffee clip with a missing uploader.', 999999];

        $tracks = [[1, 'Coffee Song', 'Coffee Artist', 'Coffee Album', 'A soft coffee tune.', 1]];
        for ($id = 2; $id <= self::FIXTURES; $id++) {
            $description = $id % 2 === 0
                ? 'A coffee song with piano music.'
                : 'A gentle coffee tune for the morning.';
            $tracks[] = [$id, 'Coffee Song ' . $id, 'Coffee Artist', 'Coffee Album', $description, 1];
        }
        $tracks[] = [36, 'Lost Coffee', 'Unknown Artist', 'Unknown Album', 'A coffee song with a missing uploader.', 999999];

        $this->conn->query('SET FOREIGN_KEY_CHECKS = 0');
        $stmt = $this->conn->prepare(
            'INSERT INTO video (id, title, description, filename, search_metadata, user_id) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($videos as [$id, $title, $description, $userId]) {
            $filename = 'search_' . $id . '.mp4';
            $metadata = $title . ' ' . $description;
            $stmt->bind_param('issssi', $id, $title, $description, $filename, $metadata, $userId);
            $stmt->execute();
        }
        $stmt->close();

        $stmt = $this->conn->prepare(
            'INSERT INTO music (id, title, artist, album, description, filename, search_metadata, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($tracks as [$id, $title, $artist, $album, $description, $userId]) {
            $filename = 'search_' . $id . '.mp3';
            $metadata = implode(' ', [$title, $artist, $album, $description]);
            $stmt->bind_param('issssssi', $id, $title, $artist, $album, $description, $filename, $metadata, $userId);
            $stmt->execute();
        }
        $stmt->close();
        $this->conn->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function testKeywordMatchRendersOneListWithoutGroupHeadings(): void
    {
        $this->seedFixtures();
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        $body = $this->request('q=coffee&semantic=1')['body'];

        $this->assertSame(self::PER_PAGE, $this->cardCount($body), 'halaman pertama memuat 30 kartu');
        $this->assertGreaterThan(5, $this->cardCount($body), 'hasil tidak dibatasi 5');
        $this->assertStringContainsString('data-kind="video"', $body);
        $this->assertStringContainsString('data-kind="music"', $body);
        $cards = $this->assertCardStructure($body);
        $this->assertContains('video', array_column($cards, 'kind'));
        $this->assertContains('music', array_column($cards, 'kind'));
        $this->assertMatchesRegularExpression(
            '/<span class="search-card-sub search-card-artist">Coffee Artist<\/span>/',
            $body,
            'kartu musik menampilkan artis di .search-card-sub.search-card-artist'
        );
        $this->assertDoesNotMatchRegularExpression('/<h[23][^>]*>/i', $body, 'tidak boleh ada heading grup per jenis');
        $titles = $this->cardTitles($body);
        $this->assertSame('Coffee', $titles[0] ?? null, 'kartu pertama paling relevan dengan kueri');
        $this->assertStringContainsString('id="search-more"', $body);
        $this->assertStringContainsString('hx-trigger="revealed"', $body, 'sentinel dimuat saat terlihat');
        $this->assertSame($before, $this->stubCount(), 'keyword match tidak boleh memanggil model');
        $this->assertStringNotContainsString('Fatal error', $body);
    }

    public function testPartialBatchUsesSessionCacheAndSkipsModel(): void
    {
        $this->seedFixtures();
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        $first = $this->request('q=coffee&semantic=1')['body'];
        $this->assertSame(self::PER_PAGE, $this->cardCount($first));

        $partial = $this->request('q=coffee&semantic=1&offset=30&partial=1')['body'];

        $this->assertSame(self::PER_PAGE, substr_count($partial, 'data-kind="'), 'batch lanjutan memuat 30 kartu');
        $this->assertCardStructure($partial);
        $this->assertStringContainsString('id="search-more"', $partial);
        $this->assertStringContainsString('hx-trigger="revealed"', $partial, 'sentinel batch lanjutan tetap revealed');
        $this->assertStringContainsString('offset=60', $partial);
        $this->assertStringNotContainsString('<!DOCTYPE', $partial, 'partial tidak boleh merender layout halaman');
        $this->assertSame($before, $this->stubCount(), 'partial harus memakai cache session, bukan model');
        $this->assertStringNotContainsString('Fatal error', $partial);
    }

    public function testSemanticFallbackSortsAllResultsByDescendingScore(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        // Hitung urutan relevansi lebih dulu, lalu reset penghitung stub supaya
        // permintaan halaman benar-benar terlihat sebagai satu embed kueri.
        $expected = $this->expectedSemanticTitles('espresso');
        $this->assertGreaterThan(5, count($expected));
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        // "espresso" tidak cocok keyword mana pun, tetapi sumbu kopi pada stub.
        $body = $this->request('q=espresso&semantic=1')['body'];

        $this->assertGreaterThan(5, $this->cardCount($body), 'semantic tidak dibatasi 5');
        $this->assertStringContainsString('data-kind="video"', $body);
        $this->assertStringContainsString('data-kind="music"', $body);
        $this->assertStringContainsString('aria-label="Video:', $body, 'label jenis tetap ada');
        $this->assertStringContainsString('aria-label="Musik:', $body, 'label jenis tetap ada');
        $cards = $this->assertCardStructure($body);
        $this->assertContains('video', array_column($cards, 'kind'));
        $this->assertContains('music', array_column($cards, 'kind'));
        $this->assertMatchesRegularExpression(
            '/<span class="search-card-sub search-card-artist">Coffee Artist<\/span>/',
            $body,
            'kartu musik menampilkan artis di .search-card-sub.search-card-artist'
        );
        $this->assertDoesNotMatchRegularExpression('/<h[23][^>]*>/i', $body);
        $this->assertSame(
            array_slice($expected, 0, self::PER_PAGE),
            $this->cardTitles($body),
            'kartu mengikuti urutan _score menurun'
        );
        $this->assertSame($before + 1, $this->stubCount(), 'kueri hanya diembed sekali');
        $this->assertStringNotContainsString('Fatal error', $body);
    }

    public function testEmptyAndShortQueriesShowNoticeWithoutModelCall(): void
    {
        $this->seedFixtures();
        $this->indexBoth();
        $this->stubGet('/__reset');
        $before = $this->stubCount();

        $empty = $this->request('q=&semantic=1')['body'];
        $this->assertStringContainsString('Masukkan kata kunci', $empty);
        $this->assertSame(0, $this->cardCount($empty));

        $short = $this->request('q=a&semantic=1')['body'];
        $this->assertStringContainsString('Kata kunci minimal 2 karakter.', $short);
        $this->assertSame(0, $this->cardCount($short));

        $this->assertSame($before, $this->stubCount(), 'kueri kosong/pendek tidak boleh memanggil model');
        $this->assertStringNotContainsString('Fatal error', $empty);
        $this->assertStringNotContainsString('Fatal error', $short);
    }

    public function testBadAliasAndDeadStubFallBackWithoutFatalError(): void
    {
        $this->seedFixtures();
        $this->indexBoth();

        $this->stopStub();
        $this->startStub(true); // wrong alias

        $badAlias = $this->request('q=espresso&semantic=1')['body'];
        $this->assertSame(0, $this->cardCount($badAlias), 'alias salah tidak boleh mengembalikan hasil');
        $this->assertStringNotContainsString('Fatal error', $badAlias);

        $this->stopStub(); // stub mati

        $dead = $this->request('q=espresso&semantic=1')['body'];
        $this->assertSame(0, $this->cardCount($dead), 'stub mati tidak boleh mengembalikan hasil');
        $this->assertStringNotContainsString('Fatal error', $dead);
    }
}
/* reference build: MEeL-C3H7NO2S [xp0m13Fgfqy7Su1h] */
