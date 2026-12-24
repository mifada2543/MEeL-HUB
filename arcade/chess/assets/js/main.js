/* reference build: MEeL-C3H7NO2S [fdd1aafa52e00dd1] */
import { SVG_PIECES } from "./assets.js?v=20261224-4";
import { sounds } from "./audio.js?v=20261224-4";
import { ChessGame } from "../model-chess/meel-default/engine.js?v=20261224-4";
import { getOpeningBookMove } from "./opening-book.js?v=20261224-4";
import { classificationBadgeMarkup, initLens, openLens, resetLens } from "./lens.js?v=20261224-4";
import { createReviewEngine } from "./lens-engines.js?v=20261224-4";
import { initHistory, openHistoryView } from "./history.js?v=20261224-4";
import { normalizePlayerName } from "./result-format.js?v=20261224-4";
import { enhanceSelect, syncSelect } from "./ui-select.js?v=20261224-4";
import {
  formatBytes,
  getEngineCacheStatus,
} from "./engine-cache.js?v=20261224-4";
import {
  clearLastGame,
  isResumableLastGame,
  loadLastGame,
  saveLastGame,
} from "./last-game.js?v=20261224-4";
import {
  getReview,
  getSetting,
  historyStatus,
  newId,
  saveGame,
  saveReview,
  setSetting,
} from "./chess-db.js?v=20261224-4";
import {
  clearLearn,
  getLearnReview,
  hasLearnData,
  initLearn,
  onLearnMove,
  pauseLearn,
  resumeLearn,
  startLearn,
  stopLearn,
} from "./learn.js?v=20261224-4";
import {
  saveMoveAPI,
  fetchMovesAPI,
  checkRoomStatusAPI,
  createRoomAPI,
  joinRoomAPI,
  sendGameActionAPI,
} from "./api.js?v=20261224-4";
import { undoPliesForGame, applyUndo } from "./undo.js?v=20261224-4";
import { getMeelWasmEngine, disposeMeelUpgradeEngine } from "./meel-wasm.js?v=20261224-4";
const game = new ChessGame();
game.useOpeningBook = true;
let roomCode = null;
let myColor = null;
let lastMoveId = 0;
let pollingTimer = null;
let roomStatusTimer = null;
let suppressNetworkSync = false;
let localBoardFlipped = false;
let manualBoardFlipped = false;
let localWhiteName = "Pemain 1";
let localBlackName = "Pemain 2";
let localSetupOpen = false;
let localSetupTimer = null;
let pendingCaptureSvg = null;
let dragState = null;
let suppressBoardClickUntil = 0;
let navDrawerOpen = false;
let lastGameResult = null;
let aiPlayerColor = "w";
let aiSelectedColor = "w";
let aiSelectedDifficulty = "easy";
let aiSelectedModel = "meel";
let aiThinking = false;
let aiMoveTimer = null;
let aiMoveGeneration = 0;
let aiSearchToken = 0;
let playEngine = null;
let playEngineId = null;
let aiFallbackModel = null;
let botSetupOpen = false;
let botSetupTimer = null;
let currentGameId = null;
let currentGameStartedAt = 0;
let currentGameSaved = false;
let gameSavePromise = null;
let lastGameSnapshot = null;
let learnEnabled = false;
let learnSessionEnabled = false;
let learnLocked = false;
let learnState = null;
let learnMarker = null;
let learnReviewTimer = null;
let learnVisible = true;
let learnEngine = "stockfish";
let learnStartToken = 0;
const LEARN_ENGINE_LABELS = {
  stockfish: "Stockfish Lite",
  "stockfish-full": "Stockfish",
  meel: "MEeL-Chess",
  "meel-upgrade": "MEeL-upgrade",
};
let fullModelStatus = null;
let fullModelCheckPromise = null;
let botStartBusy = false;
let aiEngineProgress = null;

let drawOfferPending = false;
let drawModalShown = false;

let rematchOfferPending = false;
let rematchModalShown = false;
let rematchLeaving = false;
const REMATCH_WAIT_MS = 30000;
let rematchTimeoutTimer = null;
let exitToLocalModeFn = null;
let opponentJoined = false;
let opponentOnline = true;
let opponentOfflineNotified = false;
let opponentOfflineNextPromptAt = 0;
let opponentOfflineModalOpen = false;
let gameOverEventSent = false;
const boardEl = document.getElementById("chess-board");
const PIECE_LABELS = { k: "raja", q: "ratu", r: "benteng", b: "gajah", n: "kuda", p: "pion" };
const PIECE_VALUES = { p: 1, n: 3, b: 3, r: 5, q: 9, k: 0 };
const DRAW_REASONS = {
  Agreement: "Kesepakatan",
  "50-move rule": "Aturan 50 Langkah",
  "Threefold repetition": "Repetisi Tiga Kali",
  "Insufficient material": "Materi Tidak Cukup",
};
const DIFFICULTY_LABELS = {
  easy: "Mudah",
  medium: "Sedang",
  hard: "Sulit",
  expert: "Ahli",
  extreme: "Berbahaya",
  "expert-upgrade": "Expert Upgrade",
  "extreme-upgrade": "Extreme Upgrade",
};
const DIFFICULTY_DETAILS = {
  easy: "750-950",
  medium: "1500-1650",
  hard: "1950-2100",
  expert: "2300-2450",
  extreme: "2400-2550",
};
const BOT_MODELS = {
  meel: {
    label: "MEeL",
    levels: [
      "easy",
      "medium",
      "hard",
      "expert",
      "extreme",
      "expert-upgrade",
      "extreme-upgrade",
    ],
  },
  "stockfish-lite": {
    label: "Stockfish Lite",
    levels: ["easy", "medium", "hard", "expert"],
  },
  stockfish: {
    label: "Stockfish",
    levels: ["easy", "medium", "hard", "expert"],
  },
};
const STOCKFISH_BOT_LEVELS = {
  easy: { elo: 1320, depth: 4, movetime: 250 },
  medium: { elo: 1600, depth: 6, movetime: 400 },
  hard: { elo: 1900, depth: 8, movetime: 700 },
  expert: { elo: 2400, depth: 12, movetime: 1200 },
};
const BOT_MODEL_ENGINE_IDS = {
  "stockfish-lite": "stockfish",
  stockfish: "stockfish-full",
};
function botModelLabel(model) {
  return BOT_MODELS[model]?.label || "MEeL";
}
function activeBotModel() {
  return botSetupOpen ? aiSelectedModel : game.aiModel || "meel";
}
function difficultyLabel(level, model = "meel") {
  const label = DIFFICULTY_LABELS[level] || level;
  const detail = model === "meel" ? DIFFICULTY_DETAILS[level] : null;
  return detail ? `${label} (${detail})` : label;
}
function difficultyMetaLabel(level, model = "meel") {
  const label = DIFFICULTY_LABELS[level] || level;
  const detail = model === "meel" ? DIFFICULTY_DETAILS[level] : null;
  return detail ? `${label} · ${detail}` : label;
}

function sideLabel(color) {
  return color === "w" ? "Putih" : "Hitam";
}

function learnEffectiveEnabled() {
  if (game.gameMode === "online") return false;
  if (botSetupOpen) return learnEnabled;
  return learnLocked ? learnSessionEnabled : learnEnabled;
}

function learnEngineLabel(engineId) {
  return LEARN_ENGINE_LABELS[engineId] || "Stockfish Lite";
}

function learnEngineTouched() {
  const select = document.getElementById("learn-engine-select");
  return !!select && select.dataset.touched === "1";
}

function syncLearnEngineUI() {
  const select = document.getElementById("learn-engine-select");
  if (!select) return;
  const fullOption = [...(select.options || [])].find(
    (option) => option.value === "stockfish-full",
  );
  const fullUnavailable = isStockfishFullUnavailable();
  if (fullOption) {
    const text = fullUnavailable
      ? "Stockfish (tidak tersedia)"
      : "Stockfish";
    if (fullOption.disabled !== fullUnavailable) {
      fullOption.disabled = fullUnavailable;
    }
    if (fullOption.textContent !== text) fullOption.textContent = text;
  }
  const locked =
    game.gameMode === "online" ||
    (learnLocked && !botSetupOpen && !game.isGameOver);
  if (select.disabled !== locked) select.disabled = locked;
  select.setAttribute("aria-disabled", locked ? "true" : "false");
  const title =
    game.gameMode === "online"
      ? "Mode Belajar tidak tersedia di LAN/online"
      : locked
        ? "Model Belajar terkunci untuk permainan ini"
        : "Pilih model analisis untuk Mode Belajar";
  if (select.title !== title) select.title = title;
  if (!locked && learnEngine === "stockfish-full" && fullUnavailable) {
    learnEngine = "stockfish";
    void setSetting("learn.engine", learnEngine).catch(() => {});
  }
  if (learnEngine !== select.value) select.value = learnEngine;
  syncSelect(select);
}

function initLearnEngineSelect() {
  const select = document.getElementById("learn-engine-select");
  if (!select) return;
  if (
    typeof document.createElement === "function" &&
    typeof document.querySelector === "function"
  ) {
    enhanceSelect(select, { label: "Model Belajar" });
  }
  select.addEventListener("change", () => {
    select.dataset.touched = "1";
    if (select.disabled) {
      syncLearnEngineUI();
      return;
    }
    const value = select.value;
    if (!Object.prototype.hasOwnProperty.call(LEARN_ENGINE_LABELS, value)) {
      syncLearnEngineUI();
      return;
    }
    learnEngine = value;
    void setSetting("learn.engine", learnEngine).catch(() => {});
    syncLearnEngineUI();
    const effective = learnEffectiveEnabled();
    if (
      effective &&
      !learnLocked &&
      !botSetupOpen &&
      game.gameMode !== "online" &&
      !game.isGameOver &&
      learnVisible
    ) {
      startLearnForGame();
    } else {
      renderLearnPanel(learnState);
    }
  });
  syncLearnEngineUI();
}

async function prepareLearnFullEngine(token) {
  if (learnEngine !== "stockfish-full") return learnEngine;
  let status = null;
  try {
    status = await getEngineCacheStatus("stockfish-full", {
      checkAvailability: true,
    });
  } catch {
    status = { available: false, cached: false };
  }
  fullModelStatus = status;
  syncDifficultyUI();
  syncLearnEngineUI();
  if (token !== learnStartToken) return null;
  if (!status.available && !status.cached) {
    learnEngine = "stockfish";
    void setSetting("learn.engine", learnEngine).catch(() => {});
    syncLearnEngineUI();
    return learnEngine;
  }
  if (!status.cached && status.source === "remote") {
    const confirmed = await new Promise((resolve) => {
      if (typeof window.meelConfirm === "function") {
        window
          .meelConfirm({
            title: "Unduh Stockfish Full?",
            text: `Stockfish Full (${formatBytes(status.totalBytes)}) akan diunduh on-demand melalui CDN.`,
            confirmButtonText: "UNDUH",
            cancelButtonText: "BATAL",
          })
          .then((value) => resolve(!!value))
          .catch(() => resolve(false));
      } else if (typeof window.confirm === "function") {
        resolve(window.confirm("Unduh Stockfish Full?"));
      } else resolve(true);
    });
    if (token !== learnStartToken) return null;
    if (!confirmed) return null;
  }
  return learnEngine;
}

async function startLearnForGame() {
  if (game.gameMode === "online" || game.isGameOver) return;
  const token = ++learnStartToken;
  const engineId = await prepareLearnFullEngine(token);
  if (engineId === null || token !== learnStartToken) return;
  if (game.gameMode === "online" || game.isGameOver) return;
  const effective = learnLocked ? learnSessionEnabled : learnEnabled;
  if (!effective) return;
  startLearn(game, {
    ...(game.gameMode === "ai" ? { humanColor: aiPlayerColor } : {}),
    engineId,
  });
}

function setLearnBadgeTone(badge, key) {
  if (!badge) return;
  for (const name of [...badge.classList]) {
    if (name.startsWith("learn-tone--")) badge.classList.remove(name);
  }
  const tone = /^[a-z]+$/.test(key || "") ? key : "good";
  badge.classList.add(`learn-tone--${tone}`);
}

function renderLearnPanel(state = learnState) {
  const online = game.gameMode === "online";
  const effective = learnEffectiveEnabled();
  syncLearnEngineUI();
  const toggle = document.getElementById("learn-toggle");
  if (toggle) {
    const disabled =
      online || (learnLocked && !botSetupOpen && !game.isGameOver);
    toggle.setAttribute("aria-checked", effective && !online ? "true" : "false");
    toggle.classList.toggle("is-on", effective && !online);
    toggle.disabled = disabled;
    toggle.setAttribute("aria-disabled", disabled ? "true" : "false");
    toggle.title = online
      ? "Mode Belajar tidak tersedia di LAN/online"
      : disabled
        ? "Mode Belajar terkunci untuk permainan ini"
        : effective
          ? "Matikan Mode Belajar"
          : "Aktifkan Mode Belajar";
  }
  const hint = document.getElementById("learn-hint");
  if (hint) {
    if (online) {
      hint.textContent = "Mode Belajar tidak tersedia di LAN/online.";
    } else if (botSetupOpen) {
      hint.textContent =
        "Aktifkan sebelum menekan Mulai; pengaturan terkunci setelah game berjalan.";
    } else if (learnLocked && !game.isGameOver) {
      hint.textContent = effective
        ? "Mode Belajar terkunci untuk permainan ini."
        : "Mode Belajar nonaktif dan terkunci untuk permainan ini.";
    } else if (learnLocked && game.isGameOver) {
      hint.textContent = effective
        ? "Permainan selesai. Mode Belajar untuk permainan ini tersimpan; pengaturan berikutnya dapat diubah."
        : "Permainan selesai. Mode Belajar nonaktif untuk permainan ini.";
    } else {
      hint.textContent =
        "Aktifkan sebelum permainan dimulai; pengaturan terkunci setelah game berjalan.";
    }
  }
  const panel = document.getElementById("learn-panel");
  const visible = !online && !botSetupOpen && effective;
  if (panel) panel.classList.toggle("hidden", !visible);
  if (!visible) return;
  const badgeEl = document.getElementById("learn-badge");
  const ratingEl = document.getElementById("learn-rating");
  const classLabelEl = document.getElementById("learn-class-label");
  const explanationEl = document.getElementById("learn-explanation");
  const accuracyEl = document.getElementById("learn-accuracy");
  const evalEl = document.getElementById("learn-eval");
  const bestEl = document.getElementById("learn-best");
  const statusEl = document.getElementById("learn-status");
  const review = state?.lastReview || null;
  const move = state?.reviewedMove || state?.lastMove || null;
  if (badgeEl) {
    if (review) {
      setLearnBadgeTone(badgeEl, review.key);
      badgeEl.innerHTML = classificationBadgeMarkup(review.key);
    } else {
      setLearnBadgeTone(badgeEl, "balanced");
      badgeEl.textContent = "—";
    }
  }
  if (ratingEl) {
    if (review && move?.san) {
      ratingEl.textContent = `${sideLabel(move.color)} ${move.san}`;
    } else if (game.isGameOver) {
      ratingEl.textContent = "Permainan selesai";
    } else if (state?.status === "analyzing" || state?.status === "fallback") {
      ratingEl.textContent = "Menganalisis posisi...";
    } else {
      ratingEl.textContent = "Belum ada langkah";
    }
  }
  if (classLabelEl) {
    classLabelEl.textContent = review?.label || "Klasifikasi langkah";
  }
  if (explanationEl) {
    explanationEl.textContent =
      review?.explanation ||
      (state?.error
        ? `Gagal: ${state.error}`
        : state?.status === "analyzing" || state?.status === "fallback"
          ? "Menganalisis posisi..."
          : "Umpan balik klasifikasi akan muncul setelah Anda melangkah.");
  }
  if (accuracyEl) {
    accuracyEl.textContent =
      review && Number.isFinite(Number(review.accuracy))
        ? `${Number(review.accuracy).toFixed(1)}%`
        : "—";
  }
  if (evalEl) {
    evalEl.textContent =
      review?.beforeEval && review?.afterEval
        ? `${review.beforeEval} → ${review.afterEval}`
        : "—";
  }
  if (bestEl) {
    bestEl.textContent = review?.bestSan || "—";
  }
  if (statusEl) {
    const engineId = state?.engine || learnEngine;
    const label = learnEngineLabel(engineId);
    const fallback =
      state?.fallback === true ||
      (state?.preferredEngine && state.preferredEngine !== engineId);
    if (state?.error) statusEl.textContent = `Gagal: ${state.error}`;
    else if (state?.status === "analyzing") statusEl.textContent = "Menganalisis...";
    else if (state?.status === "fallback") {
      statusEl.textContent = `Menganalisis · ${label} (cadangan)`;
    } else if (state?.status === "ready") {
      statusEl.textContent = `Siap · ${label}${fallback ? " (cadangan)" : ""}`;
    } else if (learnLocked && !effective) {
      statusEl.textContent = "Nonaktif · terkunci";
    } else {
      statusEl.textContent = "Siap";
    }
  }
}

function sameLearnMarker(a, b) {
  if (!a || !b) return a === b;
  return (
    a.key === b.key &&
    a.badge === b.badge &&
    a.label === b.label &&
    a.from?.r === b.from?.r &&
    a.from?.c === b.from?.c &&
    a.to?.r === b.to?.r &&
    a.to?.c === b.to?.c
  );
}

function handleLearnUpdate(state) {
  learnState = state || null;
  renderLearnPanel(learnState);
  const review = learnState?.lastReview || null;
  const move = learnState?.reviewedMove || learnState?.lastMove || null;
  const enabled = learnLocked ? learnSessionEnabled : learnEnabled;
  const nextMarker =
    enabled &&
    game.gameMode !== "online" &&
    review &&
    move?.to
      ? {
          from: move.from ? { ...move.from } : null,
          to: { r: move.to.r, c: move.to.c },
          key: review.key || "good",
          badge: review.badge || "•",
          label: review.label || "",
        }
      : null;
  if (!sameLearnMarker(learnMarker, nextMarker)) {
    learnMarker = nextMarker;
    if (
      !dragState &&
      !game.activeSquare &&
      !boardEl.classList.contains("board-flip-out") &&
      !boardEl.classList.contains("board-flip-in")
    ) {
      renderBoard();
    }
  }
  if (game.isGameOver && currentGameSaved && currentGameId && hasLearnData()) {
    scheduleLearnReviewSave();
  }
}

function lockLearnSession() {
  if (game.gameMode === "online" || learnLocked) return;
  learnLocked = true;
  learnSessionEnabled = learnEnabled === true;
  renderLearnPanel(learnState);
}

function notifyLearnMove() {
  if (game.gameMode === "online") return;
  lockLearnSession();
  if (!learnSessionEnabled) return;
  onLearnMove(game);
}

function updateSaveStatus(kind, text) {
  const el = document.getElementById("game-save-status");
  if (!el) return;
  if (!text) {
    el.textContent = "";
    el.className = "game-save-status hidden";
    return;
  }
  el.textContent = text;
  el.className = `game-save-status ${kind || "is-ok"}`;
}

function buildGameRecord(result) {
  return {
    id: currentGameId,
    createdAt: currentGameStartedAt || Date.now(),
    finishedAt: Date.now(),
    status: "finished",
    mode: game.gameMode === "ai" ? "ai" : "local",
    difficulty: game.gameMode === "ai" ? game.aiDifficulty : null,
    aiModel: game.gameMode === "ai" ? game.aiModel || "meel" : null,
    playerColor: game.gameMode === "ai" ? aiPlayerColor : null,
    aiModelUsed: game.gameMode === "ai" ? game.aiModelUsed || game.aiModel || "meel" : null,
    players:
      game.gameMode === "local"
        ? { w: localWhiteName, b: localBlackName }
        : null,
    moves: game.history.map((move) => ({
      from: { r: move.from.r, c: move.from.c },
      to: { r: move.to.r, c: move.to.c },
      color: move.color,
      algebraic: move.algebraic,
      promotedPieceType: move.promotedPieceType || move.promotion || null,
    })),
    result: result ? { ...result } : null,
    finalFen: game.getFen(),
    moveCount: game.history.length,
  };
}

function buildLastGameSnapshot() {
  if (game.gameMode === "online" || game.history.length === 0) return null;
  return {
    id: currentGameId || "",
    startedAt: currentGameStartedAt || Date.now(),
    saved: currentGameSaved === true,
    learn: learnLocked ? learnSessionEnabled === true : learnEnabled === true,
    mode: game.gameMode === "ai" ? "ai" : "local",
    moves: game.history.map((move) => ({
      from: { r: move.from.r, c: move.from.c },
      to: { r: move.to.r, c: move.to.c },
      promotedPieceType: move.promotedPieceType || null,
    })),
    result: lastGameResult ? { ...lastGameResult } : null,
    players:
      game.gameMode === "local"
        ? { w: localWhiteName, b: localBlackName }
        : null,
    ai:
      game.gameMode === "ai"
        ? {
            model: game.aiModel || "meel",
            difficulty: game.aiDifficulty || "easy",
            color: aiPlayerColor === "b" ? "b" : "w",
            usedModel: game.aiModelUsed || null,
            fallbackModel: aiFallbackModel || null,
          }
        : null,
    localFlipped: localBoardFlipped === true,
    manualFlipped: manualBoardFlipped === true,
  };
}

function refreshLoadLastGameButton() {
  const btn = document.getElementById("btn-load-last-game");
  if (!btn) return;
  const available =
    game.gameMode !== "online" &&
    !game.isGameOver &&
    isResumableLastGame(lastGameSnapshot);
  btn.classList.toggle("hidden", !available);
  btn.disabled = !available;
}

function persistLastGame() {
  const snapshot = buildLastGameSnapshot();
  if (snapshot && saveLastGame(snapshot)) lastGameSnapshot = snapshot;
  else lastGameSnapshot = loadLastGame();
  refreshLoadLastGameButton();
}

function resultMatchesSnapshot(actual, stored) {
  if (!stored) return !actual;
  if (!actual) return false;
  return (
    actual.status === stored.status &&
    (actual.winner || null) === (stored.winner || null) &&
    (actual.reason || null) === (stored.reason || null)
  );
}

function replayStoredMoves(target, moves) {
  target.reset();
  target.muteSounds = true;
  let terminal = null;
  for (const move of moves) {
    const result = target.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotedPieceType || null,
    );
    if (!result || result === false || result === "promotion") {
      target.muteSounds = false;
      return { ok: false, terminal: null };
    }
    if (result.status !== "success") {
      if (terminal) {
        target.muteSounds = false;
        return { ok: false, terminal: null };
      }
      terminal = result;
    }
  }
  target.muteSounds = false;
  return { ok: true, terminal };
}

function restoreLastGame(snapshot) {
  if (!snapshot || game.gameMode === "online" || !isResumableLastGame(snapshot)) {
    return false;
  }
  const probe = replayStoredMoves(new ChessGame(), snapshot.moves);
  if (!probe.ok || !resultMatchesSnapshot(probe.terminal, snapshot.result)) {
    clearLastGame();
    lastGameSnapshot = null;
    refreshLoadLastGameButton();
    if (typeof window.meelAlert === "function") {
      window.meelAlert({
        title: "Gagal Memuat",
        text: "Data permainan terakhir tidak valid.",
        icon: "warning",
      });
    }
    return false;
  }

  cancelPendingAi();
  disposePlayEngine();
  if (learnReviewTimer) {
    clearTimeout(learnReviewTimer);
    learnReviewTimer = null;
  }
  learnStartToken += 1;
  stopLearn({ dispose: true });
  resetLens();
  hideBotSetup(true);
  hideLocalSetup(true);
  game.reset();
  game.gameMode = snapshot.mode === "ai" ? "ai" : "local";
  const replayed = replayStoredMoves(game, snapshot.moves);
  game.isGameOver = !!replayed.terminal;
  lastGameResult = null;
  if (game.gameMode === "ai") {
    const ai = snapshot.ai || {};
    const model = BOT_MODELS[ai.model] ? ai.model : "meel";
    let difficulty = DIFFICULTY_LABELS[ai.difficulty] ? ai.difficulty : "easy";
    if (!BOT_MODELS[model].levels.includes(difficulty)) difficulty = "expert";
    game.aiModel = model;
    game.aiDifficulty = difficulty;
    game.aiModelUsed = ai.usedModel && BOT_MODELS[ai.usedModel] ? ai.usedModel : null;
    aiFallbackModel = ai.fallbackModel && BOT_MODELS[ai.fallbackModel] ? ai.fallbackModel : null;
    aiPlayerColor = ai.color === "b" ? "b" : "w";
    aiSelectedColor = aiPlayerColor;
    aiSelectedModel = model;
    aiSelectedDifficulty = difficulty;
  } else {
    game.aiModelUsed = null;
    aiFallbackModel = null;
    localWhiteName = normalizePlayerName(snapshot.players?.w, "Pemain 1");
    localBlackName = normalizePlayerName(snapshot.players?.b, "Pemain 2");
  }
  currentGameId = snapshot.id || newId();
  currentGameStartedAt = snapshot.startedAt || Date.now();
  currentGameSaved = snapshot.saved === true;
  gameSavePromise = null;
  updateSaveStatus("", "");
  learnState = null;
  learnMarker = null;
  learnLocked = true;
  learnSessionEnabled = snapshot.learn === true;
  localBoardFlipped = snapshot.localFlipped === true;
  manualBoardFlipped = snapshot.manualFlipped === true;
  drawOfferPending = false;
  drawModalShown = false;
  rematchOfferPending = false;
  rematchModalShown = false;
  rematchLeaving = false;
  clearRematchTimeout();
  opponentOnline = true;
  opponentOfflineNotified = false;
  opponentOfflineNextPromptAt = 0;
  opponentOfflineModalOpen = false;
  gameOverEventSent = false;

  resetAllModes();
  const activeModeBtn = document.getElementById(
    game.gameMode === "ai" ? "mode-vs-ai" : "mode-vs-local",
  );
  if (activeModeBtn) {
    activeModeBtn.classList.add("is-active");
    activeModeBtn.setAttribute("aria-pressed", "true");
  }
  updateRoomUI();
  const overlay = document.getElementById("game-over-overlay");
  if (overlay) {
    overlay.classList.add("opacity-0");
    overlay.classList.add("hidden");
  }
  const badge = document.getElementById("game-status-badge");
  if (badge) {
    badge.className = "chess-badge chess-badge--active";
    badge.innerText = "Berlangsung";
  }
  const btnRestart = document.getElementById("btn-restart");
  if (btnRestart) btnRestart.classList.remove("hidden");
  renderBoard();
  updateGameStatus(replayed.terminal);
  renderLearnPanel(null);
  if (
    game.gameMode !== "online" &&
    learnSessionEnabled &&
    !game.isGameOver
  ) {
    startLearnForGame();
  } else {
    clearLearn();
  }
  if (game.gameMode === "ai" && !game.isGameOver && game.turn !== aiPlayerColor) {
    scheduleAiMove(500);
  }
  refreshLoadLastGameButton();
  return true;
}

async function persistLearnReviewNow() {
  if (!currentGameSaved || !currentGameId || game.gameMode === "online") return;
  if (!hasLearnData()) return;
  const gameId = currentGameId;
  const review = getLearnReview(gameId);
  if (!review) return;
  try {
    const existing = await getReview(gameId);
    const existingCount = existing?.analysis ? Object.keys(existing.analysis).length : 0;
    const nextCount = review.analysis ? Object.keys(review.analysis).length : 0;
    const existingComplete = existing?.status === "complete";
    const nextComplete = review.status === "complete";
    if (
      existing &&
      (existingComplete && !nextComplete ||
        (existingComplete === nextComplete &&
          (existingCount > nextCount ||
            (existingCount === nextCount &&
              (existing.updatedAt || 0) > (review.updatedAt || 0)))))
    ) {
      return;
    }
    await saveReview(review);
    document.dispatchEvent(new CustomEvent("meel-chess:history-changed"));
  } catch (error) {
    console.warn("Gagal menyimpan ulasan langsung:", error);
  }
}

function scheduleLearnReviewSave() {
  if (learnReviewTimer) clearTimeout(learnReviewTimer);
  learnReviewTimer = setTimeout(() => {
    learnReviewTimer = null;
    void persistLearnReviewNow();
  }, 300);
}

function saveFinishedGame(result) {
  if (game.gameMode === "online" || currentGameSaved) return gameSavePromise;
  if (gameSavePromise) return gameSavePromise;
  if (!currentGameId) {
    currentGameId = newId();
    currentGameStartedAt = Date.now();
  }
  const gameId = currentGameId;
  const record = buildGameRecord(result);
  let promise;
  promise = (async () => {
    const saveResult = await saveGame(record);
    if (gameId !== currentGameId) {
      document.dispatchEvent(new CustomEvent("meel-chess:history-changed"));
      return;
    }
    if (!saveResult.ok) {
      currentGameSaved = false;
      updateSaveStatus(
        "is-full",
        "Riwayat penuh (50/50). Game ini tidak disimpan. Hapus game lama di Riwayat untuk menyimpan permainan berikutnya.",
      );
      document.dispatchEvent(new CustomEvent("meel-chess:history-changed"));
      return;
    }
    currentGameSaved = true;
    persistLastGame();
    const status = historyStatus(saveResult.count);
    let text = `Tersimpan di riwayat (${saveResult.count}/${status.max}).`;
    let kind = "is-ok";
    if (status.full) {
      text += " Riwayat penuh; hapus game lama untuk permainan berikutnya.";
      kind = "is-full";
    } else if (status.critical) {
      text += " Riwayat hampir penuh (45/50).";
      kind = "is-warning";
    } else if (status.nearLimit) {
      text += " Riwayat mulai penuh (40/50).";
      kind = "is-warning";
    }
    updateSaveStatus(kind, text);
    if (learnReviewTimer) {
      clearTimeout(learnReviewTimer);
      learnReviewTimer = null;
    }
    await persistLearnReviewNow();
    document.dispatchEvent(new CustomEvent("meel-chess:history-changed"));
  })()
    .catch((error) => {
      console.warn("Gagal menyimpan riwayat:", error);
      if (gameId === currentGameId) {
        updateSaveStatus("is-warning", "Gagal menyimpan riwayat lokal.");
      }
    })
    .finally(() => {
      if (gameSavePromise === promise) gameSavePromise = null;
    });
  gameSavePromise = promise;
  return gameSavePromise;
}
const CHESS_DIALOG_CLASS = {
  popup: "border border-red-600/25 border-t-2 border-t-red-600 rounded-2xl shadow-2xl",
  title: "text-sm font-black uppercase tracking-wider pt-4 text-red-500",
  htmlContainer: "text-[11px] text-gray-400 uppercase tracking-wider",
  actions: "flex gap-2 w-full mt-4 px-3",
  confirmButton:
    "flex-1 bg-red-600 hover:bg-red-500 text-white text-xs font-black uppercase tracking-wider py-2.5 rounded-xl transition-all border-none cursor-pointer",
  cancelButton:
    "flex-1 bg-white/5 hover:bg-white/10 text-gray-400 text-xs font-black uppercase tracking-wider py-2.5 rounded-xl border border-white/10 cursor-pointer transition-all",
};
function chessDialog(options = {}) {
  if (!window.Swal) return Promise.resolve({ isConfirmed: false });
  const customClass = {
    container: "chess-swal-container",
    ...CHESS_DIALOG_CLASS,
    ...(options.customClass || {}),
  };
  return window.Swal.fire({
    background: "#141820",
    color: "#ffffff",
    iconColor: "#ef4444",
    buttonsStyling: false,
    reverseButtons: true,
    ...options,
    customClass,
  });
}
const moveHistoryList = document.getElementById("move-history-list");
const promotionModal = document.getElementById("promotion-modal");
const blackName = document.getElementById("player-black-name");
const whiteName = document.getElementById("player-white-name");

const colorPickerOverlay = document.getElementById("color-picker-overlay");
const cpPick = document.getElementById("cp-pick");
const cpWaiting = document.getElementById("cp-waiting");
const cpRoomCode = document.getElementById("cp-room-code");
const btnPickWhite = document.getElementById("btn-pick-white");
const btnPickBlack = document.getElementById("btn-pick-black");
const btnCancelWaiting = document.getElementById("btn-cancel-waiting");
let colorPickerHideTimer = null;
function resetAllModes() {
  const panel = document.getElementById("multiplayer-panel");
  if (panel) panel.classList.add("hidden");
  document
    .querySelectorAll("#mode-vs-online, #mode-vs-local, #mode-vs-ai")
    .forEach((btn) => {
      btn.classList.remove("is-active");
      btn.setAttribute("aria-pressed", "false");
    });
}
function updateRoomUI() {
  const panel = document.getElementById("multiplayer-panel");
  const badge = document.getElementById("room-status-badge");
  if (!panel || !badge) return;
  if (game.gameMode === "online") {
    panel.classList.remove("hidden");
    badge.className = "chess-badge chess-badge--online";
    badge.innerText = roomCode ? "Online" : "Offline";
  } else {
    panel.classList.add("hidden");
    badge.className = "chess-badge";
    badge.innerText = "Offline";
  }
  const chip = document.getElementById("board-room-chip");
  if (chip) {
    if (game.gameMode === "online" && roomCode) {
      const colorLabel =
        myColor === "w" ? "Putih" : myColor === "b" ? "Hitam" : "-";
      chip.innerText = `Room ${roomCode} · ${colorLabel}`;
      chip.classList.remove("hidden");
    } else {
      chip.innerText = "";
      chip.classList.add("hidden");
    }
  }
}
function syncPlayerLabels() {
  if (!blackName || !whiteName) return;
  const blackSub = document.getElementById("player-black-sub");
  const whiteSub = document.getElementById("player-white-sub");
  let blackTitle = "Hitam";
  let whiteTitle = "Putih";
  let blackLabel = "Pemain 2";
  let whiteLabel = "Pemain 1";
  if (game.gameMode === "local") {
    whiteTitle = localWhiteName || "Pemain 1";
    blackTitle = localBlackName || "Pemain 2";
    whiteLabel = "Putih";
    blackLabel = "Hitam";
  } else if (game.gameMode === "ai") {
    const activeModel = activeBotModel();
    const activeBotDifficulty = botSetupOpen
      ? aiSelectedDifficulty
      : game.aiDifficulty;
    const aiLabel = `Lawan Komputer (AI - ${botModelLabel(activeModel)} · ${difficultyMetaLabel(activeBotDifficulty, activeModel)})`;
    if (aiPlayerColor === "b") {
      blackLabel = "Anda";
      whiteLabel = aiLabel;
    } else {
      blackLabel = aiLabel;
      whiteLabel = "Anda";
    }
  } else if (game.gameMode === "online") {
    blackLabel = myColor === "b" ? "Anda" : myColor === "w" ? "Lawan" : "Online";
    whiteLabel = myColor === "w" ? "Anda" : myColor === "b" ? "Lawan" : "Online";
  }
  whiteName.innerText = whiteTitle;
  blackName.innerText = blackTitle;
  if (blackSub) blackSub.innerText = blackLabel;
  if (whiteSub) whiteSub.innerText = whiteLabel;
}
function syncBoardOrientation() {
  const area = document.getElementById("board-area");
  if (area) area.classList.toggle("is-flipped", isBoardFlipped());
  syncPlayerLabels();
}
function closeNavDrawer() {
  navDrawerOpen = false;
  const panel = document.getElementById("nav-panel");
  const backdrop = document.getElementById("nav-backdrop");
  const toggle = document.getElementById("btn-nav-toggle");
  if (panel) panel.classList.remove("is-open");
  if (backdrop) backdrop.classList.add("hidden");
  if (toggle) toggle.setAttribute("aria-expanded", "false");
}
function openNavDrawer() {
  const panel = document.getElementById("nav-panel");
  if (!panel || !panel.classList.contains("is-drawer")) return;
  navDrawerOpen = true;
  panel.classList.add("is-open");
  const backdrop = document.getElementById("nav-backdrop");
  if (backdrop) backdrop.classList.remove("hidden");
  const toggle = document.getElementById("btn-nav-toggle");
  if (toggle) toggle.setAttribute("aria-expanded", "true");
}
function syncNavDrawerState() {
  const panel = document.getElementById("nav-panel");
  const toggle = document.getElementById("btn-nav-toggle");
  if (!panel || !toggle) return;
  const drawerMode = game.history.length > 0;
  panel.classList.toggle("is-drawer", drawerMode);
  toggle.classList.toggle("hidden", !drawerMode);
  if (!drawerMode) {
    closeNavDrawer();
  } else if (!navDrawerOpen) {
    panel.classList.remove("is-open");
    const backdrop = document.getElementById("nav-backdrop");
    if (backdrop) backdrop.classList.add("hidden");
    toggle.setAttribute("aria-expanded", "false");
  }
}
function syncSoundButton() {
  const btn = document.getElementById("btn-sound-toggle");
  if (!btn) return;
  const muted = typeof sounds.isMuted === "function" ? sounds.isMuted() : !!sounds.muted;
  const label = muted ? "Nyalakan suara" : "Matikan suara";
  btn.setAttribute("aria-pressed", muted ? "true" : "false");
  btn.title = label;
  btn.setAttribute("aria-label", label);
  btn.innerHTML = `<i data-lucide="${muted ? "volume-x" : "volume-2"}" class="w-4 h-4"></i>`;
  if (window.lucide) window.lucide.createIcons();
}
function showBotSetup() {
  botSetupOpen = true;
  closeNavDrawer();
  aiSelectedColor = aiPlayerColor;
  aiSelectedDifficulty = game.aiDifficulty;
  aiSelectedModel = game.aiModel || "meel";
  if (!BOT_MODELS[aiSelectedModel].levels.includes(aiSelectedDifficulty)) {
    aiSelectedDifficulty = "expert";
  }
  const overlay = document.getElementById("bot-setup-overlay");
  if (overlay) {
    if (botSetupTimer) {
      clearTimeout(botSetupTimer);
      botSetupTimer = null;
    }
    overlay.classList.remove("hidden");
    setTimeout(() => overlay.classList.remove("opacity-0"), 30);
  }
  updateGameStatus(null);
  renderLearnPanel(learnState);
  void refreshStockfishFullAvailability();
}
function hideBotSetup(immediate = false) {
  if (!botSetupOpen) return;
  botSetupOpen = false;
  const overlay = document.getElementById("bot-setup-overlay");
  if (overlay) {
    overlay.classList.add("opacity-0");
    if (botSetupTimer) {
      clearTimeout(botSetupTimer);
      botSetupTimer = null;
    }
    if (immediate) {
      overlay.classList.add("hidden");
    } else {
      botSetupTimer = setTimeout(() => {
        overlay.classList.add("hidden");
        botSetupTimer = null;
      }, 300);
    }
  }
  syncDifficultyUI();
  if (!immediate) updateGameStatus(null);
  renderLearnPanel(learnState);
}

function showLocalSetup() {
  localSetupOpen = true;
  closeNavDrawer();
  const overlay = document.getElementById("local-setup-overlay");
  const whiteInput = document.getElementById("local-white-name");
  const blackInput = document.getElementById("local-black-name");
  if (whiteInput) whiteInput.value = localWhiteName || "Pemain 1";
  if (blackInput) blackInput.value = localBlackName || "Pemain 2";
  if (overlay) {
    if (localSetupTimer) {
      clearTimeout(localSetupTimer);
      localSetupTimer = null;
    }
    overlay.classList.remove("hidden");
    setTimeout(() => overlay.classList.remove("opacity-0"), 30);
  }
  updateGameStatus(null);
  renderLearnPanel(learnState);
  if (whiteInput && typeof whiteInput.focus === "function") {
    setTimeout(() => whiteInput.focus(), 30);
  }
}

function hideLocalSetup(immediate = false) {
  const wasOpen = localSetupOpen;
  localSetupOpen = false;
  const overlay = document.getElementById("local-setup-overlay");
  if (!overlay) return;
  if (localSetupTimer) {
    clearTimeout(localSetupTimer);
    localSetupTimer = null;
  }
  if (immediate) {
    overlay.classList.add("opacity-0");
    overlay.classList.add("hidden");
  } else if (wasOpen) {
    overlay.classList.add("opacity-0");
    localSetupTimer = setTimeout(() => {
      overlay.classList.add("hidden");
      localSetupTimer = null;
    }, 300);
  }
  if (wasOpen) {
    updateGameStatus(null);
    renderLearnPanel(learnState);
  }
}

function startLocalGameFromSetup() {
  const whiteInput = document.getElementById("local-white-name");
  const blackInput = document.getElementById("local-black-name");
  localWhiteName = normalizePlayerName(whiteInput?.value, "Pemain 1");
  localBlackName = normalizePlayerName(blackInput?.value, "Pemain 2");
  hideLocalSetup(true);
  syncPlayerLabels();
  updateGameStatus(null);
  renderBoard();
  renderLearnPanel(learnState);
}

function showColorPicker() {
  if (!colorPickerOverlay) return;

  if (colorPickerHideTimer) {
    clearTimeout(colorPickerHideTimer);
    colorPickerHideTimer = null;
  }
  colorPickerOverlay.classList.remove("hidden");
  setTimeout(() => colorPickerOverlay.classList.remove("opacity-0"), 50);
  if (cpPick) cpPick.classList.remove("hidden");
  if (cpWaiting) cpWaiting.classList.add("hidden");
}
function hideColorPicker() {
  if (!colorPickerOverlay) return;
  colorPickerOverlay.classList.add("opacity-0");
  if (colorPickerHideTimer) clearTimeout(colorPickerHideTimer);
  colorPickerHideTimer = setTimeout(() => {
    colorPickerOverlay.classList.add("hidden");
    colorPickerHideTimer = null;

    updateActionButtons();
  }, 300);
}
function showWaitingState(code) {
  if (cpRoomCode) cpRoomCode.innerText = code;
  if (cpPick) cpPick.classList.add("hidden");
  if (cpWaiting) cpWaiting.classList.remove("hidden");
}
async function syncRoomState(resetBoard = false) {
  if (!roomCode) return;
  const data = await fetchMovesAPI(roomCode, 0);
  const moves = data.moves;

  if (typeof data.opponentOnline === "boolean") {
    opponentOnline = data.opponentOnline;
    opponentOfflineNotified = false;
    opponentOfflineNextPromptAt = 0;
  }
  suppressNetworkSync = true;
  game.muteSounds = true;
  if (resetBoard) game.reset();
  let terminalResult = null;
  for (const move of moves) {
    lastMoveId = move.id;
    const payload =
      typeof move.move_data === "string"
        ? JSON.parse(move.move_data)
        : move.move_data;
    if (payload.type) {

      const evResult = handleGameEvent(payload, true);
      if (evResult) terminalResult = evResult;
      continue;
    }
    game.executeMove(
      payload.fromR,
      payload.fromC,
      payload.toR,
      payload.toC,
      payload.promotedPieceType || null,
    );
  }
  suppressNetworkSync = false;
  game.muteSounds = false;
  renderBoard();
  updateGameStatus(terminalResult);
}
function startPolling() {
  stopPolling();
  if (!roomCode) return;
  pollingTimer = setInterval(async () => {
    try {
      const data = await fetchMovesAPI(roomCode, lastMoveId);
      handleOpponentStatus(data.opponentOnline);
      const moves = data.moves;
      if (!moves.length) return;
      suppressNetworkSync = true;
      game.muteSounds = true;
      let hasNew = false;
      let lastResult = null;
      for (const move of moves) {
        lastMoveId = move.id;
        const payload =
          typeof move.move_data === "string"
            ? JSON.parse(move.move_data)
            : move.move_data;

        if (payload.type) {
          const evResult = handleGameEvent(payload);
          if (evResult) lastResult = evResult;
          hasNew = true;
          continue;
        }
        if (payload.color === myColor) continue;
        const result = game.executeMove(
          payload.fromR,
          payload.fromC,
          payload.toR,
          payload.toC,
          payload.promotedPieceType || null,
        );
        if (result && result !== "promotion") lastResult = result;
        notifyGameOver(result);
        hasNew = true;
      }
      suppressNetworkSync = false;
      game.muteSounds = false;
      if (hasNew) {
        if (lastResult) sounds.init();
        renderBoard();
        updateGameStatus(lastResult);
      }
    } catch (err) {
      suppressNetworkSync = false;
      game.muteSounds = false;
      console.error("Polling error:", err);
    }
  }, 500);
}
function stopPolling() {
  if (pollingTimer) {
    clearInterval(pollingTimer);
    pollingTimer = null;
  }
}
function tungguLawanBergabung(code) {
  if (roomStatusTimer) clearInterval(roomStatusTimer);
  roomStatusTimer = setInterval(async () => {
    try {
      const data = await checkRoomStatusAPI(code);
      if (data.success && data.joined) {
        clearInterval(roomStatusTimer);
        roomStatusTimer = null;
        opponentJoined = true;
        opponentOnline = true;
        opponentOfflineNotified = false;
        opponentOfflineNextPromptAt = 0;
        hideColorPicker();
        document.getElementById("room-status").innerText =
          "Lawan bergabung! Menunggu langkah...";
        startPolling();
      }
    } catch (err) {
      console.error("Error mengecek status room:", err);
    }
  }, 2000);
}
function isBoardFlipped() {
  let baseFlipped = false;
  if (game.gameMode === "online") baseFlipped = myColor === "b";
  else if (game.gameMode === "ai") baseFlipped = aiPlayerColor === "b";
  else if (game.gameMode === "local") baseFlipped = localBoardFlipped;
  return baseFlipped !== manualBoardFlipped;
}
function syncBoardFlipButton() {
  const btn = document.getElementById("btn-flip-board");
  if (!btn) return;
  const flipped = isBoardFlipped();
  const label = flipped
    ? "Papan diputar — klik untuk tampilan Putih di bawah"
    : "Putar papan ke tampilan Hitam di bawah";
  btn.setAttribute("aria-pressed", flipped ? "true" : "false");
  btn.title = label;
  btn.setAttribute("aria-label", label);
}
function viewToBoard(viewR, viewC) {
  if (!isBoardFlipped()) return { r: viewR, c: viewC };
  return { r: 7 - viewR, c: 7 - viewC };
}
function createBoardCell(viewR, viewC) {
  const cell = document.createElement("div");
  cell.dataset.row = viewR;
  cell.dataset.col = viewC;
  const isDark = (viewR + viewC) % 2 === 1;
  cell.className =
    "square relative w-full aspect-square flex items-center justify-center transition-colors duration-200";
  cell.classList.add(isDark ? "square--dark" : "square--light");
  cell.setAttribute("role", "button");
  cell.tabIndex = -1;
  cell.addEventListener("keydown", (event) => {
    const offsets = {
      ArrowUp: [-1, 0],
      ArrowDown: [1, 0],
      ArrowLeft: [0, -1],
      ArrowRight: [0, 1],
    };
    const delta = offsets[event.key];
    if (delta) {
      event.preventDefault();
      const nextR = Math.min(7, Math.max(0, viewR + delta[0]));
      const nextC = Math.min(7, Math.max(0, viewC + delta[1]));
      const next = boardEl.querySelector(
        `[data-row="${nextR}"][data-col="${nextC}"]`,
      );
      if (next) {
        cell.tabIndex = -1;
        next.tabIndex = 0;
        next.focus();
      }
      return;
    }
    if (event.key === "Enter" || event.key === " ") {
      event.preventDefault();
      const target = viewToBoard(viewR, viewC);
      handleCellClick(target.r, target.c);
    }
  });
  return { cell };
}
function renderBoard() {
  cleanupDragArtifacts();
  boardEl.innerHTML = "";
  boardEl.style.transform = "";
  for (let viewR = 0; viewR < 8; viewR++) {
    for (let viewC = 0; viewC < 8; viewC++) {
      const { r: boardR, c: boardC } = viewToBoard(viewR, viewC);
      const { cell } = createBoardCell(viewR, viewC);
      if (viewR === 7 && viewC === 0) cell.tabIndex = 0;
      if (game.lastMove) {
        const { from, to } = game.lastMove;
        if (
          (from.r === boardR && from.c === boardC) ||
          (to.r === boardR && to.c === boardC)
        ) {
          cell.classList.add("is-last-move");
        }
      }
      if (
        learnMarker &&
        learnMarker.to &&
        learnMarker.to.r === boardR &&
        learnMarker.to.c === boardC
      ) {
        const markerKey = /^[a-z]+$/.test(learnMarker.key || "")
          ? learnMarker.key
          : "good";
        cell.classList.add("is-learn-reviewed", `learn-tone--${markerKey}`);
        const reviewBadge = document.createElement("span");
        reviewBadge.className = `learn-board-badge learn-tone--${markerKey}`;
        reviewBadge.innerHTML = classificationBadgeMarkup(markerKey);
        reviewBadge.title = learnMarker.label || "Klasifikasi langkah";
        reviewBadge.setAttribute("aria-hidden", "true");
        cell.appendChild(reviewBadge);
      }
      if (
        game.activeSquare &&
        game.activeSquare.r === boardR &&
        game.activeSquare.c === boardC
      ) {
        cell.classList.add("is-active");
      }
      const isValidMove = game.validMoves.some(
        (m) => m.r === boardR && m.c === boardC,
      );
      const pieceAtCell = game.getPiece(boardR, boardC);
      if (isValidMove) {
        cell.classList.add(pieceAtCell ? "is-capture" : "is-legal");
      }
      const squareName = String.fromCharCode(97 + boardC) + (8 - boardR);
      const pieceLabel = pieceAtCell
        ? `${PIECE_LABELS[pieceAtCell.type]} ${pieceAtCell.color === "w" ? "putih" : "hitam"}`
        : "";
      const coordText =
        (viewC === 0 ? String(8 - boardR) : "") +
        (viewR === 7 ? (viewC === 0 ? " " : "") + String.fromCharCode(97 + boardC) : "");
      const squareLabel = pieceLabel ? `${squareName}, ${pieceLabel}` : squareName;
      cell.setAttribute(
        "aria-label",
        coordText ? `${coordText}, ${squareLabel}` : squareLabel,
      );
      if (pieceAtCell) {
        const pieceMarkup = SVG_PIECES[pieceAtCell.color + pieceAtCell.type];
        if (pieceMarkup) {
          const isJustPlaced =
            game.lastMove &&
            game.lastMove.to.r === boardR &&
            game.lastMove.to.c === boardC;
    let animClass = "";
          if (isJustPlaced) {
            if (game.lastMoveType === "capture") {
              animClass = "piece-capture-land";
            } else if (game.lastMoveType === "castle") {
              animClass = "piece-castle";
            } else if (game.lastMoveType === "promotion") {
              animClass = "piece-promote";
            } else {
              animClass = "piece-anim";
            }
          }
    if (game.lastCapturedPiece && pendingCaptureSvg) {
            const isCapturePos =
              game.lastCapturedPiece.r === boardR &&
              game.lastCapturedPiece.c === boardC;
            if (isCapturePos) {
              const ghostEl = document.createElement("div");
              ghostEl.className = `absolute inset-0 flex items-center justify-center z-20 select-none pointer-events-none piece-captured`;
              ghostEl.innerHTML = pendingCaptureSvg;
              cell.appendChild(ghostEl);
            }
          }
          const pieceWrapper = document.createElement("div");
          pieceWrapper.className = `chess-piece piece--${pieceAtCell.color} ${animClass}`;
          pieceWrapper.innerHTML = pieceMarkup;
          cell.appendChild(pieceWrapper);
        }
      }

      if (viewC === 0) {
        const rankLabel = document.createElement("span");
        rankLabel.className = "coord coord-rank";
        rankLabel.setAttribute("aria-hidden", "true");
        rankLabel.dataset.coord = String(8 - boardR);
        cell.appendChild(rankLabel);
      }
      if (viewR === 7) {
        const fileLabel = document.createElement("span");
        fileLabel.className = "coord coord-file";
        fileLabel.setAttribute("aria-hidden", "true");
        fileLabel.dataset.coord = String.fromCharCode(97 + boardC);
        cell.appendChild(fileLabel);
      }
      cell.addEventListener("click", () => handleCellClick(boardR, boardC));
      boardEl.appendChild(cell);
    }
  }
  clearAnimationState();
  syncBoardFlipButton();
  syncBoardOrientation();
  syncUndoButton();
}
function flipBoardWithAnimation() {
  boardEl.style.pointerEvents = "none";
  boardEl.classList.add("board-flip-out");
  setTimeout(() => {
    boardEl.classList.remove("board-flip-out");
    renderBoard();
    void boardEl.offsetWidth;
    boardEl.classList.add("board-flip-in");
    setTimeout(() => {
      boardEl.classList.remove("board-flip-in");
      boardEl.style.pointerEvents = "";
    }, 280);
  }, 200);
}
function clearAnimationState() {
  setTimeout(() => {
    game.lastCapturedPiece = null;
    game.lastMoveType = null;
    pendingCaptureSvg = null;
  }, 500);
}
function canManipulateBoard() {
  if (game.isGameOver) return false;
  if (botSetupOpen || localSetupOpen) return false;
  if (promotionModal && !promotionModal.classList.contains("hidden"))
    return false;
  if (
    colorPickerOverlay &&
    !colorPickerOverlay.classList.contains("hidden")
  )
    return false;
  if (game.gameMode === "ai" && game.turn !== aiPlayerColor) return false;
  if (game.gameMode === "online" && (!myColor || game.turn !== myColor))
    return false;
  return true;
}
function squareFromElement(target) {
  const cell = target && target.closest ? target.closest(".square") : null;
  if (!cell || !boardEl.contains(cell)) return null;
  const viewR = Number(cell.dataset.row);
  const viewC = Number(cell.dataset.col);
  if (Number.isNaN(viewR) || Number.isNaN(viewC)) return null;
  const { r, c } = viewToBoard(viewR, viewC);
  return { r, c, cell };
}
function squareFromPoint(clientX, clientY) {
  return squareFromElement(document.elementFromPoint(clientX, clientY));
}
function cleanupDragArtifacts() {
  if (!dragState) return;
  if (dragState.ghost && dragState.ghost.parentNode) {
    dragState.ghost.parentNode.removeChild(dragState.ghost);
  }
  if (dragState.originPiece) {
    dragState.originPiece.classList.remove("is-drag-origin");
  }
  if (dragState.hoverCell) {
    dragState.hoverCell.classList.remove("is-drag-hover");
  }
  dragState = null;
}
function startDragVisual(event) {
  dragState.started = true;
  const rect = dragState.cell.getBoundingClientRect();
  const size = rect.width;
  dragState.ghostSize = size;
  const svg = SVG_PIECES[dragState.pieceColor + dragState.pieceType] || "";
  const ghost = document.createElement("div");
  ghost.className = "piece-drag-ghost";
  ghost.style.width = `${size}px`;
  ghost.style.height = `${size}px`;
  ghost.style.left = `${event.clientX - size / 2}px`;
  ghost.style.top = `${event.clientY - size / 2}px`;
  ghost.innerHTML = `<div class="chess-piece piece--${dragState.pieceColor}">${svg}</div>`;
  document.body.appendChild(ghost);
  dragState.ghost = ghost;
  if (dragState.originPiece) {
    dragState.originPiece.classList.add("is-drag-origin");
  }
}
function updateDragHover(clientX, clientY) {
  if (!dragState) return;
  const hit = squareFromPoint(clientX, clientY);
  if (dragState.hoverCell && (!hit || dragState.hoverCell !== hit.cell)) {
    dragState.hoverCell.classList.remove("is-drag-hover");
    dragState.hoverCell = null;
  }
  if (
    hit &&
    game.validMoves.some((m) => m.r === hit.r && m.c === hit.c)
  ) {
    dragState.hoverCell = hit.cell;
    hit.cell.classList.add("is-drag-hover");
  }
}
function handleBoardPointerDown(event) {
  if (dragState) return;
  if (event.pointerType === "mouse" && event.button !== 0) return;
  if (!canManipulateBoard()) return;
  const hit = squareFromElement(event.target);
  if (!hit) return;
  const piece = game.getPiece(hit.r, hit.c);
  if (!piece || piece.color !== game.turn) return;
  event.preventDefault();
  if (
    !game.activeSquare ||
    game.activeSquare.r !== hit.r ||
    game.activeSquare.c !== hit.c
  ) {
    pendingCaptureSvg = null;
    game.activeSquare = { r: hit.r, c: hit.c };
    game.validMoves = game.getValidMoves(hit.r, hit.c);
    renderBoard();
  }
  const flipped = isBoardFlipped();
  const viewR = flipped ? 7 - hit.r : hit.r;
  const viewC = flipped ? 7 - hit.c : hit.c;
  const cell = boardEl.querySelector(
    `[data-row="${viewR}"][data-col="${viewC}"]`,
  );
  if (!cell) return;
  const originPiece = cell.querySelector(".chess-piece");
  dragState = {
    pointerId: event.pointerId,
    startX: event.clientX,
    startY: event.clientY,
    cell,
    originPiece,
    ghost: null,
    hoverCell: null,
    started: false,
    pieceColor: piece.color,
    pieceType: piece.type,
  };
  try {
    boardEl.setPointerCapture(event.pointerId);
  } catch (err) {}
}
function handleBoardPointerMove(event) {
  if (!dragState || event.pointerId !== dragState.pointerId) return;
  if (!dragState.started) {
    const dx = event.clientX - dragState.startX;
    const dy = event.clientY - dragState.startY;
    if (Math.hypot(dx, dy) < 5) return;
    startDragVisual(event);
  }
  event.preventDefault();
  if (dragState.ghost) {
    const size = dragState.ghostSize;
    dragState.ghost.style.left = `${event.clientX - size / 2}px`;
    dragState.ghost.style.top = `${event.clientY - size / 2}px`;
  }
  updateDragHover(event.clientX, event.clientY);
}
function handleBoardPointerUp(event) {
  if (!dragState || event.pointerId !== dragState.pointerId) return;
  const started = dragState.started;
  const target = started ? squareFromPoint(event.clientX, event.clientY) : null;
  cleanupDragArtifacts();
  try {
    boardEl.releasePointerCapture(event.pointerId);
  } catch (err) {}
  if (!started) return;
  event.preventDefault();
  suppressBoardClickUntil = Date.now() + 250;
  if (
    target &&
    game.validMoves.some((m) => m.r === target.r && m.c === target.c)
  ) {
    performMoveTo(target.r, target.c);
  } else {
    game.activeSquare = null;
    game.validMoves = [];
    renderBoard();
  }
}
function handleBoardPointerCancel(event) {
  if (!dragState || event.pointerId !== dragState.pointerId) return;
  const started = dragState.started;
  cleanupDragArtifacts();
  if (started) {
    game.activeSquare = null;
    game.validMoves = [];
    renderBoard();
  }
}
function performMoveTo(r, c) {
  if (!game.activeSquare) return false;
  const from = game.activeSquare;
  const targetPiece = game.getPiece(r, c);
  const enPassantMove = game.validMoves.find(
    (m) => m.r === r && m.c === c && m.isEnPassant,
  );
  if (targetPiece) {
    pendingCaptureSvg =
      SVG_PIECES[targetPiece.color + targetPiece.type] || null;
  } else if (enPassantMove) {
    const epPiece = game.getPiece(from.r, c);
    if (epPiece)
      pendingCaptureSvg = SVG_PIECES[epPiece.color + epPiece.type] || null;
  } else {
    pendingCaptureSvg = null;
  }
  const result = game.executeMove(from.r, from.c, r, c);
  if (result === "promotion") {
    showPromotionModal();
    return true;
  }
  if (result === false) return false;
  updateGameStatus(result);
  if (game.gameMode === "online" && !suppressNetworkSync && roomCode) {
    saveMoveAPI(roomCode, game.history[game.history.length - 1]).then((d) => {
      if (d.success) lastMoveId = d.id;
      notifyGameOver(result);
    });
  } else {
    notifyGameOver(result);
  }
  if (game.gameMode === "local" && !game.isGameOver) {
    localBoardFlipped = !localBoardFlipped;
    flipBoardWithAnimation();
  } else {
    renderBoard();
  }
  if (game.gameMode === "ai" && !game.isGameOver && game.turn !== aiPlayerColor)
    scheduleAiMove(800);
  notifyLearnMove();
  persistLastGame();
  return true;
}
function handleCellClick(r, c) {
  if (Date.now() < suppressBoardClickUntil) return;
  if (!canManipulateBoard()) return;
  const clickedPiece = game.getPiece(r, c);
  if (game.activeSquare) {
    const isPossibleMove = game.validMoves.some((m) => m.r === r && m.c === c);
    if (isPossibleMove) {
      performMoveTo(r, c);
    } else if (clickedPiece && clickedPiece.color === game.turn) {
      pendingCaptureSvg = null;
      game.activeSquare = { r, c };
      game.validMoves = game.getValidMoves(r, c);
      renderBoard();
    } else {
      pendingCaptureSvg = null;
      game.activeSquare = null;
      game.validMoves = [];
      renderBoard();
    }
  } else {
    pendingCaptureSvg = null;
    if (clickedPiece && clickedPiece.color === game.turn) {
      game.activeSquare = { r, c };
      game.validMoves = game.getValidMoves(r, c);
      renderBoard();
    }
  }
}
function disposePlayEngine() {
  if (playEngine) {
    try {
      playEngine.dispose();
    } catch {}
  }
  playEngine = null;
  playEngineId = null;
}
function syncAiProgressText() {
  const indText = document.getElementById("turn-indicator-text");
  if (
    !indText ||
    !aiThinking ||
    botSetupOpen ||
    game.isGameOver ||
    game.gameMode !== "ai"
  ) {
    return;
  }
  if (aiEngineProgress) {
    const label =
      aiEngineProgress.source === "remote"
        ? "Mengunduh Stockfish Full (on-demand)"
        : aiEngineProgress.engineId === "stockfish"
          ? "Memuat aset lokal Stockfish Lite"
          : "Memuat aset lokal Stockfish Full";
    indText.innerText = `${label}... ${aiEngineProgress.percent}% (${formatBytes(aiEngineProgress.loaded)} / ${formatBytes(aiEngineProgress.total)})`;
  } else {
    indText.innerText = "Lawan Komputer (AI) sedang berpikir...";
  }
}
function ensurePlayEngine(model) {
  const engineId = BOT_MODEL_ENGINE_IDS[model];
  if (!engineId) return null;
  if (playEngine && playEngineId === model) return playEngine;
  disposePlayEngine();
  const engine = createReviewEngine(engineId, {
    onProgress: (progress) => {
      aiEngineProgress = progress;
      syncAiProgressText();
    },
  });
  if (!engine) return null;
  playEngine = engine;
  playEngineId = model;
  return engine;
}
function cancelPendingAi() {
  aiMoveGeneration += 1;
  aiSearchToken += 1;
  aiEngineProgress = null;
  if (aiMoveTimer) {
    clearTimeout(aiMoveTimer);
    aiMoveTimer = null;
  }
  disposeMeelUpgradeEngine();
  aiThinking = false;
}
function scheduleAiMove(delay = 800) {
  if (aiMoveTimer) clearTimeout(aiMoveTimer);
  const token = ++aiMoveGeneration;
  const upgrade =
    game.aiDifficulty === "expert-upgrade" ||
    game.aiDifficulty === "extreme-upgrade";
  aiThinking = true;
  aiMoveTimer = setTimeout(() => {
    aiMoveTimer = null;
    void triggerAiMove(token);
  }, upgrade ? 0 : delay);
  syncDifficultyUI();
}
async function findStockfishMove(model, level, searchToken, fen, turn) {
  if (aiFallbackModel === "meel") return null;
  const activeModel = aiFallbackModel || model;
  const chain = activeModel === "stockfish" ? ["stockfish", "stockfish-lite"] : ["stockfish-lite"];
  for (const candidate of chain) {
    if (searchToken !== aiSearchToken) return null;
    const engine = ensurePlayEngine(candidate);
    if (!engine) continue;
    try {
      await engine.init();
      aiEngineProgress = null;
      if (searchToken !== aiSearchToken) return null;
      syncAiProgressText();
      if (!engine.playStarted) {
        engine.newGame();
        engine.playStarted = true;
      }
      const settings = STOCKFISH_BOT_LEVELS[level] || STOCKFISH_BOT_LEVELS.easy;
      const result = await engine.analyze(
        { fen, turn },
        {
          depth: settings.depth,
          movetime: settings.movetime,
          multiPv: 1,
          uciOptions: {
            UCI_LimitStrength: true,
            UCI_Elo: settings.elo,
          },
        },
      );
      if (searchToken !== aiSearchToken) return null;
      if (!result?.bestUci) continue;
      const move = game.uciToMove(result.bestUci);
      const legal = move && game.generateMoves(turn).find((item) => game.sameMove(item, move));
      if (legal) {
        game.aiModelUsed = candidate;
        if (candidate !== model) aiFallbackModel = candidate;
        return legal;
      }
    } catch (error) {
      if (searchToken !== aiSearchToken) return null;
      aiEngineProgress = null;
      console.warn(`Stockfish (${candidate}) gagal:`, error);
      disposePlayEngine();
      syncAiProgressText();
    }
  }
  aiFallbackModel = "meel";
  return null;
}
function currentHistoryFens() {
  const replay = new ChessGame();
  replay.muteSounds = true;
  const fens = [replay.getFen()];
  for (const move of game.history) {
    replay.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotedPieceType || move.promotion || null,
    );
    fens.push(replay.getFen());
  }
  return fens;
}
async function findMeelWasmMove(level, searchToken, fen) {
  const upgrade = level === "expert-upgrade" || level === "extreme-upgrade";
  if (!upgrade) return null;
  const engine = getMeelWasmEngine();
  const timeMs = level === "expert-upgrade" ? 4000 : 6000;
  try {
    await engine.init();
    if (searchToken !== aiSearchToken) return null;
    const result = await engine.analyze(
      { fen, turn: game.turn, historyFens: currentHistoryFens() },
      { depth: 64, timeMs },
    );
    if (searchToken !== aiSearchToken) return null;
    if (!result?.bestUci) return null;
    const move = game.uciToMove(result.bestUci);
    const legal =
      move && game.generateMoves(game.turn).find((item) => game.sameMove(item, move));
    if (!legal) return null;
    game.lastSearchInfo = {
      level,
      depth: result.depth || 0,
      nodes: result.nodes || 0,
      timeMs: result.elapsedMs || timeMs,
      scoreCp: result.score ?? null,
      scoreMate: null,
      engine: "meel-wasm",
    };
    return legal;
  } catch (error) {
    if (searchToken === aiSearchToken) {
      console.warn(`MEeL WASM (${level}) gagal:`, error);
    }
    disposeMeelUpgradeEngine();
    return null;
  }
}

async function triggerAiMove(token = aiMoveGeneration) {
  if (
    token !== aiMoveGeneration ||
    game.isGameOver ||
    game.gameMode !== "ai" ||
    game.turn === aiPlayerColor
  ) {
    syncDifficultyUI();
    return;
  }
  aiThinking = true;
  syncDifficultyUI();
  const searchToken = ++aiSearchToken;
  const fen = game.getFen();
  const turn = game.turn;
  const bookMove = getOpeningBookMove(game);
  let aiDecision = bookMove;
  if (!aiDecision) {
    const model = aiFallbackModel || game.aiModel || "meel";
    const upgrade =
      game.aiDifficulty === "expert-upgrade" || game.aiDifficulty === "extreme-upgrade";
    if (model === "meel" && upgrade) {
      aiDecision = await findMeelWasmMove(game.aiDifficulty, searchToken, fen);
      if (searchToken !== aiSearchToken || token !== aiMoveGeneration) return;
      if (!aiDecision) {
        game.aiModelUsed = "meel";
        const savedLevel = game.aiDifficulty;
        game.aiDifficulty = upgrade === "expert-upgrade" ? "expert" : "extreme";
        try {
          await game.loadAi();
          if (searchToken !== aiSearchToken || token !== aiMoveGeneration) return;
          aiDecision = game.getBestMove(turn);
        } finally {
          game.aiDifficulty = savedLevel;
        }
      }
    } else if (model === "meel") {
      await game.loadAi();
      if (searchToken !== aiSearchToken || token !== aiMoveGeneration) return;
      aiDecision = game.getBestMove(turn);
    } else {
      aiDecision = await findStockfishMove(model, game.aiDifficulty, searchToken, fen, turn);
      if (searchToken !== aiSearchToken || token !== aiMoveGeneration) return;
      if (!aiDecision) {
        game.aiModelUsed = "meel";
        await game.loadAi();
        if (searchToken !== aiSearchToken || token !== aiMoveGeneration) return;
        aiDecision = game.getBestMove(turn);
      }
    }
  }
  if (searchToken !== aiSearchToken || token !== aiMoveGeneration) return;
  aiThinking = false;
  aiEngineProgress = null;
  if (aiDecision) {
    const aiTarget = game.getPiece(aiDecision.to.r, aiDecision.to.c);
    const isEnPassant = aiDecision.to && aiDecision.to.isEnPassant;
    if (aiTarget) {
      pendingCaptureSvg = SVG_PIECES[aiTarget.color + aiTarget.type] || null;
    } else if (isEnPassant) {
      const epPiece = game.getPiece(aiDecision.from.r, aiDecision.to.c);
      pendingCaptureSvg = epPiece
        ? SVG_PIECES[epPiece.color + epPiece.type] || null
        : null;
    } else {
      pendingCaptureSvg = null;
    }
    const result = game.executeMove(
      aiDecision.from.r,
      aiDecision.from.c,
      aiDecision.to.r,
      aiDecision.to.c,
    );
    if (result === "promotion") {
      const pending = game.promotionPending;
      if (pending) {
        const promResult = game.executeMove(
          pending.from.r,
          pending.from.c,
          pending.to.r,
          pending.to.c,
          "q",
        );
        game.promotionPending = null;
        renderBoard();
        updateGameStatus(
          promResult && promResult !== "promotion"
            ? promResult
            : { status: "success", check: game.isKingInCheck(aiPlayerColor) },
        );
      }
    } else {
      renderBoard();
      updateGameStatus(result);
    }
    notifyLearnMove();
    persistLastGame();
  }
  syncDifficultyUI();
}
function showPromotionModal() {
  const choices = document.getElementById("promotion-choices");
  choices.innerHTML = "";
  const options = ["q", "r", "b", "n"];
  const optionLabels = { q: "ratu", r: "benteng", b: "gajah", n: "kuda" };
  const activeColor = game.turn;
  options.forEach((opt) => {
    const btn = document.createElement("button");
    btn.className = "promo-choice";
    btn.setAttribute("aria-label", `Promosi ke ${optionLabels[opt]}`);
    btn.title = `Promosi ke ${optionLabels[opt]}`;
    btn.innerHTML = SVG_PIECES[activeColor + opt];
    btn.onclick = () => {
      const pending = game.promotionPending;
      if (pending) {
        const result = game.executeMove(
          pending.from.r,
          pending.from.c,
          pending.to.r,
          pending.to.c,
          opt,
        );
        game.promotionPending = null;
        promotionModal.classList.add("hidden");
        updateGameStatus(result);
        if (game.gameMode === "online" && !suppressNetworkSync && roomCode) {
          saveMoveAPI(roomCode, game.history[game.history.length - 1]).then(
            (d) => {
              if (d.success) lastMoveId = d.id;
              notifyGameOver(result);
            },
          );
        } else {
          notifyGameOver(result);
        }
        if (game.gameMode === "local" && !game.isGameOver) {
          localBoardFlipped = !localBoardFlipped;
          flipBoardWithAnimation();
        } else {
          renderBoard();
        }
        if (game.gameMode === "ai" && !game.isGameOver && game.turn !== aiPlayerColor)
          scheduleAiMove(800);
        notifyLearnMove();
        persistLastGame();
      }
    };
    choices.appendChild(btn);
  });
  promotionModal.classList.remove("hidden");
  syncUndoButton();
  updateActionButtons();
}
function undoBlocked() {
  return (
    game.gameMode === "online" ||
    botSetupOpen ||
    localSetupOpen ||
    (promotionModal && !promotionModal.classList.contains("hidden")) ||
    (colorPickerOverlay &&
      !colorPickerOverlay.classList.contains("hidden"))
  );
}

function availableUndoCount() {
  return undoPliesForGame({
    mode: game.gameMode,
    history: game.history,
    aiPlayerColor,
    isGameOver: game.isGameOver,
    blocked: undoBlocked(),
  });
}

function syncUndoButton() {
  const btn = document.getElementById("btn-undo");
  if (!btn) return;
  const online = game.gameMode === "online";
  const count = online ? 0 : availableUndoCount();
  const disabled = count <= 0;
  btn.classList.toggle("hidden", online);
  btn.disabled = disabled;
  btn.setAttribute("aria-disabled", disabled ? "true" : "false");
  let title = "Urungkan langkah terakhir";
  if (game.isGameOver) {
    title = "Urungkan tidak tersedia setelah permainan selesai";
  } else if (disabled) {
    title = undoBlocked()
      ? "Urungkan langkah terakhir"
      : "Belum ada langkah untuk diurungkan";
  } else if (game.gameMode === "ai") {
    title =
      count === 2
        ? "Urungkan langkah Anda dan balasan bot"
        : "Batalkan balasan bot dan urungkan langkah Anda";
  }
  btn.title = title;
  btn.setAttribute("aria-label", title);
}

function undoLastMove() {
  const count = availableUndoCount();
  if (count <= 0) return false;
  const wasThinking = aiThinking || !!aiMoveTimer;
  cancelPendingAi();
  if (wasThinking) disposePlayEngine();
  cleanupDragArtifacts();
  if (promotionModal && !promotionModal.classList.contains("hidden")) {
    promotionModal.classList.add("hidden");
    game.promotionPending = null;
  }
  const result = applyUndo(game, count);
  if (!result.ok) return false;
  lastGameResult = null;
  game.activeSquare = null;
  game.validMoves = [];
  game.lastMoveType = null;
  game.lastCapturedPiece = null;
  pendingCaptureSvg = null;
  suppressBoardClickUntil = 0;
  if (game.gameMode === "local") {
    localBoardFlipped = game.turn === "b";
  }
  if (game.history.length === 0) {
    clearLastGame();
    lastGameSnapshot = null;
    refreshLoadLastGameButton();
  } else {
    persistLastGame();
  }
  learnStartToken += 1;
  stopLearn({ dispose: true });
  learnState = null;
  learnMarker = null;
  if (
    game.gameMode !== "online" &&
    !game.isGameOver &&
    (learnLocked ? learnSessionEnabled : learnEnabled)
  ) {
    void startLearnForGame();
  } else {
    renderLearnPanel(null);
  }
  renderBoard();
  updateGameStatus(null);
  return true;
}

function updateGameStatus(result) {
  const capturedWhiteEl = document.getElementById("captured-white");
  const capturedBlackEl = document.getElementById("captured-black");
  if (capturedWhiteEl) {
    capturedWhiteEl.innerHTML = game.captured.w
      .map(
        (p) =>
          `<span class="inline-flex items-center" title="Bidak hitam yang ditangkap Putih">${SVG_PIECES["b" + p] || ""}</span>`,
      )
      .join("");
  }
  if (capturedBlackEl) {
    capturedBlackEl.innerHTML = game.captured.b
      .map(
        (p) =>
          `<span class="inline-flex items-center" title="Bidak putih yang ditangkap Hitam">${SVG_PIECES["w" + p] || ""}</span>`,
      )
      .join("");
  }
  const whiteMaterial = game.captured.w.reduce(
    (sum, p) => sum + (PIECE_VALUES[p] || 0),
    0,
  );
  const blackMaterial = game.captured.b.reduce(
    (sum, p) => sum + (PIECE_VALUES[p] || 0),
    0,
  );
  const materialDiff = whiteMaterial - blackMaterial;
  const materialWhiteEl = document.getElementById("material-white");
  const materialBlackEl = document.getElementById("material-black");
  if (materialWhiteEl) {
    materialWhiteEl.innerText = materialDiff > 0 ? `+${materialDiff}` : "";
    materialWhiteEl.classList.toggle("hidden", materialDiff <= 0);
  }
  if (materialBlackEl) {
    materialBlackEl.innerText = materialDiff < 0 ? `+${-materialDiff}` : "";
    materialBlackEl.classList.toggle("hidden", materialDiff >= 0);
  }
  moveHistoryList.innerHTML = "";
  const placeholder = document.getElementById("no-moves-placeholder");
  if (game.history.length === 0) placeholder.classList.remove("hidden");
  else {
    placeholder.classList.add("hidden");
    const lastMoveIdx = game.history.length - 1;
    for (let i = 0; i < game.history.length; i += 2) {
      const wMove = game.history[i]?.algebraic || "";
      const bMove = game.history[i + 1]?.algebraic || "";
      const moveNum = Math.floor(i / 2) + 1;
      const isCurrent = i === lastMoveIdx || i + 1 === lastMoveIdx;
      const rowClass = isCurrent ? "history-row is-current" : "history-row";
      moveHistoryList.innerHTML += `
        <tr class="${rowClass}">
          <td class="history-num">${moveNum}.</td>
          <td class="history-move ${i === lastMoveIdx ? "is-current" : ""}">${wMove}</td>
          <td class="history-move ${i + 1 === lastMoveIdx ? "is-current" : ""}">${bMove}</td>
        </tr>`;
    }
    const container = document.getElementById("move-history-container");
    container.scrollTop = container.scrollHeight;
  }
  document
    .getElementById("check-alert-white")
    .classList.toggle("hidden", !game.isKingInCheck("w"));
  document
    .getElementById("check-alert-black")
    .classList.toggle("hidden", !game.isKingInCheck("b"));
  if (
    result &&
    (result.status === "checkmate" ||
      result.status === "stalemate" ||
      result.status === "resign" ||
      result.status === "disconnect" ||
      result.status === "gameover" ||
      result.status === "draw")
  ) {
    if (
      (result.status === "stalemate" || result.reason === "stalemate") &&
      result.side !== "w" &&
      result.side !== "b"
    ) {
      result = { ...result, side: game.turn };
    }
    const alreadyOver = !!lastGameResult;
    lastGameResult = result;
    game.isGameOver = true;
    refreshLoadLastGameButton();
    renderLearnPanel(learnState);
    const winnerName = result.winner === "w" ? "Putih" : "Hitam";
    let overMessage = "Remis (buntu)!";
    if (result.status === "checkmate")
      overMessage = `${winnerName} menang (Skakmat)!`;
    else if (result.status === "resign")
      overMessage = `${winnerName} menang (Lawan menyerah)!`;
    else if (result.status === "disconnect")
      overMessage = `${winnerName} menang (Lawan terputus)!`;
    else if (result.status === "gameover")
      overMessage =
        result.reason === "stalemate"
          ? "Remis (buntu)!"
          : `${winnerName} menang (Skakmat)!`;
    else if (result.status === "draw")
      overMessage = `Remis (${DRAW_REASONS[result.reason] || result.reason || "Kesepakatan"})!`;
    else if (result.reason) overMessage = `Remis (${result.reason})!`;
    const overTitle =
      result.status === "checkmate"
        ? "Skakmat"
        : result.status === "resign"
          ? "Menyerah"
          : result.status === "disconnect"
            ? "Terputus"
            : result.status === "draw" || result.status === "stalemate"
              ? "Remis"
              : result.reason === "stalemate"
                ? "Remis"
                : "Skakmat";
    document.getElementById("game-over-title").innerText = overTitle;
    document.getElementById("game-over-result").innerText = overMessage;
    if (!alreadyOver) {
      const coach = document.getElementById("game-over-coach");
      if (coach) coach.innerText = "Mari tinjau momen kunci permainan ini.";
      const quickStats = document.getElementById("review-quick-stats");
      if (quickStats) quickStats.classList.add("hidden");
      if (game.gameMode !== "online") void saveFinishedGame(result);
    }
    const overlay = document.getElementById("game-over-overlay");
    overlay.classList.remove("hidden");
    setTimeout(() => overlay.classList.remove("opacity-0"), 50);
    const historyOverlayBtn = document.getElementById("btn-history-overlay");
    if (historyOverlayBtn) {
      historyOverlayBtn.classList.toggle("hidden", game.gameMode === "online");
    }
    const badge = document.getElementById("game-status-badge");
    badge.className = "chess-badge chess-badge--over";
    badge.innerText = "Selesai";

    if (opponentOfflineModalOpen) {
      opponentOfflineModalOpen = false;
      window.Swal.close();
    }

    const restartOverlayBtn = document.getElementById("btn-restart-overlay");
    const restartOverlayLabel = document.getElementById("restart-overlay-label");
    const rematchActions = document.getElementById("rematch-actions");
    const exitGameBtn = document.getElementById("btn-exit-game");
    if (restartOverlayBtn)
      restartOverlayBtn.classList.toggle("hidden", game.gameMode === "online");
    if (restartOverlayLabel)
      restartOverlayLabel.innerText =
        game.gameMode === "ai" ? "Bot Baru" : "Main Baru";
    if (rematchActions) rematchActions.classList.remove("hidden");
    if (exitGameBtn)
      exitGameBtn.classList.toggle("hidden", game.gameMode !== "online");
    updateRematchButton();
  }
  const indText = document.getElementById("turn-indicator-text");
  const stripWhite = document.getElementById("player-strip-white");
  const stripBlack = document.getElementById("player-strip-black");
  const activeTurn = !game.isGameOver;
  if (stripWhite)
    stripWhite.classList.toggle("is-turn", activeTurn && game.turn === "w");
  if (stripBlack)
    stripBlack.classList.toggle("is-turn", activeTurn && game.turn === "b");
  if (indText) {
    if (localSetupOpen) {
      indText.innerText = "Isi nama pemain lalu tekan Mulai";
    } else if (botSetupOpen) {
      indText.innerText = "Pilih model, warna, dan kesulitan, lalu tekan Mulai";
    } else if (game.isGameOver) {
      indText.innerText = "Permainan selesai";
    } else if (game.turn === "w") {
      if (game.gameMode === "ai")
        indText.innerText =
          aiPlayerColor === "w"
            ? "Giliran Anda (Putih)"
            : "Lawan Komputer (AI) sedang berpikir...";
      else if (game.gameMode === "online") {
        if (myColor === "w") indText.innerText = "Giliran Anda (Putih)";
        else if (myColor === "b")
          indText.innerText = "Menunggu lawan (Giliran Putih)...";
        else indText.innerText = "Pilih warna untuk memulai";
      } else indText.innerText = "Giliran Putih";
    } else {
      if (game.gameMode === "ai")
        indText.innerText =
          aiPlayerColor === "b"
            ? "Giliran Anda (Hitam)"
            : "Lawan Komputer (AI) sedang berpikir...";
      else if (game.gameMode === "online") {
        if (myColor === "b") indText.innerText = "Giliran Anda (Hitam)";
        else if (myColor === "w")
          indText.innerText = "Menunggu lawan (Giliran Hitam)...";
        else indText.innerText = "Pilih warna untuk memulai";
      } else indText.innerText = "Giliran Hitam";
    }
  }
  syncPlayerLabels();
  syncNavDrawerState();
  updateActionButtons();
  syncDifficultyUI();
  syncUndoButton();
}

function isStockfishFullUnavailable() {
  return Boolean(
    fullModelStatus &&
      fullModelStatus.available !== true &&
      fullModelStatus.cached !== true,
  );
}

async function refreshStockfishFullAvailability(force = false) {
  if (fullModelCheckPromise) {
    if (!force) return fullModelCheckPromise;
    while (fullModelCheckPromise) {
      await fullModelCheckPromise.catch(() => {});
    }
  }
  const promise = getEngineCacheStatus("stockfish-full", { force })
    .then((status) => {
      fullModelStatus = status;
      if (isStockfishFullUnavailable() && aiSelectedModel === "stockfish") {
        aiSelectedModel = "stockfish-lite";
        if (!BOT_MODELS[aiSelectedModel].levels.includes(aiSelectedDifficulty)) {
          aiSelectedDifficulty = "expert";
        }
      }
      syncDifficultyUI();
      syncLearnEngineUI();
      return status;
    })
    .catch(() => {
      fullModelStatus = {
        supported: false,
        cached: false,
        available: false,
        source: "unavailable",
        totalBytes: 0,
      };
      syncDifficultyUI();
      syncLearnEngineUI();
      return fullModelStatus;
    })
    .finally(() => {
      if (fullModelCheckPromise === promise) fullModelCheckPromise = null;
    });
  fullModelCheckPromise = promise;
  return promise;
}

function syncDifficultyUI() {
  const buttons = document.querySelectorAll("[data-level]");
  const locked =
    game.gameMode === "ai" &&
    !game.isGameOver &&
    !botSetupOpen &&
    (game.history.length > 0 || aiThinking);
  const activeModel = activeBotModel();
  const modelConfig = BOT_MODELS[activeModel] || BOT_MODELS.meel;
  const activeDifficulty = botSetupOpen ? aiSelectedDifficulty : game.aiDifficulty;
  buttons.forEach((btn) => {
    const level = btn.dataset.level;
    const available = modelConfig.levels.includes(level);
    const active = available && level === activeDifficulty;
    const label = difficultyLabel(level, activeModel);
    btn.textContent = label;
    btn.classList.toggle("hidden", !available);
    btn.classList.toggle("is-active", active);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
    btn.disabled = locked || !available;
    btn.setAttribute("aria-disabled", locked || !available ? "true" : "false");
    btn.title = locked
      ? `Tingkat kesulitan terkunci sampai permainan selesai (${difficultyMetaLabel(level, activeModel)})`
      : `Tingkat kesulitan AI: ${difficultyMetaLabel(level, activeModel)}`;
  });
  document.querySelectorAll("[data-level-group]").forEach((group) => {
    group.classList.toggle(
      "hidden",
      !group.querySelector("[data-level]:not(.hidden)"),
    );
  });
  const fullUnavailable = isStockfishFullUnavailable();
  document.querySelectorAll("[data-bot-model]").forEach((btn) => {
    const model = btn.dataset.botModel;
    const active = model === activeModel;
    const unavailable = model === "stockfish" && fullUnavailable;
    btn.classList.toggle("is-active", active);
    btn.classList.toggle("is-unavailable", unavailable);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
    btn.disabled = locked || unavailable;
    btn.setAttribute(
      "aria-disabled",
      locked || unavailable ? "true" : "false",
    );
    btn.title = unavailable
      ? "Stockfish Full tidak tersedia dari aset lokal maupun unduhan on-demand"
      : locked
        ? `Model bot terkunci sampai permainan selesai (${botModelLabel(model)})`
        : model === "stockfish"
          ? "Pilih Stockfish Full (aset lokal/unduhan on-demand sekitar 95 MB)"
          : `Pilih model bot: ${botModelLabel(model)}`;
  });
  document.querySelectorAll("[data-ai-color]").forEach((btn) => {
    const color = btn.dataset.aiColor === "b" ? "b" : "w";
    const active = color === aiSelectedColor;
    const label = color === "w" ? "Putih" : "Hitam";
    const disabled = locked || game.gameMode !== "ai";
    btn.classList.toggle("is-active", active);
    btn.setAttribute("aria-pressed", active ? "true" : "false");
    btn.disabled = disabled;
    btn.setAttribute("aria-disabled", disabled ? "true" : "false");
    btn.title = locked
      ? `Pilihan warna terkunci sampai permainan selesai (${label})`
      : `Mulai sebagai bidak ${label}`;
  });
  const startBtn = document.getElementById("btn-start-ai");
  if (startBtn) {
    const fullPending =
      aiSelectedModel === "stockfish" &&
      fullModelStatus &&
      !fullModelStatus.available &&
      !fullModelStatus.cached;
    const disabled =
      locked || game.gameMode !== "ai" || botStartBusy || fullPending;
    startBtn.disabled = disabled;
    startBtn.setAttribute("aria-disabled", disabled ? "true" : "false");
    startBtn.title = botStartBusy
      ? "Memeriksa ketersediaan Stockfish Full..."
      : fullPending
        ? "Stockfish Full tidak tersedia; pilih Stockfish Lite atau MEeL"
        : locked
          ? "Mulai terkunci sampai permainan selesai"
          : `Mulai permainan sebagai ${aiSelectedColor === "w" ? "Putih" : "Hitam"}`;
  }
}

function updateActionButtons() {
  const offerBtn = document.getElementById("btn-offer-draw");
  const resignBtn = document.getElementById("btn-resign");
  if (!offerBtn || !resignBtn) return;
  const online = game.gameMode === "online";

  const waiting =
    online &&
    colorPickerOverlay &&
    !colorPickerOverlay.classList.contains("hidden");
  const setupOpen =
    !online &&
    (botSetupOpen ||
      localSetupOpen ||
      (colorPickerOverlay &&
        !colorPickerOverlay.classList.contains("hidden")) ||
      (promotionModal && !promotionModal.classList.contains("hidden")));
  const myTurn = online && !!myColor && game.turn === myColor && !game.isGameOver;

  const showActions = online
    ? online && opponentJoined && game.history.length > 0 && !game.isGameOver
    : !game.isGameOver && !setupOpen && game.history.length > 0;
  const actionsCard = document.getElementById("game-actions-card");
  if (actionsCard) actionsCard.classList.toggle("hidden", !showActions);

  const offerVisible = showActions && online && myTurn && !waiting;
  offerBtn.classList.toggle("hidden", !offerVisible);
  offerBtn.disabled = !myTurn || drawOfferPending || drawModalShown || waiting;
  offerBtn.innerText = drawOfferPending ? "Menunggu jawaban..." : "Tawarkan Remis";
  resignBtn.classList.toggle("hidden", !showActions);

  resignBtn.classList.toggle("col-span-2", showActions && !offerVisible);
  resignBtn.disabled = online
    ? !roomCode || game.isGameOver || waiting
    : game.isGameOver || setupOpen;
}

function handleGameEvent(payload, silent = false) {
  const type = payload.type;
  const color = payload.color;
  const isSelf = color === myColor;

  if (type === "resign") {
    if (!silent && isSelf) return null;
    return { status: "resign", winner: color === "w" ? "b" : "w" };
  }
  if (type === "disconnect") {
    if (!silent && isSelf) return null;
    return { status: "disconnect", winner: color === "w" ? "b" : "w" };
  }
  if (type === "game_over") {

    if (!silent && isSelf) return null;
    return {
      status: "gameover",
      winner: color === "w" ? "b" : "w",
      reason: payload.reason || null,
    };
  }
  if (type === "draw_offer") {
    if (isSelf) return null;
    if (!silent && !drawModalShown && !game.isGameOver) showDrawOfferModal();
    return null;
  }
  if (type === "draw_accept") {
    if (!silent && isSelf) return null;
    return { status: "draw", reason: "Agreement" };
  }
  if (type === "draw_decline") {
    if (!isSelf) {
      drawOfferPending = false;
      updateActionButtons();

      if (!silent) {
        window.meelAlert({
          title: "Tawaran Remis Ditolak",
          text: "Lawan menolak tawaran remis Anda.",
          icon: "warning",
        });
      }
    }
    return null;
  }
  if (type === "rematch_offer") {
    if (isSelf) {

      if (silent) {
        rematchOfferPending = true;
        updateRematchButton();
        startRematchTimeout();
      }
      return null;
    }
    if (!silent && !rematchModalShown && game.isGameOver) showRematchModal();
    return null;
  }
  if (type === "rematch_accept") {
    if (!silent && isSelf) return null;
    startRematch();
    return null;
  }
  if (type === "rematch_decline") {
    if (isSelf) {

      rematchOfferPending = false;
      updateRematchButton();
      return null;
    }
    if (rematchOfferPending) {

      showRematchRejectedThenExit(
        "Lawan menolak tawaran tanding ulang Anda.",
        "Tawaran Tanding Ulang Ditolak",
        "warning",
      );
    } else {

      showRematchRejectedThenExit();
    }
    return null;
  }
  return null;
}
function showDrawOfferModal() {
  if (drawModalShown || game.isGameOver) return;
  drawModalShown = true;
  updateActionButtons();
  chessDialog({
    title: "Tawaran Remis",
    html: "Lawan menawarkan remis.<br>Terima tawaran remis?",
    icon: "question",
    showCancelButton: true,
    confirmButtonText: "TERIMA",
    cancelButtonText: "TOLAK",
    allowOutsideClick: false,
    allowEscapeKey: false,
  }).then((result) => {
    drawModalShown = false;
    updateActionButtons();
    if (result.isConfirmed) {
      sendGameActionAPI(roomCode, "draw_accept").then((d) => {
        if (d.success) {
          game.isGameOver = true;
          updateGameStatus({ status: "draw", reason: "Agreement" });
        } else {
          window.meelAlert({
            title: "Gagal",
            text: d.message || "Gagal menerima tawaran remis.",
            icon: "error",
          });
        }
      });
    } else if (result.dismiss === window.Swal.DismissReason.cancel) {
      sendGameActionAPI(roomCode, "draw_decline").then(() => {});
    }
  });
}
function handleOfferDraw() {
  if (game.gameMode !== "online" || !roomCode || game.isGameOver) return;
  if (
    colorPickerOverlay &&
    !colorPickerOverlay.classList.contains("hidden")
  )
    return;
  if (game.turn !== myColor) {
    window.meelAlert({
      title: "Bukan Giliran",
      text: "Anda hanya dapat menawarkan remis saat giliran Anda.",
      icon: "warning",
    });
    return;
  }
  sendGameActionAPI(roomCode, "draw_offer").then((d) => {
    if (!d.success) {
      window.meelAlert({
        title: "Gagal",
        text: d.message || "Gagal menawarkan remis.",
        icon: "error",
      });
      return;
    }
    drawOfferPending = true;
    updateActionButtons();
  });
}
function handleResign() {
  if (game.isGameOver) return;
  if (
    botSetupOpen ||
    localSetupOpen ||
    (colorPickerOverlay &&
      !colorPickerOverlay.classList.contains("hidden")) ||
    (promotionModal && !promotionModal.classList.contains("hidden"))
  )
    return;
  if (game.gameMode === "online") {
    if (!roomCode) return;
    window
      .meelConfirm({
        title: "Menyerah?",
        text: "Apakah Anda yakin ingin menyerah? Lawan akan dinyatakan menang.",
        confirmButtonText: "MENYERAH",
      })
      .then((isConfirmed) => {
        if (!isConfirmed) return;
        sendGameActionAPI(roomCode, "resign").then((d) => {
          if (!d.success) {
            window.meelAlert({
              title: "Gagal",
              text: d.message || "Gagal menyerah.",
              icon: "error",
            });
            return;
          }
          game.isGameOver = true;
          updateGameStatus({ status: "resign", winner: myColor === "w" ? "b" : "w" });
        });
      });
    return;
  }
  if (game.gameMode !== "local" && game.gameMode !== "ai") return;
  const resignColor = game.gameMode === "ai" ? aiPlayerColor : game.turn;
  const winner = resignColor === "w" ? "b" : "w";
  let text = "Apakah Anda yakin ingin menyerah? Lawan akan dinyatakan menang.";
  if (game.gameMode === "local") {
    const loserName = resignColor === "w" ? localWhiteName : localBlackName;
    const winnerName = winner === "w" ? localWhiteName : localBlackName;
    text = `${loserName} (${sideLabel(resignColor)}) akan menyerah. ${winnerName} dinyatakan menang.`;
  }
  window
    .meelConfirm({
      title: "Menyerah?",
      text,
      confirmButtonText: "MENYERAH",
    })
    .then((isConfirmed) => {
      if (!isConfirmed || game.isGameOver) return;
      const wasThinking =
        game.gameMode === "ai" && (aiThinking || !!aiMoveTimer);
      cancelPendingAi();
      if (wasThinking) disposePlayEngine();
      game.isGameOver = true;
      updateGameStatus({ status: "resign", winner });
      persistLastGame();
    });
}

function updateRematchButton() {
  const btn = document.getElementById("btn-rematch");
  const exitBtn = document.getElementById("btn-exit-game");
  if (btn) {
    btn.disabled = rematchOfferPending || rematchModalShown || rematchLeaving;
    btn.innerText = rematchOfferPending ? "Menunggu jawaban..." : "Tanding Ulang";
  }
  if (exitBtn) exitBtn.disabled = rematchLeaving;
}
function startRematch() {
  clearRematchTimeout();
  rematchOfferPending = false;
  rematchModalShown = false;
  restartGame();
}

function clearRematchTimeout() {
  if (rematchTimeoutTimer) {
    clearTimeout(rematchTimeoutTimer);
    rematchTimeoutTimer = null;
  }
}
function startRematchTimeout() {
  clearRematchTimeout();
  rematchTimeoutTimer = setTimeout(async () => {
    rematchTimeoutTimer = null;

    try {
      const d = roomCode
        ? await sendGameActionAPI(roomCode, "rematch_decline")
        : null;
      if (d && !d.success) {
        rematchOfferPending = false;
        updateRematchButton();
        return;
      }
    } catch {
      rematchOfferPending = false;
      updateRematchButton();
      return;
    }
    rematchOfferPending = false;
    showRematchRejectedThenExit("Lawan tidak menjawab tawaran tanding ulang.");
  }, REMATCH_WAIT_MS);
}
function showRematchModal() {
  if (rematchModalShown || !game.isGameOver) return;
  rematchModalShown = true;
  updateRematchButton();
  chessDialog({
    title: "Tawaran Tanding Ulang",
    html: "Lawan mengajukan tanding ulang.<br>Terima tawaran tersebut?",
    icon: "question",
    showCancelButton: true,
    confirmButtonText: "TERIMA",
    cancelButtonText: "TOLAK",
    allowOutsideClick: false,
    allowEscapeKey: false,
  }).then((result) => {
    rematchModalShown = false;
    updateRematchButton();
    if (result.isConfirmed) {
      sendGameActionAPI(roomCode, "rematch_accept")
        .then((d) => {
          if (d && d.success) {
            startRematch();
            return;
          }
          if (d && d.opponent_gone) {

            showRematchRejectedThenExit(
              "Lawan sudah keluar dari permainan.",
              "Lawan Keluar",
              "warning",
            );
            return;
          }
          if (d && d.message === "Tidak ada tawaran tanding ulang yang menunggu.") {

            showRematchRejectedThenExit();
            return;
          }

          showRematchModal();
        })
        .catch(() => {
          showRematchModal();
        });
    } else if (result.dismiss === window.Swal.DismissReason.cancel) {
      sendGameActionAPI(roomCode, "rematch_decline").then(() => {});
      exitToLocalMode();
    }
  });
}
function handleRematch() {
  if (!game.isGameOver) return;
  if (game.gameMode !== "online") {
    restartGame();
    return;
  }
  if (!roomCode) return;
  if (rematchOfferPending || rematchModalShown || rematchLeaving) return;
  sendGameActionAPI(roomCode, "rematch_offer").then((d) => {
    if (!d.success) {
      if (d.opponent_gone) {

        showRematchRejectedThenExit(
          "Lawan sudah keluar dari permainan.",
          "Lawan Keluar",
          "warning",
        );
        return;
      }
      window.meelAlert({
        title: "Gagal",
        text: d.message || "Gagal menawarkan tanding ulang.",
        icon: "error",
      });
      return;
    }
    rematchOfferPending = true;
    updateRematchButton();
    startRematchTimeout();
  });
}
function handleExitGame() {
  if (game.gameMode !== "online" || rematchLeaving) return;
  rematchLeaving = true;
  updateRematchButton();
  clearRematchTimeout();

  exitToLocalMode();
}
function showRematchRejectedThenExit(
  message = "Permainan telah diakhiri.",
  title = "Selesai",
  icon = "info",
) {
  rematchOfferPending = false;
  rematchModalShown = false;
  rematchLeaving = true;
  clearRematchTimeout();
  updateRematchButton();
  if (window.Swal) window.Swal.close();
  chessDialog({
    title,
    html: `${message}<br>Kembali ke mode <b>Lawan Teman</b> dalam 5 detik...`,
    icon,
    timer: 5000,
    timerProgressBar: true,
    showConfirmButton: false,
    allowOutsideClick: false,
    allowEscapeKey: false,
  });
  setTimeout(() => {
    if (game.gameMode === "online") exitToLocalMode();
  }, 5000);
}
function exitToLocalMode() {
  if (typeof exitToLocalModeFn === "function") exitToLocalModeFn();
}

function handleOpponentStatus(online) {
  if (game.gameMode !== "online" || !roomCode || game.isGameOver) return;
  if (online === opponentOnline) return;
  if (online) {

    opponentOnline = true;
    opponentOfflineNotified = false;
    opponentOfflineNextPromptAt = 0;
    if (opponentOfflineModalOpen) {
      opponentOfflineModalOpen = false;
      window.Swal.close();
    }
    window.meelAlert({
      title: "Lawan Kembali",
      text: "Lawan telah terhubung kembali. Permainan berlanjut.",
      icon: "success",
    });
  } else {
    opponentOnline = false;
    if (!opponentOfflineNotified || Date.now() >= opponentOfflineNextPromptAt) {
      opponentOfflineNotified = true;
      opponentOfflineNextPromptAt = 0;
      showOpponentOfflineModal();
    }
  }
}
function showOpponentOfflineModal() {
  if (opponentOfflineModalOpen || game.isGameOver) return;
  opponentOfflineModalOpen = true;
  chessDialog({
    title: "Lawan Terputus",
    html: "Lawan kehilangan koneksi.<br>Anda dapat <b>mengklaim kemenangan</b> atau menunggu lawan kembali.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "KLAIM KEMENANGAN",
    cancelButtonText: "TUNGGU",
    allowOutsideClick: false,
    allowEscapeKey: false,
  }).then((result) => {
    opponentOfflineModalOpen = false;
    if (result.isConfirmed) {
      claimDisconnectWin();
    } else if (result.dismiss === window.Swal.DismissReason.cancel) {

      opponentOfflineNotified = true;
      opponentOfflineNextPromptAt = Date.now() + 60000;
    }
  });
}
function claimDisconnectWin() {
  if (!roomCode || game.isGameOver) return;
  sendGameActionAPI(roomCode, "disconnect_win").then((d) => {
    if (!d.success) {
      window.meelAlert({
        title: "Tidak Dapat Mengklaim",
        text: d.message || "Gagal mengklaim kemenangan.",
        icon: "error",
      });

      opponentOfflineNotified = false;
      opponentOfflineNextPromptAt = Date.now() + 30000;
      return;
    }
    game.isGameOver = true;
    opponentOnline = true;
    opponentOfflineNotified = false;
    updateGameStatus({ status: "disconnect", winner: myColor });
  });
}

function notifyGameOver(result) {
  if (game.gameMode !== "online" || !roomCode) return;
  if (!result || (result.status !== "checkmate" && result.status !== "stalemate"))
    return;
  if (gameOverEventSent) return;
  gameOverEventSent = true;

  const loser = game.turn;
  sendGameActionAPI(roomCode, "game_over", {
    color: loser,
    reason: result.status === "checkmate" ? "checkmate" : "stalemate",
  })
    .then((d) => {

      if (d && !d.success && d.message !== "Permainan sudah berakhir.") {
        gameOverEventSent = false;
      }
    })
    .catch(() => {
      gameOverEventSent = false;
    });
}
function restartGame(options = {}) {
  if (aiMoveTimer) {
    clearTimeout(aiMoveTimer);
    aiMoveTimer = null;
  }
  cancelPendingAi();
  disposePlayEngine();
  game.aiModelUsed = null;
  aiFallbackModel = null;
  lastGameResult = null;
  if (learnReviewTimer) {
    clearTimeout(learnReviewTimer);
    learnReviewTimer = null;
    void persistLearnReviewNow();
  }
  stopLearn({ dispose: true });
  resetLens();
  hideBotSetup(true);
  hideLocalSetup(true);
  if (game.gameMode === "ai") aiSelectedColor = aiPlayerColor;
  game.reset();
  currentGameId = game.gameMode === "online" ? null : newId();
  currentGameStartedAt = Date.now();
  currentGameSaved = false;
  gameSavePromise = null;
  updateSaveStatus("", "");
  learnStartToken += 1;
  stopLearn({ dispose: true });
  learnState = null;
  learnMarker = null;
  const online = game.gameMode === "online";
  const started = options.started === true && !online;
  learnLocked = online ? false : started;
  learnSessionEnabled = online ? false : started ? learnEnabled === true : false;
  localBoardFlipped = false;
  manualBoardFlipped = false;
  drawOfferPending = false;
  drawModalShown = false;
  rematchOfferPending = false;
  rematchModalShown = false;
  rematchLeaving = false;
  clearRematchTimeout();
  opponentOnline = true;
  opponentOfflineNotified = false;
  opponentOfflineNextPromptAt = 0;
  opponentOfflineModalOpen = false;
  gameOverEventSent = false;
  const overlay = document.getElementById("game-over-overlay");
  overlay.classList.add("opacity-0");
  setTimeout(() => overlay.classList.add("hidden"), 300);
  const badge = document.getElementById("game-status-badge");
  badge.className =
    game.gameMode === "online"
      ? "chess-badge chess-badge--online"
      : "chess-badge chess-badge--active";
  badge.innerText = game.gameMode === "online" ? "Online" : "Berlangsung";
  const btnRestart = document.getElementById("btn-restart");
  if (btnRestart) {
    if (game.gameMode === "online") {
      btnRestart.classList.add("hidden");
    } else {
      btnRestart.classList.remove("hidden");
    }
  }
  renderBoard();
  updateGameStatus(null);
  renderLearnPanel(null);
  const effectiveLearn = learnLocked ? learnSessionEnabled : learnEnabled;
  if (!online && effectiveLearn && !game.isGameOver) startLearnForGame();
  else clearLearn();
  refreshLoadLastGameButton();
  if (game.gameMode === "local" && options.localSetup !== false) {
    showLocalSetup();
  }
  if (game.gameMode === "ai" && !game.isGameOver && game.turn !== aiPlayerColor)
    scheduleAiMove(500);
}

document.addEventListener("visibilitychange", () => {
  learnVisible = !document.hidden;
  const enabled = learnLocked ? learnSessionEnabled : learnEnabled;
  if (game.gameMode === "online" || !enabled) return;
  if (learnVisible && !game.isGameOver) {
    if (hasLearnData()) resumeLearn(game);
    else startLearnForGame();
  } else {
    pauseLearn();
  }
});

document.addEventListener("DOMContentLoaded", () => {
  const onlineBtn = document.getElementById("mode-vs-online");
  const btnLocal = document.getElementById("mode-vs-local");
  const btnAi = document.getElementById("mode-vs-ai");
  const panel = document.getElementById("multiplayer-panel");
  const boot = window.MEEL_CHESS_BOOT || {};
  const bootLoggedIn = !!boot.loggedIn;
  lastGameSnapshot = loadLastGame();
  if (lastGameSnapshot?.mode === "local" && lastGameSnapshot.players) {
    localWhiteName = normalizePlayerName(lastGameSnapshot.players.w, "Pemain 1");
    localBlackName = normalizePlayerName(lastGameSnapshot.players.b, "Pemain 2");
  }
  if (boot.difficulty && DIFFICULTY_LABELS[boot.difficulty]) {
    game.aiDifficulty = boot.difficulty;
  }
  game.aiModel = "meel";
  aiSelectedModel = game.aiModel;

  function confirmSwitchMode(proceed) {
    if (game.history.length > 0 && !game.isGameOver) {
      window
        .meelConfirm({
          title: "Permainan Sedang Berjalan",
          text: "Permainan sedang berjalan. Berpindah mode akan menghapus permainan saat ini.",
          confirmButtonText: "LANJUT",
          cancelButtonText: "BATAL",
        })
        .then((isConfirmed) => {
          if (isConfirmed) proceed();
        });
    } else {
      proceed();
    }
  }

  function confirmExitMultiplayer(proceed, html) {
    const message = String(
      html ||
        "Anda akan kembali ke mode Lawan Teman. Permainan saat ini akan berakhir.",
    ).replace(/<[^>]*>/g, "");
    window
      .meelConfirm({
        title: "Keluar dari Mode Multiplayer?",
        text: message,
        confirmButtonText: "KELUAR",
        cancelButtonText: "BATAL",
      })
      .then((isConfirmed) => {
        if (isConfirmed) proceed();
      });
  }

  function markModeButton(btn) {
    resetAllModes();
    if (!btn) return;
    btn.classList.add("is-active");
    btn.setAttribute("aria-pressed", "true");
  }

  function showLoginRequired() {
    window
      .meelConfirm({
        title: "Perlu Login",
        text: "Mode Multiplayer LAN memerlukan akun MEeL. Silakan masuk untuk membuat atau bergabung ke room.",
        icon: "info",
        confirmButtonText: "KE LOGIN",
        cancelButtonText: "BATAL",
      })
      .then((isConfirmed) => {
        if (isConfirmed) window.location.href = "../../auth/login.php";
      });
  }

  function enterOnlineMode() {
    if (roomStatusTimer) {
      clearInterval(roomStatusTimer);
      roomStatusTimer = null;
    }
    stopPolling();
    roomCode = null;
    myColor = null;
    lastMoveId = 0;
    suppressNetworkSync = false;
    opponentJoined = false;
    game.gameMode = "online";
    markModeButton(onlineBtn);
    if (panel) panel.classList.remove("hidden");
    updateRoomUI();
    restartGame();
    showColorPicker();
  }

  if (onlineBtn) {
    onlineBtn.addEventListener("click", () => {
      if (game.gameMode === "online") return;
      if (!bootLoggedIn) {
        showLoginRequired();
        return;
      }
      confirmSwitchMode(() => {
        window
          .meelConfirm({
            title: "Mode Multiplayer",
            text: "Bermain dengan pemain lain memerlukan akun login. Anda akan membuat atau bergabung ke room menggunakan Kode Room yang dibagikan.",
            icon: "info",
            confirmButtonText: "LANJUT",
            cancelButtonText: "BATAL",
          })
          .then((isConfirmed) => {
            if (isConfirmed) enterOnlineMode();
          });
      });
    });
  }

  function highlightLocalModeButton() {
    markModeButton(btnLocal);
  }

  function enterLocalMode() {
    if (game.gameMode === "online") stopOnlineSession();
    game.gameMode = "local";
    highlightLocalModeButton();
    updateRoomUI();
    restartGame();
  }

  if (btnLocal) {
    btnLocal.addEventListener("click", () => {
      if (game.gameMode === "local") return;
      confirmSwitchMode(enterLocalMode);
    });
  }

  function enterAiMode(showSetup = false) {
    if (game.gameMode === "online") stopOnlineSession();
    game.gameMode = "ai";
    markModeButton(btnAi);
    aiSelectedColor = aiPlayerColor;
    updateRoomUI();
    restartGame({ started: !showSetup });
    if (showSetup) showBotSetup();
  }

  if (btnAi) {
    btnAi.addEventListener("click", () => {
      if (game.gameMode === "ai") return;
      confirmSwitchMode(() => enterAiMode(true));
    });
  }

  async function createRoom() {
    if (roomStatusTimer) {
      clearInterval(roomStatusTimer);
      roomStatusTimer = null;
    }
    stopPolling();
    const data = await createRoomAPI();
    if (!data.success) {
      window.meelAlert({
        title: "Gagal",
        text: data.message || "Gagal membuat room.",
        icon: "error",
      });
      return;
    }
    roomCode = data.room;
    myColor = "w";
    lastMoveId = 0;
    restartGame();
    updateRoomUI();
    document.getElementById("room-code-display").innerText = roomCode;
    document.getElementById("room-color").innerText = "Putih";
    document.getElementById("room-status").innerText =
      "Room dibuat. Bagikan kode ini ke lawan.";
    showWaitingState(roomCode);
    tungguLawanBergabung(roomCode);
  }

  async function joinRoomByCode(rawCode) {
    const code = String(rawCode || "").trim().toUpperCase();
    if (!code) return false;
    const data = await joinRoomAPI(code);
    if (!data.success) {
      window.meelAlert({
        title: "Gagal",
        text: data.message || "Room tidak ditemukan atau sudah penuh.",
        icon: "error",
      });
      return false;
    }
    roomCode = data.room;
    myColor = "b";
    opponentJoined = true;
    lastMoveId = 0;
    document.getElementById("room-code-display").innerText = roomCode;
    document.getElementById("room-color").innerText = "Hitam";
    document.getElementById("room-status").innerText =
      "Sudah bergabung ke room. Menyinkronkan papan...";
    restartGame();
    updateRoomUI();
    try {
      await syncRoomState(true);
    } finally {
      hideColorPicker();
      startPolling();
    }
    updateRoomUI();
    return true;
  }

  async function joinRoom() {
    const { value: code } = await chessDialog({
      title: "Masukkan Kode Room",
      input: "text",
      inputPlaceholder: "Kode Room",
      showCancelButton: true,
      confirmButtonText: "GABUNG",
      cancelButtonText: "BATAL",
      inputValidator: (v) => (v ? null : "Kode Room wajib diisi!"),
    });
    if (!code) return;
    await joinRoomByCode(code);
  }

  async function openLanRoom(rawCode) {
    const code = String(rawCode || "").trim().toUpperCase();
    if (!code) return;
    const status = await checkRoomStatusAPI(code);
    if (status && status.success) {
      const color = status.color === "white" ? "w" : "b";
      const joined = status.joined === true;
      roomCode = status.room || code;
      myColor = color;
      opponentJoined = color === "b" ? true : joined;
      lastMoveId = 0;
      document.getElementById("room-code-display").innerText = roomCode;
      document.getElementById("room-color").innerText =
        color === "w" ? "Putih" : "Hitam";
      document.getElementById("room-status").innerText =
        color === "w" && !joined
          ? "Room dibuat. Bagikan kode ini ke lawan."
          : "Sudah bergabung ke room. Menyinkronkan papan...";
      restartGame();
      updateRoomUI();
      try {
        await syncRoomState(true);
      } finally {
        if (color === "w" && !joined) {
          showWaitingState(roomCode);
          tungguLawanBergabung(roomCode);
        } else {
          hideColorPicker();
          startPolling();
        }
      }
      updateRoomUI();
      return;
    }
    const joined = await joinRoomByCode(code);
    if (!joined) {
      document.getElementById("room-status").innerText =
        "Gagal bergabung ke room. Periksa kode dan coba lagi.";
    }
  }

  function stopOnlineSession() {
    if (game.gameMode === "online" && roomCode) {
      sendGameActionAPI(roomCode, "rematch_decline").catch(() => {});
    }
    if (roomStatusTimer) {
      clearInterval(roomStatusTimer);
      roomStatusTimer = null;
    }
    stopPolling();
    roomCode = null;
    myColor = null;
    lastMoveId = 0;
    suppressNetworkSync = false;
    opponentJoined = false;
    hideColorPicker();
    const panelEl = document.getElementById("multiplayer-panel");
    if (panelEl) panelEl.classList.add("hidden");
  }

  function leaveRoom() {
    stopOnlineSession();
    document.getElementById("room-code-display").innerText = "-";
    document.getElementById("room-color").innerText = "-";
    document.getElementById("room-status").innerText = "Belum bergabung ke room.";
    game.gameMode = "local";

    highlightLocalModeButton();
    restartGame();
    updateRoomUI();
  }

  exitToLocalModeFn = leaveRoom;

  function cancelWaiting() {
    if (roomStatusTimer) {
      clearInterval(roomStatusTimer);
      roomStatusTimer = null;
    }
    stopPolling();
    roomCode = null;
    myColor = null;
    lastMoveId = 0;
    drawOfferPending = false;
    drawModalShown = false;
    rematchOfferPending = false;
    rematchModalShown = false;
    rematchLeaving = false;
    opponentJoined = false;
    document.getElementById("room-code-display").innerText = "-";
    document.getElementById("room-color").innerText = "-";
    document.getElementById("room-status").innerText = "Belum bergabung ke room.";
    updateRoomUI();
    showColorPicker();
  }

  if (btnPickWhite) btnPickWhite.addEventListener("click", createRoom);
  if (btnPickBlack) btnPickBlack.addEventListener("click", joinRoom);
  if (btnCancelWaiting) btnCancelWaiting.addEventListener("click", cancelWaiting);
  document
    .getElementById("btn-leave-room")

    .addEventListener("click", () =>
      confirmExitMultiplayer(
        leaveRoom,
        "Anda akan kembali ke mode <b>Lawan Teman</b>.<br>Permainan saat ini akan berakhir.",
      ),
    );
  const btnOfferDraw = document.getElementById("btn-offer-draw");
  const btnResign = document.getElementById("btn-resign");
  if (btnOfferDraw) btnOfferDraw.addEventListener("click", handleOfferDraw);
  if (btnResign) btnResign.addEventListener("click", handleResign);
  const btnRematch = document.getElementById("btn-rematch");
  const btnExitGame = document.getElementById("btn-exit-game");
  if (btnRematch) btnRematch.addEventListener("click", handleRematch);
  if (btnExitGame)

    btnExitGame.addEventListener("click", () =>
      confirmExitMultiplayer(
        handleExitGame,
        "Anda akan kembali ke mode <b>Lawan Teman</b>.",
      ),
    );
  const btnUndo = document.getElementById("btn-undo");
  if (btnUndo) {
    btnUndo.addEventListener("click", () => {
      undoLastMove();
    });
  }
  const btnFlipBoard = document.getElementById("btn-flip-board");
  if (btnFlipBoard) {
    btnFlipBoard.addEventListener("click", () => {
      manualBoardFlipped = !manualBoardFlipped;
      flipBoardWithAnimation();
      syncBoardFlipButton();
    });
  }
  const btnSound = document.getElementById("btn-sound-toggle");
  if (btnSound) {
    btnSound.addEventListener("click", () => {
      if (!sounds.initialized) sounds.init();
      sounds.toggleMuted();
      syncSoundButton();
    });
  }
  const btnNavToggle = document.getElementById("btn-nav-toggle");
  const btnNavClose = document.getElementById("btn-nav-close");
  const navBackdrop = document.getElementById("nav-backdrop");
  if (btnNavToggle) {
    btnNavToggle.addEventListener("click", () => {
      if (navDrawerOpen) closeNavDrawer();
      else openNavDrawer();
    });
  }
  if (btnNavClose) btnNavClose.addEventListener("click", closeNavDrawer);
  if (navBackdrop) navBackdrop.addEventListener("click", closeNavDrawer);
  boardEl.addEventListener("pointerdown", handleBoardPointerDown);
  window.addEventListener("pointermove", handleBoardPointerMove, {
    passive: false,
  });
  window.addEventListener("pointerup", handleBoardPointerUp);
  window.addEventListener("pointercancel", handleBoardPointerCancel);
  window.addEventListener("keydown", (event) => {
    if (event.key !== "Escape") return;
    if (dragState) {
      const started = dragState.started;
      cleanupDragArtifacts();
      if (started) {
        game.activeSquare = null;
        game.validMoves = [];
        renderBoard();
      }
    }
    if (botSetupOpen) {
      aiSelectedColor = aiPlayerColor;
      aiSelectedDifficulty = game.aiDifficulty;
      aiSelectedModel = game.aiModel || "meel";
      hideBotSetup();
      return;
    }
    if (localSetupOpen) {
      const input = document.getElementById("local-white-name");
      if (input && typeof input.focus === "function") input.focus();
      return;
    }
    if (navDrawerOpen) closeNavDrawer();
  });
  window.addEventListener("blur", () => {
    if (dragState) cleanupDragArtifacts();
  });
  document.getElementById("btn-restart").addEventListener("click", () => {
    if (game.gameMode === "ai") {
      showBotSetup();
      return;
    }
    if (game.history.length > 0 && !game.isGameOver) {
      window
        .meelConfirm({
          title: "Mulai ulang?",
          text: "Apakah Anda yakin ingin memulai ulang? Kemajuan permainan saat ini akan dihapus.",
          confirmButtonText: "MULAI ULANG",
        })
        .then((isConfirmed) => {
          if (isConfirmed) {
            restartGame();
          }
        });
    } else {
      restartGame();
    }
  });
  document
    .getElementById("btn-restart-overlay")
    .addEventListener("click", () => {
      if (game.gameMode === "ai") showBotSetup();
      else restartGame();
    });
  const btnOpenLens = document.getElementById("btn-open-lens");
  if (btnOpenLens) {
    btnOpenLens.addEventListener("click", async () => {
      if (gameSavePromise) await gameSavePromise;
      pauseLearn();
      if (learnReviewTimer) {
        clearTimeout(learnReviewTimer);
        learnReviewTimer = null;
      }
      await persistLearnReviewNow();
      const flipped =
        game.gameMode === "online"
          ? myColor === "b"
          : game.gameMode === "ai"
            ? aiPlayerColor === "b"
            : false;
      openLens(game, lastGameResult, {
        flipped,
        gameId: currentGameSaved ? currentGameId : null,
      });
    });
  }
  initLearnEngineSelect();
  initLearn(handleLearnUpdate);
  initLens();
  initHistory();
  document.addEventListener("meel-chess:engine-status-changed", () => {
    void refreshStockfishFullAvailability(true);
  });
  document.addEventListener("meel-chess:lens-closed", () => {
    const enabled = learnLocked ? learnSessionEnabled : learnEnabled;
    if (game.gameMode === "online" || !enabled || game.isGameOver) return;
    if (!learnVisible) return;
    if (hasLearnData()) resumeLearn(game);
    else startLearnForGame();
  });
  void refreshStockfishFullAvailability();
  const btnHistory = document.getElementById("btn-history");
  if (btnHistory) btnHistory.addEventListener("click", openHistoryView);
  const btnLoadLastGame = document.getElementById("btn-load-last-game");
  if (btnLoadLastGame) {
    btnLoadLastGame.addEventListener("click", () => {
      if (game.gameMode === "online" || game.isGameOver) return;
      const snapshot = loadLastGame();
      if (!isResumableLastGame(snapshot)) {
        lastGameSnapshot = snapshot;
        refreshLoadLastGameButton();
        return;
      }
      if (game.history.length > 0 && !game.isGameOver) {
        window
          .meelConfirm({
            title: "Muat Permainan Terakhir?",
            text: "Permainan saat ini akan diganti dengan permainan terakhir yang tersimpan di browser.",
            confirmButtonText: "MUAT",
            cancelButtonText: "BATAL",
          })
          .then((isConfirmed) => {
            if (isConfirmed) restoreLastGame(snapshot);
          });
      } else {
        restoreLastGame(snapshot);
      }
    });
  }
  const btnHistoryOverlay = document.getElementById("btn-history-overlay");
  if (btnHistoryOverlay) {
    btnHistoryOverlay.addEventListener("click", openHistoryView);
  }
  const learnToggle = document.getElementById("learn-toggle");
  if (learnToggle) {
    learnToggle.addEventListener("click", () => {
      learnToggle.dataset.touched = "1";
      if (
        learnToggle.disabled ||
        game.gameMode === "online" ||
        (learnLocked && !botSetupOpen && !game.isGameOver)
      ) {
        renderLearnPanel(learnState);
        return;
      }
      learnEnabled = !learnEnabled;
      void setSetting("learn.enabled", learnEnabled).catch(() => {});
      if (!botSetupOpen) {
        learnSessionEnabled = learnEnabled;
        if (learnEnabled) {
          if (!game.isGameOver && learnVisible) startLearnForGame();
          renderLearnPanel(learnState);
        } else {
          learnStartToken += 1;
          stopLearn({ dispose: true });
          learnSessionEnabled = false;
          learnMarker = null;
          learnState = null;
          if (
            !dragState &&
            !game.activeSquare &&
            !boardEl.classList.contains("board-flip-out") &&
            !boardEl.classList.contains("board-flip-in")
          ) {
            renderBoard();
          }
          renderLearnPanel(null);
        }
      } else {
        renderLearnPanel(learnState);
      }
    });
    void Promise.all([
      getSetting("learn.enabled", false),
      getSetting("learn.engine", "stockfish"),
    ])
      .then(([enabled, storedEngine]) => {
        const engineSelect = document.getElementById("learn-engine-select");
        if (
          !learnEngineTouched() &&
          Object.prototype.hasOwnProperty.call(LEARN_ENGINE_LABELS, storedEngine)
        ) {
          learnEngine = storedEngine;
          if (engineSelect) engineSelect.dataset.touched = "0";
          syncLearnEngineUI();
        }
        if (
          !enabled ||
          learnEnabled ||
          learnLocked ||
          learnToggle.dataset.touched === "1" ||
          game.history.length > 0 ||
          game.isGameOver
        ) {
          return;
        }
        learnEnabled = true;
        learnSessionEnabled = true;
        if (game.gameMode !== "online" && !game.isGameOver && learnVisible) {
          startLearnForGame();
        }
        renderLearnPanel(learnState);
      })
      .catch(() => {});
  }
  renderLearnPanel(null);
  document.querySelectorAll("[data-bot-model]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (btn.disabled) return;
      const model = btn.dataset.botModel;
      if (!BOT_MODELS[model]) return;
      aiSelectedModel = model;
      if (!BOT_MODELS[model].levels.includes(aiSelectedDifficulty)) {
        aiSelectedDifficulty = "expert";
      }
      syncDifficultyUI();
      syncPlayerLabels();
    });
  });
  document.querySelectorAll("[data-level]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (btn.disabled) return;
      aiSelectedDifficulty = btn.dataset.level;
      syncDifficultyUI();
      syncPlayerLabels();
    });
  });
  document.querySelectorAll("[data-ai-color]").forEach((btn) => {
    btn.addEventListener("click", () => {
      if (btn.disabled) return;
      aiSelectedColor = btn.dataset.aiColor === "b" ? "b" : "w";
      syncDifficultyUI();
    });
  });
  const btnCloseBotSetup = document.getElementById("btn-close-bot-setup");
  if (btnCloseBotSetup) {
    btnCloseBotSetup.addEventListener("click", () => {
      aiSelectedColor = aiPlayerColor;
      aiSelectedDifficulty = game.aiDifficulty;
      aiSelectedModel = game.aiModel || "meel";
      hideBotSetup();
    });
  }
  const localSetupForm = document.getElementById("local-setup-form");
  if (localSetupForm) {
    localSetupForm.addEventListener("submit", (event) => {
      event.preventDefault();
      startLocalGameFromSetup();
    });
  }
  const btnStartAi = document.getElementById("btn-start-ai");
  if (btnStartAi) {
    btnStartAi.addEventListener("click", async () => {
      if (btnStartAi.disabled || botStartBusy) return;
      if (aiSelectedModel === "stockfish") {
        botStartBusy = true;
        syncDifficultyUI();
        try {
          const status = await getEngineCacheStatus("stockfish-full", {
            force: false,
          });
          fullModelStatus = status;
          if (!status.available && !status.cached) {
            window.meelAlert({
              title: "Stockfish Full Tidak Tersedia",
              text: "Aset server lokal dan unduhan on-demand gagal dimuat. Pilih Stockfish Lite atau MEeL.",
              icon: "warning",
            });
            syncDifficultyUI();
            return;
          }
          if (!status.cached && status.source === "remote") {
            const confirmed = await new Promise((resolve) => {
              if (typeof window.meelConfirm === "function") {
                window
                  .meelConfirm({
                    title: "Unduh Stockfish Full?",
                    text: `Stockfish Full (${formatBytes(status.totalBytes)}) akan diunduh on-demand melalui CDN.`,
                    confirmButtonText: "UNDUH",
                    cancelButtonText: "BATAL",
                  })
                  .then((value) => resolve(!!value))
                  .catch(() => resolve(false));
              } else resolve(window.confirm("Unduh Stockfish Full?"));
            });
            if (!confirmed) return;
          }
        } finally {
          botStartBusy = false;
          syncDifficultyUI();
        }
      }
      aiPlayerColor = aiSelectedColor;
      game.aiDifficulty = aiSelectedDifficulty;
      game.aiModel = aiSelectedModel;
      restartGame({ started: true });
    });
  }
  document.body.addEventListener(
    "click",
    () => {
      if (!sounds.initialized) sounds.init();
    },
    { once: true },
  );
  if (window.lucide) {
    window.lucide.createIcons();
  }
  syncSoundButton();
  renderBoard();
  syncDifficultyUI();
  if (boot.mode === "ai") {
    enterAiMode();
  } else if (boot.mode === "lan") {
    if (!bootLoggedIn) {
      showLoginRequired();
      enterLocalMode();
    } else {
      enterOnlineMode();
      if (boot.error) {
        window.meelAlert({
          title: "Kode Room",
          text: boot.error,
          icon: "warning",
        });
      } else if (boot.room) {
        openLanRoom(boot.room).catch((err) => {
          console.error("Gagal membuka room:", err);
          window.meelAlert({
            title: "Gagal",
            text: "Tidak dapat membuka room. Coba lagi.",
            icon: "error",
          });
        });
      }
    }
  } else {
    enterLocalMode();
  }
});
