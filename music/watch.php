<?php
require_once __DIR__ . '/../modules/core/helpers.php';
meel_boot_session();
include __DIR__ . '/../auth/config.php';
$semanticParam = (defined('MEEL_EMBEDDING_URL') && MEEL_EMBEDDING_URL !== '') ? '&semantic=1' : '';
require_once __DIR__ . '/../modules/core/CommentRenderer.php';
require_once __DIR__ . '/../modules/media/MediaLibrary.php';
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/../controllers/api/WatchController.php';
$id = isset($_GET['v']) ? (int)$_GET['v'] : 0;
$user_id = $_SESSION['user_id'] ?? null;
$startAt = isset($_GET['t']) ? max(0, (int)$_GET['t']) : 0;
$playlist_id = isset($_GET['playlist_id']) ? (int)$_GET['playlist_id'] : 0;
authorize_stream($id);
$ctrl = new MusicWatchController($conn, $user_id, $id, $playlist_id);
$ctrl->handleRequest();
extract($ctrl->getViewData(), EXTR_SKIP);
$has_lyrics = !empty($lyrics);
$is_owner = $is_logged_in && (int)$_SESSION['user_id'] === (int)($v['user_id'] ?? -1);
$show_lyric_btn = $has_lyrics || ($is_owner && !$has_lyrics);
$lyric_btn_text = $has_lyrics ? meel_t('music.watch.lyrics') : meel_t('music.watch.add_lyrics');
$lyric_btn_action = $has_lyrics ? 'openKaraoke()' : "location.href='" . base_url("/profile/lrc-editor?id=$id") . "'";
$lyric_btn_icon = $has_lyrics ? 'mic' : 'plus';
session_write_close();
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <?php
    $__thumb_raw = music_thumbnail_url($v['thumbnail']);
    $__og_image = str_starts_with($__thumb_raw, '../')
        ? base_url('/' . ltrim(substr($__thumb_raw, 3), '/'))
        : base_url('/music/' . ltrim($__thumb_raw, '/'));
    if (!preg_match('#^https?://#i', $__og_image)) {
        $__og_image = detectProtocol() . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $__og_image;
    }
    $_META_TITLE = $v['title'] . ' — MEeL Music';
    $_META_DESC = meel_t('music.watch.meta_desc', ['title' => $v['title'], 'artist' => meel_music_artist($v['artist'] ?? null)]);
    $_META_IMAGE = $__og_image;
    $_META_IMAGE_W = '512';
    $_META_IMAGE_H = '512';
    $_META_TYPE = 'music.song';
    ?>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'); ?>
    <link rel="preconnect" href="<?= $base_url ?>/" crossorigin>
    <link rel="stylesheet" href="../assets/css/plyr.css<?= meel_asset_version('assets/css/plyr.css') ?>">
    <?php meel_css_links('music', '../assets/css/music'); ?>
    <link rel="stylesheet" href="../assets/css/shared/comment.css<?= meel_asset_version('assets/css/shared/comment.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/share-modal.css<?= meel_asset_version('assets/css/shared/share-modal.css') ?>">
    <script src="../assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>" defer></script>
    <script src="../assets/js/shared/htmx-lucide.js?v=<?= meel_asset_version('assets/js/shared/htmx-lucide.js') ?>"></script>
</head>
<body class="text-gray-400 min-h-screen">
    <?php include __DIR__ . '/../partials/skip-link.php'; ?>
    <nav class="border-b border-white/[.04] bg-[#080a0f]/95 sticky top-0 z-50 backdrop-blur-md">
        <div class="w-full px-4 sm:px-5 h-14 flex items-center justify-between gap-3">
            <a href="beranda" class="flex items-center gap-2 flex-shrink-0" title="MEeL Music">
                <div class="w-6 h-6 sm:w-7 sm:h-7 rounded-lg flex items-center justify-center" style="background:var(--meel-orange)">
                    <i data-lucide="music" class="nav-logo-icon w-3.5 h-3.5"></i>
                </div>
                <span class="text-sm font-bold tracking-tight text-white uppercase">
                    MEeL<span class="text-orange-500"><?= meel_te('music.brand') ?></span>
                </span>
            </a>
            <div id="music-search-wrap" class="flex flex-1 max-w-sm min-w-0 items-center gap-2">
                <form id="m-search-form"
                    action="<?= htmlspecialchars(base_url('/search'), ENT_QUOTES, 'UTF-8') ?>"
                    method="get"
                    role="search"
                    hx-get="search?exclude=<?= $id ?><?= $semanticParam ?>"
                    hx-trigger="submit"
                    hx-target="#music-recommendation-column"
                    hx-indicator="#music-search-indicator"
                    hx-sync="this:abort"
                    class="flex flex-1 min-w-0 items-center gap-2">
                    <?php if ($semanticParam !== ''): ?>
                        <input type="hidden" name="semantic" value="1">
                    <?php endif; ?>
                    <div class="relative flex-1 min-w-0 group">
                        <i data-lucide="search" class="absolute left-3.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-600 group-focus-within:text-orange-500 transition-colors"></i>
                        <input type="search"
                            id="m-search-watch"
                            name="search"
                            placeholder="<?= meel_te('music.watch.search_placeholder') ?>"
                            class="w-full bg-white/[.04] border border-white/[.06] rounded-xl py-2 pl-9 pr-4 text-xs focus:outline-none focus:border-orange-500/40 transition-all text-gray-300"
                            autocomplete="off"
                            enterkeyhint="search"
                            aria-label="<?= meel_te('music.search_title') ?>">
                        <div id="music-search-indicator" class="htmx-indicator absolute right-3.5 top-1/2 -translate-y-1/2">
                            <div class="animate-spin h-3 w-3 border-2 border-orange-500 border-t-transparent rounded-full"></div>
                        </div>
                    </div>
                    <button id="m-search-btn" type="submit"
                        title="<?= meel_te('common.action.search') ?>"
                        class="h-11 px-3 py-2 bg-white/[.04] border border-white/[.06] rounded-xl text-[10px] font-bold uppercase text-gray-400 hover:text-orange-500 hover:border-orange-500/30 transition-all flex-shrink-0">
                        <?= meel_te('common.action.search') ?>
                    </button>
                </form>
            </div>
            <button id="music-search-icon-btn" type="button"
                aria-controls="music-search-wrap"
                aria-expanded="false"
                class="hidden items-center justify-center w-11 h-11 text-gray-400 hover:text-orange-400 bg-white/[.04] hover:bg-white/[.08] rounded-xl transition-all flex-shrink-0"
                title="<?= meel_te('common.action.search') ?>"
                aria-label="<?= meel_te('music.search_title') ?>">
                <i data-lucide="search" class="w-4 h-4"></i>
            </button>
            <div class="flex items-center gap-3 text-[10px] font-bold uppercase tracking-wider flex-shrink-0">
                <?php include __DIR__ . '/../partials/nav.php'; ?>
            </div>
        </div>
    </nav>
    <main id="main-content" tabindex="-1" class="w-full pt-4 sm:pt-8 pb-20 flex flex-col lg:flex-row gap-4 focus:outline-none">
        <div class="flex-1 min-w-0 space-y-5 px-4 sm:px-5">
            <div id="player-container" class="bg-[#0d1017] border-0 rounded-none sm:rounded-none overflow-hidden relative">
                <div id="resume-modal" class="hidden rounded-xl sm:rounded-2xl" role="dialog" aria-modal="true"
                    aria-labelledby="resume-modal-title" aria-describedby="resume-countdown">
                    <div class="bg-[#141820] border border-orange-500/25 border-t-2 border-t-orange-500 rounded-2xl text-center">
                        <div class="bg-orange-500/10 rounded-full flex items-center justify-center mx-auto mb-3" style="width:clamp(36px,8cqw,56px);height:clamp(36px,8cqw,56px)">
                            <i data-lucide="play-circle" class="text-orange-500" style="width:clamp(18px,4cqw,28px);height:clamp(18px,4cqw,28px)"></i>
                        </div>
                        <div id="resume-modal-title" class="font-black text-white uppercase tracking-wider mb-2"><?= meel_te('music.watch.resume_title') ?></div>
                        <div class="text-[10px] text-gray-400 uppercase tracking-widest mb-4">
                            <?= meel_te('music.watch.minute') ?> <span id="resume-time" class="text-orange-400 font-mono">0:00</span>
                        </div>
                        <div class="flex gap-2">
                            <button id="btn-resume" class="flex-1 bg-orange-500 hover:bg-orange-400 text-black font-black uppercase tracking-wider rounded-xl transition-all border-none cursor-pointer">
                                <?= meel_te('music.watch.resume') ?>
                            </button>
                            <button id="btn-restart" class="flex-1 bg-white/5 hover:bg-white/10 text-gray-400 font-black uppercase tracking-wider rounded-xl border border-white/10 cursor-pointer transition-all">
                                <?= meel_te('music.watch.restart') ?>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row gap-5 p-4 sm:p-6 border-b border-white/[.04]">
                    <div class="flex-shrink-0 flex items-center justify-center sm:justify-start">
                        <div class="vinyl-spin vinyl-disc" onclick="event.stopPropagation();(window.goBackToLibrary ? window.goBackToLibrary() : window.toggleMiniPlayer?.())" style="cursor:pointer" title="<?= meel_te('music.watch.mini_title') ?>">
                            <img src="<?= htmlspecialchars(music_thumbnail_url($v['thumbnail'])) ?>" alt="<?= meel_te('music.watch.cover_alt', ['title' => $v['title']]) ?>" width="512" height="512" class="w-full h-full object-cover" fetchpriority="high" decoding="async">
                        </div>
                    </div>
                    <div class="flex-1 min-w-0 flex flex-col justify-center gap-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div class="text-center sm:text-left flex-1 min-w-0">
                                <div class="track-title truncate" title="<?= htmlspecialchars($v['title']) ?>"><?= htmlspecialchars($v['title']) ?></div>
                                <a href="beranda?artist=<?= urlencode(meel_music_artist($v['artist'] ?? null)) ?>"
                                    class="text-orange-400 font-bold text-sm uppercase tracking-widest hover:underline block mt-2 truncate">
                                    <?= htmlspecialchars(meel_music_artist($v['artist'] ?? null)) ?>
                                </a>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 flex-wrap justify-center sm:justify-start">
                            <span class="text-[10px] font-bold uppercase tracking-wider px-3 py-1 rounded-lg bg-orange-500/10 border border-orange-500/20 text-orange-400"
                                title="<?= htmlspecialchars($deskripsi) ?>">
                                <?= htmlspecialchars($fmt_label, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span class="text-[10px] font-bold px-3 py-1 rounded-lg bg-green-500/8 border border-green-500/15 text-green-400 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-green-400 animate-pulse"></span>
                                <span id="realtime-bitrate">0</span> kbps
                            </span>
                            <button id="btn-loop" onclick="toggleLoop()" class="bg-gray-800 text-gray-400 flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider px-3 py-1 rounded-lg border border-transparent transition-all cursor-pointer">
                                <i data-lucide="repeat" class="w-3 h-3"></i>
                                <span id="loop-text"><?= meel_te('music.watch.loop_off') ?></span>
                            </button>
                            <button id="btn-vis" onclick="toggleVisualizer()" class="bg-gray-800 text-gray-400 flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider px-3 py-1 rounded-lg border border-transparent transition-all cursor-pointer">
                                <i data-lucide="activity" class="w-3 h-3"></i>
                                <span id="vis-text"><?= meel_te('music.watch.vis_on') ?></span>
                            </button>
                            <button id="btn-eq" onclick="toggleEqualizer()"
                                class="bg-gray-800 text-gray-400 flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider px-3 py-1 rounded-lg border border-transparent transition-all cursor-pointer">
                                <i data-lucide="sliders-horizontal" class="w-3 h-3"></i>
                                <span id="eq-text"><?= meel_te('music.watch.eq_off') ?></span>
                            </button>
                            <?php if ($show_lyric_btn): ?>
                            <button id="btn-karaoke" onclick="<?= htmlspecialchars($lyric_btn_action) ?>" class="bg-gray-800 text-gray-400 flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider px-3 py-1 rounded-lg border border-transparent transition-all cursor-pointer">
                                <i data-lucide="<?= $lyric_btn_icon ?>" class="w-3 h-3"></i>
                                <?= $lyric_btn_text ?>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div id="cava-container" class="hidden w-full sm:flex-1 sm:min-w-[160px] bg-black/20 border border-white/[.04] rounded-xl sm:rounded-xl p-2 sm:p-3 items-end justify-center gap-[2px]"></div>
                </div>
                <div id="eq-container" class="px-4 sm:px-6 py-4 border-t border-white/[.04] bg-black/10 hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="text-[10px] font-bold uppercase tracking-[0.25em] text-gray-400"><?= meel_te('music.watch.eq_heading') ?></div>
                        <div id="eq-preset-dropdown" class="relative w-full sm:w-auto">
                            <button id="eq-preset-button" type="button" onclick="toggleEqPresetDropdown()" class="w-full sm:w-auto min-w-[140px] flex items-center justify-between gap-2 bg-gray-900/80 border border-white/[.10] text-gray-200 text-[11px] rounded-lg px-3 py-2 outline-none focus:border-orange-500/40 transition-all">
                                <span id="eq-preset-label"><?= meel_te('music.watch.preset_flat') ?></span>
                                <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-gray-400"></i>
                            </button>
                            <div id="eq-preset-options" class="hidden absolute left-0 right-0 mt-1 bg-[#0d1017] border border-white/[.08] rounded-xl shadow-2xl z-50 max-h-60 overflow-y-auto no-scrollbar backdrop-blur-xl">
                                <button type="button" data-preset="flat" onclick="selectEqPreset('flat')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_flat') ?></button>
                                <button type="button" data-preset="bass" onclick="selectEqPreset('bass')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_bass') ?></button>
                                <button type="button" data-preset="treble" onclick="selectEqPreset('treble')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_treble') ?></button>
                                <button type="button" data-preset="vocal" onclick="selectEqPreset('vocal')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_vocal') ?></button>
                                <button type="button" data-preset="rock" onclick="selectEqPreset('rock')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors">Rock</button>
                                <button type="button" data-preset="classical" onclick="selectEqPreset('classical')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_classical') ?></button>
                                <button type="button" data-preset="pop" onclick="selectEqPreset('pop')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors">Pop</button>
                                <button type="button" data-preset="jazz" onclick="selectEqPreset('jazz')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors">Jazz</button>
                                <button type="button" data-preset="electronic" onclick="selectEqPreset('electronic')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_electronic') ?></button>
                                <button type="button" data-preset="acoustic" onclick="selectEqPreset('acoustic')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors"><?= meel_te('music.watch.preset_acoustic') ?></button>
                                <button type="button" data-preset="gaming" onclick="selectEqPreset('gaming')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors">Gaming</button>
                                <button type="button" data-preset="podcast" onclick="selectEqPreset('podcast')" class="w-full text-left px-4 py-3 text-xs text-gray-300 hover:bg-white/[.04] transition-colors">Podcast</button>
                            </div>
                            <input id="eq-preset" type="hidden" value="flat">
                        </div>
                    </div>
                    <div id="eq-panel" class="mt-3 hidden">
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                            <?php
                            $eqBands = [60, 170, 350, 1000, 3500, 10000];
                            foreach ($eqBands as $idx => $band) {
                                echo '<div class="rounded-xl border border-white/10 bg-black/20 p-3">';
                                echo '<label for="eq-band-' . $idx . '" class="block text-[10px] font-bold uppercase tracking-[0.25em] text-gray-400 mb-2">' . $band . ' Hz</label>';
                                echo '<input id="eq-band-' . $idx . '" type="range" min="-12" max="12" step="0.5" value="0" oninput="setEqBand(' . $idx . ', this.value)" class="w-full accent-orange-500">';
                                echo '<div id="eq-band-value-' . $idx . '" class="mt-2 text-center text-[11px] text-orange-400">0.0 dB</div>';
                                echo '</div>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
                <div class="p-4 sm:p-5">
                    <div id="player-audio-slot" class="w-full"></div>
                </div>
                <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center sm:justify-between gap-3 px-4 sm:px-6 py-4 border-t border-white/[.04] bg-black/10">
                    <div class="flex items-center gap-3">
                        <a href="../profile/<?= urlencode($v['uploader']) ?>"
                            aria-label="<?= meel_te('music.watch.profile_aria', ['username' => $v['uploader']]) ?>"
                            title="<?= meel_te('music.watch.profile_aria', ['username' => $v['uploader']]) ?>"
                            class="w-9 h-9 rounded-full overflow-hidden border border-orange-500/25 flex-shrink-0 block">
                            <?php if (!empty($v['uploader_pfp'])): ?>
                                <img src="<?= htmlspecialchars(meel_profile_image_url($v['uploader_pfp'] ?? '', '../profile/upload/'), ENT_QUOTES, 'UTF-8') ?>" alt="<?= meel_te('music.watch.uploader_pfp', ['username' => $v['uploader']]) ?>" width="68" height="68" class="w-full h-full object-cover" loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="w-full h-full bg-gradient-to-br from-orange-500 to-red-600 flex items-center justify-center text-white text-sm font-bold">
                                    <?= strtoupper(substr($v['uploader'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                        </a>
                        <div>
                            <a href="../profile/<?= urlencode($v['uploader']) ?>"
                                class="text-[10px] font-black uppercase tracking-widest text-orange-400 hover:underline block leading-tight">
                                <?= htmlspecialchars($v['uploader']) ?>
                            </a>
                            <div class="text-[10px] text-gray-400 mt-0.5">
                                <?= meel_t_plural('music.card.views', (int)($v['views'] ?? 0), ['n' => number_format($v['views'] ?? 0)]) ?> &nbsp;•&nbsp; <?= time_ago($v['upload_date']) ?>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <button type="button" id="meel-share-btn"
                            class="flex items-center gap-1.5 px-3 sm:px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider transition-all bg-gray-800/50 border border-white/[.05] text-gray-400 hover:bg-gray-700 hover:text-gray-300 cursor-pointer"
                            title="<?= meel_te('music.watch.share_title_attr') ?>">
                            <i data-lucide="share-2" class="w-3.5 h-3.5"></i> <?= meel_te('music.share.button') ?>
                        </button>
                        <?php if (isset($_SESSION['username'])): ?>
                            <?php
                            $like_dislike_media_id = $id;
                            $like_dislike_media_type = 'music';
                            $like_dislike_state = $user_interaction;
                            $like_dislike_likes = (int) ($v['likes'] ?? 0);
                            $like_dislike_dislikes = (int) ($v['dislikes'] ?? 0);
                            include __DIR__ . '/../partials/like_dislike.php';
                            ?>
                            <?php
                            $can_edit = $is_logged_in && (
                                ($_SESSION['role'] ?? '') === 'admin' ||
                                (isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] === (int)($v['user_id'] ?? -1))
                            );
                            if ($can_edit): ?>
                                <?php $edit_url = base_url((($_SESSION['role'] ?? '') === 'admin' ? '/admin' : '/profile') . '/edit-music?id=' . (int)$id); ?>
                                <a href="<?= $edit_url ?>" title="<?= meel_te('music.watch.edit_music') ?>"
                                    class="flex items-center gap-1.5 px-3 sm:px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-wider transition-all border cursor-pointer no-underline bg-orange-600/10 border-orange-600/20 text-orange-400 hover:bg-orange-600 hover:text-white">
                                    <i data-lucide="edit" class="w-3.5 h-3.5"></i> <?= meel_te('music.watch.edit') ?>
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if (!empty($v['description'])): ?>
                <div class="bg-[#0d1017] border border-white/[.06] rounded-xl sm:rounded-2xl p-4 sm:p-6 desc-container" style="min-height:120px;contain-intrinsic-size:120px;content-visibility:auto">
                    <div class="text-[10px] font-bold uppercase tracking-[.25em] text-gray-400 mb-3 flex items-center gap-2">
                        <i data-lucide="align-left" class="w-3.5 h-3.5 text-orange-500"></i> <?= meel_te('music.watch.description') ?>
                    </div>
                    <div class="relative">
                        <p id="desc-text-music" class="text-sm text-gray-300 leading-relaxed break-words whitespace-pre-wrap line-clamp-3 transition-all duration-300"><?= htmlspecialchars($v['description']) ?></p>
                    </div>
                    <button id="btn-read-more-music" onclick="toggleDescriptionMusic()" class="mt-3 text-[10px] font-bold uppercase tracking-wider text-orange-500 hover:text-orange-400 transition-colors cursor-pointer border-none bg-transparent p-0 hidden">
                        <?= meel_te('music.watch.read_more') ?>
                    </button>
                </div>
                <script src="../assets/js/music/watch/description-toggle.js?v=<?= filemtime(__DIR__ . '/../assets/js/music/watch/description-toggle.js') ?>"></script>
            <?php endif; ?>
            <?php if ($is_logged_in): ?>
                <section class="bg-[#0d1017] border border-white/[.06] rounded-xl sm:rounded-2xl overflow-hidden comment-section" id="comment-section">
                    <button type="button" id="comment-toggle" onclick="toggleCommentSection()" aria-expanded="false"
                        class="w-full px-4 sm:px-6 py-4 border-b border-white/[.04] bg-black/10 flex items-center gap-2 cursor-pointer hover:bg-white/[.08] transition-colors text-left"
                        title="<?= meel_te('music.comment.toggle') ?>">
                        <i data-lucide="message-square" class="w-3.5 h-3.5 text-orange-500"></i>
                        <span class="text-[10px] font-bold uppercase tracking-[.25em] text-gray-400"><?= meel_te('music.comment.heading') ?></span>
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
                                <span>Jadilah komentar pertama</span>
                                <?php else: foreach ($preview_items as $_pc): ?>
                                    <div class="line-clamp-1"
                                        title="<?= htmlspecialchars('@' . ($_pc['username'] ?? meel_t('common.role.guest')) . ': ' . preg_replace('/\s+/', ' ', (string)($_pc['comment'] ?? '')), ENT_QUOTES) ?>">
                                        <span class="font-bold text-orange-400">@<?= htmlspecialchars($_pc['username'] ?? meel_t('common.role.guest')) ?></span>: <?= htmlspecialchars(preg_replace('/\s+/', ' ', (string)($_pc['comment'] ?? ''))) ?>
                                    </div>
                            <?php endforeach;
                            endif; ?>
                        </div>
                    </div>
                    <div id="comment-body">
                        <div class="p-4 sm:p-6">
                            <div id="comment-alert"></div>
                            <form action="<?= base_url('/music/watch?v=' . (int)$id . ($playlist_context > 0 ? '&playlist_id=' . (int)$playlist_context : '')) ?>" method="post" class="mb-6" hx-post="../api/comment"
                                hx-target="#comment-list"
                                hx-swap="innerHTML"
                                hx-vals='{"id":"<?= $id ?>","media_type":"music"<?= $playlist_context > 0 ? ',"playlist_id":"' . (int)$playlist_context . '"' : '' ?>}'
                                hx-on::after-request="if (event.detail.successful) { this.reset(); document.getElementById('comment-alert')?.replaceChildren(); var l=document.getElementById('comment-list'); if (l) l.scrollTop = l.scrollHeight; }">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <textarea name="comments"
                                    class="w-full bg-black/25 border border-white/[.06] rounded-xl p-3 sm:p-4 text-sm text-gray-300 focus:outline-none focus:border-orange-500/40 min-h-[80px] resize-y transition-all"
                                    placeholder="<?= meel_te('music.comment.placeholder') ?>" required></textarea>
                                <div class="flex justify-end mt-2">
                                    <button name="send"
                                        class="bg-orange-500 hover:bg-orange-400 text-black text-[10px] font-black uppercase tracking-wider px-5 py-2.5 rounded-xl transition-all border-none cursor-pointer">
                                        <?= meel_te('music.comment.send') ?>
                                    </button>
                                </div>
                            </form>
                            <div id="comment-list" class="space-y-1 max-h-[500px] overflow-y-auto pr-1">
                                <?php
                                $GLOBALS['uploader_id'] = (int)($v['user_id'] ?? 0);
                                if (empty($comments_grouped)) {
                                    render_comment_empty_state('music');
                                } else {
                                    render_comments(0, $comments_grouped, 0, 'music', $playlist_context);
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </section>
                <script>
                    document.getElementById('comment-body')?.classList.add('collapsed');
                </script>
                <noscript>
                    <style>
                        #comment-preview {
                            display: none
                        }
                    </style>
                </noscript>
            <?php endif; ?>
        </div>
        <div class="w-full lg:w-80 flex-shrink-0 space-y-6 px-4 sm:px-5 lg:px-0 rekomendasi-sidebar" style="content-visibility:auto;contain-intrinsic-size:500px;min-height:300px">
            <?php if ($playlist_context > 0 && $queue_query && $queue_query->num_rows > 0): ?>
                <div class="bg-[#0d1017] border border-white/[.06] rounded-xl sm:rounded-2xl overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-white/[.04] bg-black/10 flex items-center gap-2">
                        <i data-lucide="list-music" class="w-3.5 h-3.5 text-orange-500"></i>
                        <span class="text-[10px] font-bold uppercase tracking-[.25em] text-gray-400"><?= meel_te('music.watch.up_next') ?></span>
                    </div>
                    <div class="p-3 space-y-0.5 max-h-[320px] overflow-y-auto no-scrollbar">
                        <?php $queue_query->data_seek(0);
                        while ($q = $queue_query->fetch_assoc()):
                            $is_pl = ($q['id'] == $id); ?>
                            <a href="<?= base_url('/music/watch?v=' . (int)$q['id'] . '&playlist_id=' . (int)$playlist_context) ?>"
                                class="flex items-center gap-3 px-2 py-2 rounded-xl transition-all no-underline
                              <?= $is_pl ? 'bg-orange-500/8 border border-orange-500/20' : 'hover:bg-white/[.025] border border-transparent' ?>">
                                <div class="w-10 h-10 rounded-lg overflow-hidden flex-shrink-0 <?= $is_pl ? 'opacity-50' : '' ?>">
                                    <img src="<?= htmlspecialchars(music_thumbnail_url($q['thumbnail'])) ?>" alt="<?= meel_te('music.watch.queue_thumbnail_alt', ['title' => $q['title']]) ?>" width="64" height="48" class="w-full h-full object-cover" loading="lazy" decoding="async">
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[11px] font-bold truncate uppercase <?= $is_pl ? 'text-orange-400' : 'text-gray-400' ?>">
                                        <?= htmlspecialchars($q['title']) ?>
                                    </div>
                                    <div class="text-[9px] text-gray-400 uppercase tracking-wider"><?= htmlspecialchars(meel_music_artist($q['artist'] ?? null)) ?></div>
                                </div>
                                <?php if ($is_pl): ?><i data-lucide="volume-2" class="w-3.5 h-3.5 text-orange-400 flex-shrink-0"></i><?php endif; ?>
                            </a>
                        <?php endwhile; ?>
                    </div>
                </div>
            <?php endif; ?>
            <div class="bg-[#0d1017] border border-white/[.06] rounded-xl sm:rounded-2xl overflow-hidden">
                <div class="px-5 py-3.5 border-b border-white/[.04] bg-black/10 flex items-center gap-2 min-w-0">
                    <i data-lucide="shuffle" class="w-3 h-3 text-orange-500 flex-shrink-0"></i>
                    <span id="rec-title-text" class="text-[9px] font-bold uppercase tracking-[.25em] text-gray-300 truncate" title="Discover">Discover</span>
                </div>
                <div id="music-recommendation-column" class="p-3 grid grid-cols-2 lg:grid-cols-1 gap-2 lg:gap-0 lg:space-y-0.5">
                    <?php $rekom_count = $rekom->num_rows; ?>
                    <?php while ($rec = $rekom->fetch_assoc()):
                        meel_render_music_rec_card($rec);
                    endwhile; ?>
                    <?php if ($rekom_count >= 15): ?>
                        <div class="py-3 text-center rec-sentinel"
                            hx-get="search?exclude=<?= (int)$id ?>&offset=15&sidebar=1"
                            hx-swap="outerHTML"
                            hx-trigger="revealed"
                            hx-indicator="#music-search-indicator">
                            <div class="rec-spinner animate-spin h-3 w-3 border-2 border-orange-500 border-t-transparent rounded-full mx-auto"></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php if (isset($_SESSION['user_id'])): ?>
            <div id="playlist-modal" class="hidden">
                <div class="absolute inset-0" onclick="document.getElementById('playlist-modal').classList.add('hidden')"></div>
                <div class="relative bg-[#141820] border border-white/[.07] border-t-2 border-t-orange-500 rounded-2xl p-5 sm:p-6 max-w-sm w-full mx-4">
                    <button onclick="document.getElementById('playlist-modal').classList.add('hidden')"
                        class="absolute top-4 right-4 text-gray-600 hover:text-white transition-colors bg-none border-none cursor-pointer">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                    <div class="flex items-center gap-2 mb-5">
                        <i data-lucide="list-music" class="w-4 h-4 text-orange-400"></i>
                        <span class="text-sm font-bold text-white uppercase tracking-wider"><?= meel_te('music.watch.playlist_heading') ?></span>
                    </div>
                    <div class="space-y-1.5 mb-4 max-h-[180px] overflow-y-auto pr-1 no-scrollbar">
                        <?php
                        $my_playlists = (new MediaLibrary($conn))->getUserPlaylists((int) $_SESSION['user_id']);
                        if ($my_playlists && $my_playlists->num_rows > 0):
                            while ($pl = $my_playlists->fetch_assoc()):
                        ?>
                                <form action="playlist-action" method="POST">
                                    <input type="hidden" name="action" value="add_to_playlist">
                                    <input type="hidden" name="music_id" value="<?= $id ?>">
                                    <input type="hidden" name="playlist_id" value="<?= $pl['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                    <button type="submit"
                                        class="w-full text-left px-4 py-2.5 rounded-xl bg-white/[.04] border border-white/[.06] text-sm text-gray-400 hover:bg-orange-500/10 hover:border-orange-500/25 hover:text-orange-400 transition-all cursor-pointer font-medium">
                                        <?= htmlspecialchars($pl['name']) ?>
                                    </button>
                                </form>
                            <?php endwhile;
                        else: ?>
                            <p class="text-[11px] text-gray-600 text-center py-3"><?= meel_te('music.watch.playlist_empty') ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="border-t border-white/[.05] pt-4">
                        <form action="playlist-action" method="POST" class="flex gap-2">
                            <input type="hidden" name="action" value="create_playlist">
                            <input type="hidden" name="music_id" value="<?= $id ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <input type="text" name="playlist_name"
                                class="flex-1 bg-black/30 border border-white/[.06] rounded-xl px-3 py-2 text-xs text-gray-300 focus:outline-none focus:border-orange-500/40 transition-all min-w-0"
                                placeholder="<?= meel_te('music.watch.playlist_placeholder') ?>" required>
                            <button type="submit" class="bg-orange-500 hover:bg-orange-400 text-black text-xs font-black uppercase px-4 py-2 rounded-xl border-none cursor-pointer transition-all flex-shrink-0">
                                <?= meel_te('music.watch.playlist_create') ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div id="karaoke-modal" class="hidden">
            <div class="karaoke-panel">
                <div class="karaoke-header">
                    <span class="karaoke-header-title"><?= meel_te('music.watch.lyrics') ?></span>
                    <button class="karaoke-close-btn" onclick="closeKaraoke()">
                        <i data-lucide="x" style="width:16px;height:16px;"></i>
                    </button>
                </div>
                <div id="karaoke-lang-tabs" class="karaoke-lang-tabs"></div>
                <div id="karaoke-scroll"></div>
            </div>
        </div>
        <div id="mini-player" aria-label="<?= meel_te('music.mini.aria') ?>">
            <div class="mp-seekbar" id="mp-seekbar" onclick="miniSeek(event)" title="<?= meel_te('music.mini.seek_title') ?>">
                <div class="mp-seekbar-fill" id="mp-seekbar-fill"></div>
                <div class="mp-seekbar-thumb" id="mp-seekbar-thumb"></div>
            </div>
            <div class="mp-body">
                <div class="mp-track" onclick="toggleMiniPlayer()" title="<?= meel_te('music.mini.expand') ?>">
                    <div class="mp-art" onclick="event.stopPropagation(); window.goBackToLibrary();">
                        <img id="mini-thumbnail" src="<?= htmlspecialchars(music_thumbnail_url($v['thumbnail'])) ?>" alt="<?= meel_te('music.watch.cover_alt', ['title' => $v['title']]) ?>" width="256" height="256" loading="eager" decoding="async">
                        <div class="mp-art-overlay">
                            <i data-lucide="maximize-2" style="width:14px;height:14px;"></i>
                        </div>
                    </div>
                    <div class="mp-meta">
                        <div class="mp-title" id="mini-title"><?= htmlspecialchars($v['title']) ?></div>
                        <div class="mp-artist" id="mini-artist"><?= htmlspecialchars(meel_music_artist($v['artist'] ?? null)) ?></div>
                    </div>
                </div>
                <div class="mp-controls">
                    <button class="mp-btn mp-btn-ghost" id="mini-loop-btn" onclick="toggleLoop()" title="<?= meel_te('music.mini.loop_title') ?>">
                        <i data-lucide="repeat" style="width:15px;height:15px;"></i>
                    </button>
                    <button class="mp-btn mp-btn-ghost" onclick="miniPrev()" id="mp-prev-btn" title="<?= meel_te('music.mini.prev_title') ?>">
                        <i data-lucide="skip-back" style="width:16px;height:16px;"></i>
                    </button>
                    <button class="mp-btn mp-btn-primary" onclick="miniPlayPause()" id="mini-play-btn" title="<?= meel_te('music.mini.play_title') ?>">
                        <i data-lucide="play" style="width:18px;height:18px;"></i>
                    </button>
                    <button class="mp-btn mp-btn-ghost" onclick="miniNext()" id="mp-next-btn" title="<?= meel_te('music.mini.next_title') ?>">
                        <i data-lucide="skip-forward" style="width:16px;height:16px;"></i>
                    </button>
                </div>
                <div class="mp-right">
                    <div class="mp-time">
                        <span id="mini-current-time">0:00</span>
                        <span class="mp-time-sep">/</span>
                        <span id="mini-duration">0:00</span>
                    </div>
                    <button class="mp-btn mp-btn-ghost mp-close" onclick="event.stopPropagation(); closeMiniPlayer()" title="<?= meel_te('common.action.close') ?>">
                        <i data-lucide="chevron-down" style="width:16px;height:16px;"></i>
                    </button>
                </div>
            </div>
        </div>
    </main> <?php include __DIR__ . '/../partials/footer.php'; ?>
    <div id="meel-share-modal" class="hidden meel-share-music" role="dialog" aria-modal="true" aria-labelledby="meel-share-title">
        <div class="meel-share-card">
            <div class="meel-share-head">
                <div id="meel-share-title" class="meel-share-title"><?= meel_te('music.share.button') ?></div>
                <button type="button" id="meel-share-close" class="meel-share-close" aria-label="<?= meel_te('common.action.close') ?>">&times;</button>
            </div>
            <div class="meel-share-preview">
                <img id="meel-share-thumb" src="<?= htmlspecialchars($__og_image, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                <span class="meel-share-title-text"><?= htmlspecialchars($v['title'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="meel-share-uploader">
                <div class="meel-share-avatar" id="meel-share-avatar" aria-hidden="true"><img id="meel-share-avatar-img" src="<?= htmlspecialchars((!empty($v['uploader_pfp']) ? meel_profile_image_url($v['uploader_pfp'], '../profile/upload/') : '../profile/upload/default_avatar.png'), ENT_QUOTES, 'UTF-8') ?>" alt="" onerror="this.onerror=null;this.src='../profile/upload/default_avatar.png'"></div>
                <div class="meel-share-uploader-name"><?= htmlspecialchars(meel_music_artist($v['artist'] ?? null), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="meel-share-row">
                <input type="text" id="meel-share-url" readonly value="" aria-label="<?= meel_te('music.share.link_aria') ?>">
                <button type="button" id="meel-share-copy"><?= meel_te('music.share.copy') ?></button>
            </div>
            <label class="meel-share-check">
                <input type="checkbox" id="meel-share-t">
                <span><?= meel_te('music.share.start_at') ?></span>
                <input type="text" id="meel-share-t-time" value="0:00" inputmode="numeric" autocomplete="off" aria-label="<?= meel_te('music.share.start_time_aria') ?>">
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
    <script>
        window.MEEL_MUSIC_CONFIG = {
            id: <?= $id ?>,
            playlistId: <?= (int)$playlist_id ?>,
            fileSizeBytes: <?= (int)$file_size_bytes ?>,
            nextSongUrl: <?= json_encode($next_song_url) ?>,
            title: <?= json_encode($v['title']) ?>,
            artist: <?= json_encode(meel_music_artist($v['artist'] ?? null)) ?>,
            uploader: <?= json_encode($v['uploader'] ?? '') ?>,
            uploaderPfp: <?= json_encode((!empty($v['uploader_pfp']) ? meel_profile_image_url($v['uploader_pfp'], '../profile/upload/') : '')) ?>,
            startAt: <?= $startAt ?>,
            thumbnail: <?= json_encode($v['thumbnail']) ?>,
            thumbnailUrl: <?= json_encode(music_thumbnail_url($v['thumbnail'])) ?>,
            filename: <?= json_encode($v['filename']) ?>,
            streamUrl: <?= json_encode('stream?id=' . $id) ?>,
            mimeType: <?= json_encode($mimeType) ?>,
            lyrics: <?= json_encode($lyrics ?? []) ?>,
            canEditLyrics: <?= json_encode($is_owner && !$has_lyrics) ?>,
            lyricEditorUrl: <?= json_encode(base_url("/profile/lrc-editor?id=$id")) ?>
        };
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            }
        });
        window.toggleEqPresetDropdown = function() {
            const options = document.getElementById('eq-preset-options');
            if (!options) return;
            options.classList.toggle('hidden');
        };

        function closeEqPresetDropdownOnOutside(event) {
            const options = document.getElementById('eq-preset-options');
            const button = document.getElementById('eq-preset-button');
            if (!options || !button) return;
            if (!button.contains(event.target) && !options.contains(event.target)) {
                options.classList.add('hidden');
            }
        }
        document.addEventListener('click', closeEqPresetDropdownOnOutside);
        window.selectEqPreset = function(preset) {
            if (!preset) return;
            if (typeof window.setEqPreset === 'function') {
                window.setEqPreset(preset);
            }
            const options = document.getElementById('eq-preset-options');
            if (options) options.classList.add('hidden');
        };
    </script>
    <script src="../assets/js/shared/media-session.js<?= meel_asset_version('assets/js/shared/media-session.js') ?>"></script>
    <script src="../assets/js/shared/recovery-manager.js<?= meel_asset_version('assets/js/shared/recovery-manager.js') ?>"></script>
    <script src="../assets/js/compatibilitas/plyr.min.js<?= meel_asset_version('assets/js/compatibilitas/plyr.min.js') ?>"></script>
    <script src="../assets/js/shared/state-keys.js<?= meel_asset_version('assets/js/shared/state-keys.js') ?>"></script>
    <script src="../assets/js/shared/keyboard.js<?= meel_asset_version('assets/js/shared/keyboard.js') ?>"></script>
    <script src="../assets/js/shared/temp-index.js<?= meel_asset_version('assets/js/shared/temp-index.js') ?>"></script>
    <script src="../assets/js/shared/plyr-config.js<?= meel_asset_version('assets/js/shared/plyr-config.js') ?>"></script>
    <script src="../assets/js/shared/format-time.js<?= meel_asset_version('assets/js/shared/format-time.js') ?>"></script>
    <script src="../assets/js/shared/format-helpers.js?v=<?= meel_asset_version('assets/js/shared/format-helpers.js') ?>"></script>
    <script src="../assets/js/shared/resume-modal.js<?= meel_asset_version('assets/js/shared/resume-modal.js') ?>"></script>
    <script src="../assets/js/shared/share-modal.js<?= meel_asset_version('assets/js/shared/share-modal.js') ?>"></script>
    <script src="../assets/js/shared/mini-player-popstate.js<?= meel_asset_version('assets/js/shared/mini-player-popstate.js') ?>"></script>
    <script src="../assets/js/shared/audio-engine.js<?= meel_asset_version('assets/js/shared/audio-engine.js') ?>"></script>
    <script src="../assets/js/shared/head-meta.js<?= meel_asset_version('assets/js/shared/head-meta.js') ?>"></script>
    <script src="../assets/js/shared/view-router.js<?= meel_asset_version('assets/js/shared/view-router.js') ?>"></script>
    <script src="../assets/js/music/watch/main.js<?= meel_asset_dir_version('assets/js/music/watch') ?>"></script>
    <script src="../assets/js/shared/comment.js<?= meel_asset_version('assets/js/shared/comment.js') ?>"></script>
    <script src="../assets/js/shared/sentinel-retry.js<?= meel_asset_version('assets/js/shared/sentinel-retry.js') ?>"></script>
    <script>
        document.addEventListener('htmx:beforeRequest', function(e) {
            var form = e.target.closest ? e.target.closest('#m-search-form') : null;
            if (!form) return;
            var input = form.querySelector('input[type="search"]');
            var query = (input ? input.value : '').trim();
            var titleEl = document.getElementById('rec-title-text');
            if (!titleEl) return;
            if (query.length > 0) {
                var label = <?= json_encode(meel_t('music.search_results_prefix')) ?> + query + '\u201d';
                titleEl.textContent = label;
                titleEl.title = label;
            } else {
                titleEl.textContent = 'Discover';
                titleEl.title = 'Discover';
            }
        });
    </script>
    <script>
        document.addEventListener('htmx:afterRequest', function (e) {
            var col = document.getElementById('music-recommendation-column');
            if (!col) return;
            var seen = new Set();
            col.querySelectorAll('[data-id]').forEach(function (el) {
                var key = el.getAttribute('data-id');
                if (seen.has(key)) el.remove(); else seen.add(key);
            });
            var form = e.target.closest ? e.target.closest('#m-search-form') : null;
            if (form && e.detail && e.detail.successful) {
                var wrap = document.getElementById('music-search-wrap');
                var toggle = document.getElementById('music-search-icon-btn');
                if (wrap) wrap.classList.remove('is-open');
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
                if (window.matchMedia('(max-width: 1023px)').matches) {
                    var wrapper = col.closest('.rekomendasi-sidebar');
                    if (wrapper) wrapper.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
    </script>
</body>

</html>
<!-- reference build: MEeL-C9H11NO2 [8683a52c224cec96] -->
