/* reference build: MEeL-C₄H₉NO₂ [a249a02824eb0def] */
const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { pathToFileURL } = require("node:url");

const ROOT = path.join(__dirname, "..", "..");
const ENGINE = path.join(ROOT, "arcade", "chess", "assets", "js", "engine.js");
const IMPORT_LINE = 'import { sounds } from "./audio.js";';
const SOUNDS_STUB =
  "const sounds = { initialized:true, init(){}, playMove(){}, playCapture(){}, playCheck(){}, playCastle(){}, playPromotion(){}, playGameOver(){} };";

let ChessGame;

async function loadEngine() {
  const source = fs.readFileSync(ENGINE, "utf8");
  assert.ok(source.includes(IMPORT_LINE), "engine.js tidak lagi mengimpor ./audio.js");
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "chess-engine-"));
  const file = path.join(dir, "engine.mjs");
  fs.writeFileSync(file, source.replace(IMPORT_LINE, SOUNDS_STUB));
  try {
    return await import(pathToFileURL(file).href);
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
}

function square(pos) {
  return "abcdefgh"[pos.c] + (8 - pos.r);
}

function loadFen(game, fen) {
  const [placement, turn, castling] = fen.split(" ");
  const board = Array.from({ length: 8 }, () => Array(8).fill(null));
  const rows = placement.split("/");
  const kingPositions = {};
  for (let r = 0; r < 8; r++) {
    let c = 0;
    for (const ch of rows[r]) {
      if (/\d/.test(ch)) {
        c += Number(ch);
        continue;
      }
      const color = ch === ch.toUpperCase() ? "w" : "b";
      const type = ch.toLowerCase();
      board[r][c] = { type, color };
      if (type === "k") kingPositions[color] = { r, c };
      c++;
    }
  }
  game.board = board;
  game.turn = turn;
  game.kingPositions = kingPositions;
  game.castlingRights = {
    w: { k: castling.includes("K"), q: castling.includes("Q") },
    b: { k: castling.includes("k"), q: castling.includes("q") },
  };
  game.history = [];
  game.positionHistory = {};
  game.halfMoveClock = 0;
  game.isGameOver = false;
  game.promotionPending = null;
  game.activeSquare = null;
  game.validMoves = [];
  game.lastMove = null;
  game.lastCapturedPiece = null;
  game.lastMoveType = null;
}

function perft(game, depth) {
  if (depth === 0) return 1;
  let nodes = 0;
  const color = game.turn;
  for (let r = 0; r < 8; r++) {
    for (let c = 0; c < 8; c++) {
      const piece = game.board[r][c];
      if (!piece || piece.color !== color) continue;
      for (const m of game.getValidMoves(r, c)) {
        const state = game.cloneState();
        const savedTurn = game.turn;
        const savedHistory = game.history;
        const savedRights = JSON.parse(JSON.stringify(game.castlingRights));
        const captured = m.isEnPassant ? game.board[r][m.c] : game.board[m.r][m.c];
        game.history = savedHistory.concat([
          {
            from: { r, c },
            to: { r: m.r, c: m.c },
            piece: piece.type,
            color: piece.color,
            captured: captured ? captured.type : null,
            promotedPieceType: null,
          },
        ]);
        game.simulateRawMove({ from: { r, c }, to: m });
        if (piece.type === "k") {
          game.castlingRights[color].k = false;
          game.castlingRights[color].q = false;
        }
        if (piece.type === "r") {
          if (r === (color === "w" ? 7 : 0) && c === 0) game.castlingRights[color].q = false;
          if (r === (color === "w" ? 7 : 0) && c === 7) game.castlingRights[color].k = false;
        }
        if (captured && captured.type === "r") {
          const other = captured.color;
          if (m.r === (other === "w" ? 7 : 0) && m.c === 0) game.castlingRights[other].q = false;
          if (m.r === (other === "w" ? 7 : 0) && m.c === 7) game.castlingRights[other].k = false;
        }
        game.turn = color === "w" ? "b" : "w";
        nodes += perft(game, depth - 1);
        game.turn = savedTurn;
        game.history = savedHistory;
        game.castlingRights = savedRights;
        game.restoreState(state);
      }
    }
  }
  return nodes;
}

function perftSeries(fen, depths) {
  return depths.map((depth) => {
    const game = new ChessGame();
    if (fen) loadFen(game, fen);
    else game.reset();
    return perft(game, depth);
  });
}

const tests = {};

tests["perft-start"] = () => {
  const expected = [20, 400, 8902];
  const actual = perftSeries(null, [1, 2, 3]);
  assert.deepEqual(actual, expected, `perft(1..3) = ${actual.join(", ")}`);
};

tests["perft-kiwipete"] = () => {
  const fen = "r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq -";
  const expected = [48, 2039, 97862];
  const actual = perftSeries(fen, [1, 2, 3]);
  assert.deepEqual(actual, expected, `perft(1..3) = ${actual.join(", ")}`);
};

tests["ai-mate-in-1"] = () => {
  const game = new ChessGame();
  loadFen(game, "k7/8/8/8/8/4q3/5PPP/6K1 b - -");
  game.aiDifficulty = "hard";
  const best = game.getBestMove(game.turn);
  assert.ok(best, "getBestMove mengembalikan null");
  assert.equal(
    `${square(best.from)}->${square(best.to)}`,
    "e3->e1",
    `best move ${square(best.from)}->${square(best.to)}`,
  );
};

tests["ai-free-queen"] = () => {
  const game = new ChessGame();
  loadFen(game, "7k/8/8/3r4/3Q4/8/8/K7 b - -");
  game.aiDifficulty = "hard";
  const best = game.getBestMove(game.turn);
  assert.ok(best, "getBestMove mengembalikan null");
  assert.equal(
    `${square(best.from)}->${square(best.to)}`,
    "d5->d4",
    `best move ${square(best.from)}->${square(best.to)}`,
  );
};

tests["ai-legal-each-level"] = () => {
  for (const level of ["easy", "medium", "hard"]) {
    const game = new ChessGame();
    game.reset();
    game.turn = "b";
    game.aiDifficulty = level;
    const best = game.getBestMove(game.turn);
    assert.ok(best, `${level}: getBestMove mengembalikan null`);
    const legal = game
      .getValidMoves(best.from.r, best.from.c)
      .some((m) => m.r === best.to.r && m.c === best.to.c);
    assert.ok(legal, `${level}: ${square(best.from)}->${square(best.to)} bukan langkah legal`);
  }
  const fresh = new ChessGame();
  const best = fresh.getBestMove("w");
  assert.ok(best, "white: getBestMove mengembalikan null");
  const piece = fresh.board[best.from.r][best.from.c];
  assert.ok(
    piece && piece.color === "w",
    `white: getBestMove memilih bidak ${piece ? piece.color : "kosong"} di ${square(best.from)}`,
  );
  const legal = fresh
    .getValidMoves(best.from.r, best.from.c)
    .some((m) => m.r === best.to.r && m.c === best.to.c);
  assert.ok(legal, `white: ${square(best.from)}->${square(best.to)} bukan langkah legal`);
};

tests["castling-through-check"] = () => {
  const game = new ChessGame();
  loadFen(game, "4kr2/8/8/8/8/8/8/R3K2R w KQ -");
  const moves = game.getValidMoves(7, 4);
  const kingside = moves.filter((m) => m.isCastling === "k" || (m.r === 7 && m.c === 6));
  assert.equal(
    kingside.length,
    0,
    `castling kingside dihasilkan: ${kingside.map(square).join(", ")}`,
  );
};

tests["en-passant"] = () => {
  const game = new ChessGame();
  game.reset();
  const played = [
    [6, 4, 4, 4],
    [1, 0, 2, 0],
    [4, 4, 3, 4],
    [1, 3, 3, 3],
  ];
  for (const [fromR, fromC, toR, toC] of played) {
    const result = game.executeMove(fromR, fromC, toR, toC);
    assert.ok(
      result && result !== "promotion" && result.status === "success",
      `executeMove ${square({ r: fromR, c: fromC })}->${square({ r: toR, c: toC })} mengembalikan ${JSON.stringify(result)}`,
    );
  }
  const moves = game.getValidMoves(3, 4);
  const enPassant = moves.filter((m) => m.isEnPassant && m.r === 2 && m.c === 3);
  assert.equal(
    enPassant.length,
    1,
    `pion e5 tidak punya en passant ke d6: ${moves.map(square).join(", ")}`,
  );
};

tests["promotion"] = () => {
  const game = new ChessGame();
  loadFen(game, "7k/P7/8/8/8/8/8/K7 w - -");
  assert.equal(game.executeMove(1, 0, 0, 0), "promotion", "promosi tidak diminta");
  const result = game.executeMove(1, 0, 0, 0, "q");
  assert.ok(result && result !== "promotion", `promosi queen gagal: ${JSON.stringify(result)}`);
  const queen = game.board[0][0];
  assert.ok(
    queen && queen.type === "q" && queen.color === "w",
    `a8 berisi ${queen ? queen.color + queen.type : "kosong"}`,
  );
};

tests["draw-status"] = () => {
  const failures = [];
  const check = (label, fn) => {
    try {
      fn();
    } catch (error) {
      failures.push(`${label}: ${error.message}`);
    }
  };
  check("insufficient", () => {
    const game = new ChessGame();
    loadFen(game, "k7/8/8/8/8/8/8/K7 w - -");
    assert.equal(game.isInsufficientMaterial(), true, "K vs K bukan insufficient material");
  });
  check("50-move", () => {
    const game = new ChessGame();
    game.reset();
    game.halfMoveClock = 99;
    const result = game.executeMove(7, 6, 5, 5);
    assert.ok(result, "executeMove mengembalikan false");
    assert.equal(result.status, "draw", `status ${JSON.stringify(result.status)}`);
    assert.match(String(result.reason || ""), /50/, `reason ${JSON.stringify(result.reason)}`);
  });
  check("threefold", () => {
    const game = new ChessGame();
    game.reset();
    const plies = [
      [7, 6, 5, 5],
      [0, 6, 2, 5],
      [5, 5, 7, 6],
      [2, 5, 0, 6],
      [7, 6, 5, 5],
      [0, 6, 2, 5],
      [5, 5, 7, 6],
      [2, 5, 0, 6],
    ];
    let result;
    plies.forEach(([fromR, fromC, toR, toC], index) => {
      result = game.executeMove(fromR, fromC, toR, toC);
      assert.ok(result, `ply ${index + 1}: executeMove mengembalikan false`);
    });
    assert.equal(result.status, "draw", `status ${JSON.stringify(result.status)}`);
    assert.match(String(result.reason || ""), /threefold/i, `reason ${JSON.stringify(result.reason)}`);
  });
  assert.equal(failures.length, 0, failures.join("; "));
};

(async () => {
  const engine = await loadEngine();
  ChessGame = engine.ChessGame;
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
  const pass = results.filter((result) => result.ok).length;
  const fail = results.length - pass;
  console.log(JSON.stringify({ pass, fail, results }));
  process.exit(fail ? 1 : 0);
})();
