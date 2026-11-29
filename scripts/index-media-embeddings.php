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
if (!in_array($type, ['video', 'music', 'thumbnail', 'all'], true)) {
    fwrite(STDERR, "Tipe tidak dikenal: {$type}. Pilih --type=video|music|thumbnail|all.\n");
    exit(1);
}

$model = EmbeddingGemmaClient::configured($type === 'thumbnail' ? 'MEEL_THUMBNAIL_EMBEDDING' : 'MEEL_EMBEDDING');
if ($model === null) {
    $prefix = $type === 'thumbnail' ? 'MEEL_THUMBNAIL_EMBEDDING' : 'MEEL_EMBEDDING';
    fwrite(STDERR, "Isi {$prefix}_URL dan {$prefix}_MODEL di auth/settings.php. Pastikan PHP cURL aktif.\n");
    exit(1);
}

$types = $type === 'all' ? ['video', 'music'] : [$type];
$failed = false;
foreach ($types as $current) {
    try {
        $indexer = $current === 'music'
            ? new MusicSemanticSearch($conn, $model)
            : new VideoSemanticSearch($conn, $model, $current === 'thumbnail');
        $indexed = $indexer->index();
        echo "[MEeL] Embedding {$current} diperbarui: {$indexed}\n";
    } catch (RuntimeException $exception) {
        fwrite(STDERR, '[MEeL] ' . $current . ': ' . $exception->getMessage() . "\n");
        $failed = true;
    }
}

exit($failed ? 1 : 0);
/* reference build: MEeL-C3H7NO2S [1SsadIneaoonUyVv] */
