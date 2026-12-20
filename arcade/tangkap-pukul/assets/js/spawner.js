/* reference build: MEeL-C₄H₉NO₂ [09cb342e8af29ecf] */
import { getBurstChance } from './difficulty.js';

const CORNERS = [0, 2, 6, 8];

function pickFrom(candidates) {
  if (candidates.length === 0) return -1;
  return candidates[Math.floor(Math.random() * candidates.length)];
}

export function pickHole(holes, lastHole) {
  const candidates = [];
  for (let i = 0; i < holes.length; i++) {
    if (holes[i] == null && i !== lastHole) candidates.push(i);
  }
  return pickFrom(candidates);
}

export function pickCornerHole(holes) {
  const candidates = CORNERS.filter((i) => holes[i] == null);
  return pickFrom(candidates);
}

export function pickType(elapsedMs, preset, goldDue) {
  if (goldDue) return 'emas';
  if (elapsedMs >= preset.bombFromMs && Math.random() < preset.bombChance) {
    return 'bom';
  }
  return 'biasa';
}

export function getSpawnCount(progress, preset, maxConcurrent) {
  if (maxConcurrent <= 1) return 1;
  if (Math.random() >= getBurstChance(progress, preset)) return 1;
  if (maxConcurrent >= 3 && Math.random() < 0.35) return 3;
  return 2;
}

export function makeMole(type, upMs) {
  return {
    type,
    state: 'up',
    remainingUp: upMs,
    hitRemaining: 0,
    whacked: false,
  };
}
