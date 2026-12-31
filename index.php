<?php
/* reference build: MEeL-C4H9NO2 [828e0013b8f3bc1b] */

require_once __DIR__ . '/modules/core/helpers.php';
require_once __DIR__ . '/modules/core/Modules.php';
meel_boot_session();
include __DIR__ . '/auth/config.php';
require_once __DIR__ . '/modules/media/MediaLibrary.php';

$is_logged_in = isset($_SESSION['user_id']);

$library = new MediaLibrary($conn);
$counts = $library->getCounts();
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <?php
    $_META_TITLE = meel_t('common.meta.hub_title');
    $_META_DESC = meel_t('common.meta.hub_desc');
    include __DIR__ . '/partials/head.php';
    ?>
    <link rel="stylesheet" href="assets/css/index(hub).css<?= meel_asset_version('assets/css/index(hub).css') ?>">
    <link href="assets/css/tailwind.min.css<?= meel_asset_version('assets/css/tailwind.min.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/shared/theme-tokens.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/theme-tokens.css') ?>">
    <link rel="stylesheet" href="assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/light-theme.css') ?>">
    <script src="assets/js/compatibilitas/lucide.js<?= meel_asset_version('assets/js/compatibilitas/lucide.js') ?>" defer></script>
    <script src="assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>" defer></script>
    <script src="assets/js/compatibilitas/script.min.js<?= meel_asset_version('assets/js/compatibilitas/script.min.js') ?>" defer></script>
    <script src="assets/js/shared/state-keys.js?v=<?= filemtime(__DIR__ . '/assets/js/shared/state-keys.js') ?>" defer></script>
    <script src="assets/js/shared/health-reminder.js?v=<?= filemtime(__DIR__ . '/assets/js/shared/health-reminder.js') ?>" defer></script>
    <script src="assets/js/shared/theme.js?v=<?= @filemtime(__DIR__ . '/assets/js/shared/theme.js') ?>" defer></script>
    <?php meel_i18n_script(['home']); ?>
    <script src="assets/js/shared/i18n.js<?= meel_asset_version('assets/js/shared/i18n.js') ?>" defer></script>
    <div id="index-data" data-logged-in="<?= $is_logged_in ? '1' : '0' ?>" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>" style="display:none;"></div>
</head>

<body class="text-gray-300 min-h-screen" style="background:#05070c">
<?php include __DIR__ . '/partials/skip-link.php'; ?>

    <?php include __DIR__ . '/partials/navbar.php'; ?>
    <main class="relative z-10 max-w-6xl mx-auto px-6 pt-32 pb-20 flex flex-col items-center">

        <div class="text-center mb-20">
            <div class="inline-block mb-6">
                <?php if (Modules::enabled('arcade')): ?>
                    <img onclick="window.location.href='arcade/'" src="assets/MEeL.png" class="w-14 h-14 object-contain mx-auto opacity-80 hover:opacity-100 transition cursor-pointer" alt="MEeL" title="MEeL Arcade">
                <?php else: ?>
                    <img src="assets/MEeL.png" class="w-14 h-14 object-contain mx-auto opacity-80" alt="MEeL" title="MEeL">
                <?php endif; ?>
            </div>
            <div class="station-id mb-5"><?= meel_te('home.station') ?></div>
            <h1 class="hero-title">MEeL <span class="accent">HUB</span></h1>
            <p onclick="window.location.href='index.html'" class="text-xs text-gray-400 mt-4 tracking-[.25em] uppercase"><?= meel_te('home.tagline') ?></p>
        </div>

        <form action="<?= htmlspecialchars(base_url('/search'), ENT_QUOTES, 'UTF-8') ?>" method="get" role="search" class="hub-search-form w-full max-w-xl mb-6">
            <?php if (((defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== '')
                || (defined('MEEL_THUMBNAIL_EMBEDDING_URL') && MEEL_THUMBNAIL_EMBEDDING_URL !== ''))): ?>
                <input type="hidden" name="semantic" value="1">
            <?php endif; ?>
            <div class="flex items-center gap-2">
                <div class="relative flex-1 min-w-0">
                    <i data-lucide="search" aria-hidden="true" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4" style="color:var(--meel-text-secondary)"></i>
                    <input type="search"
                           name="q"
                           placeholder="<?= meel_te('home.search_placeholder') ?>"
                           aria-label="<?= meel_te('home.search_aria') ?>"
                           class="meel-input w-full rounded-xl py-2.5 pl-9 pr-3 text-base sm:text-xs transition-all"
                           autocomplete="off"
                           enterkeyhint="search">
                </div>
                <button type="submit"
                        class="meel-input h-11 px-3 sm:px-4 py-2.5 rounded-xl text-[10px] font-bold uppercase tracking-widest transition-all flex-shrink-0"
                        style="color:var(--meel-text-secondary)"
                        title="<?= meel_te('common.action.search') ?>"
                        aria-label="<?= meel_te('common.action.search') ?>">
                    <?= meel_te('common.action.search') ?>
                </button>
            </div>
        </form>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 w-full mb-20">

            <div class="media-card card-music flex flex-col gap-4 md:h-64"
                onclick="window.location.href='music/beranda'"
                title="MEeL Music">
                <div class="flex items-start justify-between">
                    <div class="card-icon-wrap">
                        <i data-lucide="music" class="w-5 h-5" style="color:#f97316"></i>
                    </div>
                    <div class="text-right">
                        <div class="card-count" style="color:#f97316"><?= $counts['music'] ?></div>
                        <div class="card-label"><?= meel_te('home.music_label') ?></div>
                    </div>
                </div>
                <div class="mt-auto">
                    <div class="card-name"><?= meel_te('home.music_name') ?></div>
                    <div class="card-desc"><?= meel_te('home.music_desc') ?></div>
                </div>
                <div class="flex justify-end">
                    <div class="card-arrow">
                        <i data-lucide="arrow-right" class="w-4 h-4" style="color:#9ca3af"></i>
                    </div>
                </div>
            </div>

            <div class="media-card card-video flex flex-col gap-4 md:h-64"
                onclick="window.location.href='video/beranda'"
                title="MEeL Video" hx-boost="true">
                <div class="flex items-start justify-between">
                    <div class="card-icon-wrap">
                        <i data-lucide="play" class="w-5 h-5" style="color:#dc2626"></i>
                    </div>
                    <div class="text-right">
                        <div class="card-count" style="color:#dc2626"><?= $counts['video'] ?></div>
                        <div class="card-label"><?= meel_te('home.video_label') ?></div>
                    </div>
                </div>
                <div class="mt-auto">
                    <div class="card-name"><?= meel_te('home.video_name') ?></div>
                    <div class="card-desc"><?= meel_te('home.video_desc') ?></div>
                </div>
                <div class="flex justify-end">
                    <div class="card-arrow">
                        <i data-lucide="arrow-right" class="w-4 h-4" style="color:#9ca3af"></i>
                    </div>
                </div>
            </div>

            <?php if ($is_logged_in): ?>
                <div class="media-card card-books flex flex-col gap-4 md:h-64"
                    onclick="window.location.href='books/beranda'"
                    title="MEeL Books">
                    <div class="flex items-start justify-between">
                        <div class="card-icon-wrap">
                            <i data-lucide="book-open" class="w-5 h-5" style="color:#22c55e"></i>
                        </div>
                        <div class="text-right">
                            <div class="card-count" style="color:#22c55e"><?= $counts['books'] ?></div>
                            <div class="card-label"><?= meel_te('home.books_label') ?></div>
                        </div>
                    </div>
                    <div class="mt-auto">
                        <div class="card-name"><?= meel_te('home.books_name') ?></div>
                        <div class="card-desc"><?= meel_te('home.books_desc') ?></div>
                    </div>
                    <div class="flex justify-end">
                        <div class="card-arrow">
                            <i data-lucide="arrow-right" class="w-4 h-4" style="color:#9ca3af"></i>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center justify-center gap-3">
            <?php if ($is_logged_in && isset($_SESSION['role'])): ?>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <a href="admin/beranda" class="bottom-link" title="<?= meel_te('home.admin_panel_title') ?>">
                        <i data-lucide="settings" class="w-3 h-3"></i> <?= meel_te('home.admin_panel') ?>
                    </a>

                <?php endif; ?>
                <?php if (in_array($_SESSION['role'], ['member', 'admin'], true)): ?>
                    <a href="drive/beranda" class="bottom-link" title="<?= meel_te('home.drive_title') ?>">
                        <i data-lucide="hard-drive" class="w-3 h-3"></i> Drive
                    </a>
                <?php endif; ?>
                <?php if (role_can_upload($_SESSION['role'])): ?>
                    <a href="upload" class="bottom-link" title="<?= meel_te('home.upload_media_title') ?>">
                        <i data-lucide="upload-cloud" class="w-3 h-3"></i> <?= meel_te('home.upload_media') ?>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <a href="update" class="bottom-link" title="<?= meel_te('home.changelog_title') ?>">
                <i data-lucide="radio" class="w-3 h-3"></i> <?= meel_te('home.changelog') ?>
            </a>
            <a href="docs/index.html" class="bottom-link" title="<?= meel_te('home.docs_title') ?>">
                <i data-lucide="book-open" class="w-3 h-3"></i> <?= meel_te('home.docs') ?>
            </a>
        </div>

        <div class="mt-10 flex items-center gap-3">
            <span class="text-[10px] text-gray-200 uppercase tracking-widest"><?= meel_te('home.health_mode') ?></span>
            <button id="healthToggle"
                class="px-3 py-1 rounded-full text-[10px] font-bold border border-white/5 text-gray-300 hover:text-white transition-all"
                title="<?= meel_te('home.health_mode_title') ?>"
                aria-label="<?= meel_te('home.health_mode_aria') ?>">
                <?= meel_te('home.health_off') ?>
            </button>
        </div>
        <?php include __DIR__ . '/partials/footer.php'; ?>
    </main>

    <div id="demoBanner" class="demo-banner" role="alert" aria-label="<?= meel_te('home.demo.aria') ?>">
        <div class="demo-banner-inner">
            <div class="demo-banner-left">
                <span class="demo-badge">⚠️ <?= meel_te('home.demo.badge') ?></span>
                <span class="demo-banner-text">
                    <strong><?= meel_te('home.demo.title') ?></strong> — <?= meel_t('home.demo.text', ['title' => meel_t('home.demo.fake_title')]) ?>
                </span>
            </div>
            <button id="demoBannerClose" class="demo-banner-close" title="<?= meel_te('home.demo.close_title') ?>" aria-label="<?= meel_te('home.demo.close_aria') ?>">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
    </div>

    <script src="assets/js/shared/index-hub.js?v=<?= filemtime(__DIR__ . '/assets/js/shared/index-hub.js') ?>" defer></script>
</body>

</html>
