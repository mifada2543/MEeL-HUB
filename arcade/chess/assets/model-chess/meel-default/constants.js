/* reference build: MEeL-C₂H₅NO₂ [86b21e6274598daa] */
export const FILES = ["a", "b", "c", "d", "e", "f", "g", "h"];
export const RANKS = ["8", "7", "6", "5", "4", "3", "2", "1"];
export const KNIGHT_OFFSETS = [
  [-2, -1],
  [-2, 1],
  [-1, -2],
  [-1, 2],
  [1, -2],
  [1, 2],
  [2, -1],
  [2, 1],
];
export const KING_OFFSETS = [
  [-1, -1],
  [-1, 0],
  [-1, 1],
  [0, -1],
  [0, 1],
  [1, -1],
  [1, 0],
  [1, 1],
];
export const ROOK_DIRECTIONS = [
  [-1, 0],
  [1, 0],
  [0, -1],
  [0, 1],
];
export const BISHOP_DIRECTIONS = [
  [-1, -1],
  [-1, 1],
  [1, -1],
  [1, 1],
];
export const PIECE_VALUES = { p: 100, n: 320, b: 330, r: 500, q: 900, k: 20000 };
export const PROMOTION_PIECES = ["q", "r", "b", "n"];
export const MATE_SCORE = 100000;
export const QUIESCENCE_MAX_DEPTH = 4;
export const QUIESCENCE_CHECK_MAX_DEPTH = 8;
export const DIFFICULTY_SETTINGS = {
  easy: {
    label: "Mudah",
    depth: 1,
    timeCap: 0,
    blunderRate: 0.25,
    windowCp: 90,
    randomPool: 4,
  },
  medium: { label: "Sedang", depth: 2, timeCap: 0 },
  hard: { label: "Sulit", depth: 4, timeCap: 900 },
  expert: { label: "Ahli", depth: 6, timeCap: 1800 },
  extreme: {
    label: "Berbahaya",
    depth: 8,
    timeCap: 2600,
    checkExtension: true,
  },
  "expert-upgrade": {
    label: "Ahli - Upgrade",
    depth: 6,
    timeCap: 1800,
    checkExtension: true,
  },
  "extreme-upgrade": {
    label: "Berbahaya - Upgrade",
    depth: 8,
    timeCap: 2600,
    checkExtension: true,
  },
};
export const EASY_SETTINGS = DIFFICULTY_SETTINGS.easy;
export const MATE_THRESHOLD = MATE_SCORE - 1000;
export const TT_MAX_ENTRIES = 200000;
export const TT_VERIFY_MIN_DEPTH = 3;

export const ZOBRIST = (() => {
  let seed = 0x811c9dc5;
  const next = () => {
    seed ^= seed << 13;
    seed ^= seed >>> 17;
    seed ^= seed << 5;
    return seed >>> 0;
  };
  const piece = {};
  for (const color of ["w", "b"]) {
    for (const type of ["p", "n", "b", "r", "q", "k"]) {
      const keys = new Uint32Array(64);
      for (let i = 0; i < 64; i++) keys[i] = next();
      piece[color + type] = keys;
    }
  }
  const castling = new Uint32Array(16);
  for (let i = 0; i < 16; i++) castling[i] = next();
  const ep = new Uint32Array(9);
  for (let i = 0; i < 9; i++) ep[i] = next();
  return { piece, castling, ep, turn: next() };
})();

export const PST = {
  p: [
    [0, 0, 0, 0, 0, 0, 0, 0],
    [50, 50, 50, 50, 50, 50, 50, 50],
    [10, 10, 20, 30, 30, 20, 10, 10],
    [5, 5, 10, 25, 25, 10, 5, 5],
    [0, 0, 0, 20, 20, 0, 0, 0],
    [5, -5, -10, 0, 0, -10, -5, 5],
    [5, 10, 10, -20, -20, 10, 10, 5],
    [0, 0, 0, 0, 0, 0, 0, 0],
  ],
  n: [
    [-50, -40, -30, -30, -30, -30, -40, -50],
    [-40, -20, 0, 0, 0, 0, -20, -40],
    [-30, 0, 10, 15, 15, 10, 0, -30],
    [-30, 5, 15, 20, 20, 15, 5, -30],
    [-30, 0, 15, 20, 20, 15, 0, -30],
    [-30, 5, 10, 15, 15, 10, 5, -30],
    [-40, -20, 0, 5, 5, 0, -20, -40],
    [-50, -40, -30, -30, -30, -30, -40, -50],
  ],
  b: [
    [-20, -10, -10, -10, -10, -10, -10, -20],
    [-10, 0, 0, 0, 0, 0, 0, -10],
    [-10, 0, 5, 10, 10, 5, 0, -10],
    [-10, 5, 5, 10, 10, 5, 5, -10],
    [-10, 0, 10, 10, 10, 10, 0, -10],
    [-10, 10, 10, 10, 10, 10, 10, -10],
    [-10, 5, 0, 0, 0, 0, 5, -10],
    [-20, -10, -10, -10, -10, -10, -10, -20],
  ],
  r: [
    [0, 0, 0, 0, 0, 0, 0, 0],
    [5, 10, 10, 10, 10, 10, 10, 5],
    [-5, 0, 0, 0, 0, 0, 0, -5],
    [-5, 0, 0, 0, 0, 0, 0, -5],
    [-5, 0, 0, 0, 0, 0, 0, -5],
    [-5, 0, 0, 0, 0, 0, 0, -5],
    [-5, 0, 0, 0, 0, 0, 0, -5],
    [0, 0, 0, 5, 5, 0, 0, 0],
  ],
  q: [
    [-20, -10, -10, -5, -5, -10, -10, -20],
    [-10, 0, 0, 0, 0, 0, 0, -10],
    [-10, 0, 5, 5, 5, 5, 0, -10],
    [-5, 0, 5, 5, 5, 5, 0, -5],
    [0, 0, 5, 5, 5, 5, 0, -5],
    [-10, 5, 5, 5, 5, 5, 0, -10],
    [-10, 0, 5, 0, 0, 0, 0, -10],
    [-20, -10, -10, -5, -5, -10, -10, -20],
  ],
  k: [
    [-30, -40, -40, -50, -50, -40, -40, -30],
    [-30, -40, -40, -50, -50, -40, -40, -30],
    [-30, -40, -40, -50, -50, -40, -40, -30],
    [-30, -40, -40, -50, -50, -40, -40, -30],
    [-20, -30, -30, -40, -40, -30, -30, -20],
    [-10, -20, -20, -20, -20, -20, -20, -10],
    [20, 20, 0, 0, 0, 0, 20, 20],
    [20, 30, 10, 0, 0, 10, 30, 20],
  ],
};

export const KING_ENDGAME_PST = [
  [-50, -40, -30, -20, -20, -30, -40, -50],
  [-30, -20, -10, 0, 0, -10, -20, -30],
  [-30, -10, 20, 30, 30, 20, -10, -30],
  [-30, -10, 30, 40, 40, 30, -10, -30],
  [-30, -10, 30, 40, 40, 30, -10, -30],
  [-30, -10, 20, 30, 30, 20, -10, -30],
  [-30, -30, 0, 0, 0, 0, -30, -30],
  [-50, -30, -30, -30, -30, -30, -30, -50],
];

export function mateFromScore(score) {
  if (!Number.isFinite(score)) return null;
  if (score >= MATE_THRESHOLD)
    return Math.max(1, Math.ceil((MATE_SCORE - score) / 2));
  if (score <= -MATE_THRESHOLD)
    return -Math.max(1, Math.ceil((MATE_SCORE + score) / 2));
  return null;
}
