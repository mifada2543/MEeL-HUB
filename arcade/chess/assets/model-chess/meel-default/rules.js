/* reference build: MEeL-C₂H₅NO₂ [f5185d05201dab8f] */
import { FILES, RANKS, KNIGHT_OFFSETS, KING_OFFSETS, ROOK_DIRECTIONS, BISHOP_DIRECTIONS, PROMOTION_PIECES, ZOBRIST } from "./constants.js";

function legalEnPassantFile(game) {
  const ep = game.enPassantTarget;
  if (!ep) return -1;
  const direction = game.turn === "w" ? -1 : 1;
  const pawnRow = ep.r - direction;
  if (pawnRow < 0 || pawnRow >= 8) return -1;
  if (game.board[ep.r][ep.c] !== null) return -1;
  const enemy = game.turn === "w" ? "b" : "w";
  const victim = game.board[pawnRow][ep.c];
  if (!victim || victim.type !== "p" || victim.color !== enemy) return -1;
  for (const pawnCol of [ep.c - 1, ep.c + 1]) {
    if (pawnCol < 0 || pawnCol >= 8) continue;
    const pawn = game.board[pawnRow][pawnCol];
    if (!pawn || pawn.type !== "p" || pawn.color !== game.turn) continue;
    game.board[pawnRow][pawnCol] = null;
    game.board[pawnRow][ep.c] = null;
    game.board[ep.r][ep.c] = pawn;
    const king = game.kingPositions[game.turn];
    const inCheck = king ? game.isSquareAttacked(king.r, king.c, enemy) : false;
    game.board[pawnRow][pawnCol] = pawn;
    game.board[pawnRow][ep.c] = victim;
    game.board[ep.r][ep.c] = null;
    if (!inCheck) return ep.c;
  }
  return -1;
}

export function createRulesMethods(sounds) {
  return {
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
    },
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
    },
    getPiece(r, c) {
      if (r < 0 || r >= 8 || c < 0 || c >= 8) return null;
      return this.board[r][c];
    },
    movePiece(fromR, fromC, toR, toC, simulate = false) {
      const piece = this.board[fromR][fromC];
      const target = this.board[toR][toC];
      if (piece.type === "k") {
        this.kingPositions[piece.color] = { r: toR, c: toC };
      }
      this.board[toR][toC] = piece;
      this.board[fromR][fromC] = null;
      return target;
    },
    undoMovePiece(fromR, fromC, toR, toC, originalPiece, originalTarget) {
      this.board[fromR][fromC] = originalPiece;
      this.board[toR][toC] = originalTarget;
      if (originalPiece.type === "k") {
        this.kingPositions[originalPiece.color] = { r: fromR, c: fromC };
      }
    },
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
    },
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
    },
    moveToUci(move) {
      if (!move || !move.from || !move.to) return null;
      const from = FILES[move.from.c] + RANKS[move.from.r];
      const to = FILES[move.to.c] + RANKS[move.to.r];
      return from + to + (move.promotion || "");
    },
    uciToMove(uci) {
      if (typeof uci !== "string" || !/^[a-h][1-8][a-h][1-8][qrbn]?$/.test(uci))
        return null;
      const promotion = uci[4] && PROMOTION_PIECES.includes(uci[4]) ? uci[4] : null;
      return {
        from: { r: 8 - Number(uci[1]), c: uci.charCodeAt(0) - 97 },
        to: { r: 8 - Number(uci[3]), c: uci.charCodeAt(2) - 97 },
        promotion,
      };
    },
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
    },
    getEnPassantHash() {
      const ep = this.enPassantTarget;
      if (!ep) return "-";
      return legalEnPassantFile(this) >= 0 ? FILES[ep.c] + RANKS[ep.r] : "-";
    },
    castlingHashIndex() {
      return (
        (this.castlingRights.w.k ? 1 : 0) |
        (this.castlingRights.w.q ? 2 : 0) |
        (this.castlingRights.b.k ? 4 : 0) |
        (this.castlingRights.b.q ? 8 : 0)
      );
    },
    epHashIndex() {
      const file = legalEnPassantFile(this);
      return file >= 0 ? file : 8;
    },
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
    },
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
    },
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
    },
    isKingInCheck(color) {
      const king = this.kingPositions[color];
      if (!king) return false;
      return this.isSquareAttacked(
        king.r,
        king.c,
        color === "w" ? "b" : "w",
      );
    },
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
    },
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
    getValidMoves(r, c, color = this.turn) {
      return this.legalMovesFrom(r, c, color);
    },
    hasAnyValidMoves(color) {
      for (let r = 0; r < 8; r++) {
        for (let c = 0; c < 8; c++) {
          const piece = this.board[r][c];
          if (piece && piece.color === color && this.getValidMoves(r, c, color).length > 0)
            return true;
        }
      }
      return false;
    },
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
  };
}
