<?php
require_once __DIR__ . '/MediaLibrary.php';
class SearchEngine
{
    private MediaLibrary $library;
    private static array $cache = [];
    private static int $cacheSize = 50;
    const VIDEO_LIMIT = 15;
    const MUSIC_LIMIT = 10;
    const SIDEBAR_LIMIT = 15;
    const MIN_SEARCH_QUERY = 2;
    const MAX_SEARCH_QUERY = 255;
    public function __construct(mysqli $db_connection)
    {
        $this->library = new MediaLibrary($db_connection);
    }
    public function parseParams(): array
    {
        $query = self::sanitizeQuery($_GET['search'] ?? '');
        return [
            'query' => $query,
            'exclude' => isset($_GET['exclude']) ? max(0, (int)$_GET['exclude']) : 0,
            'offset' => isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0,
            'sidebar' => $this->detectSidebar(),
            'target' => $_SERVER['HTTP_HX_TARGET'] ?? '',
            'valid' => $this->isValidSearchQuery($query),
        ];
    }
    public static function sanitizeQuery(string $q): string
    {
        $q = trim($q);
        $q = mb_substr($q, 0, self::MAX_SEARCH_QUERY);
        $q = preg_replace('/[<>()~@]+/', '', $q);
        if (substr_count($q, '"') % 2 === 1) {
            $q = str_replace('"', '', $q);
        }
        preg_match_all('/"[^"]*"|\S+/', $q, $matches);
        $tokens = [];
        foreach ($matches[0] as $token) {
            if (preg_match('/^"[^"]+"$/', $token)) {
                $tokens[] = $token;
                continue;
            }
            foreach (preg_split('/[+\-]+/', $token) as $part) {
                $star = substr($part, -1) === '*' ? '*' : '';
                $part = str_replace('"', '', trim($part, '*'));
                if ($part !== '') {
                    $tokens[] = $part . $star;
                }
            }
        }
        return trim(implode(' ', $tokens));
    }
    private function isValidSearchQuery(string $q): bool
    {
        if (empty($q)) {
            return true;
        }
        return mb_strlen($q) >= self::MIN_SEARCH_QUERY;
    }
    private static function hasCjk(string $q): bool
    {
        return (bool)preg_match('/[\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}]/u', $q);
    }
    private function detectSidebar(): bool
    {
        // Sentinel memakai hx-swap="outerHTML" (target = dirinya sendiri), jadi
        // HTMX tidak mengirim HX-Target. Flag eksplisit menandai request rekom.
        if (isset($_GET['sidebar']) && $_GET['sidebar'] === '1'
            && !empty($_SERVER['HTTP_HX_REQUEST'])) {
            return true;
        }
        $target = $_SERVER['HTTP_HX_TARGET'] ?? '';
        return in_array($target, ['recommendation-column', 'music-recommendation-column'], true);
    }
    private function buildResult(?mysqli_result $data, array $params, int $limit, int $total = 0): array
    {
        $totalPages = max(1, (int)ceil($total / max($limit, 1)));
        if (!$data) {
            return [
                'results' => [],
                'count' => 0,
                'limit' => $limit,
                'offset' => $params['offset'],
                'hasMore' => false,
                'sidebar' => $params['sidebar'],
                'query' => $params['query'],
                'exclude' => $params['exclude'],
                'valid' => $params['valid'],
                'total' => $total,
                'total_pages' => $totalPages,
            ];
        }
        $rows = [];
        $idx = 0;
        while ($row = $data->fetch_assoc()) {
            if ($idx >= $limit) {
                break;
            }
            $rows[] = $row;
            $idx++;
        }
        return [
            'results' => $rows,
            'count' => count($rows),
            'limit' => $limit,
            'offset' => $params['offset'],
            'hasMore' => ($data->num_rows > $limit),
            'sidebar' => $params['sidebar'],
            'query' => $params['query'],
            'exclude' => $params['exclude'],
            'valid' => $params['valid'],
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }
    private static function getCacheKey(string $type, array $params, int $limit): string
    {
        $key = $type . ':' . md5(json_encode([
            'query' => $params['query'],
            'exclude' => $params['exclude'],
            'sidebar' => $params['sidebar'],
            'offset' => $params['offset'],
            'limit' => $limit,
            'viewer_user_id' => (int)($_SESSION['user_id'] ?? 0),
        ]));
        return $key;
    }
    public static function clearCache(): void
    {
        self::$cache = [];
    }
    private static function getFromCache(string $type, array $params, int $limit): ?array
    {
        $key = self::getCacheKey($type, $params, $limit);
        return self::$cache[$key] ?? null;
    }
    private static function setCache(string $type, array $params, array $result, int $limit): void
    {
        if (count(self::$cache) >= self::$cacheSize) {
            array_shift(self::$cache);
        }
        $key = self::getCacheKey($type, $params, $limit);
        self::$cache[$key] = $result;
    }
    /**
     * Batas ekstra untuk mengambil satu baris lebih (penentu hasMore).
     * PHP_INT_MAX + 1 overflow menjadi float, jadi dikunci di PHP_INT_MAX.
     */
    private static function fetchLimit(int $limit): int
    {
        return $limit >= PHP_INT_MAX - 1 ? PHP_INT_MAX : $limit + 1;
    }
    public function searchVideo(array $params, ?int $limit = null): array
    {
        $limit = $limit ?? ($params['sidebar'] ? self::SIDEBAR_LIMIT : self::VIDEO_LIMIT);
        $cached = self::getFromCache('video', $params, $limit);
        if ($cached !== null) {
            return $cached;
        }
        if (!$params['valid'] && !empty($params['query'])) {
            return $this->buildResult(null, $params, $limit);
        }
        $total = $this->library->countSearchVideo($params['query'], $params['exclude']);
        $likeOnly = $params['query'] !== '' && ($total === 0 || self::hasCjk($params['query']));
        if ($likeOnly) {
            $total = $this->library->countSearchVideo($params['query'], $params['exclude'], true);
        }
        $data = $this->library->searchVideo(
            $params['query'],
            $params['exclude'],
            $params['sidebar'],
            $params['offset'],
            self::fetchLimit($limit),
            $likeOnly
        );
        $result = $this->buildResult($data, $params, $limit, $total);
        self::setCache('video', $params, $result, $limit);
        return $result;
    }
    public function searchMusic(array $params, ?int $limit = null): array
    {
        $limit = $limit ?? ($params['sidebar'] ? self::SIDEBAR_LIMIT : self::MUSIC_LIMIT);
        $cached = self::getFromCache('music', $params, $limit);
        if ($cached !== null) {
            return $cached;
        }
        if (!$params['valid'] && !empty($params['query'])) {
            return $this->buildResult(null, $params, $limit);
        }
        $total = $this->library->countSearchMusic($params['query'], $params['exclude']);
        $likeOnly = $params['query'] !== '' && ($total === 0 || self::hasCjk($params['query']));
        if ($likeOnly) {
            $total = $this->library->countSearchMusic($params['query'], $params['exclude'], true);
        }
        $data = $this->library->searchMusic(
            $params['query'],
            $params['exclude'],
            $params['sidebar'],
            $params['offset'],
            self::fetchLimit($limit),
            $likeOnly
        );
        $result = $this->buildResult($data, $params, $limit, $total);
        self::setCache('music', $params, $result, $limit);
        return $result;
    }
}
/* reference build: MEeL-C5H9NO2 [b62b2020110073f3] */