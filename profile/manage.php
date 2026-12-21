<?php
/* reference build: MEeL-C9H11NO2 [62a9f5535e71e100] */
require_once __DIR__ . '/../auth/auth.php';
require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/core/helpers.php';
require_once __DIR__ . '/../modules/media/ProfileRepository.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login");
    exit();
}
$user_id = (int)$_SESSION['user_id'];
$username = htmlspecialchars($_SESSION['username'] ?? '');
$is_admin = is_admin($conn);
$profileRepo = new ProfileRepository($conn);
$total_video = $profileRepo->countVideo($user_id);
$total_music = $profileRepo->countMusic($user_id);
$has_content = ($total_video + $total_music) > 0;
if (!$has_content) {
    header("Location: ../upload?first=1");
    exit();
}
define('MEEL_MANAGE_ACCESS', true);
require_once __DIR__ . '/../controllers/profile/fun-manage.php';
$cleaned_count = cleanupPendingDeletions();
$delete_msg = '';
if (isset($_POST['delete']) && isset($_POST['type']) && isset($_POST['id'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $delete_msg = meel_t('profile.manage_page.method_not_allowed');
    } else {
        $csrf_input = $_POST['csrf_token'] ?? null;
        $csrf_input = is_string($csrf_input) ? $csrf_input : null;
        if (!verify_csrf_token($csrf_input)) {
            $delete_msg = meel_t('profile.manage_page.invalid_token');
        } else {
            $del_id = (int)$_POST['id'];
            $del_type = $_POST['type'];

            if ($del_type === 'video') {
                $result = handleDeleteVideo($del_id, $user_id, $conn);
            } elseif ($del_type === 'music') {
                $result = handleDeleteMusic($del_id, $user_id, $conn);
            } else {
                $result = ['success' => false, 'message' => meel_t('profile.manage_page.unknown_type')];
            }

            $delete_msg = $result['message'];
            if ($result['success']) {
                $total_video = $profileRepo->countVideo($user_id);
                $total_music = $profileRepo->countMusic($user_id);
            }
        }
    }
}
$active_tab = $_GET['tab'] ?? 'video';
if (!in_array($active_tab, ['video', 'music'])) $active_tab = 'video';
$page_size = 20;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $page_size;
$videos = [];
$music_list = [];
if ($active_tab === 'video') {
    $videos = $profileRepo->getVideosPaginated($user_id, $page_size, $offset);
    $total_items = $profileRepo->countVideo($user_id);
} else {
    $music_list = $profileRepo->getMusicPaginated($user_id, $page_size, $offset);
    $total_items = $profileRepo->countMusic($user_id);
}
$total_pages = max(1, ceil($total_items / $page_size));
$back_url = "../profile/" . urlencode($_SESSION['username']);
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= meel_te('profile.manage_page.meta_desc') ?>">
    <meta property="og:title" content="<?= meel_te('profile.manage_page.og_title') ?>">
    <meta property="og:description" content="<?= meel_te('profile.manage_page.og_desc') ?>">
    <title><?= meel_te('profile.manage_page.og_title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('video', '../assets/css/video'); ?>
    <link rel="stylesheet" href="../assets/css/profile/manage.css?v=<?= filemtime(__DIR__ . '/../assets/css/profile/manage.css') ?>">
</head>

<body class="text-gray-400 min-h-screen">
    <?php include __DIR__ . '/../partials/skip-link.php'; ?>
    <nav class="border-b border-white/[.04] bg-[#080a0f]/95 sticky top-0 z-50 backdrop-blur-md">
        <div class="w-full px-3 sm:px-6 h-14 flex items-center justify-between gap-2 sm:gap-4">
            <a href="<?= $back_url ?>" class="flex items-center gap-2 flex-shrink-0" title="<?= meel_te('profile.manage_page.back_profile') ?>">
                <img src="../assets/MEeL.png" class="w-7 h-7 bg-blue-600 rounded-lg flex items-center justify-center" title="<?= meel_te('profile.manage_page.logo_title') ?>">
                <span class="text-sm font-bold tracking-tight text-white uppercase hidden sm:block">
                    <?= meel_te('profile.manage_page.brand') ?><span class="text-blue-500"><?= meel_te('profile.manage_page.brand_accent') ?></span>
                </span>
            </a>
        </div>
    </nav>
    <main class="w-full max-w-6xl mx-auto px-4 sm:px-6 pt-6 pb-20">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
            <div>
                <div class="text-[9px] text-gray-700 uppercase tracking-[.25em] mb-1"><?= meel_te('profile.manage_page.dashboard') ?></div>
                <h1 class="text-2xl font-black text-white tracking-tight uppercase">
                    <span class="text-blue-500">@<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?></span>
                </h1>
            </div>
            <div class="stats-bar">
                <div class="stat-item stat-video">
                    <i data-lucide="play"></i>
                    <span><?= $total_video ?></span>
                    <span class="text-[9px] font-normal text-gray-600 uppercase"><?= meel_te('profile.manage_page.video') ?></span>
                </div>
                <div class="stat-item stat-music">
                    <i data-lucide="music"></i>
                    <span><?= $total_music ?></span>
                    <span class="text-[9px] font-normal text-gray-600 uppercase"><?= meel_te('profile.manage_page.music') ?></span>
                </div>
                <?php if ($cleaned_count > 0): ?>
                    <div class="stat-item text-green-500" title="<?= meel_te('profile.manage_page.cleaned_title') ?>">
                        <i data-lucide="trash-2"></i>
                        <span>+<?= $cleaned_count ?></span>
                        <span class="text-[9px] font-normal text-gray-600 uppercase"><?= meel_te('profile.manage_page.cleaned') ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!empty($delete_msg)): ?>
            <div class="alert-bar <?= strpos($delete_msg, 'berhasil') !== false || strpos($delete_msg, 'dibersihkan') !== false ? 'alert-success' : 'alert-error' ?>">
                <i data-lucide="<?= strpos($delete_msg, 'berhasil') !== false || strpos($delete_msg, 'dibersihkan') !== false ? 'check-circle' : 'alert-triangle' ?>" class="w-4 h-4 flex-shrink-0"></i>
                <?= htmlspecialchars($delete_msg) ?>
            </div>
        <?php endif; ?>
        <div class="manage-tabs mb-6 max-w-sm">
            <a href="?tab=video<?= isset($_GET['csrf_token']) ? '&csrf_token=' . urlencode($_GET['csrf_token']) : '' ?>"
                class="manage-tab <?= $active_tab === 'video' ? 'active-video' : '' ?>" title="<?= meel_te('profile.manage_page.manage_video_title') ?>">
                <i data-lucide="play" class="w-3.5 h-3.5 inline-block -ml-1 mr-1.5"></i>
                <?= meel_te('profile.manage_page.tab_video') ?>
            </a>
            <a href="?tab=music<?= isset($_GET['csrf_token']) ? '&csrf_token=' . urlencode($_GET['csrf_token']) : '' ?>"
                class="manage-tab <?= $active_tab === 'music' ? 'active-tab' : '' ?>" title="<?= meel_te('profile.manage_page.manage_music_title') ?>">
                <i data-lucide="music" class="w-3.5 h-3.5 inline-block -ml-1 mr-1.5"></i>
                <?= meel_te('profile.manage_page.tab_music') ?>
            </a>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
            <?php if ($active_tab === 'video'): ?>
                <?php if (!empty($videos)): ?>
                    <?php foreach ($videos as $v):
                        $thumb = !empty($v['thumbnail'])
                            ? video_thumbnail_url($v['thumbnail'], '../video/upload/thumbnail/', false)
                            : '';
                        if ($thumb === '') {
                            $thumb = '../assets/img/placeholder-video.svg';
                        }
                    ?>
                        <div class="content-card">
                            <a href="<?= base_url('/video/watch?v=' . (int)$v['id']) ?>" class="block card-thumb" title="<?= htmlspecialchars($v['title']) ?>">
                                <img src="<?= htmlspecialchars($thumb, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($v['title']) ?>" loading="lazy" width="640" height="360">
                            </a>
                            <div class="card-body">
                                <a href="<?= base_url('/video/watch?v=' . (int)$v['id']) ?>" class="card-title no-underline hover:text-red-400 transition-colors" title="<?= htmlspecialchars($v['title']) ?>">
                                    <?= htmlspecialchars($v['title']) ?>
                                </a>
                                <div class="card-meta">
                                    <span><?= number_format($v['views'] ?? 0) ?> <?= meel_te('profile.manage_page.views') ?></span>
                                    <span class="flex items-center gap-1 text-green-500/80">
                                        <i data-lucide="thumbs-up" class="w-3 h-3"></i>
                                        <?= number_format($v['likes'] ?? 0) ?>
                                    </span>
                                    <span class="flex items-center gap-1 text-red-500/80">
                                        <i data-lucide="thumbs-down" class="w-3 h-3"></i>
                                        <?= number_format($v['dislikes'] ?? 0) ?>
                                    </span>
                                    <span>•</span>
                                    <span><?= date('d M Y', strtotime($v['upload_date'])) ?></span>
                                </div>
                                <div class="flex gap-2 mt-3 pt-3 border-t border-white/[.04]">
                                    <a href="<?= base_url(($is_admin ? '/admin' : '/profile') . '/edit-video?id=' . (int)$v['id']) ?>"
                                        class="action-btn action-btn-edit" title="<?= meel_te('profile.manage_page.edit_video_title', ['title' => htmlspecialchars($v['title'])]) ?>">
                                        <i data-lucide="edit" class="w-3 h-3"></i> <?= meel_te('profile.manage_page.edit') ?>
                                    </a>
                                    <form method="POST" class="inline" action="">
                                        <input type="hidden" name="delete" value="1">
                                        <input type="hidden" name="type" value="video">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <input type="hidden" name="tab" value="<?= $active_tab ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <button type="submit"
                                            onclick="return confirmHapus(event, '<?= htmlspecialchars(addslashes($v['title']), ENT_QUOTES) ?>', 'video')"
                                            class="action-btn action-btn-delete" title="<?= meel_te('profile.manage_page.delete_video_title', ['title' => htmlspecialchars($v['title'])]) ?>">
                                            <i data-lucide="trash-2" class="w-3 h-3"></i> <?= meel_te('profile.manage_page.delete') ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i data-lucide="play" class="w-10 h-10 text-gray-700 mx-auto mb-4 block"></i>
                        <p><?= meel_te('profile.manage_page.no_videos') ?></p>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <?php if (!empty($music_list)): ?>
                    <?php foreach ($music_list as $m):
                        $thumb = !empty($m['thumbnail'])
                            ? music_thumbnail_url($m['thumbnail'], '../music/upload/thumbnail/')
                            : '../assets/img/placeholder-music.svg';
                    ?>
                        <div class="content-card">
                            <a href="<?= base_url('/music/watch?v=' . (int)$m['id']) ?>" class="block card-thumb" title="<?= htmlspecialchars($m['title']) ?>">
                                <img src="<?= htmlspecialchars($thumb, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($m['title']) ?>" loading="lazy" width="640" height="360">
                            </a>
                            <div class="card-body">
                                <a href="<?= base_url('/music/watch?v=' . (int)$m['id']) ?>" class="card-title no-underline hover:text-orange-400 transition-colors" title="<?= htmlspecialchars($m['title']) ?>">
                                    <?= htmlspecialchars($m['title']) ?>
                                </a>
                                <div class="card-meta">
                                    <span><?= htmlspecialchars(meel_music_artist($m['artist'] ?? null)) ?></span>
                                    <span>•</span>
                                    <span><?= number_format($m['views']) ?> <?= meel_te('profile.manage_page.views') ?></span>
                                    <span class="flex items-center gap-1 text-green-500/80">
                                        <i data-lucide="thumbs-up" class="w-3 h-3"></i>
                                        <?= number_format($m['likes']) ?>
                                    </span>
                                    <span class="flex items-center gap-1 text-red-500/80">
                                        <i data-lucide="thumbs-down" class="w-3 h-3"></i>
                                        <?= number_format($m['dislikes']) ?>
                                    </span>
                                </div>
                                <div class="flex gap-2 mt-3 pt-3 border-t border-white/[.04]">
                                    <a href="<?= base_url(($is_admin ? '/admin' : '/profile') . '/edit-music?id=' . (int)$m['id']) ?>"
                                        class="action-btn action-btn-edit" title="<?= meel_te('profile.manage_page.edit_music_title', ['title' => htmlspecialchars($m['title'])]) ?>">
                                        <i data-lucide="edit" class="w-3 h-3"></i> <?= meel_te('profile.manage_page.edit') ?>
                                    </a>
                                    <form method="POST" class="inline" action="">
                                        <input type="hidden" name="delete" value="1">
                                        <input type="hidden" name="type" value="music">
                                        <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                        <input type="hidden" name="tab" value="<?= $active_tab ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <button type="submit"
                                            onclick="return confirmHapus(event, '<?= htmlspecialchars(addslashes($m['title']), ENT_QUOTES) ?>', 'music')"
                                            class="action-btn action-btn-delete" title="<?= meel_te('profile.manage_page.delete_music_title', ['title' => htmlspecialchars($m['title'])]) ?>">
                                            <i data-lucide="trash-2" class="w-3 h-3"></i> <?= meel_te('profile.manage_page.delete') ?>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <i data-lucide="music" class="w-10 h-10 text-gray-700 mx-auto mb-4 block"></i>
                        <p><?= meel_te('profile.manage_page.no_music') ?></p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?tab=<?= $active_tab ?>&p=<?= $i ?>"
                        class="page-link <?= $i === $page ? 'active-page' : '' ?>" title="<?= meel_te('profile.manage_page.page_title', ['n' => $i]) ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    </main>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <script src="../assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>"></script>
    <script src="../assets/js/compatibilitas/script.min.js<?= meel_asset_version('assets/js/compatibilitas/script.min.js') ?>"></script>
    <script src="../assets/js/profile/manage.js?v=<?= filemtime(__DIR__ . '/../assets/js/profile/manage.js') ?>"></script>
</body>

</html>