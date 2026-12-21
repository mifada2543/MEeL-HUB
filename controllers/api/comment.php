<?php
require_once __DIR__ . '/../../modules/core/helpers.php';

meel_boot_session();

include __DIR__ . '/../../auth/config.php';
require_once __DIR__ . '/../../modules/media/MediaViewer.php';
require_once __DIR__ . '/../../modules/core/CommentRenderer.php';

if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
    http_response_code(403);
    header('HX-Retarget: #comment-alert');
    header('HX-Reswap: innerHTML');
    echo '<div class="p-3 rounded-xl text-[10px] font-bold uppercase tracking-wider border border-red-500/30 bg-red-500/10 text-red-400">' . meel_te('common.api.csrf_invalid_reload') . '</div>';
    exit;
}

$user_id = $_SESSION['user_id'] ?? null;
if (!$user_id) {
    http_response_code(401);
    exit;
}

$media_type = (($_POST['media_type'] ?? 'video') === 'music') ? 'music' : 'video';
$media_id = (int)($_POST['id'] ?? 0);
if ($media_id <= 0) {
    http_response_code(400);
    header('HX-Retarget: #comment-alert');
    header('HX-Reswap: innerHTML');
    echo '<div class="p-3 rounded-xl text-[10px] font-bold uppercase tracking-wider border border-red-500/30 bg-red-500/10 text-red-400">' . meel_te('common.api.media_invalid') . '</div>';
    exit;
}

$rateKey = 'user_' . $user_id;
$rateRole = get_user_role($conn, $user_id);
$rateCheck = RateLimiter::check($rateKey, 'comment', $rateRole);
if (!$rateCheck['allowed']) {
    http_response_code(429);
    header('HX-Retarget: #comment-alert');
    header('HX-Reswap: innerHTML');
    echo '<div class="p-3 rounded-xl text-[10px] font-bold uppercase tracking-wider border border-yellow-500/30 bg-yellow-500/10 text-yellow-500">' . meel_te('common.api.comment_rate_limit', ['n' => (int)$rateCheck['retry_after']]) . '</div>';
    exit;
}

$viewer = new MediaViewer($conn, $user_id, $media_type, $media_id);
if (!$viewer->addComment($_POST)) {
    http_response_code(400);
    header('HX-Retarget: #comment-alert');
    header('HX-Reswap: innerHTML');
    echo '<div class="p-3 rounded-xl text-[10px] font-bold uppercase tracking-wider border border-red-500/30 bg-red-500/10 text-red-400">' . meel_te('common.api.comment_send_failed') . '</div>';
    exit;
}

$parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : 0;
if ($parent_id > 0) {
    require_once __DIR__ . '/../../modules/core/Notification.php';
    $media_col = ($media_type === 'music') ? 'music_id' : 'video_id';
    $parent_stmt = $conn->prepare("SELECT user_id FROM comments WHERE id = ? AND {$media_col} = ? LIMIT 1");
    if ($parent_stmt) {
        $parent_stmt->bind_param("ii", $parent_id, $media_id);
        $parent_stmt->execute();
        $parent_res = $parent_stmt->get_result();
        if ($parent_res && $parent_res->num_rows > 0) {
            $parent = $parent_res->fetch_assoc();
            $parent_user_id = (int)($parent['user_id'] ?? 0);
            if ($parent_user_id > 0 && $parent_user_id !== (int)$user_id) {
                $snippet = substr(trim((string)($_POST['comments'] ?? '')), 0, 50);
                Notification::create(
                    $conn,
                    $parent_user_id,
                    'reply',
                    meel_t('common.api.reply_title'),
                    meel_te('common.api.reply_notif', ['username' => $_SESSION['username'], 'snippet' => $snippet]),
                    $parent_id,
                    $media_type . ':' . $media_id,
                    $user_id
                );
            }
        }
        $parent_stmt->close();
    }
}

$comments_data = $viewer->getComments();
$grouped = $comments_data['grouped'];
$user_map = $comments_data['user_map'];

$playlist_context = (int)($_POST['playlist_id'] ?? 0);

$media_row = $viewer->getMediaData();
$GLOBALS['uploader_id'] = (int)($media_row['user_id'] ?? 0);

$GLOBALS['id'] = $media_id;
$GLOBALS['user_map'] = $user_map;

if (empty($grouped)) {
    render_comment_empty_state($media_type);
} else {
    render_comments(0, $grouped, 0, $media_type, $playlist_context);
}

/* reference build: MEeL-C4H9NO2 [116432370db7f2e7] */