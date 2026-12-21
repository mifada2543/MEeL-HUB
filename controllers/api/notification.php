<?php
define('MEEL_API_CONTEXT', true);
require_once __DIR__ . '/../../modules/core/helpers.php';
meel_boot_session();
include __DIR__ . '/../../auth/config.php';
require_once __DIR__ . '/../../modules/auth/helpers/csrf.php';
require_once __DIR__ . '/../../modules/core/Notification.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    if (in_array($action, ['mark_read', 'mark_all_read', 'delete', 'delete_all'], true)) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    if ($action === 'unread_count') {
        echo json_encode(['count' => 0]);
        exit;
    }
    if ($action === 'list') {
        echo json_encode(['ok' => true, 'list' => [], 'count' => 0]);
        exit;
    }
    http_response_code(400);
    echo json_encode(['error' => 'Invalid action']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? '';

$writeActions = ['mark_read', 'mark_all_read', 'delete', 'delete_all'];

if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        http_response_code(403);
        echo json_encode(['error' => meel_t('common.api.csrf_invalid_lower')]);
        exit;
    }
}

switch ($action) {
    case 'unread_count':
        echo json_encode(['count' => Notification::getUnreadCount($conn, $userId)]);
        break;

    case 'list':
        $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
        $list = Notification::getList($conn, $userId, $limit);
        foreach ($list as &$n) {
            $n['time_ago'] = time_ago($n['created_at']);
        }
        unset($n);
        echo json_encode(['ok' => true, 'list' => $list, 'count' => count($list)]);
        break;

    case 'mark_read':
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            Notification::markRead($conn, $id, $userId);
        }
        echo json_encode(['ok' => true]);
        break;

    case 'mark_all_read':
        Notification::markAllRead($conn, $userId);
        echo json_encode(['ok' => true]);
        break;

    case 'delete':
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            Notification::deleteOne($conn, $id, $userId);
        }
        echo json_encode(['ok' => true]);
        break;

    case 'delete_all':
        Notification::deleteAllByUser($conn, $userId);
        echo json_encode(['ok' => true]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
        break;
}

/* reference build: MEeL-C10H15N [cd5bfe394c55d17a] */