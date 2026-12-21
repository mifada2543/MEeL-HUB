/* reference build: MEeL-C4H9NO2 [c3482e52023068bd] */
import { sounds } from "./audio.js";

const FILES = ["a", "b", "c", "d", "e", "f", "g", "h"];
const RANKS = ["8", "7", "6", "5", "4", "3", "2", "1"];
const KNIGHT_OFFSETS = [
  [-2, -1],
  [-2, 1],
  [-1, -2],
  [-1, 2],
  [1, -2],
  [1, 2],
  [2, -1],
  [2, 1],
];
const KING_OFFSETS = [
  [-1, -1],
  [-1, 0],
  [-1, 1],
  [0, -1],
  [0, 1],
  [1, -1],
  [1, 0],
  [1, 1],
];
const ROOK_DIRECTIONS = [
  [-1, 0],
  [1, 0],
  [0, -1],
  [0, 1],
];
const BISHOP_DIRECTIONS = [
  [-1, -1],
  [-1, 1],
  [1, -1],
  [1, 1],
];
const PIECE_VALUES = { p: 100, n: 320, b: 330, r: 500, q: 900, k: 20000 };
const PROMOTION_PIECES = ["q", "r", "b", "n"];
const MATE_SCORE = 100000;
const QUIESCENCE_MAX_DEPTH = 4;
const DIFFICULTY_SETTINGS = {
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
};
const EASY_SETTINGS = DIFFICULTY_SETTINGS.easy;
const MATE_THRESHOLD = MATE_SCORE - 1000;
const TT_MAX_ENTRIES = 200000;
const TT_VERIFY_MIN_DEPTH = 3;

const ZOBRIST = (() => {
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

const PST = {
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

const KING_ENDGAME_PST = [
  [-50, -40, -30, -20, -20, -30, -40, -50],
  [-30, -20, -10, 0, 0, -10, -20, -30],
  [-30, -10, 20, 30, 30, 20, -10, -30],
  [-30, -10, 30, 40, 40, 30, -10, -30],
  [-30, -10, 30, 40, 40, 30, -10, -30],
  [-30, -10, 20, 30, 30, 20, -10, -30],
  [-30, -30, 0, 0, 0, 0, -30, -30],
  [-50, -30, -30, -30, -30, -30, -30, -50],
];

function mateFromScore(score) {
  if (!Number.isFinite(score)) return null;
  if (score >= MATE_THRESHOLD)
    return Math.max(1, Math.ceil((MATE_SCORE - score) / 2));
  if (score <= -MATE_THRESHOLD)
    return -Math.max(1, Math.ceil((MATE_SCORE + score) / 2));
  return null;
}

export class ChessGame {
  constructor() {
    this.gameMode = "local";
    this.aiDifficulty = "easy";
    this.muteSounds = false;
    this.rng = Math.random;
    this.trackZobrist = false;
    this.searchRepetition = null;
    this.zobristHash = 0;
    this.searchNodes = 0;
    this.nodeLimit = 0;
    this.lastCompletedDepth = 0;
    this.lastSearchInfo = null;
    this.reset();
  }
  reset() {
    this.board = this.createInitialBoard();
    this.turn = "w";
    this.history = [];
    this.captured = { w: [], b: [] };
    this.kingPositions = { w: { r: 7, c: 4 }, b: { r: 0, c: 4 } };
    this.castlingRights = { w: { k: true, q: true }, b: { k: true, q: true } };
    this.enPassantTarget = null;
    this.activeSquare = null;
    this.validMoves = [];
    this.lastMove = null;
    this.isGameOver = false;
    this.promotionPending = null;
    this.lastCapturedPiece = null;
    this.lastMoveType = null;
    this.halfMoveClock = 0;
    this.positionHistory = {};
    this.zobristHash = this.computeZobristHash();
    this.positionHistory[this.getBoardHash()] = 1;
  }
  createInitialBoard() {
    const board = Array(8)
      .fill(null)
      .map(() => Array(8).fill(null));
    const majorBlack = ["r", "n", "b", "q", "k", "b", "n", "r"];
    for (let c = 0; c < 8; c++) {
      board[0][c] = { type: majorBlack[c], color: "b" };
      board[1][c] = { type: "p", color: "b" };
    }
    const majorWhite = ["r", "n", "b", "q", "k", "b", "n", "r"];
    for (let c = 0; c < 8; c++) {
      board[6][c] = { type: "p", color: "w" };
      board[7][c] = { type: majorWhite[c], color: "w" };
    }
    return board;
  }
  getPiece(r, c) {
    if (r < 0 || r >= 8 || c < 0 || c >= 8) return null;
    return this.board[r][c];
  }
  movePiece(fromR, fromC, toR, toC, simulate = false) {
    const piece = this.board[fromR][fromC];
    const target = this.board[toR][toC];
    if (piece.type === "k") {
      this.kingPositions[piece.color] = { r: toR, c: toC };
    }
    this.board[toR][toC] = piece;
    this.board[fromR][fromC] = null;
    return target;
  }
  undoMovePiece(fromR, fromC, toR, toC, originalPiece, originalTarget) {
    this.board[fromR][fromC] = originalPiece;
    this.board[toR][toC] = originalTarget;
    if (originalPiece.type === "k") {
      this.kingPositions[originalPiece.color] = { r: fromR, c: fromC };
    }
  }
  getAlgebraicNotation(fromR, fromC, toR, toC, piece, captured, isCastling) {
    if (isCastling === "k") return "O-O";
    if (isCastling === "q") return "O-O-O";
    let notation = "";
    if (piece.type === "p") {
      if (captured) notation += FILES[fromC];
    } else {
      notation += piece.type.toUpperCase();
      const others = [];
      for (let r = 0; r < 8; r++) {
        for (let c = 0; c < 8; c++) {
          if (r === fromR && c === fromC) continue;
          const other = this.board[r][c];
          if (!other || other.type !== piece.type || other.color !== piece.color)
            continue;
          if (
            this.getValidMoves(r, c, piece.color).some(
              (m) => m.r === toR && m.c === toC,
            )
          )
            others.push({ r, c });
        }
      }
      if (others.length > 0) {
        const sameFile = others.some((o) => o.c === fromC);
        const sameRank = others.some((o) => o.r === fromR);
        if (!sameFile) notation += FILES[fromC];
        else if (!sameRank) notation += RANKS[fromR];
        else notation += FILES[fromC] + RANKS[fromR];
      }
    }
    if (captured) notation += "x";
    notation += FILES[toC] + RANKS[toR];
    return notation;
  }
  getFen() {
    let placement = "";
    for (let r = 0; r < 8; r++) {
      let empty = 0;
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (!piece) {
          empty++;
          continue;
        }
        if (empty) {
          placement += empty;
          empty = 0;
        }
        const letter = piece.type;
        placement += piece.color === "w" ? letter.toUpperCase() : letter;
      }
      if (empty) placement += empty;
      if (r < 7) placement += "/";
    }
    const castling =
      (this.castlingRights.w.k ? "K" : "") +
      (this.castlingRights.w.q ? "Q" : "") +
      (this.castlingRights.b.k ? "k" : "") +
      (this.castlingRights.b.q ? "q" : "");
    const ep = this.enPassantTarget
      ? FILES[this.enPassantTarget.c] + RANKS[this.enPassantTarget.r]
      : "-";
    const fullMove = Math.floor(this.history.length / 2) + 1;
    return `${placement} ${this.turn} ${castling || "-"} ${ep} ${this.halfMoveClock} ${fullMove}`;
  }
  moveToUci(move) {
    if (!move || !move.from || !move.to) return null;
    const from = FILES[move.from.c] + RANKS[move.from.r];
    const to = FILES[move.to.c] + RANKS[move.to.r];
    return from + to + (move.promotion || "");
  }
  uciToMove(uci) {
    if (typeof uci !== "string" || !/^[a-h][1-8][a-h][1-8][qrbn]?$/.test(uci))
      return null;
    const promotion = uci[4] && PROMOTION_PIECES.includes(uci[4]) ? uci[4] : null;
    return {
      from: { r: 8 - Number(uci[1]), c: uci.charCodeAt(0) - 97 },
      to: { r: 8 - Number(uci[3]), c: uci.charCodeAt(2) - 97 },
      promotion,
    };
  }
  getBoardHash() {
    let s = "";
    for (let r = 0; r < 8; r++)
      for (let c = 0; c < 8; c++)
        s += this.board[r][c]
          ? this.board[r][c].type + this.board[r][c].color
          : "-";
    s += this.turn;
    s +=
      (this.castlingRights.w.k ? "K" : "") +
      (this.castlingRights.w.q ? "Q" : "") +
      (this.castlingRights.b.k ? "k" : "") +
      (this.castlingRights.b.q ? "q" : "");
    s += this.getEnPassantHash();
    return s;
  }
  getEnPassantHash() {
    const ep = this.enPassantTarget;
    if (!ep) return "-";
    const direction = this.turn === "w" ? -1 : 1;
    const pawnRow = ep.r - direction;
    for (const pawnCol of [ep.c - 1, ep.c + 1]) {
      const pawn = this.getPiece(pawnRow, pawnCol);
      if (pawn && pawn.type === "p" && pawn.color === this.turn)
        return FILES[ep.c] + RANKS[ep.r];
    }
    return "-";
  }
  castlingHashIndex() {
    return (
      (this.castlingRights.w.k ? 1 : 0) |
      (this.castlingRights.w.q ? 2 : 0) |
      (this.castlingRights.b.k ? 4 : 0) |
      (this.castlingRights.b.q ? 8 : 0)
    );
  }
  epHashIndex() {
    return this.enPassantTarget ? this.enPassantTarget.c : 8;
  }
  computeZobristHash() {
    let hash = 0;
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (piece) hash ^= ZOBRIST.piece[piece.color + piece.type][r * 8 + c];
      }
    }
    if (this.turn === "b") hash ^= ZOBRIST.turn;
    hash ^= ZOBRIST.castling[this.castlingHashIndex()];
    hash ^= ZOBRIST.ep[this.epHashIndex()];
    return hash >>> 0;
  }
  isInsufficientMaterial() {
    const minors = [];
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (!piece || piece.type === "k") continue;
        if (piece.type === "p" || piece.type === "r" || piece.type === "q")
          return false;
        minors.push({ type: piece.type, squareColor: (r + c) % 2 });
      }
    }
    if (minors.length <= 1) return true;
    if (
      minors.length === 2 &&
      minors[0].type === "b" &&
      minors[1].type === "b" &&
      minors[0].squareColor === minors[1].squareColor
    )
      return true;
    return false;
  }
  isSquareAttacked(r, c, byColor) {
    const pawnRow = r + (byColor === "w" ? 1 : -1);
    for (const dc of [-1, 1]) {
      const pawn = this.getPiece(pawnRow, c + dc);
      if (pawn && pawn.type === "p" && pawn.color === byColor) return true;
    }
    for (const [dr, dc] of KNIGHT_OFFSETS) {
      const piece = this.getPiece(r + dr, c + dc);
      if (piece && piece.type === "n" && piece.color === byColor) return true;
    }
    for (const [dr, dc] of KING_OFFSETS) {
      const piece = this.getPiece(r + dr, c + dc);
      if (piece && piece.type === "k" && piece.color === byColor) return true;
    }
    for (const [dr, dc] of ROOK_DIRECTIONS) {
      let rr = r + dr;
      let cc = c + dc;
      while (rr >= 0 && rr < 8 && cc >= 0 && cc < 8) {
        const piece = this.board[rr][cc];
        if (piece) {
          if (
            piece.color === byColor &&
            (piece.type === "r" || piece.type === "q")
          )
            return true;
          break;
        }
        rr += dr;
        cc += dc;
      }
    }
    for (const [dr, dc] of BISHOP_DIRECTIONS) {
      let rr = r + dr;
      let cc = c + dc;
      while (rr >= 0 && rr < 8 && cc >= 0 && cc < 8) {
        const piece = this.board[rr][cc];
        if (piece) {
          if (
            piece.color === byColor &&
            (piece.type === "b" || piece.type === "q")
          )
            return true;
          break;
        }
        rr += dr;
        cc += dc;
      }
    }
    return false;
  }
  isKingInCheck(color) {
    const king = this.kingPositions[color];
    if (!king) return false;
    return this.isSquareAttacked(
      king.r,
      king.c,
      color === "w" ? "b" : "w",
    );
  }
  getPseudoMoves(r, c, color = this.turn) {
    const piece = this.board[r] && this.board[r][c];
    if (!piece || piece.color !== color) return [];
    const moves = [];
    const enemyColor = color === "w" ? "b" : "w";
    switch (piece.type) {
      case "p": {
        const dir = color === "w" ? -1 : 1;
        const startRank = color === "w" ? 6 : 1;
        const nextR = r + dir;
        if (nextR >= 0 && nextR < 8 && !this.board[nextR][c]) {
          moves.push({ r: nextR, c });
          const jumpR = r + 2 * dir;
          if (r === startRank && !this.board[jumpR][c])
            moves.push({ r: jumpR, c });
        }
        for (const col of [c - 1, c + 1]) {
          if (col < 0 || col > 7 || nextR < 0 || nextR > 7) continue;
          const target = this.board[nextR][col];
          if (target && target.color === enemyColor)
            moves.push({ r: nextR, c: col });
        }
        let ep = this.enPassantTarget;
        if (!ep && this.history.length > 0) {
          const last = this.history[this.history.length - 1];
          if (
            last.piece === "p" &&
            last.color === enemyColor &&
            Math.abs(last.from.r - last.to.r) === 2
          ) {
            ep = { r: (last.from.r + last.to.r) / 2, c: last.to.c };
          }
        }
        if (ep && ep.r === nextR && Math.abs(ep.c - c) === 1) {
          const victim = this.board[r][ep.c];
          if (
            victim &&
            victim.type === "p" &&
            victim.color === enemyColor &&
            !this.board[ep.r][ep.c]
          )
            moves.push({ r: ep.r, c: ep.c, isEnPassant: true });
        }
        break;
      }
      case "r":
      case "b":
      case "q": {
        const directions = [];
        if (piece.type === "r" || piece.type === "q")
          directions.push(...ROOK_DIRECTIONS);
        if (piece.type === "b" || piece.type === "q")
          directions.push(...BISHOP_DIRECTIONS);
        for (const [dr, dc] of directions) {
          let currR = r + dr;
          let currC = c + dc;
          while (currR >= 0 && currR < 8 && currC >= 0 && currC < 8) {
            const target = this.board[currR][currC];
            if (!target) {
              moves.push({ r: currR, c: currC });
            } else {
              if (target.color === enemyColor)
                moves.push({ r: currR, c: currC });
              break;
            }
            currR += dr;
            currC += dc;
          }
        }
        break;
      }
      case "n": {
        for (const [dr, dc] of KNIGHT_OFFSETS) {
          const currR = r + dr;
          const currC = c + dc;
          if (currR >= 0 && currR < 8 && currC >= 0 && currC < 8) {
            const target = this.board[currR][currC];
            if (!target || target.color === enemyColor)
              moves.push({ r: currR, c: currC });
          }
        }
        break;
      }
      case "k": {
        for (const [dr, dc] of KING_OFFSETS) {
          const currR = r + dr;
          const currC = c + dc;
          if (currR >= 0 && currR < 8 && currC >= 0 && currC < 8) {
            const target = this.board[currR][currC];
            if (!target || target.color === enemyColor)
              moves.push({ r: currR, c: currC });
          }
        }
        const homeRank = color === "w" ? 7 : 0;
        if (r === homeRank && c === 4) {
          const rights = this.castlingRights[color];
          const kingRook = this.board[homeRank][7];
          const queenRook = this.board[homeRank][0];
          if (
            rights.k &&
            !this.board[homeRank][5] &&
            !this.board[homeRank][6] &&
            kingRook &&
            kingRook.type === "r" &&
            kingRook.color === color
          )
            moves.push({ r: homeRank, c: 6, isCastling: "k" });
          if (
            rights.q &&
            !this.board[homeRank][1] &&
            !this.board[homeRank][2] &&
            !this.board[homeRank][3] &&
            queenRook &&
            queenRook.type === "r" &&
            queenRook.color === color
          )
            moves.push({ r: homeRank, c: 2, isCastling: "q" });
        }
        break;
      }
    }
    return moves;
  }
  legalMovesFrom(r, c, color, filter = null) {
    const piece = this.board[r][c];
    if (!piece || piece.color !== color) return [];
    const enemy = color === "w" ? "b" : "w";
    const pseudoMoves = this.getPseudoMoves(r, c, color);
    const legalMoves = [];
    for (const move of pseudoMoves) {
      if (filter && !filter(move)) continue;
      if (move.isCastling) {
        if (this.isSquareAttacked(r, c, enemy)) continue;
        const step = move.isCastling === "k" ? 1 : -1;
        if (this.isSquareAttacked(r, c + step, enemy)) continue;
        if (this.isSquareAttacked(move.r, move.c, enemy)) continue;
        legalMoves.push(move);
        continue;
      }
      const state = this.applyMove(r, c, move.r, move.c, {
        isEnPassant: !!move.isEnPassant,
        isCastling: move.isCastling || null,
        promotion: null,
        recordHistory: false,
      });
      const king = this.kingPositions[color];
      const inCheck = king ? this.isSquareAttacked(king.r, king.c, enemy) : false;
      this.undoMove(state);
      if (!inCheck) legalMoves.push(move);
    }
    return legalMoves;
  }
  getValidMoves(r, c, color = this.turn) {
    return this.legalMovesFrom(r, c, color);
  }
  hasAnyValidMoves(color) {
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (piece && piece.color === color && this.getValidMoves(r, c, color).length > 0)
          return true;
      }
    }
    return false;
  }
  executeMove(fromR, fromC, toR, toC, promotedPieceType = null) {
    if (this.isGameOver) return false;
    const piece = this.board[fromR][fromC];
    if (!piece || piece.color !== this.turn) return false;
    const validMoves = this.getValidMoves(fromR, fromC);
    const moveObj = validMoves.find((m) => m.r === toR && m.c === toC);
    if (!moveObj) return false;
    const isPawn = piece.type === "p";
    const reachedEnd =
      (piece.color === "w" && toR === 0) || (piece.color === "b" && toR === 7);
    if (isPawn && reachedEnd && !promotedPieceType) {
      this.promotionPending = {
        from: { r: fromR, c: fromC },
        to: { r: toR, c: toC },
      };
      return "promotion";
    }
    if (
      promotedPieceType &&
      (!isPawn || !reachedEnd || !PROMOTION_PIECES.includes(promotedPieceType))
    )
      return false;
    const captured = moveObj.isEnPassant
      ? this.board[fromR][toC]
      : this.board[toR][toC];
    const capturedSquare = moveObj.isEnPassant
      ? { r: fromR, c: toC }
      : { r: toR, c: toC };
    const notation = this.getAlgebraicNotation(
      fromR,
      fromC,
      toR,
      toC,
      piece,
      captured,
      moveObj.isCastling,
    );
    this.lastCapturedPiece = captured
      ? {
          type: captured.type,
          color: captured.color,
          r: capturedSquare.r,
          c: capturedSquare.c,
        }
      : null;
    if (isPawn || captured) this.halfMoveClock = 0;
    else this.halfMoveClock++;
    if (moveObj.isEnPassant) this.board[fromR][toC] = null;
    this.movePiece(fromR, fromC, toR, toC);
    if (moveObj.isCastling === "k") {
      this.movePiece(fromR, 7, fromR, 5);
    } else if (moveObj.isCastling === "q") {
      this.movePiece(fromR, 0, fromR, 3);
    }
    if (piece.type === "k") {
      this.castlingRights[piece.color].k = false;
      this.castlingRights[piece.color].q = false;
    }
    if (piece.type === "r") {
      const home = piece.color === "w" ? 7 : 0;
      if (fromR === home) {
        if (fromC === 0) this.castlingRights[piece.color].q = false;
        else if (fromC === 7) this.castlingRights[piece.color].k = false;
      }
    }
    if (captured && captured.type === "r") {
      const home = captured.color === "w" ? 7 : 0;
      if (capturedSquare.r === home) {
        if (capturedSquare.c === 0) this.castlingRights[captured.color].q = false;
        else if (capturedSquare.c === 7)
          this.castlingRights[captured.color].k = false;
      }
    }
    this.enPassantTarget =
      isPawn && Math.abs(toR - fromR) === 2
        ? { r: (fromR + toR) / 2, c: fromC }
        : null;
    if (isPawn && reachedEnd && promotedPieceType) {
      this.board[toR][toC] = { type: promotedPieceType, color: piece.color };
    }
    if (captured) {
      this.captured[this.turn].push(captured.type);
    }
    if (isPawn && reachedEnd && promotedPieceType) {
      this.lastMoveType = "promotion";
      if (!this.muteSounds) sounds.playPromotion();
    } else if (captured) {
      this.lastMoveType = "capture";
      if (!this.muteSounds) sounds.playCapture();
    } else if (moveObj.isCastling) {
      this.lastMoveType = "castle";
      if (!this.muteSounds) sounds.playCastle();
    } else {
      this.lastMoveType = "move";
      if (!this.muteSounds) sounds.playMove();
    }
    let algebraic = notation;
    if (promotedPieceType) algebraic += "=" + promotedPieceType.toUpperCase();
    this.history.push({
      from: { r: fromR, c: fromC },
      to: { r: toR, c: toC },
      piece: piece.type,
      color: piece.color,
      captured: captured ? captured.type : null,
      promotedPieceType: promotedPieceType || null,
      algebraic,
    });
    this.lastMove = { from: { r: fromR, c: fromC }, to: { r: toR, c: toC } };
    this.turn = this.turn === "w" ? "b" : "w";
    this.activeSquare = null;
    this.validMoves = [];
    const enemyColor = this.turn;
    const enemyInCheck = this.isKingInCheck(enemyColor);
    const noMovesLeft = !this.hasAnyValidMoves(enemyColor);
    if (enemyInCheck) {
      this.history[this.history.length - 1].algebraic += noMovesLeft ? "#" : "+";
      if (!this.muteSounds) sounds.playCheck();
    }
    if (noMovesLeft) {
      this.isGameOver = true;
      if (!this.muteSounds) sounds.playGameOver();
      return enemyInCheck
        ? { status: "checkmate", winner: enemyColor === "w" ? "b" : "w" }
        : { status: "stalemate" };
    }
    if (this.halfMoveClock >= 100) {
      this.isGameOver = true;
      return { status: "draw", reason: "50-move rule" };
    }
    if (this.isInsufficientMaterial()) {
      this.isGameOver = true;
      return { status: "draw", reason: "Insufficient material" };
    }
    const hash = this.getBoardHash();
    this.positionHistory[hash] = (this.positionHistory[hash] || 0) + 1;
    if (this.positionHistory[hash] >= 3) {
      this.isGameOver = true;
      return { status: "draw", reason: "Threefold repetition" };
    }
    return { status: "success", check: enemyInCheck };
  }
  cloneState() {
    return {
      board: this.board.map((row) => row.map((p) => (p ? { ...p } : null))),
      kingPositions: {
        w: { ...this.kingPositions.w },
        b: { ...this.kingPositions.b },
      },
      castlingRights: {
        w: { ...this.castlingRights.w },
        b: { ...this.castlingRights.b },
      },
      enPassantTarget: this.enPassantTarget
        ? { ...this.enPassantTarget }
        : null,
      halfMoveClock: this.halfMoveClock,
    };
  }
  restoreState(state) {
    this.board = state.board;
    this.kingPositions = state.kingPositions;
    this.castlingRights = state.castlingRights;
    this.enPassantTarget = state.enPassantTarget;
    this.halfMoveClock = state.halfMoveClock;
  }
  simulateRawMove(m) {
    const piece = this.board[m.from.r][m.from.c];
    if (m.to.isEnPassant) this.board[m.from.r][m.to.c] = null;
    if (m.to.isCastling === "k") this.movePiece(m.from.r, 7, m.from.r, 5, true);
    if (m.to.isCastling === "q") this.movePiece(m.from.r, 0, m.from.r, 3, true);
    this.movePiece(m.from.r, m.from.c, m.to.r, m.to.c, true);
    if (piece.type === "p" && (m.to.r === 0 || m.to.r === 7)) {
      this.board[m.to.r][m.to.c] = { type: "q", color: piece.color };
    }
  }
  applyMove(fromR, fromC, toR, toC, options = {}) {
    const piece = this.board[fromR][fromC];
    const trackingZobrist =
      this.trackZobrist && this.zobristHash !== undefined;
    const oldCastling = trackingZobrist ? this.castlingHashIndex() : 0;
    const oldEp = trackingZobrist ? this.epHashIndex() : 0;
    const oldHash = this.zobristHash;
    const state = {
      fromR,
      fromC,
      toR,
      toC,
      piece,
      captured: null,
      capturedR: -1,
      capturedC: -1,
      isEnPassant: !!options.isEnPassant,
      isCastling: options.isCastling || null,
      promoted: options.promotion || null,
      turn: this.turn,
      halfMoveClock: this.halfMoveClock,
      enPassantTarget: this.enPassantTarget,
      historyLength: this.history.length,
      kingW: this.kingPositions.w,
      kingB: this.kingPositions.b,
      castlingWk: this.castlingRights.w.k,
      castlingWq: this.castlingRights.w.q,
      castlingBk: this.castlingRights.b.k,
      castlingBq: this.castlingRights.b.q,
      rookFrom: null,
      rookTo: null,
      zobristHash: oldHash,
    };
    if (state.isEnPassant) {
      state.capturedR = fromR;
      state.capturedC = toC;
      state.captured = this.board[fromR][toC];
      this.board[fromR][toC] = null;
    } else if (this.board[toR][toC]) {
      state.capturedR = toR;
      state.capturedC = toC;
      state.captured = this.board[toR][toC];
    }
    this.board[fromR][fromC] = null;
    this.board[toR][toC] = piece;
    if (piece.type === "k") this.kingPositions[piece.color] = { r: toR, c: toC };
    if (state.isCastling === "k") {
      state.rookFrom = { r: fromR, c: 7 };
      state.rookTo = { r: fromR, c: 5 };
      this.board[fromR][5] = this.board[fromR][7];
      this.board[fromR][7] = null;
    } else if (state.isCastling === "q") {
      state.rookFrom = { r: fromR, c: 0 };
      state.rookTo = { r: fromR, c: 3 };
      this.board[fromR][3] = this.board[fromR][0];
      this.board[fromR][0] = null;
    }
    if (state.promoted)
      this.board[toR][toC] = { type: state.promoted, color: piece.color };
    const rights = this.castlingRights;
    if (piece.type === "k") {
      rights[piece.color].k = false;
      rights[piece.color].q = false;
    }
    if (piece.type === "r") {
      const home = piece.color === "w" ? 7 : 0;
      if (fromR === home) {
        if (fromC === 0) rights[piece.color].q = false;
        else if (fromC === 7) rights[piece.color].k = false;
      }
    }
    if (state.captured && state.captured.type === "r") {
      const home = state.captured.color === "w" ? 7 : 0;
      if (state.capturedR === home) {
        if (state.capturedC === 0) rights[state.captured.color].q = false;
        else if (state.capturedC === 7) rights[state.captured.color].k = false;
      }
    }
    this.halfMoveClock =
      piece.type === "p" || state.captured ? 0 : this.halfMoveClock + 1;
    this.enPassantTarget =
      piece.type === "p" && Math.abs(toR - fromR) === 2
        ? { r: (fromR + toR) / 2, c: fromC }
        : null;
    this.turn = this.turn === "w" ? "b" : "w";
    if (trackingZobrist) {
      let hash = oldHash;
      hash ^= ZOBRIST.piece[piece.color + piece.type][fromR * 8 + fromC];
      if (state.captured)
        hash ^=
          ZOBRIST.piece[state.captured.color + state.captured.type][
            state.capturedR * 8 + state.capturedC
          ];
      const placedType = state.promoted || piece.type;
      hash ^= ZOBRIST.piece[piece.color + placedType][toR * 8 + toC];
      if (state.rookFrom) {
        hash ^=
          ZOBRIST.piece[piece.color + "r"][
            state.rookFrom.r * 8 + state.rookFrom.c
          ];
        hash ^=
          ZOBRIST.piece[piece.color + "r"][state.rookTo.r * 8 + state.rookTo.c];
      }
      hash ^= ZOBRIST.castling[oldCastling];
      hash ^= ZOBRIST.castling[this.castlingHashIndex()];
      hash ^= ZOBRIST.ep[oldEp];
      hash ^= ZOBRIST.ep[this.epHashIndex()];
      hash ^= ZOBRIST.turn;
      this.zobristHash = hash >>> 0;
    }
    if (options.recordHistory) {
      this.history.push({
        from: { r: fromR, c: fromC },
        to: { r: toR, c: toC },
        piece: piece.type,
        color: piece.color,
        captured: state.captured ? state.captured.type : null,
        promotedPieceType: state.promoted || null,
      });
    }
    return state;
  }
  undoMove(state) {
    this.turn = state.turn;
    this.halfMoveClock = state.halfMoveClock;
    this.enPassantTarget = state.enPassantTarget;
    this.zobristHash = state.zobristHash;
    if (this.history.length > state.historyLength)
      this.history.length = state.historyLength;
    this.kingPositions.w = state.kingW;
    this.kingPositions.b = state.kingB;
    this.castlingRights.w.k = state.castlingWk;
    this.castlingRights.w.q = state.castlingWq;
    this.castlingRights.b.k = state.castlingBk;
    this.castlingRights.b.q = state.castlingBq;
    this.board[state.toR][state.toC] = null;
    this.board[state.fromR][state.fromC] = state.piece;
    if (state.captured)
      this.board[state.capturedR][state.capturedC] = state.captured;
    if (state.rookFrom) {
      this.board[state.rookFrom.r][state.rookFrom.c] =
        this.board[state.rookTo.r][state.rookTo.c];
      this.board[state.rookTo.r][state.rookTo.c] = null;
    }
  }
  pawnStructureFor(color) {
    const enemy = color === "w" ? "b" : "w";
    let score = 0;
    for (let c = 0; c < 8; c++) {
      const pawns = [];
      for (let r = 0; r < 8; r++) {
        const piece = this.board[r][c];
        if (piece && piece.type === "p" && piece.color === color) pawns.push(r);
      }
      if (pawns.length > 1) score -= (pawns.length - 1) * 12;
      for (const r of pawns) {
        let isolated = true;
        let connected = false;
        for (const dc of [-1, 1]) {
          const file = c + dc;
          if (file < 0 || file > 7) continue;
          for (let rr = 0; rr < 8; rr++) {
            const other = this.board[rr][file];
            if (!other || other.type !== "p" || other.color !== color) continue;
            isolated = false;
            if (Math.abs(rr - r) <= 1) connected = true;
          }
        }
        if (isolated) score -= 10;
        if (connected) score += 6;
        let passed = true;
        for (let rr = 0; rr < 8; rr++) {
          if (color === "w" ? rr >= r : rr <= r) continue;
          for (const dc of [-1, 0, 1]) {
            const file = c + dc;
            if (file < 0 || file > 7) continue;
            const other = this.board[rr][file];
            if (other && other.type === "p" && other.color === enemy) {
              passed = false;
              break;
            }
          }
          if (!passed) break;
        }
        if (passed) {
          const progress =
            color === "w" ? Math.max(0, 6 - r) : Math.max(0, r - 1);
          score += 14 + progress * 10;
        }
      }
    }
    return score;
  }
  kingSafetyFor(color) {
    const king = this.kingPositions[color];
    if (!king) return 0;
    const direction = color === "w" ? -1 : 1;
    let score = 0;
    for (const dc of [-1, 0, 1]) {
      const file = king.c + dc;
      if (file < 0 || file > 7) continue;
      let shield = 0;
      for (const step of [1, 2]) {
        const r = king.r + direction * step;
        const piece = this.getPiece(r, file);
        if (piece && piece.type === "p" && piece.color === color) {
          shield = step === 1 ? 12 : 6;
          break;
        }
      }
      score += shield || -12;
      let ownPawnOnFile = false;
      for (let r = 0; r < 8; r++) {
        const piece = this.board[r][file];
        if (piece && piece.type === "p" && piece.color === color) {
          ownPawnOnFile = true;
          break;
        }
      }
      if (!ownPawnOnFile) score -= 6;
    }
    return score;
  }
  mobilityFor(color) {
    const weights = { n: 3, b: 3, r: 2, q: 1 };
    let score = 0;
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (!piece || piece.color !== color) continue;
        const weight = weights[piece.type];
        if (!weight) continue;
        if (piece.type === "n") {
          for (const [dr, dc] of KNIGHT_OFFSETS) {
            const rr = r + dr;
            const cc = c + dc;
            if (rr < 0 || rr > 7 || cc < 0 || cc > 7) continue;
            const target = this.board[rr][cc];
            if (!target || target.color !== color) score += weight;
          }
          continue;
        }
        const directions = [];
        if (piece.type === "r" || piece.type === "q")
          directions.push(...ROOK_DIRECTIONS);
        if (piece.type === "b" || piece.type === "q")
          directions.push(...BISHOP_DIRECTIONS);
        for (const [dr, dc] of directions) {
          let rr = r + dr;
          let cc = c + dc;
          while (rr >= 0 && rr < 8 && cc >= 0 && cc < 8) {
            const target = this.board[rr][cc];
            if (target && target.color === color) break;
            score += weight;
            if (target) break;
            rr += dr;
            cc += dc;
          }
        }
      }
    }
    return score;
  }
  evaluateBreakdown() {
    let nonPawnMaterial = 0;
    let phaseUnits = 0;
    const bishops = { w: 0, b: 0 };
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (!piece) continue;
        if (piece.type !== "k" && piece.type !== "p")
          nonPawnMaterial += PIECE_VALUES[piece.type];
        if (piece.type === "n" || piece.type === "b") phaseUnits += 1;
        else if (piece.type === "r") phaseUnits += 2;
        else if (piece.type === "q") phaseUnits += 4;
        if (piece.type === "b") bishops[piece.color]++;
      }
    }
    const phase = Math.max(0, Math.min(24, phaseUnits));
    let material = 0;
    let pst = 0;
    let rookFiles = 0;
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (!piece) continue;
        const pstRow = piece.color === "w" ? r : 7 - r;
        let pstVal = PST[piece.type] ? PST[piece.type][pstRow][c] : 0;
        if (piece.type === "k") {
          pstVal =
            (PST.k[pstRow][c] * phase +
              KING_ENDGAME_PST[pstRow][c] * (24 - phase)) /
            24;
        }
        let total = PIECE_VALUES[piece.type];
        if (piece.type === "r") {
          let ownPawn = false;
          let enemyPawn = false;
          for (let rr = 0; rr < 8; rr++) {
            const other = this.board[rr][c];
            if (!other || other.type !== "p") continue;
            if (other.color === piece.color) ownPawn = true;
            else enemyPawn = true;
          }
          if (!ownPawn && !enemyPawn) rookFiles += piece.color === "w" ? 15 : -15;
          else if (!ownPawn) rookFiles += piece.color === "w" ? 8 : -8;
        }
        const signed = piece.color === "w" ? 1 : -1;
        material += signed * total;
        pst += signed * pstVal;
      }
    }
    const bishopPair =
      (bishops.w >= 2 ? 30 : 0) - (bishops.b >= 2 ? 30 : 0);
    const pawns =
      this.pawnStructureFor("w") - this.pawnStructureFor("b");
    const king =
      ((this.kingSafetyFor("w") - this.kingSafetyFor("b")) * phase) / 24;
    const mobility = this.mobilityFor("w") - this.mobilityFor("b");
    const tempo = this.turn === "w" ? 8 : -8;
    const total =
      material + pst + bishopPair + rookFiles + pawns + king + mobility + tempo;
    return {
      material,
      pst: Math.round(pst),
      bishopPair,
      rookFiles,
      pawns,
      king: Math.round(king),
      mobility,
      tempo,
      phase,
      nonPawnMaterial,
      total,
    };
  }
  evaluateBoard() {
    return this.evaluateBreakdown().total;
  }
  evalForTurn() {
    const score = this.evaluateBoard();
    return this.turn === "w" ? score : -score;
  }
  attackersTo(board, r, c, color) {
    const attackers = [];
    const pawnRow = r + (color === "w" ? 1 : -1);
    for (const dc of [-1, 1]) {
      const piece = this.getPieceOn(board, pawnRow, c + dc);
      if (piece && piece.type === "p" && piece.color === color)
        attackers.push({ r: pawnRow, c: c + dc, type: "p" });
    }
    for (const [dr, dc] of KNIGHT_OFFSETS) {
      const piece = this.getPieceOn(board, r + dr, c + dc);
      if (piece && piece.type === "n" && piece.color === color)
        attackers.push({ r: r + dr, c: c + dc, type: "n" });
    }
    for (const [dr, dc] of KING_OFFSETS) {
      const piece = this.getPieceOn(board, r + dr, c + dc);
      if (piece && piece.type === "k" && piece.color === color)
        attackers.push({ r: r + dr, c: c + dc, type: "k" });
    }
    for (const [dr, dc] of ROOK_DIRECTIONS) {
      let rr = r + dr;
      let cc = c + dc;
      while (rr >= 0 && rr < 8 && cc >= 0 && cc < 8) {
        const piece = board[rr][cc];
        if (piece) {
          if (piece.color === color && (piece.type === "r" || piece.type === "q"))
            attackers.push({ r: rr, c: cc, type: piece.type });
          break;
        }
        rr += dr;
        cc += dc;
      }
    }
    for (const [dr, dc] of BISHOP_DIRECTIONS) {
      let rr = r + dr;
      let cc = c + dc;
      while (rr >= 0 && rr < 8 && cc >= 0 && cc < 8) {
        const piece = board[rr][cc];
        if (piece) {
          if (piece.color === color && (piece.type === "b" || piece.type === "q"))
            attackers.push({ r: rr, c: cc, type: piece.type });
          break;
        }
        rr += dr;
        cc += dc;
      }
    }
    return attackers;
  }
  getPieceOn(board, r, c) {
    if (r < 0 || r >= 8 || c < 0 || c >= 8) return null;
    return board[r][c];
  }
  see(move) {
    const captured = move.to.isEnPassant
      ? { type: "p" }
      : this.board[move.to.r][move.to.c];
    if (!captured) return 0;
    const board = this.board.map((row) => row.slice());
    const target = { r: move.to.r, c: move.to.c };
    const attacker = board[move.from.r][move.from.c];
    board[move.from.r][move.from.c] = null;
    if (move.to.isEnPassant) board[move.from.r][move.to.c] = null;
    board[target.r][target.c] = attacker;
    let targetValue = move.promotion
      ? PIECE_VALUES[move.promotion]
      : PIECE_VALUES[attacker.type];
    if (move.promotion)
      board[target.r][target.c] = { type: move.promotion, color: attacker.color };
    const gains = [PIECE_VALUES[captured.type]];
    let side = attacker.color === "w" ? "b" : "w";
    let depth = 0;
    while (depth < 24) {
      const attackers = this.attackersTo(board, target.r, target.c, side);
      if (attackers.length === 0) break;
      attackers.sort(
        (a, b) => PIECE_VALUES[a.type] - PIECE_VALUES[b.type],
      );
      const next = attackers[0];
      depth += 1;
      gains[depth] = targetValue - gains[depth - 1];
      board[next.r][next.c] = null;
      board[target.r][target.c] = { type: next.type, color: side };
      targetValue = PIECE_VALUES[next.type];
      side = side === "w" ? "b" : "w";
    }
    while (depth > 0) {
      gains[depth - 1] = -Math.max(-gains[depth - 1], gains[depth]);
      depth -= 1;
    }
    return gains[0];
  }
  moveOrderScore(move) {
    let score = 0;
    if (move.promotion) score += 900000 + PIECE_VALUES[move.promotion];
    const victim = move.to.isEnPassant
      ? { type: "p" }
      : this.board[move.to.r][move.to.c];
    if (victim) {
      const exchange = this.see(move);
      score +=
        exchange >= 0
          ? 200000 + exchange
          : 50000 + exchange;
      score +=
        PIECE_VALUES[victim.type] * 16 - PIECE_VALUES[move.piece.type];
    }
    return score;
  }
  historyKey(move) {
    return (move.from.r * 8 + move.from.c) * 64 + move.to.r * 8 + move.to.c;
  }
  orderMoves(moves, ttMove = null, ply = 0) {
    const killers = this.searchKillers ? this.searchKillers[ply] : null;
    for (const move of moves) {
      let score = this.moveOrderScore(move);
      if (ttMove && this.sameMove(move, ttMove)) {
        score += 1000000000;
      } else if (killers && this.sameMove(move, killers[0])) {
        score += 60000;
      } else if (killers && this.sameMove(move, killers[1])) {
        score += 55000;
      } else if (this.searchHistory) {
        score += Math.min(40000, this.searchHistory.get(this.historyKey(move)) || 0);
      }
      move.orderScore = score;
    }
    moves.sort((a, b) => b.orderScore - a.orderScore);
  }
  sameMove(a, b) {
    if (!a || !b) return false;
    return (
      a.from.r === b.from.r &&
      a.from.c === b.from.c &&
      a.to.r === b.to.r &&
      a.to.c === b.to.c &&
      (a.promotion || null) === (b.promotion || null)
    );
  }
  hasNonPawnMaterial(color) {
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (piece && piece.color === color && piece.type !== "p" && piece.type !== "k")
          return true;
      }
    }
    return false;
  }
  generateMoves(color, capturesOnly = false) {
    const moves = [];
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (!piece || piece.color !== color) continue;
        const filter = capturesOnly
          ? (m) =>
              this.board[m.r][m.c] !== null ||
              m.isEnPassant ||
              (piece.type === "p" && (m.r === 0 || m.r === 7))
          : null;
        const legal = this.legalMovesFrom(r, c, color, filter);
        for (const move of legal) {
          if (piece.type === "p" && (move.r === 0 || move.r === 7)) {
            for (const promotion of PROMOTION_PIECES)
              moves.push({
                from: { r, c },
                to: move,
                piece,
                promotion,
              });
          } else {
            moves.push({ from: { r, c }, to: move, piece });
          }
        }
      }
    }
    return moves;
  }
  makeSearchMove(move) {
    const state = this.applyMove(move.from.r, move.from.c, move.to.r, move.to.c, {
      isEnPassant: !!move.to.isEnPassant,
      isCastling: move.to.isCastling || null,
      promotion: move.promotion || null,
      recordHistory: true,
    });
    if (this.searchRepetition) {
      const hash = this.zobristHash;
      this.searchRepetition.set(hash, (this.searchRepetition.get(hash) || 0) + 1);
      state.searchHash = hash;
    }
    return state;
  }
  unmakeSearchMove(state) {
    if (this.searchRepetition && state.searchHash !== undefined) {
      const count = (this.searchRepetition.get(state.searchHash) || 1) - 1;
      if (count <= 0) this.searchRepetition.delete(state.searchHash);
      else this.searchRepetition.set(state.searchHash, count);
    }
    this.undoMove(state);
  }
  quiescence(alpha, beta, ply, qdepth) {
    if (this.nodeLimit && this.searchNodes >= this.nodeLimit) {
      this.searchAborted = true;
      return 0;
    }
    this.searchNodes += 1;
    const inCheck = this.isKingInCheck(this.turn);
    if (inCheck) {
      const moves = this.generateMoves(this.turn);
      if (moves.length === 0) return -MATE_SCORE + ply;
      if (qdepth >= QUIESCENCE_MAX_DEPTH) return this.evalForTurn();
      this.orderMoves(moves);
      let best = -Infinity;
      for (const move of moves) {
        const state = this.makeSearchMove(move);
        const score = -this.quiescence(-beta, -alpha, ply + 1, qdepth + 1);
        this.unmakeSearchMove(state);
        if (this.searchAborted) break;
        if (score > best) best = score;
        if (best > alpha) alpha = best;
        if (alpha >= beta) break;
      }
      return best;
    }
    let standPat = this.evalForTurn();
    if (standPat >= beta) return beta;
    if (standPat > alpha) alpha = standPat;
    if (qdepth >= QUIESCENCE_MAX_DEPTH) return alpha;
    const moves = this.generateMoves(this.turn, true);
    this.orderMoves(moves);
    for (const move of moves) {
      const state = this.makeSearchMove(move);
      const score = -this.quiescence(-beta, -alpha, ply + 1, qdepth + 1);
      this.unmakeSearchMove(state);
      if (this.searchAborted) break;
      if (score >= beta) return beta;
      if (score > alpha) alpha = score;
    }
    return alpha;
  }
  search(depth, alpha, beta, ply, allowNull = true) {
    if (this.nodeLimit && this.searchNodes >= this.nodeLimit) {
      this.searchAborted = true;
      return 0;
    }
    this.searchNodes += 1;
    if (this.halfMoveClock >= 100) return 0;
    const repetitionCount = this.searchRepetition
      ? this.searchRepetition.get(this.zobristHash) || 0
      : 0;
    if (repetitionCount >= 3) return 0;
    if (depth <= 0) return this.quiescence(alpha, beta, ply, 0);
    const hash = this.zobristHash;
    const originalAlpha = alpha;
    const ttAllowed = this.halfMoveClock < 90 && repetitionCount < 2;
    let ttMove = null;
    if (this.searchTT) {
      let entry = this.searchTT.get(hash);
      if (
        entry &&
        entry.boardHash &&
        entry.boardHash !== this.getBoardHash()
      )
        entry = null;
      if (entry) {
        ttMove = entry.move || null;
        if (
          ttAllowed &&
          entry.depth >= depth &&
          (entry.flag === "exact" ||
            (entry.flag === "lower" && entry.score >= beta) ||
            (entry.flag === "upper" && entry.score <= alpha))
        ) {
          if (this.searchStats) this.searchStats.ttHits += 1;
          return entry.score;
        }
      }
    }
    const inCheck = depth >= 3 ? this.isKingInCheck(this.turn) : false;
    if (
      allowNull &&
      depth >= 3 &&
      Number.isFinite(beta) &&
      Math.abs(beta) < MATE_THRESHOLD &&
      this.hasNonPawnMaterial(this.turn) &&
      !inCheck
    ) {
      const savedTurn = this.turn;
      const savedEp = this.enPassantTarget;
      const savedHalfMove = this.halfMoveClock;
      const savedHash = this.zobristHash;
      const savedTT = this.searchTT;
      const reduction = depth >= 6 ? 3 : 2;
      this.turn = this.turn === "w" ? "b" : "w";
      this.enPassantTarget = null;
      this.halfMoveClock += 1;
      if (this.trackZobrist) {
        let hashAfterNull = this.zobristHash;
        hashAfterNull ^= ZOBRIST.turn;
        if (savedEp) hashAfterNull ^= ZOBRIST.ep[savedEp.c];
        hashAfterNull ^= ZOBRIST.ep[8];
        this.zobristHash = hashAfterNull >>> 0;
      }
      this.searchTT = null;
      let nullScore;
      try {
        nullScore = -this.search(
          depth - 1 - reduction,
          -beta,
          -beta + 1,
          ply + 1,
          false,
        );
      } finally {
        this.turn = savedTurn;
        this.enPassantTarget = savedEp;
        this.halfMoveClock = savedHalfMove;
        this.zobristHash = savedHash;
        this.searchTT = savedTT;
      }
      if (nullScore >= beta && Math.abs(nullScore) < MATE_THRESHOLD) {
        if (this.searchStats) this.searchStats.nullCuts += 1;
        return beta;
      }
    }
    const moves = this.generateMoves(this.turn);
    if (moves.length === 0)
      return (depth >= 3 ? inCheck : this.isKingInCheck(this.turn))
        ? -MATE_SCORE + ply
        : 0;
    this.orderMoves(moves, ttMove, ply);
    let best = -Infinity;
    let bestMove = null;
    let moveIndex = 0;
    for (const move of moves) {
      const isCapture =
        !!this.board[move.to.r][move.to.c] || !!move.to.isEnPassant;
      const isQuiet = !isCapture && !move.promotion && !move.to.isCastling;
      const reduction =
        depth >= 3 && moveIndex >= 4 && isQuiet && !inCheck
          ? depth >= 6
            ? 2
            : 1
          : 0;
      moveIndex += 1;
      if (reduction && this.searchStats) this.searchStats.lmrReductions += 1;
      const state = this.makeSearchMove(move);
      let score = -this.search(
        depth - 1 - reduction,
        -beta,
        -alpha,
        ply + 1,
      );
      if (reduction && score > alpha) {
        score = -this.search(depth - 1, -beta, -alpha, ply + 1);
      }
      this.unmakeSearchMove(state);
      if (this.searchAborted) break;
      if (score > best) {
        best = score;
        bestMove = move;
      }
      if (best > alpha) alpha = best;
      if (alpha >= beta) {
        if (isQuiet) {
          if (!this.searchKillers) this.searchKillers = [];
          const killers =
            this.searchKillers[ply] || (this.searchKillers[ply] = [null, null]);
          if (!this.sameMove(killers[0], move)) {
            killers[1] = killers[0];
            killers[0] = move;
          }
          if (this.searchHistory) {
            const key = this.historyKey(move);
            this.searchHistory.set(
              key,
              (this.searchHistory.get(key) || 0) + depth * depth,
            );
          }
          if (this.searchStats) this.searchStats.killerCuts += 1;
        }
        break;
      }
    }
    if (
      this.searchTT &&
      ttAllowed &&
      Math.abs(best) < MATE_THRESHOLD
    ) {
      const flag =
        best <= originalAlpha ? "upper" : best >= beta ? "lower" : "exact";
      const existing = this.searchTT.get(hash);
      if (
        (!existing || existing.depth <= depth) &&
        (existing || this.searchTT.size < TT_MAX_ENTRIES)
      ) {
        this.searchTT.set(hash, {
          depth,
          score: best,
          flag,
          move: bestMove,
          boardHash: depth >= TT_VERIFY_MIN_DEPTH ? this.getBoardHash() : null,
        });
        if (this.searchStats) this.searchStats.ttStores += 1;
      }
    }
    return best;
  }
  searchRoot(moves, depth, deadline = 0, windowAlpha = -Infinity, windowBeta = Infinity) {
    let best = moves[0];
    let bestScore = -Infinity;
    let alpha = windowAlpha;
    let complete = true;
    let firstMove = true;
    for (const move of moves) {
      if (deadline && Date.now() >= deadline) {
        complete = false;
        break;
      }
      const state = this.makeSearchMove(move);
      const repeatsGame =
        this.positionHistory &&
        (this.positionHistory[this.getBoardHash()] || 0) + 1 >= 3;
      let score;
      if (repeatsGame) {
        score = 0;
      } else if (firstMove) {
        score = -this.search(depth - 1, -windowBeta, -alpha, 1);
      } else {
        if (this.searchStats) this.searchStats.pvsSearches += 1;
        score = -this.search(depth - 1, -alpha - 1, -alpha, 1);
        if (score > alpha) {
          if (this.searchStats) this.searchStats.pvsResearches += 1;
          score = -this.search(depth - 1, -windowBeta, -alpha, 1);
        }
      }
      firstMove = false;
      this.unmakeSearchMove(state);
      if (this.searchAborted) {
        complete = false;
        break;
      }
      if (score > bestScore) {
        bestScore = score;
        best = move;
        if (score > alpha) alpha = score;
      }
    }
    return {
      best,
      bestScore,
      complete,
      failLow: bestScore <= windowAlpha,
      failHigh: bestScore >= windowBeta,
    };
  }
  searchIterative(moves, maxDepth, timeCap) {
    const start = Date.now();
    const deadline = start + timeCap;
    const ordered = moves.slice();
    this.orderMoves(ordered);
    let best = ordered[0];
    this.lastCompletedDepth = 0;
    let previousScore = null;
    for (let depth = 1; depth <= maxDepth; depth++) {
      if (depth > 2 && Date.now() >= deadline) break;
      const depthDeadline = depth <= 2 ? 0 : deadline;
      let alpha = -Infinity;
      let beta = Infinity;
      let attempts = 0;
      if (depth >= 3 && Number.isFinite(previousScore)) {
        alpha = previousScore - 50;
        beta = previousScore + 50;
      }
      let result;
      while (true) {
        result = this.searchRoot(ordered, depth, depthDeadline, alpha, beta);
        if (!result.complete) break;
        if (result.failLow && attempts < 3) {
          attempts += 1;
          alpha = attempts >= 3 ? -Infinity : alpha - attempts * 100;
          continue;
        }
        if (result.failHigh && attempts < 3) {
          attempts += 1;
          beta = attempts >= 3 ? Infinity : beta + attempts * 100;
          continue;
        }
        break;
      }
      const {
        best: localBest,
        bestScore,
        complete,
      } = result;
      if (this.searchAborted) break;
      if (complete) this.lastCompletedDepth = depth;
      if (localBest) {
        best = localBest;
        if (complete || this.lastRootScore == null)
          this.lastRootScore = bestScore;
        if (complete) previousScore = bestScore;
        const index = ordered.indexOf(localBest);
        if (index > 0) {
          ordered.splice(index, 1);
          ordered.unshift(localBest);
        }
        if (bestScore >= MATE_SCORE - 1000) break;
      }
      if (depth >= 2 && Date.now() >= deadline) break;
    }
    return best;
  }
  pickEasy(moves) {
    if (moves.length === 0) return null;
    const rng = this.rng || Math.random;
    const scored = [];
    let bestScore = -Infinity;
    for (const move of moves) {
      const state = this.makeSearchMove(move);
      const score = -this.evalForTurn();
      this.unmakeSearchMove(state);
      scored.push({ move, score });
      if (score > bestScore) bestScore = score;
    }
    scored.sort((a, b) => b.score - a.score);
    const candidates = scored
      .filter((entry) => entry.score >= bestScore - EASY_SETTINGS.windowCp)
      .slice(0, EASY_SETTINGS.randomPool);
    if (candidates.length > 1 && rng() < EASY_SETTINGS.blunderRate) {
      const pool = candidates.slice(1);
      const index = Math.min(pool.length - 1, Math.floor(rng() * pool.length));
      return pool[index].move;
    }
    return scored[0].move;
  }
  getBestMove(color = this.turn) {
    const startedAt = Date.now();
    this.searchNodes = 0;
    this.searchAborted = false;
    const savedTurn = this.turn;
    const savedTrackZobrist = this.trackZobrist;
    const savedSearchRepetition = this.searchRepetition;
    const savedZobristHash = this.zobristHash;
    const savedSearchTT = this.searchTT;
    const savedSearchStats = this.searchStats;
    const savedKillers = this.searchKillers;
    const savedHistory = this.searchHistory;
    if (color !== this.turn) this.turn = color;
    this.zobristHash = this.computeZobristHash();
    this.trackZobrist = true;
    this.searchTT = new Map();
    this.searchKillers = [];
    this.searchHistory = new Map();
    this.searchStats = { ttHits: 0, ttStores: 0, nullCuts: 0, lmrReductions: 0, killerCuts: 0, pvsSearches: 0, pvsResearches: 0 };
    const rootHash = this.zobristHash;
    const rootGameCount = this.positionHistory
      ? this.positionHistory[this.getBoardHash()] || 1
      : 1;
    this.searchRepetition = new Map([[rootHash, rootGameCount]]);
    this.lastRootScore = null;
    try {
      const moves = this.generateMoves(this.turn);
      if (moves.length === 0) {
        this.lastSearchInfo = {
          level: this.aiDifficulty,
          depth: 0,
          nodes: 0,
          timeMs: Date.now() - startedAt,
          ttHits: 0,
          ttStores: 0,
          nullCuts: 0,
          lmrReductions: 0,
          killerCuts: 0,
          pvsSearches: 0,
          pvsResearches: 0,
          scoreCp: null,
          scoreMate: null,
        };
        return null;
      }
      const level = DIFFICULTY_SETTINGS[this.aiDifficulty]
        ? this.aiDifficulty
        : "hard";
      const settings = DIFFICULTY_SETTINGS[level];
      if (level === "easy") {
        const move = this.pickEasy(moves);
        this.lastSearchInfo = {
          level: "easy",
          depth: 1,
          nodes: moves.length,
          timeMs: Date.now() - startedAt,
          ttHits: 0,
          ttStores: 0,
          nullCuts: 0,
          lmrReductions: 0,
          killerCuts: 0,
          pvsSearches: 0,
          pvsResearches: 0,
          scoreCp: null,
          scoreMate: null,
        };
        return move;
      }
      if (level === "medium") {
        this.orderMoves(moves);
        const { best, bestScore } = this.searchRoot(moves, settings.depth);
        this.lastRootScore = bestScore;
        this.lastSearchInfo = {
          level: "medium",
          depth: settings.depth,
          nodes: this.searchNodes,
          timeMs: Date.now() - startedAt,
          ttHits: this.searchStats.ttHits,
          ttStores: this.searchStats.ttStores,
          nullCuts: this.searchStats.nullCuts,
          lmrReductions: this.searchStats.lmrReductions,
          killerCuts: this.searchStats.killerCuts,
          pvsSearches: this.searchStats.pvsSearches,
          pvsResearches: this.searchStats.pvsResearches,
          scoreCp: bestScore,
          scoreMate: mateFromScore(bestScore),
        };
        return best;
      }
      const move = this.searchIterative(moves, settings.depth, settings.timeCap);
      this.lastSearchInfo = {
        level,
        depth: this.lastCompletedDepth,
        nodes: this.searchNodes,
        timeMs: Date.now() - startedAt,
        ttHits: this.searchStats.ttHits,
        ttStores: this.searchStats.ttStores,
        nullCuts: this.searchStats.nullCuts,
        lmrReductions: this.searchStats.lmrReductions,
        killerCuts: this.searchStats.killerCuts,
        pvsSearches: this.searchStats.pvsSearches,
        pvsResearches: this.searchStats.pvsResearches,
        scoreCp: this.lastRootScore,
        scoreMate: mateFromScore(this.lastRootScore),
      };
      return move;
    } finally {
      this.turn = savedTurn;
      this.trackZobrist = savedTrackZobrist;
      this.searchRepetition = savedSearchRepetition;
      this.zobristHash = savedZobristHash;
      this.searchTT = savedSearchTT;
      this.searchStats = savedSearchStats;
      this.searchKillers = savedKillers;
      this.searchHistory = savedHistory;
    }
  }
}
