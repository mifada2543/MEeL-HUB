<?php
/* reference build: MEeL-C9H11NO2 [1ef9ad1b13b807ed] */

require_once __DIR__ . '/../../auth/config.php';
require_once __DIR__ . '/../../modules/core/helpers.php';
require_once __DIR__ . '/controller/boot_config.php';
$title = "Arena Catur Pintar";
$description = "Arena Catur Pintar - Main catur dengan teman, AI, atau LAN";
$chess_csrf = $_SESSION['csrf_token'] ?? '';
$chess_boot = chess_boot_config($_GET, isset($_SESSION['user_id']));
if ($chess_boot['requiresLogin']) {
    header('Location: ../../auth/login.php');
    exit;
}
?>
<!doctype html>
<html lang="<?= meel_locale() ?>">

<head>
<?php
$_META_TITLE = $title;
$_META_DESC = $description;
include __DIR__ . '/../../partials/link.php';
$scripts_root = '../../';
include __DIR__ . '/../../partials/scripts.php';
?>

  <link href="assets/css/chess.css?v=<?= @filemtime(__DIR__ . '/assets/css/chess.css') ?>" rel="stylesheet" />
</head>

<body class="chess-page min-h-screen flex flex-col font-sans">
  <header class="chess-header sticky top-0 z-50 px-4 py-3">
    <div class="max-w-6xl mx-auto flex justify-between items-center gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <button id="btn-nav-toggle" class="chess-icon-btn hidden" title="Buka menu" aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="nav-panel">
          <i data-lucide="menu" class="w-4 h-4"></i>
        </button>
        <img src="../../assets/MEeL.png" class="w-6 h-6 cursor-pointer shrink-0" alt="logo catur" onclick="window.location.href='../'" title="Kembali ke arcade" />
        <div class="min-w-0">
          <h1 class="chess-brand">MEeL<span>-Chess</span></h1>
          <p class="chess-brand-sub">Klasik &amp; Interaktif</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <button id="btn-history" class="chess-icon-btn history-header-btn" title="Riwayat &amp; penyimpanan" aria-label="Riwayat dan penyimpanan">
          <i data-lucide="history" class="w-4 h-4"></i>
          <span id="history-count-badge" class="history-count-badge hidden">0/50</span>
        </button>
        <a href="../../profile/" class="chess-icon-btn" title="Pengaturan" aria-label="Pengaturan">
          <i data-lucide="settings" class="w-4 h-4"></i>
        </a>
        <button id="btn-sound-toggle" class="chess-icon-btn" title="Matikan suara" aria-label="Matikan suara" aria-pressed="false">
          <i data-lucide="volume-2" class="w-4 h-4"></i>
        </button>
        <button id="btn-flip-board" class="chess-btn chess-btn--ghost" title="Putar papan" aria-label="Putar papan" aria-pressed="false">
          <i data-lucide="refresh-cw" class="w-4 h-4"></i>
          <span class="hidden sm:inline">Putar Papan</span>
        </button>
        <button id="btn-restart" class="chess-btn chess-btn--ghost" title="Mulai ulang permainan" aria-label="Ulangi permainan">
          <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
          <span class="hidden sm:inline">Ulangi</span>
        </button>
      </div>
    </div>
  </header>

  <div id="nav-backdrop" class="chess-nav-backdrop hidden"></div>

  <main class="flex-1 max-w-6xl w-full mx-auto p-4 flex flex-col lg:flex-row gap-6 items-start justify-center mt-4">

    <aside id="nav-panel" class="chess-nav w-full lg:w-80 flex flex-col gap-4 shrink-0 order-2 lg:order-1" aria-label="Menu permainan">
      <div class="chess-card">
        <div class="chess-card__head">
          <h2 class="chess-card__title">
            <i data-lucide="gamepad-2" class="w-4 h-4"></i> Mulai Permainan
          </h2>
          <button id="btn-nav-close" class="chess-icon-btn" title="Tutup menu" aria-label="Tutup menu">
            <i data-lucide="x" class="w-4 h-4"></i>
          </button>
        </div>
        <div class="flex flex-col gap-3 mt-4">
          <button id="mode-vs-local" class="mode-btn is-active" aria-pressed="true" title="Main catur dua pemain di satu perangkat">
            <div class="mode-btn__main">
              <i data-lucide="users" class="mode-btn__icon"></i>
              <div>
                <p class="mode-btn__title">Lawan Teman</p>
                <p class="mode-btn__desc">2 pemain, satu perangkat</p>
              </div>
            </div>
            <div class="mode-indicator" aria-hidden="true"></div>
          </button>
          <button id="mode-vs-ai" class="mode-btn" aria-pressed="false" title="Main catur melawan komputer (AI)">
            <div class="mode-btn__main">
              <i data-lucide="cpu" class="mode-btn__icon"></i>
              <div>
                <p class="mode-btn__title">Lawan Komputer</p>
                <p class="mode-btn__desc">Main melawan AI</p>
              </div>
            </div>
            <div class="mode-indicator" aria-hidden="true"></div>
          </button>
          <button id="mode-vs-online" class="mode-btn" aria-pressed="false" title="Main catur dengan pemain lain lewat jaringan lokal">
            <div class="mode-btn__main">
              <i data-lucide="globe" class="mode-btn__icon"></i>
              <div>
                <p class="mode-btn__title">Multiplayer LAN</p>
                <p class="mode-btn__desc">Main lintas perangkat via LAN</p>
              </div>
            </div>
            <div class="mode-indicator" aria-hidden="true"></div>
          </button>
          <button id="btn-load-last-game" class="chess-btn chess-btn--ghost w-full hidden" title="Muat permainan terakhir dari penyimpanan browser" aria-label="Muat permainan terakhir dari penyimpanan browser">
            <i data-lucide="history" class="w-4 h-4"></i> Muat Permainan Terakhir
          </button>
        </div>
      </div>

      <div id="multiplayer-panel" class="chess-card flex flex-col gap-4 hidden">
        <div class="chess-card__head">
          <span class="chess-card__title"><i data-lucide="globe" class="w-4 h-4"></i> Multiplayer</span>
          <span id="room-status-badge" class="chess-badge">Offline</span>
        </div>
        <div class="space-y-2">
          <div class="chess-panel">
            <p class="chess-label">Kode Room</p>
            <p id="room-code-display" class="room-code">-</p>
          </div>
          <div class="grid grid-cols-2 gap-2 text-xs">
            <div class="chess-panel">
              <p class="chess-label">Anda</p>
              <p id="room-color" class="room-value">-</p>
            </div>
            <div class="chess-panel">
              <p class="chess-label">Status</p>
              <p id="room-status" class="room-value" aria-live="polite">Belum bergabung ke room.</p>
            </div>
          </div>
        </div>
        <button id="btn-leave-room" class="chess-btn chess-btn--ghost" title="Keluar dari mode multiplayer" aria-label="Keluar dari mode multiplayer">Keluar</button>
      </div>

    </aside>

    <section class="flex-1 flex flex-col items-center justify-center w-full max-w-[560px] order-1 lg:order-2 self-center">
      <div class="w-full flex flex-wrap items-center justify-between gap-2 mb-3 px-1">
        <div class="flex items-center gap-2 min-w-0">
          <span id="game-status-badge" class="chess-badge chess-badge--active">Berlangsung</span>
          <span id="board-room-chip" class="board-room-chip hidden"></span>
        </div>
        <p id="turn-indicator-text" class="turn-text" aria-live="polite">Giliran Putih</p>
      </div>

      <div id="board-area" class="board-area w-full">
        <div id="player-strip-black" class="player-strip">
          <div class="player-strip__identity">
            <span class="player-avatar"><i data-lucide="user" class="w-4 h-4"></i></span>
            <div class="min-w-0">
              <p id="player-black-name" class="player-name">Hitam</p>
              <p id="player-black-sub" class="player-sub">Pemain 2</p>
            </div>
          </div>
          <div class="player-strip__meta">
            <div id="check-alert-black" class="check-alert hidden">
              <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Skak
            </div>
            <div id="captured-black" class="captured-list"></div>
            <span id="material-black" class="material-badge hidden"></span>
            <span class="turn-dot turn-dot--black player-turn-dot" aria-hidden="true"></span>
          </div>
        </div>

        <div class="relative w-full aspect-square rounded-lg shadow-2xl shadow-black/50 board-surface">
          <div id="chess-board" class="grid grid-cols-8 grid-rows-8 w-full h-full overflow-hidden cursor-pointer select-none transition-transform duration-500 ease-in-out" role="group" aria-label="Papan catur"></div>
          <div id="game-over-overlay" class="chess-overlay hidden opacity-0">
            <div class="chess-modal chess-review-card animate-pop">
              <h3 id="game-over-title" class="chess-modal__title">Permainan Selesai</h3>
              <p id="game-over-result" class="review-card__reason" aria-live="polite">Permainan selesai.</p>

              <div class="review-coach">
                <div class="review-coach__avatar"><i data-lucide="bot" class="w-4 h-4"></i></div>
                <p id="game-over-coach">Mari tinjau momen kunci permainan ini.</p>
              </div>

              <div id="review-quick-stats" class="review-quick-stats hidden">
                <div class="review-stat"><span id="review-stat-good">0</span><small>Baik</small></div>
                <div class="review-stat"><span id="review-stat-best">0</span><small>Terbaik</small></div>
                <div class="review-stat"><span id="review-stat-excellent">0</span><small>Sangat Baik</small></div>
              </div>

              <p id="game-save-status" class="game-save-status hidden" aria-live="polite"></p>

              <button id="btn-open-lens" class="chess-btn chess-btn--primary w-full" title="Buka MEeL-Lens untuk meninjau permainan">
                <i data-lucide="scan-search" class="w-4 h-4"></i> Ulasan Permainan
              </button>
              <button id="btn-history-overlay" class="chess-btn chess-btn--ghost w-full hidden" title="Buka riwayat pertandingan lokal">
                <i data-lucide="history" class="w-4 h-4"></i> Riwayat Pertandingan
              </button>

              <div id="rematch-actions" class="hidden flex flex-col gap-2 w-full">
                <button id="btn-rematch" class="chess-btn chess-btn--primary" title="Ajukan tanding ulang kepada lawan" aria-label="Ajukan tanding ulang kepada lawan">
                  <i data-lucide="refresh-ccw" class="w-4 h-4"></i> Tanding Ulang
                </button>
                <button id="btn-exit-game" class="chess-btn chess-btn--ghost" title="Akhiri sesi dan kembali ke mode Lawan Teman" aria-label="Akhiri sesi dan kembali ke mode Lawan Teman">
                  <i data-lucide="log-out" class="w-4 h-4"></i> Keluar
                </button>
              </div>
              <button id="btn-restart-overlay" class="chess-btn chess-btn--ghost w-full" title="Mulai permainan baru">
                <i data-lucide="play" class="w-4 h-4"></i> <span id="restart-overlay-label">Main Baru</span>
              </button>
            </div>
          </div>

          <div id="color-picker-overlay" class="chess-overlay hidden opacity-0">

            <div id="cp-pick" class="chess-modal animate-pop">
              <div class="chess-modal__icon">
                <i data-lucide="globe" class="w-7 h-7"></i>
              </div>
              <h3 class="chess-modal__title">Pilih Warna</h3>
              <p class="chess-modal__text">Putih — buat room dan tunggu lawan.<br>Hitam — gabung dengan Kode Room.</p>
              <div class="grid grid-cols-2 gap-3">
                <button id="btn-pick-white" class="pick-btn pick-btn--white" title="Main sebagai Putih — buat room baru" aria-label="Main sebagai Putih dan buat room baru">
                  <i data-lucide="circle" class="w-6 h-6"></i>
                  <span class="pick-btn__title">Putih</span>
                  <span class="pick-btn__sub">Buat Room</span>
                </button>
                <button id="btn-pick-black" class="pick-btn pick-btn--black" title="Main sebagai Hitam — gabung memakai Kode Room" aria-label="Main sebagai Hitam dan gabung room memakai Kode Room">
                  <i data-lucide="circle" class="w-6 h-6"></i>
                  <span class="pick-btn__title">Hitam</span>
                  <span class="pick-btn__sub">Gabung Room</span>
                </button>
              </div>
            </div>

            <div id="cp-waiting" class="chess-modal animate-pop hidden">
              <div class="chess-spinner"></div>
              <h3 class="chess-modal__title">Menunggu Lawan</h3>
              <p class="chess-modal__text">Bagikan Kode Room ini ke lawan:</p>
              <p id="cp-room-code" class="room-code room-code--lg">-</p>
              <button id="btn-cancel-waiting" class="chess-btn chess-btn--ghost" title="Batal — kembali ke pilihan warna" aria-label="Batal menunggu lawan dan kembali ke pilihan warna">BATAL</button>
            </div>
          </div>

          <div id="bot-setup-overlay" class="chess-overlay hidden opacity-0">
            <div class="chess-modal bot-setup-card animate-pop">
              <button id="btn-close-bot-setup" class="chess-icon-btn chess-modal-close" title="Tutup pengaturan bot" aria-label="Tutup pengaturan bot">
                <i data-lucide="x" class="w-4 h-4"></i>
              </button>
              <div class="chess-modal__icon">
                <i data-lucide="cpu" class="w-6 h-6"></i>
              </div>
              <h3 class="chess-modal__title">Lawan Komputer</h3>
              <p class="chess-modal__text">Pilih model, warna, dan tingkat kesulitan, lalu tekan Mulai.</p>
              <div class="w-full text-left">
                <label class="chess-label">Model Bot</label>
                <div class="diff-grid" role="group" aria-label="Model bot">
                  <button data-bot-model="meel" class="diff-btn is-active" aria-pressed="true" title="Pilih model bot: MEeL">MEeL</button>
                  <button data-bot-model="stockfish-lite" class="diff-btn" aria-pressed="false" title="Pilih model bot: Stockfish Lite">Stockfish Lite</button>
                  <button data-bot-model="stockfish" class="diff-btn" aria-pressed="false" title="Pilih model bot: Stockfish">Stockfish</button>
                </div>
                <label class="chess-label bot-setup-label">Tingkat Kesulitan AI</label>
                <div class="diff-grid diff-grid--2" role="group" aria-label="Tingkat kesulitan AI">
                  <button data-level="easy" class="diff-btn is-active" aria-pressed="true" title="Tingkat kesulitan AI: Mudah · 750-950">Mudah (750-950)</button>
                  <button data-level="medium" class="diff-btn" aria-pressed="false" title="Tingkat kesulitan AI: Sedang · 1500-1650">Sedang (1500-1650)</button>
                  <button data-level="hard" class="diff-btn" aria-pressed="false" title="Tingkat kesulitan AI: Sulit · 1950-2100">Sulit (1950-2100)</button>
                  <button data-level="expert" class="diff-btn" aria-pressed="false" title="Tingkat kesulitan AI: Ahli · 2300-2450">Ahli (2300-2450)</button>
                  <button data-level="extreme" class="diff-btn diff-btn--wide" aria-pressed="false" title="Tingkat kesulitan AI: Berbahaya · 2400-2550">Berbahaya (2400-2550)</button>
                </div>
                <label class="chess-label bot-setup-label">Main sebagai</label>
                <div class="diff-grid diff-grid--2" role="group" aria-label="Pilih warna bidak">
                  <button data-ai-color="w" class="diff-btn is-active" aria-pressed="true" title="Mulai sebagai bidak Putih">
                    <span class="color-swatch color-swatch--white" aria-hidden="true"></span>Putih
                  </button>
                  <button data-ai-color="b" class="diff-btn" aria-pressed="false" title="Mulai sebagai bidak Hitam">
                    <span class="color-swatch color-swatch--black" aria-hidden="true"></span>Hitam
                  </button>
                </div>
                <button id="btn-start-ai" class="chess-btn chess-btn--primary ai-start-btn" title="Mulai permainan melawan AI">
                  <i data-lucide="play" class="w-4 h-4"></i> Mulai
                </button>
              </div>
            </div>
          </div>

          <div id="local-setup-overlay" class="chess-overlay hidden opacity-0">
            <div class="chess-modal bot-setup-card local-setup-card animate-pop">
              <div class="chess-modal__icon">
                <i data-lucide="users" class="w-6 h-6"></i>
              </div>
              <h3 class="chess-modal__title">Lawan Teman</h3>
              <p class="chess-modal__text">Isi nama pemain Putih dan Hitam, lalu tekan Mulai.</p>
              <form id="local-setup-form" class="w-full text-left flex flex-col gap-3">
                <div>
                  <label class="chess-label local-setup-label" for="local-white-name">Nama Putih</label>
                  <input id="local-white-name" class="chess-input" name="whiteName" type="text" maxlength="24" placeholder="Pemain 1" autocomplete="off" value="Pemain 1" />
                </div>
                <div>
                  <label class="chess-label local-setup-label" for="local-black-name">Nama Hitam</label>
                  <input id="local-black-name" class="chess-input" name="blackName" type="text" maxlength="24" placeholder="Pemain 2" autocomplete="off" value="Pemain 2" />
                </div>
                <button id="btn-start-local" type="submit" class="chess-btn chess-btn--primary ai-start-btn" title="Mulai permainan Lawan Teman">
                  <i data-lucide="play" class="w-4 h-4"></i> Mulai
                </button>
              </form>
            </div>
          </div>
        </div>

        <div id="player-strip-white" class="player-strip">
          <div class="player-strip__identity">
            <span class="player-avatar"><i data-lucide="user" class="w-4 h-4"></i></span>
            <div class="min-w-0">
              <p id="player-white-name" class="player-name">Putih</p>
              <p id="player-white-sub" class="player-sub">Pemain 1</p>
            </div>
          </div>
          <div class="player-strip__meta">
            <div id="check-alert-white" class="check-alert hidden">
              <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i> Skak
            </div>
            <div id="captured-white" class="captured-list"></div>
            <span id="material-white" class="material-badge hidden"></span>
            <span class="turn-dot turn-dot--white player-turn-dot" aria-hidden="true"></span>
          </div>
        </div>
      </div>
    </section>

    <section class="w-full lg:w-72 flex flex-col gap-4 shrink-0 order-3">
      <div class="chess-card chess-history-card flex flex-col">
        <h2 class="chess-card__title chess-card__title--divided">
          <i data-lucide="list-ordered" class="w-4 h-4"></i> Riwayat Langkah
        </h2>
        <div class="flex-1 overflow-y-auto custom-scrollbar pr-2" id="move-history-container">
          <div class="history-scroll-inner">
            <table class="w-full text-sm">
              <thead class="sticky top-0 history-head z-10">
                <tr class="history-head-row">
                  <th class="py-2 text-left w-12">#</th>
                  <th class="py-2 text-left">Putih</th>
                  <th class="py-2 text-left">Hitam</th>
                </tr>
              </thead>
              <tbody id="move-history-list"></tbody>
            </table>
            <div id="no-moves-placeholder" class="history-empty flex flex-col items-center justify-center text-center py-10">
              <div class="empty-icon">
                <i data-lucide="git-commit" class="w-6 h-6"></i>
              </div>
              <p class="text-xs font-medium text-slate-400">Belum ada langkah.<br />Mainkan langkah pertama.</p>
            </div>
          </div>
        </div>
      </div>

      <div id="learn-card" class="chess-card learn-card">
        <div class="chess-card__head">
          <span class="chess-card__title"><i data-lucide="graduation-cap" class="w-4 h-4"></i> Mode Belajar</span>
          <button id="learn-toggle" class="chess-switch" type="button" role="switch" aria-checked="false" aria-label="Mode Belajar" title="Aktifkan atau matikan mode belajar">
            <span class="chess-switch__track" aria-hidden="true"></span>
          </button>
        </div>
        <p id="learn-hint" class="chess-label learn-hint">Aktifkan sebelum permainan dimulai; pengaturan terkunci setelah game berjalan.</p>
        <div class="learn-engine-field">
          <label class="learn-label" for="learn-engine-select">Model Belajar</label>
          <select id="learn-engine-select" aria-label="Model Belajar" title="Pilih model analisis untuk Mode Belajar">
            <option value="stockfish" selected>Stockfish Lite</option>
            <option value="stockfish-full">Stockfish</option>
            <option value="meel">MEeL-Chess</option>
          </select>
        </div>
        <div id="learn-panel" class="learn-panel hidden" aria-live="polite">
          <div class="learn-result">
            <span id="learn-badge" class="learn-badge learn-tone--good" aria-hidden="true">—</span>
            <div class="learn-result__text">
              <strong id="learn-rating">Belum ada langkah</strong>
              <span id="learn-class-label" class="learn-class-label">Klasifikasi langkah</span>
            </div>
          </div>
          <p id="learn-explanation" class="learn-explanation">Umpan balik klasifikasi akan muncul setelah Anda melangkah.</p>
          <div class="learn-metrics">
            <div class="learn-metric"><span>Akurasi</span><strong id="learn-accuracy">—</strong></div>
            <div class="learn-metric"><span>Evaluasi</span><strong id="learn-eval">—</strong></div>
          </div>
          <div class="learn-row">
            <span class="learn-label">Langkah terbaik</span>
            <strong id="learn-best">—</strong>
          </div>
          <p id="learn-status" class="learn-status">Siap</p>
        </div>
      </div>

      <div id="game-actions-card" class="chess-card hidden">
        <h2 class="chess-card__title">
          <i data-lucide="flag" class="w-4 h-4"></i> Aksi
        </h2>
        <div class="grid grid-cols-2 gap-2">
          <button id="btn-offer-draw" class="chess-btn chess-btn--amber" title="Tawarkan remis kepada lawan" aria-label="Tawarkan remis kepada lawan">Tawarkan Remis</button>
          <button id="btn-resign" class="chess-btn chess-btn--danger" title="Menyerah — akhiri permainan dan menangkan lawan" aria-label="Menyerah dan akhiri permainan">Menyerah</button>
        </div>
      </div>
    </section>
  </main>

  <section id="lens-view" class="lens-view hidden" aria-label="MEeL-Lens ulasan permainan">
    <header class="lens-header">
      <div class="lens-brand">
        <div class="lens-brand__icon"><i data-lucide="scan-search" class="w-5 h-5"></i></div>
        <div>
          <h2 class="lens-brand__title">MEeL<span>-Lens</span></h2>
          <p class="lens-brand__sub">Ulasan permainan lokal</p>
        </div>
      </div>
      <button id="btn-lens-back" class="chess-btn chess-btn--ghost" title="Kembali ke permainan">
        <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali
      </button>
    </header>

    <div class="lens-toolbar">
      <div class="lens-field">
        <span class="lens-field__label">Engine</span>
        <select id="lens-engine-select" aria-label="Engine ulasan"></select>
      </div>
      <div class="lens-field">
        <span class="lens-field__label">Preset</span>
        <select id="lens-preset-select" aria-label="Preset analisis">
          <option value="quick">Cepat</option>
          <option value="balanced" selected>Seimbang</option>
          <option value="deep">Mendalam</option>
        </select>
      </div>
      <button id="btn-lens-analyze" class="chess-btn chess-btn--primary" title="Mulai analisis permainan">
        <span class="lens-spinner" aria-hidden="true"></span>
        <i data-lucide="play" class="w-4 h-4"></i>
        <span id="lens-analyze-label">Analisis</span>
      </button>
      <button id="btn-lens-stop" class="chess-btn chess-btn--ghost hidden" title="Hentikan analisis">
        <i data-lucide="square" class="w-4 h-4"></i> Hentikan
      </button>
      <div class="lens-progress-wrap">
        <div class="lens-progress"><div id="lens-progress-fill"></div></div>
        <span id="lens-progress-text">Siap</span>
      </div>
    </div>

    <div class="lens-body">
      <div class="lens-board-column">
        <div class="lens-eval-bar"><div id="lens-eval-fill"></div><span id="lens-eval-label">0.0</span></div>
        <div class="lens-board-frame">
          <div id="lens-board" class="lens-board"></div>
          <svg id="lens-arrows" class="lens-arrows" viewBox="0 0 8 8" preserveAspectRatio="none"></svg>
        </div>
        <div class="lens-nav">
          <button id="lens-first" class="chess-icon-btn" title="Ke awal" aria-label="Ke awal"><i data-lucide="chevrons-left" class="w-4 h-4"></i></button>
          <button id="lens-prev" class="chess-icon-btn" title="Langkah sebelumnya" aria-label="Langkah sebelumnya"><i data-lucide="chevron-left" class="w-4 h-4"></i></button>
          <button id="lens-flip" class="chess-icon-btn" title="Putar papan" aria-label="Putar papan"><i data-lucide="refresh-cw" class="w-4 h-4"></i></button>
          <button id="lens-next" class="chess-icon-btn" title="Langkah berikutnya" aria-label="Langkah berikutnya"><i data-lucide="chevron-right" class="w-4 h-4"></i></button>
          <button id="lens-last" class="chess-icon-btn" title="Ke akhir" aria-label="Ke akhir"><i data-lucide="chevrons-right" class="w-4 h-4"></i></button>
        </div>
        <div class="lens-position">
          <span id="lens-move-label">Posisi awal</span>
          <span id="lens-pos-eval">0.0</span>
        </div>
      </div>

      <aside class="lens-panel">
        <div class="lens-accuracy-card">
          <div class="lens-acc lens-acc--white">
            <span class="lens-acc__dot turn-dot turn-dot--white" aria-hidden="true"></span>
            <div class="lens-acc__body"><span>Putih · Akurasi</span><strong id="lens-acc-white">—</strong></div>
          </div>
          <div class="lens-acc lens-acc--black">
            <span class="lens-acc__dot turn-dot turn-dot--black" aria-hidden="true"></span>
            <div class="lens-acc__body"><span>Hitam · Akurasi</span><strong id="lens-acc-black">—</strong></div>
          </div>
        </div>
        <div class="lens-card">
          <div class="lens-card__head">
            <h3>Grafik Evaluasi</h3>
            <div class="lens-graph-tools">
              <span id="lens-graph-caption">Putih ↑ · Hitam ↓</span>
              <button id="lens-graph-perspective" class="lens-chip-btn" type="button" title="Ganti perspektif grafik">Perspektif: Putih</button>
            </div>
          </div>
          <div class="lens-graph-wrap">
            <div class="lens-graph-scale" aria-hidden="true"><span>+</span><span>0</span><span>−</span></div>
            <svg id="lens-graph" class="lens-graph" viewBox="0 0 100 50" role="img" aria-label="Grafik evaluasi permainan"></svg>
            <span id="lens-graph-empty" class="lens-graph-empty">Belum ada data analisis</span>
          </div>
        </div>
        <div class="lens-coach">
          <div class="lens-coach__icon"><i data-lucide="bot" class="w-4 h-4"></i></div>
          <div class="lens-coach__body">
            <p id="lens-coach-title" class="lens-coach__title">Pelatih MEeL-Lens</p>
            <p id="lens-coach-text">Jalankan analisis untuk melihat ulasan permainan.</p>
          </div>
        </div>
        <div class="lens-card lens-card--moves">
          <div class="lens-card__head"><h3>Langkah</h3><span id="lens-summary-counts"></span></div>
          <div id="lens-move-list" class="lens-move-list"></div>
        </div>
        <div id="lens-summary" class="lens-summary"></div>
      </aside>
    </div>
  </section>

  <section id="history-view" class="lens-view history-view hidden" aria-label="Riwayat pertandingan dan penyimpanan lokal">
    <header class="lens-header">
      <div class="lens-brand">
        <div class="lens-brand__icon"><i data-lucide="history" class="w-5 h-5"></i></div>
        <div>
          <h2 class="lens-brand__title">Riwayat <span>Lokal</span></h2>
          <p class="lens-brand__sub">Tersimpan hanya di browser ini</p>
        </div>
      </div>
      <button id="btn-history-back" class="chess-btn chess-btn--ghost" title="Kembali ke permainan">
        <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali
      </button>
    </header>

    <div class="history-overview">
      <div class="history-stat-card">
        <span class="history-stat-card__label">Total game</span>
        <strong id="history-count">0</strong>
        <small><span id="history-remaining-slots">50</span> dari 50 slot tersisa</small>
      </div>
      <div class="history-stat-card">
        <span class="history-stat-card__label">Ulasan selesai</span>
        <strong id="history-reviewed-count">0</strong>
        <small>tersimpan di perangkat ini</small>
      </div>
      <div class="history-stat-card">
        <span class="history-stat-card__label">Rata-rata akurasi</span>
        <strong id="history-accuracy-average">—</strong>
        <small>dari ulasan tersimpan</small>
      </div>
    </div>

    <div class="history-layout">
      <div class="history-main">
        <p id="history-warning" class="history-warning hidden" role="status"></p>
        <div class="lens-card history-toolbar-card">
          <div class="history-toolbar">
            <div class="history-filter">
              <span class="history-filter__label">Mode</span>
              <div class="history-segment" id="history-mode-filters" role="group" aria-label="Filter mode permainan">
                <button type="button" class="history-segment__btn is-active" data-history-mode="all" aria-pressed="true">Semua</button>
                <button type="button" class="history-segment__btn" data-history-mode="local" aria-pressed="false">Lokal</button>
                <button type="button" class="history-segment__btn" data-history-mode="ai" aria-pressed="false">vs AI</button>
              </div>
            </div>
            <div class="history-filter">
              <span class="history-filter__label">Ulasan</span>
              <div class="history-segment" id="history-review-filters" role="group" aria-label="Filter status ulasan">
                <button type="button" class="history-segment__btn is-active" data-history-review="all" aria-pressed="true">Semua</button>
                <button type="button" class="history-segment__btn" data-history-review="pending" aria-pressed="false">Belum</button>
                <button type="button" class="history-segment__btn" data-history-review="partial" aria-pressed="false">Sebagian</button>
                <button type="button" class="history-segment__btn" data-history-review="complete" aria-pressed="false">Selesai</button>
              </div>
            </div>
            <button id="btn-history-sort" type="button" class="history-sort-btn" data-order="newest" title="Urutkan riwayat berdasarkan waktu" aria-label="Urutkan riwayat: terbaru">
              <i data-lucide="arrow-down-wide-narrow" class="w-3.5 h-3.5" aria-hidden="true"></i>
              <span>Terbaru</span>
            </button>
          </div>
          <div class="history-bulk">
            <button id="history-select-all" type="button" class="meel-check-btn" role="checkbox" aria-checked="false" aria-label="Pilih semua game yang tampil">
              <span class="meel-check-box" aria-hidden="true"></span>
              <span>Pilih semua</span>
            </button>
            <span id="history-selection-label" class="history-selection-label" aria-live="polite">0 dipilih</span>
            <span class="history-bulk__spacer"></span>
            <button id="btn-history-delete-selected" class="chess-btn chess-btn--ghost chess-btn--sm" disabled>Hapus terpilih</button>
            <button id="btn-history-clear" class="chess-btn chess-btn--ghost chess-btn--sm">Hapus semua</button>
          </div>
        </div>
        <div id="history-list" class="history-list" aria-live="polite"></div>
        <div id="history-empty" class="history-empty hidden">
          <div class="empty-icon"><i data-lucide="folder-open" class="w-6 h-6"></i></div>
          <h3 id="history-empty-title">Belum ada riwayat</h3>
          <p id="history-empty-text">Selesaikan permainan lokal atau vs AI untuk menyimpannya di sini.</p>
        </div>
      </div>

      <aside class="history-side">
        <div class="lens-card history-side-card">
          <div class="lens-card__head"><h3>Penyimpanan Browser</h3></div>
          <p class="history-note">Riwayat, pengaturan, dan model ulasan hanya disimpan di browser ini. Tidak ada database server, login, atau sinkronisasi.</p>
          <div class="history-meter">
            <div class="history-meter__row">
              <span>Pemakaian data</span>
              <strong id="history-storage-percent">—</strong>
            </div>
            <div class="history-meter__track"><div id="history-storage-fill" class="history-meter__fill is-storage"></div></div>
          </div>
          <p id="storage-usage" class="history-note">Menghitung perkiraan penyimpanan...</p>
        </div>

        <div class="lens-card history-side-card">
          <div class="lens-card__head"><h3>Mesin Ulasan</h3><span class="history-side-kicker">Cache lokal</span></div>
          <div class="engine-option" data-engine-card="stockfish">
            <div class="engine-option__head">
              <div>
                <strong>Stockfish Lite</strong>
                <small>Ringan · sekitar 1,8 MB</small>
              </div>
              <span class="engine-option__badge">Lokal</span>
            </div>
            <p id="engine-cache-status" class="history-cache-status">Belum disimpan</p>
            <div id="engine-cache-progress" class="engine-progress hidden" role="progressbar" aria-label="Progres penyimpanan Stockfish Lite" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
              <div id="engine-cache-progress-fill" class="engine-progress__fill"></div>
            </div>
            <div class="history-storage-actions">
              <button id="btn-engine-cache-save" class="chess-btn chess-btn--primary chess-btn--sm">Simpan ke cache</button>
              <button id="btn-engine-cache-remove" class="chess-btn chess-btn--ghost chess-btn--sm">Hapus cache</button>
              <button id="btn-engine-cache-cancel" class="chess-btn chess-btn--danger chess-btn--sm hidden">Batalkan</button>
            </div>
          </div>
          <div class="engine-option" data-engine-card="stockfish-full">
            <div class="engine-option__head">
              <div>
                <strong>Stockfish Full</strong>
                <small>On-demand · sekitar 95 MB</small>
              </div>
              <span class="engine-option__badge engine-option__badge--on-demand">Lokal/on-demand</span>
            </div>
            <p id="engine-cache-full-status" class="history-cache-status">Belum disimpan</p>
            <div id="engine-cache-full-progress" class="engine-progress hidden" role="progressbar" aria-label="Progres unduhan Stockfish Full" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
              <div id="engine-cache-full-progress-fill" class="engine-progress__fill"></div>
            </div>
            <div class="history-storage-actions">
              <button id="btn-engine-cache-full-save" class="chess-btn chess-btn--primary chess-btn--sm">Unduh &amp; simpan</button>
              <button id="btn-engine-cache-full-remove" class="chess-btn chess-btn--ghost chess-btn--sm">Hapus cache</button>
              <button id="btn-engine-cache-full-cancel" class="chess-btn chess-btn--danger chess-btn--sm hidden">Batalkan</button>
            </div>
          </div>
          <p class="history-note">Stockfish Full diutamakan dari aset server lokal; bila gagal, sistem mencoba unduhan on-demand (CDN). Jika keduanya tidak tersedia, opsi Stockfish Full dinonaktifkan dan analisis memakai Stockfish Lite/MEeL-Chess.</p>
        </div>

        <div class="lens-card history-side-card">
          <div class="lens-card__head"><h3>Batas Riwayat</h3></div>
          <p class="history-note">Maksimal 50 game. Peringatan muncul mulai 40 game. Game ke-51 tidak disimpan sampai ada yang dihapus. Riwayat LAN/online tidak disimpan.</p>
          <div class="history-meter">
            <div class="history-meter__row">
              <span id="history-limit-text">0 dari 50 slot</span>
              <strong id="history-limit-percent">0%</strong>
            </div>
            <div class="history-meter__track"><div id="history-limit-fill" class="history-meter__fill is-limit"></div></div>
          </div>
        </div>
      </aside>
    </div>
  </section>

  <div id="promotion-modal" class="chess-modal-backdrop hidden">
    <div class="chess-modal animate-pop">
      <div class="chess-modal__icon">
        <i data-lucide="star" class="w-6 h-6"></i>
      </div>
      <h3 class="chess-modal__title">Promosi Bidak</h3>
      <p class="chess-modal__text">Pilih bidak pengganti:</p>
      <div class="promo-grid" id="promotion-choices"></div>
    </div>
  </div>

  <footer class="chess-footer mt-auto">
    <p>© 2026 MEeL Arcade · Arena Catur</p>
  </footer>
  <script type="module" src="assets/js/main.js?v=<?= @filemtime(__DIR__ . '/assets/js/main.js') ?>"></script>
  <script>

    window.MEEL_CSRF = <?= json_encode($chess_csrf, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.MEEL_CHESS_BOOT = <?= json_encode($chess_boot, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="../assets/js/arcade-i18n.js?v=<?= @filemtime(__DIR__ . '/../assets/js/arcade-i18n.js') ?>"></script>
</body>

</html>
