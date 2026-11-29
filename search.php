<?php
/* reference build: MEeL-C4H9NO2 [unified-search-page] */

require_once __DIR__ . '/auth/config.php';
require_once __DIR__ . '/modules/core/proxy.php';
require_once __DIR__ . '/modules/media/EmbeddingGemmaClient.php';
// UnifiedSearch bisa didaftarkan lewat autoloader atau berkas modulnya.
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
    $notice = 'Pencarian sementara tidak tersedia.';
} else {
    $u = new UnifiedSearch($conn);
    $params = $u->params();
    $cacheKey = md5((string)($params['query'] ?? '') . '|' . ($semantic ? '1' : '0'));
    $cacheHit = false;

    // Permintaan lanjutan memakai result set yang sudah diurutkan, sehingga
    // paging tidak mengulang model dan urutan relevansinya tetap sama.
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
        // Kueri kosong dan kueri pendek bukan pencarian: jangan panggil model.
        if (($params['query'] ?? '') === '') {
            $notice = 'Masukkan kata kunci…';
        } elseif (!($params['valid'] ?? false)) {
            $notice = 'Kata kunci minimal 2 karakter.';
        } else {
            $items = $u->keyword($params, PHP_INT_MAX);

            if ($items === [] && $semantic
                && $semanticAvailable
                && RateLimiter::check(get_real_ip(), 'semantic_unified')['allowed']) {
                $model = EmbeddingGemmaClient::configured();
                try {
                    if ($model !== null && $u->hasReadyIndex($model)) {
                        // Simpan hasil teks lemah agar bisa dipakai bila thumbnail tidak cocok.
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
    // Permintaan lanjutan: hanya potongan kartu, tanpa layout halaman.
    if ($u !== null) {
        $u->renderBatch($batch, $offset, $perPage, $total, $query);
    }
    return;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <?php
    $_META_TITLE = 'MEeL | Cari Video & Musik';
    $_META_DESC = 'Cari video dan musik dalam satu halaman: koleksi media lokal MEeL.';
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
               title="Kembali ke beranda MEeL"
               aria-label="Kembali ke beranda MEeL">
                <img src="assets/MEeL.png"
                     class="w-12 h-12 sm:w-14 sm:h-14 object-contain opacity-90"
                     alt="Logo MEeL"
                     width="56" height="56">
            </a>
            <h1 class="text-lg font-bold uppercase tracking-[.25em]" style="color:var(--meel-text-heading)">
                Cari <span style="color:var(--meel-red)">Video</span> &amp; <span style="color:var(--meel-orange)">Musik</span>
            </h1>
            <p class="mt-2 text-xs" style="color:var(--meel-text-secondary)">Satu pencarian untuk seluruh koleksi media.</p>
        </div>

        <form action="search" method="get" class="search-form" role="search">
            <?php if ($semanticAvailable): ?>
                <input type="hidden" name="semantic" value="1">
            <?php endif; ?>
            <i data-lucide="search" aria-hidden="true" class="w-4 h-4 flex-shrink-0" style="color:var(--meel-text-secondary)"></i>
            <input type="search"
                   name="q"
                   value="<?= htmlspecialchars($query['q'], ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Cari video dan musik…"
                   aria-label="Cari video dan musik"
                   autocomplete="off"
                   enterkeyhint="search">
            <button type="submit" title="Cari" aria-label="Cari">Cari</button>
            <span id="search-indicator" class="htmx-indicator search-spinner" aria-hidden="true"></span>
        </form>

        <div id="search-results" aria-live="polite">
            <?php if ($notice !== ''): ?>
                <div class="search-empty" role="status">
                    <strong><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            <?php else: ?>
                <?php if ($total > 0): ?>
                    <p class="search-count"><?= $total ?> hasil</p>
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
