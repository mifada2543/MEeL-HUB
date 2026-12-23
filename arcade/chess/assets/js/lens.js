/* reference build: MEeL-C₂H₅NO₂ [173509bd5e98a955] */
import { ChessGame } from "../model-chess/meel-default/engine.js?v=20261224-2";
import { OPENING_BOOK_LINES } from "./opening-book.js?v=20261224-2";
import { SVG_PIECES } from "./assets.js?v=20261224-2";
import {
  CLASSIFICATIONS,
  applyBookClassification,
  buildBookPrefixes,
  classifyMove,
  detectSacrifice,
  formatEval,
  scoreToCp,
  scoreToWinPct,
  summarizeReview,
} from "./lens-analysis.js?v=20261224-2";
import { createReviewEngine, listReviewEngines } from "./lens-engines.js?v=20261224-2";
import {
  getReview,
  getSetting,
  saveReview,
  setSetting,
} from "./chess-db.js?v=20261224-2";
import {
  formatBytes,
  getEngineCacheStatus,
} from "./engine-cache.js?v=20261224-2";
import { enhanceSelect, syncSelect } from "./ui-select.js?v=20261224-2";

const ANALYSIS_VERSION = "20261223-2";
const REVIEW_SAVE_EVERY = 4;

const PRESETS = {
  quick: {
    label: "Cepat",
    stockfish: { depth: 8, movetime: 180, multiPv: 2 },
    "stockfish-full": { depth: 10, movetime: 300, multiPv: 2 },
    "meel-upgrade": { depth: 64, timeMs: 600 },
    meelLevel: "medium",
  },
  balanced: {
    label: "Seimbang",
    stockfish: { depth: 12, movetime: 500, multiPv: 2 },
    "stockfish-full": { depth: 14, movetime: 800, multiPv: 2 },
    "meel-upgrade": { depth: 64, timeMs: 1200 },
    meelLevel: "hard",
  },
  deep: {
    label: "Mendalam",
    stockfish: { depth: 16, movetime: 1400, multiPv: 2 },
    "stockfish-full": { depth: 18, movetime: 2200, multiPv: 2 },
    "meel-upgrade": { depth: 64, timeMs: 2400 },
    meelLevel: "expert",
  },
};
const STOCKFISH_ENGINES = new Set(["stockfish", "stockfish-full"]);

let session = null;
let lensFlipped = false;
let currentPly = 0;
let graphPerspective = "w";
let analyzing = false;
let analysisToken = 0;
let activeEngine = null;
let reviewSaveCounter = 0;
let reviewHydrateToken = 0;
let returnToHistory = false;
let lensUiReady = false;
let lensFullStatus = null;
const analysisCache = new Map();
const BOOK_SVG =
  '<svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>';
const THUMB_UP_SVG =
  '<svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 10v12"></path><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"></path></svg>';
const BADGE_ICONS = {
  brilliant: "!!",
  great: "!",
  tricky: "!?",
  book: BOOK_SVG,
  best: "★",
  excellent: THUMB_UP_SVG,
  good: "✓",
  inaccuracy: "?!",
  mistake: "?",
  miss: "✕",
  blunder: "??",
  forced: "→",
};
export function classificationBadgeMarkup(key) {
  return BADGE_ICONS[key] || "•";
}
function badgeContent(review) {
  if (!review) return "";
  return classificationBadgeMarkup(review.key) || review.badge || "•";
}

function $(id) {
  return document.getElementById(id);
}

function moveToUci(move) {
  const square = (pos) => "abcdefgh"[pos.c] + (8 - pos.r);
  return (
    square(move.from) +
    square(move.to) +
    (move.promotedPieceType || move.promotion || "")
  );
}

function makeGameAtPly(ply) {
  const game = new ChessGame();
  game.muteSounds = true;
  for (let i = 0; i < ply; i++) {
    const move = session.moves[i];
    game.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotedPieceType || null,
    );
  }
  return game;
}

function replayHistoryFens(game) {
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

function snapshot(game) {
  const legalMoves = game.generateMoves(game.turn);
  const historyFens = game.history.length
    ? replayHistoryFens(game)
    : [];
  return {
    fen: game.getFen(),
    historyFens,
    board: game.board.map((row) =>
      row.map((piece) => (piece ? { type: piece.type, color: piece.color } : null)),
    ),
    turn: game.turn,
    legalCount: legalMoves.length,
    legalMoves: legalMoves.map(moveToUci),
    check: game.isKingInCheck(game.turn),
  };
}

function buildSessionFromMoves(moves, result, options = {}) {
  const replay = new ChessGame();
  replay.muteSounds = true;
  const snapshots = [snapshot(replay)];
  for (const move of moves) {
    replay.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotedPieceType || move.promotion || null,
    );
    snapshots.push(snapshot(replay));
  }
  session = {
    sourceGame: options.sourceGame || null,
    recordId: options.recordId || null,
    loadedReview: null,
    engineId: null,
    skipSavedReview: false,
    result,
    moves: moves.map((move) => ({ ...move })),
    snapshots,
    analysis: new Array(snapshots.length).fill(null),
    reviews: new Array(moves.length).fill(null),
    summary: null,
  };
  session.prefixes = [];
  let prefix = "";
  for (const move of session.moves) {
    prefix += moveToUci(move);
    session.prefixes.push(prefix);
  }
  session.bookPrefixes = buildBookPrefixes(OPENING_BOOK_LINES);
  currentPly = options.initialPly || 0;
  lensFlipped = !!options.flipped;
  graphPerspective = "w";
  reviewSaveCounter = 0;
  reviewHydrateToken += 1;
}

function buildSession(game, result, options = {}) {
  buildSessionFromMoves(game.history, result, {
    ...options,
    sourceGame: game,
  });
}

function terminalAnalysis(snap) {
  if (snap.legalCount > 0) return null;
  if (snap.check) {
    return {
      engine: "terminal",
      bestUci: null,
      lines: [
        { multipv: 1, score: { cp: null, mate: snap.turn === "w" ? -1 : 1 }, pv: [] },
      ],
      depth: 0,
    };
  }
  return {
    engine: "terminal",
    bestUci: null,
    lines: [{ multipv: 1, score: { cp: 0, mate: null }, pv: [] }],
    depth: 0,
  };
}

function buildMoveReview(index) {
  const before = session.analysis[index];
  const after = session.analysis[index + 1];
  if (!before || !after) return null;
  const move = session.moves[index];
  const beforeScore = before.lines?.[0]?.score || { cp: 0, mate: null };
  const afterScore = after.lines?.[0]?.score || { cp: 0, mate: null };
  const second = before.lines?.[1]?.score;
  const gap = second
    ? Math.abs(scoreToCp(beforeScore) - scoreToCp(second))
    : 0;
  const review = classifyMove({
    turn: session.snapshots[index].turn,
    playedUci: moveToUci(move),
    bestUci: before.bestUci,
    before: beforeScore,
    after: afterScore,
    beforeBoard: session.snapshots[index].board,
    afterBoard: session.snapshots[index + 1]?.board,
    afterLegalMoves: session.snapshots[index + 1]?.legalMoves,
    afterCheck: !!session.snapshots[index + 1]?.check,
    previousMove: index > 0 ? session.moves[index - 1] : null,
    isForced: session.snapshots[index].legalCount <= 1,
    isSacrifice: detectSacrifice({
      beforeBoard: session.snapshots[index].board,
      afterBoard: session.snapshots[index + 1]?.board,
      move,
      turn: session.snapshots[index].turn,
      opponentLegalMoves: session.snapshots[index + 1]?.legalMoves,
    }),
    secondBestGapCp: gap,
  });
  const finalReview = { ...review, turn: move.color, ply: index + 1, san: move.algebraic };
  return applyBookClassification(
    finalReview,
    session.bookPrefixes?.has(session.prefixes[index]),
  );
}

function compactAnalysis(result) {
  if (!result) return null;
  return {
    engine: result.engine || null,
    bestUci: result.bestUci || null,
    lines: (result.lines || []).slice(0, 2).map((line) => ({
      multipv: line.multipv,
      score: line.score,
      pv: (line.pv || []).slice(0, 16),
    })),
    depth: Number(result.depth) || 0,
  };
}

function applyReview(review) {
  if (!session || !review) return;
  const analysis = new Array(session.snapshots.length).fill(null);
  const reviews = new Array(session.moves.length).fill(null);
  const analysisEntries = Array.isArray(review.analysis)
    ? review.analysis.map((value, index) => [index, value])
    : Object.entries(review.analysis || {});
  for (const [key, value] of analysisEntries) {
    const index = Number(key);
    if (Number.isInteger(index) && index >= 0 && index < analysis.length) {
      analysis[index] = value || null;
    }
  }
  const reviewEntries = Array.isArray(review.reviews)
    ? review.reviews.map((value, index) => [index, value])
    : Object.entries(review.reviews || {});
  for (const [key, value] of reviewEntries) {
    const index = Number(key);
    if (Number.isInteger(index) && index >= 0 && index < reviews.length) {
      reviews[index] = value || null;
    }
  }
  session.analysis = analysis;
  session.reviews = reviews;
  if (review.analysisVersion && review.analysisVersion !== ANALYSIS_VERSION) {
    for (let i = 0; i < session.moves.length; i++) {
      session.reviews[i] = buildMoveReview(i);
    }
  }
  session.summary =
    review.analysisVersion && review.analysisVersion !== ANALYSIS_VERSION
      ? summarizeReview(session.reviews.filter(Boolean))
      : review.summary || summarizeReview(reviews.filter(Boolean));
  session.loadedReview = review;
  session.engineId = review.engine || null;
  const engineSelect = $("lens-engine-select");
  if (engineSelect && review.engine) {
    const available = [...engineSelect.options].some(
      (option) => option.value === review.engine,
    );
    if (available) engineSelect.value = review.engine;
  }
  const presetSelect = $("lens-preset-select");
  if (presetSelect && review.preset) presetSelect.value = review.preset;
  syncSelect(engineSelect);
  syncSelect(presetSelect);
  renderAll();
  updateQuickStats();
  const count = analysis.filter(Boolean).length;
  setProgress(
    count,
    session.snapshots.length,
    review.status === "complete" ? "Selesai" : count ? `Tersimpan ${count}/${session.snapshots.length}` : "Siap",
  );
}

function serializeReview(status) {
  if (!session?.recordId) return null;
  const analysis = {};
  let lastPly = 0;
  session.analysis.forEach((result, index) => {
    if (!result) return;
    analysis[index] = compactAnalysis(result);
    lastPly = Math.max(lastPly, index + 1);
  });
  if (!Object.keys(analysis).length) return null;
  const reviews = {};
  session.reviews.forEach((review, index) => {
    if (review) reviews[index] = review;
  });
  const complete = session.analysis.every(Boolean);
  return {
    gameId: session.recordId,
    updatedAt: Date.now(),
    status: complete ? "complete" : status || "partial",
    engine: $("lens-engine-select")?.value || session.loadedReview?.engine || "stockfish",
    preset: $("lens-preset-select")?.value || session.loadedReview?.preset || "balanced",
    analysisVersion: ANALYSIS_VERSION,
    analysis,
    reviews,
    summary: session.summary || summarizeReview(session.reviews.filter(Boolean)),
    lastPly,
    totalPlies: session.snapshots.length,
  };
}

async function persistReview(status) {
  if (!session?.recordId) return;
  const payload = serializeReview(status);
  if (!payload) return;
  try {
    await saveReview(payload);
    document.dispatchEvent(new CustomEvent("meel-chess:history-changed"));
  } catch (error) {
    console.warn("Gagal menyimpan ulasan:", error);
  }
}

async function hydrateSavedReview(gameId) {
  if (!session || session.skipSavedReview) return;
  const token = ++reviewHydrateToken;
  try {
    const review = await getReview(gameId);
    if (
      token !== reviewHydrateToken ||
      !session ||
      session.recordId !== gameId ||
      analyzing ||
      session.analysis.some(Boolean)
    ) {
      return;
    }
    if (review) applyReview(review);
  } catch (error) {
    console.warn("Gagal memuat ulasan:", error);
  }
}

function currentScore() {
  return session?.analysis[currentPly]?.lines?.[0]?.score || null;
}

function renderBoard() {
  const boardEl = $("lens-board");
  if (!boardEl || !session) return;
  const snap = session.snapshots[currentPly];
  const lastMove = currentPly > 0 ? session.moves[currentPly - 1] : null;
  const kingSquare = (() => {
    if (!snap.check) return null;
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = snap.board[r][c];
        if (piece && piece.type === "k" && piece.color === snap.turn) return { r, c };
      }
    }
    return null;
  })();
  boardEl.innerHTML = "";
  for (let viewR = 0; viewR < 8; viewR++) {
    for (let viewC = 0; viewC < 8; viewC++) {
      const boardR = lensFlipped ? 7 - viewR : viewR;
      const boardC = lensFlipped ? 7 - viewC : viewC;
      const cell = document.createElement("div");
      cell.className = `square relative w-full aspect-square flex items-center justify-center ${
        (viewR + viewC) % 2 === 1 ? "square--dark" : "square--light"
      }`;
      if (
        lastMove &&
        ((lastMove.from.r === boardR && lastMove.from.c === boardC) ||
          (lastMove.to.r === boardR && lastMove.to.c === boardC))
      )
        cell.classList.add("is-last-move");
      if (kingSquare && kingSquare.r === boardR && kingSquare.c === boardC)
        cell.classList.add("is-check");
      const piece = snap.board[boardR][boardC];
      if (piece) {
        const wrapper = document.createElement("div");
        wrapper.className = `chess-piece piece--${piece.color}`;
        wrapper.innerHTML = SVG_PIECES[piece.color + piece.type] || "";
        cell.appendChild(wrapper);
      }
      if (
        lastMove &&
        lastMove.to.r === boardR &&
        lastMove.to.c === boardC &&
        session.reviews[currentPly - 1]
      ) {
        const review = session.reviews[currentPly - 1];
        const badge = document.createElement("span");
        badge.className = `lens-square-badge lens-square-badge--${review.key}`;
        badge.innerHTML = badgeContent(review);
        badge.title = review.label;
        cell.appendChild(badge);
      }
      if (viewC === 0) {
        const rank = document.createElement("span");
        rank.className = "coord coord-rank";
        rank.innerText = 8 - boardR;
        cell.appendChild(rank);
      }
      if (viewR === 7) {
        const file = document.createElement("span");
        file.className = "coord coord-file";
        file.innerText = "abcdefgh"[boardC];
        cell.appendChild(file);
      }
      boardEl.appendChild(cell);
    }
  }
  renderArrows();
}

function viewSquare(pos) {
  const r = lensFlipped ? 7 - pos.r : pos.r;
  const c = lensFlipped ? 7 - pos.c : pos.c;
  return { x: c + 0.5, y: r + 0.5 };
}

function renderArrows() {
  const svg = $("lens-arrows");
  if (!svg || !session) return;
  const best = session.analysis[currentPly]?.bestUci;
  if (!best || best.length < 4) {
    svg.innerHTML = "";
    return;
  }
  const from = viewSquare({ r: 8 - Number(best[1]), c: best.charCodeAt(0) - 97 });
  const to = viewSquare({ r: 8 - Number(best[3]), c: best.charCodeAt(2) - 97 });
  svg.innerHTML = `
    <defs>
      <marker id="lens-arrow-head" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="3" markerHeight="3" orient="auto-start-reverse">
        <path d="M 0 0 L 10 5 L 0 10 z" fill="rgba(129,182,76,.9)"></path>
      </marker>
    </defs>
    <line x1="${from.x}" y1="${from.y}" x2="${to.x}" y2="${to.y}" stroke="rgba(129,182,76,.9)" stroke-width=".12" marker-end="url(#lens-arrow-head)"></line>`;
}

function renderEvalBar() {
  const score = currentScore();
  const win = score ? scoreToWinPct(score) : 50;
  const fill = $("lens-eval-fill");
  const label = $("lens-eval-label");
  if (fill) fill.style.width = `${win}%`;
  if (label) label.innerText = score ? formatEval(score) : "0.0";
  const posEval = $("lens-pos-eval");
  if (posEval) posEval.innerText = score ? formatEval(score) : "0.0";
}

function renderPositionInfo() {
  const label = $("lens-move-label");
  if (!label || !session) return;
  if (currentPly === 0) {
    label.innerText = "Posisi awal";
    return;
  }
  const move = session.moves[currentPly - 1];
  const number = Math.ceil(currentPly / 2);
  const prefix = move.color === "w" ? `${number}.` : `${number}...`;
  label.innerText = `${prefix} ${move.algebraic}`;
}

function renderGraph() {
  const svg = $("lens-graph");
  if (!svg || !session) return;
  const total = Math.max(1, session.moves.length);
  const points = [];
  const pointAt = (index) => {
    const score = session.analysis[index]?.lines?.[0]?.score;
    if (!score) return null;
    const win = scoreToWinPct(score);
    const shownWin = graphPerspective === "w" ? win : 100 - win;
    return { x: (index / total) * 100, y: 50 - shownWin * 0.5 };
  };
  for (let i = 0; i <= session.moves.length; i++) {
    const point = pointAt(i);
    if (point) points.push(point);
  }
  const markers = [];
  session.reviews.forEach((review, index) => {
    if (!review) return;
    if (!["inaccuracy", "mistake", "miss", "blunder"].includes(review.key))
      return;
    const point = pointAt(index + 1);
    if (!point) return;
    const color =
      review.key === "blunder" || review.key === "miss"
        ? "#ef4444"
        : review.key === "mistake"
          ? "#f97316"
          : "#eab308";
    markers.push(
      `<circle cx="${point.x}" cy="${point.y}" r="1.25" fill="${color}" stroke="rgba(255,255,255,.7)" stroke-width=".25"><title>${review.label}: ${review.san}</title></circle>`,
    );
  });
  const cursor = pointAt(currentPly);
  svg.innerHTML = `
    <line x1="0" y1="12.5" x2="100" y2="12.5" stroke="rgba(255,255,255,.06)" stroke-width=".35"></line>
    <line x1="0" y1="25" x2="100" y2="25" stroke="rgba(255,255,255,.2)" stroke-width=".45" stroke-dasharray="1.5 1.5"></line>
    <line x1="0" y1="37.5" x2="100" y2="37.5" stroke="rgba(255,255,255,.06)" stroke-width=".35"></line>
    ${points.length ? `<polygon points="${points.map((p) => `${p.x},${p.y}`).join(" ")} 100,25 0,25" fill="rgba(248,113,113,.12)"></polygon>` : ""}
    ${points.length ? `<polyline points="${points.map((p) => `${p.x},${p.y}`).join(" ")}" fill="none" stroke="#f87171" stroke-width="1.1" stroke-linejoin="round" stroke-linecap="round"></polyline>` : ""}
    ${cursor ? `<line x1="${cursor.x}" y1="0" x2="${cursor.x}" y2="50" stroke="rgba(255,255,255,.35)" stroke-width=".35" stroke-dasharray="1 1"></line><circle cx="${cursor.x}" cy="${cursor.y}" r="1.4" fill="#fca5a5" stroke="#fff" stroke-width=".35"></circle>` : ""}
    ${markers.join("")}`;
  const empty = $("lens-graph-empty");
  if (empty) empty.classList.toggle("hidden", points.length > 0);
  const caption = $("lens-graph-caption");
  if (caption)
    caption.innerText =
      graphPerspective === "w" ? "Putih ↑ · Hitam ↓" : "Hitam ↑ · Putih ↓";
  const perspective = $("lens-graph-perspective");
  if (perspective)
    perspective.innerText = `Perspektif: ${graphPerspective === "w" ? "Putih" : "Hitam"}`;
}

function classificationBadge(review) {
  if (!review) return "";
  return `<span class="lens-badge lens-badge--${review.key}" title="${review.label}">${badgeContent(review)}</span>`;
}

function renderMoveList() {
  const list = $("lens-move-list");
  if (!list || !session) return;
  const rows = [];
  for (let i = 0; i < session.moves.length; i += 2) {
    const number = i / 2 + 1;
    const white = session.moves[i];
    const black = session.moves[i + 1];
    const button = (move, index) => {
      if (!move) return "<span></span>";
      const review = session.reviews[index];
      const active = currentPly === index + 1 ? " is-active" : "";
      return `<button type="button" class="lens-move-btn${active}" data-ply="${index + 1}">
        <span>${move.algebraic}</span>${classificationBadge(review)}
      </button>`;
    };
    rows.push(`<div class="lens-move-row">
      <span class="lens-move-num">${number}.</span>
      ${button(white, i)}
      ${button(black, i + 1)}
    </div>`);
  }
  list.innerHTML = rows.join("") || '<p class="lens-empty">Belum ada langkah.</p>';
}

function renderAccuracy() {
  const summary = session?.summary;
  const white = $("lens-acc-white");
  const black = $("lens-acc-black");
  if (white)
    white.innerText =
      summary && summary.accuracy.w != null
        ? `${summary.accuracy.w.toFixed(1)}%`
        : "—";
  if (black)
    black.innerText =
      summary && summary.accuracy.b != null
        ? `${summary.accuracy.b.toFixed(1)}%`
        : "—";
}

function renderSummary() {
  const target = $("lens-summary");
  const countTarget = $("lens-summary-counts");
  if (!target || !session) return;
  const counts = session.summary?.counts;
  if (!counts) {
    target.innerHTML = "";
    if (countTarget) countTarget.innerText = "";
    return;
  }
  target.innerHTML = Object.entries(CLASSIFICATIONS)
    .filter(([key]) => key !== "forced")
    .map(([key, meta]) => {
      const icon = classificationBadgeMarkup(key) || meta.badge;
      return `<div class="lens-count lens-count--${key}">
        <span class="lens-count__label">${meta.label}</span>
        <b>${counts[key] || 0}</b>
        <span class="lens-badge lens-badge--${key}" aria-hidden="true">${icon}</span>
      </div>`;
    })
    .join("");
  if (countTarget)
    countTarget.innerText = `${session.reviews.filter(Boolean).length} langkah dianalisis`;
}

function renderCoach() {
  const text = $("lens-coach-text");
  const title = $("lens-coach-title");
  const card = document.querySelector(".lens-coach");
  if (!text || !session) return;
  if (currentPly > 0) {
    const review = session.reviews[currentPly - 1];
    if (review) {
      text.innerText = review.explanation;
      if (title) title.innerText = review.label;
      if (card) card.dataset.tone = review.key;
      return;
    }
  }
  if (title) title.innerText = "Pelatih MEeL-Lens";
  if (card) card.dataset.tone = "idle";
  if (session.summary) {
    text.innerText = "Analisis selesai. Pilih langkah untuk melihat ulasannya.";
  } else {
    text.innerText = "Jalankan analisis untuk melihat ulasan permainan.";
  }
}

function renderControls() {
  const first = $("lens-first");
  const prev = $("lens-prev");
  const next = $("lens-next");
  const last = $("lens-last");
  if (first) first.disabled = currentPly === 0;
  if (prev) prev.disabled = currentPly === 0;
  if (next) next.disabled = !session || currentPly >= session.moves.length;
  if (last) last.disabled = !session || currentPly >= session.moves.length;
}

function renderAll() {
  if (!session) return;
  renderBoard();
  renderEvalBar();
  renderPositionInfo();
  renderGraph();
  renderMoveList();
  renderAccuracy();
  renderSummary();
  renderCoach();
  renderControls();
}

function goToPly(ply) {
  if (!session) return;
  currentPly = Math.max(0, Math.min(session.moves.length, ply));
  renderAll();
}

function updateQuickStats() {
  const counts = session?.summary?.counts;
  const wrap = $("review-quick-stats");
  if (!wrap || !counts) return;
  const good = $("review-stat-good");
  const best = $("review-stat-best");
  const excellent = $("review-stat-excellent");
  if (good) good.innerText = counts.good || 0;
  if (best) best.innerText = counts.best || 0;
  if (excellent) excellent.innerText = counts.excellent || 0;
  wrap.classList.remove("hidden");
  const coach = $("game-over-coach");
  if (coach && session.summary) {
    const w = session.summary.accuracy.w;
    const b = session.summary.accuracy.b;
    coach.innerText = `Akurasi Putih ${w != null ? w.toFixed(1) : "—"}% dan Hitam ${b != null ? b.toFixed(1) : "—"}%. Tinjau momen kuncinya di MEeL-Lens.`;
  }
}

function setProgress(done, total, text) {
  const fill = $("lens-progress-fill");
  const label = $("lens-progress-text");
  if (fill) fill.style.width = `${total ? (done / total) * 100 : 0}%`;
  if (label) label.innerText = text;
}

function setAnalyzingState(value) {
  const analyzeBtn = $("btn-lens-analyze");
  const stopBtn = $("btn-lens-stop");
  const engineSelect = $("lens-engine-select");
  const presetSelect = $("lens-preset-select");
  if (analyzeBtn) {
    analyzeBtn.classList.remove("hidden");
    analyzeBtn.classList.toggle("is-analyzing", value);
    analyzeBtn.disabled = value;
    const label = $("lens-analyze-label");
    if (label) label.innerText = value ? "Menganalisis" : "Analisis";
  }
  if (stopBtn) stopBtn.classList.toggle("hidden", !value);
  if (engineSelect) engineSelect.disabled = value;
  if (presetSelect) presetSelect.disabled = value;
  syncSelect(engineSelect);
  syncSelect(presetSelect);
}

function resetAnalysis() {
  if (!session) return;
  session.analysis = new Array(session.snapshots.length).fill(null);
  session.reviews = new Array(session.moves.length).fill(null);
  session.summary = null;
  session.loadedReview = null;
  session.engineId = null;
  session.skipSavedReview = true;
  reviewHydrateToken += 1;
  setProgress(0, session.snapshots.length, "Siap");
  renderAll();
}

function stopAnalysis() {
  if (!analyzing) return;
  analysisToken += 1;
  analyzing = false;
  if (session?.recordId && session.analysis.some(Boolean)) {
    void persistReview("partial");
  }
  if (activeEngine) activeEngine.stop();
  disposeEngine();
  setAnalyzingState(false);
  const done = session ? session.analysis.filter(Boolean).length : 0;
  setProgress(done, session ? session.snapshots.length : 0, "Dihentikan");
}

function disposeEngine() {
  if (activeEngine) {
    activeEngine.dispose();
    activeEngine = null;
  }
}

let startingAnalysis = false;

async function startAnalysis() {
  if (!session || analyzing || startingAnalysis) return;
  startingAnalysis = true;
  try {
  if (session.recordId && !session.loadedReview && !session.analysis.some(Boolean)) {
    await hydrateSavedReview(session.recordId);
    if (!session || analyzing) return;
  }
  const engineId = $("lens-engine-select")?.value || "stockfish";
  const previousEngine = session.engineId || session.loadedReview?.engine;
  const hasSavedAnalysis = session.analysis.some(Boolean);
  if (hasSavedAnalysis && previousEngine && previousEngine !== engineId) {
    session.analysis = session.snapshots.map(() => null);
    session.reviews = session.snapshots.map(() => null);
    session.summary = summarizeReview([]);
    session.loadedReview = null;
    session.engineId = null;
    analysisCache.clear();
  }
  const presetId = $("lens-preset-select")?.value || "balanced";
  const preset = PRESETS[presetId] || PRESETS.balanced;
  if (session.analysis.every(Boolean)) {
    setProgress(session.snapshots.length, session.snapshots.length, "Selesai");
    renderAll();
    return;
  }
  if (engineId === "stockfish-full" && lensUiReady) {
    const status = await getEngineCacheStatus("stockfish-full", {
      checkAvailability: true,
    });
    lensFullStatus = status;
    if (!status.available) {
      const text = $("lens-coach-text");
      if (text) {
        text.innerText =
          "Stockfish penuh tidak tersedia dari aset lokal maupun unduhan on-demand. Pilih Stockfish Lite atau MEeL-Chess.";
      }
      setProgress(0, session.snapshots.length, "Stockfish penuh tidak tersedia");
      void refreshLensEngineAvailability(true);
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
        } else resolve(true);
      });
      if (!confirmed) return;
    }
  }
  const token = ++analysisToken;
  const engine = createReviewEngine(engineId, {
    makeGameAtPly,
    onProgress: (progress) => {
      if (token !== analysisToken || !session) return;
      const sourceLabel =
        progress.source === "remote"
          ? "Mengunduh Stockfish on-demand"
          : progress.engineId === "stockfish"
            ? "Memuat aset lokal Stockfish Lite"
            : "Memuat aset lokal Stockfish";
      setProgress(
        (progress.percent / 100) * session.snapshots.length,
        session.snapshots.length,
        `${sourceLabel}... ${progress.percent}% (${formatBytes(progress.loaded)} / ${formatBytes(progress.total)})`,
      );
    },
  });
  if (!engine) return;
  disposeEngine();
  activeEngine = engine;
  analyzing = true;
  reviewSaveCounter = 0;
  setAnalyzingState(true);
  setProgress(0, session.snapshots.length, "Menyiapkan engine...");
  try {
    await engine.init();
    for (let i = 0; i < session.snapshots.length; i++) {
      if (token !== analysisToken) return;
      if (session.analysis[i]) {
        setProgress(i + 1, session.snapshots.length, `Menganalisis ${i + 1}/${session.snapshots.length}`);
        renderAll();
        continue;
      }
      const snap = session.snapshots[i];
      let result = terminalAnalysis(snap);
      if (!result) {
        const cacheKey = `${engineId}|${presetId}|${snap.fen}`;
        if (analysisCache.has(cacheKey)) {
          result = analysisCache.get(cacheKey);
        } else {
          const options = STOCKFISH_ENGINES.has(engineId)
            ? preset[engineId]
            : engineId === "meel-upgrade"
              ? preset["meel-upgrade"]
              : { meelLevel: preset.meelLevel };
          result = await engine.analyze(
            { fen: snap.fen, turn: snap.turn, ply: i, historyFens: snap.historyFens },
            options,
          );
          analysisCache.set(cacheKey, result);
        }
      }
      if (token !== analysisToken) return;
      if (result.bestUci && !snap.legalMoves.includes(result.bestUci)) {
        result.bestUci = null;
      }
      session.analysis[i] = result;
      if (i > 0) session.reviews[i - 1] = buildMoveReview(i - 1);
      session.summary = summarizeReview(session.reviews.filter(Boolean));
      setProgress(
        i + 1,
        session.snapshots.length,
        `Menganalisis ${i + 1}/${session.snapshots.length}`,
      );
      renderAll();
      updateQuickStats();
      reviewSaveCounter += 1;
      if (session.recordId && reviewSaveCounter % REVIEW_SAVE_EVERY === 0) {
        void persistReview("partial");
      }
      await new Promise((resolve) => setTimeout(resolve, 0));
    }
    session.engineId = engineId;
    setProgress(session.snapshots.length, session.snapshots.length, "Selesai");
    void persistReview("complete");
  } catch (error) {
    if (token === analysisToken) {
      if (session?.recordId && session.analysis.some(Boolean)) {
        void persistReview("partial");
      }
      const text = $("lens-coach-text");
      if (text)
        text.innerText = `Analisis gagal: ${error.message}${
          STOCKFISH_ENGINES.has(engineId)
            ? " Coba pilih Stockfish Lite/MEeL-Chess atau periksa koneksi/aset lokal di Riwayat."
            : ""
        }`;
      const done = session ? session.analysis.filter(Boolean).length : 0;
      setProgress(done, session ? session.snapshots.length : 0, "Gagal");
    }
  } finally {
    if (token === analysisToken) {
      analyzing = false;
      setAnalyzingState(false);
      disposeEngine();
    }
  }
  } finally {
    startingAnalysis = false;
  }
}

export function openLens(game, result, options = {}) {
  const needsBuild =
    !session ||
    session.sourceGame !== game ||
    (options.gameId && session.recordId !== options.gameId);
  if (needsBuild) {
    buildSession(game, result, {
      recordId: options.gameId || null,
      flipped: options.flipped,
    });
  } else if (options.flipped != null) {
    lensFlipped = !!options.flipped;
  }
  returnToHistory = false;
  currentPly = Math.min(currentPly, session.moves.length);
  const view = $("lens-view");
  if (view) view.classList.remove("hidden");
  void refreshLensEngineAvailability();
  renderAll();
  if (session.recordId && !session.loadedReview) {
    void hydrateSavedReview(session.recordId);
  }
}

export function openStoredGame(record, review, options = {}) {
  if (!record) return;
  const moves = Array.isArray(record.moves) ? record.moves : [];
  buildSessionFromMoves(moves, record.result || null, {
    recordId: record.id,
    flipped: !!options.flipped,
  });
  returnToHistory = !!options.fromHistory;
  if (review) applyReview(review);
  const view = $("lens-view");
  if (view) view.classList.remove("hidden");
  void refreshLensEngineAvailability();
  renderAll();
  if (!review) {
    setProgress(0, session.snapshots.length, "Siap");
  }
}

export function closeLens(options = {}) {
  stopAnalysis();
  disposeEngine();
  const view = $("lens-view");
  if (view) view.classList.add("hidden");
  const shouldReturn = options.returnToHistory !== false && returnToHistory;
  returnToHistory = false;
  if (shouldReturn) {
    document.dispatchEvent(new CustomEvent("meel-chess:show-history"));
  } else if (options.silent !== true) {
    document.dispatchEvent(new CustomEvent("meel-chess:lens-closed"));
  }
}

export function resetLens() {
  stopAnalysis();
  disposeEngine();
  analysisCache.clear();
  reviewHydrateToken += 1;
  session = null;
  currentPly = 0;
  lensFlipped = false;
  graphPerspective = "w";
  returnToHistory = false;
  const view = $("lens-view");
  if (view) view.classList.add("hidden");
}

let lensAvailabilityPromise = null;

async function refreshLensEngineAvailability(force = false) {
  if (!lensUiReady) return null;
  if (lensAvailabilityPromise) {
    if (!force) return lensAvailabilityPromise;
    while (lensAvailabilityPromise) {
      await lensAvailabilityPromise.catch(() => {});
    }
  }
  if (!lensUiReady) return null;
  const engineSelect = $("lens-engine-select");
  if (!engineSelect || !engineSelect.options) return null;
  const promise = (async () => {
    const status = await getEngineCacheStatus("stockfish-full", {
      force,
      checkAvailability: true,
    });
    lensFullStatus = status;
    const fullOption = [...engineSelect.options].find(
      (option) => option.value === "stockfish-full",
    );
    if (fullOption) {
      fullOption.disabled = !status.available;
      fullOption.textContent = status.available
        ? "Stockfish"
        : "Stockfish (tidak tersedia)";
    }
    if (
      !status.available &&
      engineSelect.value === "stockfish-full" &&
      !session?.loadedReview
    ) {
      engineSelect.value = "stockfish";
      void setSetting("lens.engine", "stockfish").catch(() => {});
    }
    syncSelect(engineSelect);
    return status;
  })();
  lensAvailabilityPromise = promise;
  try {
    return await promise;
  } finally {
    if (lensAvailabilityPromise === promise) lensAvailabilityPromise = null;
  }
}

export function initLens() {
  const engineSelect = $("lens-engine-select");
  let engineTouched = false;
  let presetTouched = false;
  if (engineSelect) {
    engineSelect.innerHTML = listReviewEngines()
      .map((engine) => `<option value="${engine.id}">${engine.label}</option>`)
      .join("");
    const presetSelect = $("lens-preset-select");
    if (
      typeof document.createElement === "function" &&
      typeof document.querySelector === "function"
    ) {
      lensUiReady = true;
      enhanceSelect(engineSelect, { label: "Engine ulasan" });
      if (presetSelect) enhanceSelect(presetSelect, { label: "Preset analisis" });
      void refreshLensEngineAvailability();
    }
    void Promise.all([
      getSetting("lens.engine", "stockfish"),
      getSetting("lens.preset", "balanced"),
    ]).then(([engine, preset]) => {
      if (session?.loadedReview) return;
      const option = [...engineSelect.options].find((o) => o.value === engine);
      if (engineSelect && !engineTouched && option && !option.disabled) {
        engineSelect.value = engine;
      }
      if (
        presetSelect &&
        !presetTouched &&
        preset &&
        [...presetSelect.options].some((o) => o.value === preset)
      ) {
        presetSelect.value = preset;
      }
      syncSelect(engineSelect);
      syncSelect(presetSelect);
    }).catch(() => {});
  }
  const back = $("btn-lens-back");
  if (back) back.addEventListener("click", closeLens);
  const analyze = $("btn-lens-analyze");
  if (analyze) analyze.addEventListener("click", startAnalysis);
  const stop = $("btn-lens-stop");
  if (stop) stop.addEventListener("click", stopAnalysis);
  const first = $("lens-first");
  if (first) first.addEventListener("click", () => goToPly(0));
  const prev = $("lens-prev");
  if (prev) prev.addEventListener("click", () => goToPly(currentPly - 1));
  const next = $("lens-next");
  if (next) next.addEventListener("click", () => goToPly(currentPly + 1));
  const last = $("lens-last");
  if (last)
    last.addEventListener("click", () => goToPly(session ? session.moves.length : 0));
  const flip = $("lens-flip");
  if (flip) {
    flip.addEventListener("click", () => {
      lensFlipped = !lensFlipped;
      renderBoard();
    });
  }
  const list = $("lens-move-list");
  if (list) {
    list.addEventListener("click", (event) => {
      const button = event.target.closest("[data-ply]");
      if (button) goToPly(Number(button.dataset.ply));
    });
  }
  const graph = $("lens-graph");
  if (graph) {
    graph.addEventListener("click", (event) => {
      if (!session) return;
      const rect = graph.getBoundingClientRect();
      const ratio = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
      goToPly(Math.round(ratio * session.moves.length));
    });
  }
  const perspective = $("lens-graph-perspective");
  if (perspective) {
    perspective.addEventListener("click", () => {
      graphPerspective = graphPerspective === "w" ? "b" : "w";
      renderGraph();
    });
  }
  const engine = $("lens-engine-select");
  if (engine) {
    engine.addEventListener("change", () => {
      engineTouched = true;
      resetAnalysis();
      void setSetting("lens.engine", engine.value).catch(() => {});
    });
  }
  const preset = $("lens-preset-select");
  if (preset) {
    preset.addEventListener("change", () => {
      presetTouched = true;
      resetAnalysis();
      void setSetting("lens.preset", preset.value).catch(() => {});
    });
  }
  document.addEventListener("meel-chess:engine-status-changed", () => {
    void refreshLensEngineAvailability(true);
  });
  window.addEventListener("pagehide", () => {
    if (session?.recordId && session.analysis.some(Boolean)) {
      void persistReview("partial");
    }
  });
  document.addEventListener("keydown", (event) => {
    const view = $("lens-view");
    if (!view || view.classList.contains("hidden")) return;
    const tag = event.target?.tagName;
    if (tag === "INPUT" || tag === "SELECT" || tag === "TEXTAREA") return;
    if (event.target?.closest?.(".meel-select")) return;
    if (event.key === "ArrowLeft") {
      event.preventDefault();
      goToPly(currentPly - 1);
    } else if (event.key === "ArrowRight") {
      event.preventDefault();
      goToPly(currentPly + 1);
    } else if (event.key === "Home") {
      event.preventDefault();
      goToPly(0);
    } else if (event.key === "End") {
      event.preventDefault();
      goToPly(session ? session.moves.length : 0);
    }
  });
}
