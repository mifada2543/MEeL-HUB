<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Jalankan dari terminal: php scripts/index-media-embeddings.php\n");
}

require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/media/VideoSemanticSearch.php';
require_once __DIR__ . '/../modules/media/MusicSemanticSearch.php';

$type = 'all';
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--type=')) {
        $type = substr($argument, strlen('--type='));
    }
}
if (!in_array($type, ['video', 'music', 'all'], true)) {
    fwrite(STDERR, "Tipe tidak dikenal: {$type}. Pilih --type=video|music|all.\n");
    exit(1);
}

$model = EmbeddingGemmaClient::configured();
if ($model === null) {
    fwrite(STDERR, "Isi MEEL_EMBEDDING_URL dan MEEL_EMBEDDING_MODEL di auth/settings.php. Pastikan PHP cURL aktif.\n");
    exit(1);
}

$types = $type === 'all' ? ['video', 'music'] : [$type];
$failed = false;
foreach ($types as $current) {
    try {
        $indexer = $current === 'video'
            ? new VideoSemanticSearch($conn, $model)
            : new MusicSemanticSearch($conn, $model);
        $indexed = $indexer->index();
        echo "[MEeL] Embedding {$current} diperbarui: {$indexed}\n";
    } catch (RuntimeException $exception) {
        fwrite(STDERR, '[MEeL] ' . $current . ': ' . $exception->getMessage() . "\n");
        $failed = true;
    }
}

exit($failed ? 1 : 0);
