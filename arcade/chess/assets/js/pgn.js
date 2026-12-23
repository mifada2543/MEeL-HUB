/* reference build: MEeL-C₂H₅NO₂ [pgn-v1] */
import { humanColorForGame, normalizePlayerName } from "./result-format.js?v=20261223-13";

const AI_MODELS = {
  meel: "MEeL",
  "stockfish-lite": "Stockfish Lite",
  stockfish: "Stockfish",
};
const DIFFICULTY = {
  easy: "Mudah",
  medium: "Sedang",
  hard: "Sulit",
  expert: "Ahli",
  extreme: "Berbahaya",
  "expert-upgrade": "Ahli - Upgrade",
  "extreme-upgrade": "Berbahaya - Upgrade",
};

function headerValue(value) {
  return String(value ?? "")
    .replace(/\\/g, "\\\\")
    .replace(/"/g, '\\"')
    .replace(/[\r\n]+/g, " ")
    .trim();
}

function dateValue(timestamp) {
  const date = new Date(Number(timestamp) || Date.now());
  if (Number.isNaN(date.getTime())) return "????.??.??";
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}.${month}.${day}`;
}

export function pgnResult(result) {
  if (!result) return "*";
  if (result.winner === "w") return "1-0";
  if (result.winner === "b") return "0-1";
  if (
    result.status === "draw" ||
    result.status === "stalemate" ||
    result.reason === "stalemate"
  ) {
    return "1/2-1/2";
  }
  return "*";
}

function fallbackMove(move) {
  if (!move?.from || !move?.to) return "";
  const square = (pos) => "abcdefgh"[pos.c] + (8 - pos.r);
  return (
    square(move.from) +
    square(move.to) +
    String(move.promotedPieceType || move.promotion || "").toLowerCase()
  );
}

function playersFor(game) {
  if (game.mode === "ai") {
    const humanColor = humanColorForGame(game) || "w";
    const modelKey = game.aiModelUsed || game.aiModel;
    const model = AI_MODELS[modelKey] || modelKey || "AI";
    const level = DIFFICULTY[game.difficulty] || game.difficulty || "";
    const botName = level ? `${model} (${level})` : model;
    return humanColor === "w"
      ? { white: "Pemain", black: botName }
      : { white: botName, black: "Pemain" };
  }
  return {
    white: normalizePlayerName(game.players?.w, "Pemain 1"),
    black: normalizePlayerName(game.players?.b, "Pemain 2"),
  };
}

function wrapMovetext(tokens, width = 80) {
  const lines = [];
  let line = "";
  for (const token of tokens) {
    if (!line) {
      line = token;
    } else if (line.length + 1 + token.length <= width) {
      line += ` ${token}`;
    } else {
      lines.push(line);
      line = token;
    }
  }
  if (line) lines.push(line);
  return lines.join("\n");
}

export function gameToPgn(game = {}) {
  const moves = Array.isArray(game.moves) ? game.moves : [];
  const players = playersFor(game);
  const result = pgnResult(game.result);
  const modeLabel =
    game.mode === "ai" ? "Lawan Komputer" : "Lawan Teman";
  const event = `MEeL-Chess - ${modeLabel}`;
  const headers = [
    `[Event "${headerValue(event)}"]`,
    `[Site "Lokal"]`,
    `[Date "${dateValue(game.finishedAt || game.createdAt)}"]`,
    `[Round "-"]`,
    `[White "${headerValue(players.white)}"]`,
    `[Black "${headerValue(players.black)}"]`,
    `[Result "${result}"]`,
  ];
  const tokens = [];
  for (let i = 0; i < moves.length; i += 2) {
    const white = moves[i]?.algebraic || moves[i]?.san || fallbackMove(moves[i]);
    const black = moves[i + 1]?.algebraic || moves[i + 1]?.san || fallbackMove(moves[i + 1]);
    const number = Math.floor(i / 2) + 1;
    if (white) {
      tokens.push(`${number}.`, white);
      if (black) tokens.push(black);
    }
  }
  tokens.push(result);
  const movetext = wrapMovetext(tokens);
  return `${headers.join("\n")}\n\n${movetext}\n`;
}

export function pgnFilename(game = {}) {
  const raw = String(game.id || "").replace(/[^a-zA-Z0-9_-]/g, "").slice(0, 32);
  return `meel-chess-${raw || "game"}.pgn`;
}
