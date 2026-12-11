(function () {
  "use strict";

  var KEY = window.MEEL_KEYS && window.MEEL_KEYS.VIDEO_NOW_PLAYING;
  if (!KEY) return;
  var EVENT = "meel:videomini:change";
  var state = null;
  var active = false;

  function normalize(value) {
    if (!value || !(Number(value.id) > 0)) return null;
    return {
      id: Number(value.id),
      title: String(value.title || ""),
      position: Number(value.position) || 0,
      updatedAt: Number(value.updatedAt) || 0,
    };
  }

  function read() {
    if (state) return state;
    try {
      state = normalize(JSON.parse(sessionStorage.getItem(KEY) || "null"));
    } catch (e) {
      state = null;
    }
    return state;
  }

  function persist(next) {
    try {
      if (next) sessionStorage.setItem(KEY, JSON.stringify(next));
      else sessionStorage.removeItem(KEY);
    } catch (e) {}
  }

  function syncCards(root) {
    var scope = root || document;
    var current = read();
    var mark = active && current;
    if (!scope || !scope.querySelectorAll) return;
    scope.querySelectorAll("[data-video-id]").forEach(function (card) {
      if (mark && String(card.dataset.videoId) === String(current.id)) {
        card.setAttribute("data-now-playing", "");
      } else {
        card.removeAttribute("data-now-playing");
      }
    });
  }

  function emit() {
    window.__meelVideoMiniActive = active;
    if (document.body) {
      if (active) document.body.dataset.videoMiniActive = "true";
      else delete document.body.dataset.videoMiniActive;
    }
    window.dispatchEvent(
      new CustomEvent(EVENT, {
        detail: {
          state: read() ? Object.assign({}, read()) : null,
          active: active,
        },
      }),
    );
  }

  function write(patch) {
    var next = normalize(Object.assign({}, read() || {}, patch || {}));
    if (!next) return clear();
    next.updatedAt = Date.now();
    state = next;
    persist(state);
    syncCards();
    emit();
    return state;
  }

  function savePosition(position) {
    var current = read();
    if (!current || !Number.isFinite(position)) return;
    current.position = position;
    state = current;
    persist(state);
  }

  function clear() {
    state = null;
    active = false;
    persist(null);
    syncCards();
    emit();
  }

  function setActive(value) {
    active = !!value;
    syncCards();
    emit();
  }

  window.meelVideoMiniState = {
    EVENT: EVENT,
    read: read,
    write: write,
    clear: clear,
    savePosition: savePosition,
    syncCards: syncCards,
    isActive: function () {
      return active;
    },
    setActive: setActive,
  };

  function boot() {
    read();
    // Halaman yang bukan konteks mini-player aktif tidak menyimpan
    // kondisi "sedang diputar"; hard-load beranda membersihkan state stale.
    if (document.getElementById("mini-player-shell")) {
      syncCards();
      emit();
      return;
    }
    clear();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
/* reference build: MEeL-C5H9NO2 [video-mini-state] */
