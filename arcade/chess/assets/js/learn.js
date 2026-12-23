/* reference build: MEeL-C₂H₅NO₂ [f5890098952a46f9] */
import { ChessGame } from "../model-chess/meel-default/engine.js?v=20261224-2";
import { OPENING_BOOK_LINES } from "./opening-book.js?v=20261224-2";
import {
  applyBookClassification,
  buildBookPrefixes,
  classifyMove,
  detectSacrifice,
  formatEvalForTurn,
  scoreToCp,
  summarizeReview,
} from "./lens-analysis.js?v=20261224-2";
import { createReviewEngine } from "./lens-engines.js?v=20261224-2";

const ANALYSIS_VERSION = "20261223-2";
const STOCKFISH_OPTIONS = { depth: 8, movetime: 180, multiPv: 2 };
const MEEL_UPGRADE_OPTIONS = { depth: 64, timeMs: 800 };
const MEEL_LEVEL = "medium";
const BOOK_PREFIXES = buildBookPrefixes(OPENING_BOOK_LINES);
const BOOK_MAX_PLIES = Math.max(...OPENING_BOOK_LINES.map((line) => line.length));

let active = false;
let history = [];
let generation = 0;
let engine = null;
let engineId = "stockfish";
let selectedEngine = "stockfish";
let enginePromise = null;
let fallbackTried = false;
let engineAttemptIndex = 0;
let working = false;
let pending = new Set();
let analysis = new Map();
let snapshots = new Map();
let reviews = new Map();
let status = "idle";
let errorMessage = "";
let humanColor = null;
let onUpdate = () => {};

function moveToUci(move) {
  if (!move?.from || !move?.to) return null;
  const square = (pos) => "abcdefgh"[pos.c] + (8 - pos.r);
  return (
    square(move.from) +
    square(move.to) +
    (move.promotedPieceType || move.promotion || "")
  );
}

function isBookMove(index) {
  let prefix = "";
  const max = Math.min(index + 1, BOOK_MAX_PLIES);
  for (let i = 0; i < max; i++) {
    prefix += moveToUci(history[i]) || "";
  }
  return BOOK_PREFIXES.has(prefix);
}

function makeReplay(ply) {
  const replay = new ChessGame();
  replay.muteSounds = true;
  const count = Math.max(0, Math.min(Number(ply) || 0, history.length));
  for (let i = 0; i < count; i++) {
    const move = history[i];
    replay.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotedPieceType || move.promotion || null,
    );
  }
  return replay;
}

function makeSnapshot(ply) {
  const replay = makeReplay(ply);
  const legalMoves = replay.generateMoves(replay.turn);
  const historyFens = [new ChessGame().getFen()];
  const walk = new ChessGame();
  walk.muteSounds = true;
  const count = Math.max(0, Math.min(Number(ply) || 0, history.length));
  for (let i = 0; i < count; i++) {
    const move = history[i];
    walk.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotedPieceType || move.promotion || null,
    );
    historyFens.push(walk.getFen());
  }
  return {
    fen: replay.getFen(),
    historyFens,
    board: replay.board.map((row) =>
      row.map((piece) =>
        piece ? { type: piece.type, color: piece.color } : null,
      ),
    ),
    turn: replay.turn,
    legalCount: legalMoves.length,
    legalMoves: legalMoves.map(moveToUci),
    check: replay.isKingInCheck(replay.turn),
  };
}

function terminalAnalysis(snap) {
  if (snap.legalCount > 0) return null;
  if (snap.check) {
    return {
      engine: "terminal",
      bestUci: null,
      lines: [
        {
          multipv: 1,
          score: { cp: null, mate: snap.turn === "w" ? -1 : 1 },
          pv: [],
        },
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

function sanForUci(ply, uci) {
  if (!uci) return "";
  const replay = makeReplay(ply);
  const move = replay.uciToMove(uci);
  if (!move) return uci;
  const result = replay.executeMove(
    move.from.r,
    move.from.c,
    move.to.r,
    move.to.c,
    move.promotion || null,
  );
  if (result === false) return uci;
  const last = replay.history[replay.history.length - 1];
  return last?.algebraic || uci;
}

function serializeMove(move) {
  if (!move) return null;
  return {
    san: move.algebraic,
    color: move.color,
    from: { r: move.from.r, c: move.from.c },
    to: { r: move.to.r, c: move.to.c },
  };
}

function getState() {
  const ply = history.length;
  const lastMove = ply > 0 ? history[ply - 1] : null;
  const reviewEntries = [...reviews.entries()]
    .filter(([index]) => index >= 0 && index < history.length)
    .sort((a, b) => b[0] - a[0]);
  const latestReview = reviewEntries[0] || null;
  const lastReview = latestReview ? latestReview[1] : null;
  const reviewedMove = latestReview
    ? history[latestReview[0]]
    : humanColor
      ? [...history].reverse().find((move) => move.color === humanColor)
      : lastMove;
  return {
    active,
    status,
    engine: engineId,
    preferredEngine: selectedEngine,
    fallback: fallbackTried,
    error: errorMessage,
    ply,
    lastMove: serializeMove(lastMove),
    reviewedMove: serializeMove(reviewedMove),
    lastReview,
    summary: summarizeReview([...reviews.values()]),
  };
}

function notify() {
  try {
    onUpdate(getState());
  } catch (error) {
    console.warn("Gagal memperbarui mode belajar:", error);
  }
}

function updateReview(index) {
  if (index < 0 || index >= history.length) return;
  const move = history[index];
  if (humanColor && move?.color !== humanColor) return;
  const before = analysis.get(index);
  const after = analysis.get(index + 1);
  const snapBefore = snapshots.get(index);
  if (!before || !after || !snapBefore) return;
  const beforeScore = before.lines?.[0]?.score || { cp: 0, mate: null };
  const afterScore = after.lines?.[0]?.score || { cp: 0, mate: null };
  const second = before.lines?.[1]?.score;
  const gap = second
    ? Math.abs(scoreToCp(beforeScore) - scoreToCp(second))
    : 0;
  const isSacrifice = detectSacrifice({
    beforeBoard: snapBefore.board,
    afterBoard: snapshots.get(index + 1)?.board,
    move,
    turn: snapBefore.turn,
    opponentLegalMoves: snapshots.get(index + 1)?.legalMoves,
  });
  const review = classifyMove({
    turn: snapBefore.turn,
    playedUci: moveToUci(move),
    bestUci: before.bestUci,
    before: beforeScore,
    after: afterScore,
    beforeBoard: snapBefore.board,
    afterBoard: snapshots.get(index + 1)?.board,
    afterLegalMoves: snapshots.get(index + 1)?.legalMoves,
    afterCheck: !!snapshots.get(index + 1)?.check,
    previousMove: index > 0 ? history[index - 1] : null,
    isForced: snapBefore.legalCount <= 1,
    isSacrifice,
    secondBestGapCp: gap,
  });
  const finalReview = {
    ...review,
    turn: move.color,
    ply: index + 1,
    san: move.algebraic,
    bestUci: before.bestUci || null,
    bestSan: before.bestUci ? sanForUci(index, before.bestUci) : null,
    beforeEval: formatEvalForTurn(beforeScore, snapBefore.turn),
    afterEval: formatEvalForTurn(afterScore, snapBefore.turn),
  };
  reviews.set(index, applyBookClassification(finalReview, isBookMove(index)));
}

function storeAnalysis(ply, snap, result) {
  snapshots.set(ply, snap);
  analysis.set(ply, result);
  updateReview(ply - 1);
  updateReview(ply);
}

function disposeEngineOnly() {
  if (engine) {
    try {
      engine.dispose();
    } catch {}
  }
  engine = null;
  enginePromise = null;
}

function learnEngineChain() {
  const id = selectedEngine || "stockfish";
  if (id === "stockfish-full") return ["stockfish-full", "stockfish", "meel"];
  if (id === "meel-upgrade") return ["meel-upgrade", "meel"];
  if (id === "meel") return ["meel"];
  return ["stockfish", "meel"];
}

function learnEngineOptions(id) {
  if (id === "stockfish-full") {
    return { depth: 10, movetime: 300, multiPv: 2 };
  }
  if (id === "stockfish") return STOCKFISH_OPTIONS;
  if (id === "meel-upgrade") return MEEL_UPGRADE_OPTIONS;
  return { meelLevel: MEEL_LEVEL };
}

async function ensureEngine() {
  if (engine) return engine;
  if (enginePromise) return enginePromise;
  const runGeneration = generation;
  const chain = learnEngineChain();
  const promise = (async () => {
    let lastError = null;
    while (engineAttemptIndex < chain.length) {
      if (runGeneration !== generation || !active) return null;
      const id = chain[engineAttemptIndex];
      engineAttemptIndex += 1;
      const candidate = createReviewEngine(id, { makeGameAtPly: makeReplay });
      if (!candidate) {
        fallbackTried = true;
        lastError = new Error("Engine ulasan tidak tersedia.");
        continue;
      }
      try {
        await candidate.init();
        if (runGeneration !== generation || !active) {
          try {
            candidate.dispose();
          } catch {}
          return null;
        }
        engine = candidate;
        engineId = id;
        fallbackTried = engineAttemptIndex > 1;
        return candidate;
      } catch (error) {
        fallbackTried = true;
        lastError = error;
        try {
          candidate.dispose();
        } catch {}
      }
    }
    throw lastError || new Error("Engine ulasan tidak tersedia.");
  })();
  enginePromise = promise;
  try {
    return await promise;
  } finally {
    if (enginePromise === promise) enginePromise = null;
  }
}

function enqueue(ply) {
  if (!active || ply < 0 || analysis.has(ply) || pending.has(ply)) return;
  pending.add(ply);
  void pump();
}

async function pump() {
  if (working || !active) return;
  working = true;
  const runGeneration = generation;
  try {
    while (active && runGeneration === generation && pending.size) {
      const ply = Math.min(...pending);
      pending.delete(ply);
      if (analysis.has(ply)) continue;
      const snap = makeSnapshot(ply);
      const terminal = terminalAnalysis(snap);
      if (terminal) {
        storeAnalysis(ply, snap, terminal);
        status = pending.size ? "analyzing" : "ready";
        notify();
        continue;
      }
      let currentEngine;
      try {
        currentEngine = await ensureEngine();
      } catch (error) {
        if (!active || runGeneration !== generation) return;
        status = "error";
        errorMessage = error?.message || "Engine analisis langsung tidak tersedia.";
        notify();
        return;
      }
      if (!active || runGeneration !== generation) return;
      status = fallbackTried ? "fallback" : "analyzing";
      notify();
      const options = learnEngineOptions(engineId);
      let result;
      try {
        result = await currentEngine.analyze(
          { fen: snap.fen, turn: snap.turn, ply, historyFens: snap.historyFens },
          options,
        );
      } catch (error) {
        if (!active || runGeneration !== generation) return;
        const chain = learnEngineChain();
        const currentIndex = chain.indexOf(engineId);
        if (currentIndex >= 0 && currentIndex < chain.length - 1) {
          fallbackTried = true;
          disposeEngineOnly();
          pending.add(ply);
          status = "fallback";
          notify();
          continue;
        }
        status = "error";
        errorMessage = error?.message || "Analisis langsung gagal.";
        notify();
        return;
      }
      if (!active || runGeneration !== generation) return;
      if (result.bestUci && !snap.legalMoves.includes(result.bestUci)) {
        result.bestUci = null;
      }
      storeAnalysis(ply, snap, result);
      status = pending.size ? "analyzing" : "ready";
      errorMessage = "";
      notify();
    }
  } finally {
    if (runGeneration === generation) working = false;
  }
}

function resetState(game) {
  generation += 1;
  active = false;
  pending = new Set();
  working = false;
  analysis = new Map();
  snapshots = new Map();
  reviews = new Map();
  status = "idle";
  errorMessage = "";
  engineId = selectedEngine;
  enginePromise = null;
  engineAttemptIndex = 0;
  fallbackTried = false;
  humanColor = null;
  history = game?.history || [];
}

export function initLearn(callback) {
  onUpdate = typeof callback === "function" ? callback : () => {};
}

function enqueueLatestReview() {
  if (!history.length) {
    enqueue(0);
    return;
  }
  let target = history.length - 1;
  if (humanColor) {
    target = -1;
    for (let i = history.length - 1; i >= 0; i--) {
      if (history[i]?.color === humanColor) {
        target = i;
        break;
      }
    }
  }
  if (target < 0) {
    enqueue(history.length);
    return;
  }
  enqueue(target);
  enqueue(target + 1);
}

export function startLearn(game, options = {}) {
  if (!game) return;
  if (engine) disposeEngineOnly();
  const requested = options.engineId || options.engine;
  selectedEngine =
    requested === "stockfish-full" ||
    requested === "meel" ||
    requested === "meel-upgrade" ||
    requested === "stockfish"
      ? requested
      : "stockfish";
  resetState(game);
  humanColor =
    game.gameMode === "ai"
      ? options.humanColor === "b"
        ? "b"
        : "w"
      : null;
  active = true;
  fallbackTried = false;
  status = "analyzing";
  notify();
  enqueueLatestReview();
}

export function onLearnMove(game) {
  if (!active || !game) return;
  const lastMove = game.history[game.history.length - 1];
  if (humanColor && lastMove?.color !== humanColor) return;
  history = game.history;
  enqueueLatestReview();
  status = pending.size ? "analyzing" : status;
  notify();
}

function pauseLearn() {
  if (!active) return;
  active = false;
  generation += 1;
  pending = new Set();
  working = false;
  enginePromise = null;
  status = "idle";
  disposeEngineOnly();
  notify();
}

function resumeLearn(game) {
  if (!game || active) return;
  if (engine && fallbackTried) disposeEngineOnly();
  history = game.history;
  active = true;
  fallbackTried = false;
  engineAttemptIndex = 0;
  generation += 1;
  pending = new Set();
  working = false;
  enginePromise = null;
  errorMessage = "";
  enqueueLatestReview();
  status = pending.size ? "analyzing" : "ready";
  notify();
}

export function stopLearn(options = {}) {
  active = false;
  generation += 1;
  pending = new Set();
  working = false;
  enginePromise = null;
  status = "idle";
  if (options.dispose !== false) disposeEngineOnly();
  notify();
}

export function clearLearn() {
  stopLearn({ dispose: true });
  resetState(null);
  notify();
}

export function getLearnReview(gameId) {
  if (!gameId) return null;
  const analysisObject = {};
  let lastPly = 0;
  for (const [ply, result] of analysis) {
    if (!result) continue;
    analysisObject[ply] = {
      engine: result.engine || engineId,
      bestUci: result.bestUci || null,
      lines: (result.lines || []).slice(0, 2).map((line) => ({
        multipv: line.multipv,
        score: line.score,
        pv: (line.pv || []).slice(0, 16),
      })),
      depth: Number(result.depth) || 0,
    };
    lastPly = Math.max(lastPly, ply + 1);
  }
  const reviewObject = {};
  for (const [index, review] of reviews) {
    if (review) reviewObject[index] = review;
  }
  if (!Object.keys(analysisObject).length) return null;
  const eligibleIndices = [...Array(history.length).keys()].filter(
    (index) => !humanColor || history[index]?.color === humanColor,
  );
  const complete =
    eligibleIndices.length > 0 &&
    eligibleIndices.every((index) => reviews.has(index));
  return {
    gameId,
    updatedAt: Date.now(),
    status: complete ? "complete" : "partial",
    engine: engineId,
    preset: "quick",
    analysisVersion: ANALYSIS_VERSION,
    analysis: analysisObject,
    reviews: reviewObject,
    summary: summarizeReview([...reviews.values()]),
    lastPly,
    totalPlies: history.length + 1,
  };
}

export function hasLearnData() {
  return analysis.size > 0 || reviews.size > 0;
}

export { pauseLearn, resumeLearn };
export function isLearnActive() {
  return active;
}
