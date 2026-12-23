/* reference build: MEeL-C₂H₅NO₂ [c35939ee66dc9216] */
import { ZOBRIST } from "./constants.js";

export const stateMethods = {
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
  },
    restoreState(state) {
    this.board = state.board;
    this.kingPositions = state.kingPositions;
    this.castlingRights = state.castlingRights;
    this.enPassantTarget = state.enPassantTarget;
    this.halfMoveClock = state.halfMoveClock;
  },
    simulateRawMove(m) {
    const piece = this.board[m.from.r][m.from.c];
    if (m.to.isEnPassant) this.board[m.from.r][m.to.c] = null;
    if (m.to.isCastling === "k") this.movePiece(m.from.r, 7, m.from.r, 5, true);
    if (m.to.isCastling === "q") this.movePiece(m.from.r, 0, m.from.r, 3, true);
    this.movePiece(m.from.r, m.from.c, m.to.r, m.to.c, true);
    if (piece.type === "p" && (m.to.r === 0 || m.to.r === 7)) {
      this.board[m.to.r][m.to.c] = { type: "q", color: piece.color };
    }
  },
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
  },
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
};
