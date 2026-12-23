/* reference build: MEeL-C₂H₅NO₂ */
export function normalizePlayerName(value, fallback = "") {
  const name =
    typeof value === "string"
      ? value.replace(/\s+/g, " ").trim().slice(0, 24)
      : "";
  return name || fallback;
}

function colorWord(color) {
  return color === "w" ? "putih" : color === "b" ? "hitam" : "";
}

function turnFromFen(fen) {
  const parts = String(fen || "").trim().split(/\s+/);
  return parts[1] === "b" ? "b" : parts[1] === "w" ? "w" : null;
}

export function humanColorForGame(game = {}) {
  if (game.playerColor === "w" || game.playerColor === "b") return game.playerColor;
  // legacy records stored the human player's color in aiColor
  if (game.aiColor === "w" || game.aiColor === "b") return game.aiColor;
  return null;
}

export function humanAccuracyForGame(game = {}, review = null) {
  if (game.mode !== "ai") return null;
  const color = humanColorForGame(game);
  const value = color ? review?.summary?.accuracy?.[color] : null;
  return Number.isFinite(value) ? value : null;
}

export function formatDrawReason(result, game = {}) {
  const reason = result?.reason || "";
  if (result?.status === "stalemate" || reason === "stalemate") {
    const side =
      result?.side === "w" || result?.side === "b"
        ? result.side
        : turnFromFen(game?.finalFen);
    return side
      ? `tidak ada langkah legal (${colorWord(side)})`
      : "tidak ada langkah legal";
  }
  if (reason === "Threefold repetition" || reason === "threefold") {
    return "3 langkah berulang";
  }
  if (reason === "Insufficient material" || reason === "insufficient-material") {
    return "kehabisan bidak";
  }
  if (reason === "50-move rule") return "aturan 50 langkah";
  if (reason === "Agreement" || reason === "agreement") return "kesepakatan";
  return reason || "alasan tidak diketahui";
}

export function formatGameResult(result, game = {}) {
  if (!result) return "Selesai";
  const isDraw =
    result.status === "draw" ||
    result.status === "stalemate" ||
    result.reason === "stalemate";
  if (isDraw) {
    return `permainan seri · ${formatDrawReason(result, game)}`;
  }
  const winner =
    result.winner === "w" || result.winner === "b" ? result.winner : null;
  if (!winner) {
    if (result.reason) {
      return `permainan seri · ${formatDrawReason(result, game)}`;
    }
    return "Selesai";
  }
  const color = colorWord(winner);
  if (game.mode === "ai") {
    const playerColor = humanColorForGame(game);
    if (!playerColor) return `${color} menang`;
    return `${winner === playerColor ? "pemain" : "bot"} menang sebagai ${color}`;
  }
  if (game.mode === "local") {
    const rawName = game.players?.[winner];
    const name = normalizePlayerName(rawName, "");
    return `${name || "pemain"} menang sebagai ${color}`;
  }
  return `${color} menang`;
}
