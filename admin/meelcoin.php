<?php
/**
 * `$conn` di-set oleh `auth/config.php` (di-include di bawah) — sah saat runtime,
 * tapi tak terlihat oleh static analyser karena tidak menelusuri variabel
 * lintas `include`.
 *
 * @var \mysqli $conn
 */
include __DIR__ . '/../auth/config.php';
include __DIR__ . '/../auth/auth.php';
include_once __DIR__ . '/../modules/core/helpers.php';
include_once __DIR__ . '/../modules/core/activity_logger.php';
require_admin($conn);
define('MEEL_ADMIN_CONTEXT', true);
include __DIR__ . '/../controllers/admin/admin_actions.php';
require_once __DIR__ . '/../modules/core/helpers/settings.php';
require_once __DIR__ . '/../modules/core/MeelCoin.php';
$meelcoin_settings = [
    'meelcoin_enabled' => get_site_setting($conn, 'meelcoin_enabled', '1'),
    'meelcoin_upload_cost' => get_site_setting($conn, 'meelcoin_upload_cost', '5'),
    'meelcoin_advanced_cost' => get_site_setting($conn, 'meelcoin_advanced_cost', '10'),
    'meelcoin_transcode_user_cost' => get_site_setting($conn, 'meelcoin_transcode_user_cost', '5'),
    'meelcoin_transcode_member_cost' => get_site_setting($conn, 'meelcoin_transcode_member_cost', '2'),
    'meelcoin_user_max' => get_site_setting($conn, 'meelcoin_user_max', '25'),
    'meelcoin_user_refill' => get_site_setting($conn, 'meelcoin_user_refill', '15'),
    'meelcoin_member_max' => get_site_setting($conn, 'meelcoin_member_max', '50'),
    'meelcoin_member_refill' => get_site_setting($conn, 'meelcoin_member_refill', '25'),
    'meelcoin_refill_hours' => get_site_setting($conn, 'meelcoin_refill_hours', '5'),
];
$msg = $_GET['msg'] ?? null;
$all_users = $conn->query("SELECT id, username, role, meelcoin, meelcoin_held FROM users WHERE role NOT IN ('guest', 'admin') ORDER BY role ASC, username ASC");
$user_list = [];
if ($all_users) {
    while ($u = $all_users->fetch_assoc()) {
        $user_list[] = $u;
    }
}
$user_list_json = json_encode($user_list);
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= meel_te('admin.coin_page.meta_title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('admin', '../assets/css/admin'); ?>
</head>
<body class="min-h-screen">
    <?php
    $is_admin = true;
    $page_title = meel_t('admin.coin_page.title');
    $media_type = 'dashboard';
    $back_url = 'index.php';
    include __DIR__ . '/header-admin.php';
    ?>
    <div style="max-width:640px;margin:0 auto;padding:32px 16px;">

        <div style="display:flex;align-items:center;gap:16px;margin-bottom:32px;">
            <div style="width:48px;height:48px;border-radius:16px;background:rgba(234,179,8,0.15);border:1px solid rgba(234,179,8,0.25);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#eab308" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path><path d="M12 18V6"></path></svg>
            </div>
            <div>
                <h1 style="font-size:22px;font-weight:800;color:var(--admin-text);line-height:1.2;margin:0;"><?= meel_te('admin.coin_page.title') ?></h1>
                <p style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.1em;color:#8b93a1;margin-top:4px;"><?= meel_te('admin.coin_page.subtitle') ?></p>
            </div>
        </div>
        <?php if ($msg): ?>
            <div style="margin-bottom:24px;padding:12px 16px;border-radius:12px;background:rgba(34,197,94,0.1);border:1px solid rgba(34,197,94,0.2);color:#4ade80;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.1em;">
                <?= htmlspecialchars(str_replace('_', ' ', $msg)) ?>
            </div>
        <?php endif; ?>
        <div class="glass" style="border-radius:24px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,0.4);border:1px solid rgba(234,179,8,0.2);">
            <div style="padding:24px;border-bottom:1px solid rgba(234,179,8,0.1);background:rgba(234,179,8,0.05);">
                <div style="display:flex;align-items:center;gap:8px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#eab308" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                    <h3 style="font-size:12px;font-weight:700;color:#eab308;text-transform:uppercase;"><?= meel_te('admin.coin_page.config_title') ?></h3>
                </div>
            </div>
            <div style="padding:24px;">
                <form method="POST" style="display:flex;flex-direction:column;gap:24px;">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:16px;border-radius:16px;background:rgba(255,255,255,0.02);border:1px solid rgba(255,255,255,0.05);">
                        <div>
                            <div style="font-size:12px;font-weight:700;color:var(--admin-text);"><?= meel_te('admin.coin_page.enable_label') ?></div>
                            <div style="font-size:10px;color:#8b93a1;margin-top:4px;"><?= meel_te('admin.coin_page.enable_desc') ?></div>
                        </div>
                        <label class="admin-toggle">
                            <input type="hidden" name="meelcoin_enabled" value="0">
                            <input type="checkbox" name="meelcoin_enabled" value="1" <?= $meelcoin_settings['meelcoin_enabled'] === '1' ? 'checked' : '' ?> onchange="toggleMeelCoinConfig(this.checked)">
                            <div class="admin-toggle-track"></div>
                        </label>
                    </div>
                    <div id="meelcoin-config" style="<?= $meelcoin_settings['meelcoin_enabled'] !== '1' ? 'display:none;opacity:0.3;pointer-events:none;' : '' ?>">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                            <div style="padding:16px;border-radius:16px;background:rgba(255,255,255,0.02);border:1px solid rgba(255,255,255,0.05);">
                                <div class="admin-label" style="margin-bottom:12px;"><?= meel_te('admin.coin_page.upload_cost') ?></div>
                                <div style="display:flex;flex-direction:column;gap:12px;">
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.upload_normal') ?></label>
                                        <input type="number" name="meelcoin_upload_cost" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_upload_cost']) ?>" min="1" class="admin-input">
                                    </div>
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.upload_advanced') ?></label>
                                        <input type="number" name="meelcoin_advanced_cost" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_advanced_cost']) ?>" min="1" class="admin-input">
                                    </div>
                                </div>
                            </div>
                            <div style="padding:16px;border-radius:16px;background:rgba(255,255,255,0.02);border:1px solid rgba(255,255,255,0.05);">
                                <div class="admin-label" style="margin-bottom:12px;"><?= meel_te('admin.coin_page.transcode_cost') ?></div>
                                <div style="display:flex;flex-direction:column;gap:12px;">
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.transcode_user') ?></label>
                                        <input type="number" name="meelcoin_transcode_user_cost" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_transcode_user_cost']) ?>" min="0" class="admin-input">
                                    </div>
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.transcode_member') ?></label>
                                        <input type="number" name="meelcoin_transcode_member_cost" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_transcode_member_cost']) ?>" min="0" class="admin-input">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px;">
                            <div style="padding:16px;border-radius:16px;background:rgba(255,255,255,0.02);border:1px solid rgba(255,255,255,0.05);">
                                <div class="admin-label" style="margin-bottom:12px;"><?= meel_te('admin.coin_page.refill_settings') ?></div>
                                <div style="display:flex;flex-direction:column;gap:12px;">
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.refill_interval') ?></label>
                                        <input type="number" name="meelcoin_refill_hours" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_refill_hours']) ?>" min="1" class="admin-input">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px;">
                            <div style="padding:16px;border-radius:16px;background:rgba(59,130,246,0.05);border:1px solid rgba(59,130,246,0.2);">
                                <div style="font-size:10px;font-weight:700;color:#60a5fa;text-transform:uppercase;letter-spacing:0.1em;margin-bottom:12px;"><?= meel_te('admin.coin_page.user_role') ?></div>
                                <div style="display:flex;flex-direction:column;gap:12px;">
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.max_coins') ?></label>
                                        <input type="number" name="meelcoin_user_max" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_user_max']) ?>" min="1" class="admin-input" style="border-color:rgba(59,130,246,0.3);">
                                    </div>
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.refill_per_cycle') ?></label>
                                        <input type="number" name="meelcoin_user_refill" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_user_refill']) ?>" min="0" class="admin-input" style="border-color:rgba(59,130,246,0.3);">
                                    </div>
                                </div>
                            </div>
                            <div style="padding:16px;border-radius:16px;background:rgba(168,85,247,0.05);border:1px solid rgba(168,85,247,0.2);">
                                <div style="font-size:10px;font-weight:700;color:#c084fc;text-transform:uppercase;letter-spacing:0.1em;margin-bottom:12px;"><?= meel_te('admin.coin_page.member_role') ?></div>
                                <div style="display:flex;flex-direction:column;gap:12px;">
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.max_coins') ?></label>
                                        <input type="number" name="meelcoin_member_max" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_member_max']) ?>" min="1" class="admin-input" style="border-color:rgba(168,85,247,0.3);">
                                    </div>
                                    <div class="admin-field">
                                        <label class="admin-label"><?= meel_te('admin.coin_page.refill_per_cycle') ?></label>
                                        <input type="number" name="meelcoin_member_refill" value="<?= htmlspecialchars($meelcoin_settings['meelcoin_member_refill']) ?>" min="0" class="admin-input" style="border-color:rgba(168,85,247,0.3);">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <button type="submit" name="save_meelcoin_settings" class="admin-btn admin-btn-primary admin-btn-block">
                        <?= meel_te('admin.coin_page.save') ?>
                    </button>
                </form>
                <div id="manual-coin" style="margin-top:24px;padding:16px;border-radius:16px;background:rgba(255,255,255,0.02);border:1px solid rgba(255,255,255,0.05);<?= $meelcoin_settings['meelcoin_enabled'] !== '1' ? 'display:none;opacity:0.3;pointer-events:none;' : '' ?>">
                    <div class="admin-label" style="margin-bottom:12px;"><?= meel_te('admin.coin_page.manual_adjust') ?></div>
                    <form method="POST" style="display:flex;flex-direction:column;gap:8px;">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <div style="display:flex;gap:8px;">
                            <select name="target_user_id" required class="admin-select" style="width:25%;" id="coin-user-select">
                                <option value=""><?= meel_te('admin.coin_page.select_user') ?></option>
                                <?php foreach ($user_list as $u): ?>
                                    <option value="<?= $u['id'] ?>">
                                        #<?= $u['id'] ?> — <?= htmlspecialchars($u['username']) ?> (<?= ucfirst($u['role']) ?>) — <?= $u['meelcoin'] ?> coin (ditahan <?= (int)($u['meelcoin_held'] ?? 0) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="coin_action" class="admin-select" style="width:15%;">
                                <option value="add"><?= meel_te('admin.coin_page.add') ?></option>
                                <option value="remove"><?= meel_te('admin.coin_page.remove') ?></option>
                            </select>
                            <input type="number" name="coin_amount" placeholder="<?= meel_te('admin.coin_page.amount_placeholder') ?>" min="1" required class="admin-input" style="width:15%;">
                            <input type="text" name="coin_reason" maxlength="50" placeholder="<?= meel_te('admin.coin_page.reason_placeholder') ?>" class="admin-input" style="width:30%;">
                            <button type="submit" name="adjust_meelcoin_user" class="admin-btn admin-btn-primary admin-btn-sm" style="width:15%;">
                                <?= meel_te('admin.coin_page.apply') ?>
                            </button>
                        </div>
                    </form>
                    <div id="target-user-info" style="margin-top:10px;padding:10px 14px;border-radius:10px;background:rgba(234,179,8,0.08);border:1px solid rgba(234,179,8,0.15);font-size:11px;color:#fbbf24;display:none;"></div>
                </div>
            </div>
        </div>
    </div>
    <script src="../assets/js/admin/shared/modal.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/modal.js') ?>"></script>
    <script src="../assets/js/admin/shared/hover-effects.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/hover-effects.js') ?>"></script>
    <script>if (typeof lucide !== 'undefined') lucide.createIcons();</script>
    <script>
    var __userList = <?= $user_list_json ?>;
    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    function toggleMeelCoinConfig(enabled) {
        var cfg = document.getElementById('meelcoin-config');
        var manual = document.getElementById('manual-coin');
        if (!cfg) return;
        if (enabled) {
            cfg.style.display = '';
            cfg.style.opacity = '1';
            cfg.style.pointerEvents = '';
            manual.style.display = '';
            manual.style.opacity = '1';
            manual.style.pointerEvents = '';
        } else {
            cfg.style.display = 'none';
            cfg.style.opacity = '0.3';
            cfg.style.pointerEvents = 'none';
            manual.style.display = 'none';
            manual.style.opacity = '0.3';
            manual.style.pointerEvents = 'none';
        }
    }
    document.getElementById('coin-user-select').addEventListener('change', function() {
        var info = document.getElementById('target-user-info');
        var val = parseInt(this.value);
        if (!val) { info.style.display = 'none'; return; }
        var u = __userList.find(function(x){ return x.id === val; });
        if (!u) { info.style.display = 'none'; return; }
        info.innerHTML = '<strong>' + escapeHtml(u.username) + '</strong> — ID: #' + parseInt(u.id) + ' — Role: ' + escapeHtml(u.role.charAt(0).toUpperCase() + u.role.slice(1)) + ' — Coin total: <strong>' + parseInt(u.meelcoin) + '</strong>' + (parseInt(u.meelcoin_held || 0) > 0 ? ' — <?= meel_te('admin.coin_page.js_held') ?> <strong>' + parseInt(u.meelcoin_held) + '</strong> — <?= meel_te('admin.coin_page.js_available') ?> <strong>' + Math.max(0, parseInt(u.meelcoin) - parseInt(u.meelcoin_held)) + '</strong>' : '');
        info.style.display = '';
    });
    </script>
</body>
</html>
<!-- reference build: MEeL-C2H5NO2 [2c43376e90241a0d] -->