<?php

require_once __DIR__ . '/EmbeddingGemmaClient.php';
require_once __DIR__ . '/MediaLibrary.php';

final class VideoSemanticSearch
{
    private const BATCH_SIZE = 100;
    private const CONTENT_HASH = "UNHEX(SHA2(CONCAT(HEX(v.title), ':', HEX(COALESCE(v.description, ''))), 256))";

    public function __construct(
        private mysqli $conn,
        private EmbeddingGemmaClient $model,
        private bool $thumbnailIndex = false
    ) {
    }

    private function indexVersion(): string
    {
        $version = $this->model->indexVersion();
        return $this->thumbnailIndex ? hash('sha256', $version . ':thumbnail-jpeg-384-v1') : $version;
    }

    private function embeddingTable(): string
    {
        return $this->thumbnailIndex ? 'video_thumbnail_embeddings' : 'media_embeddings';
    }

    private function freshnessCondition(): string
    {
        return $this->thumbnailIndex ? 'e.thumbnail_name = BINARY v.thumbnail' : 'e.content_hash = ' . self::CONTENT_HASH;
    }

    public function index(?int $onlyId = null): int
    {
        if (!$this->takeLock('index')) {
            return 0;
        }
        try {
            if ($this->thumbnailIndex) {
                require_once __DIR__ . '/VideoThumbnailIndexer.php';
                return (new VideoThumbnailIndexer($this->conn, $this->model))->index($this->indexVersion(), $onlyId);
            }
            return $this->indexPendingVideos($onlyId);
        } finally {
            $this->releaseLock('index');
        }
    }

    private function indexPendingVideos(?int $onlyId = null): int
    {
        $hash = self::CONTENT_HASH;
        $version = $this->model->indexVersion();
        $publicCondition = MediaLibrary::publicVideoCondition('v');
        $where = $onlyId !== null
            ? "v.id = ? AND (e.video_id IS NULL OR e.index_version <> ? OR e.content_hash <> $hash) AND $publicCondition"
            : "v.id > ? AND (e.video_id IS NULL OR e.index_version <> ? OR e.content_hash <> $hash) AND $publicCondition";
        $pending = $this->conn->prepare(
            "SELECT v.id, v.title, v.description, $hash AS content_hash
             FROM video v JOIN users u ON u.id = v.user_id
             LEFT JOIN media_embeddings e ON e.video_id = v.id
             WHERE $where
             ORDER BY v.id LIMIT " . self::BATCH_SIZE
        );
        // Save only if the video still has the same content after inference.
        $save = $this->conn->prepare(
            "INSERT INTO media_embeddings (video_id, index_version, content_hash, embedding)
             SELECT v.id, ?, ?, ? FROM video v WHERE v.id = ? AND $hash = ? AND $publicCondition
             ON DUPLICATE KEY UPDATE index_version = VALUES(index_version),
                 content_hash = VALUES(content_hash), embedding = VALUES(embedding)"
        );
        $cursor = 0;
        $indexed = 0;
        while (true) {
            $pending->execute($onlyId !== null ? [$onlyId, $version] : [$cursor, $version]);
            $videos = $pending->get_result()->fetch_all(MYSQLI_ASSOC);
            if ($videos === []) {
                return $indexed;
            }
            $documents = [];
            foreach ($videos as $video) {
                $documents[(int)$video['id']] = $this->model->buildDocument(
                    (string)$video['title'],
                    (string)($video['description'] ?? '')
                );
            }
            try {
                $vectors = $this->model->embedMany($documents);
            } catch (RuntimeException $exception) {
                throw new RuntimeException('Embedding video gagal: ' . $exception->getMessage(), 0, $exception);
            }
            foreach ($videos as $video) {
                $id = (int)$video['id'];
                $cursor = $id;
                if (!isset($vectors[$id])) {
                    throw new RuntimeException("Embedding gagal untuk video #{$id}. Jalankan ulang setelah model siap.");
                }
                $contentHash = $video['content_hash'];
                $save->execute([$version, $contentHash, pack('g*', ...$vectors[$id]), $id, $contentHash]);
                $indexed += (int)($save->affected_rows > 0);
            }
            if ($onlyId !== null) {
                return $indexed;
            }
        }
    }

    public function hasReadyIndex(): bool
    {
        $version = $this->indexVersion();
        $table = $this->embeddingTable();
        $ready = $this->conn->prepare(
            "SELECT 1 FROM $table WHERE index_version = ? AND video_id IS NOT NULL LIMIT 1"
        );
        $ready->execute([$version]);
        return $ready->get_result()->num_rows > 0;
    }

    public static function searchThumbnails(
        mysqli $conn,
        string $query,
        int $exclude,
        ?float $minimumScore = null
    ): array {
        $model = EmbeddingGemmaClient::configured('MEEL_THUMBNAIL_EMBEDDING');
        return $model === null ? [] : (new self($conn, $model, true))->search($query, $exclude, $minimumScore);
    }

    public function search(string $query, int $exclude, ?float $minimumScore = null): array
    {
        if (!$this->hasReadyIndex()) {
            return [];
        }
        $vector = $this->model->embedQuery($query);
        if ($vector === null) {
            return [];
        }
        if ($this->thumbnailIndex) {
            $minimumScore ??= defined('MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE')
                ? (float)MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE : 0.70;
            return $this->searchWithVector($vector, $exclude, 5, $minimumScore);
        }
        return $this->searchWithVector($vector, $exclude, PHP_INT_MAX, $minimumScore);
    }

    public function searchWithVector(
        array $vector,
        int $exclude,
        int $limit = PHP_INT_MAX,
        ?float $minimumScore = null
    ): array {
        if (!$this->takeLock('search')) {
            return [];
        }
        try {
            $version = $this->indexVersion();
            if (!$this->hasReadyIndex()) {
                return [];
            }
            $minimumScore ??= defined('MEEL_EMBEDDING_MIN_SCORE')
                ? (float)MEEL_EMBEDDING_MIN_SCORE : 0.67;
            $scores = $this->rankVideos($vector, $version, $exclude, $limit, $minimumScore);
            return $scores === [] ? [] : $this->getCards($scores, $version);
        } finally {
            $this->releaseLock('search');
        }
    }

    /** @return array<int, float> id => skor, diurutkan skor menurun */
    private function rankVideos(
        array $query,
        string $version,
        int $exclude,
        int $limit,
        float $minimumScore
    ): array {
        $limit = max(0, $limit);
        $table = $this->embeddingTable();
        $fresh = $this->freshnessCondition();
        $publicCondition = MediaLibrary::publicVideoCondition('v');
        $stmt = $this->conn->prepare(
            "SELECT v.id, e.embedding FROM $table e
             JOIN video v ON v.id = e.video_id JOIN users u ON u.id = v.user_id
             WHERE e.index_version = ? AND v.id <> ? AND $fresh AND $publicCondition
             ORDER BY v.id"
        );
        $stmt->execute([$version, $exclude]);
        $stmt->bind_result($id, $packed);
        $top = [];
        // Stream the vectors instead of buffering the entire collection in PHP.
        while ($stmt->fetch()) {
            if (strlen($packed) !== EmbeddingGemmaClient::DIMENSIONS * 4) {
                continue;
            }
            $score = 0.0;
            foreach (unpack('g*', $packed) as $index => $value) {
                $score += $value * $query[$index - 1];
            }
            if (!is_finite($score) || $score < $minimumScore) {
                continue;
            }
            $top[(int)$id] = $score;
            // Potong hanya jika batasnya finite; PHP_INT_MAX berarti semua hasil.
            if ($limit !== PHP_INT_MAX && count($top) > $limit) {
                arsort($top, SORT_NUMERIC);
                $top = array_slice($top, 0, $limit, true);
            }
        }
        $stmt->close();
        arsort($top, SORT_NUMERIC);
        return $top;
    }

    /** @param array<int, float> $scores id => skor */
    private function getCards(array $scores, string $version): array
    {
        $ids = array_keys($scores);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $table = $this->embeddingTable();
        $fresh = $this->freshnessCondition();
        $publicCondition = MediaLibrary::publicVideoCondition('v');
        $stmt = $this->conn->prepare(
            "SELECT v.*, u.username AS uploader_name FROM video v
             JOIN users u ON u.id = v.user_id JOIN $table e ON e.video_id = v.id
             WHERE e.index_version = ? AND $fresh AND $publicCondition AND v.id IN ($placeholders)
             ORDER BY FIELD(v.id, $placeholders)"
        );
        $stmt->execute([$version, ...$ids, ...$ids]);
        $cards = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($cards as &$card) {
            $card['score'] = (float)($scores[(int)$card['id']] ?? 0);
        }
        unset($card);
        return $cards;
    }

    private function takeLock(string $purpose): bool
    {
        $stmt = $this->conn->prepare('SELECT GET_LOCK(SHA2(CONCAT(DATABASE(), ?), 256), 0)');
        $stmt->execute([':meel-video-embeddings:' . ($this->thumbnailIndex ? 'thumbnail:' : '') . $purpose]);
        return (int)($stmt->get_result()->fetch_row()[0] ?? 0) === 1;
    }

    private function releaseLock(string $purpose): void
    {
        $stmt = $this->conn->prepare('SELECT RELEASE_LOCK(SHA2(CONCAT(DATABASE(), ?), 256))');
        $stmt->execute([':meel-video-embeddings:' . ($this->thumbnailIndex ? 'thumbnail:' : '') . $purpose]);
    }
}
/* reference build: MEeL-H2O [mQe4W6cCeSssF1xT] */
