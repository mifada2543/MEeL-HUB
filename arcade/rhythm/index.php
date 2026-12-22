<?php
/** @var \mysqli $conn */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once __DIR__ . '/../../modules/core/helpers/i18n.php';
require_once __DIR__ . '/api/config.php';
$root = meel_base_url_path();
$og_image_url = (function_exists('detectProtocol') ? detectProtocol() : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $root . '/assets/og-image.png';
$csrf = $_SESSION['csrf_token'];
$is_logged_in = isset($_SESSION['user_id']);
$username = $_SESSION['username'] ?? null;
$user_role = $is_logged_in ? get_user_role($conn, (int)$_SESSION['user_id']) : null;
$is_admin = ($user_role === 'admin');
$builtin_songs = [];
$index_path = __DIR__ . '/songs/_index.json';
if (file_exists($index_path)) {
    $raw = file_get_contents($index_path);
    $builtin_data = json_decode($raw, true);
    if (is_array($builtin_data)) {
        foreach ($builtin_data as $s) {
            if (!is_array($s)) continue;
            $builtin_songs[] = [
                'id' => $s['id'],
                'title' => $s['title'],
                'artist' => $s['artist'],
                'bpm' => $s['bpm'],
                'difficulty' => $s['difficulty'],
                'difficulty_label' => $s['difficultyLabel'] ?? meel_t('arcade.rhythm.lobby.normal'),
                'duration' => $s['duration'] ?? 60,
                'note_count' => $s['noteCount'] ?? 0,
                'color' => $s['color'] ?? ['#ec4899', '#a855f7'],
                'emoji' => $s['emoji'] ?? '♪',
                'type' => 'builtin',
                'cover_url' => 'songs/' . $s['id'] . '/cover.svg',
                'audio_url' => null,
                'user_id' => null,
                'username' => null,
                'play_count' => 0,
                'created_at' => null,
            ];
        }
    }
}
$custom_songs = [];
if ($conn && $conn->connect_errno === 0) {
    $result = $conn->query(
        "SELECT s.id, s.title, s.artist, s.bpm, s.difficulty, s.difficulty_label,
                s.duration, s.note_count, s.audio_file, s.cover_file,
                s.color_primary, s.color_secondary, s.play_count, s.created_at,
                s.user_id, u.username
         FROM arcade_song s
         LEFT JOIN users u ON s.user_id = u.id
         WHERE s.is_active = 1
         ORDER BY s.created_at DESC
         LIMIT 100"
    );
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $cover_url = $row['cover_file'] ? ('uploads/cover/' . $row['cover_file']) : null;
            $custom_songs[] = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'artist' => $row['artist'],
                'bpm' => (int) $row['bpm'],
                'difficulty' => (int) $row['difficulty'],
                'difficulty_label' => $row['difficulty_label'],
                'duration' => (int) $row['duration'],
                'note_count' => (int) $row['note_count'],
                'color' => [$row['color_primary'], $row['color_secondary']],
                'emoji' => '🎵',
                'type' => 'custom',
                'cover_url' => $cover_url,
                'audio_url' => 'uploads/audio/' . $row['audio_file'],
                'user_id' => (int) $row['user_id'],
                'username' => $row['username'] ?? meel_t('arcade.rhythm.lobby.unknown_user'),
                'play_count' => (int) $row['play_count'],
                'created_at' => $row['created_at'],
            ];
        }
    }
}
$all_songs = array_merge($builtin_songs, $custom_songs);
$songs_json = json_encode($all_songs, JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="<?= meel_te('arcade.rhythm.lobby.meta_desc') ?>" />
  <meta property="og:title" content="<?= meel_te('arcade.rhythm.lobby.og_title') ?>" />
  <meta property="og:description" content="<?= meel_te('arcade.rhythm.lobby.og_desc') ?>" />
  <meta property="og:image" content="<?= htmlspecialchars($og_image_url, ENT_QUOTES, 'UTF-8') ?>" />
  <meta property="og:image:alt" content="<?= meel_te('arcade.rhythm.lobby.og_title') ?>" />
  <meta property="og:image:width" content="1200" />
  <meta property="og:image:height" content="630" />
  <meta name="twitter:card" content="summary_large_image" />
  <link rel="manifest" href="../assets/manifest.json" />
  <title>MEeL!Mania</title>
  <link rel="icon" type="image/png" href="<?= $root ?>/assets/MEeL.png" />
  <link href="<?= $root ?>/assets/css/font.css" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/lobby.css?v=<?= filemtime(__DIR__ . '/assets/css/lobby.css') ?>" />
  <script>window.MEEL_BASE = <?= json_encode($root) ?>;</script>
  <?php meel_i18n_script(['common', 'js', 'arcade']); ?>
  <script src="<?= $root ?>/assets/js/shared/i18n.js<?= meel_asset_version('assets/js/shared/i18n.js') ?>"></script>
<script>(function(){try{var t=localStorage.getItem("meel_theme");document.documentElement.setAttribute("data-theme",t==="light"?"light":"dark");if(t!=="light")document.documentElement.classList.add("dark");}catch(e){document.documentElement.setAttribute("data-theme","dark");}})();</script>
  <link rel="stylesheet" href="<?= $root ?>/arcade/assets/css/arcade-theme.css?v=<?= @filemtime(__DIR__ . "/../../arcade/assets/css/arcade-theme.css") ?>" />
</head>
<body class="rhythm-lobby">
<!-- reference build: MEeL-C8H11NO2 [3c4dc6d7024644fc] -->
  <canvas id="bgCanvas"></canvas>
  <div class="bg-overlay"></div>
  <nav class="nav-bar">
    <a href="../" class="nav-back" title="<?= meel_te('arcade.rhythm.lobby.back_arcade') ?>">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
    </a>
    <div class="nav-brand">
      <span class="brand-icon">♪</span>
      <span class="brand-text">MEeL!Mania</span>
    </div>
    <div class="nav-actions">
      <a href="<?= $root ?>/profile/" class="nav-btn" title="<?= meel_te('nav.settings_title') ?>" aria-label="<?= meel_te('nav.settings_title') ?>" style="text-decoration:none;">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>
      </a>
      <?php if ($is_logged_in): ?>
        <a href="manage/" class="nav-btn" title="<?= meel_te('arcade.rhythm.lobby.manage_beatmap') ?>" style="text-decoration:none;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
        </a>
      <?php endif; ?>
      <button id="btnSettings" class="nav-btn" title="<?= meel_te('arcade.rhythm.lobby.settings') ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>
      </button>
      <button id="btnStats" class="nav-btn" title="<?= meel_te('arcade.rhythm.lobby.stats') ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
      </button>
    </div>
  </nav>
  <main class="main-content">
    <section class="hero">
      <div class="hero-glow"></div>
      <h1 class="hero-title">
        <span class="hero-note">♪</span>
        MEeL<span class="hero-accent">!Mania</span>
      </h1>
      <p class="hero-sub"><?= meel_te('arcade.rhythm.lobby.hero_sub') ?></p>
    </section>
    <section class="song-section">
      <div class="section-header">
        <h2 class="section-title"><?= meel_te('arcade.rhythm.lobby.pick_song') ?></h2>
        <div class="sort-group">
          <button class="sort-btn active" data-sort="default"><?= meel_te('arcade.rhythm.lobby.sort_default') ?></button>
          <button class="sort-btn" data-sort="bpm">BPM</button>
          <button class="sort-btn" data-sort="difficulty"><?= meel_te('arcade.rhythm.lobby.sort_hard') ?></button>
        </div>
      </div>
      <div id="songGrid" class="song-grid" style="--songs: <?= count($all_songs) ?>"></div>
    </section>
    <section class="speed-section">
      <h3 class="speed-title"><?= meel_te('arcade.rhythm.lobby.speed_title') ?></h3>
      <div class="speed-options">
        <button class="speed-btn" data-speed="1.0"><span class="speed-icon">○</span><span class="speed-label"><?= meel_te('arcade.rhythm.lobby.speed_chill') ?></span><span class="speed-val">1.0×</span></button>
        <button class="speed-btn selected" data-speed="1.5"><span class="speed-icon">◎</span><span class="speed-label"><?= meel_te('arcade.rhythm.lobby.normal') ?></span><span class="speed-val">1.5×</span></button>
        <button class="speed-btn" data-speed="2.0"><span class="speed-icon">●</span><span class="speed-label"><?= meel_te('arcade.rhythm.lobby.speed_fast') ?></span><span class="speed-val">2.0×</span></button>
        <button class="speed-btn" data-speed="2.5"><span class="speed-icon">◉</span><span class="speed-label"><?= meel_te('arcade.rhythm.lobby.speed_insane') ?></span><span class="speed-val">2.5×</span></button>
      </div>
    </section>
    <div class="play-area">
      <button id="btnPlay" class="play-btn" disabled>
        <span class="play-btn-glow"></span>
        <svg class="play-icon" width="28" height="28" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"/></svg>
        <span class="play-text"><?= meel_te('arcade.rhythm.lobby.pick_song_first') ?></span>
      </button>
    </div>
  </main>
  <div id="settingsPanel" class="panel-overlay hidden">
    <div class="panel settings-panel">
      <div class="panel-header"><h2><?= meel_te('arcade.rhythm.lobby.settings') ?></h2><button class="panel-close" id="closeSettings">✕</button></div>
      <div class="panel-body">
        <div class="setting-row"><label><?= meel_te('arcade.rhythm.lobby.volume_sfx') ?></label><input type="range" id="sfxVolume" min="0" max="100" value="70" class="slider" /><span id="sfxVolumeVal" class="slider-val">70%</span></div>
        <div class="setting-row"><label><?= meel_te('arcade.rhythm.lobby.volume_bgm') ?></label><input type="range" id="bgmVolume" min="0" max="100" value="50" class="slider" /><span id="bgmVolumeVal" class="slider-val">50%</span></div>
        <div class="setting-row"><label><?= meel_te('arcade.rhythm.lobby.note_size') ?></label><div class="radio-group"><button class="radio-btn" data-note-size="small"><?= meel_te('arcade.rhythm.lobby.note_small') ?></button><button class="radio-btn active" data-note-size="normal"><?= meel_te('arcade.rhythm.lobby.normal') ?></button><button class="radio-btn" data-note-size="large"><?= meel_te('arcade.rhythm.lobby.note_large') ?></button></div></div>
        <div class="setting-row"><label><?= meel_te('arcade.rhythm.lobby.bg_dim') ?></label><input type="range" id="bgDim" min="0" max="100" value="80" class="slider" /><span id="bgDimVal" class="slider-val">80%</span></div>
        <div class="setting-row"><label><?= meel_te('arcade.rhythm.lobby.reset_all') ?></label><button id="btnResetAll" class="btn-danger"><?= meel_te('arcade.rhythm.lobby.reset_scores') ?></button></div>
      </div>
    </div>
  </div>
  <div id="statsPanel" class="panel-overlay hidden">
    <div class="panel stats-panel">
      <div class="panel-header"><h2><?= meel_te('arcade.rhythm.lobby.player_stats') ?></h2><button class="panel-close" id="closeStats">✕</button></div>
      <div class="panel-body" id="statsBody"></div>
    </div>
  </div>
  <div id="toast" class="toast hidden"></div>
  <script>
    window.MANIA_SONGS = <?= $songs_json ?>;
    window.MANIA_CSRF = <?= json_encode($csrf) ?>;
    window.MANIA_IS_LOGGED_IN = <?= $is_logged_in ? 'true' : 'false' ?>;
  </script>
  <script src="assets/js/lobby.js?v=<?= filemtime(__DIR__ . '/assets/js/lobby.js') ?>"></script>
</body>
</html>
