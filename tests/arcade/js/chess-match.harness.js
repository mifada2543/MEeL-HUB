/* reference build: MEeL-C₂H₅NO₂ [f056c67af6e8bad1] */
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { execSync } = require("node:child_process");
const { pathToFileURL } = require("node:url");

const ROOT = path.join(__dirname, "..", "..", "..");
const ENGINE_DIR = path.join(
  ROOT,
  "arcade",
  "chess",
  "assets",
  "model-chess",
  "meel-default",
);
const ENGINE = path.join(ENGINE_DIR, "engine.js");
const IMPORT_LINE = /import \{ sounds \} from "(?:\.\.\/\.\.\/js\/|\.\/)audio\.js(?:\?[^"]+)?";/;
const SOUNDS_STUB =
  "const sounds = { initialized:true, init(){}, playMove(){}, playCapture(){}, playCheck(){}, playCastle(){}, playPromotion(){}, playGameOver(){} };";

function arg(name, fallback) {
  const index = process.argv.indexOf(`--${name}`);
  return index >= 0 && process.argv[index + 1] ? process.argv[index + 1] : fallback;
}

const OPENINGS = (() => {
  const file = arg("openings", "");
  if (!file) {
    return [
      ["e2e4", "e7e5"],
      ["d2d4", "d7d5"],
      ["c2c4", "e7e5"],
      ["g1f3", "d7d5"],
      ["e2e4", "c7c5"],
      ["d2d4", "g8f6"],
      ["e2e4", "e7e6"],
      ["c2c4", "c7c5"],
    ];
  }
  const data = JSON.parse(fs.readFileSync(path.resolve(ROOT, file), "utf8"));
  return data.map((entry) => entry.moves || entry);
})();

async function loadEngine(source, tag) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), `chess-match-${tag}-`));
  if (fs.existsSync(ENGINE_DIR)) {
    fs.mkdirSync(path.join(dir, "engine"));
    for (const name of fs.readdirSync(ENGINE_DIR)) {
      if (!name.endsWith(".js") || name === "engine.js") continue;
      fs.copyFileSync(path.join(ENGINE_DIR, name), path.join(dir, name));
      fs.copyFileSync(path.join(ENGINE_DIR, name), path.join(dir, "engine", name));
    }
  }
  const file = path.join(dir, "engine.mjs");
  fs.writeFileSync(file, source.replace(IMPORT_LINE, SOUNDS_STUB));
  const module = await import(pathToFileURL(file).href);
  if (typeof module.loadAi === "function") await module.loadAi();
  fs.rmSync(dir, { recursive: true, force: true });
  return module;
}

function uciToMove(uci) {
  return {
    from: { r: 8 - Number(uci[1]), c: uci.charCodeAt(0) - 97 },
    to: { r: 8 - Number(uci[3]), c: uci.charCodeAt(2) - 97 },
    promotion: uci[4] || null,
  };
}

function moveToUci(move) {
  const square = (pos) => "abcdefgh"[pos.c] + (8 - pos.r);
  return square(move.from) + square(move.to) + (move.promotion || "");
}

function applyUci(game, uci) {
  const move = uciToMove(uci);
  const result = game.executeMove(
    move.from.r,
    move.from.c,
    move.to.r,
    move.to.c,
    move.promotion,
  );
  if (!result || result === "promotion")
    throw new Error(`Langkah opening tidak legal: ${uci}`);
  return result;
}

function replay(ChessGame, moves) {
  const game = new ChessGame();
  game.muteSounds = true;
  for (const uci of moves) applyUci(game, uci);
  return game;
}

function playGame(White, Black, masterClass, opening, options) {
  const master = new masterClass();
  master.muteSounds = true;
  const moves = [];
  for (const uci of opening) {
    applyUci(master, uci);
    moves.push(uci);
  }
  let result = null;
  let plies = moves.length;
  while (!master.isGameOver && plies < options.maxPlies) {
    const Engine = master.turn === "w" ? White : Black;
    const game = replay(Engine.ChessGame, moves);
    game.aiDifficulty = Engine.level || "hard";
    game.nodeLimit = options.mode === "nodes" ? options.nodes : 0;
    const best = game.getBestMove(game.turn);
    if (!best) break;
    const uci = moveToUci(best);
    const move = uciToMove(uci);
    result = master.executeMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      move.promotion,
    );
    if (!result || result === "promotion")
      throw new Error(`Engine menghasilkan langkah tidak legal: ${uci}`);
    moves.push(uci);
    plies += 1;
  }
  if (result && result.status === "checkmate")
    return { score: result.winner === "w" ? (White.isA ? 1 : 0) : White.isA ? 0 : 1, plies, moves };
  return { score: 0.5, plies, moves };
}

function assertNodeLimit(module, tag) {
  const game = new module.ChessGame();
  game.reset();
  game.muteSounds = true;
  game.aiDifficulty = "hard";
  game.nodeLimit = 300;
  game.getBestMove("w");
  if (!(game.lastSearchInfo.nodes <= 300))
    throw new Error(
      `${tag} tidak mendukung node limit (${game.lastSearchInfo.nodes} node); pakai --mode time atau ref yang sudah memuat fitur ini.`,
    );
}

function summarize(scores, label) {
  const games = scores.length;
  const total = scores.reduce((sum, value) => sum + value, 0);
  const mean = total / games;
  const variance =
    scores.reduce((sum, value) => sum + (value - mean) ** 2, 0) /
    Math.max(1, games - 1);
  const se = Math.sqrt(variance / games);
  const bounded = Math.min(0.99, Math.max(0.01, mean));
  const elo = -400 * Math.log10(1 / bounded - 1);
  const derivative = 400 / Math.LN10 / (bounded * (1 - bounded));
  const margin = 1.96 * derivative * se;
  return {
    label,
    games,
    wins: scores.filter((s) => s === 1).length,
    draws: scores.filter((s) => s === 0.5).length,
    losses: scores.filter((s) => s === 0).length,
    score: Number(mean.toFixed(4)),
    elo: Math.round(elo),
    elo95: [Math.round(elo - margin), Math.round(elo + margin)],
  };
}

async function runRound(oldModule, newModule, options) {
  const scores = [];
  for (let i = 0; i < options.games; i++) {
    const perOpening = options.perOpening || 0;
    const openingIndex =
      perOpening > 0
        ? Math.floor(i / perOpening) % OPENINGS.length
        : i % OPENINGS.length;
    const opening = OPENINGS[openingIndex];
    const newIsWhite =
      perOpening > 0
        ? (Math.floor(i / perOpening) + (i % perOpening)) % 2 === 0
        : i % 2 === 0;
    const White = newIsWhite
      ? { ...newModule, isA: true, level: options.levelA }
      : { ...oldModule, isA: false, level: options.levelB };
    const Black = newIsWhite
      ? { ...oldModule, isA: false, level: options.levelB }
      : { ...newModule, isA: true, level: options.levelA };
    const game = playGame(White, Black, newModule.ChessGame, opening, options);
    scores.push(game.score);
    process.stdout.write(
      `game ${i + 1}/${options.games} score=${game.score} plies=${game.plies}\n`,
    );
  }
  return summarize(scores, options.label);
}

(async () => {
  const oldRef = arg("old", "HEAD");
  const games = Number(arg("games", "10"));
  const nodes = Number(arg("nodes", "20000"));
  const mode = arg("mode", "nodes");
  const maxPlies = Number(arg("max-plies", "160"));
  const levelA = arg("level-a", "hard");
  const levelB = arg("level-b", "hard");
  const perOpening = Number(arg("per-opening", "0"));
  const oldSource =
    fs.existsSync(oldRef) && fs.statSync(oldRef).isFile()
      ? fs.readFileSync(oldRef, "utf8")
      : execSync(
          `git show ${oldRef}:arcade/chess/assets/model-chess/meel-default/engine.js 2>/dev/null || git show ${oldRef}:arcade/chess/assets/js/engine.js`,
          { cwd: ROOT, encoding: "utf8", shell: "/bin/bash" },
        );
  const newSource = fs.readFileSync(ENGINE, "utf8");
  const oldModule = await loadEngine(oldSource, "old");
  const newModule = await loadEngine(newSource, "new");
  if (mode === "nodes" || mode === "both") {
    assertNodeLimit(oldModule, "old");
    assertNodeLimit(newModule, "new");
  }
  const reports = [];
  if (mode === "nodes" || mode === "both") {
    reports.push(
      await runRound(oldModule, newModule, {
        games,
        nodes,
        mode: "nodes",
        maxPlies,
        levelA,
        levelB,
        perOpening,
        label: `fixed-nodes-${nodes}-${levelA}-vs-${levelB}`,
      }),
    );
  }
  if (mode === "time" || mode === "both") {
    reports.push(
      await runRound(oldModule, newModule, {
        games,
        nodes: 0,
        mode: "time",
        maxPlies,
        levelA,
        levelB,
        perOpening,
        label: `fixed-time-${levelA}-vs-${levelB}`,
      }),
    );
  }
  console.log(JSON.stringify({ oldRef, reports }, null, 2));
})();
