<?php
/* reference build: MEeL-C5H5N5O [353344a3b3df3693] */
require_once __DIR__ . '/../modules/auth/helpers/session.php';
meel_boot_session();
require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/media/ProfileRepository.php';
require_once __DIR__ . '/../modules/core/MeelCoin.php';
require_once __DIR__ . '/../modules/auth/helpers/user.php';
$is_logged_in = isset($_SESSION['user_id']);
$is_guest_profile = false;
if (!function_exists('meel_same_origin_referer')) {
    require_once __DIR__ . '/../modules/core/helpers/url.php';
}
$back_url = meel_back_url('../', [
    'profile/edit',
    'profile/manage',
    'profile/notification',
    'auth/login',
    'auth/register',
]);
$back_is_referer = ($back_url !== '../');
$lang_is_en = meel_locale() === 'en';
$target_user = $_GET['u'] ?? '';
if (empty($target_user)) {
    if ($is_logged_in) {
        header("Location: " . base_url('/profile/' . rawurlencode($_SESSION['username'])));
        exit;
    }
    $is_guest_profile = true;
    $u = [
        'id' => 0,
        'username' => 'Guest',
        'bio' => meel_t('profile.guest_bio'),
        'role' => 'guest',
        'profile_picture' => 'default_avatar.png',
        'last_activity' => date('Y-m-d H:i:s'),
    ];
    $profile_id = 0;
    $total_video = 0;
    $total_music = 0;
    $total_uploads = 0;
    $is_online = false;
} elseif ($target_user === 'guest') {
    $is_guest_profile = true;
    $u = [
        'id' => 0,
        'username' => 'Guest',
        'bio' => meel_t('profile.guest_bio'),
        'role' => 'guest',
        'profile_picture' => 'default_avatar.png',
        'last_activity' => date('Y-m-d H:i:s'),
    ];
    $profile_id = 0;
    $total_video = 0;
    $total_music = 0;
    $total_uploads = 0;
    $is_online = false;
} else {
    $profileRepo = new ProfileRepository($conn);
    $u = $profileRepo->findByUsername($target_user);

    if (!$u) {
        header("Location: ../err/?code=not_found");
        exit;
    }

    $profile_id = $u['id'];

    $total_video = $profileRepo->countVideo($profile_id);
    $total_music = $profileRepo->countMusic($profile_id);

    $total_uploads = $total_video + $total_music;
    $is_online = (strtotime($u['last_activity']) > strtotime("-5 minutes"));
}
$coin_enabled = false;
$coin_balance = 0;
$coin_max = 0;
$coin_countdown = 0;
$coin_refill_hours = 5;
$user_role = null;
$coin_is_owner = $is_logged_in && !empty($u['id']) && ($_SESSION['username'] === $u['username']);
if ($coin_is_owner) {
    $user_role = get_user_role($conn, (int)$_SESSION['user_id']);
    $coin_enabled = MeelCoin::isEnabled($conn);
    if ($coin_enabled) {
        if ($user_role !== 'admin') {
            MeelCoin::refill($conn, (int)$_SESSION['user_id'], $user_role);
            $coin_balance = MeelCoin::getBalance($conn, (int)$_SESSION['user_id']);
            $coin_max = MeelCoin::getMax($conn, $user_role);
            $coin_countdown = MeelCoin::getRefillCountdown($conn, (int)$_SESSION['user_id'], $user_role);
        }
        $coin_refill_hours = MeelCoin::getRefillHours($conn);
    }
}
$coin_countdown_label = meel_t('profile.coin_ready');
if ($coin_is_owner && $user_role !== 'admin') {
    if ($coin_max > 0 && $coin_balance >= $coin_max) {
        $coin_countdown_label = meel_t('profile.coin_max');
    } elseif ($coin_countdown > 0) {
        $coin_countdown_label = meel_format_duration($coin_countdown);
    }
}
$active_tab = $_GET['tab'] ?? 'all';
if (!in_array($active_tab, ['all', 'video', 'music'], true)) {
    $active_tab = 'all';
}
$items = [];
$initial_batch = 12;
$has_more = false;
if (!$is_guest_profile) {
    if ($active_tab === 'video') {
        $items = $profileRepo->getVideosPaginated($profile_id, $initial_batch, 0);
        $has_more = count($items) < $total_video;
    } elseif ($active_tab === 'music') {
        $items = $profileRepo->getMusicPaginated($profile_id, $initial_batch, 0);
        $has_more = count($items) < $total_music;
    } else {
        $items = $profileRepo->getFeedPaginated($profile_id, $initial_batch, 0);
        $has_more = count($items) < ($total_video + $total_music);
    }
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="MEeL - Platform Media Hub Pribadi untuk Streaming Video, Musik, dan E-Book.">
    <meta property="og:title" content="<?= htmlspecialchars($u['username']) ?> — MEeL Profile">
    <meta property="og:description" content="Profil <?= htmlspecialchars($u['username']) ?> di MEeL - Platform Media Hub Pribadi.">
    <title><?= htmlspecialchars($u['username']) ?> | MEeL</title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php ?>
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
    <?php meel_css_links('profile', '../assets/css/profile'); ?>
    <link rel="stylesheet" href="../assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/shared/light-theme.css') ?>">
</head>

<body class="text-gray-300">
    <?php include __DIR__ . '/../partials/skip-link.php'; ?>
    <?php $root = meel_base_url_path(); ?>
    <div class="max-w-5xl mx-auto mt-10 p-4">
        <div class="flex items-center justify-between mb-4">
            <a href="<?= htmlspecialchars($back_url) ?>" class="flex items-center gap-2 px-3 py-2 rounded-xl hover:bg-white/[.04] transition" style="color:var(--meel-text-secondary)" title="<?= meel_te($back_is_referer ? 'common.action.back_prev' : 'common.action.back_home') ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="m15 18-6-6 6-6" />
                </svg>
                <span class="text-xs font-semibold hidden sm:inline"><?= meel_te($back_is_referer ? 'common.action.back' : 'common.action.home') ?></span>
            </a>
            <?php if ($coin_enabled && $coin_is_owner): ?>
                <div class="coin-indicator <?= ($u['role'] === 'admin') ? 'coin-admin' : ($coin_balance >= $coin_max ? 'coin-maxed' : '') ?>"
                    id="coin-indicator"
                    data-countdown="<?= (int)$coin_countdown ?>"
                    data-balance="<?= ($u['role'] === 'admin') ? -1 : (int)$coin_balance ?>"
                    data-max="<?= ($u['role'] === 'admin') ? -1 : (int)$coin_max ?>"
                    data-role="<?= htmlspecialchars($u['role']) ?>"
                    data-refill-hours="<?= (int)$coin_refill_hours ?>"
                    data-user-id="<?= (int)($_SESSION['user_id'] ?? 0) ?>"
                    data-api-base="<?= htmlspecialchars($root) ?>/api/meelcoin"
                    title="<?= meel_te('profile.coin_title') ?>">
                    <svg class="coin-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <path d="M12 6v12M8 10h8M8 14h8" />
                    </svg>
                    <span class="coin-balance">
                        <?php if ($u['role'] === 'admin'): ?>
                            ∞
                        <?php else: ?>
                            <span class="coin-label-text"><?= meel_te('profile.coin_current') ?></span> <span id="coin-current"><?= (int)$coin_balance ?></span><span class="coin-sep">/</span><span id="coin-max"><?= (int)$coin_max ?></span> <span class="coin-label-text"><?= meel_te('profile.coin_max') ?></span>
                        <?php endif; ?>
                    </span>
                    <?php if ($u['role'] !== 'admin'): ?>
                        <span class="coin-countdown" id="coin-countdown-wrap">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10" />
                                <polyline points="12 6 12 12 16 14" />
                            </svg>
                            <span id="coin-countdown"><?= htmlspecialchars($coin_countdown_label, ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($is_logged_in && !$is_guest_profile): ?>
                <a href="<?= htmlspecialchars($root) ?>/profile/notification" class="flex items-center justify-center w-9 h-9 rounded-xl hover:bg-white/[.04] transition" style="color:var(--meel-text-secondary)" title="<?= meel_te('common.nav.notification') ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9" />
                        <path d="M13.73 21a2 2 0 0 1-3.46 0" />
                    </svg>
                </a>
            <?php endif; ?>
        </div>
        <div class="glass rounded-[2.5rem] overflow-hidden shadow-2xl">
            <?php
            $banner_src = meel_profile_image_url($u['profile_picture'] ?? '', 'upload/');
            $avatar_src = meel_profile_image_url($u['profile_picture'] ?? '', 'upload/');
            ?>
            <div class="relative h-32 w-full overflow-hidden bg-gray-800">
                <img src="<?= htmlspecialchars($banner_src, ENT_QUOTES, 'UTF-8') ?>" alt="<?= meel_te('profile.cover_alt', ['username' => $u['username']]) ?>" class="block h-full w-full scale-110" style="object-fit:cover;object-position:center;filter:blur(2px)" loading="eager" decoding="async" onerror="this.onerror=null;this.src='upload/default_avatar.png'">
                <div class="absolute inset-0 profile-banner-gradient"></div>
            </div>
            <div class="px-4 pb-6 sm:px-8 sm:pb-8">
                <div class="relative -mt-10 flex flex-col gap-4 sm:-mt-14 sm:flex-row sm:items-end sm:justify-between">
                    <div class="relative self-start">
                        <img src="<?= htmlspecialchars($avatar_src, ENT_QUOTES, 'UTF-8') ?>"
                            class="w-24 h-24 rounded-2xl sm:w-32 sm:h-32 sm:rounded-3xl border-4 border-[var(--meel-bg,#0b0e14)] object-cover bg-gray-800 shadow-xl" title="<?= meel_te('profile.avatar_title', ['username' => $u['username']]) ?>">
                        <?php if ($is_online): ?>
                            <div class="absolute bottom-1.5 right-1.5 sm:bottom-2 sm:right-2 w-4 h-4 sm:w-5 sm:h-5 bg-green-500 border-4 border-[var(--meel-bg,#0b0e14)] rounded-full"></div>
                        <?php endif; ?>
                    </div>
                    <?php
                    $is_owner = $is_logged_in && !empty($u['id']) && ($_SESSION['username'] === $u['username']);
                    if ($is_owner):
                        $_mfa_on = $profileRepo->isMfaEnabled($profile_id);
                    ?>
                        <div class="flex w-full flex-col gap-3 sm:w-auto sm:items-end">
                            <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:justify-end sm:gap-3">
                            <a href="../profile/edit"
                                class="bg-white/10 hover:bg-white/20 text-white px-3 sm:px-4 py-3 rounded-2xl text-xs sm:text-sm font-bold transition-all flex items-center justify-center gap-2 whitespace-nowrap"
                                title="<?= meel_te('profile.edit_title') ?>">
                                <i data-lucide="edit-3" class="w-4 h-4"></i> <?= meel_te('common.action.edit_profile') ?>
                            </a>
                            <a href="manage"
                                class="bg-blue-600/20 hover:bg-blue-600/30 text-blue-400 border border-blue-600/30 hover:border-blue-500/50 px-3 sm:px-4 py-3 rounded-2xl text-xs sm:text-sm font-bold transition-all flex items-center justify-center gap-2 whitespace-nowrap"
                                title="<?= meel_te('profile.manage_title') ?>">
                                <i data-lucide="layout-dashboard" class="w-4 h-4"></i> <?= meel_te('common.action.manage_content') ?>
                            </a>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-2xl border border-white/[.06] bg-white/[.03] px-4 py-3 sm:justify-end">
                            <a href="../auth/mfa-setup"
                                class="mfa-switch"
                                role="link"
                                aria-label="<?= meel_te('profile.mfa.state_aria', ['state' => $_mfa_on ? meel_t('profile.mfa.active') : meel_t('profile.mfa.inactive')]) ?>"
                                title="<?= meel_te('profile.mfa.manage_title') ?>">
                                <span class="mfa-track <?= $_mfa_on ? 'mfa-track--on' : 'mfa-track--off' ?>">
                                    <span class="mfa-knob"></span>
                                </span>
                                <span class="mfa-label <?= $_mfa_on ? 'mfa-label--on' : 'mfa-label--off' ?>">
                                    <?= meel_te('profile.mfa.label') ?>
                                    <span class="mfa-label-sub"><?= meel_te($_mfa_on ? 'profile.mfa.active' : 'profile.mfa.inactive') ?></span>
                                </span>
                            </a>
                            <button type="button" id="theme-toggle" onclick="MEELTheme.toggle()"
                                class="mfa-switch cursor-pointer"
                                style="background:none;border:none;padding:0"
                                title="<?= meel_te('common.theme.title') ?>">
                                <span class="mfa-track mfa-track--off" id="theme-track">
                                    <span id="theme-icon" class="mfa-knob" style="font-size:14px;display:flex;align-items:center;justify-content:center;width:20px;height:20px;line-height:1">🌙</span>
                                </span>
                                <span class="mfa-label mfa-label--off" id="theme-text">
                                    <?= meel_te('common.theme.label') ?>
                                    <span class="mfa-label-sub" id="theme-label"><?= meel_te('common.theme.dark') ?></span>
                                </span>
                            </button>
                            <button type="button" id="lang-toggle" onclick="MEEL_I18N.toggle()"
                                class="mfa-switch cursor-pointer"
                                style="background:none;border:none;padding:0"
                                title="<?= meel_te('common.language.title') ?>">
                                <span class="mfa-track <?= $lang_is_en ? 'mfa-track--on' : 'mfa-track--off' ?>" id="lang-track">
                                    <span id="lang-icon" class="mfa-knob" style="font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;width:20px;height:20px;line-height:1"><?= $lang_is_en ? 'EN' : 'ID' ?></span>
                                </span>
                                <span class="mfa-label <?= $lang_is_en ? 'mfa-label--on' : 'mfa-label--off' ?>" id="lang-text">
                                    <?= meel_te('common.language.label') ?>
                                    <span class="mfa-label-sub" id="lang-label"><?= meel_te('common.language.' . meel_locale()) ?></span>
                                </span>
                            </button>
                            <?php if ($_mfa_on): ?>
                                <button type="button" onclick="showBackupModal()"
                                    class="bg-yellow-600/10 hover:bg-yellow-600/20 text-yellow-400 border border-yellow-600/20 hover:border-yellow-500/40 px-4 py-3 rounded-2xl text-sm font-bold transition-all flex items-center justify-center gap-2"
                                    title="<?= meel_te('profile.mfa.backup_title') ?>">
                                    <i data-lucide="key-round" class="w-4 h-4"></i>
                                    <?= meel_te('profile.mfa.backup_codes') ?>
                                </button>
                            <?php endif; ?>
                            </div>
                        </div>
                    <?php elseif ($is_guest_profile && !$is_logged_in): ?>
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-2xl border border-white/[.06] bg-white/[.03] px-4 py-3 sm:mb-2">
                            <button type="button" id="theme-toggle" onclick="MEELTheme.toggle()"
                                class="mfa-switch cursor-pointer"
                                style="background:none;border:none;padding:0"
                                title="<?= meel_te('common.theme.title') ?>">
                                <span class="mfa-track mfa-track--off" id="theme-track">
                                    <span id="theme-icon" class="mfa-knob" style="font-size:14px;display:flex;align-items:center;justify-content:center;width:20px;height:20px;line-height:1">🌙</span>
                                </span>
                                <span class="mfa-label mfa-label--off" id="theme-text">
                                    <?= meel_te('common.theme.label') ?>
                                    <span class="mfa-label-sub" id="theme-label"><?= meel_te('common.theme.dark') ?></span>
                                </span>
                            </button>
                            <button type="button" id="lang-toggle" onclick="MEEL_I18N.toggle()"
                                class="mfa-switch cursor-pointer"
                                style="background:none;border:none;padding:0"
                                title="<?= meel_te('common.language.title') ?>">
                                <span class="mfa-track <?= $lang_is_en ? 'mfa-track--on' : 'mfa-track--off' ?>" id="lang-track">
                                    <span id="lang-icon" class="mfa-knob" style="font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;width:20px;height:20px;line-height:1"><?= $lang_is_en ? 'EN' : 'ID' ?></span>
                                </span>
                                <span class="mfa-label <?= $lang_is_en ? 'mfa-label--on' : 'mfa-label--off' ?>" id="lang-text">
                                    <?= meel_te('common.language.label') ?>
                                    <span class="mfa-label-sub" id="lang-label"><?= meel_te('common.language.' . meel_locale()) ?></span>
                                </span>
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="mt-5 sm:mt-6">
                    <h1 class="text-3xl font-black text-white tracking-tight italic break-words">
                        <?= htmlspecialchars($u['username']) ?>
                        <?php if ($u['role'] === 'admin'): ?>
                            <span class="ml-2 text-[10px] bg-blue-500/20 text-blue-400 px-2 py-1 rounded-lg uppercase tracking-widest border border-blue-500/30"><?= meel_te('common.role.staff') ?></span>
                        <?php elseif ($u['role'] === 'member'): ?>
                            <span class="ml-2 text-[10px] bg-green-500/20 text-green-400 px-2 py-1 rounded-lg uppercase tracking-widest border border-green-500/30" title="<?= meel_te('common.role.member_title') ?>"><?= meel_te('common.role.member') ?></span>
                        <?php elseif ($is_guest_profile): ?>
                            <span class="ml-2 text-[10px] bg-gray-500/20 text-gray-400 px-2 py-1 rounded-lg uppercase tracking-widest border border-gray-500/30"><?= meel_te('common.role.guest') ?></span>
                        <?php endif; ?>
                    </h1>
                    <p class="text-gray-400 text-sm mt-1"><?= meel_te('profile.subtitle', ['username' => '@' . strtolower($u['username'])]) ?></p>

                    <div class="mt-5 sm:mt-6 p-4 bg-white/5 rounded-2xl border border-white/5">
                        <p class="text-gray-400 text-sm italic leading-relaxed">
                            <?= $is_guest_profile ? meel_te('profile.guest_bio') : htmlspecialchars($u['bio'] ?: meel_t('profile.default_bio'), ENT_QUOTES, 'UTF-8') ?>
                        </p>
                    </div>
                    <?php if (!$is_guest_profile): ?>
                        <div class="grid grid-cols-3 gap-2 sm:gap-4 mt-6 sm:mt-8">
                            <a href="?tab=all" class="glass p-3 sm:p-4 rounded-2xl text-center group transition-all <?= $active_tab === 'all' ? 'stat-active-total' : 'stat-total' ?>">
                                <span class="block text-lg sm:text-xl font-bold text-white"><?= $total_uploads ?></span>
                                <span class="text-[9px] sm:text-[10px] text-gray-400 uppercase tracking-widest transition"><?= meel_te('profile.tab_total') ?></span>
                            </a>
                            <a href="?tab=video" class="glass p-3 sm:p-4 rounded-2xl text-center group transition-all <?= $active_tab === 'video' ? 'stat-active-video' : 'stat-video' ?>">
                                <span class="block text-lg sm:text-xl font-bold text-white"><?= $total_video ?></span>
                                <span class="text-[9px] sm:text-[10px] text-gray-400 uppercase tracking-widest transition"><?= meel_te('profile.tab_video') ?></span>
                            </a>
                            <a href="?tab=music" class="glass p-3 sm:p-4 rounded-2xl text-center group transition-all <?= $active_tab === 'music' ? 'stat-active-music' : 'stat-music' ?>">
                                <span class="block text-lg sm:text-xl font-bold text-white"><?= $total_music ?></span>
                                <span class="text-[9px] sm:text-[10px] text-gray-400 uppercase tracking-widest transition"><?= meel_te('profile.tab_music') ?></span>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php if (!$is_guest_profile): ?>
            <main class="mt-8">
                <?php if (empty($items)): ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                        <div class="empty-state">
                            <i data-lucide="<?= $active_tab === 'music' ? 'music' : ($active_tab === 'video' ? 'play' : 'inbox') ?>" class="w-10 h-10"></i>
                            <p><?= meel_te($active_tab === 'video' ? 'profile.empty_video' : ($active_tab === 'music' ? 'profile.empty_music' : 'profile.empty_all')) ?></p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                        <?php foreach ($items as $item): ?>
                            <?php include __DIR__ . '/content_card.php'; ?>
                        <?php endforeach; ?>
                        <?php if ($has_more): ?>
                            <div id="channel-more-area" role="status"
                                class="col-span-full flex items-center justify-center gap-2.5 py-6 bg-white/[.02] border border-dashed border-white/[.06] rounded-2xl transition-all"
                                hx-get="<?= htmlspecialchars('channel-more?u=' . rawurlencode($u['username']) . '&tab=' . $active_tab . '&offset=' . $initial_batch) ?>"
                                hx-target="#channel-more-area"
                                hx-swap="outerHTML"
                                hx-trigger="revealed"
                                aria-label="<?= meel_te('profile.loading_more') ?>">
                                <div class="animate-spin h-3 w-3 border-2 border-t-transparent rounded-full" style="border-color:var(--meel-blue,#3b82f6);border-top-color:transparent"></div>
                                <span class="text-[10px] font-bold uppercase tracking-[.2em] text-gray-300"><?= meel_te('common.action.loading') ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </main>
        <?php endif; ?>
    </div> <?php include __DIR__ . '/../partials/footer.php'; ?>
    <script src="../assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>"></script>
    <script src="../assets/js/shared/download-backup-codes.js<?= meel_asset_version('assets/js/shared/download-backup-codes.js') ?>"></script>
    <script src="../assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>"></script>
    <script src="../assets/js/shared/htmx-lucide.js?v=<?= @filemtime(__DIR__ . '/../assets/js/shared/htmx-lucide.js') ?>"></script>
    <script src="../assets/js/shared/sentinel-retry.js<?= meel_asset_version('assets/js/shared/sentinel-retry.js') ?>"></script>
    <?php meel_i18n_script(['profile']); ?>
    <script src="../assets/js/shared/i18n.js<?= meel_asset_version('assets/js/shared/i18n.js') ?>"></script>
    <script src="../assets/js/profile/theme-init.js<?= meel_asset_version('assets/js/profile/theme-init.js') ?>"></script>
    <script src="../assets/js/profile/coin-countdown.js<?= meel_asset_version('assets/js/profile/coin-countdown.js') ?>"></script>
    <script>
        function showBackupModal() {
            Swal.fire({
                title: <?= json_encode(meel_t('profile.backup.modal_title')) ?>,
                html: '<div style="font-size:12px;color:#9ca3af;margin-bottom:12px">' + <?= json_encode(meel_t('profile.backup.modal_intro')) ?> + '</div>' +
                    '<div style="position:relative">' +
                    '  <i data-lucide="lock" style="position:absolute;left:14px;top:13px;width:16px;height:16px;color:#8b93a1"></i>' +
                    '  <input id="backup-pwd-input" type="password" placeholder="' + <?= json_encode(meel_t('profile.backup.password_placeholder')) ?> + '" style="width:100%;background:#0b0e14;border:1px solid rgba(255,255,255,0.1);border-radius:12px;padding:12px 12px 12px 42px;color:#fff;font-size:14px;outline:none">' +
                    '</div>',
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: <?= json_encode(meel_t('profile.backup.verify')) ?>,
                cancelButtonText: <?= json_encode(meel_t('profile.backup.cancel')) ?>,
                background: '#141820',
                color: '#fff',
                reverseButtons: true,
                didOpen: function() {
                    var input = document.getElementById('backup-pwd-input');
                    if (input) input.focus();
                    lucide.createIcons();
                },
                customClass: {
                    popup: 'border border-yellow-600/25 rounded-2xl shadow-2xl',
                    title: 'text-sm font-black uppercase tracking-wider pt-4 text-yellow-400',
                    htmlContainer: 'mt-1 mb-4 text-left',
                    confirmButton: 'bg-yellow-600 hover:bg-yellow-500 text-black text-xs font-black uppercase tracking-wider py-2.5 px-6 rounded-xl transition-all border-none cursor-pointer ml-2',
                    cancelButton: 'bg-white/5 hover:bg-white/10 text-gray-400 text-xs font-black uppercase tracking-wider py-2.5 px-6 rounded-xl border border-white/10 cursor-pointer transition-all mr-2'
                },
                preConfirm: function() {
                    var pwd = document.getElementById('backup-pwd-input');
                    if (!pwd || !pwd.value) {
                        Swal.showValidationMessage(<?= json_encode(meel_t('profile.backup.password_required')) ?>);
                        return false;
                    }
                    return pwd.value;
                }
            }).then(function(result) {
                if (!result.isConfirmed || !result.value) return;

                fetch('../system/mfa', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: 'action=generate_backup&password=' + encodeURIComponent(result.value) + '&csrf_token=<?= $_SESSION['csrf_token'] ?>'
                    })
                    .then(function(r) {
                        return r.json();
                    })
                    .then(function(data) {
                        if (data.status === 'success' && data.codes) {
                            var codesHtml = data.codes.map(function(c) {
                                return '<div style="font-family:monospace;background:rgba(0,0,0,0.3);padding:8px 16px;border-radius:10px;border:1px solid rgba(255,255,255,0.06);color:#d1d5db;text-align:center;font-size:13px;letter-spacing:0.15em;user-select:all">' + c + '</div>';
                            }).join('');

                            Swal.fire({
                                title: <?= json_encode(meel_t('profile.backup.new_title')) ?>,
                                html: '<div style="font-size:11px;color:#fbbf24;margin-bottom:12px;font-weight:700">' + <?= json_encode(meel_t('profile.backup.new_warning')) ?> + '</div>' +
                                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:16px">' + codesHtml + '</div>' +
                                    '<button onclick="downloadBackupCodes()" style="background:rgba(251,191,36,0.1);color:#fbbf24;border:1px solid rgba(251,191,36,0.2);padding:10px 20px;border-radius:12px;font-size:12px;font-weight:700;cursor:pointer;transition:all 0.2s" onmouseover="this.style.background=\'rgba(251,191,36,0.2)\';" onmouseout="this.style.background=\'rgba(251,191,36,0.1)\'">' +
                                    ' <i data-lucide="download" style="width:14px;height:14px;display:inline-block;vertical-align:middle;margin-right:6px"></i> ' + <?= json_encode(meel_t('profile.backup.download_txt')) ?> +
                                    '</button>',
                                showConfirmButton: true,
                                confirmButtonText: <?= json_encode(meel_t('profile.backup.save')) ?>,
                                background: '#141820',
                                color: '#fff',
                                didOpen: function() {
                                    lucide.createIcons();
                                },
                                customClass: {
                                    popup: 'border border-yellow-600/25 rounded-2xl shadow-2xl',
                                    title: 'text-sm font-black uppercase tracking-wider pt-4 text-yellow-400',
                                    htmlContainer: 'mt-1 mb-4',
                                    confirmButton: 'bg-yellow-600 hover:bg-yellow-500 text-black text-xs font-black uppercase tracking-wider py-2.5 px-6 rounded-xl transition-all border-none cursor-pointer'
                                }
                            });

                            window._lastBackupCodes = data.codes;
                            window._meelBackupCodes = data.codes;
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: <?= json_encode(meel_t('profile.backup.failed')) ?>,
                                text: data.message || <?= json_encode(meel_t('profile.backup.unknown_error')) ?>,
                                background: '#141820',
                                color: '#fff',
                                customClass: {
                                    popup: 'border border-red-600/25 rounded-2xl shadow-2xl'
                                }
                            });
                        }
                    })
                    .catch(function() {
                        Swal.fire({
                            icon: 'error',
                            title: <?= json_encode(meel_t('profile.backup.connection_error')) ?>,
                            text: <?= json_encode(meel_t('profile.backup.connection_failed')) ?>,
                            background: '#141820',
                            color: '#fff',
                            customClass: {
                                popup: 'border border-red-600/25 rounded-2xl shadow-2xl'
                            }
                        });
                    });
            });
        }
        window._meelBackupUser = '<?= htmlspecialchars($_SESSION['username'] ?? 'user') ?>';
    </script>
</body>

</html>