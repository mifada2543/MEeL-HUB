/* reference build: MEeL-C₄H₉NO₂ [aba4a9395aafabc7] */
import { SKINS, CHALLENGES } from './config.js';
import { challengeProgressText } from './skins.js';
import { getSkin, setSkin, getUnlockedSkins, getProgress } from './storage.js';
import { markupMole } from './ui.js';

const PREVIEW_TYPES = ['biasa', 'emas', 'bom'];
const PREVIEW_LABELS = { biasa: 'Biasa', emas: 'Emas', bom: 'Bom' };
const FADE_MS = 140;

const fadeTimers = new WeakMap();

let selected = getSkin();
const unlocked = getUnlockedSkins();
const progress = getProgress();

function prefersReducedMotion() {
  return typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function makeIcon(src, size) {
  const img = document.createElement('img');
  img.src = src;
  img.alt = '';
  img.width = size;
  img.height = size;
  return img;
}

function setPreview(card, type) {
  const stage = card && card.querySelector('.costume-card__stage');
  const mole = stage && stage.querySelector('.mole');
  if (!stage || !mole || !PREVIEW_TYPES.includes(type)) return;
  if (mole.dataset.type === type && !stage.classList.contains('is-fading')) return;

  const pending = fadeTimers.get(card);
  if (pending) window.clearTimeout(pending);

  const apply = () => {
    stage.classList.remove('is-fading');
    mole.dataset.type = type;
    card.querySelectorAll('[data-preview]').forEach((tab) => {
      const active = tab.dataset.preview === type;
      tab.classList.toggle('is-selected', active);
      tab.setAttribute('aria-pressed', String(active));
    });
    fadeTimers.delete(card);
  };

  if (prefersReducedMotion()) {
    apply();
    return;
  }

  stage.classList.add('is-fading');
  fadeTimers.set(card, window.setTimeout(apply, FADE_MS));
}

function cyclePreview(card) {
  if (!card) return;
  const mole = card.querySelector('.mole');
  const at = PREVIEW_TYPES.indexOf(mole ? mole.dataset.type : 'biasa');
  const next = PREVIEW_TYPES[(at + 1) % PREVIEW_TYPES.length];
  setPreview(card, next);
}

function buildCard(skin) {
  const isUnlocked = unlocked.includes(skin.key);
  const isSelected = skin.key === selected;

  const card = document.createElement('div');
  card.setAttribute('role', 'button');
  card.tabIndex = 0;
  card.className = 'costume-card';
  if (isSelected) card.classList.add('is-selected');
  if (!isUnlocked) card.classList.add('is-locked');
  card.dataset.skinOption = skin.key;
  card.dataset.skin = skin.key;
  card.setAttribute('aria-pressed', String(isSelected));
  card.setAttribute('aria-label', `${skin.label}${isUnlocked ? '' : ' (terkunci)'}`);

  const stage = document.createElement('span');
  stage.className = 'costume-card__stage';
  stage.innerHTML = markupMole('biasa');

  const hint = document.createElement('span');
  hint.className = 'costume-card__hint';
  hint.setAttribute('aria-hidden', 'true');
  hint.appendChild(makeIcon('assets/img/icons/ic-preview.svg', 14));
  hint.appendChild(document.createTextNode('Preview'));
  stage.appendChild(hint);
  card.appendChild(stage);

  const tabs = document.createElement('span');
  tabs.className = 'costume-card__tabs';
  tabs.setAttribute('role', 'group');
  tabs.setAttribute('aria-label', `Pratinjau ${skin.label}`);
  PREVIEW_TYPES.forEach((type) => {
    const tab = document.createElement('button');
    tab.type = 'button';
    tab.dataset.preview = type;
    tab.textContent = PREVIEW_LABELS[type];
    const active = type === 'biasa';
    tab.classList.toggle('is-selected', active);
    tab.setAttribute('aria-pressed', String(active));
    tab.setAttribute('aria-label', `Pratinjau ${PREVIEW_LABELS[type]} ${skin.label}`);
    tabs.appendChild(tab);
  });
  card.appendChild(tabs);

  const name = document.createElement('span');
  name.className = 'costume-card__name';
  name.textContent = skin.label;
  card.appendChild(name);

  const status = document.createElement('span');
  status.className = 'costume-card__status';
  status.appendChild(makeIcon(isUnlocked
    ? 'assets/img/icons/ic-check.svg'
    : 'assets/img/icons/ic-lock.svg', 14));
  const statusText = document.createElement('span');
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

  return card;
}

function selectSkin(key) {
  if (!unlocked.includes(key)) {
    const note = document.getElementById('costume-note');
    const skin = SKINS.find((item) => item.key === key);
    const challenge = skin && CHALLENGES[skin.challengeId];
    if (note) {
      note.textContent = challenge
        ? `Skin terkunci. Selesaikan: ${challenge.label}.`
        : 'Skin masih terkunci.';
    }
    return;
  }
  if (key === selected) return;
  selected = key;
  document.querySelectorAll('#costume-grid [data-skin-option]').forEach((card) => {
    const active = card.dataset.skinOption === key;
    card.classList.toggle('is-selected', active);
    card.setAttribute('aria-pressed', String(active));
  });
  const note = document.getElementById('costume-note');
  if (note) note.textContent = '';
}

function onGridClick(event) {
  const target = event.target;
  if (!target || typeof target.closest !== 'function') return;

  const tab = target.closest('[data-preview]');
  if (tab) {
    setPreview(tab.closest('.costume-card'), tab.dataset.preview);
    return;
  }

  const hint = target.closest('.costume-card__hint');
  if (hint) {
    cyclePreview(hint.closest('.costume-card'));
    return;
  }

  const card = target.closest('[data-skin-option]');
  if (card) selectSkin(card.dataset.skinOption);
}

function init() {
  const grid = document.getElementById('costume-grid');
  if (!grid) return;

  const fragment = document.createDocumentFragment();
  SKINS.forEach((skin) => {
    if (skin && skin.key) fragment.appendChild(buildCard(skin));
  });
  grid.replaceChildren(fragment);
  grid.addEventListener('click', onGridClick);
  grid.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    const card = event.target.closest?.('[data-skin-option]');
    if (card && event.target === card) {
      event.preventDefault();
      selectSkin(card.dataset.skinOption);
    }
  });

  const note = document.getElementById('costume-note');
  const btnSave = document.getElementById('btn-save');
  const btnBack = document.getElementById('btn-back');

  btnSave?.addEventListener('click', () => {
    if (!unlocked.includes(selected)) {
      if (note) note.textContent = 'Skin masih terkunci.';
      return;
    }
    setSkin(selected);
    if (note) note.textContent = 'Skin tersimpan.';
  });

  btnBack?.addEventListener('click', () => {
    window.location.href = 'index.html';
  });
}

init();
