/* reference build: MEeL-C5H9NO2 [bf8984aed70b015f] */
function __meelVt(key, fallback) {
  return window.MEEL_I18N && typeof window.MEEL_I18N.js === "function" ? window.MEEL_I18N.js(key, fallback) : fallback;
}
const config = window.playerConfig || {};
let videoElement,
  player,
  hls,
  videoSrc = config.videoSrc || "",
  isHls = config.isHls || !1,
  vttSrc = config.vttSrc || "",
  videoId = config.id || "",
  videoTitle = config.title || "",
  videoUploader = config.uploader || "",
  storageKeyVideo = `video_pos_${videoId}`,
  isAutoRecovering = !1,
  isRecovering = !1,
  isCheckingStatus = !1,
  pendingRecoveryOnVisible = !1,
  pendingPlayRetry = !1,
  waitingTimeout = null,
  recoveryRetryCount = 0;
const MAX_RECOVERY_RETRIES = 20;
let lastSuccessfulRecovery = 0;
const POST_RECOVERY_COOLDOWN_MS = 5e3;
let hasEverPlayed = !1,
  playbackStartTimeout = null;
const PLAYBACK_START_TIMEOUT_MS = 2e4;
let selfHealUntil = 0,
  selfHealTimer = null,
  selfHealFrom = -1;
const MEDIA_ERROR_GRACE_MS = 8e3;
let recoveryDelay = 1e4,
  lastRecoveryTime = 0,
  recoveryTimeoutId = null,
  playbackStartTimestamp = 0,
  lastLocalStorageSave = 0;
const LOCAL_STORAGE_THROTTLE_MS = 5e3;
let lastPlayTime = -1,
  lastTimeUpdateTimestamp = Date.now(),
  stuckCheckInterval = null,
  isTransitioningNext = !1,
  nextVideoTransitionId = 0;
const isTouchDevice = "ontouchstart" in window || navigator.maxTouchPoints > 0;
let glowRAF = null,
  glowLastSampleTime = 0;
const GLOW_RING_SAMPLES = 192,
  GLOW_SAMPLE_INTERVAL = 120,
  GLOW_LERP_FACTOR = 0.12;
let glowTargetData = new Float32Array(GLOW_RING_SAMPLES * 4),
  glowCurData = new Float32Array(GLOW_RING_SAMPLES * 4),
  glowStartFn = null,
  glowStopFn = null,
  glowEnabled = "false" !== localStorage.getItem(MEEL_KEYS.GLOW_ENABLED),
  glowNavbar = null;
const _meelAutoNavFlag = sessionStorage.getItem(MEEL_KEYS.AUTONAV) === "1";
sessionStorage.removeItem(MEEL_KEYS.AUTONAV);
let autoNextEnabled = localStorage.getItem(MEEL_KEYS.AUTONEXT_ENABLED) === "true";
let loopEnabled = localStorage.getItem(MEEL_KEYS.VIDEO_LOOP) === "true";
if (autoNextEnabled && loopEnabled) {
  loopEnabled = false;
  try {
    localStorage.removeItem(MEEL_KEYS.VIDEO_LOOP);
  } catch (e) {
    console.warn("[MEeL] Gagal membersihkan state loop:", e);
  }
}
function persistVideoLoop(enabled) {
  loopEnabled = !!enabled;
  try {
    if (loopEnabled) localStorage.setItem(MEEL_KEYS.VIDEO_LOOP, "true");
    else localStorage.removeItem(MEEL_KEYS.VIDEO_LOOP);
  } catch (e) {
    console.warn("[MEeL] Gagal menyimpan state loop:", e);
  }
  return loopEnabled;
}
function restoreVideoLoop() {
  const want = loopEnabled && !autoNextEnabled;
  if (player) {
    try {
      player.loop = want;
    } catch (e) {
      console.warn("[MEeL] Gagal menerapkan state loop:", e);
    }
  }
  window.updateLoopMenuUI && window.updateLoopMenuUI();
  return want;
}
function clearVideoLoop() {
  persistVideoLoop(false);
  if (player) {
    try {
      player.loop = false;
    } catch (e) {}
  }
  window.updateLoopMenuUI && window.updateLoopMenuUI();
}
window.lucide && lucide.createIcons();
const plyrOptions = {
    ...MEEL_PLYR_COMMON,
    controls: [
      "play-large",
      "play",
      "progress",
      "current-time",
      "duration",
      "mute",
      "volume",
      "captions",
      "settings",
      "pip",
      "airplay",
      "fullscreen",
    ],
    settings: ["quality", "speed", "upscale"],
    i18n: {
      play: __meelVt("js.video_player.play", "Putar video"),
      pause: __meelVt("js.video_player.pause", "Jeda video"),
      restart: __meelVt("js.video_player.restart", "Putar ulang"),
      rewind: __meelVt("js.video_player.rewind", "Mundur 10 detik"),
      forward: __meelVt("js.video_player.forward", "Maju 10 detik"),
      seek: __meelVt("js.video_player.seek", "Cari posisi"),
      currentTime: __meelVt("js.video_player.current_time", "Waktu saat ini"),
      duration: __meelVt("js.video_player.duration", "Durasi"),
      volume: __meelVt("js.video_player.volume", "Volume"),
      mute: __meelVt("js.video_player.mute", "Bisukan"),
      unmute: __meelVt("js.video_player.unmute", "Suarakan"),
      captions: __meelVt("js.video_player.captions", "Teks"),
      settings: __meelVt("js.video_player.settings", "Pengaturan"),
      upscale: "AI Upscale",
      fullscreen: __meelVt("js.video_player.fullscreen", "Layar penuh"),
      exitFullscreen: __meelVt("js.video_player.exit_fullscreen", "Keluar layar penuh"),
      pip: __meelVt("js.video_player.pip", "Gambar dalam gambar"),
      airplay: "AirPlay",
      qualityLabel: {},
    },
    fullscreen: { enabled: !0, fallback: !0, iosNative: !1 },
    clickToPlay: !isTouchDevice,
    previewThumbnails: { enabled: "" !== vttSrc, src: vttSrc },
    mediaMetadata: buildPlyrMediaMetadata(),
  },
  HLS_CONFIG = {
    maxBufferLength: 45,
    maxMaxBufferLength: 90,
    maxBufferHole: 0.5,
    nudgeMaxRetry: 5,
    nudgeOffset: 0.1,
    enableWorker: !0,
    backBufferLength: 10,
    lowLatencyMode: !1,
    startLevel: -1,
    abrEwmaDefaultEstimate: 5e5,
    fragLoadingTimeOut: 2e4,
    manifestLoadingTimeOut: 1e4,
  };
function buildPlyrMediaMetadata() {
  var cfg = window.playerConfig || {};
  return cfg.title
    ? {
        title: cfg.title,
        artist: cfg.uploader || "",
        artwork: cfg.thumbnail
          ? [{ src: cfg.thumbnail, sizes: "512x512", type: "image/jpeg" }]
          : [],
      }
    : {};
}
function refreshPlyrMediaMetadata() {
  plyrOptions.mediaMetadata = buildPlyrMediaMetadata();
}
var __meelBufferMini = !1;
function __meelIsMiniShellVisible() {
  var s = document.getElementById("mini-player-shell");
  if (!s) return !1;
  try {
    return window.getComputedStyle(s).display !== "none";
  } catch (e) {
    return s.style.display !== "none";
  }
}
function __meelApplyBufferMode() {
  var b = __meelBufferMini || document.hidden ? 15 : 45;
  HLS_CONFIG.maxBufferLength = b;
  try {
    if (typeof hls !== "undefined" && hls && hls.config)
      hls.config.maxBufferLength = b;
  } catch (e) {}
  return b;
}
window.__meelSetBufferMode = function (mini) {
  if (mini === undefined) mini = __meelIsMiniShellVisible();
  __meelBufferMini = !!mini;
  return __meelApplyBufferMode();
};
document.addEventListener("visibilitychange", function () {
  __meelApplyBufferMode();
});
