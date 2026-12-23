/* reference build: MEeL-C₂H₅NO₂ [1137da967b8ee1b4] */
const DB_NAME = "meel-chess";
const DB_VERSION = 1;

export const MAX_GAMES = 50;
export const HISTORY_WARNING_START = 40;
export const HISTORY_WARNING_NEAR = 45;

const STORES = {
  games: {
    keyPath: "id",
    indexes: [
      ["finishedAt", "finishedAt"],
      ["status", "status"],
      ["mode", "mode"],
      ["difficulty", "difficulty"],
    ],
  },
  reviews: {
    keyPath: "gameId",
    indexes: [["updatedAt", "updatedAt"]],
  },
  settings: { keyPath: "key" },
  engineCache: { keyPath: "engineId" },
};

let dbPromise = null;
let memory = null;
let persistentAvailable = true;

function memoryState() {
  if (!memory) {
    memory = {
      games: new Map(),
      reviews: new Map(),
      settings: new Map(),
      engineCache: new Map(),
    };
  }
  return memory;
}

function openDb() {
  if (dbPromise) return dbPromise;
  if (typeof indexedDB === "undefined") {
    persistentAvailable = false;
    return Promise.resolve(null);
  }
  dbPromise = new Promise((resolve) => {
    let request;
    try {
      request = indexedDB.open(DB_NAME, DB_VERSION);
    } catch {
      persistentAvailable = false;
      resolve(null);
      return;
    }
    request.onupgradeneeded = () => {
      const db = request.result;
      for (const [name, spec] of Object.entries(STORES)) {
        if (db.objectStoreNames.contains(name)) continue;
        const store = db.createObjectStore(name, { keyPath: spec.keyPath });
        for (const [indexName, keyPath] of spec.indexes || []) {
          store.createIndex(indexName, keyPath, { unique: false });
        }
      }
    };
    request.onsuccess = () => {
      const db = request.result;
      db.onversionchange = () => {
        db.close();
        dbPromise = null;
      };
      resolve(db);
    };
    request.onerror = () => {
      persistentAvailable = false;
      resolve(null);
    };
    request.onblocked = () => {
      persistentAvailable = false;
      resolve(null);
    };
  });
  return dbPromise;
}

function request(storeName, mode, operation) {
  return openDb().then((db) => {
    if (!db) return { memory: true };
    return new Promise((resolve, reject) => {
      let tx;
      try {
        tx = db.transaction(storeName, mode);
      } catch (error) {
        reject(error);
        return;
      }
      let value;
      const req = operation(tx.objectStore(storeName));
      req.onsuccess = () => {
        value = req.result;
      };
      tx.oncomplete = () => resolve(value);
      tx.onerror = () => reject(tx.error || req.error || new Error("Transaksi gagal."));
      tx.onabort = () => reject(tx.error || new Error("Transaksi dibatalkan."));
    });
  });
}

function sortedGames(games) {
  return games.sort((a, b) => {
    const aTime = Number(a.finishedAt || a.createdAt || 0);
    const bTime = Number(b.finishedAt || b.createdAt || 0);
    return bTime - aTime;
  });
}

export function newId() {
  if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
    return crypto.randomUUID();
  }
  return `game-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export function isPersistentStorageAvailable() {
  return persistentAvailable;
}

export async function getSetting(key, fallback = null) {
  const result = await request("settings", "readonly", (store) => store.get(key));
  if (result && result.memory) {
    return memoryState().settings.has(key) ? memoryState().settings.get(key) : fallback;
  }
  return result && Object.prototype.hasOwnProperty.call(result, "value")
    ? result.value
    : fallback;
}

export async function setSetting(key, value) {
  const record = { key, value };
  const result = await request("settings", "readwrite", (store) => store.put(record));
  if (result && result.memory) memoryState().settings.set(key, value);
}

export async function getGame(id) {
  const result = await request("games", "readonly", (store) => store.get(id));
  if (result && result.memory) return memoryState().games.get(id) || null;
  return result || null;
}

export async function listGames() {
  const result = await request("games", "readonly", (store) => store.getAll());
  if (result && result.memory) return sortedGames([...memoryState().games.values()]);
  return sortedGames(Array.isArray(result) ? result : []);
}

export async function countGames() {
  const result = await request("games", "readonly", (store) => store.count());
  if (result && result.memory) return memoryState().games.size;
  return Number(result) || 0;
}

export async function saveGame(record) {
  const existing = await getGame(record.id);
  const count = await countGames();
  if (!existing && count >= MAX_GAMES) {
    return { ok: false, reason: "limit", count };
  }
  const result = await request("games", "readwrite", (store) => store.put(record));
  if (result && result.memory) memoryState().games.set(record.id, record);
  return { ok: true, count: existing ? count : count + 1 };
}

export async function deleteGame(id) {
  const result = await request("games", "readwrite", (store) => store.delete(id));
  if (result && result.memory) memoryState().games.delete(id);
  await deleteReview(id);
}

export async function deleteGames(ids) {
  for (const id of ids) await deleteGame(id);
}

export async function clearGames() {
  const db = await openDb();
  if (!db) {
    const mem = memoryState();
    mem.games.clear();
    mem.reviews.clear();
    return;
  }
  await new Promise((resolve, reject) => {
    const tx = db.transaction(["games", "reviews"], "readwrite");
    tx.objectStore("games").clear();
    tx.objectStore("reviews").clear();
    tx.oncomplete = () => resolve();
    tx.onerror = () => reject(tx.error || new Error("Gagal membersihkan riwayat."));
    tx.onabort = () => reject(tx.error || new Error("Pembersihan riwayat dibatalkan."));
  });
}

export async function getReview(gameId) {
  const result = await request("reviews", "readonly", (store) => store.get(gameId));
  if (result && result.memory) return memoryState().reviews.get(gameId) || null;
  return result || null;
}

export async function saveReview(review) {
  const result = await request("reviews", "readwrite", (store) => store.put(review));
  if (result && result.memory) memoryState().reviews.set(review.gameId, review);
}

export async function deleteReview(gameId) {
  const result = await request("reviews", "readwrite", (store) => store.delete(gameId));
  if (result && result.memory) memoryState().reviews.delete(gameId);
}

export async function getEngineMeta(engineId) {
  const result = await request("engineCache", "readonly", (store) => store.get(engineId));
  if (result && result.memory) return memoryState().engineCache.get(engineId) || null;
  return result || null;
}

export async function saveEngineMeta(meta) {
  const result = await request("engineCache", "readwrite", (store) => store.put(meta));
  if (result && result.memory) memoryState().engineCache.set(meta.engineId, meta);
}

export async function deleteEngineMeta(engineId) {
  const result = await request("engineCache", "readwrite", (store) => store.delete(engineId));
  if (result && result.memory) memoryState().engineCache.delete(engineId);
}

export async function estimateStorage() {
  if (typeof navigator === "undefined" || !navigator.storage?.estimate) return null;
  try {
    return await navigator.storage.estimate();
  } catch {
    return null;
  }
}

export function historyStatus(count) {
  const total = Number(count) || 0;
  return {
    count: total,
    max: MAX_GAMES,
    remaining: Math.max(0, MAX_GAMES - total),
    nearLimit: total >= HISTORY_WARNING_START,
    critical: total >= HISTORY_WARNING_NEAR,
    full: total >= MAX_GAMES,
  };
}
