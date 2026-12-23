/* reference build: MEeL-C₂H₅NO₂ [424d762924bc7af4] */
const MATE_CP = 10000;
const WIN_PCT_SCALE = 0.00368208;
const ACCURACY_SCALE = 103.1668;
const ACCURACY_DECAY = 0.04354;
const ACCURACY_OFFSET = 3.1669;
const PIECE_VALUES = { p: 1, n: 3, b: 3, r: 5, q: 9, k: 0 };
const SACRIFICE_MIN_VALUE = 3;
const SACRIFICE_MIN_LOSS = 2;
const TRICKY_MAX_WIN_LOSS = 10;

export const CLASSIFICATIONS = {
  brilliant: { label: "Brilian", badge: "!!" },
  great: { label: "Bagus", badge: "!" },
  tricky: { label: "Tricky", badge: "!?" },
  book: { label: "Buku", badge: "B" },
  best: { label: "Terbaik", badge: "★" },
  excellent: { label: "Sangat Baik", badge: "✓" },
  good: { label: "Baik", badge: "✓" },
  inaccuracy: { label: "Tidak Akurat", badge: "?!" },
  mistake: { label: "Kesalahan", badge: "?" },
  miss: { label: "Terlewat", badge: "✕" },
  blunder: { label: "Blunder", badge: "??" },
  forced: { label: "Terpaksa", badge: "→" },
};

function inside(r, c) {
  return r >= 0 && r < 8 && c >= 0 && c < 8;
}

function findAttackers(board, targetR, targetC, byColor) {
  const attackers = [];
  const add = (r, c, types) => {
    if (!inside(r, c)) return;
    const piece = board?.[r]?.[c];
    if (piece && piece.color === byColor && types.includes(piece.type)) {
      attackers.push({ r, c, type: piece.type, color: piece.color });
    }
  };
  const pawnDr = byColor === "w" ? 1 : -1;
  add(targetR + pawnDr, targetC - 1, ["p"]);
  add(targetR + pawnDr, targetC + 1, ["p"]);
  for (const [dr, dc] of [
    [-2, -1], [-2, 1], [-1, -2], [-1, 2],
    [1, -2], [1, 2], [2, -1], [2, 1],
  ]) add(targetR + dr, targetC + dc, ["n"]);
  for (const [dr, dc] of [
    [-1, -1], [-1, 0], [-1, 1], [0, -1],
    [0, 1], [1, -1], [1, 0], [1, 1],
  ]) add(targetR + dr, targetC + dc, ["k"]);
  for (const [dr, dc] of [[-1, -1], [-1, 1], [1, -1], [1, 1]]) {
    for (let step = 1; step < 8; step++) {
      const r = targetR + dr * step;
      const c = targetC + dc * step;
      if (!inside(r, c)) break;
      const piece = board?.[r]?.[c];
      if (!piece) continue;
      if (piece.color === byColor && ["b", "q"].includes(piece.type)) {
        attackers.push({ r, c, type: piece.type, color: piece.color });
      }
      break;
    }
  }
  for (const [dr, dc] of [[-1, 0], [1, 0], [0, -1], [0, 1]]) {
    for (let step = 1; step < 8; step++) {
      const r = targetR + dr * step;
      const c = targetC + dc * step;
      if (!inside(r, c)) break;
      const piece = board?.[r]?.[c];
      if (!piece) continue;
      if (piece.color === byColor && ["r", "q"].includes(piece.type)) {
        attackers.push({ r, c, type: piece.type, color: piece.color });
      }
      break;
    }
  }
  return attackers;
}

function exchangeGain(board, r, c, sideToMove, allowedOrigins = null, depth = 0) {
  if (depth > 16) return 0;
  const target = board?.[r]?.[c];
  if (!target || target.type === "k") return 0;
  const opponent = sideToMove === "w" ? "b" : "w";
  const attackers = findAttackers(board, r, c, sideToMove).filter((attacker) => {
    if (!allowedOrigins) return true;
    const from = "abcdefgh"[attacker.c] + (8 - attacker.r);
    return allowedOrigins.has(from);
  });
  if (!attackers.length) return 0;
  let best = 0;
  for (const attacker of attackers) {
    if (attacker.type === "k") {
      const defended = findAttackers(board, r, c, opponent).some(
        (defender) => defender.r !== r || defender.c !== c,
      );
      if (defended) continue;
    }
    const capturedValue = PIECE_VALUES[target.type] || 0;
    const movingPiece = board[attacker.r][attacker.c];
    board[attacker.r][attacker.c] = null;
    board[r][c] = movingPiece;
    const gain =
      capturedValue - exchangeGain(board, r, c, opponent, null, depth + 1);
    board[r][c] = target;
    board[attacker.r][attacker.c] = movingPiece;
    if (gain > best) best = gain;
  }
  return best;
}

export function detectSacrifice({
  beforeBoard,
  afterBoard,
  move,
  turn,
  opponentLegalMoves = null,
} = {}) {
  if (!beforeBoard || !afterBoard || !move?.to || !turn) return false;
  const to = move.to;
  const piece = afterBoard?.[to.r]?.[to.c];
  if (!piece || piece.color !== turn) return false;
  const movedValue = PIECE_VALUES[piece.type] || 0;
  if (movedValue < SACRIFICE_MIN_VALUE) return false;
  const opponent = turn === "w" ? "b" : "w";
  // shortcut: SEE treats deeper recaptures as pseudo-legal (ignores pins/check); upgrade if classification disputes appear.
  let allowedOrigins = null;
  if (Array.isArray(opponentLegalMoves)) {
    const destination = "abcdefgh"[to.c] + (8 - to.r);
    allowedOrigins = new Set();
    for (const uci of opponentLegalMoves) {
      if (typeof uci !== "string" || !/^[a-h][1-8][a-h][1-8]/.test(uci)) {
        continue;
      }
      if (uci.slice(2, 4) === destination) allowedOrigins.add(uci.slice(0, 2));
    }
    if (!allowedOrigins.size) return false;
  }
  const captured = beforeBoard?.[to.r]?.[to.c];
  const capturedValue =
    captured && captured.color !== turn ? PIECE_VALUES[captured.type] || 0 : 0;
  const board = afterBoard.map((row) =>
    row.map((cell) => (cell ? { ...cell } : null)),
  );
  const opponentGain = exchangeGain(
    board,
    to.r,
    to.c,
    opponent,
    allowedOrigins,
    0,
  );
  if (opponentGain <= 0) return false;
  return opponentGain - capturedValue >= SACRIFICE_MIN_LOSS;
}

function parseUci(uci) {
  if (typeof uci !== "string" || !/^[a-h][1-8][a-h][1-8][qrbn]?$/.test(uci)) {
    return null;
  }
  return {
    from: { r: 8 - Number(uci[1]), c: uci.charCodeAt(0) - 97 },
    to: { r: 8 - Number(uci[3]), c: uci.charCodeAt(2) - 97 },
    promotion: uci[4] || null,
  };
}

function isRetreat(move) {
  if (!move?.from || !move?.to) return false;
  const forward = move.color === "b" ? 1 : -1;
  return (move.to.r - move.from.r) * forward < 0;
}

function isSimpleRecapture(beforeBoard, move, previousMove = null) {
  if (!beforeBoard || !move?.to || !previousMove?.to) return false;
  if (previousMove.to.r !== move.to.r || previousMove.to.c !== move.to.c) return false;
  const target = beforeBoard[move.to.r]?.[move.to.c];
  return !!target && target.color !== move.color;
}

function createsFork(afterBoard, move, turn) {
  const piece = afterBoard?.[move.to.r]?.[move.to.c];
  if (!piece || piece.color !== turn) return false;
  const attacker = { r: move.to.r, c: move.to.c, type: piece.type, color: turn };
  const opponent = turn === "w" ? "b" : "w";
  let targets = 0;
  for (let r = 0; r < 8; r++) {
    for (let c = 0; c < 8; c++) {
      const target = afterBoard[r]?.[c];
      if (!target || target.color !== opponent || target.type === "k") continue;
      if (target.type === "p") continue;
      if (attacksSquare(afterBoard, attacker, r, c, turn)) targets += 1;
    }
  }
  return targets >= 2;
}

function attacksSquare(board, attacker, targetR, targetC, color) {
  const { r, c, type } = attacker;
  const dr = targetR - r;
  const dc = targetC - c;
  if (type === "n") {
    return (
      (Math.abs(dr) === 2 && Math.abs(dc) === 1) ||
      (Math.abs(dr) === 1 && Math.abs(dc) === 2)
    );
  }
  if (type === "p") {
    const forward = color === "w" ? -1 : 1;
    return dr === forward && Math.abs(dc) === 1;
  }
  if (type === "k") return Math.max(Math.abs(dr), Math.abs(dc)) === 1;
  const straight = dr === 0 || dc === 0;
  const diagonal = Math.abs(dr) === Math.abs(dc);
  if (type === "r" && !straight) return false;
  if (type === "b" && !diagonal) return false;
  if (type === "q" && !straight && !diagonal) return false;
  const stepR = Math.sign(dr);
  const stepC = Math.sign(dc);
  let rr = r + stepR;
  let cc = c + stepC;
  while (rr !== targetR || cc !== targetC) {
    if (board?.[rr]?.[cc]) return false;
    rr += stepR;
    cc += stepC;
  }
  return true;
}

function isKingAttacked(board, kingColor) {
  const attacker = kingColor === "w" ? "b" : "w";
  let king = null;
  for (let r = 0; r < 8; r++) {
    for (let c = 0; c < 8; c++) {
      const piece = board?.[r]?.[c];
      if (piece && piece.type === "k" && piece.color === kingColor) {
        king = { r, c };
      }
    }
  }
  if (!king) return false;
  for (let r = 0; r < 8; r++) {
    for (let c = 0; c < 8; c++) {
      const piece = board?.[r]?.[c];
      if (!piece || piece.color !== attacker) continue;
      if (attacksSquare(board, { ...piece, r, c }, king.r, king.c, attacker)) {
        return true;
      }
    }
  }
  return false;
}

function createsMateThreat(afterBoard, afterLegalMoves, turn) {
  if (!Array.isArray(afterLegalMoves) || afterLegalMoves.length > 0) {
    return false;
  }
  const opponent = turn === "w" ? "b" : "w";
  return isKingAttacked(afterBoard, opponent);
}

function bestMoveMakesSameThreat(bestUci, beforeBoard, turn) {
  const move = parseUci(bestUci);
  if (!move) return false;
  const board = beforeBoard?.map((row) =>
    row.map((cell) => (cell ? { ...cell } : null)),
  );
  if (!board) return false;
  const piece = board[move.from.r]?.[move.from.c];
  if (!piece || piece.color !== turn) return false;
  const captured = board[move.to.r]?.[move.to.c];
  board[move.from.r][move.from.c] = null;
  board[move.to.r][move.to.c] = move.promotion
    ? { type: move.promotion, color: turn }
    : piece;
  const candidate = { ...move, color: turn, captured: !!captured };
  if (isRetreat(candidate)) return false;
  const opponent = turn === "w" ? "b" : "w";
  return (
    createsFork(board, candidate, turn) ||
    isKingAttacked(board, opponent)
  );
}

function detectTricky({
  turn,
  playedUci,
  bestUci,
  beforeBoard,
  afterBoard,
  afterLegalMoves = null,
  afterCheck = false,
  previousMove = null,
  isSacrifice = false,
  winLoss = 0,
}) {
  if (!turn || !playedUci) return false;
  if (winLoss <= 2 || winLoss > TRICKY_MAX_WIN_LOSS) return false;
  const move = parseUci(playedUci);
  if (!move) return false;
  if (!beforeBoard || !afterBoard) return isSacrifice === true;
  if (isRetreat({ ...move, color: turn })) return false;
  if (isSimpleRecapture(beforeBoard, { ...move, color: turn }, previousMove)) {
    return false;
  }
  if (bestMoveMakesSameThreat(bestUci, beforeBoard, turn)) return false;
  const mateThreat =
    Array.isArray(afterLegalMoves) &&
    createsMateThreat(afterBoard, afterLegalMoves, turn);
  return (
    isSacrifice ||
    createsFork(afterBoard, move, turn) ||
    mateThreat ||
    afterCheck
  );
}

export function formatEvalForTurn(score, turn) {
  if (!score) return "0.0";
  const sign = turn === "b" ? -1 : 1;
  if (score.mate != null && Number.isFinite(score.mate)) {
    return formatEval({ cp: null, mate: score.mate * sign });
  }
  return formatEval({ cp: scoreToCp(score) * sign, mate: null });
}

export function scoreToCp(score) {
  if (!score) return 0;
  if (score.mate != null && Number.isFinite(score.mate)) {
    const mate = Math.max(-50, Math.min(50, score.mate));
    return mate > 0 ? MATE_CP - mate * 10 : -MATE_CP - mate * 10;
  }
  const cp = Number(score.cp);
  if (!Number.isFinite(cp)) return 0;
  return Math.max(-MATE_CP, Math.min(MATE_CP, cp));
}

export function cpToWinPct(cp) {
  if (!Number.isFinite(cp)) return 50;
  const clamped = Math.max(-MATE_CP, Math.min(MATE_CP, cp));
  return 50 + 50 * (2 / (1 + Math.exp(-WIN_PCT_SCALE * clamped)) - 1);
}

export function scoreToWinPct(score) {
  if (score && score.mate != null && Number.isFinite(score.mate))
    return score.mate > 0 ? 100 : 0;
  return cpToWinPct(scoreToCp(score));
}

export function winLossToAccuracy(loss) {
  if (!Number.isFinite(loss)) return null;
  if (loss <= 0) return 100;
  const value =
    ACCURACY_SCALE * Math.exp(-ACCURACY_DECAY * loss) - ACCURACY_OFFSET;
  return Math.max(0, Math.min(100, value));
}

function perspective(score, turn) {
  const cp = scoreToCp(score);
  return turn === "w" ? cp : -cp;
}

export function classifyMove(input) {
  const {
    turn,
    playedUci,
    bestUci,
    before,
    after,
    beforeBoard = null,
    afterBoard = null,
    afterLegalMoves = null,
    afterCheck = false,
    previousMove = null,
    isForced = false,
    isSacrifice = false,
    secondBestGapCp = 0,
  } = input;
  const playerBefore = perspective(before, turn);
  const playerAfter = perspective(after, turn);
  const beforeWin = cpToWinPct(playerBefore);
  const afterWin = cpToWinPct(playerAfter);
  const winLoss = Math.max(0, beforeWin - afterWin);
  const cpLoss = Math.max(0, playerBefore - playerAfter);
  const accuracy = winLossToAccuracy(winLoss);
  const isBest = !!bestUci && playedUci === bestUci;
  const missedMate =
    before &&
    before.mate != null &&
    before.mate > 0 &&
    (!after || after.mate == null || after.mate <= 0);
  const isTricky = detectTricky({
    turn,
    playedUci,
    bestUci,
    beforeBoard,
    afterBoard,
    afterLegalMoves,
    afterCheck,
    previousMove,
    isSacrifice,
    winLoss,
  });

  const nearBest = isBest || winLoss <= 1;
  const criticalSwing =
    (beforeWin < 50 && afterWin >= 65) ||
    (beforeWin >= 45 && beforeWin < 60 && afterWin >= 70) ||
    (beforeWin < 35 && afterWin >= 50);
  const missedOpportunity = missedMate || (beforeWin >= 65 && afterWin <= 50);

  let key = "good";
  if (isForced) key = "forced";
  else if (nearBest && isSacrifice && afterWin >= 55 && beforeWin < 90)
    key = "brilliant";
  else if (isBest && secondBestGapCp >= 150 && (secondBestGapCp >= 250 || criticalSwing))
    key = "great";
  else if (isBest) key = "best";
  else if (isTricky) key = "tricky";
  else if (winLoss <= 2) key = "excellent";
  else if (winLoss <= 5) key = "good";
  else if (winLoss <= 10) key = "inaccuracy";
  else if (missedOpportunity) key = "miss";
  else if (winLoss <= 20) key = "mistake";
  else key = "blunder";

  const meta = CLASSIFICATIONS[key];
  let explanation = "Langkah solid.";
  if (key === "forced") explanation = "Satu-satunya langkah legal.";
  else if (key === "best") explanation = "Langkah terbaik menurut mesin.";
  else if (key === "brilliant")
    explanation = "Pengorbanan terbaik yang tetap mempertahankan keunggulan.";
  else if (key === "great")
    explanation = "Langkah terbaik dan jauh lebih kuat dari alternatif lain.";
  else if (key === "tricky")
    explanation = "Langkah mengecoh yang sulit dihadapi lawan.";
  else if (key === "excellent")
    explanation = "Sangat akurat; peluang menang hampir tidak berubah.";
  else if (key === "good")
    explanation = "Langkah baik dengan kehilangan peluang kecil.";
  else if (key === "inaccuracy")
    explanation = "Kurang akurat; ada langkah yang lebih kuat.";
  else if (key === "mistake")
    explanation = "Kesalahan; evaluasi posisi turun cukup jauh.";
  else if (key === "miss")
    explanation = "Peluang besar terlewat, termasuk kemungkinan skakmat.";
  else if (key === "blunder")
    explanation = "Blunder; kehilangan banyak peluang menang.";
  if (bestUci && !isBest && key !== "forced")
    explanation += ` Langkah terbaik: ${bestUci}.`;

  return {
    key,
    label: meta.label,
    badge: meta.badge,
    cpLoss,
    winLoss,
    accuracy,
    sacrifice: isSacrifice === true,
    tricky: key === "tricky",
    forced: isForced === true,
    explanation,
  };
}

export function buildBookPrefixes(lines = []) {
  const prefixes = new Set();
  for (const line of lines || []) {
    let prefix = "";
    for (const uci of line) {
      prefix += uci;
      prefixes.add(prefix);
    }
  }
  return prefixes;
}

export function applyBookClassification(review, isBook = false) {
  if (!review || !isBook) return review;
  const meta = CLASSIFICATIONS.book;
  return {
    ...review,
    key: "book",
    label: meta.label,
    badge: meta.badge,
    accuracy: 100,
    winLoss: 0,
    cpLoss: 0,
    explanation: "Langkah pembukaan yang umum.",
  };
}

export function summarizeReview(reviews) {
  const accuracy = { w: null, b: null };
  const sums = { w: { total: 0, count: 0 }, b: { total: 0, count: 0 } };
  const counts = {};
  for (const key of Object.keys(CLASSIFICATIONS)) counts[key] = 0;
  for (const review of reviews) {
    if (!review) continue;
    if (counts[review.key] != null) counts[review.key] += 1;
    const side = review.turn === "b" ? "b" : "w";
    if (Number.isFinite(review.accuracy)) {
      sums[side].total += review.accuracy;
      sums[side].count += 1;
    }
  }
  for (const side of ["w", "b"]) {
    accuracy[side] = sums[side].count
      ? sums[side].total / sums[side].count
      : null;
  }
  return { accuracy, counts };
}

export function formatEval(score) {
  if (!score) return "0.0";
  if (score.mate != null && Number.isFinite(score.mate))
    return `${score.mate > 0 ? "M" : "-M"}${Math.abs(score.mate)}`;
  const cp = scoreToCp(score);
  return `${cp > 0 ? "+" : ""}${(cp / 100).toFixed(1)}`;
}
