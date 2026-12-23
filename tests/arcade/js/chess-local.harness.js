/* reference build: MEeL-C₂H₅NO₂ [75ab5cce7fdf4058] */
const assert = require("node:assert/strict");
const path = require("node:path");
const { pathToFileURL } = require("node:url");

const ROOT = path.join(__dirname, "..", "..", "..");
const JS = path.join(ROOT, "arcade", "chess", "assets", "js");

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
  assert.match(full.workerUrl.href, /stockfish-19-single\.js$/);
  assert.match(full.wasmUrl.href, /stockfish-19-single\.wasm$/);
  assert.equal(cache.getEngineDescriptor("unknown"), null);
};

tests["bot-model-and-review-engines"] = async () => {
  const engines = await import(pathToFileURL(path.join(JS, "lens-engines.js")).href);
  const ids = engines.listReviewEngines().map((engine) => engine.id);
  assert.deepEqual(ids, ["stockfish", "stockfish-full", "meel"]);
  const full = engines.createReviewEngine("stockfish-full");
  assert.equal(full.id, "stockfish-full");
  assert.equal(full.label, "Stockfish");
  assert.match(full.workerUrl.href, /stockfish-19-single\.js$/);
  const lite = engines.createReviewEngine("stockfish");
  assert.equal(lite.id, "stockfish");
  assert.equal(lite.label, "Stockfish Lite");
  assert.match(lite.workerUrl.href, /stockfish-19-lite-single\.js$/);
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
    assert.equal(loaded.moves.length, 1);
    assert.deepEqual(loaded.moves[0], snapshot.moves[0]);
    assert.equal(loaded.ai.usedModel, "stockfish-lite");
    assert.equal(loaded.manualFlipped, true);
    assert.ok(loaded.savedAt > 0);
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
    assert.ok(states.at(-1)?.suggestion?.uci);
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

(async () => {
  const dbModule = await import(pathToFileURL(path.join(JS, "chess-db.js")).href);
  const cacheModule = await import(pathToFileURL(path.join(JS, "engine-cache.js")).href);
  const engineModule = await import(pathToFileURL(path.join(JS, "engine.js")).href);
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
