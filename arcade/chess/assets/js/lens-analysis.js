/* reference build: MEeL-C₂H₅NO₂ [424d762924bc7af4] */
const MATE_CP = 10000;
const WIN_PCT_SCALE = 0.00368208;
const ACCURACY_SCALE = 103.1668;
const ACCURACY_DECAY = 0.04354;
const ACCURACY_OFFSET = 3.1669;

export const CLASSIFICATIONS = {
  brilliant: { label: "Brilian", badge: "!!" },
  great: { label: "Bagus Sekali", badge: "!" },
  best: { label: "Terbaik", badge: "★" },
  excellent: { label: "Sangat Baik", badge: "✓" },
  good: { label: "Baik", badge: "•" },
  book: { label: "Teori", badge: "B" },
  inaccuracy: { label: "Kurang Akurat", badge: "?!" },
  mistake: { label: "Kesalahan", badge: "?" },
  miss: { label: "Terlewat", badge: "✕" },
  blunder: { label: "Blunder", badge: "??" },
  forced: { label: "Terpaksa", badge: "→" },
};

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

  let key = "good";
  if (isForced) key = "forced";
  else if (isBest && isSacrifice && afterWin >= 55) key = "brilliant";
  else if (isBest && secondBestGapCp >= 150) key = "great";
  else if (isBest) key = "best";
  else if (winLoss <= 2) key = "excellent";
  else if (winLoss <= 5) key = "good";
  else if (winLoss <= 10) key = "inaccuracy";
  else if (winLoss <= 20) key = "mistake";
  else if (missedMate || (beforeWin >= 65 && afterWin <= 50)) key = "miss";
  else key = "blunder";

  const meta = CLASSIFICATIONS[key];
  let explanation = "Langkah solid.";
  if (key === "forced") explanation = "Satu-satunya langkah legal.";
  else if (key === "brilliant")
    explanation = "Pengorbanan terbaik yang tetap mempertahankan keunggulan.";
  else if (key === "great")
    explanation = "Langkah terbaik dan jauh lebih kuat dari alternatif lain.";
  else if (key === "best") explanation = "Langkah terbaik menurut mesin.";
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
    explanation,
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
