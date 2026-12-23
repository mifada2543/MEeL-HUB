let modulePromise = null;
let engine = null;
let moduleError = null;

const MEMORY_PAGES = 512;
const EXPORTS = {
  init: "h",
  setFen: "i",
  search: "j",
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
      const imports = {
        a: {
          a: () => 0,
          b: (code) => {
            throw new Error(`Engine WASM berhenti (${code}).`);
          },
          c: () => {},
          d: (requestedSize) => {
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
          },
          e: () => {
            throw new Error("Engine WASM abort.");
          },
          f: (_clk, _precision, ptime) => {
            const nsec = BigInt(Math.round(Date.now() * 1e6));
            new BigInt64Array(memory.buffer)[Number(ptime) >> 3] = nsec;
            return 0;
          },
        },
      };
      const { instance } = await WebAssembly.instantiate(bytes, imports);
      const ex = instance.exports;
      memory = ex[EXPORTS.memory];
      ex[EXPORTS.init]();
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
  const ptr = engine.ex[EXPORTS.malloc](bytes.length);
  if (!ptr) return false;
  try {
    new Uint8Array(engine.memory.buffer, ptr, bytes.length).set(bytes);
    return Boolean(engine.ex[EXPORTS.setFen](ptr));
  } finally {
    engine.ex[EXPORTS.free](ptr);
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
    if (msg.type !== "search") {
      self.postMessage({ id, ok: false, error: "Perintah tidak dikenal." });
      return;
    }
    if (!setFen(m, String(msg.fen || ""))) {
      self.postMessage({ id, ok: false, error: "FEN tidak valid untuk engine MEeL." });
      return;
    }
    const started = Date.now();
    const depth = Math.max(1, Number(msg.depth) || 64);
    const timeMs = Math.max(50, Number(msg.timeMs) || 4000);
    const best = m.ex[EXPORTS.search](depth, timeMs);
    self.postMessage({
      id,
      ok: true,
      bestUci: decodeMove(best),
      depth: m.ex[EXPORTS.depth](),
      score: m.ex[EXPORTS.score](),
      nodes: m.ex[EXPORTS.nodes](),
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
