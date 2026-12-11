<?php
if (!defined('MEEL_ADMIN_CONTEXT')) {
    header('Location: ' . meel_base_url_path() . '/err?code=denied', true, 302);
    exit;
}

$banned_ips = $conn->query("SELECT * FROM ip_ban ORDER BY banned_at DESC");

$all_users = $conn->query(
    "SELECT id, username, role, is_active, created_at FROM users WHERE role != 'guest' ORDER BY role ASC, username ASC"
);

$stats_row = $conn->query("
    SELECT
        (SELECT COUNT(*) FROM video)                                   AS video,
        (SELECT COUNT(*) FROM music)                                   AS music,
        (SELECT COUNT(*) FROM books)                                   AS books,
        (SELECT COALESCE(SUM(views), 0) FROM video)                    AS v_views,
        (SELECT COALESCE(SUM(views), 0) FROM music)                    AS m_views,
        (SELECT COUNT(*) FROM interactions WHERE type = 'like')        AS likes,
        (SELECT COUNT(*) FROM interactions WHERE type = 'dislike')     AS dislikes,
        (SELECT COUNT(*) FROM users WHERE is_active = 2)               AS pending
");
$stats_row = $stats_row ? $stats_row->fetch_assoc() : [];
$stats = [
    'video' => (int)($stats_row['video'] ?? 0),
    'music' => (int)($stats_row['music'] ?? 0),
    'books' => (int)($stats_row['books'] ?? 0),
    'total_views' => (int)($stats_row['v_views'] ?? 0) + (int)($stats_row['m_views'] ?? 0),
    'total_likes' => (int)($stats_row['likes'] ?? 0),
    'total_dislikes'=> (int)($stats_row['dislikes'] ?? 0),
    'pending' => (int)($stats_row['pending'] ?? 0),
];

$needs_repair_videos = [];
$needs_repair_count = 0;
if (function_exists('meel_admin_video_column_exists') && meel_admin_video_column_exists($conn, 'encode_status')) {
    $repair_columns = 'id, title, filename, encode_status'
        . (meel_admin_video_column_exists($conn, 'repair_note') ? ', repair_note' : '')
        . (meel_admin_video_column_exists($conn, 'repair_request_status') ? ', repair_request_status' : '');
    $repair_result = $conn->query("SELECT {$repair_columns} FROM video WHERE encode_status IN ('needs_repair','repairing','failed') ORDER BY id DESC");
    if ($repair_result) {
        while ($repair_row = $repair_result->fetch_assoc()) {
            $needs_repair_videos[] = $repair_row;
        }
        $needs_repair_count = count($needs_repair_videos);
    }
}

$top_media = $conn->query("
    (SELECT id, title, views, 'video' AS type FROM video ORDER BY views DESC LIMIT 1)
    UNION ALL
    (SELECT id, title, views, 'music' AS type FROM music ORDER BY views DESC LIMIT 1)
");

require_once __DIR__ . '/../../modules/core/System.php';
$sys = new System($conn);
$storage_usage = $sys->getStorageUsage();

$server_stats = $sys->getServerStats();

$ssd_free = $storage_usage['ssd']['free'];
$ssd_total = $storage_usage['ssd']['total'];
$ssd_used = $storage_usage['ssd']['used'];
$ssd_perc = $storage_usage['ssd']['perc'];

$hdd_free = $storage_usage['hdd']['free'];
$hdd_total = $storage_usage['hdd']['total'];

$sz_vid = $storage_usage['sizes']['video'];
$sz_mus = $storage_usage['sizes']['music'];
$sz_book = $storage_usage['sizes']['books'];
$sz_d_pub = $storage_usage['sizes']['drive_pub'];
$sz_d_prv = $storage_usage['sizes']['drive_prv'];
$sz_drive_total = $storage_usage['sizes']['drive_total'];

$p_vid = $storage_usage['percentages']['video'];
$p_mus = $storage_usage['percentages']['music'];
$p_book = $storage_usage['percentages']['books'];
$p_drive = $storage_usage['percentages']['drive'];

$orphans = [];
$orphan_checked_at = null;
$variants_kept = 0;
$variants_bytes = 0;

$ORPHAN_CACHE_TTL = 120;
$orphan_cache_file = function_exists('meel_admin_orphan_cache_path')
    ? meel_admin_orphan_cache_path()
    : dirname(__DIR__, 2) . '/temp/cache/admin_orphans.json';

$cached = meel_read_cache_file($orphan_cache_file, $ORPHAN_CACHE_TTL, ['orphans'], 'checked_at');
if ($cached !== null) {
    $orphans = (array) $cached['orphans'];
    $orphan_checked_at = (int) $cached['checked_at'];
    $variants_kept = (int) ($cached['variant_count'] ?? 0);
    $variants_bytes = (int) ($cached['variant_bytes'] ?? 0);
}

if ($orphan_checked_at === null) {
$check_map = [
    'video/upload/video/' => 'video',
    'music/upload/file/' => 'music',
    'video/upload/thumbnail/' => 'video_thumb',
    'music/upload/thumbnail/' => 'music_thumb',
    'books/upload/manga/' => 'books',
    'books/upload/pdf/' => 'books',
    'books/upload/thumbnail/' => 'books_thumb',
];

$db_data = [
    'video_folders' => [],
    'video_thumbs' => [],
    'music_files' => [],
    'music_thumbs' => [],
    'books_folders' => [],
    'books_thumbs' => [],
];

// Semua baris video — termasuk yang encode_status = 'needs_repair' — tetap masuk
// daftar ini agar file medianya tidak dilaporkan sebagai orphan.
$res = $conn->query("SELECT filename, thumbnail FROM video");
while ($row = $res->fetch_assoc()) {
    $fn = $row['filename'];
    $folder = basename(dirname($fn));
    if ($folder !== '.' && $folder !== '') {
        $db_data['video_folders'][$folder] = $fn;
    }
    if (!empty($row['thumbnail'])) {
        $db_data['video_thumbs'][$row['thumbnail']] = true;
    }
}

$res = $conn->query("SELECT filename, thumbnail FROM music");
while ($row = $res->fetch_assoc()) {
    if (!empty($row['filename'])) {
        $db_data['music_files'][$row['filename']] = true;
    }
    if (!empty($row['thumbnail'])) {
        $db_data['music_thumbs'][$row['thumbnail']] = true;
    }
}

$res = $conn->query("SELECT path_folder, thumbnail FROM books");
while ($row = $res->fetch_assoc()) {
    if (!empty($row['path_folder'])) {
        $db_data['books_folders'][$row['path_folder']] = true;
    }
    if (!empty($row['thumbnail'])) {
        $db_data['books_thumbs'][$row['thumbnail']] = true;
    }
}

if (!function_exists('__admin_scan_files')) {
    function __admin_scan_files(string $dir): array
    {
        $result = [];
        if (!is_dir($dir)) return $result;
        foreach (scandir($dir) as $v) {
            if ($v === '.' || $v === '..') continue;
            $path = rtrim($dir, '/') . '/' . $v;
            if (is_file($path)) {
                $result[] = $path;
            } elseif (is_dir($path)) {
                $result = array_merge($result, __admin_scan_files($path . '/'));
            }
        }
        return $result;
    }
}

$ignored_files = ['.htaccess', 'default_video.png', 'music_default.png', 'default_cover.jpg', 'default.thumb.webp'];
$__ignored_flip = array_flip($ignored_files);

$base_dirs = [
    'video/upload/video/' => meel_media_base_path('video') . '/video/',
    'music/upload/file/' => meel_media_base_path('music') . '/file/',
    'video/upload/thumbnail/' => meel_media_base_path('video') . '/thumbnail/',
    'music/upload/thumbnail/' => meel_media_base_path('music') . '/thumbnail/',
    'books/upload/manga/' => meel_media_base_path('books') . '/manga/',
    'books/upload/pdf/' => meel_media_base_path('books') . '/pdf/',
    'books/upload/thumbnail/' => meel_media_base_path('books') . '/thumbnail/',
];

foreach ($check_map as $rel_path => $table) {
    $abs_path = $base_dirs[$rel_path];
    $all_files = __admin_scan_files($abs_path);
    $is_thumb_table = ($table === 'video_thumb' || $table === 'music_thumb' || $table === 'books_thumb');

    foreach ($all_files as $full_path) {
        $fname = basename($full_path);
        if (isset($__ignored_flip[$fname])) continue;

        $is_thumb_variant = $is_thumb_table && preg_match('/_sm\.[^.]+$/', $fname);
        if ($is_thumb_variant) {
            $variants_kept++;
            $variants_bytes += (int) @filesize($full_path);
        }

        $is_orphan = true;

        if ($table === 'video') {
            $parts = explode('/', str_replace('\\', '/', $full_path));
            $video_base = rtrim($base_dirs[$rel_path], '/');
            $rel = str_replace($video_base . '/', '', implode('/', $parts));
            $rel_parts = explode('/', $rel);
            foreach ($rel_parts as $idx => $seg) {
                if ($seg === '' || $seg === '.') continue;
                if (isset($db_data['video_folders'][$seg])) {
                    $is_orphan = false;
                    break;
                }
            }
        }
        elseif ($table === 'video_thumb') {
            if ($is_thumb_variant || isset($db_data['video_thumbs'][$fname])) {
                $is_orphan = false;
            }
        }
        elseif ($table === 'music') {
            if (isset($db_data['music_files'][$fname])) {
                $is_orphan = false;
            }
        }
        elseif ($table === 'music_thumb') {
            if ($is_thumb_variant || isset($db_data['music_thumbs'][$fname])) {
                $is_orphan = false;
            }
        }
        elseif ($table === 'books') {
            $parts = explode('/', str_replace('\\', '/', $full_path));
            $books_base = rtrim($base_dirs[$rel_path], '/');
            $rel = str_replace($books_base . '/', '', implode('/', $parts));
            $rel_parts = explode('/', $rel);
            foreach ($rel_parts as $seg) {
                if ($seg === '' || $seg === '.') continue;
                if (isset($db_data['books_folders'][$seg])) {
                    $is_orphan = false;
                    break;
                }
            }
        }
        elseif ($table === 'books_thumb') {
            if ($is_thumb_variant || isset($db_data['books_thumbs'][$fname])) {
                $is_orphan = false;
            }
        }

        if ($is_orphan) $orphans[] = $full_path;
    }
}

    $orphan_checked_at = time();
    if (function_exists('meel_write_cache_file')) {
        meel_write_cache_file($orphan_cache_file, json_encode([
            'checked_at' => $orphan_checked_at,
            'orphans' => $orphans,
            'variant_count' => $variants_kept,
            'variant_bytes' => $variants_bytes,
        ], JSON_UNESCAPED_UNICODE));
    }
}

$pending_users = $conn->query("SELECT id, username, created_at FROM users WHERE is_active = 2");

$result_monitor = $conn->query(
    "SELECT username, role, last_activity, last_page, user_agent, access_via, ip_address
     FROM users ORDER BY last_activity DESC LIMIT 10"
);

$chart_from = date('Y-m-d', strtotime('-6 days'));

$chart_views = [];
$res = $conn->query("SELECT DATE(upload_date) AS d, COALESCE(SUM(views), 0) AS v FROM video WHERE upload_date >= '$chart_from' GROUP BY DATE(upload_date)");
while ($row = $res->fetch_assoc()) $chart_views[$row['d']] = (int) $row['v'];
$res = $conn->query("SELECT DATE(upload_date) AS d, COALESCE(SUM(views), 0) AS v FROM music WHERE upload_date >= '$chart_from' GROUP BY DATE(upload_date)");
while ($row = $res->fetch_assoc()) $chart_views[$row['d']] = ($chart_views[$row['d']] ?? 0) + (int) $row['v'];

$chart_uploads = [];
$res = $conn->query("SELECT DATE(upload_date) AS d, COUNT(*) AS c FROM (
    SELECT upload_date FROM video
    UNION ALL SELECT upload_date FROM music
    UNION ALL SELECT upload_date FROM books
) AS u WHERE upload_date >= '$chart_from' GROUP BY DATE(upload_date)");
while ($row = $res->fetch_assoc()) $chart_uploads[$row['d']] = (int) $row['c'];

$chart_active = [];
$res = $conn->query("SELECT DATE(created_at) AS d, COUNT(DISTINCT user_id) AS c FROM activity_log WHERE created_at >= '$chart_from' GROUP BY DATE(created_at)");
while ($row = $res->fetch_assoc()) $chart_active[$row['d']] = (int) $row['c'];

$chart_new = [];
$res = $conn->query("SELECT DATE(created_at) AS d, COUNT(*) AS c FROM users WHERE created_at >= '$chart_from' AND role != 'guest' GROUP BY DATE(created_at)");
while ($row = $res->fetch_assoc()) $chart_new[$row['d']] = (int) $row['c'];

$chart_activity = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $chart_activity[] = [
        'date' => $date,
        'label' => date('D', strtotime("-$i days")),
        'views' => $chart_views[$date] ?? 0,
        'uploads' => $chart_uploads[$date] ?? 0,
        'users' => $chart_active[$date] ?? 0,
        'new_users' => $chart_new[$date] ?? 0,
    ];
}

/* reference build: MEeL-C6H9N3O3 [cc342f7db77d12aa] */