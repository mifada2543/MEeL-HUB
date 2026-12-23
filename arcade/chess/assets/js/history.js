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
} from "./chess-db.js?v=20261223-3";
import { closeLens, openStoredGame } from "./lens.js?v=20261223-3";
import {
  estimateStorage,
  formatBytes,
  getEngineCacheStatus,
  removeEngine,
  saveEngine,
} from "./engine-cache.js?v=20261223-3";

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
const CACHE_CONTROLS = {
  stockfish: {
    status: "engine-cache-status",
    save: "btn-engine-cache-save",
    remove: "btn-engine-cache-remove",
    cancel: "btn-engine-cache-cancel",
    progress: "engine-cache-progress",
    progressFill: "engine-cache-progress-fill",
    card: "stockfish",
  },
  "stockfish-full": {
    status: "engine-cache-full-status",
    save: "btn-engine-cache-full-save",
    remove: "btn-engine-cache-full-remove",
    cancel: "btn-engine-cache-full-cancel",
    progress: "engine-cache-full-progress",
    progressFill: "engine-cache-full-progress-fill",
    card: "stockfish-full",
  },
};

let selected = new Set();
let entries = [];
let filterMode = "all";
let filterReview = "all";
let sortOrder = "newest";
const busyEngines = new Set();
const cacheControllers = new Map();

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

function resultTone(result) {
  if (!result) return "done";
  if (
    result.status === "draw" ||
    result.status === "stalemate" ||
    result.reason === "stalemate"
  ) {
    return "draw";
  }
  if (result.winner) return "win";
  return "done";
}

function reviewStatus(review) {
  if (!review) return "pending";
  if (review.status === "complete") return "complete";
  if (review.status === "partial" || review.status === "stopped") return "partial";
  return "pending";
}

function reviewMeta(review) {
  const status = reviewStatus(review);
  if (status === "complete") return { label: "Ulasan selesai", openLabel: "Lihat Ulasan" };
  if (status === "partial") return { label: "Ulasan sebagian", openLabel: "Lanjutkan" };
  return { label: "Belum diulas", openLabel: "Analisis" };
}

function accuracyParts(review) {
  const accuracy = review?.summary?.accuracy;
  if (!accuracy) return [];
  const parts = [];
  if (Number.isFinite(accuracy.w)) parts.push({ key: "w", label: "Putih", value: accuracy.w });
  if (Number.isFinite(accuracy.b)) parts.push({ key: "b", label: "Hitam", value: accuracy.b });
  return parts;
}

function filteredEntries() {
  const filtered = entries.filter(({ game, review }) => {
    if (filterMode !== "all" && game.mode !== filterMode) return false;
    if (filterReview !== "all" && reviewStatus(review) !== filterReview) return false;
    return true;
  });
  const direction = sortOrder === "oldest" ? 1 : -1;
  return filtered.sort((a, b) => {
    const aTime = Number(a.game.finishedAt) || 0;
    const bTime = Number(b.game.finishedAt) || 0;
    return (aTime - bTime) * direction;
  });
}

function setStatusTone(el, tone) {
  if (!el) return;
  el.classList.remove("is-cached", "is-available", "is-error", "is-progress", "is-unavailable");
  if (tone) el.classList.add(tone);
}

function updateBulkState(visible = filteredEntries()) {
  const selectAll = $("history-select-all");
  const deleteBtn = $("btn-history-delete-selected");
  const label = $("history-selection-label");
  const count = visible.length;
  const selectedCount = selected.size;
  if (selectAll) {
    const allSelected = count > 0 && selectedCount === count;
    const someSelected = selectedCount > 0 && selectedCount < count;
    selectAll.disabled = count === 0;
    selectAll.setAttribute("aria-checked", allSelected ? "true" : someSelected ? "mixed" : "false");
    selectAll.classList.toggle("is-indeterminate", someSelected);
    selectAll.classList.toggle("is-checked", allSelected);
  }
  if (label) label.textContent = `${selectedCount} dipilih`;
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

function updateStats(games) {
  const countEl = $("history-count");
  if (countEl) countEl.textContent = String(games.length);
  const remainingEl = $("history-remaining-slots");
  if (remainingEl) remainingEl.textContent = String(Math.max(0, MAX_GAMES - games.length));
  const reviewedEl = $("history-reviewed-count");
  if (reviewedEl) {
    reviewedEl.textContent = String(
      entries.filter(({ review }) => reviewStatus(review) === "complete").length,
    );
  }
  const accuracyValues = [];
  for (const { review } of entries) {
    const accuracy = review?.summary?.accuracy;
    if (!accuracy) continue;
    if (Number.isFinite(accuracy.w)) accuracyValues.push(accuracy.w);
    if (Number.isFinite(accuracy.b)) accuracyValues.push(accuracy.b);
  }
  const average = accuracyValues.length
    ? accuracyValues.reduce((sum, value) => sum + value, 0) / accuracyValues.length
    : null;
  const averageEl = $("history-accuracy-average");
  if (averageEl) averageEl.textContent = average == null ? "—" : `${average.toFixed(1)}%`;

  const percent = Math.max(0, Math.min(100, (games.length / MAX_GAMES) * 100));
  const limitText = $("history-limit-text");
  if (limitText) limitText.textContent = `${games.length} dari ${MAX_GAMES} slot`;
  const limitPercent = $("history-limit-percent");
  if (limitPercent) limitPercent.textContent = `${Math.round(percent)}%`;
  const limitFill = $("history-limit-fill");
  if (limitFill) limitFill.style.width = `${percent}%`;
}

function createSelectionButton(label) {
  const button = document.createElement("button");
  button.type = "button";
  button.className = "meel-check-btn";
  button.setAttribute("role", "checkbox");
  button.setAttribute("aria-label", label);
  button.setAttribute("aria-checked", "false");
  const box = document.createElement("span");
  box.className = "meel-check-box";
  box.setAttribute("aria-hidden", "true");
  button.appendChild(box);
  return button;
}

function renderList() {
  const list = $("history-list");
  const empty = $("history-empty");
  if (!list) return;
  const visible = filteredEntries();
  const visibleIds = new Set(visible.map(({ game }) => game.id));
  selected = new Set([...selected].filter((id) => visibleIds.has(id)));
  list.innerHTML = "";
  if (!visible.length) {
    if (empty) {
      empty.classList.remove("hidden");
      const titleEl = $("history-empty-title");
      const textEl = $("history-empty-text");
      if (titleEl) {
        titleEl.textContent = entries.length
          ? "Tidak ada game yang cocok"
          : "Belum ada riwayat";
      }
      if (textEl) {
        textEl.textContent = entries.length
          ? "Ubah filter mode atau status ulasan untuk menampilkan game lainnya."
          : "Selesaikan permainan lokal atau vs AI untuk menyimpannya di sini.";
      }
    }
    updateBulkState(visible);
    return;
  }
  if (empty) empty.classList.add("hidden");
  for (const { game, review } of visible) {
    const isSelected = selected.has(game.id);
    const item = document.createElement("article");
    item.className = "history-item";
    item.classList.toggle("is-selected", isSelected);
    item.dataset.id = game.id;

    const check = createSelectionButton(
      `Pilih game ${formatDate(game.finishedAt)}`,
    );
    check.classList.add("history-item__check");
    check.setAttribute("aria-checked", isSelected ? "true" : "false");
    check.classList.toggle("is-checked", isSelected);
    check.addEventListener("click", () => {
      if (selected.has(game.id)) selected.delete(game.id);
      else selected.add(game.id);
      const nowSelected = selected.has(game.id);
      check.setAttribute("aria-checked", nowSelected ? "true" : "false");
      check.classList.toggle("is-checked", nowSelected);
      item.classList.toggle("is-selected", nowSelected);
      updateBulkState();
    });
    item.appendChild(check);

    const body = document.createElement("div");
    body.className = "history-item__body";

    const top = document.createElement("div");
    top.className = "history-item__top";
    const title = document.createElement("h3");
    title.className = "history-item__title";
    title.textContent = modeLabel(game);
    const resultBadge = document.createElement("span");
    resultBadge.className = `history-result-badge history-result-badge--${resultTone(game.result)}`;
    resultBadge.textContent = resultLabel(game.result);
    top.append(title, resultBadge);

    const meta = document.createElement("p");
    meta.className = "history-item__meta";
    const moveCount = Array.isArray(game.moves) ? game.moves.length : 0;
    meta.textContent = `${formatDate(game.finishedAt)} · ${moveCount} langkah`;

    const reviewRow = document.createElement("div");
    reviewRow.className = "history-review-row";
    const status = reviewStatus(review);
    const reviewPill = document.createElement("span");
    reviewPill.className = `history-review-pill history-review-pill--${status}`;
    reviewPill.textContent = reviewMeta(review).label;
    reviewRow.appendChild(reviewPill);
    const accuracies = accuracyParts(review);
    if (accuracies.length) {
      const accGroup = document.createElement("div");
      accGroup.className = "history-accuracy-group";
      for (const part of accuracies) {
        const accItem = document.createElement("div");
        accItem.className = `history-accuracy history-accuracy--${part.key}`;
        const accLabel = document.createElement("span");
        accLabel.textContent = part.label;
        const accValue = document.createElement("strong");
        accValue.textContent = `${part.value.toFixed(1)}%`;
        const track = document.createElement("span");
        track.className = "history-accuracy__track";
        const fill = document.createElement("span");
        fill.className = "history-accuracy__fill";
        fill.style.width = `${Math.max(0, Math.min(100, part.value))}%`;
        track.appendChild(fill);
        accItem.append(accLabel, accValue, track);
        accGroup.appendChild(accItem);
      }
      reviewRow.appendChild(accGroup);
    }

    body.append(top, meta, reviewRow);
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
    actions.append(openBtn, deleteBtn);
    item.appendChild(actions);
    list.appendChild(item);
  }
  updateBulkState(visible);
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
  updateStats(games);
  updateWarning(games.length);
  renderList();
  await refreshHistoryBadge();
}

async function refreshCacheControl(engineId) {
  const ids = CACHE_CONTROLS[engineId];
  if (!ids || busyEngines.has(engineId)) return;
  const statusEl = $(ids.status);
  const saveBtn = $(ids.save);
  const removeBtn = $(ids.remove);
  const cancelBtn = $(ids.cancel);
  const card = document.querySelector(`[data-engine-card="${ids.card}"]`);
  if (statusEl && !statusEl.textContent?.trim()) {
    statusEl.textContent = "Memeriksa ketersediaan...";
  }
  let status;
  try {
    status = await getEngineCacheStatus(engineId);
  } catch {
    status = {
      supported: false,
      cached: false,
      available: false,
      source: "unavailable",
      totalBytes: 0,
      savedAt: null,
    };
  }
  if (busyEngines.has(engineId)) return;
  const supported = status.supported === true;
  const cached = status.cached === true;
  const available = cached || status.available === true;
  const busy = busyEngines.has(engineId);
  if (saveBtn) {
    saveBtn.disabled = busy || !supported || !available || cached;
    saveBtn.textContent = cached
      ? "Tersimpan"
      : engineId === "stockfish-full"
        ? "Unduh & simpan"
        : "Simpan ke cache";
    saveBtn.title = cached
      ? "Engine sudah tersimpan di cache browser"
      : !supported
        ? "Cache Storage tidak didukung browser ini"
        : !available
          ? "Engine tidak tersedia"
          : engineId === "stockfish-full"
            ? "Unduh Stockfish Full secara on-demand lalu simpan ke cache browser"
            : "Simpan Stockfish Lite ke cache browser";
  }
  if (removeBtn) {
    removeBtn.disabled = busy || !supported || !cached;
    removeBtn.title = cached
      ? "Hapus engine dari cache browser"
      : "Belum ada cache engine untuk dihapus";
  }
  if (cancelBtn) cancelBtn.classList.add("hidden");
  if (card) {
    card.classList.toggle("is-cached", cached);
    card.classList.toggle("is-unavailable", !available && !cached);
  }
  if (!statusEl) return;
  if (!supported) {
    statusEl.textContent = "Cache Storage tidak didukung browser ini.";
    setStatusTone(statusEl, "is-error");
  } else if (cached) {
    statusEl.textContent = `Tersimpan di perangkat · ${formatBytes(status.totalBytes)}${
      status.savedAt ? ` · ${formatDate(status.savedAt)}` : ""
    }`;
    setStatusTone(statusEl, "is-cached");
  } else if (!available) {
    statusEl.textContent =
      engineId === "stockfish-full"
        ? "Tidak tersedia · unduhan on-demand dan aset server lokal gagal dimuat."
        : "Tidak tersedia · aset lokal engine gagal dimuat.";
    setStatusTone(statusEl, "is-error");
  } else if (engineId === "stockfish-full") {
    statusEl.textContent =
      status.source === "remote"
        ? `Tersedia via unduhan on-demand · sekitar ${formatBytes(status.totalBytes)}`
        : `Tersedia di aset server lokal (fallback) · sekitar ${formatBytes(status.totalBytes)}`;
    setStatusTone(statusEl, "is-available");
  } else {
    statusEl.textContent = `Tersedia di aset lokal · sekitar ${formatBytes(status.totalBytes)}`;
    setStatusTone(statusEl, "is-available");
  }
}

async function refreshStorage() {
  await Promise.all(
    Object.keys(CACHE_CONTROLS).map((engineId) => refreshCacheControl(engineId)),
  );
  const usageEl = $("storage-usage");
  const percentEl = $("history-storage-percent");
  const fillEl = $("history-storage-fill");
  const estimate = await estimateStorage();
  if (estimate?.usage != null && estimate?.quota != null && estimate.quota > 0) {
    const usage = Number(estimate.usage) || 0;
    const quota = Number(estimate.quota) || 0;
    const percent = Math.max(0, Math.min(100, (usage / quota) * 100));
    if (usageEl) {
      usageEl.textContent = `Perkiraan pemakaian browser: ${formatBytes(usage)} dari ${formatBytes(quota)}.`;
    }
    if (percentEl) {
      percentEl.textContent =
        percent > 0 && percent < 1 ? "<1%" : `${Math.round(percent)}%`;
    }
    if (fillEl) fillEl.style.width = `${percent}%`;
  } else {
    if (usageEl) usageEl.textContent = "Browser tidak menyediakan informasi kuota penyimpanan.";
    if (percentEl) percentEl.textContent = "—";
    if (fillEl) fillEl.style.width = "0%";
  }
}

function updateEngineProgress(engineId, progress) {
  const ids = CACHE_CONTROLS[engineId];
  if (!ids) return;
  const statusEl = $(ids.status);
  const fillEl = $(ids.progressFill);
  const progressEl = $(ids.progress);
  const percent = Math.max(0, Math.min(100, Number(progress?.percent) || 0));
  if (fillEl) fillEl.style.width = `${percent}%`;
  if (progressEl) progressEl.setAttribute("aria-valuenow", String(percent));
  if (!statusEl) return;
  if (progress?.phase === "worker") {
    statusEl.textContent = `Memuat worker ${progress.label || "engine"}...`;
  } else if (progress?.source === "remote") {
    statusEl.textContent = `Mengunduh on-demand... ${percent}% (${formatBytes(progress.loaded)} / ${formatBytes(progress.total)})`;
  } else {
    statusEl.textContent = `Memuat aset lokal... ${percent}% (${formatBytes(progress?.loaded || 0)} / ${formatBytes(progress?.total || 0)})`;
  }
  setStatusTone(statusEl, "is-progress");
}

async function setEngineCache(enabled, engineId = "stockfish") {
  if (busyEngines.has(engineId)) return;
  const ids = CACHE_CONTROLS[engineId];
  if (!ids) return;
  const saveBtn = $(ids.save);
  const removeBtn = $(ids.remove);
  const cancelBtn = $(ids.cancel);
  const statusEl = $(ids.status);
  const progressEl = $(ids.progress);
  const fillEl = $(ids.progressFill);
  const controller =
    typeof AbortController === "function" ? new AbortController() : null;
  busyEngines.add(engineId);
  if (controller) cacheControllers.set(engineId, controller);
  if (saveBtn) saveBtn.disabled = true;
  if (removeBtn) removeBtn.disabled = true;
  if (cancelBtn) {
    cancelBtn.classList.toggle("hidden", !controller);
    cancelBtn.disabled = !controller;
  }
  if (progressEl) {
    progressEl.classList.remove("hidden");
    progressEl.setAttribute("aria-valuenow", "0");
  }
  if (fillEl) fillEl.style.width = "0%";
  if (statusEl) {
    statusEl.textContent = enabled
      ? engineId === "stockfish-full"
        ? "Menyiapkan unduhan on-demand..."
        : "Menyiapkan penyimpanan cache..."
      : "Menghapus cache...";
    setStatusTone(statusEl, "is-progress");
  }
  let aborted = false;
  try {
    if (enabled) {
      const result = await saveEngine(engineId, {
        signal: controller?.signal,
        onProgress: (progress) => updateEngineProgress(engineId, progress),
      });
      if (!result.ok) {
        if (result.aborted) aborted = true;
        else {
          alertDialog({
            title: "Gagal Menyimpan Model",
            text: result.error || "Model tidak dapat disimpan.",
          });
        }
      }
    } else {
      await removeEngine(engineId);
    }
  } catch (error) {
    if (error?.name !== "AbortError") {
      alertDialog({
        title: "Gagal",
        text: error?.message || "Penyimpanan model gagal diperbarui.",
      });
    } else {
      aborted = true;
    }
  } finally {
    busyEngines.delete(engineId);
    cacheControllers.delete(engineId);
    if (cancelBtn) cancelBtn.classList.add("hidden");
    if (progressEl) progressEl.classList.add("hidden");
    await refreshStorage();
    if (aborted && statusEl) {
      statusEl.textContent = "Unduhan dibatalkan.";
      setStatusTone(statusEl, "is-error");
    }
  }
}

function cancelEngineCache(engineId) {
  const controller = cacheControllers.get(engineId);
  if (!controller) return;
  try {
    controller.abort();
  } catch {}
  const ids = CACHE_CONTROLS[engineId];
  const statusEl = ids ? $(ids.status) : null;
  if (statusEl) {
    statusEl.textContent = "Membatalkan unduhan...";
    setStatusTone(statusEl, "is-progress");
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
    closeLens({ returnToHistory: false, silent: true });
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

  const modeFilters = document.querySelectorAll("[data-history-mode]");
  modeFilters.forEach((btn) => {
    btn.addEventListener("click", () => {
      filterMode = btn.dataset.historyMode || "all";
      modeFilters.forEach((other) => {
        const active = other === btn;
        other.classList.toggle("is-active", active);
        other.setAttribute("aria-pressed", active ? "true" : "false");
      });
      renderList();
    });
  });
  const reviewFilters = document.querySelectorAll("[data-history-review]");
  reviewFilters.forEach((btn) => {
    btn.addEventListener("click", () => {
      filterReview = btn.dataset.historyReview || "all";
      reviewFilters.forEach((other) => {
        const active = other === btn;
        other.classList.toggle("is-active", active);
        other.setAttribute("aria-pressed", active ? "true" : "false");
      });
      renderList();
    });
  });
  const sortBtn = $("btn-history-sort");
  if (sortBtn) {
    sortBtn.addEventListener("click", () => {
      sortOrder = sortOrder === "newest" ? "oldest" : "newest";
      sortBtn.dataset.order = sortOrder;
      sortBtn.setAttribute("aria-label", `Urutkan riwayat: ${sortOrder === "newest" ? "terbaru" : "terlama"}`);
      const textEl = sortBtn.querySelector("span");
      if (textEl) textEl.textContent = sortOrder === "newest" ? "Terbaru" : "Terlama";
      renderList();
    });
  }
  const selectAll = $("history-select-all");
  if (selectAll) {
    selectAll.addEventListener("click", () => {
      const visible = filteredEntries();
      if (!visible.length) return;
      const allSelected = visible.every(({ game }) => selected.has(game.id));
      if (allSelected) selected.clear();
      else selected = new Set(visible.map(({ game }) => game.id));
      renderList();
    });
  }
  const deleteSelected = $("btn-history-delete-selected");
  if (deleteSelected) deleteSelected.addEventListener("click", handleDeleteSelected);
  const clearBtn = $("btn-history-clear");
  if (clearBtn) clearBtn.addEventListener("click", handleClearAll);

  const cacheSave = $("btn-engine-cache-save");
  if (cacheSave) cacheSave.addEventListener("click", () => void setEngineCache(true));
  const cacheRemove = $("btn-engine-cache-remove");
  if (cacheRemove) cacheRemove.addEventListener("click", () => void setEngineCache(false));
  const cacheCancel = $("btn-engine-cache-cancel");
  if (cacheCancel) cacheCancel.addEventListener("click", () => cancelEngineCache("stockfish"));
  const fullSave = $("btn-engine-cache-full-save");
  if (fullSave) {
    fullSave.addEventListener("click", () => void setEngineCache(true, "stockfish-full"));
  }
  const fullRemove = $("btn-engine-cache-full-remove");
  if (fullRemove) {
    fullRemove.addEventListener("click", () => void setEngineCache(false, "stockfish-full"));
  }
  const fullCancel = $("btn-engine-cache-full-cancel");
  if (fullCancel) {
    fullCancel.addEventListener("click", () => cancelEngineCache("stockfish-full"));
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
