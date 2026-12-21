<?php
/** @var \mysqli $conn */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once __DIR__ . '/../modules/core/helpers.php';
meel_boot_session();
include __DIR__ . '/../auth/config.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login");
    exit();
}
if (!is_admin($conn)) {
    header("Location: ../");
    exit();
}
$back_url = meel_back_url('../index.php', ['stats', 'content', 'cookies', 'analys', 'index.php']);
function meel_remove_media_dir(string $dir, int &$counter, array &$failed): void
{
    if (!is_dir($dir)) return;
    $items = @scandir($dir);
    if ($items === false) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = rtrim($dir, '/') . '/' . $item;
        if (is_dir($path)) {
            meel_remove_media_dir($path, $counter, $failed);
        } elseif (is_file($path) || is_link($path)) {
            if (@unlink($path)) {
                $counter++;
            } else {
                $failed[] = $item;
                error_log("[MEeL] Admin delete: gagal hapus file: {$path}");
            }
        }
    }
    $remaining = @scandir($dir);
    if ($remaining !== false && count($remaining) <= 2 && !@rmdir($dir)) {
        error_log("[MEeL] Admin delete: gagal hapus direktori kosong: {$dir}");
    }
}
$delete_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $delete_msg = ['type' => 'error', 'text' => 'CSRF Token tidak valid.'];
    } else {
        $del_id = (int)($_POST['media_id'] ?? 0);
        $del_type = $_POST['media_type'] ?? '';
        if ($del_id > 0 && in_array($del_type, ['video', 'music'])) {
            $del_table = ($del_type === 'video') ? 'video' : 'music';
            $stmt_fetch = $conn->prepare("SELECT filename, thumbnail FROM {$del_table} WHERE id = ? LIMIT 1");
            $stmt_fetch->bind_param("i", $del_id);
            $stmt_fetch->execute();
            $media_row = $stmt_fetch->get_result()->fetch_assoc();
            $stmt_fetch->close();
            $stmt_del = $conn->prepare("DELETE FROM {$del_table} WHERE id = ?");
            $stmt_del->bind_param("i", $del_id);
            if ($stmt_del->execute() && $stmt_del->affected_rows > 0) {
                $files_deleted = 0;
                $files_failed = [];
                if ($media_row) {
                    if ($del_type === 'video') {
                        $video_base = meel_media_base_path('video');
                        $filename = $media_row['filename'];
                        $folder_rel = dirname($filename);
                        $folder_name = ($folder_rel !== '.' && $folder_rel !== '') ? basename($folder_rel) : '';
                        $folder_abs = $video_base . '/video/' . $folder_name;
                        if ($folder_name !== '' && $folder_name !== '..' && is_dir($folder_abs)) {
                            meel_remove_media_dir($folder_abs, $files_deleted, $files_failed);
                        } elseif ($folder_name !== '' && $folder_name !== '..') {
                            $files_failed[] = "folder/" . $folder_name;
                        }
                        if (
                            !empty($media_row['thumbnail'])
                            && !meel_is_default_thumbnail($media_row['thumbnail'])
                        ) {
                            $thumb_abs = $video_base . '/thumbnail/' . $media_row['thumbnail'];
                            if (file_exists($thumb_abs)) {
                                if (@unlink($thumb_abs)) $files_deleted++;
                                else {
                                    $files_failed[] = $media_row['thumbnail'];
                                    error_log("[MEeL] Admin delete: gagal hapus thumbnail video: {$thumb_abs}");
                                }
                            }
                        }
                    } elseif ($del_type === 'music') {
                        $music_base = meel_media_base_path('music');
                        $music_file_abs = $music_base . '/file/' . $media_row['filename'];
                        if (file_exists($music_file_abs)) {
                            if (@unlink($music_file_abs)) $files_deleted++;
                            else {
                                $files_failed[] = $media_row['filename'];
                                error_log("[MEeL] Admin delete: gagal hapus file music: {$music_file_abs}");
                            }
                        }
                        if (!empty($media_row['thumbnail']) && $media_row['thumbnail'] !== 'music_default.png') {
                            $thumb_abs = $music_base . '/thumbnail/' . $media_row['thumbnail'];
                            if (file_exists($thumb_abs)) {
                                if (@unlink($thumb_abs)) $files_deleted++;
                                else {
                                    $files_failed[] = $media_row['thumbnail'];
                                    error_log("[MEeL] Admin delete: gagal hapus thumbnail music: {$thumb_abs}");
                                }
                            }
                        }
                    }
                }
                meel_invalidate_media_stats_cache($del_type);
                $label = ucfirst($del_type);
                if (empty($files_failed)) {
                    $delete_msg = [
                        'type' => 'success',
                        'text' => "{$label} berhasil dihapus dari database dan storage ({$files_deleted} file dihapus)."
                    ];
                } else {
                    $delete_msg = [
                        'type' => 'warning',
                        'text' => "{$label} dihapus dari database, tapi {$files_deleted} file berhasil & " . count($files_failed) . " file gagal dihapus: " . implode(', ', $files_failed)
                    ];
                }
            } else {
                $delete_msg = ['type' => 'error', 'text' => 'Gagal menghapus ' . $del_type . ' dari database.'];
            }
        } else {
            $delete_msg = ['type' => 'error', 'text' => 'ID atau tipe media tidak valid.'];
        }
    }
}
$sort = $_GET['sort'] ?? 'views';
$sort_dir = strtolower($_GET['dir'] ?? '');
$type_filter = $_GET['type'] ?? 'all';
if (empty($type_filter)) $type_filter = 'all';
if (in_array($type_filter, [
    'need-repair',
    'need-repairs',
    'need_repair',
    'need_repairs',
    'needs-repair',
    'needs_repair',
], true)) {
    $type_filter = 'needs_repair';
}
$search = $_GET['search'] ?? '';
$allowed_sort_columns = [
    'views' => 'views',
    'likes' => 'likes',
    'dislikes' => 'dislikes',
    'title' => 'title',
    'id' => 'id',
];
if (!isset($allowed_sort_columns[$sort])) {
    $sort = 'views';
}
if (!in_array($sort_dir, ['asc', 'desc'], true)) {
    $sort_dir = 'desc';
}
$order_by = $allowed_sort_columns[$sort] . ' ' . strtoupper($sort_dir);
$query_media = "
    SELECT * FROM (
        SELECT id, title, thumbnail, search_metadata, 'video' AS media_type, views,
            (SELECT COUNT(*) FROM interactions WHERE video_id = video.id AND type = 'like')    AS likes,
            (SELECT COUNT(*) FROM interactions WHERE video_id = video.id AND type = 'dislike') AS dislikes,
            encode_status, repair_request_status,
            (SELECT requested_user.username
             FROM users requested_user
             WHERE requested_user.id = video.repair_requested_by
             LIMIT 1) AS repair_requested_by_name
        FROM video
        UNION ALL
        SELECT id, title, thumbnail, search_metadata, 'music' AS media_type, views,
            (SELECT COUNT(*) FROM interactions WHERE music_id = music.id AND type = 'like')    AS likes,
            (SELECT COUNT(*) FROM interactions WHERE music_id = music.id AND type = 'dislike') AS dislikes,
            'ok' AS encode_status, 'idle' AS repair_request_status, NULL AS repair_requested_by_name
        FROM music
    ) AS combined_media
    WHERE 1=1";
$conditions = [];
$params = [];
$types = '';
if (!empty($search)) {
    $conditions[] = "(search_metadata LIKE ? OR id LIKE ?)";
    $like_param = '%' . $search . '%';
    $params[] = $like_param;
    $params[] = $like_param;
    $types .= 'ss';
}
if ($type_filter === 'needs_repair') {
    $conditions[] = "media_type = 'video' AND (
        encode_status IN ('needs_repair', 'repairing', 'failed')
        OR repair_request_status IN ('pending', 'processing', 'completed')
    )";
} elseif ($type_filter !== 'all') {
    $conditions[] = "media_type = ?";
    $params[] = $type_filter;
    $types .= 's';
}
if (!empty($conditions)) {
    $query_media .= " AND " . implode(' AND ', $conditions);
}
$query_media .= " ORDER BY $order_by";
$stmt = $conn->prepare($query_media);
if (!$stmt) {
    error_log('stats.php: prepare media query gagal: ' . $conn->error);
    $result_media = null;
} else {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result_media = $stmt->get_result();
    $stmt->close();
}
$total_counts = ['all' => 0, 'video' => 0, 'music' => 0, 'needs_repair' => 0];
$r = $conn->query("SELECT 'video' as t, COUNT(*) as c FROM video UNION ALL SELECT 'music', COUNT(*) FROM music");
while ($rc = $r->fetch_assoc()) {
    $total_counts[$rc['t']] = (int)$rc['c'];
    $total_counts['all'] += (int)$rc['c'];
}
$repair_count = $conn->query("SELECT COUNT(*) AS c FROM video WHERE
    encode_status IN ('needs_repair', 'repairing', 'failed')
    OR repair_request_status IN ('pending', 'processing', 'completed')");
if ($repair_count) {
    $total_counts['needs_repair'] = (int)($repair_count->fetch_assoc()['c'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= meel_te('admin.stats_page.meta_desc') ?>">
    <meta property="og:title" content="<?= meel_te('admin.stats_page.meta_title') ?>">
    <meta property="og:description" content="<?= meel_te('admin.stats_page.og_desc') ?>">
    <title><?= meel_te('admin.stats_page.meta_title') ?></title>
    <link rel="icon" type="image/png" href="../assets/MEeL.png">
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('admin', '../assets/css/admin'); ?>
    <link rel="stylesheet" href="../assets/css/admin/stats.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin/stats.css') ?>">
    <script>
        window.addEventListener('pageshow', function(e) {
            if (e.persisted) {
                location.reload();
            }
        });
    </script>
</head>
<body class="text-gray-300 min-h-screen">
    <!-- reference build: MEeL-C2H5NO2 [1332c720962ac63b] -->
    <?php
    $is_admin = true;
    $page_title = meel_t('admin.stats_page.title');
    $media_type = 'analytics';
    include __DIR__ . '/header-admin.php';
    ?>
    <div class="max-w-6xl mx-auto px-4 md:px-6 py-8">
        <div class="flex items-center gap-4 mb-8">
            <div class="w-12 h-12 rounded-2xl bg-blue-600/15 border border-blue-600/25 flex items-center justify-center shrink-0">
                <i data-lucide="bar-chart-2" class="text-blue-500" style="width:22px;height:22px;"></i>
            </div>
            <div>
                <h1 class="text-[22px] font-extrabold text-white leading-tight"><?= meel_te('admin.stats_page.title') ?></h1>
                <p class="text-[10px] font-bold uppercase tracking-widest text-[#455060] mt-0.5"><?= meel_te('admin.stats_page.subtitle') ?></p>
            </div>
        </div>
        <?php if ($delete_msg): ?>
            <div class="alert-banner <?= $delete_msg['type'] === 'success' ? 'alert-success' : ($delete_msg['type'] === 'warning' ? 'alert-warning' : 'alert-error') ?>">
                <i data-lucide="<?= $delete_msg['type'] === 'success' ? 'check-circle' : ($delete_msg['type'] === 'warning' ? 'alert-circle' : 'alert-triangle') ?>" class="w-3.5 h-3.5 shrink-0"></i>
                <?= htmlspecialchars($delete_msg['text']) ?>
            </div>
        <?php endif; ?>
        <div class="flex gap-2.5 flex-wrap mb-6">
            <?php
            $chips = [
                'all' => ['label' => meel_t('admin.stats_page.chip_all'), 'color' => '#2563eb', 'bg' => 'rgba(37,99,235,.1)', 'border' => 'rgba(37,99,235,.2)', 'icon' => 'layers'],
                'video' => ['label' => meel_t('admin.stats_page.chip_video'), 'color' => '#ef4444', 'bg' => 'rgba(239,68,68,.1)', 'border' => 'rgba(239,68,68,.2)', 'icon' => 'film'],
                'music' => ['label' => meel_t('admin.stats_page.chip_music'), 'color' => '#f97316', 'bg' => 'rgba(249,115,22,.1)', 'border' => 'rgba(249,115,22,.2)', 'icon' => 'music'],
                'needs_repair' => ['label' => meel_t('admin.stats_page.chip_needs_repair'), 'color' => '#facc15', 'bg' => 'rgba(250,204,21,.1)', 'border' => 'rgba(250,204,21,.2)', 'icon' => 'wrench'],
            ];
            foreach ($chips as $key => $chip): ?>
                <a href="?sort=<?= urlencode($sort) ?>&dir=<?= urlencode($sort_dir) ?>&type=<?= urlencode($key) ?>&search=<?= urlencode($search) ?>"
                    class="stat-chip <?= $type_filter === $key ? 'stat-chip-active' : '' ?>"
                    data-type="<?= $key ?>"
                    style="text-decoration:none;cursor:pointer;border-color:<?= $type_filter === $key ? $chip['border'] : '' ?>;">
                    <div class="stat-chip-icon" style="background:<?= $chip['bg'] ?>;border:1px solid <?= $chip['border'] ?>;">
                        <i data-lucide="<?= $chip['icon'] ?>" style="width:14px;height:14px;color:<?= $chip['color'] ?>;"></i>
                    </div>
                    <div>
                        <div class="stat-chip-number" style="color:<?= $chip['color'] ?>;"><?= number_format($total_counts[$key]) ?></div>
                        <div class="stat-chip-label" style="color:var(--admin-muted);"><?= $chip['label'] ?></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <div id="analytics-panel">
            <div class="flex flex-wrap gap-3 mb-5 items-center">
                <div class="relative flex items-center">
                    <i data-lucide="search" class="absolute left-3 w-3.5 h-3.5 text-[#455060] pointer-events-none"></i>
                    <form method="GET" id="search-form" class="flex gap-0">
                        <input type="hidden" name="sort" value="<?= htmlspecialchars($sort, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="dir" value="<?= htmlspecialchars($sort_dir, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="text" name="search" placeholder="<?= meel_te('admin.stats_page.search_placeholder') ?>"
                            value="<?= htmlspecialchars($search) ?>"
                            class="admin-search-input">
                    </form>
                </div>
                <?php
                $type_labels = ['all' => meel_t('admin.stats_page.type_all'), 'video' => meel_t('admin.stats_page.chip_video'), 'music' => meel_t('admin.stats_page.chip_music'), 'needs_repair' => meel_t('admin.stats_page.chip_needs_repair')];
                $current_type_label = $type_labels[$type_filter] ?? meel_t('admin.stats_page.type_all');
                ?>
                <div class="type-dropdown" id="type-dropdown">
                    <div class="type-trigger" id="type-trigger">
                        <span id="type-label"><?= $current_type_label ?></span>
                        <i data-lucide="chevron-down" class="w-3 h-3 text-indigo-300"></i>
                    </div>
                    <div class="type-menu">
                        <?php foreach ($type_labels as $k => $v): ?>
                            <a href="?sort=<?= urlencode($sort) ?>&dir=<?= urlencode($sort_dir) ?>&type=<?= urlencode($k) ?>&search=<?= urlencode($search) ?>"
                                class="type-option<?= $type_filter === $k ? ' active' : '' ?>"
                                data-type="<?= $k ?>">
                                <?= $v ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="ml-auto flex items-center gap-3">
                    <div class="text-[11px] font-semibold text-[#455060]">
                        <?= meel_te('admin.stats_page.items_found', ['n' => $result_media ? $result_media->num_rows : 0]) ?>
                    </div>
                    <?php if (!empty($search)): ?>
                        <a href="?sort=<?= urlencode($sort) ?>&dir=<?= urlencode($sort_dir) ?>&type=<?= urlencode($type_filter) ?>" class="btn-clear-filter">
                            <i data-lucide="x" class="w-3 h-3"></i> <?= meel_te('admin.stats_page.clear_filter') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="glass rounded-[20px] overflow-hidden shadow-[0_20px_60px_rgba(0,0,0,.4)]">
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th class="th-center text-left">
                                    <a href="?sort=id&dir=<?= $sort === 'id' ? ($sort_dir === 'asc' ? 'desc' : 'asc') : 'asc' ?>&type=<?= urlencode($type_filter) ?>&search=<?= urlencode($search) ?>"
                                        class="sort-link" data-sort="id">
                                        <?= meel_te('admin.stats_page.col_content') ?>
                                    </a>
                                </th>
                                <th class="th-center">
                                    <a href="?sort=views&dir=<?= $sort === 'views' ? ($sort_dir === 'asc' ? 'desc' : 'asc') : 'desc' ?>&type=<?= urlencode($type_filter) ?>&search=<?= urlencode($search) ?>"
                                        class="sort-link" data-sort="views">
                                        <?= meel_te('admin.stats_page.col_views') ?>
                                    </a>
                                </th>
                                <th class="th-center">
                                    <a href="?sort=likes&dir=<?= $sort === 'likes' ? ($sort_dir === 'asc' ? 'desc' : 'asc') : 'desc' ?>&type=<?= urlencode($type_filter) ?>&search=<?= urlencode($search) ?>"
                                        class="sort-link" data-sort="likes">
                                        <?= meel_te('admin.stats_page.col_likes') ?>
                                    </a>
                                </th>
                                <th class="th-center">
                                    <a href="?sort=dislikes&dir=<?= $sort === 'dislikes' ? ($sort_dir === 'asc' ? 'desc' : 'asc') : 'desc' ?>&type=<?= urlencode($type_filter) ?>&search=<?= urlencode($search) ?>"
                                        class="sort-link" data-sort="dislikes">
                                        <?= meel_te('admin.stats_page.col_dislikes') ?>
                                    </a>
                                </th>
                                <th class="th-center"><?= meel_te('admin.stats_page.col_type') ?></th>
                                <th class="th-right"><?= meel_te('admin.stats_page.col_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($result_media && $result_media->num_rows > 0):
                                $row_i = 0;
                                while ($row = $result_media->fetch_assoc()):
                                    $row_i++;
                                    $is_video = ($row['media_type'] === 'video');
                                    $watch_url = $is_video ? base_url('/video/watch?v=' . (int)$row['id']) : base_url('/music/watch?v=' . (int)$row['id']);
                                    $edit_url = $is_video ? base_url('/admin/edit-video?id=' . (int)$row['id']) : base_url('/admin/edit-music?id=' . (int)$row['id']);
                                    $type_color = $is_video ? '#ef4444' : '#f97316';
                                    $type_bg = $is_video ? 'rgba(239,68,68,.1)' : 'rgba(249,115,22,.1)';
                                    $type_bdr = $is_video ? 'rgba(239,68,68,.2)' : 'rgba(249,115,22,.2)';
                            ?>
                                    <tr title="<?= htmlspecialchars($row['title']) ?>">
                                        <td class="td-left" style="max-width:400px;">
                                            <div class="flex items-center gap-2.5">
                                                <span class="row-num"><?= $row_i ?></span>
                                                <?php
                                                $thumb_val = $row['thumbnail'] ?? '';
                                                if ($is_video) {
                                                    $media_thumb = !empty($thumb_val)
                                                        ? video_thumbnail_url($thumb_val, '../video/upload/thumbnail/', false)
                                                        : '';
                                                    if ($media_thumb === '') {
                                                        $media_thumb = '../assets/img/placeholder-video.svg';
                                                    }
                                                } else {
                                                    $media_thumb = !empty($thumb_val)
                                                        ? music_thumbnail_url($thumb_val, '../music/upload/thumbnail/')
                                                        : '../assets/img/placeholder-music.svg';
                                                }
                                                ?>
                                                <img src="<?= htmlspecialchars($media_thumb, ENT_QUOTES, 'UTF-8') ?>"
                                                    alt=""
                                                    class="media-thumb"
                                                    loading="lazy"
                                                    width="40" height="40">
                                                <div>
                                                    <a href="<?= $watch_url ?>" target="_blank" rel="noopener" class="content-title">
                                                        <?= htmlspecialchars($row['title']) ?>
                                                    </a>
                                                    <span class="content-id">ID #<?= (int)$row['id'] ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="td-center">
                                            <span class="stat-value stat-value-views"><?= number_format($row['views']) ?></span>
                                        </td>
                                        <td class="td-center">
                                            <span class="stat-value stat-value-likes"><?= number_format($row['likes']) ?></span>
                                        </td>
                                        <td class="td-center">
                                            <span class="stat-value stat-value-dislikes"><?= number_format($row['dislikes']) ?></span>
                                        </td>
                                        <td class="td-center">
                                            <span class="type-badge" style="background:<?= $type_bg ?>;color:<?= $type_color ?>;border:1px solid <?= $type_bdr ?>;">
                                                <?= strtoupper($row['media_type']) ?>
                                            </span>
                                        </td>
                                        <td class="th-right">
                                            <div class="row-actions inline-flex items-center gap-1.5">
                                                <?php if ($is_video && (
                                                    in_array($row['encode_status'] ?? 'ok', ['needs_repair', 'repairing', 'failed'], true)
                                                    || in_array($row['repair_request_status'] ?? 'idle', ['pending', 'processing', 'completed'], true)
                                                )): ?>
                                                    <a href="<?= base_url('/admin/verify-video?id=' . (int)$row['id']) ?>" title="<?= meel_te('admin.stats_page.verify_title') ?>" class="action-btn action-btn-edit">
                                                        <i data-lucide="wrench" class="w-2.5 h-2.5"></i> <?= meel_te('admin.stats_page.verify') ?>
                                                    </a>
                                                <?php endif; ?>
                                                <a href="<?= $edit_url ?>" title="<?= meel_te('admin.stats_page.edit_title') ?>" class="action-btn action-btn-edit">
                                                    <i data-lucide="edit-2" class="w-2.5 h-2.5"></i> <?= meel_te('admin.stats_page.edit') ?>
                                                </a>
                                                <button type="button" title="<?= meel_te('admin.stats_page.delete_title') ?>"
                                                    onclick="confirmDelete(<?= (int)$row['id'] ?>, '<?= htmlspecialchars($row['media_type'], ENT_QUOTES, 'UTF-8') ?>', '<?= addslashes(htmlspecialchars($row['title'])) ?>', <?= (int)($row['views'] ?? 0) ?>, <?= (int)($row['likes'] ?? 0) ?>, <?= (int)($row['dislikes'] ?? 0) ?>, '<?= htmlspecialchars($media_thumb, ENT_QUOTES, 'UTF-8') ?>')"
                                                    class="action-btn action-btn-delete border-0 cursor-pointer">
                                                    <i data-lucide="trash-2" class="w-2.5 h-2.5"></i> <?= meel_te('admin.stats_page.delete') ?>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile;
                            else: ?>
                                <tr>
                                    <td colspan="6" class="empty-state"><?= meel_te('admin.stats_page.empty') ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div id="delete-modal">
        <div class="modal-box" style="max-width:440px;">
            <div class="modal-icon-wrap">
                <i data-lucide="trash-2" class="text-red-500" style="width:22px;height:22px;"></i>
            </div>
            <h3 class="modal-title"><?= meel_te('admin.stats_page.modal_title') ?></h3>
            <p style="font-size:13px;color:#8b93a1;margin:0 0 10px;"><?= meel_te('admin.stats_page.modal_intro') ?></p>
            <div class="modal-media-preview">
                <img id="modal-thumb" src="" alt="" class="modal-thumb-img">
                <div class="modal-media-info">
                    <div id="modal-title-display" class="modal-title-display"></div>
                    <div id="modal-type-badge" class="modal-type-badge"></div>
                    <div class="modal-stats" id="modal-stats">
                        <div class="modal-stat">
                            <i data-lucide="eye" class="modal-stat-icon"></i>
                            <span id="modal-views">0</span> views
                        </div>
                        <div class="modal-stat">
                            <i data-lucide="thumbs-up" class="modal-stat-icon" style="color:#22c55e;"></i>
                            <span id="modal-likes">0</span> likes
                        </div>
                        <div class="modal-stat">
                            <i data-lucide="thumbs-down" class="modal-stat-icon" style="color:#ef4444;"></i>
                            <span id="modal-dislikes">0</span> dislikes
                        </div>
                    </div>
                </div>
            </div>
            <p class="modal-warning"><?= meel_te('admin.stats_page.modal_warning') ?></p>
            <form method="POST" id="delete-form">
                <?php if (isset($_SESSION['csrf_token'])): ?>
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <?php endif; ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="media_id" id="modal-media-id">
                <input type="hidden" name="media_type" id="modal-media-type">
                <div class="modal-actions">
                    <button type="button" onclick="closeDeleteModal()" class="btn-modal-cancel"><?= meel_te('admin.stats_page.cancel') ?></button>
                    <button type="submit" class="btn-modal-delete"><?= meel_te('admin.stats_page.confirm_delete') ?></button>
                </div>
            </form>
        </div>
    </div>
    <script src="../assets/js/admin/stats.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/stats.js') ?>"></script>
</body>

</html>