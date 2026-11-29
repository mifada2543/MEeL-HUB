<?php

require_once __DIR__ . '/EmbeddingGemmaClient.php';

final class MusicSemanticSearch
{
    private const BATCH_SIZE = 100;
    private const CONTENT_HASH = "UNHEX(SHA2(CONCAT(HEX(m.title), ':', HEX(COALESCE(m.artist, '')), ':', HEX(COALESCE(m.album, '')), ':', HEX(COALESCE(m.description, ''))), 256))";

    public function __construct(private mysqli $conn, private EmbeddingGemmaClient $model)
    {
    }

    private function indexVersion(): string
    {
        return hash('sha256', 'music-metadata-v1:' . $this->model->indexVersion());
    }

    public function index(?int $onlyId = null): int
    {
        if (!$this->takeLock('index')) {
            return 0;
        }
        try {
            return $this->indexPendingMusic($onlyId);
        } finally {
            $this->releaseLock('index');
        }
    }

    private function indexPendingMusic(?int $onlyId = null): int
    {
        $hash = self::CONTENT_HASH;
        $version = $this->indexVersion();
        $where = $onlyId !== null
            ? "m.id = ? AND (e.music_id IS NULL OR e.index_version <> ? OR e.content_hash <> $hash)"
            : "m.id > ? AND (e.music_id IS NULL OR e.index_version <> ? OR e.content_hash <> $hash)";
        $pending = $this->conn->prepare(
            "SELECT m.id, m.title, m.artist, m.album, m.description, $hash AS content_hash
             FROM music m JOIN users u ON u.id = m.user_id
             LEFT JOIN media_embeddings e ON e.music_id = m.id
             WHERE $where
             ORDER BY m.id LIMIT " . self::BATCH_SIZE
        );
        // Save only if the music metadata is still the same after inference.
        $save = $this->conn->prepare(
            "INSERT INTO media_embeddings (music_id, index_version, content_hash, embedding)
             SELECT m.id, ?, ?, ? FROM music m WHERE m.id = ? AND $hash = ?
             ON DUPLICATE KEY UPDATE index_version = VALUES(index_version),
                 content_hash = VALUES(content_hash), embedding = VALUES(embedding)"
        );
        $cursor = 0;
        $indexed = 0;
        while (true) {
            $pending->execute($onlyId !== null ? [$onlyId, $version] : [$cursor, $version]);
            $tracks = $pending->get_result()->fetch_all(MYSQLI_ASSOC);
            if ($tracks === []) {
                return $indexed;
            }
            $documents = [];
            foreach ($tracks as $track) {
                $title = implode(' | ', [
                    (string)$track['title'],
                    (string)($track['artist'] ?? ''),
                    (string)($track['album'] ?? ''),
                ]);
                $documents[(int)$track['id']] = $this->model->buildDocument(
                    $title,
                    (string)($track['description'] ?? '')
                );
            }
            try {
                $vectors = $this->model->embedMany($documents);
            } catch (RuntimeException $exception) {
                throw new RuntimeException('Embedding musik gagal: ' . $exception->getMessage(), 0, $exception);
            }
            foreach ($tracks as $track) {
                $id = (int)$track['id'];
                $cursor = $id;
                if (!isset($vectors[$id])) {
                    throw new RuntimeException("Embedding gagal untuk musik #{$id}. Jalankan ulang setelah model siap.");
                }
                $contentHash = $track['content_hash'];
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
        $ready = $this->conn->prepare(
            'SELECT 1 FROM media_embeddings WHERE index_version = ? AND music_id IS NOT NULL LIMIT 1'
        );
        $ready->execute([$version]);
        return $ready->get_result()->num_rows > 0;
    }

    public function search(string $query, int $exclude, ?float $minimumScore = null): array
    {
        if (!$this->hasReadyIndex()) {
            return [];
        }
        $vector = $this->model->embedQuery($query);
        return $vector === null ? [] : $this->searchWithVector($vector, $exclude, PHP_INT_MAX, $minimumScore);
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
            $ready = $this->conn->prepare(
                'SELECT 1 FROM media_embeddings WHERE index_version = ? AND music_id IS NOT NULL LIMIT 1'
            );
            $ready->execute([$version]);
            if ($ready->get_result()->num_rows === 0) {
                return [];
            }
            $minimumScore ??= defined('MEEL_EMBEDDING_MIN_SCORE')
                ? (float)MEEL_EMBEDDING_MIN_SCORE : 0.67;
            $scores = $this->rankMusic($vector, $version, $exclude, $limit, $minimumScore);
            return $scores === [] ? [] : $this->getCards($scores, $version, $exclude);
        } finally {
            $this->releaseLock('search');
        }
    }

    /** @return array<int, float> id => skor, diurutkan skor menurun */
    private function rankMusic(
        array $query,
        string $version,
        int $exclude,
        int $limit,
        float $minimumScore
    ): array {
        $limit = max(0, $limit);
        $hash = self::CONTENT_HASH;
        $stmt = $this->conn->prepare(
            "SELECT m.id, e.embedding FROM media_embeddings e
             JOIN music m ON m.id = e.music_id JOIN users u ON u.id = m.user_id
             WHERE e.index_version = ? AND m.id <> ? AND e.content_hash = $hash
             ORDER BY m.id"
        );
        $stmt->execute([$version, $exclude]);
        $stmt->bind_result($id, $packed);
        $top = [];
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
    private function getCards(array $scores, string $version, int $exclude): array
    {
        $ids = array_keys($scores);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $hash = self::CONTENT_HASH;
        $stmt = $this->conn->prepare(
            "SELECT m.*, u.username AS uploader FROM music m
             JOIN users u ON u.id = m.user_id JOIN media_embeddings e ON e.music_id = m.id
             WHERE e.index_version = ? AND e.content_hash = $hash AND m.id <> ? AND m.id IN ($placeholders)
             ORDER BY FIELD(m.id, $placeholders)"
        );
        $stmt->execute([$version, $exclude, ...$ids, ...$ids]);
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
        $stmt->execute([':meel-music-embeddings:' . $purpose]);
        return (int)($stmt->get_result()->fetch_row()[0] ?? 0) === 1;
    }

    private function releaseLock(string $purpose): void
    {
        $stmt = $this->conn->prepare('SELECT RELEASE_LOCK(SHA2(CONCAT(DATABASE(), ?), 256))');
        $stmt->execute([':meel-music-embeddings:' . $purpose]);
    }
}
/* reference build: MEeL-C4H9NO2 [W4e9AMV+rPasICXD] */
