/* reference build: MEeL-C₂H₅NO₂ [ccfc9225aad14c2e] */
import { KNIGHT_OFFSETS, KING_OFFSETS, ROOK_DIRECTIONS, BISHOP_DIRECTIONS, PIECE_VALUES, PROMOTION_PIECES, MATE_SCORE, QUIESCENCE_MAX_DEPTH, QUIESCENCE_CHECK_MAX_DEPTH, MATE_THRESHOLD, TT_MAX_ENTRIES, TT_VERIFY_MIN_DEPTH, ZOBRIST } from "./constants.js";

function zobristFromBoardHash(boardHash) {
  let index = 0;
  let hash = 0;
  for (let sq = 0; sq < 64; sq++) {
    if (boardHash[index] === "-") {
      index += 1;
      continue;
    }
    const type = boardHash[index];
    const color = boardHash[index + 1];
    index += 2;
    hash ^= ZOBRIST.piece[color + type][sq];
  }
  if (boardHash[index] === "b") hash ^= ZOBRIST.turn;
  index += 1;
  let castling = 0;
  while (index < boardHash.length) {
    const ch = boardHash[index];
    if (ch === "K") castling |= 1;
    else if (ch === "Q") castling |= 2;
    else if (ch === "k") castling |= 4;
    else if (ch === "q") castling |= 8;
    else break;
    index += 1;
  }
  hash ^= ZOBRIST.castling[castling];
  const epFile = boardHash[index];
  if (epFile && epFile !== "-") hash ^= ZOBRIST.ep[epFile.charCodeAt(0) - 97];
  else hash ^= ZOBRIST.ep[8];
  return hash >>> 0;
}

export const searchMethods = {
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
  },
    getPieceOn(board, r, c) {
    if (r < 0 || r >= 8 || c < 0 || c >= 8) return null;
    return board[r][c];
  },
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
  },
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
  },
    historyKey(move) {
    return (move.from.r * 8 + move.from.c) * 64 + move.to.r * 8 + move.to.c;
  },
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
  },
    sameMove(a, b) {
    if (!a || !b) return false;
    return (
      a.from.r === b.from.r &&
      a.from.c === b.from.c &&
      a.to.r === b.to.r &&
      a.to.c === b.to.c &&
      (a.promotion || null) === (b.promotion || null)
    );
  },
    hasNonPawnMaterial(color) {
    for (let r = 0; r < 8; r++) {
      for (let c = 0; c < 8; c++) {
        const piece = this.board[r][c];
        if (piece && piece.color === color && piece.type !== "p" && piece.type !== "k")
          return true;
      }
    }
    return false;
  },
    buildSearchRepetition() {
    const repetition = new Map();
    if (this.positionHistory) {
      for (const [boardHash, count] of Object.entries(this.positionHistory)) {
        if (!count || typeof boardHash !== "string") continue;
        const hash = zobristFromBoardHash(boardHash);
        repetition.set(hash, Math.max(repetition.get(hash) || 0, count));
      }
    }
    const rootHash = this.zobristHash;
    const rootGameCount = Math.max(
      1,
      repetition.get(rootHash) || 0,
      this.positionHistory ? this.positionHistory[this.getBoardHash()] || 0 : 0,
    );
    repetition.set(rootHash, rootGameCount);
    return repetition;
  },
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
  },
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
  },
    unmakeSearchMove(state) {
    if (this.searchRepetition && state.searchHash !== undefined) {
      const count = (this.searchRepetition.get(state.searchHash) || 1) - 1;
      if (count <= 0) this.searchRepetition.delete(state.searchHash);
      else this.searchRepetition.set(state.searchHash, count);
    }
    this.undoMove(state);
  },
    quiescence(alpha, beta, ply, qdepth, checkDepth = 0) {
    if (this.searchDeadline && Date.now() >= this.searchDeadline) {
      this.searchAborted = true;
      return 0;
    }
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
    const inCheck = this.isKingInCheck(this.turn);
    if (inCheck) {
      const moves = this.generateMoves(this.turn);
      if (moves.length === 0) return -MATE_SCORE + ply;
      if (this.isInsufficientMaterial()) return 0;
      if (checkDepth >= QUIESCENCE_CHECK_MAX_DEPTH) return 0;
      this.orderMoves(moves);
      let best = -Infinity;
      for (const move of moves) {
        const state = this.makeSearchMove(move);
        const score = -this.quiescence(
          -beta,
          -alpha,
          ply + 1,
          qdepth + 1,
          checkDepth + 1,
        );
        this.unmakeSearchMove(state);
        if (this.searchAborted) return 0;
        if (score > best) best = score;
        if (best > alpha) alpha = best;
        if (alpha >= beta) break;
      }
      return best === 0 ? 0 : best;
    }
    if (this.isInsufficientMaterial()) return 0;
    if (!this.hasAnyValidMoves(this.turn)) return 0;
    let standPat = this.evalForTurn();
    if (standPat >= beta) return beta === 0 ? 0 : beta;
    if (standPat > alpha) alpha = standPat;
    if (qdepth >= QUIESCENCE_MAX_DEPTH) return alpha === 0 ? 0 : alpha;
    const moves = this.generateMoves(this.turn, true);
    this.orderMoves(moves);
    for (const move of moves) {
      const state = this.makeSearchMove(move);
      const score = -this.quiescence(-beta, -alpha, ply + 1, qdepth + 1, 0);
      this.unmakeSearchMove(state);
      if (this.searchAborted) return 0;
      if (score >= beta) return beta === 0 ? 0 : beta;
      if (score > alpha) alpha = score;
    }
    return alpha === 0 ? 0 : alpha;
  },
    search(depth, alpha, beta, ply, allowNull = true, extensions = 0) {
    if (this.searchDeadline && Date.now() >= this.searchDeadline) {
      this.searchAborted = true;
      return 0;
    }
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
    if (this.isInsufficientMaterial()) return 0;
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
    const inCheck =
      this.checkExtension || depth >= 3
        ? this.isKingInCheck(this.turn)
        : false;
    const extension =
      this.checkExtension && inCheck && extensions < 4 ? 1 : 0;
    if (extension && this.searchStats) {
      this.searchStats.checkExtensions =
        (this.searchStats.checkExtensions || 0) + 1;
    }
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
      const savedEpIndex = this.trackZobrist ? this.epHashIndex() : 8;
      const savedTT = this.searchTT;
      const reduction = depth >= 6 ? 3 : 2;
      this.turn = this.turn === "w" ? "b" : "w";
      this.enPassantTarget = null;
      this.halfMoveClock += 1;
      if (this.trackZobrist) {
        let hashAfterNull = this.zobristHash;
        hashAfterNull ^= ZOBRIST.turn;
        hashAfterNull ^= ZOBRIST.ep[savedEpIndex];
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
          extensions,
        );
      } finally {
        this.turn = savedTurn;
        this.enPassantTarget = savedEp;
        this.halfMoveClock = savedHalfMove;
        this.zobristHash = savedHash;
        this.searchTT = savedTT;
      }
      if (this.searchAborted) return 0;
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
        depth - 1 - reduction + extension,
        -beta,
        -alpha,
        ply + 1,
        true,
        extensions + extension,
      );
      if (reduction && score > alpha) {
        score = -this.search(
          depth - 1 + extension,
          -beta,
          -alpha,
          ply + 1,
          true,
          extensions + extension,
        );
      }
      this.unmakeSearchMove(state);
      if (this.searchAborted) return 0;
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
    if (this.searchAborted) return 0;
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
    return best === 0 ? 0 : best;
  },
    searchRoot(moves, depth, deadline = 0, windowAlpha = -Infinity, windowBeta = Infinity) {
    const previousDeadline = this.searchDeadline;
    const activeDeadline = deadline || this.searchDeadline || 0;
    this.searchDeadline = activeDeadline;
    try {
      let best = moves[0];
      let bestScore = -Infinity;
      let alpha = windowAlpha;
      let complete = true;
      let firstMove = true;
      const rootExtension =
        this.checkExtension && this.isKingInCheck(this.turn) ? 1 : 0;
      for (const move of moves) {
        if (this.searchAborted) {
          complete = false;
          break;
        }
        if (activeDeadline && Date.now() >= activeDeadline) {
          this.searchAborted = true;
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
          score = -this.search(
            depth - 1 + rootExtension,
            -windowBeta,
            -alpha,
            1,
            true,
            rootExtension,
          );
        } else {
          if (this.searchStats) this.searchStats.pvsSearches += 1;
          score = -this.search(
            depth - 1 + rootExtension,
            -alpha - 1,
            -alpha,
            1,
            true,
            rootExtension,
          );
          if (score > alpha) {
            if (this.searchStats) this.searchStats.pvsResearches += 1;
            score = -this.search(
              depth - 1 + rootExtension,
              -windowBeta,
              -alpha,
              1,
              true,
              rootExtension,
            );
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
        bestScore: bestScore === 0 ? 0 : bestScore,
        complete,
        failLow: bestScore <= windowAlpha,
        failHigh: bestScore >= windowBeta,
      };
    } finally {
      this.searchDeadline = previousDeadline;
    }
  },
    searchIterative(moves, maxDepth, timeCap) {
    const start = Date.now();
    const deadline = start + timeCap;
    const ordered = moves.slice();
    this.orderMoves(ordered);
    let best = ordered[0];
    this.lastCompletedDepth = 0;
    let previousScore = null;
    const savedDeadline = this.searchDeadline;
    try {
      for (let depth = 1; depth <= maxDepth; depth++) {
        if (depth > 2 && Date.now() >= deadline) break;
        const depthDeadline = depth <= 2 ? 0 : deadline;
        this.searchDeadline = depthDeadline;
        let alpha = -Infinity;
        let beta = Infinity;
        let attempts = 0;
        if (depth >= 3 && Number.isFinite(previousScore)) {
          alpha = previousScore - 50;
          beta = previousScore + 50;
        }
        let result;
        while (true) {
          result = this.searchRoot(
            ordered,
            depth,
            depthDeadline,
            alpha,
            beta,
          );
          if (!result.complete || this.searchAborted) break;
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
        if (this.searchAborted || !complete) break;
        this.lastCompletedDepth = depth;
        if (localBest) {
          best = localBest;
          this.lastRootScore = bestScore === 0 ? 0 : bestScore;
          previousScore = bestScore;
          const index = ordered.indexOf(localBest);
          if (index > 0) {
            ordered.splice(index, 1);
            ordered.unshift(localBest);
          }
          if (bestScore >= MATE_THRESHOLD) break;
        }
        if (depth >= 2 && Date.now() >= deadline) break;
      }
      return best;
    } finally {
      this.searchDeadline = savedDeadline;
    }
  }
};
