<?php
if (!defined('MEEL_ADMIN_CONTEXT')) {
    header('Location: ' . meel_base_url_path() . '/err?code=denied', true, 302);
    exit;
}
if (!is_admin($conn)) {
    header('Location: ' . meel_base_url_path() . '/err?code=denied', true, 302);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    header("Location: .?msg=CSRF_Token_Invalid");
    exit();
}
if (!function_exists('meel_dispatch_video_repair_worker')) {
    function meel_dispatch_video_repair_worker(int $jobId): bool
    {
        if ($jobId < 1 || !function_exists('shell_exec')) {
            return false;
        }
        $root = dirname(__DIR__, 2);
        $worker = $root . '/scripts/video_repair_worker.php';
        if (!is_file($worker)) {
            return false;
        }
        $php = (string)(getenv('MEEL_PHP_PATH') ?: '');
        if ($php === '') {
            $php = PHP_SAPI === 'cli' ? PHP_BINARY : '/usr/bin/php';
        }
        if (!is_executable($php)) {
            $php = '/usr/bin/php';
        }
        if (!is_executable($php)) {
            return false;
        }
        $logDir = $root . '/temp/video_repair';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $command = 'nohup ' . escapeshellarg($php)
            . ' ' . escapeshellarg($worker)
            . ' ' . (string)$jobId
            . ' >> ' . escapeshellarg($logDir . '/dispatch.log')
            . ' 2>&1 < /dev/null &';
        @shell_exec($command);
        return true;
    }
}

if (!function_exists('meel_admin_video_column_exists')) {
    function meel_admin_video_column_exists(mysqli $conn, string $column): bool
    {
        static $cache = [];
        if (array_key_exists($column, $cache)) {
            return $cache[$column];
        }
        $stmt = $conn->prepare(
            'SELECT 1 FROM information_schema.COLUMNS '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'video\' AND COLUMN_NAME = ? LIMIT 1'
        );
        if (!$stmt) {
            $cache[$column] = false;
            return false;
        }
        $stmt->bind_param('s', $column);
        $stmt->execute();
        $result = $stmt->get_result();
        $cache[$column] = $result && $result->num_rows > 0;
        $stmt->close();
        return $cache[$column];
    }
}
require_once __DIR__ . '/../../modules/auth/helpers/user.php';
require_once __DIR__ . '/../../modules/core/activity_logger.php';
if (isset($_POST['ban_ip'])) {
    $ip = trim((string)($_POST['ip_target'] ?? ''));
    if (!meel_ban_target_allowed($ip)) {
        header("Location: user-management.php?msg=IP_Target_Invalid");
        exit();
    }
    $reason = trim((string)($_POST['ban_reason'] ?? ''));
    $reason = $reason === '' ? 'Manual Ban by Admin' : mb_substr($reason, 0, 200);

    $stmt = $conn->prepare("INSERT IGNORE INTO ip_ban (ip_address, reason) VALUES (?, ?)");
    $stmt->bind_param("ss", $ip, $reason);
    $stmt->execute();
    log_activity($conn, (int)$_SESSION['user_id'], 'ban_ip', 'ip', 0);
    header("Location: user-management.php?msg=IP_Banned");
    exit();
}
if (isset($_POST['unban_ip'])) {
    $stmt = $conn->prepare("DELETE FROM ip_ban WHERE ip_address = ?");
    $stmt->bind_param("s", $_POST['unban_ip']);
    $stmt->execute();
    log_activity($conn, (int)$_SESSION['user_id'], 'unban_ip', 'ip', 0);
    header("Location: user-management.php?msg=IP_Unbanned#unban");
    exit();
}
if (isset($_POST['clear_all_guests'])) {
    $deleted = purge_inactive_guests($conn, MEEL_GUEST_OFFLINE_SECONDS);
    if ($deleted !== null) {
        log_activity($conn, (int)$_SESSION['user_id'], 'clear_guests', 'user', 0);
        header("Location: user-management.php?msg=Guests_Cleared&n=" . (int)$deleted . "#monitor");
    } else {
        header("Location: user-management.php?msg=Error_Cleaning");
    }
    exit();
}
if (isset($_POST['clean_stuck_queues'])) {
    require_once __DIR__ . '/../../modules/core/System.php';
    $sys = new System($conn);
    $cleaned = $sys->cleanStuckQueues();
    $url = "index.php?msg=Queues_Cleaned_{$cleaned}#queues";
    if (!headers_sent()) {
        header("Location: " . $url);
    } else {
        echo "<script>window.location.href='$url';</script>";
    }
    exit();
}
if (isset($_POST['force_stop_queue'])) {
    require_once __DIR__ . '/../../modules/core/System.php';
    $sys = new System($conn);
    $sys->forceStopQueue((int)$_POST['queue_id'], $_POST['task_type']);
    $url = "index.php?msg=Queue_Force_Stopped#queues";
    if (!headers_sent()) {
        header("Location: " . $url);
    } else {
        echo "<script>window.location.href='$url';</script>";
    }
    exit();
}
if (isset($_POST['approve_id'])) {
    $stmt = $conn->prepare("UPDATE users SET is_active = 1 WHERE id = ?");
    $stmt->bind_param("i", $_POST['approve_id']);
    $stmt->execute();
    log_activity($conn, (int)$_SESSION['user_id'], 'approve_user', 'user', (int)$_POST['approve_id']);
    require_once __DIR__ . '/../../modules/core/MeelCoin.php';
    MeelCoin::initialize($conn, (int)$_POST['approve_id'], 'user');
    if (function_exists('invalidate_user_role_cache')) {
        invalidate_user_role_cache();
    }
    header("Location: user-management.php?msg=Approved");
    exit();
}
if (isset($_POST['reject_id'])) {
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND is_active = 2");
    $stmt->bind_param("i", $_POST['reject_id']);
    $stmt->execute();
    log_activity($conn, (int)$_SESSION['user_id'], 'reject_user', 'user', (int)$_POST['reject_id']);
    header("Location: user-management.php?msg=Rejected");
    exit();
}
if (isset($_POST['delete_user_id'])) {
    $id = (int)$_POST['delete_user_id'];
    if ($id === (int)($_SESSION['user_id'] ?? 0)) {
        header("Location: user-management.php?msg=Cannot_Delete_Self");
        exit();
    }
    if (get_user_role($conn, $id) === 'admin') {
        header("Location: user-management.php?msg=Cannot_Delete_Admin");
        exit();
    }
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    log_activity($conn, (int)$_SESSION['user_id'], 'delete_user', 'user', $id);
    header("Location: user-management.php?msg=User_Deleted");
    exit();
}
function meel_admin_remove_dir(string $dir, int &$counter, int &$failed): void
{
    if (!is_dir($dir)) return;
    $items = @scandir($dir);
    if ($items === false) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = rtrim($dir, '/') . '/' . $item;
        if (is_dir($path)) {
            meel_admin_remove_dir($path, $counter, $failed);
        } elseif (is_file($path) || is_link($path)) {
            if (@unlink($path)) {
                $counter++;
            } else {
                $failed++;
                error_log("[MEeL] Orphan cleaner: gagal hapus file: {$path}");
            }
        }
    }
    $remaining = @scandir($dir);
    if ($remaining !== false && count($remaining) <= 2) {
        if (!@rmdir($dir)) {
            error_log("[MEeL] Orphan cleaner: gagal hapus direktori kosong: {$dir}");
        }
    }
}
function meel_admin_clean_empty_parents(string $path, array $stop_dirs): void
{
    $parent = dirname($path);
    foreach ($stop_dirs as $stop) {
        if ($parent === rtrim($stop, '/') || $parent === $stop) return;
    }
    if (!is_dir($parent)) return;
    $items = @scandir($parent);
    if ($items !== false && count($items) <= 2) {
        @rmdir($parent);
        meel_admin_clean_empty_parents($parent, $stop_dirs);
    }
}
if (isset($_POST['clean_orphans'])) {
    $files = json_decode($_POST['files_to_delete'], true);
    $valid_dirs = [
        meel_media_base_path('video') . '/',
        meel_media_base_path('music') . '/',
        meel_media_base_path('books') . '/',
        dirname(__DIR__, 2) . '/temp/uploads/',
    ];
    $deleted_count = 0;
    $failed_count = 0;
    $skipped_count = 0;
    $deleted_dirs = [];
    $live_thumbs = [];
    $live_files = [];
    $live_folders = [];
    $q = $conn->query('SELECT filename, thumbnail FROM video');
    while ($r = $q->fetch_assoc()) {
        if (!empty($r['thumbnail'])) $live_thumbs[$r['thumbnail']] = true;
        $f = basename(dirname((string) $r['filename']));
        if ($f !== '.' && $f !== '') $live_folders[$f] = true;
    }
    $q = $conn->query('SELECT filename, thumbnail FROM music');
    while ($r = $q->fetch_assoc()) {
        if (!empty($r['thumbnail'])) $live_thumbs[$r['thumbnail']] = true;
        if (!empty($r['filename'])) $live_files[basename($r['filename'])] = true;
    }
    $q = $conn->query('SELECT path_folder, thumbnail FROM books');
    while ($r = $q->fetch_assoc()) {
        if (!empty($r['thumbnail'])) $live_thumbs[$r['thumbnail']] = true;
        if (!empty($r['path_folder'])) $live_folders[$r['path_folder']] = true;
    }
    error_log("[MEeL] Orphan cleaner: mulai, " . count((array)$files) . " file diproses, valid_dirs: " . implode(', ', $valid_dirs));
    foreach ((array)$files as $f) {
        $real = realpath($f);
        if ($real === false) {
            $skipped_count++;
            error_log("[MEeL] Orphan cleaner: realpath=false, skip: {$f}");
            continue;
        }
        $valid = false;
        foreach ($valid_dirs as $dir) {
            if (strpos($real, $dir) === 0) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            $skipped_count++;
            error_log("[MEeL] Orphan cleaner: path tidak valid, skip: {$real}");
            continue;
        }
        $lbase = basename($real);
        $ldir = dirname($real);
        if (
            preg_match('/_sm\.[^.]+$/', $lbase)
            || isset($live_thumbs[$lbase])
            || isset($live_files[$lbase])
        ) {
            $skipped_count++;
            error_log("[MEeL] Orphan cleaner: masih terpakai, skip: {$real}");
            continue;
        }
        if (strpos($ldir, '/thumbnail/') === false) {
            foreach (explode('/', $ldir) as $seg) {
                if ($seg !== '' && isset($live_folders[$seg])) {
                    $skipped_count++;
                    error_log("[MEeL] Orphan cleaner: folder masih terpakai, skip: {$real}");
                    continue 2;
                }
            }
        }
        if (is_dir($real)) {
            meel_admin_remove_dir($real, $deleted_count, $failed_count);
            $deleted_dirs[] = $real;
        } elseif (file_exists($real)) {
            if (@unlink($real)) {
                $deleted_count++;
                error_log("[MEeL] Orphan cleaner: berhasil hapus: {$real}");
            } else {
                $failed_count++;
                error_log("[MEeL] Orphan cleaner: gagal hapus: {$real} (perms=" . substr(sprintf('%o', fileperms($real)), -4) . ")");
            }
        }
    }
    foreach ($deleted_dirs as $d) {
        meel_admin_clean_empty_parents($d, $valid_dirs);
    }
    @unlink(dirname(__DIR__, 2) . '/temp/cache/admin_orphans.json');
    error_log("[MEeL] Orphan cleaner: selesai, deleted={$deleted_count}, failed={$failed_count}, skipped={$skipped_count}");
    header("Location: .?status=cleaned&deleted={$deleted_count}&failed={$failed_count}#system_check");
    exit();
}
if (isset($_POST['recheck_orphans'])) {
    @unlink(dirname(__DIR__, 2) . '/temp/cache/admin_orphans.json');
    header("Location: .?msg=Orphan_Rechecked#system_check");
    exit();
}
if (isset($_POST['kick_user'])) {
    $kicked_at = meel_now_ago(600);
    $stmt = $conn->prepare("UPDATE users SET
        last_session_id = 'KICKED',
        last_page       = 'KICKED BY ADMIN',
        last_activity   = ?
        WHERE username = ?");
    $stmt->bind_param("ss", $kicked_at, $_POST['kick_user']);
    $stmt->execute();
    log_activity($conn, (int)$_SESSION['user_id'], 'kick_user', 'user', 0);
    header("Location: user-management.php?msg=Kicked#monitor");
    exit();
}
if (isset($_POST['save_meelcoin_settings'])) {
    require_once __DIR__ . '/../../modules/core/helpers/settings.php';
    require_once __DIR__ . '/../../modules/core/MeelCoin.php';
    $fields = [
        'meelcoin_enabled' => '0',
        'meelcoin_upload_cost' => '5',
        'meelcoin_advanced_cost' => '10',
        'meelcoin_transcode_user_cost' => '5',
        'meelcoin_transcode_member_cost' => '2',
        'meelcoin_user_max' => '25',
        'meelcoin_user_refill' => '15',
        'meelcoin_member_max' => '50',
        'meelcoin_member_refill' => '25',
        'meelcoin_refill_hours' => '5',
    ];
    foreach ($fields as $key => $default) {
        $value = $_POST[$key] ?? $default;
        if (in_array($key, ['meelcoin_upload_cost', 'meelcoin_advanced_cost'], true)) {
            $value = max(1, (int)$value);
        } elseif ($key === 'meelcoin_refill_hours') {
            $value = max(1, (int)$value);
        } elseif (in_array($key, ['meelcoin_transcode_user_cost', 'meelcoin_transcode_member_cost', 'meelcoin_user_max', 'meelcoin_user_refill', 'meelcoin_member_max', 'meelcoin_member_refill'], true)) {
            $value = max(0, (int)$value);
        }
        set_site_setting($conn, $key, (string)$value);
    }
    MeelCoin::clearCache();
    log_activity($conn, (int)$_SESSION['user_id'], 'update_meelcoin_settings', 'settings', 0);
    header("Location: meelcoin.php?msg=MeelCoin_Updated");
    exit();
}
if (isset($_POST['adjust_meelcoin_user'])) {
    require_once __DIR__ . '/../../modules/core/MeelCoin.php';
    require_once __DIR__ . '/../../modules/core/Notification.php';
    $target_id = (int)($_POST['target_user_id'] ?? 0);
    $amount = (int)($_POST['coin_amount'] ?? 0);
    $action = $_POST['coin_action'] ?? 'add';
    $reason = !empty($_POST['coin_reason']) ? substr(trim($_POST['coin_reason']), 0, 50) : 'admin_adjust';
    if ($target_id > 0 && $amount > 0) {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                "SELECT meelcoin, meelcoin_held, role, username
                 FROM users WHERE id = ? FOR UPDATE"
            );
            $stmt->bind_param("i", $target_id);
            $stmt->execute();
            $target_row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$target_row) {
                throw new RuntimeException('User tidak ditemukan.');
            }
            $current = (int)$target_row['meelcoin'];
            $held = (int)$target_row['meelcoin_held'];
            $target_role = $target_row['role'] ?? 'user';
            $target_username = $target_row['username'] ?? 'unknown';
            $coin_max = MeelCoin::getMax($conn, $target_role);

            if ($action === 'add') {
                $new = min($current + $amount, $coin_max);
                $actual = max(0, $new - $current);
            } else {
                // Coin yang sedang ditahan upload belum boleh dianggap tersedia.
                $new = max($held, $current - $amount);
                $actual = max(0, $current - $new);
            }
            if ($actual <= 0 && $action === 'add') {
                $conn->rollback();
                header("Location: meelcoin.php?msg=Balance_at_max#manual-coin");
                exit();
            }
            if ($actual <= 0 && $action === 'remove') {
                $conn->rollback();
                header("Location: meelcoin.php?msg=Balance_held#manual-coin");
                exit();
            }
            $resetRefill = $action === 'remove' && $current >= $coin_max && $new < $coin_max ? 1 : 0;
            $stmt = $conn->prepare(
                "UPDATE users
                    SET meelcoin = ?,
                        meelcoin_last_refill = IF(?, NOW(), meelcoin_last_refill)
                  WHERE id = ?"
            );
            $stmt->bind_param("iii", $new, $resetRefill, $target_id);
            $stmt->execute();
            if ($stmt->affected_rows < 1) {
                $stmt->close();
                throw new RuntimeException('Update gagal.');
            }
            $stmt->close();

            MeelCoin::log($conn, $target_id, $action === 'add' ? $actual : -$actual, $new, $reason);
            $conn->commit();
        } catch (\Throwable $e) {
            $conn->rollback();
            error_log('[MEeL] Admin coin adjust error: ' . $e->getMessage());
            header("Location: meelcoin.php?msg=Adjust_Error#manual-coin");
            exit();
        }

        MeelCoin::clearCache();
        $admin_id = (int)($_SESSION['user_id'] ?? 0);
        $action_label = $action === 'add' ? 'tambah' : 'kurang';
        log_activity($conn, $admin_id, $action_label . '-' . $actual . 'coin-' . $target_username, 'user', $target_id);
        $action_lbl = $action === 'add' ? 'menambahkan' : 'mengurangi';
        $coin_msg = 'Admin telah ' . $action_lbl . ' ' . $actual . ' MEeLCoin dari akun Anda.';
        if ($action === 'add' && $actual < $amount) {
            $coin_msg .= ' (Dibatasi max ' . $coin_max . ' coin)';
        }
        $coin_msg .= ' Alasan: ' . $reason;
        Notification::create(
            $conn,
            $target_id,
            'meelcoin',
            'Penyesuaian MEeLCoin',
            $coin_msg,
            null,
            null,
            $admin_id
        );
    }
    header("Location: meelcoin.php?msg=Coin_Adjusted#manual-coin");
    exit();
}

if (isset($_POST['reset_mfa']) && isset($_POST['user_id'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        header("Location: " . meel_base_url_path() . "/admin/mfa-reset?msg=csrf_invalid");
        exit;
    }
    $target_id = (int)$_POST['user_id'];
    $check = $conn->prepare("SELECT id, username, role FROM users WHERE id = ?");
    $check->bind_param("i", $target_id);
    $check->execute();
    $target = $check->get_result()->fetch_assoc();
    $check->close();
    if (!$target) {
        header("Location: " . meel_base_url_path() . "/admin/mfa-reset?msg=user_not_found");
        exit;
    }
    if ($target['role'] === 'admin') {
        header("Location: " . meel_base_url_path() . "/admin/mfa-reset?msg=cannot_reset_admin");
        exit;
    }
    $stmt = $conn->prepare("UPDATE users SET mfa_enabled = 0, mfa_secret = NULL, mfa_backup_codes = NULL WHERE id = ?");
    $stmt->bind_param("i", $target_id);
    if ($stmt->execute()) {
        log_activity($conn, (int)$_SESSION['user_id'], 'reset_mfa', 'user', $target_id);
        header("Location: " . meel_base_url_path() . "/admin/mfa-reset?msg=reset_ok&user=" . urlencode($target['username']));
    } else {
        header("Location: " . meel_base_url_path() . "/admin/mfa-reset?msg=reset_failed");
    }
    $stmt->close();
    exit;
}
if (isset($_POST['toggle_module'])) {
    require_once __DIR__ . '/../../modules/core/helpers/settings.php';
    require_once __DIR__ . '/../../modules/core/Modules.php';
    $known = ['arcade' => 'modules_arcade'];
    $module_key = (string)($_POST['module_key'] ?? '');
    if (!isset($known[$module_key])) {
        header("Location: " . meel_base_url_path() . "/admin/modules?msg=Module_Tidak_Dikenal");
        exit();
    }
    $value = ($_POST['module_enabled'] ?? '0') === '1' ? '1' : '0';
    set_site_setting($conn, $known[$module_key], $value);
    log_activity($conn, (int)$_SESSION['user_id'], 'toggle_module_' . $module_key . '_' . $value, 'settings', 0);
    header("Location: " . meel_base_url_path() . "/admin/modules?msg=Module_Updated");
    exit();
}

if (isset($_POST['repair_video_encode'])) {
    $video_id = (int)($_POST['video_id'] ?? 0);
    $return = meel_base_url_path() . '/admin/verify-video?id=' . $video_id;
    $adminIndex = meel_base_url_path() . '/admin';
    if ($video_id <= 0) {
        header('Location: ' . $return . '&msg=invalid');
        exit();
    }
    require_once __DIR__ . '/../../modules/transcoder/VideoRepairService.php';
    $engine = (string)($_POST['engine_requested'] ?? 'gpu');
    if (!in_array($engine, ['gpu', 'vaapi', 'cpu', 'auto'], true)) {
        $engine = 'gpu';
    }
    $source_upload = '';
    $file = $_FILES['source_upload_file'] ?? null;
    if (is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            header('Location: ' . $return . '&msg=upload_error');
            exit();
        }
        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm', 'mkv'], true)) {
            header('Location: ' . $return . '&msg=bad_source');
            exit();
        }
        $upload_dir = dirname(__DIR__, 2) . '/temp/video_repair_uploads/';
        if (!is_dir($upload_dir)) {
            @mkdir($upload_dir, 0777, true);
        }
        $safe_base = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo((string)$file['name'], PATHINFO_FILENAME));
        $target = $upload_dir . time() . '_' . bin2hex(random_bytes(4)) . '_' . ($safe_base ?: 'source') . '.' . $ext;
        if (!is_uploaded_file((string)$file['tmp_name']) || !@move_uploaded_file((string)$file['tmp_name'], $target)) {
            header('Location: ' . $return . '&msg=upload_error');
            exit();
        }
        $source_upload = $target;
    }
    $resultOk = false;
    try {
        $service = new VideoRepairService($conn);
        $result = $service->schedule([
            'video_id' => $video_id,
            'created_by' => (int)($_SESSION['user_id'] ?? 0),
            'user_id' => (int)($_SESSION['user_id'] ?? 0),
            'engine_requested' => $engine,
            'engine' => $engine,
            'source_upload' => $source_upload,
            'original_file' => $source_upload,
        ]);
        $resultOk = !is_array($result)
            || (($result['ok'] ?? true) !== false && !isset($result['error']));
        $msg = $resultOk ? 'queued' : 'schedule_error';
        $jobId = 0;
        if (is_array($result)) {
            $jobId = (int)($result['job_id'] ?? $result['id'] ?? 0);
        } elseif (is_int($result) || (is_string($result) && ctype_digit($result))) {
            $jobId = (int)$result;
        }
        $reusingExisting = $resultOk && is_array($result) && !empty($result['existing']);
        if ($reusingExisting && $source_upload !== '' && is_file($source_upload)) {
            @unlink($source_upload);
            $source_upload = '';
        }
        if ($resultOk && $jobId > 0 && meel_dispatch_video_repair_worker($jobId)) {
            // Job sudah dilepas sebagai proses CLI terpisah.
        } elseif ($resultOk && $jobId > 0) {
            $msg = 'queued_cli';
        }
    } catch (\Throwable $e) {
        error_log('[MEeL] repair_video_encode schedule failed: ' . $e->getMessage());
        $msg = 'schedule_error';
    }
    if (!$resultOk && $source_upload !== '' && is_file($source_upload)) {
        @unlink($source_upload);
    }
    log_activity($conn, (int)($_SESSION['user_id'] ?? 0), 'schedule_video_repair_encode', 'video', $video_id);
    if ($resultOk) {
        header('Location: ' . $adminIndex . '?msg=' . rawurlencode($msg) . '#video_repair');
    } else {
        header('Location: ' . $return . '&msg=' . rawurlencode($msg));
    }
    exit();
}

if (isset($_POST['publish_verified_video'])) {
    $video_id = (int)($_POST['video_id'] ?? 0);
    if ($video_id <= 0 || !meel_admin_video_column_exists($conn, 'encode_status')) {
        header('Location: ' . meel_base_url_path() . '/admin?msg=Invalid_Video#video_repair');
        exit();
    }
    $set_clause = "encode_status = 'ok'";
    if (meel_admin_video_column_exists($conn, 'repair_note')) {
        $set_clause .= ', repair_note = NULL';
    }
    $stmt = $conn->prepare("UPDATE video SET {$set_clause} WHERE id = ?");
    $stmt->bind_param('i', $video_id);
    $stmt->execute();
    $changed = $stmt->affected_rows > 0;
    $stmt->close();

    $adminReason = trim((string)($_POST['admin_reason'] ?? ''));
    if (function_exists('mb_substr')) {
        $adminReason = mb_substr($adminReason, 0, 4000);
    } else {
        $adminReason = substr($adminReason, 0, 4000);
    }
    require_once __DIR__ . '/../../modules/transcoder/VideoRepairService.php';
    $repairRequests = new VideoRepairService($conn);
    $repairRequests->markRepairRequestCompleted($video_id, (int)($_SESSION['user_id'] ?? 0), $adminReason);

    if (function_exists('meel_invalidate_media_stats_cache')) {
        meel_invalidate_media_stats_cache('video');
    }
    if (class_exists('MediaLibrary')) {
        MediaLibrary::clearCountsCache();
    }
    log_activity($conn, (int)($_SESSION['user_id'] ?? 0), 'publish_verified_video', 'video', $video_id);
    header('Location: ' . meel_base_url_path() . '/admin?msg=' . ($changed ? 'published' : 'no_change') . '#video_repair');
    exit();
}

if (isset($_POST['delete_verified_video'])) {
    $video_id = (int)($_POST['video_id'] ?? 0);
    if ($video_id <= 0) {
        header('Location: ' . meel_base_url_path() . '/admin?msg=Invalid_Video#video_repair');
        exit();
    }
    $stmt = $conn->prepare('SELECT filename, thumbnail FROM video WHERE id = ?');
    $stmt->bind_param('i', $video_id);
    $stmt->execute();
    $video_row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $base = realpath(meel_media_base_path('video'));
    if ($video_row && $base !== false) {
        $targets = [];
        $rel = ltrim(str_replace('\\', '/', (string)($video_row['filename'] ?? '')), '/');
        if ($rel !== '') {
            $targets[] = $base . '/' . $rel;
            $rel_dir = dirname($rel);
            if ($rel_dir !== '' && $rel_dir !== '.') {
                $targets[] = $base . '/' . $rel_dir;
            }
        }
        $thumb = basename((string)($video_row['thumbnail'] ?? ''));
        if ($thumb !== '') {
            $thumb_dir = $base . '/thumbnail/';
            $targets[] = $thumb_dir . $thumb;
            $stem = preg_replace('/\.[^.]+$/', '', $thumb);
            foreach ((array) glob($thumb_dir . $stem . '_sm.*') as $variant) {
                $targets[] = $variant;
            }
        }
        $deleted_dirs = [];
        $deleted_files = 0;
        $failed_files = 0;
        foreach ($targets as $target) {
            $real = realpath($target);
            if ($real === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
                continue;
            }
            if (is_dir($real)) {
                meel_admin_remove_dir($real, $deleted_files, $failed_files);
                $deleted_dirs[] = $real;
            } elseif (is_file($real) || is_link($real)) {
                if (@unlink($real)) {
                    $deleted_files++;
                } else {
                    $failed_files++;
                }
            }
        }
        foreach ($deleted_dirs as $deleted_dir) {
            meel_admin_clean_empty_parents($deleted_dir, [$base]);
        }
        $stmt = $conn->prepare('DELETE FROM video WHERE id = ?');
        $stmt->bind_param('i', $video_id);
        $stmt->execute();
        $stmt->close();
        error_log("[MEeL] Video repair delete: id={$video_id}, files={$deleted_files}, failed={$failed_files}");
    }
    if (function_exists('meel_invalidate_media_stats_cache')) {
        meel_invalidate_media_stats_cache('video');
    } else {
        @unlink(dirname(__DIR__, 2) . '/temp/cache/admin_orphans.json');
    }
    // Remove repair history and notifications pointing at the deleted video.
    $stmt = $conn->prepare('DELETE FROM video_encode_jobs WHERE video_id = ?');
    $stmt->bind_param('i', $video_id);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("DELETE FROM user_notifications WHERE related_id = ? AND related_slug = 'video'");
    $stmt->bind_param('i', $video_id);
    $stmt->execute();
    $stmt->close();

    if (class_exists('MediaLibrary')) {
        MediaLibrary::clearCountsCache();
    }
    log_activity($conn, (int)($_SESSION['user_id'] ?? 0), 'delete_video_repair', 'video', $video_id);
    header('Location: ' . meel_base_url_path() . '/admin?msg=Video_Repair_Deleted#video_repair');
    exit();
}

/* reference build: MEeL-C9H11NO2 [ffd332a] */