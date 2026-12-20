/* reference build: MEeL-C₄H₉NO₂ [4f21fbf34c5ce61e] */
const BASE_POINTS = { biasa: 10, emas: 30, bom: -20 };

export function getMultiplier(streak) {
  return Math.min(5, 1 + Math.floor(streak / 3) * 0.5);
}

export function pointsFor(type, multiplier) {
  const base = BASE_POINTS[type] ?? 0;
  return Math.round(base * multiplier);
}

export function clampScore(value) {
  return Math.max(0, value);
}

export function getAccuracy(stats) {
  return stats.hittable > 0 ? stats.hits / stats.hittable : 0;
}

export function precisionBonus(stats) {
  const clean = stats.misses === 0 && stats.bombsHit === 0;
  const enough = stats.hittable > 0 && stats.hits >= 0.5 * stats.hittable;
  return clean && enough ? 100 : 0;
}
