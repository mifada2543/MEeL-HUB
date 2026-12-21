<?php
require_once __DIR__ . '/../modules/core/helpers/i18n.php';
require_once __DIR__ . '/../modules/core/Modules.php';
require_once __DIR__ . '/../modules/core/base_url.php';
$nav_root = meel_base_url_path();
if (!isset($is_admin)) {
    $is_admin = (isset($_SESSION['user_id']) && isset($conn)
        && function_exists('is_admin') && is_admin($conn));
}
if (!isset($back_url)) {
    if ($is_admin) {
        $back_url = $nav_root . '/admin/beranda';
    } else {
        $back_url = '../index.php';
    }
}
if ($is_admin && in_array($back_url, ['index.php', '.', './index.php'], true)) {
    $back_url = $nav_root . '/admin/beranda';
}
$nav_page_title = $page_title ?? 'Edit';
$nav_media_type = $media_type ?? 'music';
$nav_id = $GLOBALS['id'] ?? 0;
$nav_current_page = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
$nav_current_page = str_replace('-', '_', $nav_current_page);
if ($nav_current_page === 'index') $nav_current_page = 'dashboard';
$nav_page_labels = [
    'dashboard' => meel_t('admin.page.dashboard'),
    'stats' => meel_t('admin.page.stats'),
    'content' => meel_t('admin.page.stats'),
    'activity_log' => meel_t('admin.page.activity_log'),
    'user_management' => meel_t('admin.page.user_management'),
    'meelcoin' => meel_t('admin.page.meelcoin'),
    'chat' => meel_t('admin.page.chat'),
    'mfa_reset' => meel_t('admin.page.mfa_reset'),
    'catur' => meel_t('admin.page.catur'),
];
$nav_current_label = $nav_page_labels[$nav_current_page] ?? $nav_page_title;
?>
<nav class="sticky top-0 z-50 bg-[#080b11]/90 backdrop-blur-md border-b border-white/5 px-6 h-14 flex items-center gap-3">
    <a href="<?= htmlspecialchars($nav_root . '/', ENT_QUOTES, 'UTF-8') ?>" class="font-sans text-sm font-extrabold text-white no-underline tracking-wider">
        MEeL<?php if ($is_admin): ?><span class="text-blue-500">Admin</span><?php endif; ?>
    </a>
    <div class="w-px h-5 bg-white/10"></div>
    <?php if ($is_admin): ?>
        <a href="<?= htmlspecialchars($nav_root . '/admin/beranda', ENT_QUOTES, 'UTF-8') ?>" class="admin-header-dashboard text-[11px] font-semibold text-gray-400 no-underline hover:text-gray-300 transition-colors"><?= meel_te('admin.dashboard') ?></a>
        <?php if ($nav_current_page !== 'dashboard'): ?>
            <span class="admin-header-separator text-gray-600">›</span>
            <span class="text-[11px] font-semibold text-gray-200"><?= htmlspecialchars($nav_current_label) ?></span>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($nav_media_type === 'dashboard'): ?>
            <span class="text-[11px] font-semibold text-gray-200"><?= meel_te('admin.dashboard') ?></span>
        <?php else: ?>
            <a href="../profile/<?= urlencode($_SESSION['username'] ?? '') ?>" class="text-[11px] font-semibold text-gray-400 no-underline hover:text-gray-300 transition-colors"><?= meel_te('admin.dashboard') ?></a>
            <span class="text-gray-600">›</span>
            <?php if ($nav_media_type === 'video'): ?>
                <a href="../video/beranda" class="text-[11px] font-semibold text-gray-400 no-underline hover:text-gray-300 transition-colors">Video</a>
            <?php else: ?>
                <a href="../music/beranda" class="text-[11px] font-semibold text-gray-400 no-underline hover:text-gray-300 transition-colors"><?= meel_te('admin.music') ?></a>
            <?php endif; ?>
            <span class="text-gray-600">›</span>
            <span class="text-[11px] font-semibold text-gray-200"><?= htmlspecialchars($nav_page_title) ?></span>
        <?php endif; ?>
    <?php endif; ?>
    <div class="ml-auto flex items-center gap-2">
        <?php if ($nav_id > 0): ?>
            <?php
            $chip_color = ($nav_media_type === 'video') ? 'text-red-500 border-red-500/10 bg-red-500/5' : 'text-orange-500 border-orange-500/10 bg-orange-500/5';
            ?>
            <span class="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-widest <?= $chip_color ?> py-1.5 px-3 rounded-lg border cursor-default">
                #<?= $nav_id ?>
            </span>
        <?php endif; ?>
        <a href="<?= htmlspecialchars($back_url) ?>" class="admin-header-back inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-widest text-gray-400 py-1.5 px-3.5 rounded-lg border border-white/10 bg-white/5 no-underline transition-all duration-200 hover:text-gray-200 hover:bg-white/10">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
            <?= meel_te('common.action.back') ?>
        </a>
        <?php if ($is_admin): ?>
            <div class="admin-menu-wrapper" id="admin-menu-wrapper">
                <button class="admin-menu-toggle <?= $nav_current_page !== 'dashboard' ? 'admin-menu-toggle--active' : '' ?>" id="admin-menu-toggle" type="button" title="<?= meel_te('admin.menu_title') ?>" aria-label="<?= meel_te('admin.menu_aria') ?>" aria-haspopup="true" aria-expanded="false" aria-controls="admin-menu-dropdown">
                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-gray-400"><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
                </button>
                <div class="admin-menu-dropdown" id="admin-menu-dropdown">
                    <a href="<?= meel_base_url_path() ?>/admin/beranda" class="admin-menu-item <?= $nav_current_page === 'dashboard' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                        <?= meel_te('admin.dashboard') ?>
                    </a>
                    <a href="<?= meel_base_url_path() ?>/admin/stats" class="admin-menu-item <?= $nav_current_page === 'stats' || $nav_current_page === 'content' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                        <?= meel_te('admin.page.stats') ?>
                    </a>
                    <a href="<?= meel_base_url_path() ?>/admin/activity-log" class="admin-menu-item <?= $nav_current_page === 'activity_log' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
                        <?= meel_te('admin.page.activity_log') ?>
                    </a>
                    <div class="admin-menu-divider"></div>
                    <a href="<?= meel_base_url_path() ?>/admin/user-management" class="admin-menu-item <?= $nav_current_page === 'user_management' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                        <?= meel_te('admin.page.user_management') ?>
                    </a>
                    <a href="<?= meel_base_url_path() ?>/admin/meelcoin" class="admin-menu-item <?= $nav_current_page === 'meelcoin' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path><path d="M12 18V6"></path></svg>
                        <?= meel_te('admin.page.meelcoin') ?>
                    </a>
                    <a href="<?= meel_base_url_path() ?>/admin/modules" class="admin-menu-item <?= $nav_current_page === 'modules' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                        <?= meel_te('admin.modules') ?>
                    </a>
                    <a href="<?= meel_base_url_path() ?>/admin/chat" class="admin-menu-item <?= $nav_current_page === 'chat' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                        <?= meel_te('admin.page.chat') ?>
                    </a>
                    <div class="admin-menu-divider"></div>
                    <a href="<?= meel_base_url_path() ?>/admin/mfa-reset" class="admin-menu-item <?= $nav_current_page === 'mfa_reset' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        <?= meel_te('admin.page.mfa_reset') ?>
                    </a>
                    <?php if (Modules::enabled('arcade')): ?>
                    <a href="<?= meel_base_url_path() ?>/admin/catur" class="admin-menu-item <?= $nav_current_page === 'catur' ? 'active' : '' ?>">
                        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8V6a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v2"></path><path d="M4 8h16v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8z"></path><path d="M10 20v-4h4v4"></path></svg>
                        <?= meel_te('admin.page.catur') ?>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</nav>

<script>
(function(){
    var btn = document.getElementById('admin-menu-toggle');
    var dd  = document.getElementById('admin-menu-dropdown');
    if (!btn || !dd) return;
    function setOpen(open) {
        dd.classList.toggle('open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        setOpen(!dd.classList.contains('open'));
    });
    document.addEventListener('click', function(e){
        if (!dd.contains(e.target) && e.target !== btn) {
            setOpen(false);
        }
    });
    document.addEventListener('keydown', function(e){
        if (e.key === 'Escape') setOpen(false);
    });
})();
</script>

<script>
(function(){
    if (typeof MEELTheme === 'undefined') return;
    MEELTheme.init({
        isLoggedIn: <?= isset($_SESSION['username']) ? 'true' : 'false' ?>,
        csrfToken: window.MEEL_CSRF || ''
    });
})();
</script>
<!-- reference build: MEeL-C3H7NO2S [e2290f4b97555a4f] -->