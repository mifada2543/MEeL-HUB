<?php
require_once __DIR__ . '/../modules/core/helpers.php';
meel_boot_session();
include __DIR__ . '/../auth/config.php';
$semanticParam = (((defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== '')
        || (defined('MEEL_THUMBNAIL_EMBEDDING_URL') && MEEL_THUMBNAIL_EMBEDDING_URL !== ''))) ? '&semantic=1' : '';
require_once __DIR__ . '/../modules/core/CommentRenderer.php';
require_once __DIR__ . '/../controllers/api/WatchController.php';
require_once __DIR__ . '/cards.php';
$id = isset($_GET['v']) ? (int)$_GET['v'] : 0;
$startAt = isset($_GET['t']) ? max(0, (int)$_GET['t']) : 0;
$user_id = $_SESSION['user_id'] ?? null;
$ctrl = new VideoWatchController($conn, $user_id, $id);
if ($id > 0) {
    $status_stmt = $conn->prepare('SELECT encode_status, repair_request_status, user_id FROM video WHERE id = ?');
    if ($status_stmt) {
        $status_stmt->bind_param('i', $id);
        $status_stmt->execute();
        $status_row = $status_stmt->get_result()->fetch_assoc();
        $status_stmt->close();
        $is_admin = is_admin($conn);
        $is_owner = (int)($status_row['user_id'] ?? 0) === (int)$user_id;
        $repair_request_status = (string)($status_row['repair_request_status'] ?? 'idle');
        $repair_hidden = in_array($repair_request_status, ['pending', 'processing'], true);
        if (($status_row['encode_status'] ?? 'ok') !== 'ok') {
            $target = $is_admin
                ? base_url('/admin/verify-video?id=' . $id)
                : base_url('/err?code=denied');
            header('Location: ' . $target, true, 302);
            exit;
        }
        if ($repair_hidden && !$is_owner && !$is_admin) {
            header('Location: ' . base_url('/err?code=denied'), true, 302);
            exit;
        }
    }
}
$ctrl->handleRequest();
extract($ctrl->getViewData(), EXTR_SKIP);
if ($id > 0 && !empty($v['filename']) && function_exists('meel_register_stream_path')) {
    authorize_stream($id);
    meel_register_stream_path((string) $v['filename'], $id);
}
session_write_close();
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php
    $__thumb_name = basename(trim((string)($v['thumbnail'] ?? '')));
    $__thumb_path = video_thumbnail_url($__thumb_name, 'upload/thumbnail/', false);
    $__og_image = video_thumbnail_url($__thumb_name, base_url('/video/upload/thumbnail/'), false);
    if ($__og_image === '') {
        $__og_image = base_url('/assets/img/video0.webp');
    }
    if (!preg_match('#^https?://#i', $__og_image)) {
        $__og_image = detectProtocol() . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $__og_image;
    }

    $_META_TITLE = ($v['title'] ?? '') . ' | MEeL Video';
    $_META_DESC = meel_t('video.watch.meta_desc', ['title' => $v['title'] ?? '']);
    $_META_IMAGE = $__og_image;
    $_META_IMAGE_W = '1280';
    $_META_IMAGE_H = '720';
    $_META_TYPE = 'video.other';
    ?>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php if ($__thumb_path !== ''): ?>
    <link rel="preload" as="image" fetchpriority="high" href="<?= htmlspecialchars($__thumb_path, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="../assets/css/plyr.css<?= meel_asset_version('assets/css/plyr.css') ?>">
    <?php meel_css_links('video', '../assets/css/video'); ?>
    <link rel="stylesheet" href="../assets/css/video/watch/main.css<?= meel_asset_version('assets/css/video/watch/main.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/comment.css<?= meel_asset_version('assets/css/shared/comment.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/share-modal.css<?= meel_asset_version('assets/css/shared/share-modal.css') ?>">
    <script src="../assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>" defer></script>
    <?php if ($is_hls): ?>
    <script src="../assets/js/compatibilitas/hls.js<?= meel_asset_version('assets/js/compatibilitas/hls.js') ?>" defer></script>
    <?php endif; ?>
</head>

<body class="text-gray-400 min-h-screen">
<?php include __DIR__ . '/../partials/skip-link.php'; ?>
    <nav class="border-b border-white/[.04] sticky top-0 z-50">
        <div class="w-full px-4 sm:px-5 h-14 flex items-center justify-between gap-3">
            <a href="beranda" class="flex items-center gap-2 flex-shrink-0 px-3 py-2 rounded-xl transition-all" title="MEeL Video">
                <div class="w-6 h-6 sm:w-7 sm:h-7 rounded-lg flex items-center justify-center" style="background:var(--meel-red)">
                    <i data-lucide="play" class="nav-logo-icon w-3.5 h-3.5"></i>
                </div>
                <span class="text-sm font-bold tracking-tight text-white uppercase">
                    MEeL<span class="text-red-500">Video</span>
                </span>
            </a>
            <div id="navbar-search-wrap" class="flex-1 max-w-md flex items-center gap-2 min-w-0">
                <form id="v-search-form"
                    action="<?= htmlspecialchars(base_url('/search'), ENT_QUOTES, 'UTF-8') ?>"
                    method="get"
                    role="search"
                    hx-get="search?exclude=<?= $id ?><?= $semanticParam ?>"
                    hx-trigger="submit"
                    hx-target="#recommendation-column"
                    hx-indicator="#search-indicator"
                    hx-sync="this:abort"
                    class="flex flex-1 min-w-0 items-center gap-2">
                    <?php if ($semanticParam !== ''): ?>
                        <input type="hidden" name="semantic" value="1">
                    <?php endif; ?>
                    <div class="relative flex-1 min-w-0 group">
                        <i data-lucide="search" class="absolute left-3.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-300 group-focus-within:text-red-500 transition-colors"></i>
                        <input type="search"
                            id="v-search-watch"
                            name="search"
                            placeholder="<?= meel_te('video.search_other_placeholder') ?>"
                            class="w-full bg-white/[.04] border border-white/[.06] rounded-xl py-2 pl-9 pr-4 text-xs focus:outline-none focus:border-red-500/40 transition-all text-gray-300"
                            autocomplete="off"
                            enterkeyhint="search"
                            aria-label="<?= meel_te('video.search_aria') ?>"
                            title="<?= meel_te('video.search_title') ?>">
                        <div id="search-indicator" class="htmx-indicator absolute right-3.5 top-1/2 -translate-y-1/2">
                            <div class="animate-spin h-3 w-3 border-2 border-red-500 border-t-transparent rounded-full"></div>
                        </div>
                    </div>
                    <button id="v-search-btn" type="submit"
                        title="<?= meel_te('common.action.search') ?>"
                        class="h-11 px-3 py-2 bg-white/[.04] border border-white/[.06] rounded-xl text-[10px] font-bold uppercase text-gray-400 hover:text-red-400 hover:border-red-500/30 transition-all flex-shrink-0">
                        <?= meel_te('common.action.search') ?>
                    </button>
                </form>
            </div>
            <div class="flex items-center gap-3 text-[10px] font-bold uppercase tracking-wider flex-shrink-0">
                <button id="navbar-search-icon-btn" type="button"
                    aria-controls="mobile-search-overlay"
                    aria-expanded="false"
                    class="hidden items-center justify-center w-11 h-11 text-gray-400 hover:text-red-400 bg-white/[.04] hover:bg-white/[.08] rounded-xl transition-all"
                    title="<?= meel_te('common.action.search') ?>"
                    aria-label="<?= meel_te('video.search_aria') ?>">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </button>
                <?php include __DIR__ . '/../partials/nav.php'; ?>
            </div>
        </div>
    </nav>
    <div id="mobile-search-overlay" role="search" aria-label="<?= meel_te('video.search_aria') ?>">
        <button id="mobile-search-close" type="button" class="text-gray-600 flex-shrink-0 w-11 h-11 flex items-center justify-center" title="<?= meel_te('video.close_search') ?>" aria-label="<?= meel_te('video.close_search') ?>">
            <i data-lucide="arrow-left" class="w-5 h-5"></i>
        </button>
        <form id="v-mobile-search-form"
            action="<?= htmlspecialchars(base_url('/search'), ENT_QUOTES, 'UTF-8') ?>"
            method="get"
            role="search"
            hx-get="search?exclude=<?= $id ?><?= $semanticParam ?>"
            hx-trigger="submit"
            hx-target="#recommendation-column"
            hx-indicator="#mobile-search-indicator"
            hx-sync="this:abort"
            class="flex flex-1 min-w-0 items-center gap-2">
            <?php if ($semanticParam !== ''): ?>
                <input type="hidden" name="semantic" value="1">
            <?php endif; ?>
            <div class="relative flex-1 min-w-0">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-600"></i>
                <input type="search"
                    id="v-search-mobile"
                    name="search"
                    placeholder="<?= meel_te('video.search_placeholder') ?>"
                    class="w-full bg-white/[.06] border border-white/[.08] rounded-xl py-2.5 pl-9 pr-10 text-sm focus:outline-none focus:border-red-500/40 text-gray-300"
                    autocomplete="off"
                    enterkeyhint="search"
                    aria-label="<?= meel_te('video.search_aria') ?>">
                <div id="mobile-search-indicator" class="htmx-indicator absolute right-3 top-1/2 -translate-y-1/2">
                    <div class="animate-spin h-3 w-3 border-2 border-red-500 border-t-transparent rounded-full"></div>
                </div>
            </div>
            <button type="submit" class="w-11 h-11 flex items-center justify-center px-3 py-2.5 bg-white/[.04] border border-white/[.06] rounded-xl text-gray-400 hover:text-red-400 hover:border-red-500/30 transition-all flex-shrink-0" title="<?= meel_te('common.action.search') ?>" aria-label="<?= meel_te('common.action.search') ?>">
                <i data-lucide="search" class="w-4 h-4"></i>
            </button>
        </form>
    </div>
    <main id="app-content-grid" class="w-full pt-4 sm:pt-4 pb-20 flex flex-col lg:flex-row gap-4">
        <div id="left-column" class="flex-1 space-y-2 sm:space-y-3 px-4 sm:px-5">
            <div id="video-glow-container" class="relative w-full">
                <canvas id="video-glow-canvas" class="block"></canvas>
                <div id="main-video-wrapper" class="relative bg-black rounded-none sm:rounded-none overflow-hidden border-0 shadow-2xl w-full" data-video-aspect="1.7778" style="--meel-video-ar: 1.7778;">
                    <video id="main-video" playsinline controls preload="metadata"
                        poster="<?= htmlspecialchars($__thumb_path, ENT_QUOTES, 'UTF-8') ?>"
                        data-poster="<?= htmlspecialchars($__thumb_path, ENT_QUOTES, 'UTF-8') ?>"
                        data-src="<?= htmlspecialchars($video_src) ?>"
                        aria-label="<?= meel_te('video.watch.player_aria', ['title' => $v['title']]) ?>"
                        data-ishls="<?= $is_hls ? 'true' : 'false' ?>"
                        data-vtt="<?= htmlspecialchars($vtt_src ?? '') ?>"
                        class="w-full block">
                        <?php if (!$is_hls): ?>
                            <source src="<?= htmlspecialchars($video_src, ENT_QUOTES, 'UTF-8') ?>" type="video/mp4">
                        <?php endif; ?>
                        <?php if (!empty($vtt_src)): ?>
                            <track kind="metadata" src="<?= htmlspecialchars($vtt_src, ENT_QUOTES, 'UTF-8') ?>" default>
                        <?php endif; ?>
                        <?php foreach (($subtitles ?? []) as $_sub): ?>
                            <track kind="captions" src="<?= htmlspecialchars($_sub['src']) ?>"
                                srclang="<?= htmlspecialchars($_sub['lang']) ?>"
                                label="<?= htmlspecialchars($_sub['label']) ?>">
                        <?php endforeach; ?>
                    </video>
                    <div id="resume-modal" class="hidden" role="dialog" aria-modal="true"
                        aria-labelledby="resume-modal-title" aria-describedby="resume-countdown">
                        <div class="bg-[#141820] border border-red-600/25 border-t-2 border-t-red-600 rounded-2xl text-center">
                            <div id="resume-modal-title"
                                class="font-black text-white uppercase tracking-wider mb-2"><?= meel_te('video.resume.title') ?></div>
                            <div class="text-[10px] text-gray-400 uppercase tracking-widest mb-1">
                                <?= meel_te('video.resume.minute') ?> <span id="resume-time" class="text-red-400 font-mono">0:00</span>
                            </div>
                            <p id="resume-countdown" class="text-[10px] text-gray-300 italic mb-5"><?= meel_te('video.resume.auto') ?></p>
                            <div class="flex gap-2">
                                <button id="btn-resume"
                                    class="flex-1 bg-red-600 hover:bg-red-500 text-white font-black uppercase tracking-wider rounded-xl transition-all border-none cursor-pointer"
                                    title="<?= meel_te('video.resume.resume_title') ?>">
                                    <?= meel_te('video.resume.resume') ?>
                                </button>
                                <button id="btn-restart"
                                    class="flex-1 bg-white/5 hover:bg-white/10 text-gray-400 font-black uppercase tracking-wider rounded-xl border border-white/10 cursor-pointer transition-all"
                                    title="<?= meel_te('video.resume.restart_title') ?>">
                                    <?= meel_te('video.resume.restart') ?>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div id="watch-details-wrapper" class="space-y-2 sm:space-y-3">
                <div id="video-info" class=" rounded-xl sm:rounded-2xl px-4 sm:px-6 pb-2 sm:pb-3 flex flex-col gap-4">
                    <div class="video-title w-full text-2xl font-bold text-white" id="main-video-title" title="<?= htmlspecialchars($v['title']) ?>"><?= htmlspecialchars($v['title']) ?></div>
                    <?php
                    $can_edit = $is_logged_in && (
                        ($_SESSION['role'] ?? '') === 'admin' ||
                        (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === (int)($v['user_id'] ?? -1))
                    );
                    if ($can_edit): ?>
                        <div class="flex gap-2">
                            <?php $edit_url = base_url((($_SESSION['role'] ?? '') === 'admin' ? '/admin' : '/profile') . '/edit-video?id=' . (int)$id); ?>
                            <a href="<?= $edit_url ?>" title="<?= meel_te('video.edit') ?>" class="flex items-center gap-1.5 px-3 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider transition-all bg-red-600/10 border border-red-600/20 text-red-400 hover:bg-red-600 hover:text-white no-underline">
                                <i data-lucide="edit" class="w-3.5 h-3.5"></i> <?= meel_te('video.edit') ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="h-px bg-white/[.04]"></div>
                <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <a href="../profile/<?= urlencode($v['uploader']) ?>"
                            class="w-10 h-10 rounded-full overflow-hidden border border-red-600/25 flex-shrink-0 block"
                            aria-label="<?= meel_te('video.watch.view_profile', ['username' => $v['uploader']]) ?>">
                            <?php if (!empty($v['uploader_pfp'])): ?>
                                <img src="<?= htmlspecialchars(meel_profile_image_url($v['uploader_pfp'] ?? '', '../profile/upload/'), ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-cover" alt="<?= meel_te('video.watch.uploader_pfp', ['username' => $v['uploader']]) ?>">
                            <?php else: ?>
                                <div class="w-full h-full bg-gradient-to-br from-red-600 to-red-900 flex items-center justify-center text-white text-sm font-bold">
                                    <?= strtoupper(substr($v['uploader'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        </a>
                        <div>
                            <a href="../profile/<?= urlencode($v['uploader']) ?>"
                                id="main-video-uploader"
                                class="text-[10px] font-black uppercase tracking-widest text-red-400 hover:underline block leading-tight">
                                <?= htmlspecialchars($v['uploader']) ?>
                            </a>
                            <div class="text-[10px] text-gray-300 mt-0.5">
                                <?= meel_t_plural('video.card.views', (int)($v['views'] ?? 0), ['n' => number_format($v['views'] ?? 0)]) ?> &nbsp;•&nbsp; <?= time_ago($v['upload_date']) ?>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <button type="button" id="meel-share-btn"
                            class="flex items-center gap-1.5 px-3 sm:px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider transition-all bg-gray-800/50 border border-white/[.05] text-gray-400 hover:bg-gray-700 hover:text-gray-300 cursor-pointer"
                            title="<?= meel_te('video.share.title_attr') ?>">
                            <i data-lucide="share-2" class="w-3.5 h-3.5"></i> <?= meel_te('video.share.button') ?>
                        </button>
                        <?php if (isset($_SESSION['username'])): ?>
                            <a href="../transcode?id=<?= $id ?>"
                                class="flex items-center gap-1.5 px-3 sm:px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider transition-all bg-gray-800/50 border border-white/[.05] text-gray-400 hover:bg-gray-700 hover:text-gray-300 no-underline"
                                title="<?= meel_te('video.watch.download_audio_title') ?>">
                                <i data-lucide="download" class="w-3.5 h-3.5"></i> <?= meel_te('video.watch.audio') ?>
                            </a>
                            <?php
                            $like_dislike_media_id = $id;
                            $like_dislike_media_type = 'video';
                            $like_dislike_state = $user_interaction;
                            $like_dislike_likes = (int) ($v['likes'] ?? 0);
                            $like_dislike_dislikes = (int) ($v['dislikes'] ?? 0);
                            include __DIR__ . '/../partials/like_dislike.php';
                            ?>
                        <?php endif; ?>
                    </div>
                </div> <?php if (!empty($v['description'])): ?>
                    <div class="bg-[#0d1017] border border-white/[.06] rounded-xl sm:rounded-2xl p-4 sm:p-6" id="desc-wrapper">
                        <div class="text-[10px] font-bold uppercase tracking-[.25em] text-gray-300 mb-3 flex items-center gap-2">
                            <i data-lucide="align-left" class="w-3.5 h-3.5 text-red-500"></i> <?= meel_te('video.watch.description') ?>
                        </div>
                        <div class="relative">
                            <p id="desc-text" class="text-sm text-gray-400 leading-relaxed break-words whitespace-pre-wrap line-clamp-2 transition-all duration-300"><?= htmlspecialchars($v['description']) ?></p>
                        </div> <button id="btn-read-more" onclick="toggleDescription()" class="mt-3 text-[10px] font-bold uppercase tracking-wider text-red-500 hover:text-red-400 transition-colors cursor-pointer border-none bg-transparent p-0 hidden" title="<?= meel_te('video.watch.read_more_title') ?>">
                            <?= meel_te('video.watch.read_more') ?>
                        </button>
                    </div>
                    <script>
                        requestAnimationFrame(function() {
                            var d = document.getElementById('desc-text'),
                                b = document.getElementById('btn-read-more');
                            if (d && b && d.scrollHeight > d.clientHeight) b.classList.remove('hidden');
                        });
                    </script>
                <?php endif; ?>
                <?php if ($is_logged_in): ?>
                    <section class="bg-[#0d1017] border border-white/[.06] rounded-xl sm:rounded-2xl overflow-hidden" id="comment-section">
                        <button type="button" id="comment-toggle" onclick="toggleCommentSection()" aria-expanded="false"
                            class="w-full px-4 sm:px-6 py-4 border-b border-white/[.04] bg-black/10 flex items-center gap-2 cursor-pointer hover:bg-white/[.08] transition-colors text-left"
                            title="<?= meel_te('video.comment.toggle') ?>">
                            <i data-lucide="message-square" class="w-3.5 h-3.5 text-red-500"></i>
                            <span class="text-[10px] font-bold uppercase tracking-[.25em] text-gray-300"><?= meel_te('video.comment.heading') ?></span>
                            <i data-lucide="chevron-up" id="comment-chevron-open" class="w-3.5 h-3.5 ml-auto text-gray-400 hidden"></i>
                            <i data-lucide="chevron-down" id="comment-chevron-closed" class="w-3.5 h-3.5 ml-auto text-gray-400"></i>
                        </button>
                        <div id="comment-preview" class="px-4 sm:px-6 py-3">
                            <?php
                            $preview = comment_preview($comments_grouped ?? []);
                            $preview_items = $preview['items'];
                            ?>
                            <div id="comment-preview-text" class="space-y-1 text-sm text-gray-400 <?= empty($preview_items) ? 'italic' : '' ?>">
                                <?php if (empty($preview_items)): ?>
                                    <span><?= meel_te('video.comment.first') ?></span>
                                <?php else: foreach ($preview_items as $_pc): ?>
                                    <div class="line-clamp-1"
                                        title="<?= htmlspecialchars('@' . ($_pc['username'] ?? meel_t('common.role.guest')) . ': ' . preg_replace('/\s+/', ' ', (string)($_pc['comment'] ?? '')), ENT_QUOTES) ?>">
                                        <span class="font-bold text-red-400">@<?= htmlspecialchars($_pc['username'] ?? meel_t('common.role.guest')) ?></span>: <?= htmlspecialchars(preg_replace('/\s+/', ' ', (string)($_pc['comment'] ?? ''))) ?>
                                    </div>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        <div id="comment-body">
                            <div class="p-4 sm:p-6">
                                <div id="comment-alert"></div>
                            <form action="<?= base_url('/video/watch?v=' . (int)$id) ?>" method="post" class="mb-6"
                                hx-post="../api/comment"
                                hx-target="#comment-list"
                                hx-swap="innerHTML"
                                hx-vals='{"id":"<?= $id ?>","media_type":"video"}'
                                hx-on::after-request="if (event.detail.successful) { this.reset(); document.getElementById('comment-alert')?.replaceChildren(); var l=document.getElementById('comment-list'); if (l) l.scrollTop = l.scrollHeight; }">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <textarea name="comments"
                                    class="w-full bg-black/25 border border-white/[.06] rounded-xl p-3 sm:p-4 text-sm text-gray-300 focus:outline-none focus:border-red-500/40 min-h-[80px] resize-y transition-all"
                                    placeholder="<?= meel_te('video.comment.placeholder') ?>" required></textarea>
                                <div class="flex justify-end mt-2">
                                    <button name="send"
                                        class="bg-red-600 hover:bg-red-500 text-white text-[10px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl transition-all border-none cursor-pointer"
                                        title="<?= meel_te('video.comment.send_title') ?>">
                                        <?= meel_te('video.comment.send') ?>
                                    </button>
                                </div>
                            </form>
                            <div id="comment-list" class="space-y-1 max-h-[500px] overflow-y-auto pr-1">
                                <?php
                                $GLOBALS['uploader_id'] = (int)($v['user_id'] ?? 0);
                                if (empty($comments_grouped)) {
                                    render_comment_empty_state('video');
                                } else {
                                    render_comments(0, $comments_grouped, 0, 'video');
                                }
                                ?>
                                </div>
                            </div>
                        </div>
                    </section>
                    <script>document.getElementById('comment-body')?.classList.add('collapsed');</script>
                    <noscript><style>#comment-preview{display:none}</style></noscript>
                <?php endif; ?>
            </div>
        </div>
        <div id="recommendation-wrapper" class="w-full lg:w-80 flex-shrink-0 space-y-4 px-4 sm:px-5 lg:px-0">
            <div class="text-[9px] text-gray-300 uppercase tracking-[.25em] px-1 flex items-center gap-2 min-w-0" id="rec-title">
                <i data-lucide="play-circle" class="w-3 h-3 text-red-500 flex-shrink-0"></i>
                <span id="rec-title-text" class="truncate" title="<?= meel_te('video.recommendations') ?>"><?= meel_te('video.recommendations') ?></span>
            </div>
            <div id="recommendation-column" class="grid grid-cols-2 lg:grid-cols-1 gap-3 lg:gap-0 lg:space-y-1">
                <?php $rekom_count = $rekom->num_rows; ?>
                <?php while ($r = $rekom->fetch_assoc()):
                    meel_render_video_rec_card($r);
                endwhile; ?>
                <?php if ($rekom_count >= 15): ?>
                    <div class="py-3 text-center rec-sentinel"
                        hx-get="search?exclude=<?= (int)$id ?>&offset=15&sidebar=1"
                        hx-swap="outerHTML"
                        hx-trigger="revealed"
                        hx-indicator="#search-indicator">
                        <div class="rec-spinner animate-spin h-3 w-3 border-2 border-red-500 border-t-transparent rounded-full mx-auto"></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <div id="meel-share-modal" class="hidden" role="dialog" aria-modal="true" aria-labelledby="meel-share-title">
        <div class="meel-share-card">
            <div class="meel-share-head">
                <div id="meel-share-title" class="meel-share-title"><?= meel_te('video.share.button') ?></div>
                <button type="button" id="meel-share-close" class="meel-share-close" aria-label="<?= meel_te('common.action.close') ?>">&times;</button>
            </div>
            <div class="meel-share-preview">
                <img id="meel-share-thumb" src="<?= htmlspecialchars($__og_image, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                <span class="meel-share-title-text"><?= htmlspecialchars($v['title'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="meel-share-uploader">
                <div class="meel-share-avatar" id="meel-share-avatar" aria-hidden="true"><img id="meel-share-avatar-img" src="<?= htmlspecialchars(!empty($v['uploader_pfp']) ? meel_profile_image_url($v['uploader_pfp'], '../profile/upload/') : '../profile/upload/default_avatar.png', ENT_QUOTES, 'UTF-8') ?>" alt="" onerror="this.onerror=null;this.src='../profile/upload/default_avatar.png'"></div>
                <div class="meel-share-uploader-name"><?= htmlspecialchars($v['uploader'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="meel-share-row">
                <input type="text" id="meel-share-url" readonly value="" aria-label="<?= meel_te('video.share.link_aria') ?>">
                <button type="button" id="meel-share-copy"><?= meel_te('video.share.copy') ?></button>
            </div>
            <label class="meel-share-check">
                <input type="checkbox" id="meel-share-t">
                <span><?= meel_te('video.share.start_at') ?></span>
                <input type="text" id="meel-share-t-time" value="0:00" inputmode="numeric" autocomplete="off" aria-label="<?= meel_te('video.share.start_time_aria') ?>">
            </label>
            <div class="meel-share-soc-row">
                <a class="meel-share-soc" data-net="whatsapp" href="#" target="_blank" rel="noopener"><i data-lucide="message-circle" class="w-3.5 h-3.5"></i> WhatsApp</a>
                <a class="meel-share-soc" data-net="twitter" href="#" target="_blank" rel="noopener"><i data-lucide="twitter" class="w-3.5 h-3.5"></i> X</a>
                <a class="meel-share-soc" data-net="facebook" href="#" target="_blank" rel="noopener"><i data-lucide="facebook" class="w-3.5 h-3.5"></i> Facebook</a>
                <a class="meel-share-soc" data-net="reddit" href="#" target="_blank" rel="noopener"><i data-lucide="message-square" class="w-3.5 h-3.5"></i> Reddit</a>
                <a class="meel-share-soc" data-net="telegram" href="#" target="_blank" rel="noopener"><i data-lucide="send" class="w-3.5 h-3.5"></i> Telegram</a>
            </div>
            <div id="meel-share-toast" class="meel-share-toast" role="status" aria-live="polite"></div>
        </div>
    </div>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <script src="../assets/js/shared/media-session.js<?= meel_asset_version('assets/js/shared/media-session.js') ?>"></script>
    <script src="../assets/js/shared/head-meta.js<?= meel_asset_version('assets/js/shared/head-meta.js') ?>"></script>
    <script src="../assets/js/shared/recovery-manager.js<?= meel_asset_version('assets/js/shared/recovery-manager.js') ?>"></script>
    <script src="../assets/js/compatibilitas/plyr.min.js<?= meel_asset_version('assets/js/compatibilitas/plyr.min.js') ?>"></script>
    <script>
        window.playerConfig = <?= json_encode([
                                    'videoSrc' => $video_src,
                                    'isHls' => (bool)$is_hls,
                                    'vttSrc' => $vtt_src ?? '',
                                                        'id' => (int)$id,
                                    'title' => $v['title'] ?? '',
                                    'uploader' => $v['uploader'] ?? '',
                                    'uploaderPfp' => (!empty($v['uploader_pfp']) ? meel_profile_image_url($v['uploader_pfp'], '../profile/upload/') : ''),
                                    'thumbnail' => $__og_image,
                                    'startAt' => $startAt
                                ]); ?>;
    </script>
    <script>
        (function () {
            var wrapper = document.getElementById('main-video-wrapper');
            var video = document.getElementById('main-video');
            if (!wrapper || !video) return;
            function applyIntrinsicRatio() {
                var w = video.videoWidth;
                var h = video.videoHeight;
                if (!w || !h) return;
                var ratio = w / h;
                if (!(ratio > 0.2 && ratio < 5)) return;
                wrapper.style.setProperty('--meel-video-ar', w + ' / ' + h);
                wrapper.style.removeProperty('aspect-ratio');
                wrapper.setAttribute('data-video-aspect', ratio.toFixed(4));
            }
            video.addEventListener('loadedmetadata', applyIntrinsicRatio);
            if (video.readyState >= 1) applyIntrinsicRatio();
        })();
    </script>
    <script src="../assets/js/shared/state-keys.js<?= meel_asset_version('assets/js/shared/state-keys.js') ?>"></script>
    <script src="../assets/js/shared/video-mini-state.js<?= meel_asset_version('assets/js/shared/video-mini-state.js') ?>"></script>
    <script src="../assets/js/shared/keyboard.js<?= meel_asset_version('assets/js/shared/keyboard.js') ?>"></script>
    <script src="../assets/js/shared/temp-index.js<?= meel_asset_version('assets/js/shared/temp-index.js') ?>"></script>
    <script src="../assets/js/shared/plyr-config.js<?= meel_asset_version('assets/js/shared/plyr-config.js') ?>"></script>
    <script src="../assets/js/shared/format-time.js<?= meel_asset_version('assets/js/shared/format-time.js') ?>"></script>
    <script src="../assets/js/shared/resume-modal.js<?= meel_asset_version('assets/js/shared/resume-modal.js') ?>"></script>
    <script src="../assets/js/shared/share-modal.js<?= meel_asset_version('assets/js/shared/share-modal.js') ?>"></script>
    <script src="../assets/js/shared/mini-player-popstate.js<?= meel_asset_version('assets/js/shared/mini-player-popstate.js') ?>"></script>
    <script src="../assets/js/video/watch/main.js<?= meel_asset_dir_version('assets/js/video/watch') ?>"></script>
    <script src="../assets/js/shared/comment.js<?= meel_asset_version('assets/js/shared/comment.js') ?>"></script>
    <script src="../assets/js/shared/htmx-lucide.js<?= meel_asset_version('assets/js/shared/htmx-lucide.js') ?>"></script>
    <script src="../assets/js/shared/sentinel-retry.js<?= meel_asset_version('assets/js/shared/sentinel-retry.js') ?>"></script>
    <script src="../assets/js/video/watch/search.js?v=<?= filemtime(__DIR__ . '/../assets/js/video/watch/search.js') ?>"></script>
    <script>
        document.addEventListener('htmx:beforeRequest', function(e) {
            var form = e.target.closest ? e.target.closest('#v-search-form, #v-mobile-search-form') : null;
            if (!form) return;
            var input = form.querySelector('input[type="search"]');
            var query = (input ? input.value : '').trim();
            var titleEl = document.getElementById('rec-title-text');
            if (!titleEl) return;
            if (query.length > 0) {
                var label = <?= json_encode(meel_t('video.search_results_prefix')) ?> + query + '\u201d';
                titleEl.textContent = label;
                titleEl.title = label;
            } else {
                titleEl.textContent = <?= json_encode(meel_t('video.recommendations')) ?>;
                titleEl.title = <?= json_encode(meel_t('video.recommendations')) ?>;
            }
        });
    </script>
    <script>
        document.addEventListener('htmx:afterRequest', function (e) {
            var col = document.getElementById('recommendation-column');
            if (!col) return;
            var seen = new Set();
            col.querySelectorAll('[data-id]').forEach(function (el) {
                var key = el.getAttribute('data-id');
                if (seen.has(key)) el.remove(); else seen.add(key);
            });
            var form = e.target.closest ? e.target.closest('#v-mobile-search-form') : null;
            if (form && e.detail && e.detail.successful) {
                var overlay = document.getElementById('mobile-search-overlay');
                if (overlay) overlay.classList.remove('open');
                var trigger = document.getElementById('navbar-search-icon-btn');
                if (trigger) trigger.setAttribute('aria-expanded', 'false');
                if (window.matchMedia('(max-width: 1023px)').matches) {
                    var wrapper = document.getElementById('recommendation-wrapper');
                    if (wrapper) wrapper.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    </script>
</body>

</html>
<!-- reference build: MEeL-C4H9NO2 [4a9c63ceeb4312a5] -->
