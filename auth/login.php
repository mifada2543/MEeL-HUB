<?php
/* reference build: MEeL-C3H7NO2S [e42192fd0e2a6760] */
require_once __DIR__ . '/../modules/core/helpers/i18n.php';
require_once __DIR__ . '/auth_helpers.php';
auth_boot_session();
require_once __DIR__ . '/config.php';
$back_url = auth_back_url(['auth/login', 'auth/register', 'auth/mfa-verify', 'auth/mfa-setup']);
$error_msg = "";
$max_login_attempts = 5;
$lockout_time = 300;
$is_locked = false;
$remaining = 0;
$is_loopback = auth_is_loopback();
if (isset($_SESSION['login_locked_until'])) {
    if (time() >= $_SESSION['login_locked_until']) {
        unset($_SESSION['login_locked_until']);
        $_SESSION['login_fail_count'] = 0;
    }
}
$ip_address = auth_get_ip();
$ip_lock = $is_loopback ? ['locked' => false, 'remaining' => 0] : auth_ip_lockout_status($conn, $ip_address);
$ip_locked = $ip_lock['locked'];
$ip_remaining = $ip_lock['remaining'];
if (!$is_loopback && ($ip_locked || (isset($_SESSION['login_locked_until']) && time() < $_SESSION['login_locked_until']))) {
    $is_locked = true;
    $remaining = max($ip_remaining, ($_SESSION['login_locked_until'] ?? 0) - time());
}
function record_failed_attempt(\mysqli $conn, string $ip_address, int $max_login_attempts, int $lockout_time): void
{
    if (auth_is_loopback()) {
        return;
    }
    $_SESSION['login_fail_count'] = ($_SESSION['login_fail_count'] ?? 0) + 1;
    if ($_SESSION['login_fail_count'] >= $max_login_attempts) {
        $_SESSION['login_locked_until'] = time() + $lockout_time;
        $_SESSION['login_fail_count'] = 0;
    }
    auth_record_failed_attempt($conn, $ip_address, $max_login_attempts, $lockout_time);
}
if (isset($_POST['login']) && !$is_locked) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error_msg = meel_t('auth.error.session_expired');
    } else {
        $user_input = trim($_POST['username'] ?? '');
        $pass_input = $_POST['password'] ?? '';
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
        if ($stmt) {
            $stmt->bind_param("s", $user_input);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                $login_failed = false;
                if ($u = $result->fetch_assoc()) {
                    if (password_verify($pass_input, $u['PASSWORD'] ?? $u['password'])) {
                        if ($u['is_active'] == 0 || $u['is_active'] == 2) {
                            unset($_SESSION['login_fail_count'], $_SESSION['login_locked_until']);
                            $login_failed = true;
                        } else {
                            unset($_SESSION['login_fail_count']);
                            unset($_SESSION['login_locked_until']);
                            $stmt_del = $conn->prepare("DELETE FROM login_attempts WHERE ip_address = ?");
                            $stmt_del->bind_param("s", $ip_address);
                            $stmt_del->execute();
                            $stmt_del->close();
                            $now = meel_now();
                            if (!empty($u['mfa_secret']) && $u['mfa_enabled'] == 1) {
                                $_SESSION['mfa_temp_uid'] = (int)$u['id'];
                                $_SESSION['mfa_temp_username'] = $u['username'];
                                $_SESSION['mfa_temp_role'] = $u['role'];
                                log_activity($conn, $u['id'], 'login_password_ok');
                                $upd = $conn->prepare("UPDATE users SET last_activity = ? WHERE id = ?");
                                $upd->bind_param("si", $now, $u['id']);
                                $upd->execute();
                                $upd->close();
                                header("Location: mfa-verify");
                                exit;
                            }
                            session_regenerate_id(true);
                            $current_sid = session_id();
                            $_SESSION['user_id'] = $u['id'];
                            $_SESSION['username'] = $u['username'];
                            $_SESSION['role'] = $u['role'];
                            log_activity($conn, $u['id'], 'login');
                            $upd = $conn->prepare("UPDATE users SET last_session_id = ?, last_activity = ? WHERE id = ?");
                            $session_saved = false;
                            if ($upd) {
                                $upd->bind_param("ssi", $current_sid, $now, $u['id']);
                                $session_saved = $upd->execute();
                                $upd->close();
                            }
                            if ($session_saved) {
                                header("Location: ../");
                                exit;
                            }
                            unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role']);
                            $error_msg = meel_t('auth.error.generic');
                        }
                    } else {
                        $login_failed = true;
                    }
                } else {
                    password_verify($pass_input, '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
                    $login_failed = true;
                }
                if ($login_failed) {
                    $error_msg = meel_t('auth.error.invalid_credentials');
                    record_failed_attempt($conn, $ip_address, $max_login_attempts, $lockout_time);
                }
            } else {
                $error_msg = meel_t('auth.error.generic');
            }
        } else {
            $error_msg = meel_t('auth.error.generic');
        }
    }
}
if (!$is_loopback && !$is_locked && isset($_SESSION['login_locked_until']) && time() < $_SESSION['login_locked_until']) {
    $is_locked = true;
    $remaining = $_SESSION['login_locked_until'] - time();
}
if (!$is_loopback && !$is_locked) {
    $recheck = auth_recheck_lockout($conn, $ip_address);
    if ($recheck['locked']) {
        $is_locked = true;
        $remaining = $recheck['remaining'];
    }
}
$auth_title = meel_t('auth.login.title');
$auth_description = meel_t('common.meta.hub_desc');
$auth_og_title = $auth_title;
$auth_og_desc = meel_t('auth.login.og_desc');
include __DIR__ . '/partials/auth_head.php';
?>
<main class="w-full max-w-sm" aria-labelledby="login-title">
    <div class="text-center mb-8">
        <div class="inline-flex p-4 bg-blue-600/10 rounded-3xl text-blue-500 mb-4 shadow-lg shadow-blue-900/10"><i data-lucide="log-in" class="w-10 h-10"></i></div>
        <h2 id="login-title" class="text-3xl font-black text-white tracking-tighter"><?= meel_te('common.action.login') ?></h2>
        <p class="text-sm text-gray-300 mt-1"><?= meel_te('auth.login.subtitle') ?> <span class="text-blue-500 font-bold">MEeL</span></p>
    </div>
    <?php if ($error_msg): ?>
        <div class="mb-6 p-4 rounded-2xl text-sm flex items-center gap-3 bg-red-500/10 text-red-400 border border-red-500/20 animate-shake"><i data-lucide="alert-circle" class="w-5 h-5"></i><?= $error_msg ?></div>
    <?php endif; ?>
    <form method="post" class="glass-effect p-8 rounded-[2rem] shadow-2xl space-y-6">
        <?php if ($is_locked): ?>
            <?php
            $countdown_seconds = $remaining;
            $countdown_color = 'text-blue-500';
            $countdown_extra = '';
            include __DIR__ . '/partials/auth_countdown.php';
            ?>
        <?php else: ?>
            <?php if (isset($_SESSION['csrf_token'])): ?>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <?php endif; ?>
            <div class="space-y-2">
                <label for="username" class="text-[10px] font-bold text-gray-300 uppercase ml-1 tracking-widest"><?= meel_te('auth.field.username') ?></label>
                <div class="relative">
                    <i data-lucide="user" class="absolute left-4 top-3.5 w-5 h-5 text-gray-300"></i>
                    <input id="username" name="username" placeholder="<?= meel_te('auth.field.username') ?>" required title="<?= meel_te('auth.field.username_title') ?>" class="w-full bg-[#0b0e14] border border-gray-800 rounded-2xl py-3.5 pl-12 pr-4 text-sm focus:outline-none focus:border-blue-600 focus:ring-1 focus:ring-blue-600 text-white transition-all">
                </div>
            </div>
            <div class="space-y-2">
                <label for="password" class="text-[10px] font-bold text-gray-300 uppercase ml-1 tracking-widest"><?= meel_te('auth.field.password') ?></label>
                <div class="relative">
                    <i data-lucide="lock" class="absolute left-4 top-3.5 w-5 h-5 text-gray-300"></i>
                    <input type="password" id="password" name="password" placeholder="••••••••" required title="<?= meel_te('auth.field.password_title') ?>" class="w-full bg-[#0b0e14] border border-gray-800 rounded-2xl py-3.5 pl-12 pr-14 text-sm focus:outline-none focus:border-blue-600 focus:ring-1 focus:ring-blue-600 text-white transition-all">
                    <button type="button" id="togglePassword" class="absolute right-2 top-1/2 -translate-y-1/2 w-8 h-8 flex items-center justify-center rounded-full text-gray-300 hover:text-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-600 transition-colors" aria-label="<?= meel_te('auth.field.toggle_password') ?>" aria-pressed="false">
                        <i data-lucide="eye" id="iconEye" class="w-5 h-5 hidden"></i>
                        <i data-lucide="eye-off" id="iconEyeOff" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>
            <button name="login" title="<?= meel_te('auth.login.button_title') ?>" class="w-full bg-blue-600 hover:bg-blue-500 text-white font-bold py-4 rounded-2xl transition-all flex items-center justify-center gap-2 group shadow-lg shadow-blue-900/20">
                <?= meel_te('auth.login.button') ?>
                <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-1 transition-transform"></i>
            </button>
        <?php endif; ?>
        <div class="flex items-center justify-between px-1">
            <a href="register" class="text-xs text-gray-300 hover:text-white transition" title="<?= meel_te('auth.login.register_title') ?>">
                <?= meel_te('auth.login.no_account') ?>
            </a>
            <a href="<?= htmlspecialchars($back_url) ?>" class="text-xs text-blue-500 font-bold hover:underline" title="<?= meel_te('common.action.back') ?>">
                <?= meel_te('common.action.cancel') ?>
            </a>
        </div>
    </form>
    <?php include __DIR__ . '/partials/auth_footer.php'; ?>
