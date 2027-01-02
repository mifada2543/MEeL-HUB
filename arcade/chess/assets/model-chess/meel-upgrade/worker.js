/* reference build: MEeL-C₉H₁₁NO₂ [169510f410ed7b0f] */
let modulePromise = null;
let engine = null;
let moduleError = null;

const EXPORTS = {
  init: "h",
  setFen: "i",
  search: "j",
  searchHistory: "k",
  depth: "l",
  score: "m",
  nodes: "n",
  malloc: "r",
  free: "s",
  memory: "g",
};

function decodeMove(move) {
  if (!Number.isInteger(move) || move <= 0) return null;
  const square = (s) => "abcdefgh"[s & 7] + (8 - (s >> 3));
  const from = (move >> 8) & 63;
  const to = move & 63;
  const promoType = (move >> 16) & 7;
  const promo = promoType ? { 2: "n", 3: "b", 4: "r", 5: "q" }[promoType] : "";
  if (!promo && promoType) return null;
  return `${square(from)}${square(to)}${promo || ""}`;
}

async function loadEngine() {
  if (engine) return engine;
  if (moduleError) throw moduleError;
  if (!modulePromise) {
    modulePromise = (async () => {
      const wasmUrl = new URL("./engine.wasm", import.meta.url);
      wasmUrl.search = new URL(import.meta.url).search;
      const response = await fetch(wasmUrl);
      if (!response.ok) {
        throw new Error(`Gagal memuat engine WASM (HTTP ${response.status}).`);
      }
      const bytes = await response.arrayBuffer();
      let memory = null;
      const clock = (_clk, _precision, ptime) => {
        const nsec = BigInt(Math.round(Date.now() * 1e6));
        new BigInt64Array(memory.buffer)[Number(ptime) >> 3] = nsec;
        return 0;
      };
      const grow = (requestedSize) => {
        try {
          const pages = Math.max(
            0,
            Math.ceil((requestedSize - memory.buffer.byteLength) / 65536),
          );
          memory.grow(pages);
          return 1;
        } catch {
          return 0;
        }
      };
      const imports = {
        a: {
          a: () => 0,
          b: (code) => {
            throw new Error(`Engine WASM berhenti (${code}).`);
          },
          c: () => {},
          d: grow,
          e: () => {
            throw new Error("Engine WASM abort.");
          },
          f: clock,
        },
        env: {
          emscripten_notify_memory_growth: () => {},
        },
        wasi_snapshot_preview1: {
          clock_time_get: clock,
        },
      };
      const { instance } = await WebAssembly.instantiate(bytes, imports);
      const raw = instance.exports;
      const pick = (name, fallback) => raw[`meel_${name}`] || raw[EXPORTS[fallback]];
      const ex = {
        init: pick("init", "init"),
        setFen: pick("set_fen", "setFen"),
        search: pick("search", "search"),
        searchHistory: pick("search_with_history", "searchHistory"),
        searchFens: raw.meel_search_fens || null,
        perft: raw.meel_perft || null,
        depth: pick("last_depth", "depth"),
        score: pick("last_score", "score"),
        nodes: pick("nodes", "nodes"),
        malloc: raw.malloc || raw[EXPORTS.malloc],
        free: raw.free || raw[EXPORTS.free],
        memory: raw.memory || raw[EXPORTS.memory],
      };
      memory = ex.memory;
      if (raw._initialize) raw._initialize();
      ex.init();
      engine = { ex, memory, buffer: new Uint8Array(memory.buffer) };
      return engine;
    })().catch((error) => {
      moduleError = error;
      throw error;
    });
  }
  return modulePromise;
}

function setFen(engine, fen) {
  const bytes = new TextEncoder().encode(`${fen}\0`);
  const ptr = engine.ex.malloc(bytes.length);
  if (!ptr) return false;
  try {
    new Uint8Array(engine.memory.buffer, ptr, bytes.length).set(bytes);
    return Boolean(engine.ex.setFen(ptr));
  } finally {
    engine.ex.free(ptr);
  }
}

self.onmessage = async (event) => {
  const msg = event.data || {};
  const id = msg.id;
  try {
    const m = await loadEngine();
    if (msg.type === "init") {
      self.postMessage({ id, ok: true });
      return;
    }
    if (msg.type === "perft") {
      if (!m.ex.perft) {
        self.postMessage({ id, ok: false, error: "Perft tidak tersedia." });
        return;
      }
      if (!setFen(m, String(msg.fen || ""))) {
        self.postMessage({ id, ok: false, error: "FEN tidak valid untuk engine MEeL." });
        return;
      }
      const nodes = m.ex.perft(Math.max(0, Math.min(6, Math.floor(Number(msg.depth) || 0))));
      self.postMessage({ id, ok: true, nodes });
      return;
    }
    if (msg.type !== "search") {
      self.postMessage({ id, ok: false, error: "Perintah tidak dikenal." });
      return;
    }
    const rawHistory = msg.historyFens;
    const historyFens = Array.isArray(rawHistory)
      ? rawHistory.map((item) => String(item || "").trim()).filter(Boolean).join("\n")
      : String(rawHistory || "").trim();
    const fen = String(msg.fen || "").trim();
    if (!fen) {
      self.postMessage({ id, ok: false, error: "FEN kosong untuk engine MEeL." });
      return;
    }
    const rawHistoryKeys = msg.historyKeys;
    const historyKeys = Array.isArray(rawHistoryKeys)
      ? rawHistoryKeys.map((item) => Number(item))
      : [];
    if (historyFens && !m.ex.searchFens) {
      self.postMessage({ id, ok: false, error: "API history FEN tidak tersedia." });
      return;
    }
    if (!historyFens && historyKeys.length && !m.ex.searchHistory) {
      self.postMessage({ id, ok: false, error: "API history hash tidak tersedia." });
      return;
    }
    if (historyKeys.some((key) => !Number.isFinite(key) || key < 0)) {
      self.postMessage({ id, ok: false, error: "History hash tidak valid." });
      return;
    }
    const started = Date.now();
    const rawDepth = Number(msg.depth);
    const rawTime = Number(msg.timeMs);
    const depth = Number.isFinite(rawDepth) ? Math.max(1, Math.min(64, Math.floor(rawDepth))) : 64;
    const timeMs = Number.isFinite(rawTime) ? Math.max(50, Math.min(6000, Math.floor(rawTime))) : 4000;
    let best;
    if (historyFens) {
      const cur = new TextEncoder().encode(`${fen}\0`);
      const hist = new TextEncoder().encode(`${historyFens}\0`);
      const pCur = m.ex.malloc(cur.length);
      const pHist = m.ex.malloc(hist.length);
      if (!pCur || !pHist) {
        if (pCur) m.ex.free(pCur);
        if (pHist) m.ex.free(pHist);
        throw new Error("Gagal mengalokasikan history FEN.");
      }
      try {
        new Uint8Array(m.memory.buffer, pCur, cur.length).set(cur);
        new Uint8Array(m.memory.buffer, pHist, hist.length).set(hist);
        best = m.ex.searchFens(pCur, pHist, depth, timeMs);
      } finally {
        m.ex.free(pCur);
        m.ex.free(pHist);
      }
    } else if (historyKeys.length) {
      if (!setFen(m, fen)) {
        self.postMessage({ id, ok: false, error: "FEN tidak valid untuk engine MEeL." });
        return;
      }
      const bytes = historyKeys.length * 8;
      const ptr = m.ex.malloc(bytes);
      if (!ptr) throw new Error("Gagal mengalokasikan history hash.");
      try {
        new BigUint64Array(m.memory.buffer, ptr, historyKeys.length).set(historyKeys.map((key) => BigInt(Math.floor(key))));
        best = m.ex.searchHistory(depth, timeMs, ptr, historyKeys.length);
      } finally {
        m.ex.free(ptr);
      }
    } else {
      if (!setFen(m, fen)) {
        self.postMessage({ id, ok: false, error: "FEN tidak valid untuk engine MEeL." });
        return;
      }
      best = m.ex.search(depth, timeMs);
    }
    if (best < 0) {
      self.postMessage({ id, ok: false, error: "FEN atau history FEN tidak valid untuk engine MEeL." });
      return;
    }
    self.postMessage({
      id,
      ok: true,
      bestUci: decodeMove(best),
      depth: m.ex.depth(),
      score: m.ex.score(),
      nodes: m.ex.nodes(),
      elapsedMs: Date.now() - started,
    });
  } catch (error) {
    self.postMessage({
      id,
      ok: false,
      error: error?.message || String(error || "Engine MEeL gagal."),
    });
  }
};
