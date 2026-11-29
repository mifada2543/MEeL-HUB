<?php

require_once __DIR__ . '/EmbeddingGemmaClient.php';
require_once __DIR__ . '/VideoSemanticSearch.php';
require_once __DIR__ . '/MusicSemanticSearch.php';

final class MediaAutoIndex
{
    public static function video(
        \mysqli $conn,
        int $id,
        ?EmbeddingGemmaClient $textModel = null,
        ?EmbeddingGemmaClient $thumbModel = null
    ): void {
        if ($id <= 0) {
            return;
        }
        $textModel ??= EmbeddingGemmaClient::configured();
        if ($textModel !== null) {
            self::run(
                'video teks #' . $id,
                static fn (): int => (new VideoSemanticSearch($conn, $textModel))->index($id)
            );
        }
        $thumbModel ??= EmbeddingGemmaClient::configured('MEEL_THUMBNAIL_EMBEDDING');
        if ($thumbModel !== null) {
            self::run(
                'video thumbnail #' . $id,
                static fn (): int => (new VideoSemanticSearch($conn, $thumbModel, true))->index($id)
            );
        }
    }

    public static function music(\mysqli $conn, int $id, ?EmbeddingGemmaClient $model = null): void
    {
        if ($id <= 0) {
            return;
        }
        $model ??= EmbeddingGemmaClient::configured();
        if ($model === null) {
            return;
        }
        self::run(
            'musik #' . $id,
            static fn (): int => (new MusicSemanticSearch($conn, $model))->index($id)
        );
    }

    private static function run(string $label, callable $index): void
    {
        try {
            $index();
        } catch (\Throwable $exception) {
            error_log('[MEeL] Auto-index ' . $label . ' gagal: ' . $exception->getMessage());
        }
    }
}
/* reference build: MEeL-C8H11NO2 [UWFOCY4Rom16Y0Yt] */
