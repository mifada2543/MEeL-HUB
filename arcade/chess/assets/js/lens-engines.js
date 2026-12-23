/* reference build: MEeL-C₂H₅NO₂ [ccf9fdcf8a36c960] */
import {
  ensureEngineCached,
  getEngineDescriptor,
} from "./engine-cache.js?v=20261224-2";
import { MeelWasmEngine } from "./meel-wasm.js?v=20261224-2";

const STOCKFISH_WORKER = getEngineDescriptor("stockfish").workerUrl;

function parseInfo(line, turn) {
  const tokens = line.split(/\s+/);
  let depth = 0;
  let multipv = 1;
  let score = null;
  let pv = [];
  for (let i = 0; i < tokens.length; i++) {
    const token = tokens[i];
    if (token === "depth") depth = Number(tokens[i + 1]) || 0;
    else if (token === "multipv") multipv = Number(tokens[i + 1]) || 1;
    else if (token === "score") {
      const type = tokens[i + 1];
      const value = Number(tokens[i + 2]);
      if (!Number.isFinite(value)) continue;
      score = type === "mate" ? { cp: null, mate: value } : { cp: value, mate: null };
    } else if (token === "pv") {
      pv = tokens.slice(i + 1);
      break;
    }
  }
  if (!score) return null;
  if (turn === "b") {
    score = {
      cp: score.cp == null ? null : -score.cp,
      mate: score.mate == null ? null : -score.mate,
    };
  }
  return { depth, multipv, score, pv };
}

export class StockfishReviewEngine {
  constructor(options = {}) {
    this.id = options.id || "stockfish";
    this.label = options.label || "Stockfish Lite";
    this.workerUrl =
      options.workerUrl || getEngineDescriptor(this.id)?.workerUrl || STOCKFISH_WORKER;
    this.worker = null;
    this.initPromise = null;
    this.initResolve = null;
    this.initReject = null;
    this.initPending = false;
    this.current = null;
    this.multiPv = 2;
    this.uciOptions = {};
    this.disposed = false;
    this.initTimer = null;
    this.playStarted = false;
    this.onProgress = typeof options.onProgress === "function" ? options.onProgress : null;
    this.abortController = null;
  }

  init() {
    if (this.initPromise) return this.initPromise;
    this.abortController =
      typeof AbortController === "function" ? new AbortController() : null;
    this.initPromise = this.startWorker();
    return this.initPromise;
  }

  async startWorker() {
    if (this.id === "stockfish" || this.id === "stockfish-full") {
      const prepared = await ensureEngineCached(this.id, {
        signal: this.abortController?.signal,
        onProgress: (progress) => {
          try {
            this.onProgress?.(progress);
          } catch {}
        },
      });
      if (this.disposed) {
        this.initPromise = null;
        throw new Error("Engine dihentikan.");
      }
      if (!prepared.ok) {
        this.initPromise = null;
        throw new Error(prepared.error || `${this.label} tidak tersedia.`);
      }
    }
    if (navigator.serviceWorker && !navigator.serviceWorker.controller) {
      try {
        await Promise.race([
          navigator.serviceWorker.ready,
          new Promise((resolve) => setTimeout(resolve, 1200)),
        ]);
      } catch {}
    }
    if (this.disposed) {
      this.initPromise = null;
      throw new Error("Engine dihentikan.");
    }
    let response;
    try {
      response = await fetch(this.workerUrl);
    } catch (error) {
      this.initPromise = null;
      throw new Error(
        `Stockfish tidak dapat diakses (${error.message || "jaringan gagal"}).`,
      );
    }
    if (this.disposed) {
      this.initPromise = null;
      throw new Error("Engine dihentikan.");
    }
    if (!response.ok) {
      this.initPromise = null;
      throw new Error(
        `Stockfish tidak dapat dimuat (HTTP ${response.status}). Muat ulang halaman atau periksa aset Stockfish.`,
      );
    }
    return new Promise((resolve, reject) => {
      if (this.disposed) {
        this.initPromise = null;
        reject(new Error("Engine dihentikan."));
        return;
      }
      try {
        this.worker = new Worker(this.workerUrl);
      } catch (error) {
        this.initPromise = null;
        reject(error);
        return;
      }
      this.initResolve = resolve;
      this.initReject = reject;
      this.initPending = true;
      this.initTimer = setTimeout(() => {
        if (this.initPending) this.fail(new Error("Waktu memuat Stockfish habis."));
      }, 90000);
      this.worker.onmessage = (event) => this.onMessage(String(event.data));
      this.worker.onerror = (event) => {
        const error = new Error(event.message || "Worker Stockfish gagal dimuat.");
        this.fail(error);
      };
      this.worker.postMessage("uci");
    });
  }

  onMessage(line) {
    if (this.initPending) {
      if (line === "uciok") {
        this.worker.postMessage("setoption name Hash value 16");
        this.worker.postMessage("setoption name Threads value 1");
        this.worker.postMessage("setoption name MultiPV value 2");
        this.worker.postMessage("isready");
        return;
      }
      if (line === "readyok") {
        if (this.initTimer) clearTimeout(this.initTimer);
        this.initTimer = null;
        this.initPending = false;
        const resolve = this.initResolve;
        this.initResolve = null;
        this.initReject = null;
        if (resolve) resolve();
        return;
      }
    }
    if (line.startsWith("info ") && this.current) {
      const info = parseInfo(line, this.current.turn);
      if (!info) return;
      if (info.depth > this.current.depth) this.current.depth = info.depth;
      if (info.pv.length || info.score)
        this.current.lines.set(info.multipv, {
          multipv: info.multipv,
          score: info.score,
          pv: info.pv,
        });
      return;
    }
    if (line.startsWith("bestmove") && this.current) {
      const parts = line.split(/\s+/);
      const best = parts[1] && parts[1] !== "(none)" ? parts[1] : null;
      const current = this.current;
      this.current = null;
      if (current.timer) clearTimeout(current.timer);
      const lines = [...current.lines.values()].sort(
        (a, b) => a.multipv - b.multipv,
      );
      current.resolve({
        engine: this.id,
        bestUci: best,
        lines,
        depth: current.depth,
      });
    }
  }

  fail(error) {
    if (this.initTimer) clearTimeout(this.initTimer);
    this.initTimer = null;
    if (this.current) {
      if (this.current.timer) clearTimeout(this.current.timer);
      const current = this.current;
      this.current = null;
      current.reject(error);
    }
    if (this.initPending) {
      this.initPending = false;
      const reject = this.initReject;
      this.initResolve = null;
      this.initReject = null;
      if (reject) reject(error);
    }
    if (this.worker) {
      this.worker.terminate();
      this.worker = null;
    }
    this.initPromise = null;
  }

  async analyze(position, options = {}) {
    await this.init();
    if (this.current) throw new Error("Analisis sebelumnya masih berjalan.");
    const depth = Math.max(1, Number(options.depth) || 12);
    const movetime = Math.max(50, Number(options.movetime) || 600);
    const multiPv = Math.max(1, Number(options.multiPv) || 2);
    if (multiPv !== this.multiPv) {
      this.worker.postMessage(`setoption name MultiPV value ${multiPv}`);
      this.multiPv = multiPv;
    }
    for (const [name, value] of Object.entries(options.uciOptions || {})) {
      if (this.uciOptions[name] === value) continue;
      this.worker.postMessage(`setoption name ${name} value ${value}`);
      this.uciOptions[name] = value;
    }
    return new Promise((resolve, reject) => {
      const timeoutMs = Math.max(8000, movetime * 5 + depth * 500);
      const timer = setTimeout(() => {
        if (!this.current) return;
        this.worker.postMessage("stop");
        const current = this.current;
        this.current = null;
        current.reject(new Error("Waktu analisis Stockfish habis."));
      }, timeoutMs);
      this.current = {
        turn: position.turn,
        resolve,
        reject,
        lines: new Map(),
        depth: 0,
        timer,
      };
      this.worker.postMessage(`position fen ${position.fen}`);
      this.worker.postMessage(`go depth ${depth} movetime ${movetime}`);
    });
  }

  stop() {
    if (!this.current || !this.worker) return;
    this.worker.postMessage("stop");
  }

  newGame() {
    if (this.worker) this.worker.postMessage("ucinewgame");
  }

  dispose() {
    this.disposed = true;
    try {
      this.abortController?.abort();
    } catch {}
    this.abortController = null;
    if (this.initTimer) clearTimeout(this.initTimer);
    this.initTimer = null;
    if (this.current) {
      if (this.current.timer) clearTimeout(this.current.timer);
      const current = this.current;
      this.current = null;
      current.reject(new Error("Engine dihentikan."));
    }
    if (this.initPending) {
      this.initPending = false;
      const reject = this.initReject;
      this.initResolve = null;
      this.initReject = null;
      if (reject) reject(new Error("Engine dihentikan."));
    }
    if (this.worker) {
      this.worker.terminate();
      this.worker = null;
    }
    this.initPromise = null;
    this.uciOptions = {};
  }
}

export class MeelReviewEngine {
  constructor(context = {}) {
    this.id = "meel";
    this.label = "MEeL-Chess";
    this.makeGameAtPly = context.makeGameAtPly;
    this.stopped = false;
  }

  async init() {}

  async analyze(position, options = {}) {
    this.stopped = false;
    const game = this.makeGameAtPly(position.ply);
    game.aiDifficulty = options.meelLevel || "hard";
    await game.loadAi();
    if (this.stopped) throw new Error("Engine dihentikan.");
    const best = game.getBestMove(game.turn);
    if (!best)
      return {
        engine: "meel",
        bestUci: null,
        lines: [],
        depth: game.lastSearchInfo?.depth || 0,
      };
    const bestUci = game.moveToUci(best);
    const info = game.lastSearchInfo;
    const turn = game.turn;
    const mate = Number.isFinite(info?.scoreMate) ? info.scoreMate : null;
    const cp = Number.isFinite(info?.scoreCp) ? info.scoreCp : null;
    const score =
      mate != null
        ? { cp: null, mate: turn === "w" ? mate : -mate }
        : cp != null
          ? { cp: turn === "w" ? cp : -cp, mate: null }
          : { cp: game.evaluateBoard(), mate: null };
    return {
      engine: "meel",
      bestUci,
      lines: [{ multipv: 1, score, pv: [bestUci] }],
      depth: info?.depth || 0,
      stats: info,
    };
  }

  stop() {
    this.stopped = true;
  }

  dispose() {
    this.stopped = true;
  }
}

const MATE_SCORE = 30000;
const MATE_THRESHOLD = 29000;

export class MeelUpgradeReviewEngine {
  constructor() {
    this.id = "meel-upgrade";
    this.label = "MEeL-upgrade";
    this.engine = new MeelWasmEngine();
    this.stopped = false;
  }

  async init() {
    this.stopped = false;
    await this.engine.init();
  }

  async analyze(position, options = {}) {
    this.stopped = false;
    const result = await this.engine.analyze(position, {
      depth: options.depth || 64,
      timeMs: options.timeMs || 1200,
    });
    if (this.stopped) throw new Error("Engine dihentikan.");
    const raw = Number(result?.score);
    const sign = position?.turn === "b" ? -1 : 1;
    let score;
    if (Number.isFinite(raw) && Math.abs(raw) >= MATE_THRESHOLD) {
      const distance = Math.max(1, Math.ceil((MATE_SCORE - Math.abs(raw)) / 2));
      score = { cp: null, mate: distance * Math.sign(raw) * sign };
    } else {
      score = { cp: Number.isFinite(raw) ? raw * sign : 0, mate: null };
    }
    const bestUci = result?.bestUci || null;
    return {
      engine: "meel-upgrade",
      bestUci,
      lines: bestUci ? [{ multipv: 1, score, pv: [bestUci] }] : [],
      depth: result?.depth || 0,
      stats: result,
    };
  }

  stop() {
    this.dispose();
  }

  dispose() {
    this.stopped = true;
    this.engine?.dispose();
  }
}

export const REVIEW_ENGINE_REGISTRY = {
  stockfish: {
    id: "stockfish",
    label: "Stockfish Lite",
    shortLabel: "Stockfish Lite",
    kind: "wasm",
    create: (context) =>
      new StockfishReviewEngine({
        ...context,
        id: "stockfish",
        label: "Stockfish Lite",
      }),
  },
  "stockfish-full": {
    id: "stockfish-full",
    label: "Stockfish",
    shortLabel: "Stockfish",
    kind: "wasm",
    create: (context) =>
      new StockfishReviewEngine({
        ...context,
        id: "stockfish-full",
        label: "Stockfish",
      }),
  },
  meel: {
    id: "meel",
    label: "MEeL-Chess",
    shortLabel: "MEeL",
    kind: "js",
    create: (context) => new MeelReviewEngine(context),
  },
  "meel-upgrade": {
    id: "meel-upgrade",
    label: "MEeL-upgrade",
    shortLabel: "MEeL-upgrade",
    kind: "wasm",
    create: () => new MeelUpgradeReviewEngine(),
  },
};

export function listReviewEngines() {
  return Object.values(REVIEW_ENGINE_REGISTRY).map((entry) => ({
    id: entry.id,
    label: entry.label,
    shortLabel: entry.shortLabel,
    kind: entry.kind,
  }));
}

export function createReviewEngine(id, context = {}) {
  const entry = REVIEW_ENGINE_REGISTRY[id];
  return entry ? entry.create(context) : null;
}
