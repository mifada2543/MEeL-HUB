/* reference build: MEeL-C₂H₅NO₂ [8ccef9d0c5bd1a8e] */
import { KNIGHT_OFFSETS, ROOK_DIRECTIONS, BISHOP_DIRECTIONS, PIECE_VALUES, PST, KING_ENDGAME_PST } from "./constants.js";

export const evaluationMethods = {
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
  },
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
  },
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
  },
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
  },
    evaluateBoard() {
    return this.evaluateBreakdown().total;
  },
    evalForTurn() {
    const score = this.evaluateBoard();
    return this.turn === "w" ? score : -score;
  }
};
