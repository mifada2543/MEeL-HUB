/* reference build: MEeL-C₂H₅NO₂ [c8f2a1e4b7d9035f] */
export const LAST_GAME_KEY = "meelChessLastGame";
const LAST_GAME_VERSION = 1;
const MAX_MOVES = 4096;
const AI_MODELS = ["meel", "stockfish-lite", "stockfish"];
const AI_LEVELS = [
  "easy",
  "medium",
  "hard",
  "expert",
  "extreme",
  "expert-upgrade",
  "extreme-upgrade",
];
const RESULT_STATUSES = ["checkmate", "stalemate", "draw", "resign"];

function getStorage() {
  try {
    return globalThis.localStorage || null;
  } catch {
    return null;
  }
}

function normalizeSquare(value) {
  if (!value || typeof value !== "object") return null;
  if (!Number.isInteger(value.r) || !Number.isInteger(value.c)) return null;
  if (value.r < 0 || value.r > 7 || value.c < 0 || value.c > 7) return null;
  return { r: value.r, c: value.c };
}

function normalizeMove(move) {
  if (!move || typeof move !== "object") return null;
  const from = normalizeSquare(move.from);
  const to = normalizeSquare(move.to);
  if (!from || !to) return null;
  const promotion = move.promotedPieceType || move.promotion || null;
  if (promotion !== null && !["q", "r", "b", "n"].includes(promotion)) return null;
  return { from, to, promotedPieceType: promotion };
}

function normalizePlayerName(value, fallback) {
  const name =
    typeof value === "string"
      ? value.replace(/\s+/g, " ").trim().slice(0, 24)
      : "";
  return name || fallback;
}

function normalizePlayers(players, mode) {
  if (mode !== "local") return null;
  return {
    w: normalizePlayerName(players?.w, "Pemain 1"),
    b: normalizePlayerName(players?.b, "Pemain 2"),
  };
}

function normalizeResult(result) {
  if (result === null || result === undefined) return null;
  if (typeof result !== "object" || !RESULT_STATUSES.includes(result.status)) return null;
  const normalized = { status: result.status };
  if (result.winner === "w" || result.winner === "b") normalized.winner = result.winner;
  if (result.side === "w" || result.side === "b") normalized.side = result.side;
  if (typeof result.reason === "string" && result.reason) {
    normalized.reason = result.reason.slice(0, 80);
  }
  return normalized;
}

function normalizeAi(ai) {
  if (!ai || typeof ai !== "object") return null;
  return {
    model: AI_MODELS.includes(ai.model) ? ai.model : "meel",
    difficulty: AI_LEVELS.includes(ai.difficulty) ? ai.difficulty : "easy",
    color: ai.color === "b" ? "b" : "w",
    usedModel: AI_MODELS.includes(ai.usedModel) ? ai.usedModel : null,
    fallbackModel: AI_MODELS.includes(ai.fallbackModel) ? ai.fallbackModel : null,
  };
}

function normalizeSnapshot(data) {
  if (!data || typeof data !== "object") return null;
  if (data.version !== LAST_GAME_VERSION) return null;
  if (data.mode !== "local" && data.mode !== "ai") return null;
  if (!Array.isArray(data.moves) || data.moves.length === 0 || data.moves.length > MAX_MOVES) {
    return null;
  }
  const moves = [];
  for (const raw of data.moves) {
    const move = normalizeMove(raw);
    if (!move) return null;
    moves.push(move);
  }
  if (data.result != null && !normalizeResult(data.result)) return null;
  return {
    version: LAST_GAME_VERSION,
    savedAt: Number.isFinite(data.savedAt) && data.savedAt > 0 ? data.savedAt : 0,
    id: typeof data.id === "string" ? data.id.slice(0, 128) : "",
    startedAt: Number.isFinite(data.startedAt) && data.startedAt > 0 ? data.startedAt : 0,
    saved: data.saved === true,
    learn: data.learn === true,
    mode: data.mode,
    moves,
    result: normalizeResult(data.result),
    players: normalizePlayers(data.players, data.mode),
    ai: data.mode === "ai" ? normalizeAi(data.ai) : null,
    localFlipped: data.localFlipped === true,
    manualFlipped: data.manualFlipped === true,
  };
}

export function saveLastGame(snapshot) {
  const storage = getStorage();
  if (!storage) return false;
  const normalized = normalizeSnapshot({
    ...snapshot,
    version: LAST_GAME_VERSION,
    savedAt: Date.now(),
  });
  if (!normalized) return false;
  try {
    storage.setItem(LAST_GAME_KEY, JSON.stringify(normalized));
    return true;
  } catch {
    return false;
  }
}

export function loadLastGame() {
  const storage = getStorage();
  if (!storage) return null;
  let raw;
  try {
    raw = storage.getItem(LAST_GAME_KEY);
  } catch {
    return null;
  }
  if (!raw) return null;
  let parsed;
  try {
    parsed = JSON.parse(raw);
  } catch {
    parsed = null;
  }
  const normalized = normalizeSnapshot(parsed);
  if (!normalized) {
    clearLastGame();
    return null;
  }
  return normalized;
}

export function isResumableLastGame(snapshot) {
  return (
    !!snapshot &&
    !snapshot.result &&
    Array.isArray(snapshot.moves) &&
    snapshot.moves.length > 0
  );
}

export function clearLastGame() {
  const storage = getStorage();
  if (!storage) return false;
  try {
    storage.removeItem(LAST_GAME_KEY);
    return true;
  } catch {
    return false;
  }
}
