/* reference build: MEeL-C₄H₉NO₂ [1ddebf1ac8a5b528] */
export const CONFIG = {
  totalHoles: 9,
  hitCooldownMs: 250,
  minScore: 0,
  comboStepHits: 3,
  comboStepValue: 0.5,
  comboMax: 5,
  goldCornerIndexes: [0, 2, 6, 8],
};

export const DURATIONS = [30, 60];

export const MOLES = {
  biasa: { score: 10, label: 'Tikus biasa' },
  emas: { score: 30, label: 'Tikus emas' },
  bom: { score: -20, label: 'Bom' },
};

export const PRESETS = {
  santai: {
    key: 'santai',
    label: 'Santai',
    spawnStart: 1500,
    spawnEnd: 800,
    upStart: 1800,
    upEnd: 1000,
    bombChance: 0,
    bombFromMs: Infinity,
    burstChanceStart: 0.08,
    burstChanceEnd: 0.2,
  },
  standar: {
    key: 'standar',
    label: 'Standar',
    spawnStart: 1100,
    spawnEnd: 500,
    upStart: 1400,
    upEnd: 650,
    bombChance: 0.08,
    bombFromMs: 8000,
    burstChanceStart: 0.18,
    burstChanceEnd: 0.4,
  },
  tantangan: {
    key: 'tantangan',
    label: 'Tantangan',
    spawnStart: 850,
    spawnEnd: 380,
    upStart: 1100,
    upEnd: 550,
    bombChance: 0.12,
    bombFromMs: 5000,
    burstChanceStart: 0.3,
    burstChanceEnd: 0.55,
  },
};

export const DEFAULT_DIFFICULTY = 'standar';
export const DEFAULT_DURATION = 30;

export function getPreset(key) {
  return PRESETS[key] || PRESETS[DEFAULT_DIFFICULTY];
}

export function isValidDifficulty(key) {
  return Object.prototype.hasOwnProperty.call(PRESETS, key);
}

export function isValidDuration(seconds) {
  return DURATIONS.includes(Number(seconds));
}

export function getGoldSchedule(durationSeconds) {
  return durationSeconds === 60
    ? [30000, 33600, 37200, 40800, 44400, 48000]
    : [15000, 19500, 24000];
}

export const DEFAULT_SKIN = 'klasik';

export const SKINS = [
  { key: 'klasik', label: 'Klasik', challengeId: null },
  { key: 'panda', label: 'Panda', challengeId: 'gold10' },
  { key: 'ninja', label: 'Ninja', challengeId: 'noMiss' },
  { key: 'robot', label: 'Robot', challengeId: 'score300' },
  { key: 'jas', label: 'Jas & Dasi', challengeId: 'allClean' },
  { key: 'petualang', label: 'Petualang', challengeId: 'combo5' },
];

export const CHALLENGES = {
  gold10: { id: 'gold10', label: 'Tangkap 10 tikus emas', hint: 'Akumulatif', target: 10 },
  noMiss: { id: 'noMiss', label: 'Selesaikan ronde tanpa klik meleset', hint: '1 ronde' },
  score300: { id: 'score300', label: 'Capai skor 300 dalam satu ronde', hint: '1 ronde', target: 300 },
  allClean: { id: 'allClean', label: 'Main bersih di Santai, Standar, dan Tantangan', hint: '3 mode', target: 3 },
  combo5: { id: 'combo5', label: 'Raih pengali ×5 dalam satu ronde', hint: '1 ronde' },
};
