<?php
ini_set('display_errors', 0);ini_set('display_startup_errors', 0);error_reporting(E_ALL);

require_once __DIR__ . '/../../../modules/core/helpers/i18n.php';
require_once __DIR__ . '/../../../auth/auth.php';
require_once __DIR__ . '/../api/config.php';

$user_id = $_SESSION['user_id'] ?? null;
$username = $_SESSION['username'] ?? null;
$is_logged_in = $user_id !== null;
$is_admin = $is_logged_in && is_admin($conn);

require_once __DIR__ . '/../../../modules/core/base_url.php';
$root = meel_base_url_path();

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$edit_song = null;
$edit_beatmap = null;
$edit_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($edit_id > 0 && $is_logged_in) {
    $stmt = $conn->prepare("SELECT * FROM arcade_song WHERE id = ? AND (user_id = ? OR ? = 'admin')");
    $role = $is_admin ? 'admin' : '';
    $stmt->bind_param("iis", $edit_id, $user_id, $role);
    $stmt->execute();
    $result = $stmt->get_result();
    $edit_song = $result->fetch_assoc();
    $stmt->close();
    if ($edit_song) {
        if (!empty($edit_song['beatmap_path']) && file_exists(__DIR__ . '/../' . $edit_song['beatmap_path'])) {
            $edit_beatmap = json_decode(file_get_contents(__DIR__ . '/../' . $edit_song['beatmap_path']), true);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
  <meta name="robots" content="noindex, nofollow">
  <title><?= meel_te('arcade.rhythm.manage_edit.meta_title') ?></title>
  <link rel="icon" type="image/png" href="<?= $root ?>/assets/MEeL.png">
  <link href="<?= $root ?>/assets/css/font.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= $root ?>/arcade/rhythm/assets/css/editor.css">
  <script>window.MEEL_BASE = <?= json_encode($root) ?>;</script>
</head>
<body>

  <?php if (!$is_logged_in): ?>
  <div class="auth-required">
    <div class="auth-card">
      <div class="auth-icon">🔒</div>
      <h2><?= meel_te('arcade.rhythm.manage_edit.login_title') ?></h2>
      <p><?= meel_te('arcade.rhythm.manage_edit.login_desc') ?></p>
      <a href="<?= $root ?>/auth/login" class="btn btn-primary"><?= meel_te('arcade.rhythm.manage_edit.login') ?></a>
      <a href="../manage/" class="btn btn-ghost"><?= meel_te('arcade.rhythm.manage_edit.back') ?></a>
    </div>
  </div>
  <?php else: ?>

  <nav class="nav-bar">
    <a href="./" class="nav-back"><?= meel_te('arcade.rhythm.manage_edit.back_link') ?></a>
    <div class="nav-brand">
      <span class="brand-icon">♪</span>
      <span><?= meel_te('arcade.rhythm.manage_edit.heading') ?></span>
      <?php if ($is_admin): ?>
        <span class="admin-badge">Admin</span>
      <?php endif; ?>
    </div>
    <div class="nav-actions">
      <span class="user-info">👤 <?= htmlspecialchars($username) ?></span>
    </div>
  </nav>

  <main class="editor-layout">

    <aside class="editor-sidebar">
      <div class="sidebar-section">
        <h3><?= meel_te('arcade.rhythm.manage_edit.metadata') ?></h3>
        <form id="beatmapForm" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

          <div class="form-group">
            <label><?= meel_te('arcade.rhythm.manage_edit.song_title_label') ?></label>
            <input type="text" name="title" id="f-title" required maxlength="120" placeholder="<?= meel_te('arcade.rhythm.manage_edit.song_title_placeholder') ?>">
          </div>

          <div class="form-group">
            <label><?= meel_te('arcade.rhythm.manage_edit.artist_label') ?></label>
            <input type="text" name="artist" id="f-artist" placeholder="<?= meel_te('arcade.rhythm.manage_edit.artist_placeholder') ?>">
          </div>

          <div class="form-row">
            <div class="form-group">
              <label><?= meel_te('arcade.rhythm.manage_edit.bpm_label') ?></label>
              <input type="number" name="bpm" id="f-bpm" required min="60" max="300" value="120">
            </div>
            <div class="form-group">
              <label><?= meel_te('arcade.rhythm.manage_edit.difficulty_label') ?></label>
              <select name="difficulty" id="f-difficulty">
                <option value="1">1 - Easy</option>
                <option value="2" selected>2 - Normal</option>
                <option value="3">3 - Hard</option>
                <option value="4">4 - Expert</option>
                <option value="5">5 - Insane</option>
              </select>
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label><?= meel_te('arcade.rhythm.manage_edit.color1') ?></label>
              <input type="color" name="color_primary" id="f-color1" value="#ec4899">
            </div>
            <div class="form-group">
              <label><?= meel_te('arcade.rhythm.manage_edit.color2') ?></label>
              <input type="color" name="color_secondary" id="f-color2" value="#a855f7">
            </div>
          </div>

          <div class="form-group">
            <label><?= meel_te('arcade.rhythm.manage_edit.audio_file_label') ?> <small><?= meel_te('arcade.rhythm.manage_edit.audio_file_hint') ?></small></label>
            <div class="file-drop" id="audio-drop">
              <input type="file" name="audio" id="f-audio" accept="audio/*" required>
              <div class="file-drop-label" id="audio-label"><?= meel_te('arcade.rhythm.manage_edit.pick_drag_audio') ?></div>
              <div class="file-drop-info" id="audio-info"></div>
            </div>
          </div>

          <div class="form-group">
            <label><?= meel_te('arcade.rhythm.manage_edit.cover_label') ?> <small><?= meel_te('arcade.rhythm.manage_edit.optional') ?></small></label>
            <div class="file-drop" id="cover-drop">
              <input type="file" name="cover" id="f-cover" accept="image/*">
              <div class="file-drop-label" id="cover-label"><?= meel_te('arcade.rhythm.manage_edit.pick_cover') ?></div>
              <img id="cover-preview" class="cover-preview" alt="<?= meel_te('arcade.rhythm.manage_edit.cover_alt') ?>">
            </div>
          </div>
        </form>
      </div>

      <div class="sidebar-section">
        <h3><?= meel_te('arcade.rhythm.manage_edit.editor_controls') ?></h3>
        <div class="editor-controls">
          <button id="btnPlayPause" class="btn btn-sm" onclick="togglePlayback()"><?= meel_te('arcade.rhythm.manage_edit.play') ?></button>
          <button id="btnStop" class="btn btn-sm" onclick="stopPlayback()"><?= meel_te('arcade.rhythm.manage_edit.stop') ?></button>
          <button class="btn btn-sm" onclick="clearNotes()"><?= meel_te('arcade.rhythm.manage_edit.clear') ?></button>
        </div>
        <div class="editor-stats">
          <div class="stat-item">
            <span><?= meel_te('arcade.rhythm.manage_edit.note') ?></span>
            <span id="noteCount">0</span>
          </div>
          <div class="stat-item">
            <span><?= meel_te('arcade.rhythm.manage_edit.duration') ?></span>
            <span id="durationDisplay">0:00</span>
          </div>
          <div class="stat-item">
            <span><?= meel_te('arcade.rhythm.manage_edit.position') ?></span>
            <span id="positionDisplay">0:00</span>
          </div>
        </div>
        <div class="form-group">
          <label><?= meel_te('arcade.rhythm.manage_edit.zoom') ?> <span id="zoomPercent" style="color:var(--accent-cyan);font-family:var(--font-mono)">100%</span></label>
          <input type="range" id="zoomSlider" min="1" max="10" value="3" oninput="setZoom(this.value)">
        </div>
        <div class="form-group">
          <label><?= meel_te('arcade.rhythm.manage_edit.snap') ?></label>
          <select id="snapSelect" onchange="setSnap(this.value)">
            <option value="0"><?= meel_te('arcade.rhythm.manage_edit.snap_off') ?></option>
            <option value="4">1/4 Beat</option>
            <option value="8" selected>1/8 Beat</option>
            <option value="16">1/16 Beat</option>
          </select>
        </div>
      </div>

      <div class="sidebar-section">
        <h3><?= meel_te('arcade.rhythm.manage_edit.note_info') ?></h3>
        <div id="noteInfoPanel">
          <p class="empty-text"><?= meel_te('arcade.rhythm.manage_edit.note_info_empty') ?></p>
        </div>
      </div>

      <div class="sidebar-section">
        <h3><?= meel_te('arcade.rhythm.manage_edit.shortcuts') ?></h3>
        <div class="editor-stats">
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_click') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_click_desc') ?></span></div>
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_drag') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_drag_desc') ?></span></div>
          <div class="stat-item"><span style="color:#fbbf24"><?= meel_te('arcade.rhythm.manage_edit.sc_gold') ?></span><span style="color:#fbbf24"><?= meel_te('arcade.rhythm.manage_edit.sc_gold_desc') ?></span></div>
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_delete') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_delete_desc') ?></span></div>
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_right') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_right_desc') ?></span></div>
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_undo') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_undo_desc') ?></span></div>
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_space') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_space_desc') ?></span></div>
          <div class="stat-item"><span><?= meel_te('arcade.rhythm.manage_edit.sc_seek') ?></span><span><?= meel_te('arcade.rhythm.manage_edit.sc_seek_desc') ?></span></div>
        </div>
        <div class="gold-hint"><?= meel_te('arcade.rhythm.manage_edit.gold_hint') ?></div>
      </div>

      <div class="sidebar-section">
        <button id="btnUpload" class="btn btn-primary btn-full" onclick="uploadBeatmap()" style="padding:12px;font-size:13px;">
          <?= meel_te('arcade.rhythm.manage_edit.upload_beatmap') ?>
        </button>
      </div>
    </aside>

    <section class="editor-main">
      <div class="editor-canvas-wrap" id="canvasWrap">
        <canvas id="editorCanvas"></canvas>

        <audio id="audioPlayer" preload="auto"></audio>

        <div id="audioPromptOverlay" class="audio-prompt-overlay">
          <div class="audio-prompt-card">
            <div class="audio-prompt-icon">🎵</div>
            <h3><?= meel_te('arcade.rhythm.manage_edit.pick_audio_title') ?></h3>
            <p><?= meel_te('arcade.rhythm.manage_edit.pick_audio_desc') ?></p>
            <div class="audio-prompt-formats">MP3 · OGG · OPUS · FLAC · WAV</div>
            <div class="audio-prompt-arrow"><?= meel_te('arcade.rhythm.manage_edit.upload_music_first') ?></div>
          </div>
        </div>
      </div>
      <div class="editor-timeline">
        <div class="timeline-bar" id="timelineBar">
          <div class="timeline-progress" id="timelineProgress"></div>
          <div class="timeline-cursor" id="timelineCursor"></div>
        </div>
      </div>
    </section>

  </main>

  <div id="uploadOverlay" class="overlay hidden">
    <div class="overlay-card">
      <div class="spinner"></div>
      <div class="overlay-title"><?= meel_te('arcade.rhythm.manage_edit.uploading_title') ?></div>
      <div class="overlay-status" id="uploadStatus"><?= meel_te('arcade.rhythm.manage_edit.sending') ?></div>
      <div class="progress-track">
        <div class="progress-bar" id="uploadProgress"></div>
      </div>
    </div>
  </div>

  <script src="<?= $root ?>/assets/js/compatibilitas/sweetalert2.all.min.js"></script>
  <script src="<?= $root ?>/assets/js/compatibilitas/script.min.js"></script>
  <script>
    const CSRF_TOKEN = '<?= $_SESSION['csrf_token'] ?>';
    const IS_ADMIN = <?= $is_admin ? 'true' : 'false' ?>;
    const EDIT_SONG = <?= $edit_song ? json_encode($edit_song) : 'null' ?>;
    const EDIT_BEATMAP = <?= $edit_beatmap ? json_encode($edit_beatmap) : 'null' ?>;

    window.__editorNotes = [];
  </script>

  <script>
    function uploadBeatmap() {
      var form = document.getElementById('beatmapForm');
      if (!form) return;
      var formData = new FormData(form);

      var title = formData.get('title');
      if (!title || title.trim() === '') {
        if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.error_title')) ?>,text:<?= json_encode(meel_t('arcade.rhythm.manage_edit.title_required')) ?>,icon:'error',confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
        else alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.title_required')) ?>);
        return;
      }
      if (!formData.get('audio') || formData.get('audio').size === 0) {
        if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.error_title')) ?>,text:<?= json_encode(meel_t('arcade.rhythm.manage_edit.audio_required')) ?>,icon:'error',confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
        else alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.audio_required')) ?>);
        return;
      }
      var currentNotes = window.__editorNotes || [];
      if (currentNotes.length < 10) {
        if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.error_title')) ?>,text:<?= json_encode(meel_t('arcade.rhythm.manage_edit.min_notes', ['n' => '%N%'])) ?>.replace('%N%', currentNotes.length),icon:'error',confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
        else alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.min_notes_short', ['n' => '%N%'])) ?>.replace('%N%', currentNotes.length));
        return;
      }

      currentNotes.sort(function(a,b){return a.t-b.t;});
      formData.set('beatmap_json', JSON.stringify({notes: currentNotes}));
      if (typeof EDIT_SONG !== 'undefined' && EDIT_SONG) {
        formData.set('song_id', EDIT_SONG.id);
      }

      var overlay = document.getElementById('uploadOverlay');
      overlay.classList.remove('hidden');
      document.getElementById('uploadStatus').textContent = <?= json_encode(meel_t('arcade.rhythm.manage_edit.sending_dots')) ?>;

      var xhr = new XMLHttpRequest();
      xhr.open('POST', $root + '/arcade/rhythm/api/upload', true);
      xhr.upload.onprogress = function(e) {
        if (e.lengthComputable) {
          var pct = Math.round(e.loaded / e.total * 100);
          document.getElementById('uploadProgress').style.width = pct + '%';
          document.getElementById('uploadStatus').textContent = <?= json_encode(meel_t('arcade.rhythm.manage_edit.sending_pct', ['n' => '%N%'])) ?>.replace('%N%', pct);
        }
      };
      xhr.onload = function() {
        overlay.classList.add('hidden');
        try {
          var res = JSON.parse(xhr.responseText);
          if (res.success) {
            if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.success_title')) ?>,text:<?= json_encode(meel_t('arcade.rhythm.manage_edit.upload_success')) ?>,icon:'success',timer:3000,confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
            setTimeout(function(){ window.location.reload(); }, 1500);
          } else {
            if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.error_title')) ?>,text:res.error||<?= json_encode(meel_t('arcade.rhythm.manage_edit.upload_failed')) ?>,icon:'error',confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
            else alert(res.error || <?= json_encode(meel_t('arcade.rhythm.manage_edit.upload_failed')) ?>);
          }
        } catch(ex) {
          if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.error_title')) ?>,text:<?= json_encode(meel_t('arcade.rhythm.manage_edit.invalid_response', ['n' => '%N%'])) ?>.replace('%N%', xhr.status),icon:'error',confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
          else alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.invalid_response_short', ['n' => '%N%'])) ?>.replace('%N%', xhr.status));
        }
      };
      xhr.onerror = function() {
        overlay.classList.add('hidden');
        if (typeof Swal !== 'undefined') Swal.fire({title:<?= json_encode(meel_t('arcade.rhythm.manage_edit.error_title')) ?>,text:<?= json_encode(meel_t('arcade.rhythm.manage_edit.connection_failed')) ?>,icon:'error',confirmButtonColor:'#db2777',background:'#0e1118',color:'#fff'});
        else alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.connection_failed')) ?>);
      };
      xhr.send(formData);
    }

    function deleteSong(id) {
      if (!confirm(<?= json_encode(meel_t('arcade.rhythm.manage_edit.delete_confirm')) ?>)) return;
      var fd = new FormData();
      fd.append('song_id', id);
      fd.append('csrf_token', CSRF_TOKEN);
      fetch($root + '/arcade/rhythm/api/delete', {method:'POST', body:fd})
        .then(function(r){return r.json();})
        .then(function(res){
          if (res.success) { alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.deleted')) ?>); setTimeout(function(){location.reload();}, 1000); }
          else alert(res.error || <?= json_encode(meel_t('arcade.rhythm.manage_edit.delete_failed')) ?>);
        })
        .catch(function(){ alert(<?= json_encode(meel_t('arcade.rhythm.manage_edit.delete_failed_full')) ?>); });
    }
  </script>

  <script type="module" src="<?= $root ?>/arcade/rhythm/assets/js/editor/main.js"></script>
  <?php endif; ?>
</body>
</html>

<!-- reference build: MEeL-C3H7NO2S [356a41bdfe67b293] -->
