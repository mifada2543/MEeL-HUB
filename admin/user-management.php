<?php
/**
 * Variabel di-set oleh include di file ini: `$conn` oleh
 * `auth/config.php`, sisanya oleh `controllers/admin/admin_data.php`.
 *
 * Satu variabel per baris `@var` — bentuk daftar berkoma tidak dipahami
 * PHPStan/Intelephense. Blok ini harus diletakkan sebelum pemakaian pertama.
 *
 * @var \mysqli $conn
 * @var \mysqli_result $banned_ips
 * @var \mysqli_result $all_users
 * @var \mysqli_result $pending_users
 * @var \mysqli_result $result_monitor
 * @var array<string,mixed> $stats
 */
include __DIR__ . '/../auth/config.php';
include __DIR__ . '/../auth/auth.php';
include_once __DIR__ . '/../modules/core/helpers.php';
include_once __DIR__ . '/../modules/core/activity_logger.php';
include_once __DIR__ . '/../modules/core/GarbageCollector.php';
require_admin($conn);
define('MEEL_ADMIN_CONTEXT', true);
include __DIR__ . '/../controllers/admin/admin_actions.php';
include __DIR__ . '/../controllers/admin/admin_data.php';
require_once __DIR__ . '/../modules/core/System.php';
$sys = new System($conn);
$msg = $_GET['msg'] ?? null;
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= meel_te('admin.user_page.meta_title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('admin', '../assets/css/admin'); ?>
    <link href="../assets/css/admin/index.css<?= meel_asset_version('assets/css/admin/index.css') ?>" rel="stylesheet">
</head>
<body class="min-h-screen">
    <?php
    $is_admin = true;
    $page_title = meel_t('admin.user_page.title');
    $media_type = 'dashboard';
    $back_url = 'index.php';
    include __DIR__ . '/header-admin.php';
    ?>
    <div class="max-w-5xl mx-auto px-4 md:px-8 py-8">
        <div class="flex items-center gap-4 mb-8">
            <div class="w-12 h-12 rounded-2xl bg-blue-500/15 border border-blue-500/25 flex items-center justify-center shrink-0">
                <i data-lucide="users" class="w-5 h-5 text-blue-500"></i>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold text-white leading-tight"><?= meel_te('admin.user_page.title') ?></h1>
                <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400 mt-1"><?= meel_te('admin.user_page.subtitle') ?></p>
            </div>
        </div>
        <?php if ($msg): ?>
            <?php
            $msg_text = str_replace('_', ' ', $msg);
            if ($msg === 'Guests_Cleared') {
                $msg_text = (isset($_GET['n']) && (int)$_GET['n'] > 0)
                    ? meel_te('admin.user_page.guests_deleted', ['n' => (int)$_GET['n']])
                    : meel_t('admin.user_page.no_inactive_guests');
            }
            ?>
            <div class="mb-6 p-3 rounded-xl bg-green-500/10 border border-green-500/20 text-green-400 text-xs font-bold uppercase tracking-widest">
                <?= htmlspecialchars($msg_text) ?>
            </div>
        <?php endif; ?>
        <?php if ($pending_users->num_rows > 0): ?>
            <div class="glass rounded-3xl overflow-hidden mb-8 border border-yellow-500/20">
                <div class="p-4 bg-yellow-500/5 border-b border-white/5">
                    <h3 class="text-xs font-bold text-white uppercase"><?= meel_te('admin.user_page.verify_queue', ['n' => $stats['pending']]) ?></h3>
                </div>
                <table class="w-full text-left text-xs">
                    <tbody class="divide-y divide-white/5">
                        <?php while ($u = $pending_users->fetch_assoc()): ?>
                            <tr class="hover:bg-white/[0.02]">
                                <td class="py-4 px-6 font-bold text-white"><?= htmlspecialchars($u['username']) ?></td>
                                <td class="py-4 px-6 text-right space-x-2">
                                    <form method="POST" class="inline" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.approve_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_te('admin.user_page.approve_confirm_text', ['username' => $u['username']])), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.approve_confirm_button')), ENT_QUOTES, 'UTF-8') ?> })">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="approve_id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="bg-green-600 text-white px-4 py-1.5 rounded-xl font-bold text-[10px] cursor-pointer"><?= meel_te('admin.user_page.approve') ?></button>
                                    </form>
                                    <form method="POST" class="inline" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.reject_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_te('admin.user_page.reject_confirm_text', ['username' => $u['username']])), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.reject_confirm_button')), ENT_QUOTES, 'UTF-8') ?> })">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <input type="hidden" name="reject_id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="bg-red-600/20 text-red-500 px-4 py-1.5 rounded-xl font-bold text-[10px] border border-red-500/20 cursor-pointer"><?= meel_te('admin.user_page.reject') ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <div class="glass rounded-3xl overflow-hidden mb-8 border border-white/5">
            <div class="p-6 border-b border-white/5 bg-white/[0.02] flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <i data-lucide="users" class="w-5 h-5 text-blue-500"></i>
                    <h3 class="text-xs font-bold text-gray-400 uppercase"><?= meel_te('admin.user_page.accounts') ?></h3>
                </div>
                <span class="text-[9px] text-gray-600 font-mono"><?= meel_te('admin.user_page.total_accounts', ['n' => ($all_users) ? $all_users->num_rows : 0]) ?></span>
            </div>
            <div class="scrollable-table-wrap" style="max-height:400px;">
                <table class="w-full text-left text-xs">
                    <thead class="text-gray-400 uppercase text-[9px] font-black tracking-widest">
                        <tr>
                            <th class="py-3 px-6"><?= meel_te('admin.user_page.col_identity') ?></th>
                            <th class="py-3 px-4"><?= meel_te('admin.user_page.col_role') ?></th>
                            <th class="py-3 px-4 text-center"><?= meel_te('admin.user_page.col_status') ?></th>
                            <th class="py-3 px-4"><?= meel_te('admin.user_page.col_registered') ?></th>
                            <th class="py-3 px-6 text-right"><?= meel_te('admin.user_page.col_action') ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800">
                        <?php
                        if ($all_users && $all_users->num_rows > 0):
                            while ($u = $all_users->fetch_assoc()):
                        ?>
                                <tr class="hover:bg-white/[0.02] transition-colors">
                                    <td class="py-4 px-6">
                                        <div class="flex flex-col">
                                            <span class="font-bold text-white"><?= htmlspecialchars($u['username']) ?></span>
                                            <span class="text-[10px] text-gray-400 font-mono">#ID-<?= $u['id'] ?></span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-4">
                                        <span class="px-2 py-0.5 rounded text-[9px] font-bold uppercase <?= $u['role'] === 'admin' ? 'bg-purple-500/20 text-purple-400 border border-purple-500/30' : 'bg-blue-500/10 text-blue-400 border border-blue-500/20' ?>">
                                            <?= $u['role'] ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4 text-center">
                                        <span class="text-[10px] font-bold uppercase <?= $u['is_active'] == 1 ? 'text-green-500' : 'text-yellow-500' ?>">
                                            <?= $u['is_active'] == 1 ? meel_t('admin.user_page.status_active') : meel_t('admin.user_page.status_pending') ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4 text-gray-400 font-mono text-[10px]">
                                        <?= date('d/m/Y', strtotime($u['created_at'])) ?>
                                    </td>
                                    <td class="py-4 px-6 text-right">
                                        <?php if ($u['role'] !== 'admin'): ?>
                                            <form method="POST" class="inline" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.delete_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_te('admin.user_page.delete_confirm_text', ['username' => $u['username']])), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.delete_confirm_button')), ENT_QUOTES, 'UTF-8') ?> })">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <input type="hidden" name="delete_user_id" value="<?= (int)$u['id'] ?>">
                                                <button type="submit" class="bg-red-600/10 text-red-500 border border-red-500/20 px-3 py-1.5 rounded-xl hover:bg-red-600 hover:text-white transition-all font-bold text-[10px] uppercase cursor-pointer"><?= meel_te('admin.user_page.delete') ?></button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-[9px] text-gray-600 italic"><?= meel_te('admin.user_page.protected') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                        <?php
                            endwhile;
                        endif;
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="glass rounded-3xl overflow-hidden shadow-2xl mb-8" id="monitor">
            <div class="p-6 border-b border-white/5 justify-between flex items-center">
                <div class="flex items-center gap-2">
                    <i data-lucide="monitor" class="w-5 h-5 text-green-500"></i>
                    <h3 class="text-xs font-bold text-green-500 uppercase"><?= meel_te('admin.user_page.monitor') ?></h3>
                </div>
                <form method="POST" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.clear_guests_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.clear_guests_confirm_text')), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.clear_guests_confirm_button')), ENT_QUOTES, 'UTF-8') ?> });">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <button type="submit" name="clear_all_guests" value="1" class="group flex flex-col items-end gap-1 cursor-pointer" title="<?= meel_te('admin.user_page.clear_guests_title') ?>">
                        <div class="flex items-center gap-2 text-[9px] bg-red-600/10 text-red-500 border border-red-500/20 px-3 py-1.5 rounded-xl hover:bg-red-600 hover:text-white transition-all font-bold uppercase">
                            <i data-lucide="shield-alert" class="w-3 h-3"></i>
                            <?= meel_te('admin.user_page.clear_guests') ?>
                        </div>
                        <span class="text-[8px] text-gray-600 font-mono tracking-tighter uppercase pr-1" id="live-clock">--:--:--</span>
                    </button>
                </form>
            </div>
            <div class="scrollable-table-wrap" style="max-height:520px;">
                <table class="w-full text-left text-xs">
                    <thead class="text-gray-400 uppercase text-[9px] font-black tracking-widest">
                        <tr>
                            <th class="py-3 px-6"><?= meel_te('admin.user_page.col_user') ?></th>
                            <th class="py-3 px-4 text-center"><?= meel_te('admin.user_page.col_status') ?></th>
                            <th class="py-3 px-4"><?= meel_te('admin.user_page.col_last_page') ?></th>
                            <th class="py-3 px-6 text-right"><?= meel_te('admin.user_page.col_activity') ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800" id="monitor-tbody">
                        <?php while ($row = $result_monitor->fetch_assoc()):
                            $is_online = (time() - strtotime($row['last_activity'])) < MEEL_GUEST_OFFLINE_SECONDS;
                            $is_cloud = strpos($row['access_via'] ?? '', 'trycloudflare.com') !== false;
                            $is_mobile = strpos($row['user_agent'] ?? '', 'Smartphone') !== false || strpos($row['user_agent'] ?? '', 'Android') !== false;
                        ?>
                            <tr class="group hover:bg-white/[0.02] transition-colors" data-username="<?= htmlspecialchars($row['username'], ENT_QUOTES) ?>" data-sec-since="<?= max(0, time() - strtotime($row['last_activity'])) ?>">
                                <td class="py-4 px-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-bold <?= $row['role'] === 'guest' ? 'text-gray-400 italic' : 'text-white' ?>">
                                            <a href="<?= meel_base_url_path() ?>/profile/<?= htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($row['username']) ?></a>
                                        </span>
                                        <?php if ($row['role'] === 'guest'): ?>
                                            <span class="text-[7px] bg-white/5 text-gray-400 px-1 rounded border border-white/10 uppercase font-black"><?= meel_te('admin.user_page.guest_badge') ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex flex-col">
                                        <span class="text-xs font-bold text-white">
                                            <?= htmlspecialchars($row['user_agent']) ?>
                                        </span>
                                        <div class="flex items-center gap-1 mt-1 flex-wrap">
                                            <?php
                                            $ip_display = $row['ip_address'] ?? meel_t('admin.user_page.unknown');
                                            $is_local = ($ip_display === 'LOCAL' || strpos($ip_display, 'Local') !== false);
                                            $ip_type = 'Unknown';
                                            $ip_color_class = 'bg-gray-800 text-gray-400 border-gray-700';
                                            if ($is_local) {
                                                $ip_color_class = 'bg-amber-800 text-amber-300 border-amber-700';
                                                $ip_type = 'Local';
                                            } elseif (filter_var($ip_display, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                                                $ip_color_class = 'bg-blue-800 text-blue-300 border-blue-700';
                                                $ip_type = 'IPv6';
                                            } elseif (filter_var($ip_display, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                                                $ip_color_class = 'bg-cyan-800 text-cyan-300 border-cyan-700';
                                                $ip_type = 'IPv4';
                                            }
                                            $ip_badge_text = $is_local ? 'LOCAL' : $ip_display;
                                            ?>
                                            <code class="text-[10px] <?= $ip_color_class ?> px-2 py-0.5 rounded border font-mono select-all">
                                                <?= htmlspecialchars($ip_badge_text) ?>
                                            </code>
                                            <?php if ($is_local): ?>
                                                <span class="text-[7px] bg-amber-500/10 text-amber-500 px-1.5 rounded border border-amber-500/30 uppercase font-black tracking-wider"><?= meel_te('admin.user_page.local_badge') ?></span>
                                            <?php elseif ($ip_type === 'IPv6'): ?>
                                                <span class="text-[7px] bg-blue-500/10 text-blue-500 px-1.5 rounded border border-blue-500/30 uppercase font-black tracking-wider">IPv6</span>
                                            <?php elseif ($ip_type === 'IPv4'): ?>
                                                <span class="text-[7px] bg-green-500/10 text-green-500 px-1.5 rounded border border-green-500/30 uppercase font-black tracking-wider">IPv4</span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="text-[9px] text-gray-400 font-semibold mt-1">
                                            <?= htmlspecialchars($row['access_via']) ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="py-4 px-2">
                                    <div class="monitor-status flex items-center gap-2 <?= $is_online ? 'text-green-500' : 'text-gray-600' ?>">
                                        <span class="monitor-dot h-1.5 w-1.5 rounded-full <?= $is_online ? 'bg-green-500 animate-pulse' : 'bg-gray-700' ?>"></span>
                                        <span class="monitor-label text-[10px] font-black uppercase tracking-tighter"><?= $is_online ? meel_t('admin.user_page.online') : meel_t('admin.user_page.offline') ?></span>
                                    </div>
                                </td>
                                <td class="py-4 px-2" style="max-width:220px;">
                                    <code class="text-[10px] bg-orange-500/10 text-orange-500 px-2 py-1 rounded border border-orange-500/20 font-mono block truncate" title="<?= htmlspecialchars($row['last_page']) ?>"><?= htmlspecialchars($row['last_page']) ?></code>
                                </td>
                                <td class="py-4 px-6 text-right">
                                    <div class="flex items-center justify-end gap-3">
                                        <span class="text-xs text-gray-400 font-mono" data-activity-ts="<?= strtotime($row['last_activity']) ?>"><?= date('H:i:s', strtotime($row['last_activity'])) ?></span>
                                        <?php
                                        $is_online = (time() - strtotime($row['last_activity'])) < MEEL_GUEST_OFFLINE_SECONDS;
                                        if ($is_online && $row['username'] !== $_SESSION['username'] && $row['role'] !== 'guest'):
                                        ?>
                                            <form method="POST" class="inline" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.kick_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_te('admin.user_page.kick_confirm_text', ['username' => $row['username']])), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.kick_confirm_button')), ENT_QUOTES, 'UTF-8') ?> })">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <input type="hidden" name="kick_user" value="<?= htmlspecialchars($row['username'], ENT_QUOTES) ?>">
                                                <button type="submit" class="p-1.5 bg-red-600/10 text-red-500 border border-red-500/20 rounded-lg hover:bg-red-600 hover:text-white transition-all cursor-pointer" title="<?= meel_te('admin.user_page.kick_title') ?>">
                                                    <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                                                </button>
                                            </form>
                                        <?php elseif (!$is_online && $row['username'] !== $_SESSION['username']): ?>
                                            <span class="p-1.5 bg-gray-800/30 text-gray-700 rounded-lg border border-gray-800/50 cursor-not-allowed" title="<?= meel_te('admin.user_page.already_offline') ?>">
                                                <i data-lucide="user-minus" class="w-3.5 h-3.5"></i>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="glass rounded-3xl overflow-hidden shadow-2xl mb-8 border border-red-500/20" id="unban">
            <div class="p-6 border-b border-white/5 bg-red-500/5 flex justify-between items-center">
                <div class="flex items-center gap-2">
                    <i data-lucide="shield-alert" class="w-5 h-5 text-red-500"></i>
                    <h3 class="text-xs font-bold text-red-500 uppercase"><?= meel_te('admin.user_page.firewall') ?></h3>
                </div>
                <span class="text-[10px] text-gray-400 uppercase"><?= meel_te('admin.user_page.protected_by') ?></span>
            </div>
            <div class="p-6">
                <form method="POST" class="flex flex-col gap-2 mb-6">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div class="flex gap-2">
                        <input type="text" name="ip_target" placeholder="<?= meel_te('admin.user_page.ip_placeholder') ?>"
                            class="bg-gray-800 text-white text-xs px-4 py-2 rounded-xl border border-gray-700 focus:border-red-500 outline-none w-1/3" required>

                        <input type="text" name="ban_reason" placeholder="<?= meel_te('admin.user_page.reason_placeholder') ?>"
                            class="bg-gray-800 text-white text-xs px-4 py-2 rounded-xl border border-gray-700 focus:border-red-500 outline-none w-2/3">
                    </div>
                    <button type="submit" name="ban_ip"
                        class="w-full bg-red-600 hover:bg-red-700 text-white text-[10px] font-black py-2 rounded-xl transition-all uppercase tracking-widest">
                        <?= meel_te('admin.user_page.ban_submit') ?>
                    </button>
                </form>
                <?php if ($banned_ips->num_rows > 0): ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="text-gray-400 uppercase text-[9px] font-black">
                                <tr>
                                    <th class="py-2"><?= meel_te('admin.user_page.col_ip') ?></th>
                                    <th class="py-2"><?= meel_te('admin.user_page.col_reason') ?></th>
                                    <th class="py-2"><?= meel_te('admin.user_page.col_time') ?></th>
                                    <th class="py-2 text-right"><?= meel_te('admin.user_page.col_action') ?></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-800">
                                <?php while ($ban = $banned_ips->fetch_assoc()): ?>
                                    <tr>
                                        <td class="py-3 font-mono text-red-400 font-bold"><?= htmlspecialchars($ban['ip_address'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="py-3 text-gray-400"><?= htmlspecialchars($ban['reason'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="py-3 text-gray-400"><?= htmlspecialchars($ban['banned_at'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="py-3 text-right">
                                            <form method="POST" class="inline" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.unban_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_te('admin.user_page.unban_confirm_text', ['ip' => $ban['ip_address']])), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.user_page.unban_confirm_button')), ENT_QUOTES, 'UTF-8') ?> })">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <input type="hidden" name="unban_ip" value="<?= htmlspecialchars($ban['ip_address'], ENT_QUOTES) ?>">
                                                <button type="submit" class="text-[9px] border border-green-500/30 text-green-500 px-3 py-1 rounded hover:bg-green-500 hover:text-white transition cursor-pointer"><?= meel_te('admin.user_page.unban') ?></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-center text-xs text-gray-400 py-4"><?= meel_te('admin.user_page.no_bans', ['username' => $_SESSION['username']]) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="../assets/js/admin/shared/modal.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/modal.js') ?>"></script>
    <script src="../assets/js/admin/shared/hover-effects.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/hover-effects.js') ?>"></script>
    <script src="../assets/js/admin/shared/search.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/search.js') ?>"></script>
    <script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
    <script>
    (function() {
        var ONLINE_WINDOW_SEC = 300;
        var MONITOR_TICK_MS = 1000;

        var clock = document.getElementById('live-clock');
        function updateClock() {
            var now = new Date();
            var h = String(now.getHours()).padStart(2, '0');
            var m = String(now.getMinutes()).padStart(2, '0');
            var s = String(now.getSeconds()).padStart(2, '0');
            if (clock) clock.textContent = h + ':' + m + ':' + s;
        }
        updateClock();
        setInterval(updateClock, 1000);

        var tickLast = Date.now();
        function pad2(n) { return String(n).padStart(2, '0'); }
        function fmtTime(ts) {
            var d = new Date(ts * 1000);
            return pad2(d.getHours()) + ':' + pad2(d.getMinutes()) + ':' + pad2(d.getSeconds());
        }
        setInterval(function () {
            var now = Date.now();
            var delta = Math.max(1, Math.round((now - tickLast) / 1000));
            tickLast = now;
            var rows = document.querySelectorAll('#monitor-tbody tr[data-sec-since]');
            rows.forEach(function (row) {
                var sec = parseInt(row.getAttribute('data-sec-since'), 10) + delta;
                row.setAttribute('data-sec-since', sec);
                var online = sec < ONLINE_WINDOW_SEC;
                var cell = row.querySelector('.monitor-status');
                if (cell) {
                    var dot = cell.querySelector('.monitor-dot');
                    var label = cell.querySelector('.monitor-label');
                    if (online) {
                        cell.classList.add('text-green-500');
                        cell.classList.remove('text-gray-600');
                        if (dot) {
                            dot.classList.add('bg-green-500', 'animate-pulse');
                            dot.classList.remove('bg-gray-700');
                        }
                        if (label) label.textContent = 'Online';
                    } else {
                        cell.classList.remove('text-green-500');
                        cell.classList.add('text-gray-600');
                        if (dot) {
                            dot.classList.remove('bg-green-500', 'animate-pulse');
                            dot.classList.add('bg-gray-700');
                        }
                        if (label) label.textContent = 'Offline';
                    }
                }
                var ts = row.querySelector('[data-activity-ts]');
                if (ts && online) ts.textContent = fmtTime(parseInt(ts.getAttribute('data-activity-ts'), 10) + sec);
            });
        }, MONITOR_TICK_MS);
        var tbody = document.getElementById('monitor-tbody');
        if (!tbody) return;
        function pollMonitor() {
            var url = 'partials/live-monitor-manage.php?t=' + Date.now();
            fetch(url, { credentials: 'same-origin', cache: 'no-store' })
                .then(function(r) { return r.ok ? r.text() : ''; })
                .then(function(html) {
                    if (!html) return;
                    var tmp = document.createElement('tbody');
                    tmp.innerHTML = html;
                    var newRows = tmp.querySelectorAll('tr[data-username]');
                    newRows.forEach(function(newRow) {
                        var uname = newRow.getAttribute('data-username');
                        var existing = tbody.querySelector('tr[data-username="' + uname + '"]');
                        if (existing) {
                            existing.replaceWith(newRow);
                        } else {
                            tbody.insertBefore(newRow, tbody.firstChild);
                        }
                    });
                    if (typeof lucide !== 'undefined') lucide.createIcons();
                })
                .catch(function() {});
        }
        setInterval(pollMonitor, 300000);
    })();
    </script>
</body>
</html>
<!-- reference build: MEeL-C5H9NO2 [6f639b8cc129f55c] -->