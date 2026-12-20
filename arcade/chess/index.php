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
<html lang="id">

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
        <button id="btn-sound-toggle" class="chess-icon-btn" title="Matikan suara" aria-label="Matikan suara" aria-pressed="false">
          <i data-lucide="volume-2" class="w-4 h-4"></i>
        </button>
        <button id="btn-flip-board" class="chess-btn chess-btn--ghost" title="Putar papan" aria-label="Putar papan" aria-pressed="false">
          <i data-lucide="refresh-cw" class="w-4 h-4"></i>
          <span class="hidden sm:inline">Putar Papan</span>
        </button>
        <button id="btn-restart" class="chess-btn chess-btn--ghost" title="Mulai ulang permainan" aria-label="Mulai ulang permainan">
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
          <div id="chess-board" class="grid grid-cols-8 grid-rows-8 w-full h-full overflow-hidden cursor-pointer select-none transition-transform duration-500 ease-in-out" role="grid" aria-label="Papan catur"></div>
          <div id="game-over-overlay" class="chess-overlay hidden opacity-0">
            <div class="chess-modal animate-pop">
              <div class="chess-modal__icon">
                <i data-lucide="trophy" class="w-7 h-7"></i>
              </div>
              <h3 class="chess-modal__title">Permainan Selesai</h3>
              <p id="game-over-result" class="chess-modal__result" aria-live="polite">Permainan selesai.</p>

              <div id="rematch-actions" class="hidden flex flex-col gap-2 w-full">
                <button id="btn-rematch" class="chess-btn chess-btn--primary" title="Ajukan tanding ulang kepada lawan" aria-label="Ajukan tanding ulang kepada lawan">
                  <i data-lucide="refresh-ccw" class="w-4 h-4"></i> Main Lagi?
                </button>
                <button id="btn-exit-game" class="chess-btn chess-btn--ghost" title="Akhiri sesi dan kembali ke mode Lawan Teman" aria-label="Akhiri sesi dan kembali ke mode Lawan Teman">
                  <i data-lucide="log-out" class="w-4 h-4"></i> Keluar
                </button>
              </div>
              <button id="btn-restart-overlay" class="chess-btn chess-btn--primary" title="Mulai ulang permainan dari awal">
                <i data-lucide="play" class="w-4 h-4"></i> Main Lagi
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
              <p class="chess-modal__text">Pilih warna dan tingkat kesulitan, lalu tekan Mulai.</p>
              <div class="w-full text-left">
                <label class="chess-label">Tingkat Kesulitan AI</label>
                <div class="diff-grid" role="group" aria-label="Tingkat kesulitan AI">
                  <button data-level="easy" class="diff-btn is-active" aria-pressed="true" title="Tingkat kesulitan AI: Mudah">Mudah</button>
                  <button data-level="medium" class="diff-btn" aria-pressed="false" title="Tingkat kesulitan AI: Sedang">Sedang</button>
                  <button data-level="hard" class="diff-btn" aria-pressed="false" title="Tingkat kesulitan AI: Sulit">Sulit</button>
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
</body>

</html>
