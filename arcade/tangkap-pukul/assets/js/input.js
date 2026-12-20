/* reference build: MEeL-C₄H₉NO₂ [3ccef2d8afe67b7c] */
const TOUCH_GUARD_MS = 500;

const KEY_TO_INDEX = {
  '7': 0, '8': 1, '9': 2,
  '4': 3, '5': 4, '6': 5,
  '1': 6, '2': 7, '3': 8,
};

const CODE_TO_INDEX = {
  Numpad7: 0, Numpad8: 1, Numpad9: 2,
  Numpad4: 3, Numpad5: 4, Numpad6: 5,
  Numpad1: 6, Numpad2: 7, Numpad3: 8,
};

function lookup(map, key) {
  return Object.prototype.hasOwnProperty.call(map, key) ? map[key] : undefined;
}

function holeIndex(target) {
  const hole = target && typeof target.closest === 'function'
    ? target.closest('.hole')
    : null;
  if (!hole || hole.dataset.index === undefined || hole.dataset.index === '') return -1;
  const index = Number(hole.dataset.index);
  return Number.isInteger(index) ? index : -1;
}

function isTyping(target) {
  if (!target) return false;
  return target.isContentEditable === true ||
    ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
}

export function bindInput({ board, onWhack, onAction } = {}) {
  let lastTouchAt = -Infinity;

  const whack = (index) => {
    if (index >= 0 && typeof onWhack === 'function') onWhack(index);
  };

  const action = (name) => {
    if (typeof onAction === 'function') onAction(name);
  };

  function handleClick(e) {

    if (Date.now() - lastTouchAt < TOUCH_GUARD_MS) return;
    whack(holeIndex(e.target));
  }

  function handleTouchStart(e) {
    e.preventDefault();
    lastTouchAt = Date.now();
    whack(holeIndex(e.target));
  }

  function handleKeyDown(e) {
    if (e.repeat || isTyping(e.target)) return;

    let index = lookup(KEY_TO_INDEX, e.key);
    if (index === undefined) index = lookup(CODE_TO_INDEX, e.code);
    if (index !== undefined) {
      e.preventDefault();
      whack(index);
      return;
    }

    const key = typeof e.key === 'string' ? e.key.toLowerCase() : '';
    if (key === 'p' || key === 'escape' || e.code === 'KeyP' || e.code === 'Escape') {
      e.preventDefault();
      action('pause');
    } else if (key === 'r' || e.code === 'KeyR') {
      e.preventDefault();
      action('restart');
    } else if (key === 'm' || e.code === 'KeyM') {
      e.preventDefault();
      action('mute');
    }
  }

  if (board) {
    board.addEventListener('click', handleClick);
    board.addEventListener('touchstart', handleTouchStart, { passive: false });
  }
  document.addEventListener('keydown', handleKeyDown);

  return function cleanup() {
    if (board) {
      board.removeEventListener('click', handleClick);
      board.removeEventListener('touchstart', handleTouchStart, { passive: false });
    }
    document.removeEventListener('keydown', handleKeyDown);
  };
}
