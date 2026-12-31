<?php
require_once __DIR__ . '/../modules/core/helpers.php';
meel_boot_session();
include __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/media/MediaLibrary.php';
require_once __DIR__ . '/cards.php';

$library = new MediaLibrary($conn);
$perPage = 15;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$meta = $library->getVideosWithMeta($page, $perPage);
$data = $meta['data'];
$total = $meta['total'];
$page = $meta['page'];
$totalPages = $meta['total_pages'];

?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="<?= meel_te('common.meta.hub_desc') ?>">
    <meta property="og:title" content="<?= meel_te('video.meta.index_title') ?>">
    <meta property="og:description" content="<?= meel_te('video.meta.index_desc') ?>">
    <title><?= meel_te('video.meta.index_title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('video', '../assets/css/video'); ?>
    <link rel="stylesheet" href="../assets/css/video/index/main.css<?= meel_asset_version('assets/css/video/index/main.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/media-preview.css<?= meel_asset_version('assets/css/shared/media-preview.css') ?>">
    <script defer src="../assets/js/shared/state-keys.js<?= meel_asset_version('assets/js/shared/state-keys.js') ?>"></script>
    <script defer src="../assets/js/shared/video-mini-state.js<?= meel_asset_version('assets/js/shared/video-mini-state.js') ?>"></script>
    <script defer src="../assets/js/shared/media-preview.js<?= meel_asset_version('assets/js/shared/media-preview.js') ?>"
        data-hls-src="../assets/js/compatibilitas/hls.js<?= meel_asset_version('assets/js/compatibilitas/hls.js') ?>"></script>
</head>

<body class="text-gray-400 min-h-screen">
<?php include __DIR__ . '/../partials/skip-link.php'; ?>

    <nav class="meel-nav sticky top-0 z-50" style="border-bottom:1px solid var(--meel-nav-border)">
        <div class="w-full px-3 sm:px-6 xl:px-10 2xl:px-16 h-14 flex items-center justify-between gap-2 sm:gap-4">
            <a href="../" class="flex items-center gap-1 sm:gap-2.5 flex-shrink-0" title="<?= meel_te('video.nav.back_hub') ?>">
                <div class="w-6 h-6 sm:w-7 sm:h-7 rounded-lg flex items-center justify-center" style="background:var(--meel-red)">
                    <i data-lucide="play" class="nav-logo-icon w-3.5 h-3.5"></i>
                </div>
                <span class="nav-logo-text text-xs sm:text-sm font-bold tracking-tight uppercase hidden sm:block">
                    MEeL<span style="color:var(--meel-red)">Video</span>
                </span>
            </a>

            <form id="video-search-form"
                    action="<?= htmlspecialchars(base_url('/search'), ENT_QUOTES, 'UTF-8') ?>"
                    method="get"
                    role="search"
                    hx-get="search"
                    hx-trigger="submit"
                    hx-target="#video-container"
                    hx-indicator="#search-indicator"
                    hx-sync="this:abort"
                    class="flex-1 max-w-sm min-w-0 flex items-center gap-1.5 sm:gap-2">
                <?php if (((defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== '')
                    || (defined('MEEL_THUMBNAIL_EMBEDDING_URL') && MEEL_THUMBNAIL_EMBEDDING_URL !== ''))): ?>
                    <input type="hidden" name="semantic" value="1">
                <?php endif; ?>
                <div class="relative flex-1 min-w-0 group" title="<?= meel_te('common.action.search') ?>">
                    <i data-lucide="search" class="absolute left-2.5 sm:left-3.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 transition-colors" style="color:var(--meel-text-secondary)"></i>
                    <input type="search"
                        id="v-search"
                        name="search"
                        placeholder="<?= meel_te('video.search_placeholder') ?>"
                        title="<?= meel_te('video.search_title') ?>"
                        aria-label="<?= meel_te('video.search_aria') ?>"
                        class="meel-input w-full rounded-xl py-2 pl-8 sm:pl-9 pr-3 sm:pr-4 text-base sm:text-xs transition-all"
                        autocomplete="off"
                        enterkeyhint="search">
                </div>

                <button type="submit"
                    title="<?= meel_te('common.action.search') ?>"
                    aria-label="<?= meel_te('video.search_aria') ?>"
                    class="meel-input w-11 h-11 sm:w-auto px-2.5 sm:px-4 py-2 rounded-xl text-[10px] font-bold uppercase tracking-widest transition-all flex-shrink-0"
                    style="color:var(--meel-text-secondary)"
                    onmouseover="this.style.color='var(--meel-red)'"
                    onmouseout="this.style.color='var(--meel-text-secondary)'">
                    <span class="hidden sm:inline"><?= meel_te('common.action.search') ?></span>
                    <i data-lucide="search" class="w-3.5 h-3.5 sm:hidden"></i>
                </button>

                <div id="search-indicator" class="htmx-indicator ml-1 sm:ml-2" aria-hidden="true">
                    <div class="animate-spin h-3 w-3 border-2 border-t-transparent rounded-full" style="border-color:var(--meel-red); border-top-color:transparent"></div>
                </div>
            </form>

            <div class="flex items-center gap-3 text-[10px] font-bold uppercase tracking-wider flex-shrink-0">
                <?php include __DIR__ . '/../partials/nav.php'; ?>
            </div>
        </div>
    </nav>

    <main class="w-full px-4 sm:px-6 xl:px-10 2xl:px-16 pt-8 pb-20">

        <div class="flex items-end justify-between mb-6 pb-4 border-b border-white/[.04]">
            <div>
                <div class="text-[9px] text-gray-300 uppercase tracking-[.25em] mb-1"><?= meel_te('video.collection') ?></div>
                <div class="section-title">VIDEO</div>
            </div>
            <span class="text-[10px] text-gray-300 uppercase tracking-widest">
                <?= meel_t_plural('video.clip_count', (int)$total, ['n' => (int)$total]) ?>
            </span>
        </div>

        <div id="video-container" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 gap-5">
            <?php if ($data && $data->num_rows > 0): ?>
                <?php while ($v = $data->fetch_assoc()): ?>
                    <?php meel_render_video_card($v); ?>
                <?php endwhile; ?>
            <?php else: ?>

                <div class="col-span-full py-16 text-center text-[10px] text-gray-700 uppercase tracking-widest">
                    <?= meel_te('video.empty') ?>
                </div>
            <?php endif; ?>
            <?php if ($total > $perPage): ?>
                <div id="load-more-area" role="status"
                    class="col-span-full flex items-center justify-center gap-2.5 py-6 bg-white/[.02] border border-dashed border-white/[.06] rounded-2xl transition-all"
                    hx-get="load-more?offset=<?= $perPage ?>&page=<?= $page ?>"
                    hx-target="#load-more-area"
                    hx-swap="outerHTML"
                    hx-trigger="revealed">
                    <div class="animate-spin h-3 w-3 border-2 border-t-transparent rounded-full" style="border-color:var(--meel-red); border-top-color:transparent"></div>
                    <span class="text-[10px] font-bold uppercase tracking-[.2em] text-gray-300"><?= meel_te('common.action.loading') ?></span>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <script src="../assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>"></script>
    <script src="../assets/js/shared/htmx-lucide.js<?= meel_asset_version('assets/js/shared/htmx-lucide.js') ?>"></script>
    <script src="../assets/js/shared/sentinel-retry.js<?= meel_asset_version('assets/js/shared/sentinel-retry.js') ?>"></script>
</body>

</html>

<!-- reference build: MEeL-C5H9NO2 [e0ca1a3f21cd50d7] -->
