<?php

require_once __DIR__ . '/../core/helpers/storage_paths.php';
require_once __DIR__ . '/MediaLibrary.php';

final class VideoThumbnailIndexer
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const MAX_PIXELS = 16_000_000;
    private const IMAGE_SIDE = 384;

    public function __construct(private mysqli $conn, private EmbeddingGemmaClient $model)
    {
    }

    public function index(string $version, ?int $onlyId = null): int
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new RuntimeException('PHP GD diperlukan untuk mengindeks thumbnail.');
        }
        $root = realpath(meel_media_base_path('video') . '/thumbnail');
        if ($root === false || !is_dir($root) || !is_readable($root)) {
            throw new RuntimeException('Direktori thumbnail video tidak tersedia.');
        }

        $where = $onlyId !== null ? 'v.id = ?' : 'v.id > ?';
        $publicCondition = MediaLibrary::publicVideoCondition('v');
        $page = $this->conn->prepare(
            "SELECT v.id, v.thumbnail, e.index_version, e.thumbnail_name, e.content_hash
             FROM video v JOIN users u ON u.id = v.user_id
             LEFT JOIN video_thumbnail_embeddings e ON e.video_id = v.id
             WHERE $where AND $publicCondition ORDER BY v.id LIMIT 100"
        );
        $remove = $this->conn->prepare('DELETE FROM video_thumbnail_embeddings WHERE video_id = ?');
        $save = $this->conn->prepare(
            "INSERT INTO video_thumbnail_embeddings (video_id, index_version, thumbnail_name, content_hash, embedding)
             SELECT v.id, ?, ?, ?, ? FROM video v WHERE v.id = ? AND BINARY v.thumbnail = ? AND $publicCondition
             ON DUPLICATE KEY UPDATE index_version = VALUES(index_version), thumbnail_name = VALUES(thumbnail_name),
                 content_hash = VALUES(content_hash), embedding = VALUES(embedding)"
        );
        $cursor = 0;
        $indexed = 0;
        while (true) {
            $page->execute([$onlyId ?? $cursor]);
            $rows = $page->get_result()->fetch_all(MYSQLI_ASSOC);
            if ($rows === []) {
                return $indexed;
            }
            foreach ($rows as $row) {
                $cursor = (int)$row['id'];
                $name = (string)$row['thumbnail'];
                $bytes = $this->readThumbnail($root, $name);
                if ($bytes === null) {
                    if ($row['index_version'] !== null) {
                        $remove->execute([$cursor]);
                    }
                    continue;
                }
                $hash = hash('sha256', $bytes, true);
                if ($row['index_version'] === $version && $row['thumbnail_name'] === $name
                    && $row['content_hash'] === $hash) {
                    continue;
                }

                $jpeg = $this->toJpeg($bytes);
                if ($jpeg === null) {
                    if ($row['index_version'] !== null) {
                        $remove->execute([$cursor]);
                    }
                    continue;
                }
                $vector = $this->model->embedImage($jpeg);
                if ($vector === null) {
                    throw new RuntimeException("Embedding thumbnail gagal untuk video #{$cursor}. Periksa endpoint vision.");
                }
                $currentBytes = $this->readThumbnail($root, $name);
                if ($currentBytes === null || hash('sha256', $currentBytes, true) !== $hash) {
                    continue;
                }
                $save->execute([$version, $name, $hash, pack('g*', ...$vector), $cursor, $name]);
                $indexed += (int)($save->affected_rows > 0);
            }
            if ($onlyId !== null) {
                return $indexed;
            }
        }
    }

    private function readThumbnail(string $root, string $name): ?string
    {
        if ($name === '' || $name !== basename($name) || meel_is_default_thumbnail($name)
            || str_contains($name, "\0") || str_contains($name, '\\')) {
            return null;
        }
        $path = realpath($root . DIRECTORY_SEPARATOR . $name);
        if ($path === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
            return null;
        }
        $bytes = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        return $bytes === false || $bytes === '' || strlen($bytes) > self::MAX_BYTES ? null : $bytes;
    }

    private function toJpeg(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }
        $ratio = min(1, self::IMAGE_SIDE / max($info[0], $info[1]));
        $scaled = imagescale($image, max(1, (int)round($info[0] * $ratio)), max(1, (int)round($info[1] * $ratio)));
        if ($scaled === false) {
            return null;
        }
        ob_start();
        try {
            return imagejpeg($scaled, null, 85) ? (string)ob_get_contents() : null;
        } finally {
            ob_end_clean();
        }
    }
}
/* reference build: MEeL-NaCl [kW5QTo0YcyyND22T] */
