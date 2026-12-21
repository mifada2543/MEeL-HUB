/* reference build: MEeL-C₄H₉NO₂ [0645128ff903ffee] */
import { SKINS, CHALLENGES } from './config.js';
import { challengeProgressText } from './skins.js';

const SCREEN_IDS = {
  start: 'screen-start',
  play: 'screen-play',
  gameover: 'screen-gameover',
};

const HOLE_COUNT = 9;
const POPUP_LIFETIME_MS = 800;
const MOLE_TYPES = ['biasa', 'emas', 'bom'];
const PREVIEW_LABELS = { biasa: 'Biasa', emas: 'Emas', bom: 'Bom' };
const POPUP_KINDS = ['score', 'gold', 'bomb', 'miss'];

const els = {};

let holes = [];

let popups = [];

let skinPreviews = [];

let selectedDurationMs = 30_000;

function byId(id) {
  return document.getElementById(id);
}

function setText(el, value) {
  if (el && el.textContent !== value) el.textContent = value;
}

function toNumber(value, fallback = 0) {
  const n = Number(value);
  return Number.isFinite(n) ? n : fallback;
}

function formatMultiplier(value) {
  const n = Math.round(toNumber(value, 1) * 10) / 10;
  return Number.isInteger(n) ? String(n) : n.toFixed(1);
}

export function markupMole(type = 'biasa') {

  const moleType = MOLE_TYPES.includes(type) ? type : 'biasa';
  return `
    <span class="hole__pit"></span>
    <span class="mole" data-type="${moleType}">
      <span class="mole__ear mole__ear--left"></span>
      <span class="mole__ear mole__ear--right"></span>
      <span class="mole__face">
        <span class="mole__eye mole__eye--left"></span>
        <span class="mole__eye mole__eye--right"></span>
        <span class="mole__snout"><span class="mole__nose"></span></span>
      </span>
      <span class="mole__star" aria-hidden="true">★</span>
      <span class="mole__fuse" aria-hidden="true">!</span>
      <span class="mole__badge" aria-hidden="true"></span>
    </span>
  `;
}

function init() {

  els.screenStart = byId(SCREEN_IDS.start);
  els.screenPlay = byId(SCREEN_IDS.play);
  els.screenGameover = byId(SCREEN_IDS.gameover);

  els.startBest = byId('start-best');
  els.hudScore = byId('hud-score');
  els.hudTime = byId('hud-time');
  els.hudCombo = byId('hud-combo');
  els.hudLevel = byId('hud-level');
  els.hudBest = byId('hud-best');
  els.hudProgress = byId('hud-progress');
  els.hudProgressFill = byId('hud-progress-fill');

  els.btnPause = byId('btn-pause');
  els.btnMute = byId('btn-mute');
  els.btnRestart = byId('btn-restart');
  els.board = byId('board');

  els.goScore = byId('go-score');
  els.goBest = byId('go-best');
  els.goBadge = byId('go-badge');
  els.goHits = byId('go-hits');
  els.goAccuracy = byId('go-accuracy');
  els.goMisses = byId('go-misses');
  els.goBombs = byId('go-bombs');
  els.goBonus = byId('go-bonus');
  els.btnAgain = byId('btn-again');
  els.btnSettings = byId('btn-settings');

  els.pauseOverlay = byId('pause-overlay');
  els.btnResume = byId('btn-resume');
  els.btnPauseRestart = byId('btn-pause-restart');
  els.btnQuit = byId('btn-quit');

  els.difficultyButtons = Array.from(document.querySelectorAll('[data-difficulty]'));
  els.durationButtons = Array.from(document.querySelectorAll('[data-duration]'));

  els.skinGrid = byId('skin-grid');
  els.skinUnlockNote = byId('skin-unlock-note');
  els.goDifficulty = byId('go-difficulty');
  els.goDuration = byId('go-duration');
  els.goUnlocks = byId('go-unlocks');
  els.goUnlockNames = byId('go-unlock-names');

  clearPopups();
  holes = [];

  if (els.board) {
    const fragment = document.createDocumentFragment();
    for (let i = 0; i < HOLE_COUNT; i += 1) {
      const hole = document.createElement('button');
      hole.type = 'button';
      hole.className = 'hole';
      hole.dataset.index = String(i);
      hole.setAttribute('aria-label', `Lubang ${i + 1}`);
      hole.innerHTML = markupMole();

      const mole = hole.querySelector('.mole');
      holes.push({
        el: hole,
        pit: hole.querySelector('.hole__pit'),
        mole,
        earLeft: hole.querySelector('.mole__ear--left'),
        earRight: hole.querySelector('.mole__ear--right'),
        face: hole.querySelector('.mole__face'),
        eyeLeft: hole.querySelector('.mole__eye--left'),
        eyeRight: hole.querySelector('.mole__eye--right'),
        snout: hole.querySelector('.mole__snout'),
        nose: hole.querySelector('.mole__nose'),
        star: hole.querySelector('.mole__star'),
        fuse: hole.querySelector('.mole__fuse'),
      });
      fragment.appendChild(hole);
    }
    els.board.appendChild(fragment);
  }

  return ui;
}

function showScreen(name) {
  Object.keys(SCREEN_IDS).forEach((key) => {
    const el = els[`screen${key.charAt(0).toUpperCase()}${key.slice(1)}`] || byId(SCREEN_IDS[key]);
    if (!el) return;
    const active = key === name;
    el.classList.toggle('is-active', active);
    el.classList.toggle('is-hidden', !active);
  });
}

function renderHud(game) {
  const data = game || {};
  setText(els.hudScore, String(Math.round(toNumber(data.score))));

  const seconds = Math.max(0, Math.ceil(toNumber(data.remainingMs) / 1000));
  setText(els.hudTime, String(seconds));

  const multiplier = toNumber(data.multiplier, 1);
  setText(els.hudCombo, `×${formatMultiplier(multiplier)}`);
  els.hudCombo?.classList.toggle('is-hot', multiplier > 1);

  setText(els.hudLevel, String(Math.max(1, Math.round(toNumber(data.level, 1)))));
  setText(els.hudBest, String(Math.round(toNumber(data.best))));

  const durationMs = toNumber(data.durationMs, 0) || selectedDurationMs;
  if (durationMs > 0 && els.hudProgressFill) {
    const ratio = Math.min(1, Math.max(0, toNumber(data.remainingMs) / durationMs));
    const width = `${(ratio * 100).toFixed(1)}%`;
    if (els.hudProgressFill.style.width !== width) els.hudProgressFill.style.width = width;
  }
  els.hudProgress?.classList.toggle('is-low', seconds <= 10);
}

function setHole(index, mole) {
  const ref = holes[index];
  if (!ref) return;

  const state = mole && mole.state;
  if (state === 'hidden' || state === 'gone' || state === 'fallen') {
    clearHole(index);
    return;
  }

  const type = MOLE_TYPES.includes(mole && mole.type) ? mole.type : 'biasa';
  const hitRemaining = toNumber(mole && mole.hitRemaining);
  const isHit = state === 'hit' || (mole && mole.whacked === true) || hitRemaining > 0;
  const isUp = isHit || state === 'up' || state === 'rising';

  ref.mole.dataset.type = type;
  ref.el.classList.toggle('is-up', isUp);
  ref.el.classList.toggle('is-hit', isHit);
}

function clearHole(index) {
  const ref = holes[index];
  if (!ref) return;
  ref.el.classList.remove('is-up', 'is-hit');
  ref.mole.dataset.type = 'biasa';
}

function showPopup(index, text, kind) {
  const ref = holes[index];
  if (!ref) return;

  const safeKind = POPUP_KINDS.includes(kind) ? kind : 'score';
  const popup = document.createElement('span');
  popup.className = `popup popup--${safeKind}`;
  popup.textContent = String(text == null ? '' : text);
  ref.el.appendChild(popup);

  const entry = { el: popup, timerId: 0 };
  entry.timerId = window.setTimeout(() => {
    popup.remove();
    const at = popups.indexOf(entry);
    if (at !== -1) popups.splice(at, 1);
  }, POPUP_LIFETIME_MS);
  popups.push(entry);
}

function clearPopups() {
  popups.forEach((entry) => {
    window.clearTimeout(entry.timerId);
    entry.el.remove();
  });
  popups = [];
}

function makeEl(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined && text !== null) node.textContent = String(text);
  return node;
}

function makeStatusIcon(src) {
  const img = document.createElement('img');
  img.src = src;
  img.alt = '';
  img.width = 14;
  img.height = 14;
  return img;
}

function buildPreview(type) {
  const preview = makeEl('span', 'preview');
  preview.innerHTML = markupMole(type);
  preview.appendChild(makeEl('span', 'preview__label', PREVIEW_LABELS[type]));
  return { el: preview, mole: preview.querySelector('.mole') };
}

function renderSkins(data) {

  const grid = byId('skin-grid');
  if (!grid) return;

  const state = data || {};
  const unlocked = Array.isArray(state.unlocked) ? state.unlocked : [];
  const progress = state.progress && typeof state.progress === 'object' ? state.progress : {};
  const skins = Array.isArray(SKINS) ? SKINS : [];
  const fragment = document.createDocumentFragment();
  const refs = [];

  skins.forEach((skin) => {
    if (!skin || !skin.key) return;
    const isUnlocked = unlocked.includes(skin.key);
    const isSelected = skin.key === state.selected;

    const card = makeEl('button', 'skin-card');
    card.type = 'button';
    card.dataset.skinOption = skin.key;
    card.dataset.skin = skin.key;
    card.setAttribute('aria-pressed', String(isSelected));
    card.setAttribute('aria-label', `${skin.label}${isUnlocked ? '' : ' (terkunci)'}`);
    if (isSelected) card.classList.add('is-selected');
    if (!isUnlocked) card.classList.add('is-locked');

    const previewsWrap = makeEl('span', 'skin-card__previews');
    const previews = MOLE_TYPES.map((type) => {
      const preview = buildPreview(type);
      previewsWrap.appendChild(preview.el);
      return preview;
    });
    card.appendChild(previewsWrap);
    card.appendChild(makeEl('span', 'skin-card__name', skin.label));

    const status = makeEl('span', 'skin-card__status');
    status.appendChild(makeStatusIcon(isUnlocked
      ? 'assets/img/icons/ic-check.svg'
      : 'assets/img/icons/ic-lock.svg'));
    const statusText = makeEl('span');
    if (isUnlocked) {
      statusText.textContent = 'Terbuka';
    } else {
      const challenge = CHALLENGES[skin.challengeId] || {};
      const progressText = skin.challengeId
        ? (challengeProgressText(skin.challengeId, progress) || '')
        : '';
      statusText.textContent = `${challenge.label || ''}${progressText ? ` • ${progressText}` : ''}`;
    }
    status.appendChild(statusText);
    card.appendChild(status);

    fragment.appendChild(card);
    refs.push({ key: skin.key, card, previews });
  });

  grid.replaceChildren(fragment);
  skinPreviews = refs;
  els.skinButtons = Array.from(grid.querySelectorAll('[data-skin-option]'));

  const lockedCount = skins.filter((skin) => skin && !unlocked.includes(skin.key)).length;
  setText(els.skinUnlockNote, lockedCount > 0
    ? `Selesaikan tantangan untuk membuka ${lockedCount} skin lainnya.`
    : 'Semua skin sudah terbuka.');
}

function setSkin(key) {
  const skinKey = key || (Array.isArray(SKINS) && SKINS[0] && SKINS[0].key) || 'klasik';
  const app = byId('app');
  if (app) app.dataset.skin = skinKey;
}

function showGameOver(result) {
  const data = result || {};
  setText(els.goScore, String(Math.round(toNumber(data.score))));
  setText(els.goBest, String(Math.round(toNumber(data.best))));
  setText(els.goBadge, data.isNewBest ? 'REKOR BARU!' : '');
  setText(els.goDifficulty, data.difficultyLabel || 'Standar');
  setText(els.goDuration, `${toNumber(data.durationSeconds, 30)} detik`);
  setText(els.goHits, String(Math.round(toNumber(data.hits))));
  setText(els.goMisses, String(Math.round(toNumber(data.misses))));
  setText(els.goBombs, String(Math.round(toNumber(
    data.bombsHit === undefined ? data.bombs : data.bombsHit,
  ))));
  setText(els.goBonus, String(Math.round(toNumber(data.bonus))));

  const raw = toNumber(data.accuracy);
  const percent = raw >= 0 && raw <= 1 ? raw * 100 : raw;
  setText(els.goAccuracy, `${Math.round(percent)}%`);

  const unlocked = Array.isArray(data.newlyUnlocked) ? data.newlyUnlocked : [];
  const labels = unlocked
    .map((key) => (SKINS.find((skin) => skin.key === key) || {}).label)
    .filter(Boolean)
    .join(', ');
  if (els.goUnlocks) els.goUnlocks.classList.toggle('is-hidden', labels === '');
  setText(els.goUnlockNames, labels);
}

function setSelection(selection) {
  const data = selection || {};
  (els.difficultyButtons || []).forEach((btn) => {
    const selected = btn.dataset.difficulty === String(data.difficulty);
    btn.classList.toggle('is-selected', selected);
    btn.setAttribute('aria-pressed', String(selected));
  });
  (els.durationButtons || []).forEach((btn) => {
    const selected = Number(btn.dataset.duration) === Number(data.duration);
    btn.classList.toggle('is-selected', selected);
    btn.setAttribute('aria-pressed', String(selected));
  });
  if (data.duration !== undefined && data.duration !== null) {
    selectedDurationMs = Math.max(0, toNumber(data.duration)) * 1000;
  }
}

function setBest(score) {
  const best = String(Math.round(toNumber(score)));
  setText(els.startBest, best);
  setText(els.hudBest, best);
}

function setMuted(muted) {
  const isMuted = Boolean(muted);
  setText(els.btnMute, isMuted ? 'Suara: OFF' : 'Suara: ON');
  els.btnMute?.classList.toggle('is-muted', isMuted);
  els.btnMute?.setAttribute('aria-pressed', String(isMuted));
}

function showPauseOverlay(show) {
  if (!els.pauseOverlay) return;
  els.pauseOverlay.classList.toggle('is-hidden', !show);
  els.pauseOverlay.setAttribute('aria-hidden', String(!show));
}

function setBoardEnabled(enabled) {
  const board = els.board || byId('board');
  if (!board) return;
  board.classList.toggle('is-disabled', !enabled);
  board.setAttribute('aria-disabled', String(!enabled));
}

export const ui = {
  get board() {
    return els.board || byId('board');
  },
  get skinPreviews() {
    return skinPreviews;
  },
  init,
  showScreen,
  renderHud,
  renderSkins,
  setSkin,
  setHole,
  clearHole,
  showPopup,
  clearPopups,
  showGameOver,
  setSelection,
  setBest,
  setMuted,
  showPauseOverlay,
  setBoardEnabled,
};
