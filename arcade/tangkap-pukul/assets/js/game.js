/* reference build: MEeL-C₄H₉NO₂ [a30960feb26f0a39] */
import {
  CONFIG,
  DEFAULT_DIFFICULTY,
  DEFAULT_DURATION,
  DEFAULT_SKIN,
  getPreset,
  getGoldSchedule,
  isValidDifficulty,
  isValidDuration,
} from './config.js';
import {
  getProgress,
  getSpawnInterval,
  getUpTime,
  getMaxConcurrent,
} from './difficulty.js';
import {
  getMultiplier,
  pointsFor,
  clampScore,
  getAccuracy,
  precisionBonus,
} from './scoring.js';
import {
  pickHole,
  pickCornerHole,
  pickType,
  makeMole,
  getSpawnCount,
} from './spawner.js';
import {
  getSkin as normalizeSkin,
  isValidSkin,
  updateProgress,
  evaluateUnlocks,
} from './skins.js';
import * as storage from './storage.js';
import {
  play as playSound,
  setMuted as setAudioMuted,
  isMuted as audioIsMuted,
} from './audio.js';

const emptyStats = () => ({
  hits: 0,
  misses: 0,
  bombsHit: 0,
  hittable: 0,
  goldHits: 0,
});

export class Game {
  constructor(ui) {
    this.ui = ui;

    const savedDifficulty = storage.getDifficulty();
    const savedDuration = Number(storage.getDuration());
    this.difficulty = isValidDifficulty(savedDifficulty)
      ? savedDifficulty
      : DEFAULT_DIFFICULTY;
    this.durationSeconds = isValidDuration(savedDuration)
      ? savedDuration
      : DEFAULT_DURATION;
    this.durationMs = this.durationSeconds * 1000;

    this.skin = normalizeSkin(storage.getSkin());
    const savedUnlocked = storage.getUnlockedSkins();
    this.unlockedSkins = Array.isArray(savedUnlocked)
      ? [...new Set([DEFAULT_SKIN, ...savedUnlocked.filter(isValidSkin)])]
      : [DEFAULT_SKIN];
    if (!this.unlockedSkins.includes(this.skin)) this.skin = DEFAULT_SKIN;
    this.progress = storage.getProgress();

    this.status = 'idle';
    this.holes = Array(CONFIG.totalHoles).fill(null);
    this.lastHole = -1;
    this.score = 0;
    this.streak = 0;
    this.multiplier = 1;
    this.maxMultiplier = 1;
    this.level = 1;
    this.elapsedMs = 0;
    this.remainingMs = this.durationMs;
    this.lastFrameAt = 0;
    this.nextSpawnAt = 0;
    this.goldSchedule = [];
    this.nextGold = 0;
    this.stats = emptyStats();
    this.rafId = null;
    this.best = storage.getBest(this.difficulty, this.durationSeconds);

    this.frame = this.frame.bind(this);
  }

  get preset() {
    return getPreset(this.difficulty);
  }

  get activeCount() {
    return this.holes.reduce((n, mole) => n + (mole ? 1 : 0), 0);
  }

  syncSettings() {
    storage.setDifficulty(this.difficulty);
    storage.setDuration(this.durationSeconds);
    this.best = storage.getBest(this.difficulty, this.durationSeconds);
    this.ui.setSelection({
      difficulty: this.difficulty,
      duration: this.durationSeconds,
    });
    this.ui.setBest(this.best);
    this.ui.renderSkins({
      selected: this.skin,
      unlocked: this.unlockedSkins,
      progress: this.progress,
    });
    this.ui.setSkin(this.skin);
  }

  setDifficulty(key) {
    if (!isValidDifficulty(key) || this.difficulty === key) return;
    this.difficulty = key;
    this.syncSettings();
  }

  setDuration(seconds) {
    const value = Number(seconds);
    if (!isValidDuration(value) || this.durationSeconds === value) return;
    this.durationSeconds = value;
    this.durationMs = value * 1000;
    this.syncSettings();
  }

  setSkin(key) {
    if (!isValidSkin(key) || !this.unlockedSkins.includes(key)) return false;
    if (this.skin === key) return true;
    this.skin = key;
    storage.setSkin(key);
    this.ui.renderSkins({
      selected: this.skin,
      unlocked: this.unlockedSkins,
      progress: this.progress,
    });
    this.ui.setSkin(key);
    return true;
  }

  goToStart() {
    this.stopLoop();
    this.status = 'idle';
    this.clearBoard();
    this.ui.showPauseOverlay(false);
    this.ui.showScreen('start');
    this.syncSettings();
  }

  start() {
    this.stopLoop();
    this.status = 'playing';
    this.clearBoard();
    this.lastHole = -1;
    this.score = 0;
    this.streak = 0;
    this.multiplier = 1;
    this.maxMultiplier = 1;
    this.level = 1;
    this.elapsedMs = 0;
    this.remainingMs = this.durationMs;
    this.stats = emptyStats();
    this.goldSchedule = getGoldSchedule(this.durationSeconds);
    this.nextGold = 0;

    const now = performance.now();
    this.lastFrameAt = now;
    this.nextSpawnAt = now + 300;

    this.best = storage.getBest(this.difficulty, this.durationSeconds);
    this.ui.setBest(this.best);
    this.ui.showScreen('play');
    this.ui.showPauseOverlay(false);
    this.ui.setBoardEnabled(true);
    this.ui.renderHud(this);

    this.rafId = requestAnimationFrame(this.frame);
  }

  stopLoop() {
    if (this.rafId !== null) {
      cancelAnimationFrame(this.rafId);
      this.rafId = null;
    }
  }

  clearBoard() {
    this.holes = Array(CONFIG.totalHoles).fill(null);
    for (let i = 0; i < CONFIG.totalHoles; i += 1) this.ui.clearHole(i);
    this.ui.clearPopups();
  }

  frame(now) {
    const delta = Math.min(Math.max(now - this.lastFrameAt, 0), 100);
    this.lastFrameAt = now;

    if (this.status === 'playing') {
      this.elapsedMs += delta;
      this.remainingMs = Math.max(0, this.durationMs - this.elapsedMs);
      const progress = getProgress(this.elapsedMs, this.durationMs);
      this.level = 1 + Math.floor(progress * 9);

      this.updateMoles(delta);

      if (now >= this.nextSpawnAt) {
        this.spawn();
        this.nextSpawnAt = now + getSpawnInterval(progress, this.preset);
      }

      this.ui.renderHud(this);

      if (this.remainingMs <= 0) {
        this.end();
        return;
      }
    }

    this.rafId = requestAnimationFrame(this.frame);
  }

  updateMoles(delta) {
    for (let i = 0; i < this.holes.length; i += 1) {
      const mole = this.holes[i];
      if (!mole) continue;

      if (mole.state === 'up') {
        mole.remainingUp -= delta;
        if (mole.remainingUp <= 0) this.retract(i);
      } else if (mole.state === 'hit') {
        mole.hitRemaining -= delta;
        if (mole.hitRemaining <= 0) this.retract(i);
      }
    }
  }

  retract(index) {
    this.holes[index] = null;
    this.ui.clearHole(index);
  }

  spawn() {
    const progress = getProgress(this.elapsedMs, this.durationMs);
    const maxConcurrent = getMaxConcurrent(progress);
    const wanted = getSpawnCount(progress, this.preset, maxConcurrent);
    const count = Math.min(wanted, maxConcurrent - this.activeCount);

    for (let n = 0; n < count; n += 1) this.spawnOne(progress, maxConcurrent);
  }

  spawnOne(progress, maxConcurrent) {
    if (this.activeCount >= maxConcurrent) return;

    const goldDue =
      this.nextGold < this.goldSchedule.length &&
      this.elapsedMs >= this.goldSchedule[this.nextGold];
    const type = pickType(this.elapsedMs, this.preset, goldDue);

    const index =
      type === 'emas' ? pickCornerHole(this.holes) : pickHole(this.holes, this.lastHole);
    if (index === -1) return;
    if (type === 'emas') this.nextGold += 1;

    const jitter = 0.85 + Math.random() * 0.3;
    const upMs = Math.max(350, Math.round(getUpTime(progress, this.preset) * jitter));
    this.holes[index] = makeMole(type, upMs);
    if (type !== 'bom') this.stats.hittable += 1;
    this.lastHole = index;
    this.ui.setHole(index, this.holes[index]);
  }

  whack(index) {
    if (this.status !== 'playing') return;
    if (!Number.isInteger(index) || index < 0 || index >= CONFIG.totalHoles) return;

    const mole = this.holes[index];
    if (!mole) {

      this.stats.misses += 1;
      this.streak = 0;
      this.multiplier = 1;
      this.ui.showPopup(index, 'MISS', 'miss');
      playSound('miss');
      this.ui.renderHud(this);
      return;
    }

    if (mole.state === 'hit' || mole.whacked) return;
    mole.whacked = true;
    mole.state = 'hit';
    mole.hitRemaining = CONFIG.hitCooldownMs;
    this.ui.setHole(index, mole);

    if (mole.type === 'bom') {
      this.score = clampScore(this.score + pointsFor('bom', 1));
      this.stats.bombsHit += 1;
      this.streak = 0;
      this.multiplier = 1;
      this.ui.showPopup(index, '−20', 'bomb');
      playSound('bomb');
    } else {
      const previousMultiplier = this.multiplier;
      this.streak += 1;
      this.multiplier = getMultiplier(this.streak);
      this.maxMultiplier = Math.max(this.maxMultiplier, this.multiplier);
      if (mole.type === 'emas') this.stats.goldHits += 1;
      const points = pointsFor(mole.type, this.multiplier);
      this.score += points;
      this.stats.hits += 1;
      this.ui.showPopup(index, `+${points}`, mole.type === 'emas' ? 'gold' : 'score');
      playSound(mole.type === 'emas' ? 'gold' : 'hit');
      if (this.multiplier > previousMultiplier) playSound('combo');
    }

    this.ui.renderHud(this);
  }

  togglePause() {
    if (this.status === 'playing') {
      this.status = 'paused';
      this.ui.showPauseOverlay(true);
      this.ui.setBoardEnabled(false);
    } else if (this.status === 'paused') {
      this.status = 'playing';
      this.ui.showPauseOverlay(false);
      this.ui.setBoardEnabled(true);
    }
  }

  toggleMute() {
    const next = !audioIsMuted();
    setAudioMuted(next);
    storage.setMuted(next);
    this.ui.setMuted(next);
  }

  action(name) {
    if (name === 'pause') this.togglePause();
    else if (name === 'restart') this.start();
    else if (name === 'mute') this.toggleMute();
  }

  end() {
    this.stopLoop();
    this.status = 'gameover';
    this.clearBoard();

    const bonus = precisionBonus(this.stats);
    const finalScore = this.score + bonus;
    const isNewBest = storage.setBest(this.difficulty, this.durationSeconds, finalScore);
    this.best = storage.getBest(this.difficulty, this.durationSeconds);
    this.ui.setBest(this.best);

    const result = {
      score: finalScore,
      best: this.best,
      isNewBest,
      hits: this.stats.hits,
      misses: this.stats.misses,
      bombsHit: this.stats.bombsHit,
      hittable: this.stats.hittable,
      accuracy: getAccuracy(this.stats),
      bonus,
      difficulty: this.difficulty,
      difficultyLabel: this.preset.label,
      durationSeconds: this.durationSeconds,
      goldHits: this.stats.goldHits,
      maxMultiplier: this.maxMultiplier,
    };

    this.progress = updateProgress(this.progress, result);
    const { unlocked, newlyUnlocked } = evaluateUnlocks(
      this.progress,
      this.unlockedSkins,
      result,
    );
    this.unlockedSkins = unlocked;
    storage.setProgress(this.progress);
    storage.setUnlockedSkins(unlocked);
    result.newlyUnlocked = newlyUnlocked;

    playSound('end');
    this.ui.showGameOver(result);
    this.ui.showScreen('gameover');
  }
}
