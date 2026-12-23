let modulePromise = null;
let engine = null;
let moduleError = null;

async function loadEngine() {
  if (engine) return engine;
  if (moduleError) throw moduleError;
  if (!modulePromise) {
    modulePromise = (async () => {
      const { default: createMeelEngine } = await import("./engine.js?v=20261223-13");
      const m = await createMeelEngine({
        locateFile: (path) => new URL(`./${path}`, import.meta.url).href,
      });
      m._meel_init();
      engine = m;
      return m;
    })().catch((error) => {
      moduleError = error;
      throw error;
    });
  }
  return modulePromise;
}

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
    const okFen = m.ccall("meel_set_fen", "number", ["string"], [String(msg.fen || "")]);
    if (!okFen) {
      self.postMessage({ id, ok: false, error: "FEN tidak valid untuk engine MEeL." });
      return;
    }
    const started = Date.now();
    const depth = Math.max(1, Number(msg.depth) || 64);
    const timeMs = Math.max(50, Number(msg.timeMs) || 4000);
    const best = m._meel_search(depth, timeMs);
    self.postMessage({
      id,
      ok: true,
      bestUci: decodeMove(best),
      depth: m._meel_last_depth(),
      score: m._meel_last_score(),
      nodes: m._meel_nodes(),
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
