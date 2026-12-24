/* reference build: MEeL-C₂H₅NO₂ [36b242cafe935cb5] */
const WORKER_URL = new URL("../model-chess/meel-upgrade/worker.js?v=20261224-3", import.meta.url);

export class MeelWasmEngine {
  constructor() {
    this.worker = null;
    this.initPromise = null;
    this.pending = new Map();
    this.nextId = 1;
    this.disposed = false;
    this.queue = Promise.resolve();
  }

  async init() {
    if (this.disposed) throw new Error("Engine dihentikan.");
    if (this.initPromise) return this.initPromise;
    if (typeof Worker !== "function") {
      throw new Error("Web Worker tidak tersedia untuk engine WASM.");
    }
    const worker = new Worker(WORKER_URL, { type: "module" });
    this.worker = worker;
    this.initPromise = new Promise((resolve, reject) => {
      const id = this.nextId++;
      const timer = setTimeout(() => {
        this.pending.delete(id);
        reject(new Error("Waktu memuat engine WASM habis."));
        this.dispose();
      }, 15000);
      this.pending.set(id, {
        resolve: () => {
          clearTimeout(timer);
          resolve();
        },
        reject: (error) => {
          clearTimeout(timer);
          reject(error);
        },
      });
      worker.onmessage = (event) => this.onMessage(event);
      worker.onerror = (event) => this.failAll(new Error(event?.message || "Worker engine WASM error."));
      worker.postMessage({ id, type: "init" });
    });
    return this.initPromise;
  }

  onMessage(event) {
    const msg = event.data || {};
    const pending = this.pending.get(msg.id);
    if (!pending) return;
    this.pending.delete(msg.id);
    if (msg.ok) pending.resolve(msg);
    else pending.reject(new Error(msg.error || "Engine WASM gagal."));
  }

  failAll(error) {
    const entries = [...this.pending.values()];
    this.pending.clear();
    for (const pending of entries) pending.reject(error);
    this.dispose();
  }

  async analyze(position, options = {}) {
    await this.init();
    if (this.disposed || !this.worker) throw new Error("Engine dihentikan.");
    const id = this.nextId++;
    const rawTime = Number(options.timeMs);
    const rawDepth = Number(options.depth);
    const timeMs = Number.isFinite(rawTime)
      ? Math.max(50, Math.min(6000, Math.floor(rawTime)))
      : 4000;
    const depth = Number.isFinite(rawDepth)
      ? Math.max(1, Math.min(64, Math.floor(rawDepth)))
      : 64;
    const rawHistoryFens = position?.historyFens ?? options.historyFens;
    const historyFens = Array.isArray(rawHistoryFens)
      ? rawHistoryFens.map((item) => String(item || "").trim()).filter(Boolean).join("\n")
      : String(rawHistoryFens || "").trim();
    const rawHistoryKeys = position?.historyKeys ?? options.historyKeys;
    const historyKeys = Array.isArray(rawHistoryKeys)
      ? rawHistoryKeys
          .map((item) => Number(item))
          .filter((item) => Number.isFinite(item) && item >= 0)
          .map((item) => item >>> 0)
      : [];
    const run = () =>
      new Promise((resolve, reject) => {
        if (this.disposed || !this.worker) {
          reject(new Error("Engine dihentikan."));
          return;
        }
        const timer = setTimeout(() => {
          this.pending.delete(id);
          reject(new Error("Waktu berpikir engine WASM habis."));
          this.dispose();
        }, timeMs + 5000);
        this.pending.set(id, {
          resolve: (msg) => {
            clearTimeout(timer);
            resolve(msg);
          },
          reject: (error) => {
            clearTimeout(timer);
            reject(error);
          },
        });
        this.worker.postMessage({
          id,
          type: "search",
          fen: position?.fen || "",
          historyFens,
          historyKeys,
          depth,
          timeMs,
        });
      });
    const task = this.queue.then(run, run);
    this.queue = task.catch(() => {});
    return task;
  }

  stop() {
    this.dispose();
  }

  dispose() {
    this.disposed = true;
    if (this.worker) {
      try {
        this.worker.terminate();
      } catch {}
      this.worker = null;
    }
    const error = new Error("Engine dihentikan.");
    for (const pending of this.pending.values()) pending.reject(error);
    this.pending.clear();
    this.initPromise = null;
    this.queue = Promise.resolve();
  }
}

let defaultEngine = null;

export function getMeelWasmEngine() {
  if (!defaultEngine || defaultEngine.disposed) defaultEngine = new MeelWasmEngine();
  return defaultEngine;
}

export function disposeMeelUpgradeEngine() {
  if (defaultEngine) {
    defaultEngine.dispose();
    defaultEngine = null;
  }
}
