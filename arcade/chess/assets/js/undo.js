/* reference build: MEeL-C₂H₅NO₂ [undo-v1] */
export function undoPliesForGame({
  mode = "local",
  history = [],
  aiPlayerColor = "w",
  isGameOver = false,
  blocked = false,
} = {}) {
  if (isGameOver || blocked) return 0;
  const moves = Array.isArray(history) ? history : [];
  if (mode === "local") return moves.length > 0 ? 1 : 0;
  if (mode !== "ai") return 0;
  if (!moves.length) return 0;
  const humanColor = aiPlayerColor === "b" ? "b" : "w";
  const last = moves[moves.length - 1];
  if (last?.color === humanColor) return 1;
  const previous = moves[moves.length - 2];
  return previous?.color === humanColor ? 2 : 0;
}

export function applyUndo(game, count) {
  if (
    !game ||
    !Number.isInteger(count) ||
    count <= 0 ||
    !Array.isArray(game.history) ||
    game.history.length < count
  ) {
    return { ok: false, count: 0, remaining: 0, terminal: null };
  }
  const remaining = game.history.slice(0, game.history.length - count);
  const oldMute = game.muteSounds;
  game.reset();
  game.muteSounds = true;
  let terminal = null;
  try {
    for (const move of remaining) {
      const result = game.executeMove(
        move.from.r,
        move.from.c,
        move.to.r,
        move.to.c,
        move.promotedPieceType || move.promotion || null,
      );
      if (!result || result === false || result === "promotion") {
        return { ok: false, count: 0, remaining: 0, terminal: null };
      }
      if (result.status !== "success") terminal = result;
    }
  } finally {
    game.muteSounds = oldMute;
  }
  game.isGameOver = !!terminal;
  return { ok: true, count, remaining: remaining.length, terminal };
}
