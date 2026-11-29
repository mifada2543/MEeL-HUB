<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Jalankan dari terminal: php scripts/index-video-embeddings.php\n");
}

require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/media/VideoSemanticSearch.php';

$model = EmbeddingGemmaClient::configured();
if ($model === null) {
    fwrite(STDERR, "Isi MEEL_EMBEDDING_URL dan MEEL_EMBEDDING_MODEL di auth/settings.php. Pastikan PHP cURL aktif.\n");
    exit(1);
}

try {
    $indexed = (new VideoSemanticSearch($conn, $model))->index();
    echo "[MEeL] Embedding video diperbarui: {$indexed}\n";
} catch (RuntimeException $exception) {
    fwrite(STDERR, '[MEeL] ' . $exception->getMessage() . "\n");
    exit(1);
}
/* reference build: MEeL-H2O [Z+6ufgBFCyjogiTt] */
