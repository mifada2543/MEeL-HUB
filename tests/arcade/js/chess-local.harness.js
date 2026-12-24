/* reference build: MEeL-C₂H₅NO₂ [75ab5cce7fdf4058] */
const assert = require("node:assert/strict");
const path = require("node:path");
const { pathToFileURL } = require("node:url");

const ROOT = path.join(__dirname, "..", "..", "..");
const JS = path.join(ROOT, "arcade", "chess", "assets", "js");
const DEFAULT_ENGINE_DIR = path.join(
  ROOT,
  "arcade",
  "chess",
  "assets",
  "model-chess",
  "meel-default",
);
const MODEL_CHESS_DIR = path.join(
  ROOT,
  "arcade",
  "chess",
  "assets",
  "model-chess",
);

let db;
let cache;
let engine;

const tests = {};
tests["memory-history"] = async () => {
  const game = { id: db.newId(), status: "finished", mode: "local", moves: [], result: null, finishedAt: 1 };
  assert.equal((await db.saveGame(game)).ok, true);
  assert.equal(await db.countGames(), 1);
  assert.equal((await db.listGames())[0].id, game.id);
  assert.equal((await db.getGame(game.id)).id, game.id);
  await db.saveReview({ gameId: game.id, status: "partial", updatedAt: 1 });
  assert.equal((await db.getReview(game.id)).status, "partial");
  await db.deleteGame(game.id);
  assert.equal(await db.countGames(), 0);
  assert.equal(await db.getReview(game.id), null);
};

tests["memory-settings"] = async () => {
  await db.setSetting("lens.engine", "meel");
  assert.equal(await db.getSetting("lens.engine", "stockfish"), "meel");
  assert.equal(await db.getSetting("missing", "fallback"), "fallback");
};

tests["history-status"] = () => {
  assert.equal(db.historyStatus(39).nearLimit, false);
  assert.equal(db.historyStatus(40).nearLimit, true);
  assert.equal(db.historyStatus(45).critical, true);
  assert.equal(db.historyStatus(50).full, true);
  assert.equal(db.historyStatus(50).remaining, 0);
};

tests["history-limit"] = async () => {
  await db.clearGames();
  for (let i = 0; i < db.MAX_GAMES; i++) {
    const result = await db.saveGame({ id: `g-${i}`, status: "finished", moves: [], finishedAt: i });
    assert.equal(result.ok, true);
  }
  const blocked = await db.saveGame({ id: "g-extra", status: "finished", moves: [], finishedAt: 99 });
  assert.equal(blocked.ok, false);
  assert.equal(blocked.reason, "limit");
  const updated = await db.saveGame({ id: "g-0", status: "finished", moves: [1], finishedAt: 0 });
  assert.equal(updated.ok, true);
  await db.deleteGames(["g-1", "g-2"]);
  assert.equal(await db.countGames(), 48);
  await db.clearGames();
  assert.equal(await db.countGames(), 0);
};

tests["engine-cache-unsupported"] = async () => {
  const status = await cache.getEngineCacheStatus("stockfish");
  assert.equal(status.supported, false);
  assert.equal(status.cached, false);
  const result = await cache.saveEngine("stockfish");
  assert.equal(result.ok, false);
};

tests["engine-cache-files"] = () => {
  const descriptor = cache.getEngineDescriptor("stockfish");
  assert.equal(descriptor.files.length, 2);
  assert.equal(descriptor.totalBytes, 1874331);
  assert.match(descriptor.workerUrl.href, /stockfish-19-lite-single\.js$/);
  assert.match(descriptor.wasmUrl.href, /stockfish-19-lite-single\.wasm$/);
  assert.equal(cache.formatBytes(0), "0 B");
  assert.match(cache.formatBytes(1024), /1 KB/);
  const full = cache.getEngineDescriptor("stockfish-full");
  assert.equal(full.files.length, 2);
  assert.equal(full.totalBytes, 99197314);
  assert.equal(full.wasmBytes, 99169054);
  assert.equal(
    full.wasmSha256,
    "991bede2f253ebb08ff01fcc48270f4b9c8e66b12d5bd5f8d6f52eb3e3b3a740",
  );
  assert.deepEqual(full.remoteUrls, [
    "https://unpkg.com/stockfish@19.0.2/bin/stockfish-19-single.wasm",
  ]);
  assert.match(full.workerUrl.href, /stockfish-19-single\.js$/);
  assert.match(full.wasmUrl.href, /stockfish-19-single\.wasm$/);
  assert.equal(cache.getEngineDescriptor("unknown"), null);
};

tests["engine-cache-save-remove-flow"] = async () => {
  const realCaches = globalThis.caches;
  const realFetch = globalThis.fetch;
  const realDocument = globalThis.document;
  const realCustomEvent = globalThis.CustomEvent;
  if (typeof globalThis.CustomEvent !== "function") {
    globalThis.CustomEvent = class CustomEvent {
      constructor(type, init = {}) {
        this.type = type;
        this.detail = init.detail;
      }
    };
  }
  const stores = new Map();
  const events = [];
  const openCache = async (name) => {
    if (!stores.has(name)) stores.set(name, new Map());
    const store = stores.get(name);
    return {
      async match(url) {
        return store.has(String(url)) ? store.get(String(url)) : undefined;
      },
      async put(url, response) {
        store.set(String(url), response);
      },
      async delete(url) {
        return store.delete(String(url));
      },
    };
  };
  const blobResponse = (size, type) => ({
    ok: true,
    status: 200,
    headers: { get: () => type },
    async blob() {
      return new Blob([new Uint8Array(size)], { type });
    },
  });
  globalThis.caches = { async open(name) { return openCache(name); } };
  globalThis.document = {
    dispatchEvent(event) {
      events.push(event?.detail?.engineId || event?.type || "");
    },
  };
  try {
    globalThis.fetch = async (url, init = {}) => {
      if (init.method === "HEAD") return { ok: true };
      const href = String(url);
      if (href.endsWith("/stockfish-19-lite-single.js")) {
        return blobResponse(100, "text/javascript");
      }
      if (href.endsWith("/stockfish-19-lite-single.wasm")) {
        return blobResponse(1874231, "application/wasm");
      }
      return { ok: false, status: 404 };
    };
    const status = await cache.getEngineCacheStatus("stockfish", { force: true });
    assert.equal(status.supported, true);
    assert.equal(status.available, true);
    assert.equal(status.cached, false);
    const progress = [];
    const saved = await cache.saveEngine("stockfish", {
      onProgress: (item) => progress.push(item),
    });
    assert.equal(saved.ok, true, saved.error || "simpan cache harus berhasil");
    assert.equal(saved.status.cached, true);
    assert.equal(saved.status.totalBytes, 1874331);
    assert.ok(progress.length >= 2, "progres unduhan tidak dilaporkan");
    assert.equal(events.filter((id) => id === "stockfish").length, 1);
    const cached = await cache.getEngineCacheStatus("stockfish", { force: true });
    assert.equal(cached.cached, true);
    assert.equal(cached.source, "cache");
    const removed = await cache.removeEngine("stockfish");
    assert.equal(removed.cached, false);
    assert.equal(events.filter((id) => id === "stockfish").length, 2);

    globalThis.fetch = async (url, init = {}) => {
      if (init.method === "HEAD") return { ok: true };
      const href = String(url);
      if (href.endsWith("/stockfish-19-lite-single.js")) {
        return blobResponse(100, "text/javascript");
      }
      return { ok: false, status: 503 };
    };
    const failed = await cache.saveEngine("stockfish");
    assert.equal(failed.ok, false, "kegagalan unduhan harus dilaporkan");
    assert.equal(stores.get(cache.ENGINE_CACHE_NAME).size, 0, "cache parsial harus dibersihkan");
    assert.equal(await db.getEngineMeta("stockfish"), null);
    assert.equal(events.filter((id) => id === "stockfish").length, 3);

    const heads = [];
    globalThis.fetch = async (url, init = {}) => {
      if (init.method === "HEAD") {
        heads.push(String(url));
        return { ok: true };
      }
      return { ok: false, status: 404 };
    };
    const fullStatus = await cache.getEngineCacheStatus("stockfish-full", { force: true });
    assert.equal(fullStatus.available, true);
    assert.equal(fullStatus.source, "local", "aset lokal Stockfish Full harus diutamakan");
    assert.ok(heads.some((url) => url.endsWith("/stockfish-19-single.wasm")));
    assert.equal(
      heads.some((url) => url.includes("unpkg.com")),
      false,
      "CDN tidak boleh diprobe bila aset lokal tersedia",
    );
    heads.length = 0;
    globalThis.fetch = async (url, init = {}) => {
      if (init.method === "HEAD") {
        heads.push(String(url));
        const href = String(url);
        return { ok: href.includes("unpkg.com") };
      }
      return { ok: false, status: 404 };
    };
    const remoteStatus = await cache.getEngineCacheStatus("stockfish-full", { force: true });
    assert.equal(remoteStatus.available, true);
    assert.equal(remoteStatus.source, "remote", "CDN menjadi cadangan bila aset lokal gagal");
    assert.ok(heads.some((url) => url.includes("unpkg.com/stockfish@19.0.2/")));
  } finally {
    if (realCaches === undefined) delete globalThis.caches;
    else globalThis.caches = realCaches;
    globalThis.fetch = realFetch;
    if (realDocument === undefined) delete globalThis.document;
    else globalThis.document = realDocument;
    if (realCustomEvent === undefined) delete globalThis.CustomEvent;
    else globalThis.CustomEvent = realCustomEvent;
  }
};

tests["full-local-direct-flow"] = async () => {
  const realCaches = globalThis.caches;
  const realFetch = globalThis.fetch;
  const requests = [];
  delete globalThis.caches;
  globalThis.fetch = async (url, init = {}) => {
    requests.push({ url: String(url), method: init.method || "GET" });
    if (init.method === "HEAD") return { ok: true };
    return { ok: false, status: 500 };
  };
  try {
    const status = await cache.getEngineCacheStatus("stockfish-full", { force: true });
    assert.equal(status.supported, false);
    assert.equal(status.cached, false);
    assert.equal(status.available, true, "aset lokal Full harus tersedia tanpa Cache Storage");
    assert.equal(status.source, "local");
    const progress = [];
    const prepared = await cache.ensureEngineCached("stockfish-full", {
      onProgress: (item) => progress.push(item),
    });
    assert.equal(prepared.ok, true, prepared.error);
    assert.equal(prepared.direct, true);
    assert.equal(prepared.status.source, "local");
    assert.equal(progress.length, 0, "tanpa Cache Storage tidak ada tahap simpan cache");
    assert.equal(requests.some((req) => req.method !== "HEAD"), false);
    assert.equal(requests.some((req) => req.url.includes("unpkg.com")), false);

    const stores = new Map();
    globalThis.caches = {
      async open(name) {
        if (!stores.has(name)) stores.set(name, new Map());
        const store = stores.get(name);
        return {
          async match(url) { return store.get(String(url)); },
          async put(url, response) { store.set(String(url), response); },
          async delete(url) { return store.delete(String(url)); },
        };
      },
    };
    requests.length = 0;
    globalThis.fetch = async (url, init = {}) => {
      requests.push({ url: String(url), method: init.method || "GET" });
      if (init.method === "HEAD") return { ok: true };
      return { ok: false, status: 503 };
    };
    const fallback = await cache.ensureEngineCached("stockfish-full");
    assert.equal(fallback.ok, true, "gagal mengisi cache lokal harus fallback ke server");
    assert.equal(fallback.direct, true);
    assert.ok(requests.some((req) => req.method !== "HEAD" && req.url.includes("/stockfish-19-single.js")));
    assert.equal(
      requests.some((req) => req.url.includes("unpkg.com")),
      false,
      "fallback remote tidak boleh dipakai tanpa persetujuan",
    );
  } finally {
    if (realCaches === undefined) delete globalThis.caches;
    else globalThis.caches = realCaches;
    globalThis.fetch = realFetch;
  }
};

tests["local-cache-first-fallback-flow"] = async () => {
  const realCaches = globalThis.caches;
  const realFetch = globalThis.fetch;
  const stores = new Map();
  const requests = [];
  const openCache = async (name) => {
    if (!stores.has(name)) stores.set(name, new Map());
    const store = stores.get(name);
    return {
      async match(url) { return store.get(String(url)); },
      async put(url, response) { store.set(String(url), response); },
      async delete(url) { return store.delete(String(url)); },
    };
  };
  const blobResponse = (size, type) => ({
    ok: true,
    status: 200,
    headers: { get: () => type },
    async blob() {
      return new Blob([new Uint8Array(size)], { type });
    },
  });
  globalThis.caches = { async open(name) { return openCache(name); } };
  globalThis.fetch = async (url, init = {}) => {
    requests.push({ url: String(url), method: init.method || "GET" });
    if (init.method === "HEAD") return { ok: true };
    const href = String(url);
    if (href.endsWith("/stockfish-19-lite-single.js")) {
      return blobResponse(100, "text/javascript");
    }
    if (href.endsWith("/stockfish-19-lite-single.wasm")) {
      return blobResponse(1874231, "application/wasm");
    }
    return { ok: false, status: 404 };
  };
  try {
    const first = await cache.ensureEngineCached("stockfish");
    assert.equal(first.ok, true, first.error);
    assert.equal(first.status.cached, true);
    assert.equal(first.status.source, "cache");
    assert.ok(requests.some((req) => req.url.endsWith("/stockfish-19-lite-single.js")));
    assert.ok(requests.some((req) => req.url.endsWith("/stockfish-19-lite-single.wasm")));

    requests.length = 0;
    const second = await cache.ensureEngineCached("stockfish");
    assert.equal(second.ok, true, second.error);
    assert.equal(second.status.cached, true);
    assert.equal(second.status.source, "cache");
    assert.equal(requests.length, 0, "cache hit tidak boleh menyentuh server");

    await cache.removeEngine("stockfish");
    requests.length = 0;
    const rebuilt = await cache.ensureEngineCached("stockfish");
    assert.equal(rebuilt.ok, true, rebuilt.error);
    assert.equal(rebuilt.status.cached, true, "cache kosong harus mengunduh ulang dari server");
    assert.ok(requests.some((req) => req.method !== "HEAD"));
  } finally {
    if (realCaches === undefined) delete globalThis.caches;
    else globalThis.caches = realCaches;
    globalThis.fetch = realFetch;
  }
};

tests["undo-flow"] = async () => {
  const undo = await import(pathToFileURL(path.join(JS, "undo.js")).href);
  const m = (color) => ({ color });
  assert.equal(undo.undoPliesForGame({ mode: "local", history: [] }), 0);
  assert.equal(undo.undoPliesForGame({ mode: "local", history: [m("w")] }), 1);
  assert.equal(undo.undoPliesForGame({ mode: "local", history: [m("w"), m("b")] }), 1);
  assert.equal(undo.undoPliesForGame({ mode: "online", history: [m("w")] }), 0);
  assert.equal(undo.undoPliesForGame({ mode: "local", history: [m("w")], isGameOver: true }), 0);
  assert.equal(undo.undoPliesForGame({ mode: "local", history: [m("w")], blocked: true }), 0);
  assert.equal(undo.undoPliesForGame({ mode: "ai", history: [m("w")], aiPlayerColor: "w" }), 1);
  assert.equal(undo.undoPliesForGame({ mode: "ai", history: [m("w"), m("b")], aiPlayerColor: "w" }), 2);
  assert.equal(undo.undoPliesForGame({ mode: "ai", history: [m("w")], aiPlayerColor: "b" }), 0);
  assert.equal(undo.undoPliesForGame({ mode: "ai", history: [m("w"), m("b")], aiPlayerColor: "b" }), 1);
  assert.equal(
    undo.undoPliesForGame({ mode: "ai", history: [m("w"), m("b"), m("w")], aiPlayerColor: "b" }),
    2,
  );

  const local = new engine.ChessGame();
  local.muteSounds = true;
  local.reset();
  local.executeMove(6, 4, 4, 4);
  let result = undo.applyUndo(local, 1);
  assert.equal(result.ok, true);
  assert.equal(local.history.length, 0);
  assert.equal(local.turn, "w");
  assert.equal(local.board[6][4]?.color, "w");
  assert.equal(local.board[4][4], null);

  local.executeMove(6, 4, 4, 4);
  local.executeMove(1, 4, 3, 4);
  assert.equal(local.turn, "w");
  result = undo.applyUndo(local, 1);
  assert.equal(result.ok, true);
  assert.equal(local.history.length, 1);
  assert.equal(local.turn, "b");

  const ep = new engine.ChessGame();
  ep.muteSounds = true;
  ep.reset();
  for (const [fr, fc, tr, tc] of [
    [6, 4, 4, 4],
    [1, 0, 2, 0],
    [4, 4, 3, 4],
    [1, 3, 3, 3],
    [3, 4, 2, 3],
    [2, 0, 3, 0],
  ]) {
    ep.executeMove(fr, fc, tr, tc);
  }
  result = undo.applyUndo(ep, 1);
  assert.equal(result.ok, true);
  assert.equal(ep.history.length, 5);
  assert.equal(ep.turn, "b");
  assert.equal(ep.board[2][3]?.color, "w");
  assert.equal(ep.board[3][3], null);
  assert.deepEqual(ep.captured.w, ["p"]);

  const ai = new engine.ChessGame();
  ai.muteSounds = true;
  ai.reset();
  ai.executeMove(6, 4, 4, 4);
  ai.executeMove(1, 4, 3, 4);
  const aiCount = undo.undoPliesForGame({
    mode: "ai",
    history: ai.history,
    aiPlayerColor: "w",
  });
  assert.equal(aiCount, 2);
  result = undo.applyUndo(ai, aiCount);
  assert.equal(result.ok, true);
  assert.equal(ai.history.length, 0);
  assert.equal(ai.turn, "w");

  const fs = require("node:fs");
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  assert.match(html, /id="btn-undo"/);
  assert.match(main, /import \{ undoPliesForGame, applyUndo \} from "\.\/undo\.js/);
  const undoFn = main.slice(
    main.indexOf("function undoLastMove()"),
    main.indexOf("function updateGameStatus(result)"),
  );
  assert.ok(undoFn.length > 0, "fungsi undoLastMove tidak ditemukan");
  assert.match(undoFn, /cancelPendingAi\(\)/);
  assert.doesNotMatch(undoFn, /scheduleAiMove\(/);
  assert.match(undoFn, /if \(game\.history\.length === 0\)/);
  assert.match(undoFn, /clearLastGame\(\)/);
  assert.match(main, /btn\.classList\.toggle\("hidden", online\)/);
};

tests["pgn-export-flow"] = async () => {
  const pgn = await import(pathToFileURL(path.join(JS, "pgn.js")).href);
  const local = {
    id: "abc-123",
    mode: "local",
    players: { w: 'Andi "A"', b: "Budi" },
    finishedAt: Date.UTC(2026, 11, 23, 10, 0, 0),
    moves: [
      { algebraic: "e4" },
      { algebraic: "e5" },
      { algebraic: "Nf3" },
    ],
    result: { status: "checkmate", winner: "w" },
  };
  const pgnText = pgn.gameToPgn(local);
  assert.match(pgnText, /\[Event "MEeL-Chess - Lawan Teman"\]/);
  assert.match(pgnText, /\[White "Andi \\"A\\""\]/);
  assert.match(pgnText, /\[Black "Budi"\]/);
  assert.match(pgnText, /\[Result "1-0"\]/);
  assert.match(pgnText, /1\. e4 e5 2\. Nf3 1-0/);

  const ai = {
    id: "ai-1",
    mode: "ai",
    playerColor: "b",
    aiModelUsed: "stockfish",
    difficulty: "expert",
    moves: [{ algebraic: "e4" }, { algebraic: "e5" }],
    result: { status: "resign", winner: "w" },
  };
  const aiPgn = pgn.gameToPgn(ai);
  assert.match(aiPgn, /\[Event "MEeL-Chess - Lawan Komputer"\]/);
  assert.match(aiPgn, /\[White "Stockfish \(Ahli\)"\]/);
  assert.match(aiPgn, /\[Black "Pemain"\]/);
  assert.match(aiPgn, /\[Result "1-0"\]/);
  assert.match(aiPgn, /1\. e4 e5 1-0/);

  const draw = pgn.gameToPgn({
    mode: "ai",
    playerColor: "w",
    aiModel: "meel",
    difficulty: "easy",
    moves: [],
    result: { status: "draw", reason: "Agreement" },
  });
  assert.match(draw, /\[White "Pemain"\]/);
  assert.match(draw, /\[Black "MEeL \(Mudah\)"\]/);
  assert.match(draw, /\[Result "1\/2-1\/2"\]/);
  assert.equal(pgn.pgnFilename(local), "meel-chess-abc-123.pgn");
  assert.equal(pgn.pgnFilename({ id: "bad id/!!" }), "meel-chess-badid.pgn");

  const fs = require("node:fs");
  const history = fs.readFileSync(path.join(JS, "history.js"), "utf8");
  assert.match(history, /from "\.\/pgn\.js/);
  assert.match(history, /textContent = "Ekspor PGN"/);
  assert.match(history, /URL\.createObjectURL\(blob\)/);
  assert.match(history, /download = pgnFilename\(game\)/);
};

tests["resign-local-ai-flow"] = () => {
  const fs = require("node:fs");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  assert.match(html, /id="btn-resign"/);
  assert.match(main, /const setupOpen =\s*!online &&/);
  assert.match(main, /: !game\.isGameOver && !setupOpen && game\.history\.length > 0;/);
  assert.match(main, /const resignColor = game\.gameMode === "ai" \? aiPlayerColor : game\.turn;/);
  assert.match(main, /const winner = resignColor === "w" \? "b" : "w";/);
  assert.match(main, /if \(game\.gameMode === "local"\) \{\s*const loserName/);
  assert.match(
    main,
    /cancelPendingAi\(\);\s*if \(wasThinking\) disposePlayEngine\(\);\s*game\.isGameOver = true;\s*updateGameStatus\(\{ status: "resign", winner \}\);/,
  );
};

tests["meel-upgrade-modes"] = async () => {
  const fs = require("node:fs");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  const constants = fs.readFileSync(path.join(DEFAULT_ENGINE_DIR, "constants.js"), "utf8");
  const boot = fs.readFileSync(path.join(ROOT, "arcade", "chess", "controller", "boot_config.php"), "utf8");
  const lastGame = fs.readFileSync(path.join(JS, "last-game.js"), "utf8");
  const history = fs.readFileSync(path.join(JS, "history.js"), "utf8");
  const pgn = fs.readFileSync(path.join(JS, "pgn.js"), "utf8");
  const i18n = fs.readFileSync(path.join(ROOT, "arcade", "assets", "js", "arcade-i18n.js"), "utf8");
  assert.match(main, /"expert-upgrade": "Expert Upgrade"/);
  assert.match(main, /"extreme-upgrade": "Extreme Upgrade"/);
  assert.doesNotMatch(main, /"expert-upgrade": "WASM 4 detik"/);
  assert.doesNotMatch(main, /"extreme-upgrade": "WASM 6 detik"/);
  assert.match(main, /import \{ getMeelWasmEngine, disposeMeelUpgradeEngine \} from "\.\/meel-wasm\.js/);
  assert.match(main, /const timeMs = level === "expert-upgrade" \? 4000 : 6000;/);
  assert.match(main, /upgrade \? 0 : delay/, "mode upgrade tidak boleh tertunda delay UI tambahan");
  assert.match(main, /async function findMeelWasmMove/);
  const levels = Array.from(html.matchAll(/data-level="([^"]+)"/g), (match) => match[1]);
  assert.deepEqual(levels, [
    "easy",
    "medium",
    "hard",
    "expert",
    "extreme",
    "expert-upgrade",
    "extreme-upgrade",
  ]);
  const upgradeGroup = html.indexOf('data-level-group="upgrade"');
  assert.ok(upgradeGroup > html.indexOf('data-level="extreme"'));
  assert.ok(html.indexOf('data-level="expert-upgrade"') > upgradeGroup);
  assert.match(html, /id="upgrade-mode-label"[^>]*>Mode Upgrade</);
  assert.match(html, /Lebih kuat dari level standar padanannya\./);
  assert.match(main, /\[data-level-group\]/);
  assert.match(i18n, /"Mode Upgrade": "Upgrade Mode"/);
  assert.match(i18n, /"Lebih kuat dari level standar padanannya\.": "Stronger than its standard counterpart\."/);
  assert.match(html, /data-level="expert-upgrade"[^>]*>Expert Upgrade/);
  assert.match(html, /data-level="extreme-upgrade"[^>]*>Extreme Upgrade/);
  assert.doesNotMatch(html, /WASM [46] detik/);
  assert.match(constants, /"expert-upgrade"/);
  assert.match(constants, /"extreme-upgrade"/);
  assert.match(boot, /'expert-upgrade'/);
  assert.match(boot, /'extreme-upgrade'/);
  assert.match(lastGame, /"expert-upgrade"/);
  assert.match(lastGame, /"extreme-upgrade"/);
  assert.match(history, /"expert-upgrade": "Ahli - Upgrade"/);
  assert.match(pgn, /"extreme-upgrade": "Berbahaya - Upgrade"/);
  assert.ok(fs.existsSync(path.join(MODEL_CHESS_DIR, "meel-upgrade", "engine.wasm.br")));
  assert.ok(fs.existsSync(path.join(MODEL_CHESS_DIR, "meel-upgrade", "worker.js")));
  assert.ok(fs.existsSync(path.join(DEFAULT_ENGINE_DIR, "engine.js")));
  assert.doesNotMatch(
    fs.readFileSync(path.join(MODEL_CHESS_DIR, "meel-upgrade", "worker.js"), "utf8"),
    /engine\.js/,
    "worker harus memuat engine.wasm langsung, bukan loader build engine.js",
  );
  const sw = fs.readFileSync(path.join(ROOT, "sw.js.php"), "utf8");
  assert.match(sw, /assets\/model-chess\/meel-upgrade/);
  assert.match(sw, /assets\/model-chess\/stockfish/);
  assert.match(sw, /engine\.wasm/);
  const ignore = fs.readFileSync(path.join(ROOT, ".gitignore"), "utf8");
  assert.match(ignore, /arcade\/chess\/assets\/model-chess\/meel-upgrade\/engine\.wasm$/m);
  assert.match(ignore, /arcade\/chess\/assets\/model-chess\/meel-upgrade\/engine\.js$/m);
  assert.match(ignore, /arcade\/chess\/assets\/wasm-src\/$/m);

  const realSelf = globalThis.self;
  const realFetch = globalThis.fetch;
  const messages = [];
  globalThis.self = { postMessage: (msg) => messages.push(msg), onmessage: null };
  globalThis.fetch = async (url) => {
    const raw = fs.readFileSync(path.join(MODEL_CHESS_DIR, "meel-upgrade", "engine.wasm.br"));
    const zlib = require("node:zlib");
    const bytes = zlib.brotliDecompressSync(raw);
    return {
      ok: true,
      status: 200,
      async arrayBuffer() {
        return bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength);
      },
    };
  };
  try {
    await import(pathToFileURL(path.join(MODEL_CHESS_DIR, "meel-upgrade", "worker.js")).href + "?v=20261224-4");
    await globalThis.self.onmessage({ data: { id: 1, type: "init" } });
    await globalThis.self.onmessage({
      data: {
        id: 2,
        type: "search",
        fen: "7k/8/8/3pP3/8/8/8/4K3 w - d6 0 1",
        depth: 3,
        timeMs: 500,
      },
    });
    assert.equal(messages[0]?.ok, true);
    assert.equal(messages[1]?.ok, true);
    assert.equal(messages[1]?.bestUci, "e5d6", "WASM harus memilih en passant");
    await globalThis.self.onmessage({
      data: {
        id: 3,
        type: "perft",
        fen: "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1",
        depth: 3,
      },
    });
    assert.equal(messages[2]?.ok, true);
    assert.equal(messages[2]?.nodes, 8902, "perft start depth 3 salah");
    await globalThis.self.onmessage({
      data: {
        id: 4,
        type: "search",
        fen: "bad fen",
        depth: 2,
        timeMs: 100,
      },
    });
    assert.equal(messages[3]?.ok, false, "FEN invalid harus ditolak");
    await globalThis.self.onmessage({
      data: {
        id: 5,
        type: "search",
        fen: "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1",
        historyFens: "bad fen",
        depth: 2,
        timeMs: 100,
      },
    });
    assert.equal(messages[4]?.ok, false, "history FEN invalid harus ditolak");
    await globalThis.self.onmessage({
      data: {
        id: 6,
        type: "search",
        fen: "7k/8/8/8/8/8/6q1/7K w - - 0 1",
        depth: 64,
        timeMs: 4000,
      },
    });
    assert.equal(messages[5]?.ok, true);
    assert.equal(messages[5]?.bestUci, "h1g2", "langkah tunggal legal harus langsung dipilih");
    assert.equal(messages[5]?.depth, 1);
    assert.ok(messages[5]?.elapsedMs < 1000, "langkah tunggal legal tidak boleh menghabiskan budget");
  } finally {
    if (realSelf === undefined) delete globalThis.self;
    else globalThis.self = realSelf;
    globalThis.fetch = realFetch;
  }
};

tests["meel-wasm-history-forwarding"] = async () => {
  const { MeelWasmEngine } = await import(
    pathToFileURL(path.join(JS, "meel-wasm.js")).href
  );
  const posted = [];
  const realWorker = globalThis.Worker;
  class FakeWorker {
    constructor(url, options) {
      this.url = url;
      this.options = options;
    }
    postMessage(message) {
      posted.push(message);
      const data =
        message.type === "init"
          ? { id: message.id, ok: true }
          : {
              id: message.id,
              ok: true,
              bestUci: "e2e4",
              depth: 1,
              score: 0,
              nodes: 1,
              elapsedMs: 1,
            };
      queueMicrotask(() => this.onmessage?.({ data }));
    }
    terminate() {}
  }
  globalThis.Worker = FakeWorker;
  try {
    const wasm = new MeelWasmEngine();
    await wasm.init();
    await wasm.analyze(
      {
        fen: "fen-now",
        turn: "w",
        historyFens: ["fen-0", "fen-now"],
        historyKeys: [11, 22],
      },
      { depth: 4, timeMs: 250 },
    );
    const search = posted.find((message) => message.type === "search");
    assert.equal(search.historyFens, "fen-0\nfen-now");
    assert.deepEqual(search.historyKeys, [11, 22]);
    wasm.dispose();
  } finally {
    if (realWorker === undefined) delete globalThis.Worker;
    else globalThis.Worker = realWorker;
  }
};

tests["no-engine-cache-ui"] = () => {
  const fs = require("node:fs");
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  const lens = fs.readFileSync(path.join(JS, "lens.js"), "utf8");
  const history = fs.readFileSync(path.join(JS, "history.js"), "utf8");
  const i18n = fs.readFileSync(path.join(ROOT, "arcade", "assets", "js", "arcade-i18n.js"), "utf8");
  assert.doesNotMatch(
    html,
    /id="btn-engine-cache|id="engine-cache|Mesin Ulasan|Cache lokal|Simpan ke cache|Unduh &amp; simpan/,
  );
  assert.match(html, /Riwayat dan pengaturan hanya disimpan di browser ini/);
  assert.doesNotMatch(
    history,
    /btn-engine-cache|engine-cache-status|refreshCacheControl|saveEngine|removeEngine|getEngineCacheStatus/,
  );
  assert.doesNotMatch(main, /Muat Stockfish Full\?|lalu disimpan di cache browser/);
  assert.doesNotMatch(lens, /Muat Stockfish Full\?|lalu disimpan di cache browser/);
  assert.match(main, /if \(!status\.cached && status\.source === "remote"\)/);
  assert.match(lens, /if \(!status\.cached && status\.source === "remote"\)/);
  assert.match(i18n, /"Unduh Stockfish Full\?": "Download Stockfish Full\?"/);
  assert.match(
    i18n,
    /"Stockfish Full \(\{size\}\) akan diunduh on-demand melalui CDN\.": "Stockfish Full \(\{size\}\) will be downloaded on-demand via the CDN\."/,
  );
  assert.doesNotMatch(
    i18n,
    /Cache lokal|Mesin Ulasan|Simpan ke cache|Unduh & simpan|simpan ke cache browser|Muat Stockfish Full|Tersedia via unduhan on-demand/,
  );
};

tests["load-last-game-blocked-after-game-over"] = () => {
  const fs = require("node:fs");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  assert.match(main, /isResumableLastGame,\s*loadLastGame,/);
  assert.match(
    main,
    /const available =\s*game\.gameMode !== "online" &&\s*!game\.isGameOver &&\s*isResumableLastGame\(lastGameSnapshot\);/,
  );
  assert.match(
    main,
    /function restoreLastGame\(snapshot\) \{\s*if \(!snapshot \|\| game\.gameMode === "online" \|\| !isResumableLastGame\(snapshot\)\)/,
  );
  assert.match(
    main,
    /btnLoadLastGame\.addEventListener\("click", \(\) => \{\s*if \(game\.gameMode === "online" \|\| game\.isGameOver\) return;[\s\S]*?if \(!isResumableLastGame\(snapshot\)\)/,
  );
  assert.match(
    main,
    /game\.isGameOver = true;\s*refreshLoadLastGameButton\(\);/,
  );
};

tests["custom-select-accessibility"] = async () => {
  const ui = await import(pathToFileURL(path.join(JS, "ui-select.js")).href);
  const realDocument = globalThis.document;
  const realEvent = globalThis.Event;
  if (typeof globalThis.Event !== "function") {
    globalThis.Event = class Event {
      constructor(type, init = {}) {
        this.type = type;
        this.bubbles = init.bubbles === true;
      }
    };
  }
  class FakeClassList {
    constructor() {
      this.values = new Set();
    }
    add(...names) {
      names.forEach((name) => this.values.add(name));
    }
    remove(...names) {
      names.forEach((name) => this.values.delete(name));
    }
    toggle(name, force) {
      const on = force === undefined ? !this.values.has(name) : !!force;
      if (on) this.values.add(name);
      else this.values.delete(name);
      return on;
    }
    contains(name) {
      return this.values.has(name);
    }
  }
  class FakeElement {
    constructor(tag) {
      this.tagName = tag.toUpperCase();
      this.children = [];
      this.parentNode = null;
      this.attributes = new Map();
      this.listeners = new Map();
      this.classList = new FakeClassList();
      this.dataset = {};
      this.style = {};
      this.disabled = false;
      this.tabIndex = 0;
      this._text = "";
      this._html = "";
    }
    get textContent() {
      return this._text;
    }
    set textContent(value) {
      this._text = String(value);
    }
    set innerHTML(value) {
      this._html = String(value);
      this.children = [];
    }
    appendChild(child) {
      child.parentNode = this;
      this.children.push(child);
      return child;
    }
    insertBefore(child, reference) {
      child.parentNode = this;
      const index = this.children.indexOf(reference);
      if (index < 0) this.children.push(child);
      else this.children.splice(index, 0, child);
      return child;
    }
    append(...nodes) {
      nodes.forEach((node) => this.appendChild(node));
    }
    setAttribute(name, value) {
      this.attributes.set(name, String(value));
      if (name === "id") this.id = String(value);
    }
    getAttribute(name) {
      return this.attributes.has(name) ? this.attributes.get(name) : null;
    }
    addEventListener(type, handler) {
      if (!this.listeners.has(type)) this.listeners.set(type, []);
      this.listeners.get(type).push(handler);
    }
    dispatchEvent(event) {
      for (const handler of [...(this.listeners.get(event.type) || [])]) handler(event);
    }
    focus() {
      if (globalThis.document) globalThis.document.activeElement = this;
    }
    contains(node) {
      let current = node;
      while (current) {
        if (current === this) return true;
        current = current.parentNode;
      }
      return false;
    }
  }
  class FakeSelect extends FakeElement {
    constructor(options) {
      super("select");
      this._options = options;
      this._selectedIndex = Math.max(0, options.findIndex((option) => option.selected));
      this._value = this._options[this._selectedIndex]?.value || "";
    }
    get options() {
      return this._options;
    }
    get selectedIndex() {
      return this._selectedIndex;
    }
    set selectedIndex(index) {
      if (index >= 0 && index < this._options.length) {
        this._selectedIndex = index;
        this._value = this._options[index].value;
      } else {
        this._selectedIndex = -1;
        this._value = "";
      }
    }
    get value() {
      return this._value;
    }
    set value(value) {
      const index = this._options.findIndex((option) => option.value === String(value));
      if (index >= 0) {
        this._selectedIndex = index;
        this._value = String(value);
      }
    }
  }
  globalThis.document = {
    activeElement: null,
    createElement(tag) {
      return new FakeElement(tag);
    },
    addEventListener() {},
  };
  try {
    const parent = new FakeElement("div");
    const select = new FakeSelect([
      { value: "stockfish", textContent: "Stockfish Lite", selected: true },
      { value: "stockfish-full", textContent: "Stockfish", disabled: true },
      { value: "meel", label: "MEeL-Chess" },
    ]);
    parent.appendChild(select);
    const controller = ui.enhanceSelect(select, { label: "Engine ulasan" });
    assert.ok(controller && controller.trigger && controller.menu);
    assert.equal(select.parentNode, controller.wrapper);
    assert.equal(controller.wrapper.parentNode, parent);
    assert.equal(select.classList.contains("meel-select__native"), true);
    assert.equal(select.getAttribute("aria-hidden"), "true");
    assert.equal(select.tabIndex, -1);
    assert.equal(controller.trigger.getAttribute("aria-haspopup"), "listbox");
    assert.equal(controller.trigger.getAttribute("aria-controls"), controller.menu.id);
    assert.equal(controller.trigger.getAttribute("aria-expanded"), "false");
    assert.equal(controller.trigger.getAttribute("aria-label"), "Engine ulasan: Stockfish Lite");
    assert.equal(controller.menu.getAttribute("role"), "listbox");
    const optionButtons = controller.menu.children;
    assert.equal(optionButtons.length, 3);
    assert.equal(optionButtons[0].getAttribute("role"), "option");
    assert.equal(optionButtons[0].getAttribute("aria-selected"), "true");
    assert.equal(optionButtons[1].disabled, true);
    assert.equal(optionButtons[1].getAttribute("aria-disabled"), "true");
    assert.equal(optionButtons[2].className, "meel-select__option");

    select._options[0].textContent = "Lite baru";
    ui.syncSelect(select);
    assert.equal(controller.menu.children[0].children[0].textContent, "Lite baru");
    assert.equal(controller.trigger.getAttribute("aria-label"), "Engine ulasan: Lite baru");

    controller.trigger.dispatchEvent({ type: "click" });
    assert.equal(controller.menu.classList.contains("hidden"), false);
    assert.equal(controller.trigger.getAttribute("aria-expanded"), "true");
    assert.equal(globalThis.document.activeElement, controller.menu.children[0]);
    controller.menu.dispatchEvent({
      type: "keydown",
      key: "ArrowDown",
      preventDefault() {},
      stopPropagation() {},
    });
    assert.equal(
      globalThis.document.activeElement,
      controller.menu.children[2],
      "navigasi panah harus melewati opsi nonaktif",
    );
    controller.menu.children[2].dispatchEvent({
      type: "click",
      preventDefault() {},
    });
    assert.equal(select.value, "meel");
    assert.equal(controller.trigger.getAttribute("aria-label"), "Engine ulasan: MEeL-Chess");
    assert.equal(controller.menu.classList.contains("hidden"), true);
    assert.equal(controller.trigger.getAttribute("aria-expanded"), "false");
    assert.equal(globalThis.document.activeElement, controller.trigger);
    assert.equal(ui.enhanceSelect(select, { label: "Engine ulasan" }), controller);

    select.disabled = true;
    controller.refresh();
    assert.equal(controller.trigger.disabled, true);
    controller.trigger.dispatchEvent({ type: "click" });
    assert.equal(controller.menu.classList.contains("hidden"), true);
    select.disabled = false;
    controller.refresh();
    assert.equal(controller.trigger.disabled, false);
  } finally {
    if (realDocument === undefined) delete globalThis.document;
    else globalThis.document = realDocument;
    if (realEvent === undefined) delete globalThis.Event;
    else globalThis.Event = realEvent;
  }
};

tests["bot-model-and-review-engines"] = async () => {
  const engines = await import(pathToFileURL(path.join(JS, "lens-engines.js")).href);
  const ids = engines.listReviewEngines().map((engine) => engine.id);
  assert.deepEqual(ids, ["stockfish", "stockfish-full", "meel", "meel-upgrade"]);
  const full = engines.createReviewEngine("stockfish-full");
  assert.equal(full.id, "stockfish-full");
  assert.equal(full.label, "Stockfish");
  assert.match(full.workerUrl.href, /stockfish-19-single\.js$/);
  const lite = engines.createReviewEngine("stockfish");
  assert.equal(lite.id, "stockfish");
  assert.equal(lite.label, "Stockfish Lite");
  assert.match(lite.workerUrl.href, /stockfish-19-lite-single\.js$/);
  const upgrade = engines.createReviewEngine("meel-upgrade");
  assert.equal(upgrade.id, "meel-upgrade");
  assert.equal(upgrade.label, "MEeL-upgrade");
  const calls = [];
  upgrade.engine = {
    async analyze(position, options) {
      calls.push({ position, options });
      return position.turn === "w"
        ? { bestUci: "e2e4", depth: 7, score: 42, nodes: 123, elapsedMs: 5 }
        : { bestUci: "e7e5", depth: 8, score: 29997, nodes: 456, elapsedMs: 6 };
    },
    dispose() {
      calls.push("dispose");
    },
  };
  const white = await upgrade.analyze(
    { fen: "fen-w", turn: "w" },
    { timeMs: 600, depth: 64 },
  );
  assert.equal(white.engine, "meel-upgrade");
  assert.equal(white.bestUci, "e2e4");
  assert.deepEqual(white.lines[0].score, { cp: 42, mate: null });
  assert.equal(calls[0].options.timeMs, 600);
  assert.equal(calls[0].options.depth, 64);
  const black = await upgrade.analyze(
    { fen: "fen-b", turn: "b" },
    { timeMs: 1200, depth: 64 },
  );
  assert.equal(black.bestUci, "e7e5");
  assert.deepEqual(black.lines[0].score, { cp: null, mate: -2 });
  upgrade.dispose();
  assert.ok(calls.includes("dispose"));
};

tests["last-game-localstorage"] = async () => {
  const lastGame = await import(pathToFileURL(path.join(JS, "last-game.js")).href);
  const values = new Map();
  const realStorage = globalThis.localStorage;
  globalThis.localStorage = {
    getItem: (key) => (values.has(key) ? values.get(key) : null),
    setItem: (key, value) => values.set(key, String(value)),
    removeItem: (key) => values.delete(key),
  };
  try {
    assert.equal(lastGame.loadLastGame(), null);
    const snapshot = {
      id: "game-1",
      startedAt: 100,
      saved: false,
      learn: true,
      mode: "ai",
      moves: [{ from: { r: 6, c: 4 }, to: { r: 4, c: 4 }, promotedPieceType: null }],
      result: null,
      ai: {
        model: "stockfish",
        difficulty: "expert",
        color: "w",
        usedModel: "stockfish-lite",
        fallbackModel: "stockfish-lite",
      },
      localFlipped: false,
      manualFlipped: true,
    };
    assert.equal(lastGame.saveLastGame(snapshot), true);
    const loaded = lastGame.loadLastGame();
    assert.equal(loaded.id, "game-1");
    assert.equal(loaded.mode, "ai");
    assert.equal(loaded.saved, false);
    assert.equal(loaded.learn, true);
    assert.equal(loaded.moves.length, 1);
    assert.deepEqual(loaded.moves[0], snapshot.moves[0]);
    assert.equal(loaded.ai.usedModel, "stockfish-lite");
    assert.equal(loaded.manualFlipped, true);
    assert.ok(loaded.savedAt > 0);
    assert.equal(lastGame.isResumableLastGame(loaded), true);
    assert.equal(lastGame.isResumableLastGame(null), false);
    const localSnapshot = {
      ...snapshot,
      id: "local-1",
      mode: "local",
      players: { w: "  Andi   Saputra ", b: "Budi" },
      result: { status: "stalemate", side: "w" },
    };
    assert.equal(lastGame.saveLastGame(localSnapshot), true);
    const loadedLocal = lastGame.loadLastGame();
    assert.deepEqual(loadedLocal.players, { w: "Andi Saputra", b: "Budi" });
    assert.equal(loadedLocal.result.side, "w");
    assert.equal(loadedLocal.ai, null);
    assert.equal(lastGame.isResumableLastGame(loadedLocal), false);
    const resignedSnapshot = {
      ...localSnapshot,
      id: "local-resign",
      result: { status: "resign", winner: "w" },
    };
    assert.equal(lastGame.saveLastGame(resignedSnapshot), true);
    const loadedResign = lastGame.loadLastGame();
    assert.equal(loadedResign.result.status, "resign");
    assert.equal(loadedResign.result.winner, "w");
    assert.equal(lastGame.isResumableLastGame(loadedResign), false);
    values.set(lastGame.LAST_GAME_KEY, "{invalid");
    assert.equal(lastGame.loadLastGame(), null);
    assert.equal(values.has(lastGame.LAST_GAME_KEY), false);
    globalThis.localStorage = {
      getItem: () => null,
      setItem: () => {
        throw new Error("quota");
      },
      removeItem: () => {},
    };
    assert.equal(lastGame.saveLastGame(snapshot), false);
  } finally {
    if (realStorage === undefined) delete globalThis.localStorage;
    else globalThis.localStorage = realStorage;
  }
};

tests["learn-fallback-flow"] = async () => {
  const learn = await import(pathToFileURL(path.join(JS, "learn.js")).href);
  const realFetch = globalThis.fetch;
  globalThis.fetch = async () => {
    throw new Error("offline");
  };
  try {
    const states = [];
    learn.initLearn((state) => states.push(state));
    const game = new engine.ChessGame();
    game.muteSounds = true;
    learn.startLearn(game);
    for (let i = 0; i < 80; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.status === "ready") break;
    }
    assert.equal(states.at(-1)?.engine, "meel");
    assert.equal(states.at(-1)?.status, "ready");
    assert.equal("suggestion" in states.at(-1), false);
    game.executeMove(6, 4, 4, 4);
    learn.onLearnMove(game);
    game.executeMove(1, 4, 3, 4);
    learn.onLearnMove(game);
    for (let i = 0; i < 120; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.lastReview) break;
    }
    assert.ok(states.at(-1)?.lastReview?.label);
    const review = learn.getLearnReview("g1");
    assert.equal(review.status, "complete");
    assert.equal(Object.keys(review.analysis).length, 3);
    assert.equal(Object.keys(review.reviews).length, 2);
    assert.equal(review.engine, "meel");
    assert.equal(learn.hasLearnData(), true);
    const beforeActiveResume = states.length;
    learn.resumeLearn(game);
    assert.equal(states.length, beforeActiveResume, "resume saat aktif tidak boleh mengulang analisis");
    learn.pauseLearn();
    assert.equal(learn.isLearnActive(), false);
    learn.resumeLearn(game);
    assert.equal(learn.isLearnActive(), true);
    for (let i = 0; i < 80; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.status === "ready") break;
    }
    assert.equal(states.at(-1)?.status, "ready");
    learn.clearLearn();
    assert.equal(learn.hasLearnData(), false);
    assert.equal(learn.getLearnReview("g1"), null);
  } finally {
    globalThis.fetch = realFetch;
  }
};

tests["learn-engine-selection"] = async () => {
  const learn = await import(pathToFileURL(path.join(JS, "learn.js")).href);
  const realFetch = globalThis.fetch;
  globalThis.fetch = async () => {
    throw new Error("offline");
  };
  try {
    const states = [];
    learn.initLearn((state) => states.push(state));
    const game = new engine.ChessGame();
    game.muteSounds = true;
    learn.startLearn(game, { engineId: "meel" });
    for (let i = 0; i < 80; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.status === "ready") break;
    }
    assert.equal(states.at(-1)?.engine, "meel", "engine MEeL-Chess harus dipakai saat dipilih");
    assert.equal(states.at(-1)?.preferredEngine, "meel");
    assert.equal(states.at(-1)?.fallback, false);
    game.executeMove(6, 4, 4, 4);
    learn.onLearnMove(game);
    game.executeMove(1, 4, 3, 4);
    learn.onLearnMove(game);
    for (let i = 0; i < 120; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.lastReview) break;
    }
    const review = learn.getLearnReview("g-meel");
    assert.equal(review.engine, "meel");
    assert.ok(review.reviews[0]);
    learn.clearLearn();

    learn.startLearn(game, { engineId: "stockfish-full" });
    for (let i = 0; i < 100; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.status === "ready") break;
    }
    assert.equal(states.at(-1)?.preferredEngine, "stockfish-full");
    assert.equal(states.at(-1)?.engine, "meel", "rantai fallback Full harus sampai MEeL");
    assert.equal(states.at(-1)?.fallback, true);
    learn.clearLearn();

    learn.startLearn(game, { engineId: "meel-upgrade" });
    for (let i = 0; i < 100; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.status === "ready") break;
    }
    assert.equal(states.at(-1)?.preferredEngine, "meel-upgrade");
    assert.equal(states.at(-1)?.engine, "meel", "rantai fallback Upgrade harus sampai MEeL");
    assert.equal(states.at(-1)?.fallback, true);
    learn.clearLearn();
  } finally {
    globalThis.fetch = realFetch;
  }
};

tests["learn-engine-ui-contract"] = () => {
  const fs = require("node:fs");
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  const css = fs.readFileSync(path.join(ROOT, "arcade", "chess", "assets", "css", "chess.css"), "utf8");
  const i18n = fs.readFileSync(path.join(ROOT, "arcade", "assets", "js", "arcade-i18n.js"), "utf8");
  assert.match(html, /<select id="learn-engine-select"/);
  assert.match(html, /<option value="stockfish" selected>Stockfish Lite<\/option>/);
  assert.match(html, /<option value="stockfish-full">Stockfish<\/option>/);
  assert.match(html, /<option value="meel">MEeL-Chess<\/option>/);
  assert.match(html, /<option value="meel-upgrade">MEeL-upgrade<\/option>/);
  assert.match(main, /enhanceSelect\(select, \{ label: "Model Belajar" \}\)/);
  assert.match(main, /startLearn\(game, \{[\s\S]*?engineId,/);
  assert.match(main, /setSetting\("learn\.engine", learnEngine\)/);
  assert.match(main, /getSetting\("learn\.engine", "stockfish"\)/);
  assert.match(css, /\.learn-engine-field/);
  assert.match(i18n, /"Model Belajar": "Learn Model"/);
};

tests["learn-ai-human-only"] = async () => {
  const learn = await import(pathToFileURL(path.join(JS, "learn.js")).href);
  const realFetch = globalThis.fetch;
  globalThis.fetch = async () => {
    throw new Error("offline");
  };
  try {
    const states = [];
    learn.initLearn((state) => states.push(state));
    const game = new engine.ChessGame();
    game.muteSounds = true;
    game.gameMode = "ai";
    learn.startLearn(game, { humanColor: "w" });
    for (let i = 0; i < 120; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (states.at(-1)?.status === "ready") break;
    }
    assert.equal(states.at(-1)?.status, "ready");
    game.executeMove(6, 4, 4, 4);
    learn.onLearnMove(game);
    game.executeMove(1, 4, 3, 4);
    learn.onLearnMove(game);
    for (let i = 0; i < 120; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      if (learn.getLearnReview("g-ai")?.analysis?.[2]) break;
    }
    assert.ok(
      learn.getLearnReview("g-ai")?.analysis?.[2],
      "posisi setelah langkah AI harus dianalisis lebih awal",
    );
    assert.equal(learn.getLearnReview("g-ai")?.reviews?.[1], undefined);
    game.executeMove(7, 6, 5, 5);
    learn.onLearnMove(game);
    for (let i = 0; i < 240; i++) {
      await new Promise((resolve) => setTimeout(resolve, 25));
      const review = learn.getLearnReview("g-ai");
      if (review?.reviews?.[2] && review?.reviews?.[0]) break;
    }
    const review = learn.getLearnReview("g-ai");
    assert.equal(review.status, "complete");
    assert.deepEqual(Object.keys(review.reviews).sort(), ["0", "2"]);
    assert.equal(review.reviews[0].turn, "w");
    assert.equal(review.reviews[2].turn, "w");
    assert.equal(review.reviews[1], undefined);
    assert.ok(review.analysis[0] && review.analysis[1] && review.analysis[2] && review.analysis[3]);
    assert.equal("suggestion" in states.at(-1), false);
    assert.equal(states.at(-1)?.reviewedMove?.color, "w");
    assert.equal(states.at(-1)?.lastReview?.turn, "w");
    learn.clearLearn();
  } finally {
    globalThis.fetch = realFetch;
  }
};

tests["learn-card-below-history"] = () => {
  const fs = require("node:fs");
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  const css = fs.readFileSync(path.join(ROOT, "arcade", "chess", "assets", "css", "chess.css"), "utf8");
  const navStart = html.indexOf('id="nav-panel"');
  const navEnd = html.indexOf("</aside>", navStart);
  const historyIdx = html.indexOf("chess-history-card");
  const historyTitleIdx = html.indexOf("Riwayat Langkah");
  const learnIdx = html.indexOf('id="learn-card"');
  const actionsIdx = html.indexOf('id="game-actions-card"');
  assert.ok(learnIdx > navEnd, "kartu Belajar tidak boleh berada di panel navigasi");
  assert.ok(historyIdx > 0 && learnIdx > historyIdx && learnIdx > historyTitleIdx, "kartu Belajar harus berada di bawah Riwayat Langkah");
  assert.ok(actionsIdx > learnIdx, "kartu Belajar harus tepat di bawah Riwayat Langkah sebelum kartu aksi");
  assert.equal(html.includes('id="learn-nav-slot"'), false);
  assert.equal(html.includes('id="learn-history-slot"'), false);
  assert.equal(main.includes("syncLearnCardPlacement"), false, "penempatan Learn tidak boleh bergantung pada lebar layar");
  assert.equal(css.includes(".learn-slot"), false);
};

tests["result-labels-and-local-names"] = async () => {
  const fmt = await import(pathToFileURL(path.join(JS, "result-format.js")).href);
  const fs = require("node:fs");
  assert.equal(fmt.normalizePlayerName("  Andi   Saputra  ", "X"), "Andi Saputra");
  assert.equal(fmt.normalizePlayerName("   ", "Pemain 1"), "Pemain 1");
  assert.equal(fmt.formatGameResult(null), "Selesai");
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "w" }, { mode: "ai", playerColor: "w" }),
    "pemain menang sebagai putih",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "b" }, { mode: "ai", playerColor: "w" }),
    "bot menang sebagai hitam",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "b" }, { mode: "ai", playerColor: "b" }),
    "pemain menang sebagai hitam",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "w" }, { mode: "ai", playerColor: "b" }),
    "bot menang sebagai putih",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "w" }, { mode: "ai", aiColor: "w" }),
    "pemain menang sebagai putih",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "b" }, { mode: "ai", aiColor: "w" }),
    "bot menang sebagai hitam",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "b" }, { mode: "ai", aiColor: "b" }),
    "pemain menang sebagai hitam",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "w" }, { mode: "ai", aiColor: "b" }),
    "bot menang sebagai putih",
  );
  assert.equal(
    fmt.formatGameResult({ status: "checkmate", winner: "w" }, { mode: "ai" }),
    "putih menang",
  );
  const review = { summary: { accuracy: { w: 92.9, b: 71.2 } } };
  assert.equal(
    fmt.humanAccuracyForGame({ mode: "ai", playerColor: "w" }, review),
    92.9,
  );
  assert.equal(
    fmt.humanAccuracyForGame({ mode: "ai", playerColor: "b" }, review),
    71.2,
  );
  assert.equal(
    fmt.humanAccuracyForGame({ mode: "ai", aiColor: "w" }, review),
    92.9,
  );
  assert.equal(
    fmt.humanAccuracyForGame({ mode: "local", players: { w: "Andi", b: "Budi" } }, review),
    null,
  );
  assert.equal(fmt.humanAccuracyForGame({ mode: "ai" }, review), null);
  assert.equal(
    fmt.formatGameResult(
      { status: "checkmate", winner: "w" },
      { mode: "local", players: { w: "Andi", b: "Budi" } },
    ),
    "Andi menang sebagai putih",
  );
  assert.equal(
    fmt.formatGameResult(
      { status: "checkmate", winner: "b" },
      { mode: "local", players: { w: "Andi", b: "Budi" } },
    ),
    "Budi menang sebagai hitam",
  );
  assert.equal(
    fmt.formatGameResult({ status: "draw", reason: "Threefold repetition" }, { mode: "ai" }),
    "permainan seri · 3 langkah berulang",
  );
  assert.equal(
    fmt.formatGameResult({ status: "draw", reason: "Insufficient material" }, { mode: "local" }),
    "permainan seri · kehabisan bidak",
  );
  assert.equal(
    fmt.formatGameResult(
      { status: "stalemate" },
      { mode: "ai", finalFen: "8/8/8/8/8/8/8/K6k b - - 0 1" },
    ),
    "permainan seri · tidak ada langkah legal (hitam)",
  );
  assert.equal(
    fmt.formatGameResult(
      { status: "stalemate", side: "w" },
      { mode: "local" },
    ),
    "permainan seri · tidak ada langkah legal (putih)",
  );
  const html = fs.readFileSync(path.join(ROOT, "arcade", "chess", "index.php"), "utf8");
  const main = fs.readFileSync(path.join(JS, "main.js"), "utf8");
  const history = fs.readFileSync(path.join(JS, "history.js"), "utf8");
  const css = fs.readFileSync(path.join(ROOT, "arcade", "chess", "assets", "css", "chess.css"), "utf8");
  assert.match(html, /id="local-setup-overlay"/);
  assert.match(html, /id="local-setup-form"/);
  assert.match(html, /id="local-white-name"/);
  assert.match(html, /id="local-black-name"/);
  assert.match(html, /id="btn-start-local"/);
  assert.ok(
    html.indexOf('id="local-setup-overlay"') > html.indexOf('id="board-area"') &&
      html.indexOf('id="local-setup-overlay"') < html.indexOf('id="player-strip-white"'),
    "card nama harus berada di atas papan",
  );
  assert.match(main, /playerColor: game\.gameMode === "ai" \? aiPlayerColor : null/);
  assert.equal(main.includes('aiColor: game.gameMode === "ai"'), false);
  assert.match(main, /function showLocalSetup\(\)/);
  assert.match(main, /function startLocalGameFromSetup\(\)/);
  assert.match(main, /localSetupForm\.addEventListener\("submit"/);
  assert.match(main, /options\.localSetup !== false/);
  assert.match(main, /players:\s*game\.gameMode === "local"/);
  assert.match(main, /whiteName\.innerText = whiteTitle/);
  assert.match(main, /blackName\.innerText = blackTitle/);
  assert.match(history, /formatGameResult\(result, game\)/);
  assert.match(history, /humanAccuracyForGame\(game, review\)/);
  assert.match(history, /accuracyParts\(game, review\)/);
  assert.match(history, /game\.players\?\.w/);
  assert.match(css, /\.chess-input/);
};

(async () => {
  const dbModule = await import(pathToFileURL(path.join(JS, "chess-db.js")).href);
  const cacheModule = await import(pathToFileURL(path.join(JS, "engine-cache.js")).href);
  const engineModule = await import(
    pathToFileURL(path.join(DEFAULT_ENGINE_DIR, "engine.js")).href
  );
  await engineModule.loadAi();
  db = dbModule;
  cache = cacheModule;
  engine = engineModule;
  const results = [];
  for (const [name, test] of Object.entries(tests)) {
    try {
      await test();
      results.push({ name, ok: true });
      console.log("PASS " + name);
    } catch (error) {
      results.push({ name, ok: false, detail: error.message });
      console.log("FAIL " + name + ": " + error.message);
    }
  }
  const pass = results.filter((r) => r.ok).length;
  console.log(JSON.stringify({ pass, fail: results.length - pass, results }));
  process.exit(pass === results.length ? 0 : 1);
})();
