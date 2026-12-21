<?php
include __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/core/helpers.php';
require_once __DIR__ . '/../modules/media/SearchEngine.php';
require_once __DIR__ . '/cards.php';
$engine = new SearchEngine($conn);
$params = $engine->parseParams();
$result = $engine->searchMusic($params);
$related = [];
$watchSearch = $result['sidebar'] && ($_SERVER['HTTP_HX_TARGET'] ?? '') === 'music-recommendation-column';
if ($result['count'] === 0 && $result['valid'] && (!$result['sidebar'] || $watchSearch) && $result['offset'] === 0
    && $result['query'] !== '' && ($_GET['semantic'] ?? '') === '1'
    && defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== '') {
    require_once __DIR__ . '/../modules/media/MusicSemanticSearch.php';
    $model = EmbeddingGemmaClient::configured();
    if ($model !== null && RateLimiter::check(get_real_ip(), 'semantic_music')['allowed']) {
        try {
            $related = (new MusicSemanticSearch($conn, $model))
                ->search($params['query'], $params['exclude'], 0.0);
        } catch (mysqli_sql_exception $exception) {
            error_log('[MEeL] Pencarian semantik musik gagal: ' . $exception->getMessage());
        }
    }
}
if ($result['count'] > 0) {
    foreach ($result['results'] as $v) {
        if ($result['sidebar']) {
            meel_render_music_rec_card($v, true);
        } else {
            meel_render_music_row($v);
        }
    }
    if ($result['sidebar'] && ($result['hasMore'] || empty($result['query']))) {
        $nextOffset = $result['offset'] + $result['limit'];
        ?>
        <div class="py-3 text-center rec-sentinel"
            hx-get="search?search=<?= urlencode($result['query']) ?>&exclude=<?= $result['exclude'] ?>&offset=<?= $nextOffset ?>&sidebar=1"
            hx-swap="outerHTML"
            hx-trigger="revealed"
            hx-indicator="#music-search-indicator">
            <div class="rec-spinner animate-spin h-3 w-3 border-2 border-orange-500 border-t-transparent rounded-full mx-auto"></div>
        </div>
        <?php
    } elseif (!$result['sidebar']) {
        if ($result['hasMore']) {
            ?>
            <div id="load-more-music-search" role="status"
                class="w-full py-6 flex items-center justify-center gap-2.5 border border-dashed border-white/[.06] rounded-xl transition-all"
                hx-get="search?search=<?= urlencode($result['query']) ?>&exclude=<?= $result['exclude'] ?>&offset=<?= $result['offset'] + $result['limit'] ?>"
                hx-target="#load-more-music-search"
                hx-swap="outerHTML"
                hx-trigger="revealed">
                <div class="animate-spin h-3 w-3 border-2 border-t-transparent rounded-full" style="border-color:var(--meel-orange); border-top-color:transparent"></div>
                <span class="text-[10px] font-bold uppercase tracking-[.25em] text-gray-700"><?= meel_te('common.action.loading') ?></span>
            </div>
            <?php
        } elseif ((int)$result['offset'] > 0) {
            ?>
            <div class="w-full py-6 text-center border border-dashed border-white/[.04] rounded-xl">
                <span class="text-[9px] text-gray-800 uppercase tracking-widest"><?= meel_te('music.content_end') ?></span>
            </div>
            <?php
        }
    }
} elseif ($related !== []) {
    echo '<h2 class="col-span-full text-sm font-bold mb-1">' . meel_te('music.related') . '</h2>';
    foreach ($related as $v) {
        if ($result['sidebar']) {
            meel_render_music_rec_card($v, true);
        } else {
            meel_render_music_row($v);
        }
    }
} elseif (!$result['valid']) {
    echo '<div class="py-16 text-center text-[10px] text-gray-700 uppercase tracking-widest">' . meel_te('music.min_keyword') . '</div>';
} elseif ($result['offset'] === 0) {
    echo '<div class="py-16 text-center text-[10px] text-gray-700 uppercase tracking-widest">' . meel_te('music.empty') . '</div>';
} else {
    echo '<div class="w-full py-6 text-center border border-dashed border-white/[.04] rounded-xl"><span class="text-[9px] text-gray-800 uppercase tracking-widest">' . meel_te('music.content_end') . '</span></div>';
}

/* reference build: MEeL-C3H7NO2S [99a46c42bbb00181] */