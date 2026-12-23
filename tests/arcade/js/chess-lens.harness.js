/* reference build: MEeL-C₂H₅NO₂ [4ed772c7878e0333] */
const assert = require("node:assert/strict");
const path = require("node:path");
const { pathToFileURL } = require("node:url");

const ROOT = path.join(__dirname, "..", "..", "..");
const MODULE = path.join(ROOT, "arcade", "chess", "assets", "js", "lens-analysis.js");

let lens;

const tests = {};
tests["win-percentage"] = () => {
  assert.equal(lens.cpToWinPct(0), 50, "cp 0 bukan 50%");
  assert.ok(lens.cpToWinPct(100) > 50, "cp positif tidak menaikkan peluang");
  assert.ok(lens.cpToWinPct(-100) < 50, "cp negatif tidak menurunkan peluang");
  assert.equal(lens.scoreToWinPct({ mate: 2 }), 100, "mate positif bukan 100%");
  assert.equal(lens.scoreToWinPct({ mate: -2 }), 0, "mate negatif bukan 0%");
};

tests["accuracy-formula"] = () => {
  assert.equal(lens.winLossToAccuracy(0), 100, "loss 0 bukan 100");
  const small = lens.winLossToAccuracy(2);
  const large = lens.winLossToAccuracy(20);
  assert.ok(small > large, "loss besar tidak menurunkan akurasi");
  assert.ok(small >= 0 && small <= 100, "akurasi kecil di luar 0..100");
  assert.equal(lens.winLossToAccuracy(1000), 0, "akurasi ekstrem tidak di-clamp ke 0");
  assert.equal(lens.winLossToAccuracy(NaN), null, "loss NaN tidak menghasilkan null");
};

tests["classify-forced"] = () => {
  const review = lens.classifyMove({
    turn: "w",
    isForced: true,
    playedUci: "e2e4",
    bestUci: "e2e4",
    before: { cp: 0, mate: null },
    after: { cp: 0, mate: null },
  });
  assert.equal(review.key, "forced", "langkah terpaksa tidak diklasifikasi forced");
  assert.equal(review.accuracy, 100, "langkah terpaksa bukan akurasi 100");
};

tests["classify-best-and-gap"] = () => {
  const best = lens.classifyMove({
    turn: "w",
    playedUci: "e2e4",
    bestUci: "e2e4",
    before: { cp: 0, mate: null },
    after: { cp: 20, mate: null },
    secondBestGapCp: 300,
  });
  assert.equal(best.key, "great", "langkah terbaik dengan gap besar bukan great");
  const plain = lens.classifyMove({
    turn: "w",
    playedUci: "e2e4",
    bestUci: "e2e4",
    before: { cp: 0, mate: null },
    after: { cp: 20, mate: null },
    secondBestGapCp: 10,
  });
  assert.equal(plain.key, "best", "langkah terbaik tanpa gap bukan best");
};

tests["classify-loss-ranges"] = () => {
  const base = { turn: "w", playedUci: "e2e4", bestUci: "d2d4" };
  const key = (beforeCp, afterCp, extra = {}) =>
    lens.classifyMove({
      ...base,
      before: { cp: beforeCp, mate: null },
      after: { cp: afterCp, mate: null },
      ...extra,
    }).key;
  assert.equal(key(0, -7), "excellent", "kehilangan kecil bukan excellent");
  assert.equal(key(0, -80), "inaccuracy", "kehilangan sedang bukan inaccuracy");
  assert.equal(key(0, -200), "mistake", "kehilangan besar bukan mistake");
  assert.equal(key(0, -500), "blunder", "kehilangan sangat besar bukan blunder");
  assert.equal(
    key(350, -150, { bestUci: "d2d4" }),
    "miss",
    "peluang menang besar yang hilang bukan miss",
  );
};

tests["classify-black-perspective"] = () => {
  const review = lens.classifyMove({
    turn: "b",
    playedUci: "e7e5",
    bestUci: "c7c5",
    before: { cp: 0, mate: null },
    after: { cp: 300, mate: null },
  });
  assert.equal(
    review.key,
    "blunder",
    "evaluasi putih yang naik setelah langkah hitam tidak dianggap kehilangan bagi hitam",
  );
};

tests["classify-tricky"] = () => {
  const board = () =>
    Array.from({ length: 8 }, () => Array(8).fill(null));
  const put = (b, r, c, type, color) => {
    b[r][c] = { type, color };
  };
  const before = board();
  put(before, 5, 2, "n", "w");
  put(before, 2, 6, "r", "b");
  put(before, 1, 5, "b", "b");
  const after = before.map((row) =>
    row.map((cell) => (cell ? { ...cell } : null)),
  );
  after[5][2] = null;
  put(after, 3, 4, "n", "w");
  const tricky = lens.classifyMove({
    turn: "w",
    playedUci: "c3e5",
    bestUci: "e2e4",
    before: { cp: 0, mate: null },
    after: { cp: -30, mate: null },
    beforeBoard: before,
    afterBoard: after,
    afterLegalMoves: ["a7a6", "h7h6"],
  });
  assert.equal(tricky.key, "tricky", "fork non-best harus diklasifikasi tricky");
  assert.equal(tricky.tricky, true, "properti tricky harus true");
  assert.equal(tricky.badge, "!?", "badge tricky harus !?");
  const retreatBoard = board();
  put(retreatBoard, 4, 4, "n", "w");
  const retreatAfter = retreatBoard.map((row) =>
    row.map((cell) => (cell ? { ...cell } : null)),
  );
  retreatAfter[4][4] = null;
  put(retreatAfter, 5, 4, "n", "w");
  put(retreatAfter, 3, 3, "r", "b");
  put(retreatAfter, 3, 5, "b", "b");
  const retreat = lens.classifyMove({
    turn: "w",
    playedUci: "e4e3",
    bestUci: "e2e4",
    before: { cp: 0, mate: null },
    after: { cp: -30, mate: null },
    beforeBoard: retreatBoard,
    afterBoard: retreatAfter,
    afterLegalMoves: ["a7a6"],
  });
  assert.equal(retreat.key, "good", "mundur tidak boleh dianggap tricky");
  const mateAfter = board();
  put(mateAfter, 0, 0, "k", "b");
  put(mateAfter, 2, 0, "r", "w");
  put(mateAfter, 7, 7, "k", "w");
  const mateThreat = lens.classifyMove({
    turn: "w",
    playedUci: "a1b1",
    bestUci: "h1h8",
    before: { cp: 0, mate: null },
    after: { cp: -30, mate: null },
    beforeBoard: board(),
    afterBoard: mateAfter,
    afterLegalMoves: [],
  });
  assert.equal(mateThreat.key, "tricky", "ancaman skakmat harus tricky");
  assert.equal(lens.CLASSIFICATIONS.tricky.label, "Tricky");
  assert.equal(lens.CLASSIFICATIONS.great.label, "Bagus");
  assert.equal(lens.CLASSIFICATIONS.book.label, "Buku");
  assert.equal(lens.CLASSIFICATIONS.inaccuracy.label, "Tidak Akurat");
};

tests["summarize-accuracy"] = () => {
  const reviews = [
    { key: "best", turn: "w", accuracy: 100 },
    { key: "blunder", turn: "b", accuracy: 20 },
    { key: "forced", turn: "w", accuracy: 100 },
    { key: "mistake", turn: "b", accuracy: 60 },
  ];
  const summary = lens.summarizeReview(reviews);
  assert.equal(summary.accuracy.w, 100, "akurasi Putih salah");
  assert.equal(summary.accuracy.b, 40, "akurasi Hitam salah");
  assert.equal(summary.counts.best, 1, "hitungan best salah");
  assert.equal(summary.counts.blunder, 1, "hitungan blunder salah");
  assert.equal(summary.counts.forced, 1, "hitungan forced salah");
};

tests["classification-catalog"] = () => {
  const expected = [
    ["brilliant", "Brilian"],
    ["great", "Bagus"],
    ["tricky", "Tricky"],
    ["book", "Buku"],
    ["best", "Terbaik"],
    ["excellent", "Sangat Baik"],
    ["good", "Baik"],
    ["inaccuracy", "Tidak Akurat"],
    ["mistake", "Kesalahan"],
    ["miss", "Terlewat"],
    ["blunder", "Blunder"],
  ];
  const actual = Object.entries(lens.CLASSIFICATIONS)
    .filter(([key]) => key !== "forced")
    .map(([key, meta]) => [key, meta.label]);
  assert.deepEqual(actual, expected, "urutan/label klasifikasi harus mengikuti daftar Game Review");
};

function emptyBoard() {
  return Array.from({ length: 8 }, () => Array(8).fill(null));
}

function put(board, r, c, type, color) {
  board[r][c] = { type, color };
}

tests["sacrifice-see"] = () => {
  const knightBefore = emptyBoard();
  put(knightBefore, 5, 2, "n", "w");
  put(knightBefore, 3, 3, "p", "b");
  const knightAfter = knightBefore.map((row) => row.map((cell) => (cell ? { ...cell } : null)));
  knightAfter[5][2] = null;
  put(knightAfter, 4, 4, "n", "w");
  assert.equal(
    lens.detectSacrifice({
      beforeBoard: knightBefore,
      afterBoard: knightAfter,
      move: { from: { r: 5, c: 2 }, to: { r: 4, c: 4 } },
      turn: "w",
      opponentLegalMoves: ["d5e4"],
    }),
    true,
    "kuda yang dikorbankan untuk bidak harus terdeteksi",
  );

  const pawnBefore = emptyBoard();
  put(pawnBefore, 6, 4, "p", "w");
  put(pawnBefore, 3, 3, "p", "b");
  const pawnAfter = pawnBefore.map((row) => row.map((cell) => (cell ? { ...cell } : null)));
  pawnAfter[6][4] = null;
  put(pawnAfter, 4, 4, "p", "w");
  assert.equal(
    lens.detectSacrifice({
      beforeBoard: pawnBefore,
      afterBoard: pawnAfter,
      move: { from: { r: 6, c: 4 }, to: { r: 4, c: 4 } },
      turn: "w",
      opponentLegalMoves: ["d5e4"],
    }),
    false,
    "bidak yang dikorbankan bukan pengorbanan bernilai",
  );

  const rookBefore = emptyBoard();
  put(rookBefore, 7, 4, "r", "w");
  put(rookBefore, 4, 4, "r", "b");
  put(rookBefore, 3, 3, "p", "b");
  const rookAfter = rookBefore.map((row) => row.map((cell) => (cell ? { ...cell } : null)));
  rookAfter[7][4] = null;
  put(rookAfter, 4, 4, "r", "w");
  assert.equal(
    lens.detectSacrifice({
      beforeBoard: rookBefore,
      afterBoard: rookAfter,
      move: { from: { r: 7, c: 4 }, to: { r: 4, c: 4 } },
      turn: "w",
      opponentLegalMoves: ["d5e4"],
    }),
    false,
    "tukar benteng setara bukan pengorbanan",
  );

  const queenBefore = emptyBoard();
  put(queenBefore, 7, 4, "q", "w");
  put(queenBefore, 2, 6, "p", "b");
  put(queenBefore, 7, 5, "p", "w");
  const queenAfter = queenBefore.map((row) => row.map((cell) => (cell ? { ...cell } : null)));
  queenAfter[7][4] = null;
  put(queenAfter, 3, 7, "q", "w");
  assert.equal(
    lens.detectSacrifice({
      beforeBoard: queenBefore,
      afterBoard: queenAfter,
      move: { from: { r: 7, c: 4 }, to: { r: 3, c: 7 } },
      turn: "w",
      opponentLegalMoves: ["g6h5"],
    }),
    true,
    "ratu yang tidak dibela harus terdeteksi sebagai pengorbanan",
  );
  assert.equal(
    lens.detectSacrifice({
      beforeBoard: queenBefore,
      afterBoard: queenAfter,
      move: { from: { r: 7, c: 4 }, to: { r: 3, c: 7 } },
      turn: "w",
      opponentLegalMoves: ["a7a6"],
    }),
    false,
    "serangan yang tidak termasuk langkah legal lawan tidak boleh dihitung",
  );

  const defendedBefore = emptyBoard();
  put(defendedBefore, 7, 4, "q", "w");
  put(defendedBefore, 4, 4, "q", "b");
  put(defendedBefore, 5, 5, "p", "w");
  put(defendedBefore, 3, 3, "p", "b");
  const defendedAfter = defendedBefore.map((row) => row.map((cell) => (cell ? { ...cell } : null)));
  defendedAfter[7][4] = null;
  put(defendedAfter, 4, 4, "q", "w");
  assert.equal(
    lens.detectSacrifice({
      beforeBoard: defendedBefore,
      afterBoard: defendedAfter,
      move: { from: { r: 7, c: 4 }, to: { r: 4, c: 4 } },
      turn: "w",
      opponentLegalMoves: ["d5e4"],
    }),
    false,
    "tukar ratu yang dibela kembali setara bukan pengorbanan",
  );
};

tests["classify-brilliant"] = () => {
  const brilliant = lens.classifyMove({
    turn: "w",
    playedUci: "d1h5",
    bestUci: "d1h5",
    before: { cp: 0, mate: null },
    after: { cp: 300, mate: null },
    isSacrifice: true,
  });
  assert.equal(brilliant.key, "brilliant", "pengorbanan terbaik dengan keunggulan harus Brilian");
  assert.equal(brilliant.sacrifice, true, "properti sacrifice harus diekspos");
  const lowWin = lens.classifyMove({
    turn: "w",
    playedUci: "d1h5",
    bestUci: "d1h5",
    before: { cp: 0, mate: null },
    after: { cp: 30, mate: null },
    isSacrifice: true,
  });
  assert.equal(lowWin.key, "best", "pengorbanan tanpa keunggulan cukup bukan Brilian");
  const notSacrifice = lens.classifyMove({
    turn: "w",
    playedUci: "d1h5",
    bestUci: "d1h5",
    before: { cp: 0, mate: null },
    after: { cp: 30, mate: null },
    isSacrifice: false,
  });
  assert.equal(notSacrifice.key, "best", "langkah terbaik non-pengorbanan bukan Brilian");
  assert.equal(notSacrifice.sacrifice, false, "properti sacrifice false harus eksplisit");
};

class FakeElement {
  constructor(value = "") {
    this._options = [];
    this._listeners = {};
    this.value = value;
    this.disabled = false;
    this.classList = { add() {}, remove() {}, toggle() {}, contains: () => false };
    this.style = {};
    this.innerText = "";
    this.textContent = "";
  }
  get options() {
    return this._options;
  }
  set innerHTML(html) {
    this._options = [...String(html).matchAll(/<option value="([^"]+)">([^<]*)<\/option>/g)]
      .map((match) => ({ value: match[1], textContent: match[2] }));
    if (this._options.length && !this._options.some((option) => option.value === this.value)) {
      this.value = this._options[0].value;
    }
  }
  addEventListener(type, handler) {
    (this._listeners[type] ||= []).push(handler);
  }
  async dispatch(type, event = {}) {
    for (const handler of this._listeners[type] || []) await handler(event);
  }
}

tests["engine-switch-keeps-selection"] = async () => {
  const elements = {
    "lens-engine-select": new FakeElement(),
    "lens-preset-select": new FakeElement("balanced"),
    "btn-lens-analyze": new FakeElement(),
    "btn-lens-stop": new FakeElement(),
  };
  elements["lens-preset-select"]._options = [
    { value: "quick" }, { value: "balanced" }, { value: "deep" },
  ];
  globalThis.document = {
    getElementById: (id) => elements[id] || null,
    querySelector: () => null,
    addEventListener() {},
    dispatchEvent() {},
  };
  globalThis.window = { addEventListener() {} };
  if (typeof globalThis.CustomEvent === "undefined") {
    globalThis.CustomEvent = class { constructor(type) { this.type = type; } };
  }
  const db = await import(pathToFileURL(path.join(ROOT, "arcade", "chess", "assets", "js", "chess-db.js")).href + "?v=20261223-10");
  await db.clearGames();
  await db.setSetting("lens.engine", "stockfish");
  await db.setSetting("lens.preset", "quick");
  const record = { id: "lens-regression", moves: [], result: null, status: "finished" };
  const review = {
    gameId: record.id,
    status: "complete",
    engine: "stockfish-full",
    preset: "quick",
    analysisVersion: "20261223-2",
    analysis: {
      0: {
        engine: "stockfish-full",
        bestUci: "e2e4",
        lines: [{ multipv: 1, score: { cp: 0, mate: null }, pv: ["e2e4"] }],
        depth: 10,
      },
    },
    reviews: {},
    summary: { accuracy: { w: null, b: null }, counts: {} },
    totalPlies: 1,
  };
  await db.saveReview(review);
  const flow = await import(pathToFileURL(path.join(ROOT, "arcade", "chess", "assets", "js", "lens.js")).href);
  flow.initLens();
  await Promise.resolve();
  flow.openStoredGame(record, review, { fromHistory: true });
  const select = elements["lens-engine-select"];
  assert.equal(select.value, "stockfish-full", "ulasan tersimpan tidak memilih engine asalnya");
  select.value = "meel";
  await select.dispatch("change");
  await elements["btn-lens-analyze"].dispatch("click");
  assert.equal(select.value, "meel", "pilihan engine tertimpa ulasan tersimpan");
  await new Promise((resolve) => setTimeout(resolve, 20));
  assert.equal((await db.getReview(record.id)).engine, "meel", "engine baru tidak tersimpan");
};

(async () => {
  lens = await import(pathToFileURL(MODULE).href);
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
