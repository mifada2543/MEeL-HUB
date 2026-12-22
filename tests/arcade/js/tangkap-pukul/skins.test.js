/* reference build: MEeL-C₄H₉NO₂ [32cdba072dd48dac] */
import test from 'node:test';
import assert from 'node:assert/strict';
import {
  isValidSkin,
  getSkin,
  initialProgress,
  updateProgress,
  isChallengeComplete,
  challengeProgressText,
  evaluateUnlocks,
} from '../../../../arcade/tangkap-pukul/assets/js/skins.js';
import {
  DEFAULT_SKIN,
  SKINS,
  CHALLENGES,
} from '../../../../arcade/tangkap-pukul/assets/js/config.js';

test('initialProgress tidak shared antar pemanggilan', () => {
  const a = initialProgress();
  const b = initialProgress();
  assert.notEqual(a, b);
  assert.notEqual(a.cleanDifficulties, b.cleanDifficulties);
  a.cleanDifficulties.push('santai');
  a.goldHits = 9;
  assert.deepEqual(b, {
    goldHits: 0,
    cleanDifficulties: [],
    bestScore: 0,
    bestHits: 0,
    maxMultiplier: 1,
  });
});

test('updateProgress mengembalikan object baru dan tidak memutasi argumen', () => {
  const progress = initialProgress();
  const result = {
    difficulty: 'standar',
    score: 120,
    hits: 8,
    misses: 0,
    goldHits: 2,
    maxMultiplier: 3,
  };
  const next = updateProgress(progress, result);
  assert.notEqual(next, progress);
  assert.deepEqual(progress, initialProgress());
  assert.deepEqual(result, {
    difficulty: 'standar',
    score: 120,
    hits: 8,
    misses: 0,
    goldHits: 2,
    maxMultiplier: 3,
  });
  assert.deepEqual(next, {
    goldHits: 2,
    cleanDifficulties: ['standar'],
    bestScore: 120,
    bestHits: 8,
    maxMultiplier: 3,
  });
});

test('goldHits diakumulasi, sedangkan skor/hits/pengali diambil terbaiknya', () => {
  let progress = updateProgress(initialProgress(), {
    difficulty: 'santai', score: 100, hits: 10, misses: 1, goldHits: 4, maxMultiplier: 2,
  });
  progress = updateProgress(progress, {
    difficulty: 'standar', score: 80, hits: 12, misses: 2, goldHits: 6, maxMultiplier: 1,
  });
  assert.equal(progress.goldHits, 10);
  assert.equal(progress.bestScore, 100);
  assert.equal(progress.bestHits, 12);
  assert.equal(progress.maxMultiplier, 2);
  assert.equal(isChallengeComplete('gold10', progress), true);
});

test('cleanDifficulties berisi difficulty unik hanya untuk ronde tanpa miss', () => {
  let progress = updateProgress(initialProgress(), {
    difficulty: 'santai', misses: 0, goldHits: 0, score: 0, hits: 0, maxMultiplier: 1,
  });
  progress = updateProgress(progress, {
    difficulty: 'santai', misses: 0, goldHits: 0, score: 0, hits: 0, maxMultiplier: 1,
  });
  progress = updateProgress(progress, {
    difficulty: 'standar', misses: 1, goldHits: 0, score: 0, hits: 0, maxMultiplier: 1,
  });
  assert.deepEqual(progress.cleanDifficulties, ['santai']);
  assert.equal(isChallengeComplete('allClean', progress), false);
  assert.equal(isChallengeComplete('allClean', {
    ...progress, cleanDifficulties: ['santai', 'standar', 'tantangan'],
  }), true);
});

test('noMiss hanya bisa dipenuhi lewat result ronde', () => {
  const progress = initialProgress();
  assert.equal(isChallengeComplete('noMiss', progress), false);
  assert.equal(isChallengeComplete('noMiss', progress, { misses: 1 }), false);
  assert.equal(isChallengeComplete('noMiss', progress, { misses: 0 }), true);
  assert.equal(isChallengeComplete('tidak-ada', progress, { misses: 0 }), false);
});

test('unlock bertahap mengikuti urutan SKINS', () => {
  const result = {
    difficulty: 'standar', score: 0, hits: 0, misses: 0, goldHits: 10, maxMultiplier: 1,
  };
  const progress = updateProgress(initialProgress(), result);
  const first = evaluateUnlocks(progress, [], result);
  assert.deepEqual(first.unlocked, ['klasik', 'panda', 'ninja']);
  assert.deepEqual(first.newlyUnlocked, ['panda', 'ninja']);

  const second = evaluateUnlocks(progress, first.unlocked, result);
  assert.deepEqual(second.unlocked, first.unlocked);
  assert.deepEqual(second.newlyUnlocked, []);
});

test('evaluateUnlocks tidak memutasi input dan newlyUnlocked hanya sekali', () => {
  const progress = {
    goldHits: 10,
    cleanDifficulties: [],
    bestScore: 300,
    bestHits: 0,
    maxMultiplier: 5,
  };
  const result = { misses: 0 };
  const input = ['klasik', 'skin-tidak-valid'];
  const first = evaluateUnlocks(progress, input, result);
  assert.deepEqual(input, ['klasik', 'skin-tidak-valid']);
  assert.deepEqual(first.newlyUnlocked, ['panda', 'ninja', 'robot', 'petualang']);

  const second = evaluateUnlocks(progress, first.unlocked, result);
  assert.deepEqual(second.newlyUnlocked, []);
  assert.deepEqual(second.unlocked, first.unlocked);
  assert.notEqual(second.unlocked, first.unlocked);
  assert.deepEqual(progress.cleanDifficulties, []);
});

test('challengeProgressText merangkum progres untuk UI', () => {
  const progress = {
    goldHits: 12,
    cleanDifficulties: ['santai', 'standar'],
    bestScore: 450,
    bestHits: 0,
    maxMultiplier: 1,
  };
  assert.equal(challengeProgressText('gold10', progress), '10/10');
  assert.equal(challengeProgressText('score300', progress), '300/300');
  assert.equal(challengeProgressText('allClean', progress), '2/3');
  assert.equal(challengeProgressText('noMiss', progress), '');
  assert.equal(challengeProgressText('combo5', progress), '');
  assert.equal(challengeProgressText('tidak-ada', progress), '');
});

test('validasi skin memakai daftar SKINS', () => {
  assert.equal(isValidSkin(DEFAULT_SKIN), true);
  assert.equal(isValidSkin('panda'), true);
  assert.equal(isValidSkin('naga'), false);
  assert.equal(isValidSkin(undefined), false);
  assert.equal(getSkin('ninja'), 'ninja');
  assert.equal(getSkin('naga'), DEFAULT_SKIN);
  assert.equal(SKINS.some((skin) => skin.key === DEFAULT_SKIN), true);
  assert.deepEqual(Object.keys(CHALLENGES).sort(), [
    'allClean', 'combo5', 'gold10', 'noMiss', 'score300',
  ]);
});
