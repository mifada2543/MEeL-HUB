/* reference build: MEeL-C₄H₉NO₂ [508c541c6c200069] */
import { DEFAULT_SKIN, SKINS } from './config.js';

export function isValidSkin(key) {
  return SKINS.some((skin) => skin.key === key);
}

export function getSkin(key) {
  return isValidSkin(key) ? key : DEFAULT_SKIN;
}

export function initialProgress() {
  return {
    goldHits: 0,
    cleanDifficulties: [],
    bestScore: 0,
    bestHits: 0,
    maxMultiplier: 1,
  };
}

function numberOr(value, fallback = 0) {
  return Number(value) || fallback;
}

export function updateProgress(progress, result = {}) {
  const base = progress && typeof progress === 'object' ? progress : initialProgress();
  const round = result && typeof result === 'object' ? result : {};
  const cleanDifficulties = Array.isArray(base.cleanDifficulties)
    ? [...base.cleanDifficulties]
    : [];

  if (round.misses === 0 && round.difficulty && !cleanDifficulties.includes(round.difficulty)) {
    cleanDifficulties.push(round.difficulty);
  }

  return {
    goldHits: numberOr(base.goldHits) + numberOr(round.goldHits),
    cleanDifficulties,
    bestScore: Math.max(numberOr(base.bestScore), numberOr(round.score)),
    bestHits: Math.max(numberOr(base.bestHits), numberOr(round.hits)),
    maxMultiplier: Math.max(numberOr(base.maxMultiplier, 1), numberOr(round.maxMultiplier, 1)),
  };
}

export function isChallengeComplete(challengeId, progress, result = null) {
  const state = progress && typeof progress === 'object' ? progress : initialProgress();
  switch (challengeId) {
    case 'gold10':
      return numberOr(state.goldHits) >= 10;
    case 'noMiss':
      return Boolean(result) && result.misses === 0;
    case 'score300':
      return numberOr(state.bestScore) >= 300;
    case 'allClean':
      return (Array.isArray(state.cleanDifficulties) ? state.cleanDifficulties : []).length >= 3;
    case 'combo5':
      return numberOr(state.maxMultiplier, 1) >= 5;
    default:
      return false;
  }
}

export function challengeProgressText(challengeId, progress) {
  const state = progress && typeof progress === 'object' ? progress : initialProgress();
  switch (challengeId) {
    case 'gold10':
      return `${Math.min(numberOr(state.goldHits), 10)}/10`;
    case 'score300':
      return `${Math.min(numberOr(state.bestScore), 300)}/300`;
    case 'allClean':
      return `${Math.min((Array.isArray(state.cleanDifficulties) ? state.cleanDifficulties : []).length, 3)}/3`;
    default:
      return '';
  }
}

export function evaluateUnlocks(progress, unlocked, result = null) {
  const current = new Set([DEFAULT_SKIN]);
  for (const key of Array.isArray(unlocked) ? unlocked : []) {
    if (isValidSkin(key)) current.add(key);
  }

  const newlyUnlocked = [];
  for (const skin of SKINS) {
    if (!skin.challengeId || current.has(skin.key)) continue;
    if (!isChallengeComplete(skin.challengeId, progress, result)) continue;
    current.add(skin.key);
    newlyUnlocked.push(skin.key);
  }

  return { unlocked: [...current], newlyUnlocked };
}
