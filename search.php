<?php
/* reference build: MEeL-C4H9NO2 [unified-search-page] */

require_once __DIR__ . '/modules/core/helpers/i18n.php';
require_once __DIR__ . '/auth/config.php';
require_once __DIR__ . '/modules/core/proxy.php';
require_once __DIR__ . '/modules/media/EmbeddingGemmaClient.php';
if (!class_exists('UnifiedSearch') && is_file(__DIR__ . '/modules/media/UnifiedSearch.php')) {
    require_once __DIR__ . '/modules/media/UnifiedSearch.php';
}

$partial = ($_GET['partial'] ?? '') === '1';
$offset = max(0, (int)($_GET['offset'] ?? 0));
$perPage = 30;
$semantic = ($_GET['semantic'] ?? '') === '1';
$semanticAvailable = ((defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== '')
        || (defined('MEEL_THUMBNAIL_EMBEDDING_URL') && MEEL_THUMBNAIL_EMBEDDING_URL !== ''));
$notice = '';
$items = [];
$params = ['query' => '', 'valid' => false];
$u = null;

if (!class_exists('UnifiedSearch')) {
    $notice = meel_t('search.notice_unavailable');
} else {
    $u = new UnifiedSearch($conn);
    $params = $u->params();
    $cacheKey = md5((string)($params['query'] ?? '') . '|' . ($semantic ? '1' : '0'));
    $cacheHit = false;

    if ($partial && isset($_SESSION['meel_search_cache'][$cacheKey])
        && is_array($_SESSION['meel_search_cache'][$cacheKey])) {
        $cached = $_SESSION['meel_search_cache'][$cacheKey];
        if (time() - (int)($cached['time'] ?? 0) < 600
            && ($cached['query'] ?? '') === ($params['query'] ?? '')) {
            $items = is_array($cached['items'] ?? null) ? $cached['items'] : [];
            $cacheHit = true;
        } else {
            unset($_SESSION['meel_search_cache'][$cacheKey]);
        }
    }

    if (!$cacheHit) {
        if (($params['query'] ?? '') === '') {
            $notice = meel_t('search.notice_enter_keyword');
        } elseif (!($params['valid'] ?? false)) {
            $notice = meel_t('search.notice_min_keyword');
        } else {
            $items = $u->keyword($params, PHP_INT_MAX);

            if ($items === [] && $semantic
                && $semanticAvailable
                && RateLimiter::check(get_real_ip(), 'semantic_unified')['allowed']) {
                $model = EmbeddingGemmaClient::configured();
                try {
                    if ($model !== null && $u->hasReadyIndex($model)) {
                        $items = $u->semantic($params, $model, PHP_INT_MAX, 0.0);
                    }
                    $textThreshold = defined('MEEL_EMBEDDING_MIN_SCORE')
                        ? (float)MEEL_EMBEDDING_MIN_SCORE : 0.67;
                    if (!$partial && ($items === [] || $items[0]['_score'] < $textThreshold)) {
                        $visual = $u->thumbnailMatches($params);
                        if ($visual !== []) {
                            $items = $visual;
                        }
                    }
                } catch (Throwable $exception) {
                    error_log('[MEeL] Pencarian semantik terpadu (/search) gagal: ' . $exception->getMessage());
                }
            }

            if (!$partial) {
                if (!isset($_SESSION['meel_search_cache']) || !is_array($_SESSION['meel_search_cache'])) {
                    $_SESSION['meel_search_cache'] = [];
                }
                $_SESSION['meel_search_cache'][$cacheKey] = [
                    'time' => time(),
                    'query' => (string)($params['query'] ?? ''),
                    'items' => $items,
                ];
                if (count($_SESSION['meel_search_cache']) > 8) {
                    $_SESSION['meel_search_cache'] = array_slice($_SESSION['meel_search_cache'], -8, null, true);
                }
            }
        }
    }
}

$query = [
    'q' => (string)($params['query'] ?? ''),
    'semantic' => (string)($_GET['semantic'] ?? ''),
];
$total = count($items);
$batch = array_slice($items, $offset, $perPage);

if ($partial) {
    if ($u !== null) {
        $u->renderBatch($batch, $offset, $perPage, $total, $query);
    }
    return;
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <?php
    $_META_TITLE = meel_t('search.meta_title');
    $_META_DESC = meel_t('search.meta_desc');
    include __DIR__ . '/partials/head.php';
    ?>
    <link rel="stylesheet" href="assets/css/shared/theme-tokens.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/theme-tokens.css') ?>">
    <link rel="stylesheet" href="assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/light-theme.css') ?>">
    <link href="assets/css/tailwind.min.css<?= meel_asset_version('assets/css/tailwind.min.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/search.css?v=<?= @filemtime(__DIR__ . '/assets/css/search.css') ?>">
    <script src="assets/js/compatibilitas/lucide.js<?= meel_asset_version('assets/js/compatibilitas/lucide.js') ?>" defer></script>
    <script src="assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>" defer></script>
    <script src="assets/js/shared/htmx-lucide.js?v=<?= @filemtime(__DIR__ . '/assets/js/shared/htmx-lucide.js') ?>" defer></script>
    <script src="assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>" defer></script>
    <script src="assets/js/compatibilitas/script.min.js<?= meel_asset_version('assets/js/compatibilitas/script.min.js') ?>" defer></script>
    <script src="assets/js/shared/theme.js?v=<?= @filemtime(__DIR__ . '/assets/js/shared/theme.js') ?>" defer></script>
</head>

<body class="text-gray-300 min-h-screen" style="background:var(--meel-bg)">
    <?php include __DIR__ . '/partials/skip-link.php'; ?>
    <?php include __DIR__ . '/partials/navbar.php'; ?>
    <main class="relative z-10 max-w-6xl mx-auto px-6 pt-32 pb-20">
        <div class="mb-8 text-center">
            <a href="<?= htmlspecialchars(base_url('/'), ENT_QUOTES, 'UTF-8') ?>"
               class="search-logo"
               title="<?= meel_te('search.back_home') ?>"
               aria-label="<?= meel_te('search.back_home') ?>">
                <img src="assets/MEeL.png"
                     class="w-12 h-12 sm:w-14 sm:h-14 object-contain opacity-90"
                     alt="<?= meel_te('search.logo_alt') ?>"
                     width="56" height="56">
            </a>
            <h1 class="text-lg font-bold uppercase tracking-[.25em]" style="color:var(--meel-text-heading)">
                <?= meel_te('search.heading_prefix') ?> <span style="color:var(--meel-red)"><?= meel_te('search.video') ?></span> &amp; <span style="color:var(--meel-orange)"><?= meel_te('search.music') ?></span>
            </h1>
            <p class="mt-2 text-xs" style="color:var(--meel-text-secondary)"><?= meel_te('search.subtitle') ?></p>
        </div>

        <form id="search-page-form" action="<?= htmlspecialchars(base_url('/search'), ENT_QUOTES, 'UTF-8') ?>" method="get" class="search-form" role="search">
            <?php if ($semanticAvailable): ?>
                <input type="hidden" name="semantic" value="1">
            <?php endif; ?>
            <i data-lucide="search" aria-hidden="true" class="w-4 h-4 flex-shrink-0" style="color:var(--meel-text-secondary)"></i>
            <input type="search"
                   id="search-page-input"
                   name="q"
                   value="<?= htmlspecialchars($query['q'], ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="<?= meel_te('search.placeholder') ?>"
                   aria-label="<?= meel_te('search.aria_search') ?>"
                   autocomplete="off"
                   enterkeyhint="search">
            <button type="submit" title="<?= meel_te('search.search_button') ?>" aria-label="<?= meel_te('search.search_button') ?>"><?= meel_te('search.search_button') ?></button>
            <span id="search-indicator" class="htmx-indicator search-spinner" aria-hidden="true"></span>
        </form>

        <div id="search-results" aria-live="polite">
            <?php if ($notice !== ''): ?>
                <div class="search-empty" role="status">
                    <strong><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            <?php else: ?>
                <?php if ($total > 0): ?>
                    <p class="search-count"><?= meel_te('search.results', ['n' => $total]) ?></p>
                <?php endif; ?>
                <?php if ($u !== null): ?>
                    <?php $u->renderBatch($batch, $offset, $perPage, $total, $query); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <?php include __DIR__ . '/partials/footer.php'; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof lucide !== 'undefined' && typeof lucide.createIcons === 'function') {
            lucide.createIcons();
        }
    });
    </script>
</body>

</html>
