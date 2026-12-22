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
    secondBestGapCp: 200,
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

(async () => {
  lens = await import(pathToFileURL(MODULE).href);
  const results = [];
  for (const [name, test] of Object.entries(tests)) {
    try {
      test();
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
