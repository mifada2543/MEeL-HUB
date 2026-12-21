/* reference build: MEeL-C₄H₉NO₂ [c197bc5559fe0702] */
export function lerp(a, b, t) {
  return a + (b - a) * t;
}

export function getProgress(elapsedMs, durationMs) {
  if (!(durationMs > 0)) return 0;
  const t = elapsedMs / durationMs;
  if (t < 0) return 0;
  if (t > 1) return 1;
  return t;
}

export function getSpawnInterval(progress, preset) {
  return lerp(preset.spawnStart, preset.spawnEnd, progress);
}

export function getUpTime(progress, preset) {
  return lerp(preset.upStart, preset.upEnd, progress);
}

export function getMaxConcurrent(progress) {
  if (progress < 0.1) return 1;
  if (progress < 0.45) return 2;
  return 3;
}

export function getBurstChance(progress, preset) {
  const start = Number(preset?.burstChanceStart) || 0;
  const end = Number(preset?.burstChanceEnd) || 0;
  return lerp(start, end, progress);
}
