<?php
/* reference build: MEeL-C8H11NO2 [1da0c33d1a4d7528] */
require_once __DIR__ . '/../modules/core/helpers/i18n.php';
require_once __DIR__ . '/../modules/auth/helpers/session.php';
meel_boot_session();
require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/core/Notification.php';
if (empty($_SESSION['user_id'])) {
    header('Location: ../auth/login');
    exit;
}
$userId = (int)$_SESSION['user_id'];
$root = meel_base_url_path();
$back_url = meel_back_url(
    $root . '/profile/' . rawurlencode($_SESSION['username']),
    ['profile/notification']
);
$validTypes = ['like', 'reply', 'meelcoin', 'admin_chat', 'system'];
$typeFilter = $_GET['type'] ?? null;
if ($typeFilter && !in_array($typeFilter, $validTypes)) {
    $typeFilter = null;
}
$notifications = Notification::getList($conn, $userId, 50, $typeFilter);
Notification::markAllRead($conn, $userId);
$unreadCount = Notification::getUnreadCount($conn, $userId);
$ICONS = [
    'like' => '❤️',
    'reply' => '💬',
    'meelcoin' => '🪙',
    'admin_chat' => '✉️',
    'system' => '🔔',
];
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <?php
    $_META_TITLE = meel_t('profile.notification.meta_title');
    include __DIR__ . '/../partials/link.php';
    ?>
    <link rel="stylesheet" href="../assets/css/profile/notification.css?v=<?= filemtime(__DIR__ . '/../assets/css/profile/notification.css') ?>">
    <div id="notif-data" data-api-root="<?= htmlspecialchars($root) ?>/api/notification" data-csrf-token="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>" style="display:none;"></div>
</head>
<body class="min-h-screen p-4 md:p-8">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <div class="max-w-2xl mx-auto pt-6">
        <div class="flex items-center gap-3 mb-5">
            <a href="<?= htmlspecialchars($back_url) ?>" class="p-2 rounded-lg hover:bg-white/[.04] transition" style="color:var(--meel-text-secondary)" aria-label="<?= meel_te('profile.notification.back') ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </a>
            <h1 class="text-lg font-bold" style="color:var(--meel-text-heading)"><?= meel_te('profile.notification.title') ?></h1>
            <?php if ($unreadCount > 0): ?>
                <span class="text-[10px] bg-blue-500/15 text-blue-400 px-2 py-0.5 rounded-full font-bold"><?= meel_te('profile.notification.new_badge', ['n' => $unreadCount]) ?></span>
            <?php endif; ?>
            <?php if (!empty($notifications)): ?>
                <button type="button" onclick="deleteAllNotif()" class="notif-clear ml-auto" title="<?= meel_te('profile.notification.delete_all_title') ?>" aria-label="<?= meel_te('profile.notification.delete_all_title') ?>"><?= meel_te('profile.notification.delete_all') ?></button>
            <?php endif; ?>
        </div>
        <div class="flex gap-2 mb-4 flex-wrap">
            <a href="notification" class="filter-btn <?= !$typeFilter ? 'active' : '' ?>" <?= !$typeFilter ? 'aria-current="page"' : '' ?>><?= meel_te('profile.notification.filter_all') ?></a>
            <a href="notification?type=like" class="filter-btn <?= $typeFilter === 'like' ? 'active' : '' ?>" <?= $typeFilter === 'like' ? 'aria-current="page"' : '' ?>><?= meel_te('profile.notification.filter_like') ?></a>
            <a href="notification?type=reply" class="filter-btn <?= $typeFilter === 'reply' ? 'active' : '' ?>" <?= $typeFilter === 'reply' ? 'aria-current="page"' : '' ?>><?= meel_te('profile.notification.filter_reply') ?></a>
            <a href="notification?type=meelcoin" class="filter-btn <?= $typeFilter === 'meelcoin' ? 'active' : '' ?>" <?= $typeFilter === 'meelcoin' ? 'aria-current="page"' : '' ?>><?= meel_te('profile.notification.filter_coin') ?></a>
            <a href="notification?type=admin_chat" class="filter-btn <?= $typeFilter === 'admin_chat' ? 'active' : '' ?>" <?= $typeFilter === 'admin_chat' ? 'aria-current="page"' : '' ?>><?= meel_te('profile.notification.filter_chat') ?></a>
        </div>
        <?php if (empty($notifications)): ?>
            <div class="empty-state">
                <div class="text-3xl mb-3 opacity-30" aria-hidden="true">🔔</div>
                <p class="text-sm font-medium" style="color:var(--meel-text-secondary)"><?= meel_te('profile.notification.empty') ?></p>
                <p class="text-[11px] mt-1" style="color:var(--meel-text-secondary)"><?= meel_te('profile.notification.empty_desc') ?></p>
            </div>
        <?php else: ?>
            <div class="space-y-2" id="notif-list">
                <?php foreach ($notifications as $n):
                    $href = null;
                    if ($n['type'] === 'like' && $n['related_id'] && $n['related_slug']) {
                        $href = $root . '/' . $n['related_slug'] . '/watch?v=' . (int)$n['related_id'];
                    } elseif ($n['type'] === 'reply' && $n['related_slug'] && str_contains($n['related_slug'], ':')) {
                        [$rType, $rId] = explode(':', $n['related_slug'], 2);
                        $href = $root . '/' . $rType . '/watch?v=' . (int)$rId;
                    } elseif (
                        $n['type'] === 'system'
                        && $n['title'] === 'Selesai'
                        && $n['related_id']
                        && $n['related_slug'] === 'video'
                    ) {
                        $href = $root . '/video/watch?v=' . (int)$n['related_id'];
                    }
                ?>
                    <?php if ($href): ?>
                        <a href="<?= htmlspecialchars($href) ?>" class="notif-item <?= $n['is_read'] == 0 ? 'unread' : '' ?>" style="text-decoration:none;color:inherit;">
                    <?php else: ?>
                        <div class="notif-item <?= $n['is_read'] == 0 ? 'unread' : '' ?>">
                    <?php endif; ?>
                        <div class="notif-icon <?= htmlspecialchars($n['type']) ?>" aria-hidden="true">
                            <?= $ICONS[$n['type']] ?? '🔔' ?>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-[13px] font-semibold mb-0.5" style="color:var(--meel-text-heading)"><?= htmlspecialchars($n['title']) ?></div>
                            <div class="text-[12px] leading-relaxed" style="color:var(--meel-text-secondary)"><?= htmlspecialchars($n['message']) ?></div>
                            <div class="text-[10px] mt-1.5" style="color:var(--meel-text-muted)"><?= htmlspecialchars(time_ago($n['created_at'])) ?></div>
                        </div>
                        <button type="button" class="notif-delete" onclick="event.preventDefault(); event.stopPropagation(); deleteNotif(<?= (int)$n['id'] ?>, this)" title="<?= meel_te('profile.notification.delete_title') ?>" aria-label="<?= meel_te('profile.notification.delete_aria') ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        </button>
                    <?php if ($href): ?>
                        </a>
                    <?php else: ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div id="notif-live" class="sr-only" aria-live="polite"></div>
    </div>
    <script src="../assets/js/profile/notification/interactions.js?v=<?= filemtime(__DIR__ . '/../assets/js/profile/notification/interactions.js') ?>"></script>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
