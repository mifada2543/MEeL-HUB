<?php
require_once __DIR__ . '/../modules/core/helpers/i18n.php';
$_nav_pfp = null;
if (isset($_SESSION['user_id']) && isset($conn)) {
    $stmt_nav = $conn->prepare("SELECT profile_picture FROM users WHERE id = ? LIMIT 1");
    $stmt_nav->bind_param("i", $_SESSION['user_id']);
    $stmt_nav->execute();
    $_nav_user = $stmt_nav->get_result()->fetch_assoc();
    $_nav_pfp = $_nav_user['profile_picture'] ?? null;
}

$_nav_is_books = str_contains($_SERVER['PHP_SELF'], '/books/');
$_nav_is_video = str_contains($_SERVER['PHP_SELF'], '/video/');
$_nav_is_music = str_contains($_SERVER['PHP_SELF'], '/music/');
$_nav_is_drive = str_contains($_SERVER['PHP_SELF'], '/drive/');

$_nav_root = rtrim(meel_base_url_path(), '/') . '/';
$_nav_pfp_base = $_nav_root . 'profile/upload/';

$_nav_upload_url = $_nav_root . 'upload';
$_nav_upload_label = '';
if ($_nav_is_video) {
    $_nav_upload_url = $_nav_root . 'video/upload';
    $_nav_upload_label = meel_t('nav.upload_video');
} elseif ($_nav_is_music) {
    $_nav_upload_url = $_nav_root . 'music/upload';
    $_nav_upload_label = meel_t('nav.upload_music');
}

$_nav_alt_links = [];
if ($_nav_is_video) {
    $_nav_alt_links[] = ['url' => 'music/beranda', 'label' => meel_t('nav.music'), 'icon' => 'music', 'title' => meel_t('nav.music_title'), 'text' => 'text-gray-300', 'hover' => 'hover:text-orange-500', 'drawer_hover' => 'hover:text-orange-400 hover:bg-orange-500/[.06]'];
} elseif ($_nav_is_music) {
    $_nav_alt_links[] = ['url' => 'video/beranda', 'label' => meel_t('nav.video'), 'icon' => 'play', 'title' => meel_t('nav.video_title'), 'text' => 'text-gray-600', 'hover' => 'hover:text-red-500', 'drawer_hover' => 'hover:text-red-400 hover:bg-red-500/[.06]'];
} elseif ($_nav_is_books) {
    $_nav_alt_links[] = ['url' => 'video/beranda', 'label' => meel_t('nav.video'), 'icon' => 'play', 'title' => meel_t('nav.video_title'), 'text' => 'text-gray-600', 'hover' => 'hover:text-red-500', 'drawer_hover' => 'hover:text-red-400 hover:bg-red-500/[.06]'];
    $_nav_alt_links[] = ['url' => 'music/beranda', 'label' => meel_t('nav.music'), 'icon' => 'music', 'title' => meel_t('nav.music_title'), 'text' => 'text-gray-600', 'hover' => 'hover:text-orange-500', 'drawer_hover' => 'hover:text-orange-400 hover:bg-orange-500/[.06]'];
}
?>
<link rel="stylesheet" href="<?= $_nav_root ?>assets/css/shared/nav.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/nav.css') ?>">
<link rel="stylesheet" href="<?= $_nav_root ?>assets/css/shared/notification.css">
<script src="<?= $_nav_root ?>assets/js/shared/notification.js?v=2"></script>

<?php foreach ($_nav_alt_links as $_nav_alt): ?>
    <a href="<?= $_nav_root ?><?= $_nav_alt['url'] ?>"
        class="hidden sm:flex items-center gap-1.5 bg-white/[.04] px-3 py-2 rounded-xl hover:bg-white/[.08] <?= $_nav_alt['text'] ?> <?= $_nav_alt['hover'] ?> transition-all"
        title="<?= $_nav_alt['title'] ?>">
        <i data-lucide="<?= $_nav_alt['icon'] ?>" class="w-3.5 h-3.5"></i>
        <span class="hidden md:inline"><?= $_nav_alt['label'] ?></span>
    </a>
<?php endforeach; ?>
<?php if (isset($_SESSION['username'])): ?>
<?php $_nav_is_notif = str_contains($_SERVER['PHP_SELF'], '/profile/notification'); ?>

    <?php if (!$_nav_is_notif): ?>
    <div class="relative hidden sm:flex sm:items-center" id="nav-dropdown-wrap">
        <div class="notif-bell-wrap relative" style="margin-right:4px;">
            <button id="notif-bell-btn" onclick="toggleNotifDropdown()"
                class="flex items-center justify-center w-9 h-9 rounded-xl transition-all"
                style="color:var(--meel-text-secondary)"
                onmouseover="this.style.background='var(--meel-surface-hover)'"
                onmouseout="this.style.background='transparent'"
                title="<?= meel_te('common.nav.notification') ?>">
                <i data-lucide="bell" class="w-4 h-4"></i>
                <span id="notif-badge" class="notif-badge hidden">0</span>
            </button>
            <div id="notif-dropdown" class="notif-dropdown">
                <div class="notif-dropdown-header">
                    <span><?= meel_te('common.nav.notification') ?></span>
                    <button onclick="markAllNotifRead()" title="<?= meel_te('nav.notif_mark_all') ?>"><?= meel_te('nav.notif_mark_all') ?></button>
                </div>
                <div id="notif-list" class="notif-list">
                    <div class="notif-empty"><?= meel_te('common.action.loading') ?></div>
                </div>
                <div class="notif-footer">
                    <a href="<?= $_nav_root ?>profile/notification"><?= meel_te('nav.notif_view_all') ?></a>
                </div>
            </div>
        </div>
        <button id="nav-avatar-btn"
            onclick="toggleNavDropdown()"
            class="flex items-center gap-2 p-1 rounded-xl transition-all group"
            style="color:var(--meel-text-secondary)"
            onmouseover="this.style.background='var(--meel-surface-hover)'"
            onmouseout="this.style.background='transparent'"
            title="<?= meel_te('nav.account_menu') ?>">

            <div class="w-8 h-8 rounded-full overflow-hidden border border-white/10 flex-shrink-0 bg-gradient-to-br from-orange-500 to-red-600 flex items-center justify-center">
                <?php if (!empty($_nav_pfp)): ?>
                    <img src="<?= htmlspecialchars(meel_profile_image_url($_nav_pfp, $_nav_pfp_base), ENT_QUOTES, 'UTF-8') ?>"
                        class="w-full h-full object-cover"
                        onerror="this.style.display='none';this.nextElementSibling.style.display='flex'" alt="">
                    <span class="hidden w-full h-full items-center justify-center text-white text-xs font-bold">
                        <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                    </span>
                <?php else: ?>
                    <span class="text-white text-xs font-bold">
                        <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                    </span>
                <?php endif; ?>
            </div>

            <i data-lucide="chevron-down" class="w-3 h-3 text-gray-600 transition-transform duration-200" id="nav-chevron"></i>
        </button>

        <div id="nav-dropdown"
            class="hidden absolute right-0 top-full mt-2 w-52 rounded-2xl overflow-hidden z-[200]"
            style="background:var(--meel-surface-elevated); border:1px solid var(--meel-border-strong); box-shadow:var(--meel-shadow-xl)">

            <div class="px-4 py-3 flex items-center gap-3" style="border-bottom:1px solid var(--meel-border)">
                <div class="w-9 h-9 rounded-full overflow-hidden border border-white/10 flex-shrink-0 bg-gradient-to-br from-orange-500 to-red-600 flex items-center justify-center">
                    <?php if (!empty($_nav_pfp)): ?>
                        <img src="<?= htmlspecialchars(meel_profile_image_url($_nav_pfp, $_nav_pfp_base), ENT_QUOTES, 'UTF-8') ?>"
                            class="w-full h-full object-cover"
                            onerror="this.style.display='none';this.nextElementSibling.style.display='flex'" alt="">
                        <span class="hidden w-full h-full items-center justify-center text-white text-xs font-bold">
                            <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                        </span>
                    <?php else: ?>
                        <span class="text-white text-xs font-bold">
                            <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate" style="color:var(--meel-text-heading)" title="@<?= htmlspecialchars($_SESSION['username']) ?>">
                        @<?= htmlspecialchars($_SESSION['username']) ?>
                    </div>
                    <?php if (isset($_SESSION['role'])): ?>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <div class="flex items-center gap-1 mt-0.5" title="<?= meel_te('nav.admin_title') ?>">
                                <span class="relative flex h-1.5 w-1.5">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-red-500"></span>
                                </span>
                                <span class="text-[9px] text-red-500 font-black uppercase tracking-wider"><?= meel_te('nav.admin') ?></span>
                            </div>
                        <?php elseif ($_SESSION['role'] === 'member'): ?>
                            <div class="flex items-center gap-1 mt-0.5" title="<?= meel_te('nav.member_title') ?>">
                                <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>
                                <span class="text-[9px] text-green-500 font-medium uppercase tracking-tighter"><?= meel_te('nav.member') ?></span>
                            </div>
                        <?php else: ?>
                            <div class="flex items-center gap-1 mt-0.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-gray-600"></span>
                                <span class="text-[9px] text-gray-400 font-medium uppercase tracking-tighter" title="<?= meel_te('nav.user_title') ?>"><?= meel_te('nav.user') ?></span>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="py-1.5">
                <a href="<?= $_nav_root ?>profile/<?= urlencode($_SESSION['username']) ?>" title="<?= meel_te('nav.settings_title') ?>"
                    class="flex items-center gap-3 px-4 py-2.5 text-[11px] transition-all no-underline"
                    style="color:var(--meel-text-secondary)"
                    onmouseover="this.style.color='var(--meel-text-heading)'; this.style.background='var(--meel-surface-hover)'"
                    onmouseout="this.style.color='var(--meel-text-secondary)'; this.style.background='transparent'">
                    <i data-lucide="settings" class="w-3.5 h-3.5 flex-shrink-0"></i>
                    <span><?= meel_te('nav.settings') ?></span>
                </a>

                <?php if (!$_nav_is_books): ?>
                <a href="<?= $_nav_root ?>books/beranda" title="<?= meel_te('nav.books_title') ?>"
                    class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-green-400 hover:bg-white/[.04] transition-all no-underline">
                    <i data-lucide="book-open" class="w-3.5 h-3.5 flex-shrink-0"></i>
                    <span><?= meel_te('nav.books') ?></span>
                </a>
                <?php endif; ?>
                <a href="<?= $_nav_root ?>introduction" title="<?= meel_te('nav.navigate_title') ?>"
                    class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                    <i data-lucide="compass" class="w-3.5 h-3.5 flex-shrink-0"></i>
                    <span><?= meel_te('nav.navigate') ?></span>
                </a>

                <?php if (isset($_SESSION['role']) && in_array($_SESSION['role'], ['member', 'admin'])): ?>
                    <a href="<?= $_nav_root ?>drive/beranda" title="<?= meel_te('nav.drive_title') ?>"
                        class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                        <i data-lucide="hard-drive" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span>Drive</span>
                    </a>
                <?php endif; ?>
                <?php if (isset($_SESSION['role']) && role_can_upload($_SESSION['role'])): ?>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="<?= $_nav_upload_url ?>" title="<?= meel_te('nav.upload_title') ?>"
                            class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                            <i data-lucide="upload-cloud" class="w-3.5 h-3.5 flex-shrink-0"></i>
                            <span><?= $_nav_upload_label !== '' ? $_nav_upload_label : meel_t('nav.upload_media') ?></span>
                        </a>
                    <?php elseif (!$_nav_is_books): ?>
                        <a href="<?= $_nav_upload_url ?>"
                            title="<?= meel_te('nav.upload_title') ?>"
                            class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                            <i data-lucide="upload-cloud" class="w-3.5 h-3.5 flex-shrink-0"></i>
                            <span><?= $_nav_upload_label !== '' ? $_nav_upload_label : meel_t('nav.upload') ?></span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                    <a href="<?= $_nav_root ?>admin/beranda"
                        title="<?= meel_te('nav.admin_panel_title') ?>"
                        class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-red-400 hover:bg-white/[.04] transition-all no-underline">
                        <i data-lucide="settings" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span><?= meel_te('nav.admin_panel') ?></span>
                    </a>
                <?php endif; ?>
            </div>

            <div class="border-t border-white/[.05] py-1.5">
                <a href="<?= $_nav_root ?>auth/logout"
                    data-meel-confirm-link
                    data-meel-confirm-size="sm"
                    data-meel-confirm-title="<?= meel_te('common.action.logout') ?>"
                    data-meel-confirm-text="<?= meel_te('common.confirm.logout') ?>"
                    data-meel-confirm-button="<?= meel_te('common.confirm.logout_button') ?>"
                    title="<?= meel_te('nav.logout_title') ?>"
                    class="flex items-center gap-3 px-4 py-2.5 text-[11px] text-gray-400 hover:text-red-400 hover:bg-red-500/[.06] transition-all no-underline">
                    <i data-lucide="log-out" class="w-3.5 h-3.5 flex-shrink-0"></i>
                    <span><?= meel_te('common.action.logout') ?></span>
                </a>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$_nav_is_notif): ?>
    <button id="nav-hamburger"
        onclick="toggleNavDrawer()"
        aria-controls="nav-drawer"
        aria-expanded="false"
        aria-label="<?= meel_te('nav.open_menu') ?>"
        class="sm:hidden flex items-center justify-center w-11 h-11 rounded-xl bg-white/[.04] border border-white/[.06] text-gray-400 hover:text-white transition-all"
        title="<?= meel_te('nav.open_menu') ?>">
        <i data-lucide="menu" class="w-6 h-6"></i>
    </button>
    <?php endif; ?>

    <div id="nav-drawer-overlay"
        class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[300] hidden sm:hidden"
        onclick="toggleNavDrawer()"></div>

    <div id="nav-drawer"
        role="dialog"
        aria-modal="true"
        aria-label="<?= meel_te('nav.open_menu') ?>"
        tabindex="-1"
        class="fixed top-0 right-0 h-[100dvh] w-72 sm:w-80 bg-[#0a0d14] border-l border-white/[.06] z-[310] transform translate-x-full transition-transform duration-300 ease-out hidden sm:hidden flex-col">

        <div class="flex items-center justify-between px-5 py-4 border-b border-white/[.05]">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full overflow-hidden border border-white/10 flex-shrink-0 bg-gradient-to-br from-orange-500 to-red-600 flex items-center justify-center">
                    <?php if (!empty($_nav_pfp)): ?>
                        <img src="<?= htmlspecialchars(meel_profile_image_url($_nav_pfp, $_nav_pfp_base), ENT_QUOTES, 'UTF-8') ?>"
                            class="w-full h-full object-cover"
                            onerror="this.style.display='none';this.nextElementSibling.style.display='flex'" alt="">
                        <span class="hidden w-full h-full items-center justify-center text-white text-sm font-bold">
                            <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                        </span>
                    <?php else: ?>
                        <span class="text-white text-sm font-bold">
                            <?= strtoupper(substr($_SESSION['username'], 0, 1)) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="text-sm font-bold text-white">@<?= htmlspecialchars($_SESSION['username']) ?></div>
                    <?php if (isset($_SESSION['role'])): ?>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <div class="flex items-center gap-1 mt-0.5">
                                <span class="relative flex h-1.5 w-1.5">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-red-500"></span>
                                </span>
                                <span class="text-[9px] text-red-500 font-black uppercase tracking-wider"><?= meel_te('nav.admin') ?></span>
                            </div>
                        <?php elseif ($_SESSION['role'] === 'member'): ?>
                            <div class="flex items-center gap-1 mt-0.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-green-500"></span>
                                <span class="text-[9px] text-green-500 font-medium uppercase"><?= meel_te('nav.member') ?></span>
                            </div>
                        <?php else: ?>
                            <div class="flex items-center gap-1 mt-0.5">
                                <span class="h-1.5 w-1.5 rounded-full bg-gray-600"></span>
                                <span class="text-[9px] text-gray-400 uppercase"><?= meel_te('nav.member_short') ?></span>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            <button onclick="toggleNavDrawer()" class="text-gray-600 hover:text-white p-2 w-11 h-11 flex items-center justify-center transition-all" title="<?= meel_te('nav.close_menu') ?>" aria-label="<?= meel_te('nav.close_menu') ?>">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto py-4 space-y-1">
            <a href="<?= $_nav_root ?>search"
                title="<?= meel_te('common.action.search') ?>"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="search" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('common.action.search') ?></span>
            </a>
            <a href="<?= $_nav_root ?>profile/notification"
                title="<?= meel_te('common.nav.notification') ?>"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="bell" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('common.nav.notification') ?></span>
            </a>
            <a href="<?= $_nav_root ?>profile/<?= urlencode($_SESSION['username']) ?>"
                title="<?= meel_te('nav.settings_title') ?>"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="settings" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.settings') ?></span>
            </a>
            <?php if (!$_nav_is_books): ?>
            <a href="<?= $_nav_root ?>books/beranda"
                title="<?= meel_te('nav.books_drawer_title') ?>"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-green-400 hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="book-open" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.books') ?></span>
            </a>
            <?php endif; ?>
            <a href="<?= $_nav_root ?>introduction"
                title="<?= meel_te('nav.navigate_guide_title') ?>"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="compass" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.navigate') ?></span>
            </a>
            <?php include __DIR__ . '/nav_alt_links.php'; ?>
            <?php if (isset($_SESSION['role']) && in_array($_SESSION['role'], ['member', 'admin'])): ?>
                <a href="<?= $_nav_root ?>drive/beranda"
                    class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                    <i data-lucide="hard-drive" class="w-5 h-5 flex-shrink-0"></i>
                    <span>Drive</span>
                </a>
            <?php endif; ?>
            <?php if (isset($_SESSION['role']) && role_can_upload($_SESSION['role'])): ?>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <a href="<?= $_nav_upload_url ?>"
                        class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                        <i data-lucide="upload-cloud" class="w-5 h-5 flex-shrink-0"></i>
                        <span><?= $_nav_upload_label !== '' ? $_nav_upload_label : meel_t('nav.upload_media') ?></span>
                    </a>
                <?php elseif (!$_nav_is_books): ?>
                    <a href="<?= $_nav_upload_url ?>"
                        class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-blue-400 hover:bg-white/[.04] transition-all no-underline">
                        <i data-lucide="upload-cloud" class="w-5 h-5 flex-shrink-0"></i>
                        <span><?= $_nav_upload_label !== '' ? $_nav_upload_label : meel_t('nav.upload') ?></span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                <a href="<?= $_nav_root ?>admin/beranda"
                    class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-red-400 hover:bg-white/[.04] transition-all no-underline">
                    <i data-lucide="settings" class="w-5 h-5 flex-shrink-0"></i>
                    <span><?= meel_te('nav.admin_panel') ?></span>
                </a>
            <?php endif; ?>
            <div class="mx-6 my-3 h-px bg-white/[.05]"></div>

            <a href="<?= $_nav_root ?>update"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="radio" class="w-5 h-5 flex-shrink-0"></i>
                <span>Catatan Perubahan</span>
            </a>
        </nav>

        <div class="border-t border-white/[.05] p-5">
            <a href="<?= $_nav_root ?>auth/logout"
                data-meel-confirm-link
                data-meel-confirm-size="sm"
                data-meel-confirm-title="<?= meel_te('common.action.logout') ?>"
                data-meel-confirm-text="<?= meel_te('common.confirm.logout') ?>"
                data-meel-confirm-button="<?= meel_te('common.confirm.logout_button') ?>"
                class="flex items-center justify-center gap-3 w-full py-4 rounded-xl bg-red-600/10 border border-red-600/20 text-base text-red-400 hover:bg-red-600/20 transition-all no-underline font-bold">
                <i data-lucide="log-out" class="w-5 h-5"></i>
                <?= meel_te('common.action.logout') ?>
            </a>
        </div>
    </div>
<?php else: ?>

    <div class="hidden sm:flex items-center gap-2">
        <a href="<?= $_nav_root ?>auth/login"
            title="<?= meel_te('nav.login') ?>"
            class="bg-blue-600 hover:bg-blue-500 text-white px-4 py-2 rounded-xl text-xs font-bold transition-all shadow-lg shadow-blue-900/40">
            <?= meel_te('nav.login_button') ?>
        </a>
        <a href="<?= $_nav_root ?>auth/register"
            title="<?= meel_te('nav.register') ?>"
            class="bg-gray-600 hover:bg-gray-500 text-white px-4 py-2 rounded-xl text-xs font-bold transition-all shadow-lg shadow-gray-900/30">
            <?= meel_te('nav.register_button') ?>
        </a>
        <a href="<?= $_nav_root ?>introduction"
            class="text-gray-400 hover:text-white transition-all p-2 rounded-lg hover:bg-white/5"
            title="<?= meel_te('nav.navigate') ?>">
            <i data-lucide="compass" class="w-4 h-4"></i>
        </a>
        <a href="<?= $_nav_root ?>profile/guest"
            class="text-gray-400 hover:text-white transition-all p-2 rounded-lg hover:bg-white/5"
            title="<?= meel_te('nav.settings') ?>"
            aria-label="<?= meel_te('nav.settings') ?>">
            <i data-lucide="settings" class="w-4 h-4"></i>
        </a>
    </div>

    <button id="nav-hamburger-guest"
        onclick="toggleNavDrawerGuest()"
        aria-controls="nav-drawer-guest"
        aria-expanded="false"
        aria-label="<?= meel_te('nav.menu') ?>"
        class="sm:hidden flex items-center justify-center w-11 h-11 rounded-xl bg-white/[.04] border border-white/[.06] text-gray-400 hover:text-white transition-all"
        title="<?= meel_te('nav.menu') ?>">
        <i data-lucide="menu" class="w-6 h-6"></i>
    </button>

    <div id="nav-drawer-guest-overlay"
        class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[300] hidden sm:hidden"
        onclick="toggleNavDrawerGuest()"></div>

    <div id="nav-drawer-guest"
        role="dialog"
        aria-modal="true"
        aria-label="<?= meel_te('nav.menu') ?>"
        tabindex="-1"
        class="fixed top-0 right-0 h-[100dvh] w-72 sm:w-80 bg-[#0a0d14] border-l border-white/[.06] z-[310] transform translate-x-full transition-transform duration-300 ease-out hidden sm:hidden flex-col">

        <div class="flex items-center justify-between px-5 py-4 border-b border-white/[.05]">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full overflow-hidden border border-white/10 flex-shrink-0 bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center">
                    <img src="<?= htmlspecialchars(meel_profile_image_url('default_avatar.png', $_nav_pfp_base), ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-cover" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'" alt="">
                    <span class="hidden w-full h-full items-center justify-center text-white text-sm font-bold">?</span>
                </div>
                <div>
                    <div class="text-sm font-bold text-white"><?= meel_te('nav.guest') ?></div>
                    <div class="text-[9px] text-gray-400 font-medium uppercase tracking-tighter"><?= meel_te('nav.not_logged_in') ?></div>
                </div>
            </div>
            <button onclick="toggleNavDrawerGuest()" class="text-gray-600 hover:text-white p-2 w-11 h-11 flex items-center justify-center transition-all" title="<?= meel_te('nav.close_menu') ?>" aria-label="<?= meel_te('nav.close_menu') ?>">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto py-4 space-y-1">
            <a href="<?= $_nav_root ?>search"
                title="<?= meel_te('common.action.search') ?>"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="search" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('common.action.search') ?></span>
            </a>
            <a href="<?= $_nav_root ?>auth/login"
                class="flex items-center gap-4 px-6 py-4 text-base text-blue-400 hover:text-blue-300 hover:bg-blue-500/[.06] transition-all no-underline font-bold">
                <i data-lucide="log-in" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.login') ?></span>
            </a>
            <a href="<?= $_nav_root ?>auth/register"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="user-plus" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.register') ?></span>
            </a>
            <a href="<?= $_nav_root ?>profile/guest"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="settings" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.settings') ?></span>
            </a>

            <?php include __DIR__ . '/nav_alt_links.php'; ?>
            <a href="<?= $_nav_root ?>introduction"
                class="flex items-center gap-4 px-6 py-4 text-base text-gray-400 hover:text-white hover:bg-white/[.04] transition-all no-underline">
                <i data-lucide="compass" class="w-5 h-5 flex-shrink-0"></i>
                <span><?= meel_te('nav.guide') ?></span>
            </a>
        </nav>

    </div>
<?php endif; ?>
<?php $scripts_root = $_nav_root; include __DIR__ . '/scripts.php'; ?>
<link rel="stylesheet" href="<?= $_nav_root ?>assets/css/shared/nav.css?v=<?= filemtime(__DIR__ . '/../assets/css/shared/nav.css') ?>">
<div id="nav-data" data-logged-in="<?= isset($_SESSION['username']) ? '1' : '0' ?>" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>" style="display:none;"></div>
<script src="<?= $_nav_root ?>assets/js/shared/nav.js?v=<?= filemtime(__DIR__ . '/../assets/js/shared/nav.js') ?>"></script>

<!-- reference build: MEeL-C10H12N2O [f15cd73ed6463655] -->
