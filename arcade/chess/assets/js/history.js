/* reference build: MEeL-C₂H₅NO₂ [75d41797a3f9e2da] */
import {
  MAX_GAMES,
  clearGames,
  countGames,
  deleteGame,
  deleteGames,
  getReview,
  historyStatus,
  isPersistentStorageAvailable,
  listGames,
} from "./chess-db.js?v=20261223-1";
import { closeLens, openStoredGame } from "./lens.js?v=20261223-1";
import {
  estimateStorage,
  formatBytes,
  getEngineCacheStatus,
  removeEngine,
  saveEngine,
} from "./engine-cache.js?v=20261223-1";

const DIFFICULTY = {
  easy: "Mudah",
  medium: "Sedang",
  hard: "Sulit",
  expert: "Ahli",
  extreme: "Berbahaya",
};
const AI_MODELS = {
  meel: "MEeL",
  "stockfish-lite": "Stockfish Lite",
  stockfish: "Stockfish",
};

let selected = new Set();
let entries = [];
let cacheBusy = false;

function $(id) {
  return document.getElementById(id);
}

function confirmDialog(options) {
  if (typeof window.meelConfirm === "function") return window.meelConfirm(options);
  return Promise.resolve(window.confirm(options.text || options.title || "Lanjutkan?"));
}

function alertDialog(options) {
  if (typeof window.meelAlert === "function") {
    window.meelAlert({ icon: "warning", ...options });
  }
}

function formatDate(timestamp) {
  if (!timestamp) return "—";
  try {
    return new Intl.DateTimeFormat("id-ID", {
      dateStyle: "medium",
      timeStyle: "short",
    }).format(new Date(timestamp));
  } catch {
    return new Date(timestamp).toLocaleString();
  }
}

function modeLabel(game) {
  if (game.mode === "ai") {
    const modelKey = game.aiModelUsed || game.aiModel;
    const model = modelKey ? AI_MODELS[modelKey] || modelKey : "";
    const level = DIFFICULTY[game.difficulty] || game.difficulty || "AI";
    return `Lawan Komputer · ${model ? `${model} · ` : ""}${level}`;
  }
  return "Lawan Teman";
}

function resultLabel(result) {
  if (!result) return "Selesai";
  const winner = result.winner === "w" ? "Putih" : result.winner === "b" ? "Hitam" : null;
  if (result.status === "checkmate") return `${winner || "Pemenang"} menang (Skakmat)`;
  if (result.status === "resign") return `${winner || "Pemenang"} menang (Menyerah)`;
  if (result.status === "disconnect") return `${winner || "Pemenang"} menang (Terputus)`;
  if (result.status === "draw") return "Remis";
  if (result.status === "stalemate") return "Remis (buntu)";
  if (result.reason === "stalemate") return "Remis (buntu)";
  if (result.winner) return `${winner} menang`;
  return "Selesai";
}

function reviewMeta(review) {
  if (!review) return { label: "Belum diulas", openLabel: "Analisis" };
  if (review.status === "complete") return { label: "Ulasan selesai", openLabel: "Lihat Ulasan" };
  if (review.status === "partial" || review.status === "stopped") {
    return { label: "Ulasan sebagian", openLabel: "Lanjutkan" };
  }
  return { label: "Ulasan tersimpan", openLabel: "Lihat Ulasan" };
}

function accuracyLabel(review) {
  const accuracy = review?.summary?.accuracy;
  if (!accuracy) return "";
  const parts = [];
  if (Number.isFinite(accuracy.w)) parts.push(`Putih ${accuracy.w.toFixed(1)}%`);
  if (Number.isFinite(accuracy.b)) parts.push(`Hitam ${accuracy.b.toFixed(1)}%`);
  return parts.join(" · ");
}

function updateBulkState() {
  const selectAll = $("history-select-all");
  const deleteBtn = $("btn-history-delete-selected");
  const count = entries.length;
  const selectedCount = selected.size;
  if (selectAll) {
    selectAll.disabled = count === 0;
    selectAll.checked = count > 0 && selectedCount === count;
    selectAll.indeterminate = selectedCount > 0 && selectedCount < count;
  }
  if (deleteBtn) {
    deleteBtn.disabled = selectedCount === 0;
    deleteBtn.textContent = selectedCount
      ? `Hapus terpilih (${selectedCount})`
      : "Hapus terpilih";
  }
}

function updateWarning(count) {
  const warning = $("history-warning");
  if (!warning) return;
  const status = historyStatus(count);
  let text = "";
  if (status.full) {
    text = "Riwayat penuh (50/50). Hapus minimal satu game untuk menyimpan permainan baru.";
  } else if (status.critical) {
    text = "Riwayat hampir penuh (45/50). Pertimbangkan menghapus game lama.";
  } else if (status.nearLimit) {
    text = "Riwayat mulai penuh (40/50). Maksimal 50 game tersimpan.";
  }
  if (!isPersistentStorageAvailable()) {
    text = text
      ? `${text} Penyimpanan browser tidak tersedia; riwayat hanya sementara.`
      : "Penyimpanan browser tidak tersedia; riwayat hanya sementara.";
  }
  warning.textContent = text;
  warning.classList.toggle("hidden", !text);
  warning.classList.toggle("is-critical", status.critical || !isPersistentStorageAvailable());
}

function renderList() {
  const list = $("history-list");
  const empty = $("history-empty");
  if (!list) return;
  list.innerHTML = "";
  if (!entries.length) {
    if (empty) empty.classList.remove("hidden");
    updateBulkState();
    return;
  }
  if (empty) empty.classList.add("hidden");
  for (const { game, review } of entries) {
    const item = document.createElement("article");
    item.className = "history-item";
    item.dataset.id = game.id;

    const check = document.createElement("input");
    check.type = "checkbox";
    check.className = "history-item__check";
    check.checked = selected.has(game.id);
    check.setAttribute("aria-label", `Pilih game ${formatDate(game.finishedAt)}`);
    check.addEventListener("change", () => {
      if (check.checked) selected.add(game.id);
      else selected.delete(game.id);
      updateBulkState();
    });
    item.appendChild(check);

    const body = document.createElement("div");
    body.className = "history-item__body";
    const title = document.createElement("h3");
    title.className = "history-item__title";
    title.textContent = `${modeLabel(game)} · ${formatDate(game.finishedAt)}`;
    const meta = document.createElement("p");
    meta.className = "history-item__meta";
    const moveCount = Array.isArray(game.moves) ? game.moves.length : 0;
    const acc = accuracyLabel(review);
    meta.textContent = [
      resultLabel(game.result),
      `${moveCount} langkah`,
      reviewMeta(review).label,
      acc,
    ]
      .filter(Boolean)
      .join(" · ");
    body.appendChild(title);
    body.appendChild(meta);
    item.appendChild(body);

    const actions = document.createElement("div");
    actions.className = "history-item__actions";
    const openBtn = document.createElement("button");
    openBtn.type = "button";
    openBtn.className = "chess-btn chess-btn--primary chess-btn--sm";
    openBtn.textContent = reviewMeta(review).openLabel;
    openBtn.addEventListener("click", () => openEntry(game, review));
    const deleteBtn = document.createElement("button");
    deleteBtn.type = "button";
    deleteBtn.className = "chess-btn chess-btn--ghost chess-btn--sm";
    deleteBtn.textContent = "Hapus";
    deleteBtn.setAttribute("aria-label", `Hapus game ${formatDate(game.finishedAt)}`);
    deleteBtn.addEventListener("click", () => handleDeleteOne(game));
    actions.appendChild(openBtn);
    actions.appendChild(deleteBtn);
    item.appendChild(actions);
    list.appendChild(item);
  }
  updateBulkState();
}

function openEntry(game, review) {
  closeHistoryView();
  openStoredGame(game, review, { fromHistory: true });
}

async function refreshHistoryBadge() {
  const badge = $("history-count-badge");
  if (!badge) return;
  try {
    const count = await countGames();
    badge.textContent = `${count}/${MAX_GAMES}`;
    badge.classList.toggle("hidden", count === 0);
    badge.classList.toggle("is-warning", count >= 40 && count < MAX_GAMES);
    badge.classList.toggle("is-full", count >= MAX_GAMES);
    const btn = $("btn-history");
    if (btn) btn.title = `Riwayat & penyimpanan (${count}/${MAX_GAMES})`;
  } catch {
    badge.classList.add("hidden");
  }
}

async function refreshHistory() {
  const games = await listGames();
  const loaded = await Promise.all(
    games.map(async (game) => ({ game, review: await getReview(game.id) })),
  );
  entries = loaded;
  selected = new Set([...selected].filter((id) => games.some((g) => g.id === id)));
  const countEl = $("history-count");
  if (countEl) countEl.textContent = String(games.length);
  updateWarning(games.length);
  renderList();
  await refreshHistoryBadge();
}

const CACHE_CONTROLS = {
  stockfish: {
    toggle: "engine-cache-toggle",
    status: "engine-cache-status",
    save: "btn-engine-cache-save",
    remove: "btn-engine-cache-remove",
  },
  "stockfish-full": {
    toggle: "engine-cache-full-toggle",
    status: "engine-cache-full-status",
    save: "btn-engine-cache-full-save",
    remove: "btn-engine-cache-full-remove",
  },
};

async function refreshCacheControl(engineId) {
  const ids = CACHE_CONTROLS[engineId];
  if (!ids) return;
  const toggle = $(ids.toggle);
  const statusEl = $(ids.status);
  const saveBtn = $(ids.save);
  const removeBtn = $(ids.remove);
  const status = await getEngineCacheStatus(engineId);
  if (toggle) {
    toggle.checked = status.cached;
    toggle.disabled = !status.supported || cacheBusy;
  }
  if (saveBtn) saveBtn.disabled = !status.supported || cacheBusy || status.cached;
  if (removeBtn) removeBtn.disabled = !status.supported || cacheBusy || !status.cached;
  if (statusEl) {
    if (!status.supported) {
      statusEl.textContent = "Cache Storage tidak didukung browser ini.";
    } else if (status.cached) {
      statusEl.textContent = `Tersimpan di perangkat · ${formatBytes(status.totalBytes)}${
        status.savedAt ? ` · ${formatDate(status.savedAt)}` : ""
      }`;
    } else {
      statusEl.textContent = `Belum disimpan · sekitar ${formatBytes(status.totalBytes)}`;
    }
  }
}

async function refreshStorage() {
  await Promise.all(
    Object.keys(CACHE_CONTROLS).map((engineId) => refreshCacheControl(engineId)),
  );
  const usageEl = $("storage-usage");
  if (usageEl) {
    const estimate = await estimateStorage();
    if (estimate?.usage != null && estimate?.quota != null) {
      usageEl.textContent = `Perkiraan pemakaian browser: ${formatBytes(estimate.usage)} dari ${formatBytes(estimate.quota)}.`;
    } else {
      usageEl.textContent = "Browser tidak menyediakan informasi kuota penyimpanan.";
    }
  }
}

async function setEngineCache(enabled, engineId = "stockfish") {
  if (cacheBusy) return;
  cacheBusy = true;
  const ids = CACHE_CONTROLS[engineId];
  const toggle = ids ? $(ids.toggle) : null;
  const saveBtn = ids ? $(ids.save) : null;
  const removeBtn = ids ? $(ids.remove) : null;
  if (toggle) toggle.disabled = true;
  if (saveBtn) saveBtn.disabled = true;
  if (removeBtn) removeBtn.disabled = true;
  const statusEl = ids ? $(ids.status) : null;
  if (statusEl) statusEl.textContent = enabled ? "Menyimpan model..." : "Menghapus cache...";
  try {
    if (enabled) {
      const result = await saveEngine(engineId);
      if (!result.ok) {
        alertDialog({
          title: "Gagal Menyimpan Model",
          text: result.error || "Model tidak dapat disimpan.",
        });
      }
    } else {
      await removeEngine(engineId);
    }
  } catch (error) {
    alertDialog({
      title: "Gagal",
      text: error?.message || "Penyimpanan model gagal diperbarui.",
    });
  } finally {
    cacheBusy = false;
    await refreshStorage();
  }
}

async function handleDeleteOne(game) {
  const confirmed = await confirmDialog({
    title: "Hapus Game?",
    text: "Game ini beserta ulasannya akan dihapus dari riwayat lokal.",
    confirmButtonText: "HAPUS",
    cancelButtonText: "BATAL",
  });
  if (!confirmed) return;
  await deleteGame(game.id);
  selected.delete(game.id);
  await refreshHistory();
}

async function handleDeleteSelected() {
  const ids = [...selected];
  if (!ids.length) return;
  const confirmed = await confirmDialog({
    title: "Hapus Game Terpilih?",
    text: `${ids.length} game beserta ulasannya akan dihapus dari riwayat lokal.`,
    confirmButtonText: "HAPUS",
    cancelButtonText: "BATAL",
  });
  if (!confirmed) return;
  await deleteGames(ids);
  selected.clear();
  await refreshHistory();
}

async function handleClearAll() {
  const confirmed = await confirmDialog({
    title: "Hapus Semua Riwayat?",
    text: "Semua riwayat pertandingan dan ulasan lokal akan dihapus. Tindakan ini tidak dapat dibatalkan.",
    confirmButtonText: "HAPUS SEMUA",
    cancelButtonText: "BATAL",
  });
  if (!confirmed) return;
  await clearGames();
  selected.clear();
  await refreshHistory();
}

function openHistoryView() {
  const lens = $("lens-view");
  if (lens && !lens.classList.contains("hidden")) {
    closeLens({ returnToHistory: false });
  }
  const view = $("history-view");
  if (view) view.classList.remove("hidden");
  void refreshHistory();
  void refreshStorage();
}

function closeHistoryView() {
  const view = $("history-view");
  if (view) view.classList.add("hidden");
}

function initHistory() {
  const back = $("btn-history-back");
  if (back) back.addEventListener("click", closeHistoryView);
  const selectAll = $("history-select-all");
  if (selectAll) {
    selectAll.addEventListener("change", () => {
      if (selectAll.checked) selected = new Set(entries.map(({ game }) => game.id));
      else selected.clear();
      renderList();
    });
  }
  const deleteSelected = $("btn-history-delete-selected");
  if (deleteSelected) deleteSelected.addEventListener("click", handleDeleteSelected);
  const clearBtn = $("btn-history-clear");
  if (clearBtn) clearBtn.addEventListener("click", handleClearAll);
  const cacheToggle = $("engine-cache-toggle");
  if (cacheToggle) {
    cacheToggle.addEventListener("change", () => {
      void setEngineCache(cacheToggle.checked);
    });
  }
  const cacheSave = $("btn-engine-cache-save");
  if (cacheSave) cacheSave.addEventListener("click", () => void setEngineCache(true));
  const cacheRemove = $("btn-engine-cache-remove");
  if (cacheRemove) cacheRemove.addEventListener("click", () => void setEngineCache(false));
  const fullToggle = $("engine-cache-full-toggle");
  if (fullToggle) {
    fullToggle.addEventListener("change", () => {
      void setEngineCache(fullToggle.checked, "stockfish-full");
    });
  }
  const fullSave = $("btn-engine-cache-full-save");
  if (fullSave) {
    fullSave.addEventListener("click", () =>
      void setEngineCache(true, "stockfish-full"),
    );
  }
  const fullRemove = $("btn-engine-cache-full-remove");
  if (fullRemove) {
    fullRemove.addEventListener("click", () =>
      void setEngineCache(false, "stockfish-full"),
    );
  }
  document.addEventListener("meel-chess:show-history", openHistoryView);
  document.addEventListener("meel-chess:history-changed", () => {
    void refreshHistoryBadge();
    const view = $("history-view");
    if (view && !view.classList.contains("hidden")) void refreshHistory();
  });
  void refreshHistoryBadge();
}

export { closeHistoryView, initHistory, openHistoryView, refreshHistoryBadge };
