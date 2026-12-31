<?php
/** @var array<string, mixed>|null $playlist, $first_song; int $playlist_id, $total_songs; \mysqli_result $songs_query */
require_once __DIR__ . '/../modules/core/helpers.php';
meel_boot_session();
include __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/media/MediaLibrary.php';
require_once __DIR__ . '/../modules/media/PlaylistRepository.php';

$playlist_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user_id = $_SESSION['user_id'] ?? 0;
$format_filter = $_GET['format'] ?? 'all';

$library = new MediaLibrary($conn);
$pl_routes = $library->getUserPlaylistRoutes($user_id);
if ($playlist_id === 0 && isset($_GET['slug']) && $_GET['slug'] !== '') {
    $playlist_id = $library->resolvePlaylistSlug((string) $_GET['slug'], $user_id);
}

$playlistsRepo = new PlaylistRepository($conn);
$playlist = $playlistsRepo->getOwnedPlaylist($playlist_id, $user_id);

if (!$playlist) {
    header('Location: ' . meel_base_url_path() . '/err?code=denied', true, 302);
    exit;
}
$songs_query = $playlistsRepo->getTracks($playlist_id);
$total_songs = $songs_query->num_rows;

$first_song = null;
if ($total_songs > 0) {
    $first_song = $songs_query->fetch_assoc();
    $songs_query->data_seek(0);
}

$artists = $library->getArtists();
$is_logged_in = isset($_SESSION['user_id']);

function renderPlaylistContent(array $playlist, int $playlist_id, int $total_songs, \mysqli_result $songs_query, ?array $first_song, bool $include_script = true): void
{
?>

    <?php if (!$include_script): ?>
        <div class="mb-6">
            <a href="javascript:void(0)"
                hx-get="beranda?content_only=1"
                hx-target="main"
                hx-swap="innerHTML"
                hx-push-url="beranda"
                onclick="if (typeof resetActivePlaylist === 'function') resetActivePlaylist(); if (typeof resetArtistHighlight === 'function') resetArtistHighlight(); if (typeof resetFormatPills === 'function') resetFormatPills();"
                class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-widest text-gray-600 hover:text-orange-400 transition-all">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Library
            </a>
        </div>
    <?php endif; ?>

    <div class="flex items-start sm:items-end gap-5 mb-8 pb-6 border-b border-white/[.04]">
        <div class="relative flex-shrink-0">
            <div class="w-24 h-24 sm:w-32 sm:h-32 bg-gradient-to-br from-orange-500 via-orange-600 to-red-700
                        rounded-2xl shadow-2xl shadow-orange-900/40 flex items-center justify-center overflow-hidden">
                <?php if ($first_song && !empty($first_song['thumbnail'])): ?>
                    <img src="<?= htmlspecialchars(music_thumbnail_url($first_song['thumbnail'])) ?>"
                        alt="<?= meel_te('music.playlist.cover_alt') ?>" width="256" height="256" loading="lazy" decoding="async" class="w-full h-full object-cover">
                <?php endif; ?>
            </div>
            <div class="absolute -inset-2 bg-orange-500/15 rounded-3xl blur-xl -z-10"></div>
        </div>

        <div class="flex-1 min-w-0">
            <div class="text-[9px] font-black uppercase tracking-[.4em] text-orange-500 mb-1.5"><?= meel_te('music.playlist.heading') ?></div>
            <h1 class="text-2xl sm:text-3xl font-black tracking-tight text-white leading-none truncate mb-2">
                <?= htmlspecialchars($playlist['name']) ?>
            </h1>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[10px] text-gray-400 font-bold uppercase tracking-wider">
                <span><?= meel_t_plural('music.playlist.track_count', (int)$total_songs, ['n' => (int)$total_songs]) ?></span>
                <span class="text-gray-700">•</span>
                <span><?= meel_te('music.playlist.owned') ?></span>
            </div>
            <div class="flex flex-wrap items-center gap-2 mt-4">
                <?php if ($first_song): ?>
                    <a href="<?= base_url('/music/watch?v=' . (int)$first_song['id'] . '&playlist_id=' . (int)$playlist_id) ?>"
                        class="flex items-center gap-2 bg-orange-600 hover:bg-orange-500 text-white
                              px-5 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest
                              transition-all shadow-lg shadow-orange-600/20 border border-orange-500/20">
                        <i data-lucide="play" class="w-3.5 h-3.5 fill-current"></i> Play All
                    </a>
                <?php endif; ?>
                <form action="playlist-action" method="POST"
                    onsubmit="return meelConfirmForm(event, { title:<?= htmlspecialchars(json_encode(meel_t('music.playlist.delete_title')), ENT_QUOTES, 'UTF-8') ?>, text:<?= htmlspecialchars(json_encode(meel_t('music.playlist.delete_text')), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText:<?= htmlspecialchars(json_encode(meel_t('music.playlist.delete_button')), ENT_QUOTES, 'UTF-8') ?> })">
                    <input type="hidden" name="action" value="delete_playlist">
                    <input type="hidden" name="playlist_id" value="<?= $playlist_id ?>">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <button type="submit"
                        class="flex items-center gap-2 px-4 py-2 rounded-xl text-[10px] font-black
                                   uppercase tracking-widest text-red-500 hover:text-white
                                   hover:bg-red-600/20 border border-red-500/15 hover:border-red-500/30 transition-all">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> <?= meel_te('common.action.delete') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <?php if ($total_songs > 0): ?>
        <div class="hidden sm:grid grid-cols-[2rem_1fr_auto_2rem] gap-4 px-3 mb-2">
            <span class="text-[9px] font-bold uppercase tracking-[.3em] text-gray-700 text-center">#</span>
            <span class="text-[9px] font-bold uppercase tracking-[.3em] text-gray-700"><?= meel_te('music.playlist.col_title') ?></span>
            <span class="text-[9px] font-bold uppercase tracking-[.3em] text-gray-700 text-right pr-1"><?= meel_te('music.playlist.col_format') ?></span>
            <span></span>
        </div>
        <div class="space-y-0.5">
            <?php
            $songs_query->data_seek(0);
            $idx = 0;
            while ($s = $songs_query->fetch_assoc()):
                $idx++;
                authorize_stream((int)$s['id']);
                $s_ext = strtolower(pathinfo($s['filename'], PATHINFO_EXTENSION));
                $s_lbl = $s_ext === 'ogg' ? 'opus' : $s_ext;
                $watch_url = base_url('/music/watch?v=' . (int)$s['id'] . '&playlist_id=' . (int)$playlist_id);
            ?>
                <div class="group grid grid-cols-[2rem_1fr_auto_2rem] items-center gap-4 px-3 py-2 rounded-xl
                            hover:bg-white/[.04] border border-transparent hover:border-white/[.05] transition-all duration-150
                            music-pl-item"
                    data-id="<?= $s['id'] ?>"
                    data-title="<?= htmlspecialchars($s['title']) ?>"
                    data-artist="<?= htmlspecialchars(meel_music_artist($s['artist'] ?? null)) ?>"
                    data-thumbnail="<?= htmlspecialchars($s['thumbnail'] ?? '') ?>"
                    data-thumbnail-url="<?= htmlspecialchars(music_thumbnail_url($s['thumbnail'])) ?>"
                    data-filename="<?= htmlspecialchars($s['filename']) ?>"
                    data-watch-url="<?= htmlspecialchars($watch_url) ?>"
                    data-playlist-id="<?= $playlist_id ?>">

                    <div class="flex items-center justify-center w-8 flex-shrink-0">
                        <span class="group-hover:hidden block text-[10px] font-mono text-gray-600"><?= $idx ?></span>
                        <button type="button"
                            class="hidden group-hover:flex items-center justify-center pl-play-btn"
                            aria-label="<?= meel_te('music.playlist.play_aria', ['title' => $s['title']]) ?>">
                            <i data-lucide="play" class="w-3.5 h-3.5 text-orange-400 fill-current"></i>
                        </button>
                    </div>

                    <a href="<?= htmlspecialchars($watch_url) ?>"
                        class="flex items-center gap-3 min-w-0 no-underline">
                        <div class="w-10 h-10 rounded-lg overflow-hidden flex-shrink-0
                                    bg-white/[.04] border border-white/[.05]">
                            <?php if (!empty($s['thumbnail'])): ?>
                                <img src="<?= htmlspecialchars(music_thumbnail_url($s['thumbnail'])) ?>"
                                    alt="<?= htmlspecialchars($s['title']) ?>"
                                    width="80" height="80"
                                    class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-300"
                                    loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="w-full h-full flex items-center justify-center">
                                    <i data-lucide="music" class="w-4 h-4 text-gray-600"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[12px] font-bold text-gray-300 group-hover:text-orange-400
                                        truncate transition-colors leading-tight">
                                <?= htmlspecialchars($s['title']) ?>
                            </div>
                            <div class="text-[10px] text-gray-600 font-bold uppercase tracking-wider truncate mt-0.5">
                                <?= htmlspecialchars(meel_music_artist($s['artist'] ?? null)) ?>
                            </div>
                        </div>
                    </a>

                    <span class="text-[8px] px-1.5 py-0.5 rounded bg-white/[.04] border border-white/[.05]
                                 text-gray-600 uppercase font-bold tracking-wide text-right">
                        <?= $s_lbl ?>
                    </span>

                    <form action="playlist-action" method="POST"
                        onsubmit="return meelConfirmForm(event, { title:<?= htmlspecialchars(json_encode(meel_t('music.playlist.remove_title')), ENT_QUOTES, 'UTF-8') ?>, text:<?= htmlspecialchars(json_encode(meel_t('music.playlist.remove_text')), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText:<?= htmlspecialchars(json_encode(meel_t('music.playlist.delete_button')), ENT_QUOTES, 'UTF-8') ?> })">
                        <input type="hidden" name="action" value="remove_from_playlist">
                        <input type="hidden" name="pivot_id" value="<?= $s['pivot_id'] ?>">
                        <input type="hidden" name="playlist_id" value="<?= $playlist_id ?>">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                        <button type="submit"
                            class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-700
                                       opacity-0 group-hover:opacity-100
                                       hover:text-red-500 hover:bg-red-500/10 transition-all duration-150">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                        </button>
                    </form>
                </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="py-24 flex flex-col items-center justify-center gap-4
                    border-2 border-dashed border-white/[.04] rounded-2xl">
            <div class="w-16 h-16 rounded-2xl bg-white/[.03] border border-white/[.05]
                        flex items-center justify-center">
                <i data-lucide="list-music" class="w-7 h-7 text-gray-700"></i>
            </div>
            <div class="text-center">
                <div class="text-[11px] font-bold uppercase tracking-widest text-gray-600 mb-1"><?= meel_te('music.playlist.empty') ?></div>
                <div class="text-[10px] text-gray-700"><?= meel_te('music.playlist.empty_hint') ?></div>
            </div>
            <a href="beranda"
                class="mt-2 flex items-center gap-2 px-4 py-2 rounded-xl bg-orange-600/10 border border-orange-500/20
                      text-orange-400 text-[10px] font-black uppercase tracking-widest hover:bg-orange-600/20 transition-all">
                <i data-lucide="library" class="w-3.5 h-3.5"></i> <?= meel_te('music.playlist.open_library') ?>
            </a>
        </div>
    <?php endif; ?>
<?php
}

if (isset($_GET['content_only'])) {
    renderPlaylistContent($playlist, $playlist_id, $total_songs, $songs_query, $first_song, false);
    exit;
}

?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php
    $_META_TITLE = $playlist['name'] . ' — MEeL Playlist';
    $_META_DESC = meel_t('music.playlist.meta_desc', ['name' => $playlist['name']]);
    $_META_TYPE = 'music.playlist';
    if ($first_song && !empty($first_song['thumbnail'])) {
        $__pl_thumb = music_thumbnail_url($first_song['thumbnail']);
        $__pl_image = str_starts_with($__pl_thumb, '../')
            ? base_url('/' . ltrim(substr($__pl_thumb, 3), '/'))
            : base_url('/music/' . ltrim($__pl_thumb, '/'));
        if (!preg_match('#^https?://#i', $__pl_image)) {
            $__pl_image = detectProtocol() . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $__pl_image;
        }
        $_META_IMAGE = $__pl_image;
        $_META_IMAGE_W = '512';
        $_META_IMAGE_H = '512';
    }
    ?>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('music', '../assets/css/music'); ?>
    <link href="../assets/css/tailwind.min.css<?= meel_asset_version('assets/css/tailwind.min.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/music/playlist.css?v=<?= filemtime(__DIR__ . '/../assets/css/music/playlist.css') ?>">
    <script src="../assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>"></script>
    <link rel="stylesheet" href="../assets/css/shared/media-preview.css<?= meel_asset_version('assets/css/shared/media-preview.css') ?>">
</head>

<body class="text-gray-400 min-h-screen">
<?php include __DIR__ . '/../partials/skip-link.php'; ?>

    <nav class="border-b border-white/[.04] bg-[#080a0f]/95 sticky top-0 z-50 backdrop-blur-md">
        <div class="w-full px-3 sm:px-5 h-14 flex items-center justify-between gap-2 sm:gap-4">
            <a href="../" class="flex items-center gap-1 sm:gap-2.5 flex-shrink-0" title="MEeL HUB">
                <div class="w-6 h-6 sm:w-7 sm:h-7 bg-orange-600 rounded-lg flex items-center justify-center">
                    <i data-lucide="music" class="w-3.5 h-3.5 text-white fill-current"></i>
                </div>
                <span class="text-xs sm:text-sm font-bold tracking-tight text-white uppercase hidden sm:block">
                    MEeL<span class="text-orange-500"><?= meel_te('music.brand') ?></span>
                </span>
            </a>

            <div class="flex-1 max-w-sm flex items-center gap-1.5 sm:gap-2">
                <div class="relative flex-1 group">
                    <i data-lucide="search" class="absolute left-2.5 sm:left-3.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-600 group-focus-within:text-orange-500 transition-colors"></i>
                    <input type="text"
                        id="m-search"
                        name="search"
                        placeholder="<?= meel_te('music.search_placeholder') ?>"
                        class="w-full bg-white/[.04] border border-white/[.06] rounded-xl py-2 pl-8 sm:pl-9 pr-3 sm:pr-4 text-xs focus:outline-none focus:border-orange-500/40 transition-all text-gray-300"
                        autocomplete="off">
                </div>
                <a href="beranda"
                    class="px-2.5 sm:px-4 py-2 bg-white/[.04] border border-white/[.06] rounded-xl text-[10px] font-bold uppercase tracking-widest text-gray-400 hover:text-orange-500 hover:border-orange-500/30 transition-all flex-shrink-0">
                    <span class="hidden sm:inline"><?= meel_te('music.collection') ?></span>
                    <i data-lucide="library" class="w-3.5 h-3.5 sm:hidden"></i>
                </a>
            </div>

            <div class="flex items-center gap-3 sm:gap-5 text-[10px] font-bold uppercase tracking-wider flex-shrink-0">
                <?php include __DIR__ . '/../partials/nav.php'; ?>
            </div>
        </div>
    </nav>

    <div id="library-container"
        class="w-full px-4 sm:px-6 xl:px-10 2xl:px-16 pt-8 pb-20 grid grid-cols-1 lg:grid-cols-12 gap-8">

        <aside class="lg:col-span-3 xl:col-span-2">
            <div class="sticky top-20 space-y-6">

                <div class="hidden lg:block">
                    <div class="text-[9px] font-bold text-gray-700 uppercase tracking-[.25em] mb-3">Format</div>
                    <div class="flex flex-wrap gap-2">
                        <a href="beranda?format=all"
                            class="format-pill <?= $format_filter === 'all' ? 'active-orange' : '' ?>"><?= meel_te('music.filter_all') ?></a>
                        <a href="beranda?format=ogg"
                            class="format-pill <?= $format_filter === 'ogg' ? 'active-orange' : '' ?>">Opus</a>
                        <a href="beranda?format=m4a"
                            class="format-pill <?= $format_filter === 'm4a' ? 'active-green' : '' ?>">M4A</a>
                        <a href="beranda?format=mp3"
                            class="format-pill <?= $format_filter === 'mp3' ? 'active-blue' : '' ?>">MP3</a>
                    </div>
                </div>

                <div class="hidden lg:block">
                    <div class="text-[9px] font-bold text-gray-700 uppercase tracking-[.25em] mb-3 flex items-center gap-2">
                        <i data-lucide="mic-2" class="w-3 h-3"></i> Artists
                    </div>
                    <div class="space-y-0.5 max-h-[45vh] overflow-y-auto no-scrollbar">
                        <a href="beranda"
                            class="sidebar-link flex items-center justify-between px-3 py-2.5 rounded-lg text-[11px] font-bold transition-all
                                 text-gray-600 hover:text-gray-300 hover:bg-white/[.03]">
                            <span><?= meel_te('music.all_collections') ?></span>
                        </a>
                        <?php
                        $artists->data_seek(0);
                        while ($a = $artists->fetch_assoc()): ?>
                            <a href="beranda?artist=<?= urlencode($a['artist']) ?>"
                                class="sidebar-link flex items-center justify-between px-3 py-2.5 rounded-lg text-[11px] font-bold transition-all
                                     text-gray-600 hover:text-gray-300 hover:bg-white/[.03]">
                                <span class="truncate"><?= htmlspecialchars($a['artist']) ?></span>
                            </a>
                        <?php endwhile; ?>
                    </div>
                </div>

                <?php if ($is_logged_in): ?>
                    <div class="hidden lg:block">
                        <div class="text-[9px] font-bold text-gray-700 uppercase tracking-[.25em] mb-3 flex items-center gap-2">
                            <i data-lucide="list-music" class="w-3 h-3"></i> Playlists
                        </div>
                        <div class="space-y-0.5 max-h-[30vh] overflow-y-auto no-scrollbar">
                            <?php
                            $my_pls = $library->getUserPlaylists($user_id);
                            $my_pl_rows = [];
                            while ($pl = $my_pls->fetch_assoc()) {
                                $my_pl_rows[] = $pl;
                            }
                            foreach ($my_pl_rows as $pl):
                                $is_active = ($pl['id'] == $playlist_id);
                                $pl_route = $pl_routes[$pl['id']] ?? ('playlist?id=' . (int) $pl['id']);
                                $pl_sep = str_contains($pl_route, '?') ? '&' : '?';
                            ?>
                                <a href="<?= $pl_route ?>"
                                    hx-get="<?= $pl_route . $pl_sep ?>content_only=1"
                                    hx-target="#playlist-main"
                                    hx-swap="innerHTML"
                                    hx-push-url="<?= $pl_route ?>"
                                    class="sidebar-link flex items-center gap-2 px-3 py-2.5 rounded-lg text-[11px] font-bold transition-all
                                         <?= $is_active
                                               ? 'active'
                                               : 'text-gray-600 hover:text-gray-300 hover:bg-white/[.03]' ?>
                                         pl-link"
                                    data-playlist-id="<?= $pl['id'] ?>"
                                    data-playlist-url="<?= $pl_route ?>"
                                    onclick="setActivePlaylistSidebar(<?= $pl['id'] ?>)">
                                    <i data-lucide="disc-3" class="w-3 h-3 flex-shrink-0"></i>
                                    <span class="truncate"><?= htmlspecialchars($pl['name']) ?></span>
                                    <?php if ($is_active): ?>
                                        <i data-lucide="volume-2" class="w-2.5 h-2.5 text-orange-400 flex-shrink-0 ml-auto animate-pulse"></i>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="lg:hidden flex flex-col gap-4 bg-[#0d1017]/95 backdrop-blur-md p-4 rounded-xl border border-white/[.04] shadow-lg">

                    <div class="flex flex-wrap gap-2">
                        <a href="beranda?format=all"
                            class="format-pill <?= $format_filter === 'all' ? 'active-orange' : '' ?>"><?= meel_te('music.filter_all') ?></a>
                        <a href="beranda?format=ogg"
                            class="format-pill <?= $format_filter === 'ogg' ? 'active-orange' : '' ?>">Opus</a>
                        <a href="beranda?format=m4a"
                            class="format-pill <?= $format_filter === 'm4a' ? 'active-green' : '' ?>">M4A</a>
                        <a href="beranda?format=mp3"
                            class="format-pill <?= $format_filter === 'mp3' ? 'active-blue' : '' ?>">MP3</a>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                        <div>
                            <div class="text-[9px] font-bold text-gray-700 uppercase tracking-[.25em] mb-1.5 flex items-center gap-1.5">
                                <i data-lucide="mic-2" class="w-3 h-3"></i> Artists
                            </div>
                            <div class="relative w-full z-[100]" id="custom-artist-dropdown-pl">
                                <button type="button"
                                    onclick="toggleArtistDropdownPL()"
                                    class="w-full bg-white/[.03] border border-white/[.06] rounded-xl pl-3.5 pr-10 py-2.5 text-xs text-gray-300 focus:outline-none focus:border-orange-500/40 cursor-pointer flex items-center justify-between transition-all hover:bg-white/[.05] hover:border-white/[.1] relative z-[100]">
                                    <span class="truncate"><?= meel_te('music.all_collections') ?></span>
                                    <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-gray-400"></i>
                                </button>
                                <div id="artist-options-pl" class="hidden absolute left-0 right-0 mt-1 bg-[#0d1017] border border-white/[.08] rounded-xl shadow-2xl z-[100] max-h-60 overflow-y-auto no-scrollbar backdrop-blur-xl">
                                    <button onclick="navigateToArtistPL('all')"
                                        class="w-full text-left px-4 py-2.5 text-xs text-gray-300 hover:bg-white/[.04] transition-colors truncate">
                                        All Collections
                                    </button>
                                    <?php
                                    $artists->data_seek(0);
                                    while ($a = $artists->fetch_assoc()): ?>
                                        <button onclick="navigateToArtistPL('<?= htmlspecialchars($a['artist'], ENT_QUOTES) ?>')"
                                            class="w-full text-left px-4 py-2.5 text-xs text-gray-300 hover:bg-white/[.04] transition-colors truncate">
                                            <?= htmlspecialchars($a['artist']) ?>
                                        </button>
                                    <?php endwhile; ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($is_logged_in): ?>
                            <div>
                                <div class="text-[9px] font-bold text-gray-700 uppercase tracking-[.25em] mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="list-music" class="w-3 h-3"></i> Playlists
                                </div>
                                <div class="relative w-full z-[100]" id="custom-playlist-dropdown-pl">
                                    <button type="button"
                                        onclick="togglePlaylistDropdownPL()"
                                        class="w-full bg-white/[.03] border border-white/[.06] rounded-xl pl-3.5 pr-10 py-2.5 text-xs text-gray-300 focus:outline-none focus:border-orange-500/40 cursor-pointer flex items-center justify-between transition-all hover:bg-white/[.05] hover:border-white/[.1] relative z-[100]">
                                        <span class="truncate" id="playlist-dropdown-label-pl"><?= htmlspecialchars($playlist['name']) ?></span>
                                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-gray-400"></i>
                                    </button>
                                    <div id="playlist-options-pl" class="hidden absolute left-0 right-0 mt-1 bg-[#0d1017] border border-white/[.08] rounded-xl shadow-2xl z-[100] max-h-60 overflow-y-auto no-scrollbar backdrop-blur-xl">
                                        <?php
                                        $my_pl_rows = [];
                                        foreach ($my_pl_rows as $pl):
                                            $pl_active = ($pl['id'] == $playlist_id);
                                            $pl_route = $pl_routes[$pl['id']] ?? ('playlist?id=' . (int) $pl['id']);
                                            $pl_sep = str_contains($pl_route, '?') ? '&' : '?';
                                        ?>
                                            <button onclick="navigateToPlaylistPL(<?= $pl['id'] ?>)"
                                                data-playlist-id="<?= $pl['id'] ?>"
                                                data-playlist-url="<?= $pl_route ?>"
                                                class="w-full text-left px-4 py-2.5 text-xs transition-colors truncate <?= $pl_active ? 'text-orange-500 font-bold' : 'text-gray-300 hover:bg-white/[.04]' ?>">
                                                <?= htmlspecialchars($pl['name']) ?>
                                            </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        </aside>

        <main id="playlist-main" class="lg:col-span-9 xl:col-span-10">
            <?php renderPlaylistContent($playlist, $playlist_id, $total_songs, $songs_query, $first_song); ?>
        </main>
    </div>

    <div id="mini-player-index" aria-label="<?= meel_te('music.mini.aria') ?>">
        <div class="mp-seekbar" id="mp-seekbar-index" onclick="miniSeekIndex(event)" title="<?= meel_te('music.mini.seek_title') ?>">
            <div class="mp-seekbar-fill" id="mp-seekbar-fill-index"></div>
            <div class="mp-seekbar-thumb" id="mp-seekbar-thumb-index"></div>
        </div>
        <div class="mp-body">
            <div class="mp-track" title="<?= meel_te('music.mini.expand') ?>">
                <div class="mp-art" onclick="expandPlayerFromMiniPlayer()">
                    <img id="mini-thumbnail-index" src="<?= htmlspecialchars(music_thumbnail_url('default.png')) ?>"
                        alt="<?= meel_te('music.mini.art_alt') ?>" width="256" height="256" loading="eager" decoding="async">
                    <div class="mp-art-overlay">
                        <i data-lucide="maximize-2" style="width:14px;height:14px;"></i>
                    </div>
                </div>
                <div class="mp-meta">
                    <div class="mp-title" id="mini-title-index"><?= meel_te('music.mini.empty') ?></div>
                    <div class="mp-artist" id="mini-artist-index"><?= htmlspecialchars(MEEL_DEFAULT_ARTIST) ?></div>
                </div>
            </div>
            <div class="mp-controls">
                <button class="mp-btn mp-btn-ghost" id="mini-loop-btn-index" onclick="toggleMiniLoopIndex()" title="<?= meel_te('music.mini.loop_title') ?>">
                    <i data-lucide="repeat" style="width:15px;height:15px;"></i>
                </button>
                <button class="mp-btn mp-btn-ghost" onclick="miniPrevIndex()" id="mp-prev-btn-index" title="<?= meel_te('music.mini.prev_title') ?>">
                    <i data-lucide="skip-back" style="width:16px;height:16px;"></i>
                </button>
                <button class="mp-btn mp-btn-primary" onclick="miniPlayPauseIndex()" id="mini-play-btn-index" title="<?= meel_te('music.mini.play_title') ?>">
                    <i data-lucide="play" style="width:18px;height:18px;"></i>
                </button>
                <button class="mp-btn mp-btn-ghost" onclick="miniNextIndex()" id="mp-next-btn-index" title="<?= meel_te('music.mini.next_title') ?>">
                    <i data-lucide="skip-forward" style="width:16px;height:16px;"></i>
                </button>
            </div>
            <div class="mp-right">
                <div class="mp-time">
                    <span id="mini-current-time-index">0:00</span>
                    <span class="mp-time-sep">/</span>
                    <span id="mini-duration-index">0:00</span>
                </div>
                <input type="range" id="mini-volume-index" class="mp-volume" min="0" max="1" step="0.01" value="1"
                       aria-label="Volume" title="Volume" oninput="miniSetVolumeIndex(this.value)">
                <button class="mp-btn mp-btn-ghost mp-close" onclick="closeMiniPlayerIndex()" title="<?= meel_te('common.action.close') ?>">
                    <i data-lucide="chevron-down" style="width:16px;height:16px;"></i>
                </button>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../partials/footer.php'; ?>
    <script src="../assets/js/shared/state-keys.js<?= meel_asset_version('assets/js/shared/state-keys.js') ?>"></script>
    <script src="../assets/js/shared/format-time.js<?= meel_asset_version('assets/js/shared/format-time.js') ?>"></script>
    <script src="../assets/js/shared/keyboard.js<?= meel_asset_version('assets/js/shared/keyboard.js') ?>"></script>
    <script src="../assets/js/compatibilitas/plyr.min.js<?= meel_asset_version('assets/js/compatibilitas/plyr.min.js') ?>"></script>
    <script src="../assets/js/shared/plyr-config.js<?= meel_asset_version('assets/js/shared/plyr-config.js') ?>"></script>
    <script src="../assets/js/shared/audio-engine.js<?= meel_asset_version('assets/js/shared/audio-engine.js') ?>"></script>
    <script src="../assets/js/shared/media-session.js<?= meel_asset_version('assets/js/shared/media-session.js') ?>"></script>
    <script src="../assets/js/shared/head-meta.js<?= meel_asset_version('assets/js/shared/head-meta.js') ?>"></script>
    <script src="../assets/js/shared/view-router.js<?= meel_asset_version('assets/js/shared/view-router.js') ?>"></script>
    <script src="../assets/js/music/shared/mini-player.js<?= meel_asset_version('assets/js/music/shared/mini-player.js') ?>"></script>
    <script src="../assets/js/music/view_playlist/view_playlist.js<?= meel_asset_version('assets/js/music/view_playlist/view_playlist.js') ?>"></script>
    <script>
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    </script>
    <script src="../assets/js/shared/htmx-lucide.js?v=<?= meel_asset_version('assets/js/shared/htmx-lucide.js') ?>"></script>
</body>

</html>

<!-- reference build: MEeL-C6H9N3O3 [d3280c553d1c6c61] -->
