<?php
include __DIR__ . '/../../auth/config.php';
require_once __DIR__ . '/../../modules/media/UnifiedSearch.php';

$unified = new UnifiedSearch($conn);
$params = $unified->params();

// Kueri kosong bukan pencarian: biarkan kontainer hasil tetap kosong.
if (($params['query'] ?? '') === '') {
    return;
}

$items = [];
if ($params['valid'] ?? false) {
    // Keyword dulu; model tidak dipanggil bila ada kecocokan teks.
    $items = $unified->keyword($params, PHP_INT_MAX);
}

if ($items === []
    && ($params['valid'] ?? false)
    && ($params['offset'] ?? 0) === 0
    && ($_GET['semantic'] ?? '') === '1'
    && defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== ''
    && RateLimiter::check(get_real_ip(), 'semantic_unified')['allowed']) {
    $model = EmbeddingGemmaClient::configured();
    if ($model !== null) {
        try {
            // Indeks belum siap = jangan panggil model sama sekali.
            if ($unified->hasReadyIndex($model)) {
                $minimumScore = defined('MEEL_EMBEDDING_MIN_SCORE')
                    ? (float)MEEL_EMBEDDING_MIN_SCORE : 0.67;
                $items = $unified->semantic($params, $model, PHP_INT_MAX, $minimumScore);
            }
        } catch (mysqli_sql_exception $exception) {
            error_log('[MEeL] Pencarian semantik terpadu gagal: ' . $exception->getMessage());
            $items = [];
        } catch (Throwable $exception) {
            // Model mati / alias salah tidak boleh merusak respons endpoint.
            error_log('[MEeL] Pencarian semantik terpadu tidak tersedia: ' . $exception->getMessage());
            $items = [];
        }
    }
}

if ($items !== []) {
    $unified->renderBatch($items, 0, count($items), count($items), $params);
    return;
}
?>
<div class="py-12 text-center text-[10px] text-gray-400 uppercase tracking-[.2em]">Tidak ada hasil.</div>
