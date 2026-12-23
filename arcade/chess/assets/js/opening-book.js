/* reference build: MEeL-C₂H₅NO₂ [00c2d53a0ea42cfa] */
export const OPENING_BOOK_LINES = [
  ["e2e4", "e7e5", "g1f3", "b8c6", "f1c4", "f8c5", "d2d3", "g8f6"],
  ["e2e4", "e7e5", "g1f3", "b8c6", "f1b5", "a7a6", "b5a4", "g8f6"],
  ["e2e4", "e7e5", "g1f3", "b8c6", "d2d4", "e5d4", "f3d4", "g8f6"],
  ["e2e4", "e7e5", "b1c3", "g8f6", "f1c4", "f8b4", "d2d3", "d7d6"],
  ["e2e4", "c7c5", "g1f3", "d7d6", "d2d4", "c5d4", "f3d4", "g8f6"],
  ["e2e4", "c7c5", "g1f3", "d7d6", "d2d4", "c5d4", "f3d4", "g7g6"],
  ["e2e4", "e7e6", "d2d4", "d7d5", "b1c3", "g8f6", "e4e5", "f6d7"],
  ["e2e4", "c7c6", "d2d4", "d7d5", "b1c3", "d5e4", "c3e4", "c8f5"],
  ["e2e4", "d7d5", "e4d5", "d8d5", "b1c3", "d5a5", "g1f3", "g8f6"],
  ["e2e4", "g8f6", "e4e5", "f6d5", "d2d4", "d7d6", "g1f3", "g7g6"],
  ["d2d4", "d7d5", "c2c4", "e7e6", "b1c3", "g8f6", "g1f3", "f8e7"],
  ["d2d4", "d7d5", "c2c4", "d5c4", "g1f3", "g8f6", "e2e3", "e7e6"],
  ["d2d4", "d7d5", "c2c4", "c7c6", "g1f3", "g8f6", "b1c3", "d5c4"],
  ["d2d4", "d7d5", "c2c4", "c7c6", "g1f3", "g8f6", "b1c3", "e7e6"],
  ["d2d4", "g8f6", "c2c4", "g7g6", "b1c3", "f8g7", "e2e4", "d7d6"],
  ["d2d4", "g8f6", "c2c4", "e7e6", "b1c3", "f8b4", "e2e3", "e8g8"],
  ["d2d4", "g8f6", "c2c4", "g7g6", "b1c3", "d7d5", "c4d5", "f6d5"],
  ["d2d4", "g8f6", "c2c4", "c7c5", "d4d5", "e7e6", "b1c3", "e6d5"],
  ["d2d4", "g8f6", "c2c4", "e7e6", "g1f3", "d7d5", "g2g3", "f8e7"],
  ["d2d4", "f7f5", "g1f3", "g8f6", "g2g3", "e7e6", "f1g2", "f8e7"],
  ["c2c4", "c7c5", "b1c3", "b8c6", "g1f3", "g8f6", "g2g3", "e7e6"],
  ["c2c4", "e7e5", "b1c3", "g8f6", "g1f3", "b8c6", "g2g3", "d7d5"],
  ["g1f3", "d7d5", "c2c4", "e7e6", "g2g3", "g8f6", "f1g2", "f8e7"],
  ["g1f3", "d7d5", "g2g3", "g8f6", "f1g2", "e7e6", "e2e4", "f8e7"],
];
const OPENING_BOOK_MAX_PLIES = 8;
const START_FEN = "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1";

export function getOpeningBookMove(game) {
  if (!game || game.useOpeningBook !== true) return null;
  if (game.history.length >= OPENING_BOOK_MAX_PLIES) return null;
  if (game.history.length === 0 && !game.getFen().startsWith(START_FEN)) return null;
  const played = game.history.map((move) => game.moveToUci(move));
  const candidates = [];
  for (const line of OPENING_BOOK_LINES) {
    if (line.length <= played.length) continue;
    let matches = true;
    for (let i = 0; i < played.length; i++) {
      if (line[i] !== played[i]) {
        matches = false;
        break;
      }
    }
    const next = line[played.length];
    if (matches && !candidates.includes(next)) candidates.push(next);
  }
  if (!candidates.length) return null;
  const moves = game.generateMoves(game.turn);
  const legal = [];
  for (const uci of candidates) {
    const candidate = game.uciToMove(uci);
    const move = moves.find((item) => game.sameMove(item, candidate));
    if (move && !legal.some((item) => game.sameMove(item, move))) legal.push(move);
  }
  if (!legal.length) return null;
  const rng = game.rng || Math.random;
  return legal[Math.min(legal.length - 1, Math.floor(rng() * legal.length))];
}
