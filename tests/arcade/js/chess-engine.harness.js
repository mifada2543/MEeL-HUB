/* reference build: MEeL-C₄H₉NO₂ [a249a02824eb0def] */
const assert = require("node:assert/strict");
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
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
const IMPORT_LINE = /import \{ sounds \} from "\.\.\/\.\.\/js\/audio\.js(?:\?[^"]+)?";/;
const SOUNDS_STUB =
  "const sounds = { initialized:true, init(){}, playMove(){}, playCapture(){}, playCheck(){}, playCastle(){}, playPromotion(){}, playGameOver(){} };";

let ChessGame;
let engineModule;

async function loadEngine() {
  const source = fs.readFileSync(ENGINE, "utf8");
  assert.ok(IMPORT_LINE.test(source), "engine.js tidak lagi mengimpor audio.js");
  assert.doesNotMatch(
    source,
    /^import .*from "\.\/(?:evaluation|search|ai)\.js/m,
    "modul AI harus dimuat lazy",
  );
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), "chess-engine-"));
  for (const name of fs.readdirSync(ENGINE_DIR)) {
    if (name !== "engine.js" && name.endsWith(".js"))
      fs.copyFileSync(path.join(ENGINE_DIR, name), path.join(dir, name));
  }
  const file = path.join(dir, "engine.mjs");
  fs.writeFileSync(file, source.replace(IMPORT_LINE, SOUNDS_STUB));
  try {
    const module = await import(pathToFileURL(file).href);
    await module.loadAi();
    return module;
  } finally {
    fs.rmSync(dir, { recursive: true, force: true });
  }
}

function square(pos) {
  return "abcdefgh"[pos.c] + (8 - pos.r);
}

function loadFen(game, fen) {
  const [placement, turn, castling, ep, halfMove] = fen.split(" ");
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
  game.enPassantTarget =
    ep && ep !== "-"
      ? { r: 8 - Number(ep[1]), c: ep.charCodeAt(0) - 97 }
      : null;
  game.history = [];
  game.positionHistory = {};
  game.halfMoveClock = Number(halfMove || 0);
  game.isGameOver = false;
  game.promotionPending = null;
  game.activeSquare = null;
  game.validMoves = [];
  game.lastMove = null;
  game.lastCapturedPiece = null;
  game.lastMoveType = null;
}
function fixedDepthSearch(game) {
  const realNow = Date.now;
  Date.now = () => 1000000;
  try {
    return game.getBestMove(game.turn);
  } finally {
    Date.now = realNow;
  }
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
  const expected = [20, 400, 8902, 197281];
  const actual = perftSeries(null, [1, 2, 3, 4]);
  assert.deepEqual(actual, expected, `perft(1..4) = ${actual.join(", ")}`);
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
  for (const level of ["easy", "medium", "hard", "expert", "extreme"]) {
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

tests["zobrist-incremental"] = () => {
  const game = new ChessGame();
  game.reset();
  game.trackZobrist = true;
  game.zobristHash = game.computeZobristHash();
  let seed = 20261220;
  const rng = () => {
    seed = (seed * 1103515245 + 12345) & 0x7fffffff;
    return seed / 0x80000000;
  };
  for (let ply = 0; ply < 60; ply++) {
    const moves = game.generateMoves(game.turn);
    if (moves.length === 0) break;
    const move = moves[Math.floor(rng() * moves.length)];
    const options = {
      isEnPassant: !!move.to.isEnPassant,
      isCastling: move.to.isCastling || null,
      promotion: move.promotion || null,
      recordHistory: false,
    };
    const state = game.applyMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      options,
    );
    assert.equal(
      game.zobristHash,
      game.computeZobristHash(),
      `ply ${ply + 1}: hash inkremental tidak cocok`,
    );
    game.undoMove(state);
    assert.equal(
      game.zobristHash,
      game.computeZobristHash(),
      `ply ${ply + 1}: hash setelah undo tidak cocok`,
    );
    game.applyMove(
      move.from.r,
      move.from.c,
      move.to.r,
      move.to.c,
      { ...options, recordHistory: true },
    );
  }
};

tests["search-tt"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  const best = fixedDepthSearch(game);
  assert.ok(best, "hard: getBestMove mengembalikan null");
  assert.ok(
    game.lastSearchInfo.ttHits > 0,
    `transposition table tidak menghasilkan cutoff (${game.lastSearchInfo.ttHits})`,
  );
};

tests["search-null-move"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  const best = fixedDepthSearch(game);
  assert.ok(best, "hard: getBestMove mengembalikan null");
  assert.ok(
    game.lastSearchInfo.nullCuts > 0,
    `null-move pruning tidak menghasilkan cutoff (${game.lastSearchInfo.nullCuts})`,
  );
};

tests["search-lmr"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  const best = fixedDepthSearch(game);
  assert.ok(best, "hard: getBestMove mengembalikan null");
  assert.ok(
    game.lastSearchInfo.lmrReductions > 0,
    `late move reduction tidak diterapkan (${game.lastSearchInfo.lmrReductions})`,
  );
};

tests["search-killer-history"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  const best = fixedDepthSearch(game);
  assert.ok(best, "hard: getBestMove mengembalikan null");
  assert.ok(
    game.lastSearchInfo.killerCuts > 0,
    `killer/history heuristic tidak dipakai (${game.lastSearchInfo.killerCuts})`,
  );
};

tests["ai-expert-depth"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "expert";
  const realNow = Date.now;
  let fakeNow = realNow();
  Date.now = () => {
    fakeNow += 1000;
    return fakeNow;
  };
  try {
    assert.ok(game.getBestMove("w"), "expert: getBestMove mengembalikan null");
  } finally {
    Date.now = realNow;
  }
  assert.equal(game.lastSearchInfo.level, "expert", "level expert tidak tercatat");
  assert.equal(
    game.lastSearchInfo.depth,
    2,
    `expert tidak menyelesaikan depth 2 sebelum deadline (${game.lastSearchInfo.depth})`,
  );
};

tests["ai-easy-pool"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "easy";
  const moves = game.generateMoves("w");
  const scoreOf = (move) => {
    const state = game.makeSearchMove(move);
    const score = -game.evalForTurn();
    game.unmakeSearchMove(state);
    return score;
  };
  const scored = moves
    .map((move) => ({ move, score: scoreOf(move) }))
    .sort((a, b) => b.score - a.score);
  const candidates = scored.filter((entry) => entry.score >= scored[0].score - 90);
  const sequence = [0, 0.999];
  game.rng = () => (sequence.length ? sequence.shift() : 0.99);
  const chosen = game.getBestMove("w");
  const rank = candidates.findIndex(
    (entry) =>
      entry.move.from.r === chosen.from.r &&
      entry.move.from.c === chosen.from.c &&
      entry.move.to.r === chosen.to.r &&
      entry.move.to.c === chosen.to.c,
  );
  assert.ok(rank >= 0, "easy memilih langkah di luar jendela 90 cp");
  assert.ok(rank < 4, `easy memilih kandidat peringkat ${rank + 1}, di luar batas 4`);
};

tests["promotion-validation"] = () => {
  const game = new ChessGame();
  loadFen(game, "7k/P7/8/8/8/8/8/K7 w - -");
  assert.equal(
    game.executeMove(1, 0, 0, 0, "x"),
    false,
    "promosi dengan tipe tidak valid diterima",
  );
  assert.equal(game.board[1][0]?.type, "p", "bidak asal berubah setelah promosi tidak valid");
  assert.equal(game.board[0][0], null, "petak tujuan berubah setelah promosi tidak valid");
  const fresh = new ChessGame();
  fresh.reset();
  assert.equal(
    fresh.executeMove(6, 4, 4, 4, "q"),
    false,
    "langkah non-promosi menerima parameter promosi",
  );
  assert.equal(fresh.board[4][4], null, "papan berubah setelah langkah non-promosi tidak valid");
  const valid = new ChessGame();
  loadFen(valid, "7k/P7/8/8/8/8/8/K7 w - -");
  const result = valid.executeMove(1, 0, 0, 0, "q");
  assert.ok(result && result !== "promotion", `promosi valid gagal: ${JSON.stringify(result)}`);
  assert.equal(valid.board[0][0]?.type, "q", "promosi valid tidak menghasilkan ratu");
};

tests["fen-export"] = () => {
  const game = new ChessGame();
  game.reset();
  assert.equal(
    game.getFen(),
    "rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1",
    "FEN awal tidak cocok",
  );
  game.executeMove(6, 4, 4, 4);
  assert.equal(
    game.getFen(),
    "rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq e3 0 1",
    "FEN setelah e4 tidak cocok",
  );
  game.executeMove(1, 4, 3, 4);
  assert.equal(
    game.getFen(),
    "rnbqkbnr/pppp1ppp/8/4p3/4P3/8/PPPP1PPP/RNBQKBNR w KQkq e6 0 2",
    "FEN setelah e5 tidak cocok",
  );
  const move = { from: { r: 7, c: 1 }, to: { r: 5, c: 2 }, promotion: null };
  assert.equal(game.moveToUci(move), "b1c3", "moveToUci salah");
  assert.deepEqual(
    game.uciToMove("b1c3"),
    { from: { r: 7, c: 1 }, to: { r: 5, c: 2 }, promotion: null },
    "uciToMove salah",
  );
  assert.equal(game.uciToMove("a7a8q")?.promotion, "q", "promosi UCI tidak terbaca");
};

tests["eval-pawn-structure"] = () => {
  const game = new ChessGame();
  loadFen(game, "k7/8/8/4P3/8/8/8/K7 w - -");
  const passed = game.pawnStructureFor("w");
  loadFen(game, "k7/8/4p3/4P3/8/8/8/K7 w - -");
  const blocked = game.pawnStructureFor("w");
  assert.ok(passed > blocked, `pion bebas (${passed}) tidak lebih baik dari tertahan (${blocked})`);
  loadFen(game, "k7/8/3p4/8/3P4/8/8/K7 w - -");
  const isolated = game.pawnStructureFor("w");
  loadFen(game, "k7/8/3pp3/8/3PP3/8/8/K7 w - -");
  const connected = game.pawnStructureFor("w");
  assert.ok(connected > isolated, `pion terhubung (${connected}) tidak lebih baik dari terisolasi (${isolated})`);
  loadFen(game, "k7/8/8/8/3P4/8/3P4/K7 w - -");
  const doubled = game.pawnStructureFor("w");
  loadFen(game, "k7/8/8/8/3P4/8/8/K7 w - -");
  const single = game.pawnStructureFor("w");
  assert.ok(doubled < single, `pion bertumpuk (${doubled}) tidak lebih buruk dari tunggal (${single})`);
};

tests["eval-king-safety"] = () => {
  const game = new ChessGame();
  loadFen(game, "6k1/8/8/8/8/8/5PPP/6K1 w - -");
  const shielded = game.kingSafetyFor("w");
  loadFen(game, "6k1/8/8/8/8/8/8/6K1 w - -");
  const exposed = game.kingSafetyFor("w");
  assert.ok(shielded > exposed, `raja terlindung (${shielded}) tidak lebih aman dari terbuka (${exposed})`);
};

tests["eval-mobility"] = () => {
  const game = new ChessGame();
  loadFen(game, "k7/8/8/8/8/8/8/K1B5 w - -");
  const open = game.mobilityFor("w");
  loadFen(game, "k7/8/8/8/8/8/3P4/K1B5 w - -");
  const blocked = game.mobilityFor("w");
  assert.ok(open > blocked, `mobilitas terbuka (${open}) tidak lebih tinggi dari terblokir (${blocked})`);
};

tests["ai-search-score"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  fixedDepthSearch(game);
  assert.ok(
    Number.isFinite(game.lastSearchInfo.scoreCp),
    `scoreCp tidak tercatat (${game.lastSearchInfo.scoreCp})`,
  );
  const mateGame = new ChessGame();
  loadFen(mateGame, "k7/8/8/8/8/4q3/5PPP/6K1 b - -");
  mateGame.aiDifficulty = "hard";
  fixedDepthSearch(mateGame);
  assert.ok(
    mateGame.lastSearchInfo.scoreMate > 0,
    `scoreMate untuk mate-in-1 tidak positif (${mateGame.lastSearchInfo.scoreMate})`,
  );
};

tests["search-pvs"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  const best = fixedDepthSearch(game);
  assert.ok(best, "hard: getBestMove mengembalikan null");
  assert.ok(
    game.lastSearchInfo.pvsSearches > 0,
    `principal variation search tidak dipakai (${game.lastSearchInfo.pvsSearches})`,
  );
};

tests["tt-verification"] = () => {
  const game = new ChessGame();
  game.reset();
  game.trackZobrist = true;
  game.zobristHash = game.computeZobristHash();
  game.searchRepetition = new Map([[game.zobristHash, 1]]);
  game.searchTT = new Map();
  game.searchStats = { ttHits: 0, ttStores: 0, nullCuts: 0, lmrReductions: 0, killerCuts: 0, pvsSearches: 0, pvsResearches: 0 };
  const key = game.zobristHash;
  game.searchTT.set(key, {
    depth: 99,
    score: 123456,
    flag: "exact",
    move: null,
    boardHash: "posisi-palsu",
  });
  const score = game.search(3, -1000, 1000, 0);
  assert.notEqual(score, 123456, "TT dengan board hash salah tetap dipakai");
  game.searchTT.set(key, {
    depth: 99,
    score: 654321,
    flag: "exact",
    move: null,
    boardHash: game.getBoardHash(),
  });
  const verified = game.search(3, -1000, 1000, 0);
  assert.equal(verified, 654321, "TT dengan board hash benar tidak dipakai");
};

tests["search-node-limit"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "hard";
  game.nodeLimit = 500;
  const best = game.getBestMove("w");
  assert.ok(best, "node limit: getBestMove mengembalikan null");
  assert.ok(
    game.lastSearchInfo.nodes <= 500,
    `node limit terlampaui (${game.lastSearchInfo.nodes})`,
  );
  assert.ok(game.lastSearchInfo.nodes > 0, "node limit tidak menjalankan pencarian");
  const legal = game.getValidMoves(best.from.r, best.from.c).some(
    (m) => m.r === best.to.r && m.c === best.to.c,
  );
  assert.ok(legal, "node limit menghasilkan langkah tidak legal");
};

tests["see-exchange"] = () => {
  const game = new ChessGame();
  loadFen(game, "k7/8/8/3p4/3R4/8/8/K7 w - -");
  const free = game.generateMoves("w").find((m) => m.to.r === 3 && m.to.c === 3);
  assert.ok(free, "tangkapan pion tidak ditemukan");
  assert.equal(game.see(free), 100, `SEE tangkapan bebas salah (${game.see(free)})`);
  loadFen(game, "k7/8/5n2/3p4/3R4/8/8/K7 w - -");
  const defended = game
    .generateMoves("w")
    .find((m) => m.to.r === 3 && m.to.c === 3);
  assert.ok(defended, "tangkapan pion yang dibela tidak ditemukan");
  assert.ok(
    game.see(defended) < 0,
    `SEE tangkapan yang dibela tidak negatif (${game.see(defended)})`,
  );
};

tests["see-ordering"] = () => {
  const game = new ChessGame();
  loadFen(game, "k7/8/8/3p4/3R4/8/8/K7 w - -");
  const winning = game
    .generateMoves("w")
    .find((m) => m.to.r === 3 && m.to.c === 3);
  const winningScore = game.moveOrderScore(winning);
  loadFen(game, "k7/8/5n2/3p4/3R4/8/8/K7 w - -");
  const losing = game
    .generateMoves("w")
    .find((m) => m.to.r === 3 && m.to.c === 3);
  const losingScore = game.moveOrderScore(losing);
  assert.ok(
    winningScore > losingScore,
    `urutan SEE tidak membedakan tangkapan untung/rugi (${winningScore} vs ${losingScore})`,
  );
};

tests["search-aspiration"] = () => {
  const game = new ChessGame();
  game.reset();
  const moves = game.generateMoves("w");
  const result = game.searchRoot(moves, 3, 0, -1, 1);
  assert.ok(
    result.failLow || result.failHigh,
    `window sempit tidak dilaporkan gagal (${result.bestScore})`,
  );
};

tests["ai-easy-window"] = () => {
  const game = new ChessGame();
  game.reset();
  game.aiDifficulty = "easy";
  const moves = game.generateMoves("w");
  const scoreOf = (move) => {
    const state = game.makeSearchMove(move);
    const score = -game.evalForTurn();
    game.unmakeSearchMove(state);
    return score;
  };
  const bestScore = Math.max(...moves.map(scoreOf));
  const sequence = [0, 0.999];
  game.rng = () => (sequence.length ? sequence.shift() : 0.99);
  const blunder = game.getBestMove("w");
  const blunderScore = scoreOf(blunder);
  assert.ok(
    blunderScore >= bestScore - 90,
    `easy memilih langkah ${blunderScore} di luar jendela 90 cp dari ${bestScore}`,
  );
  assert.ok(
    blunderScore < bestScore,
    `easy tidak masuk cabang blunder saat RNG dipaksa (${blunderScore} vs ${bestScore})`,
  );
  game.rng = () => 0.99;
  const best = game.getBestMove("w");
  assert.equal(
    scoreOf(best),
    bestScore,
    `easy tidak memilih langkah terbaik saat RNG tinggi (${scoreOf(best)} vs ${bestScore})`,
  );
};

tests["ai-hard-deadline"] = () => {
  const game = new ChessGame();
  loadFen(game, "r1bqkb1r/pp1ppppp/2n2n2/2p5/4P3/2N2N2/PPPP1PPP/R1BQKB1R w KQkq -");
  game.aiDifficulty = "hard";
  const realNow = Date.now;
  let fakeNow = realNow();
  Date.now = () => {
    fakeNow += 1000;
    return fakeNow;
  };
  let best;
  try {
    best = game.getBestMove("w");
  } finally {
    Date.now = realNow;
  }
  assert.ok(best, "hard: getBestMove mengembalikan null saat deadline habis");
  const moves = game.generateMoves("w");
  let maxScore = -Infinity;
  let bestScore = -Infinity;
  for (const move of moves) {
    const state = game.makeSearchMove(move);
    const score = -game.search(1, -Infinity, Infinity, 1);
    game.unmakeSearchMove(state);
    if (score > maxScore) maxScore = score;
    if (
      move.from.r === best.from.r &&
      move.from.c === best.from.c &&
      move.to.r === best.to.r &&
      move.to.c === best.to.c &&
      (move.promotion || null) === (best.promotion || null)
    )
      bestScore = score;
  }
  assert.equal(
    bestScore,
    maxScore,
    `hard kehilangan depth 2 saat deadline palsu habis (${bestScore} vs ${maxScore})`,
  );
};

tests["ai-repetition-root"] = () => {
  const fen = "k7/8/3q4/8/4N3/8/8/6KQ w - -";
  const captureTarget = (game) =>
    game.generateMoves("w").find((m) => m.to.r === 2 && m.to.c === 3);
  const fresh = new ChessGame();
  loadFen(fresh, fen);
  fresh.aiDifficulty = "medium";
  const capture = captureTarget(fresh);
  assert.ok(capture, "langkah Nxd6 tidak ditemukan");
  const withoutRepeat = fresh.getBestMove("w");
  assert.ok(
    withoutRepeat.from.r === capture.from.r &&
      withoutRepeat.from.c === capture.from.c &&
      withoutRepeat.to.r === capture.to.r &&
      withoutRepeat.to.c === capture.to.c,
    "medium tanpa repetisi seharusnya mengambil ratu d6",
  );
  const game = new ChessGame();
  loadFen(game, fen);
  const state = game.makeSearchMove(capture);
  const repeatHash = game.getBoardHash();
  game.unmakeSearchMove(state);
  game.positionHistory[repeatHash] = 2;
  game.aiDifficulty = "medium";
  const avoided = game.getBestMove("w");
  assert.ok(
    !(
      avoided.from.r === capture.from.r &&
      avoided.from.c === capture.from.c &&
      avoided.to.r === capture.to.r &&
      avoided.to.c === capture.to.c
    ),
    "AI tetap memilih langkah yang memicu repetisi tiga kali",
  );
};

tests["ai-difficulty-depth"] = () => {
  const fen =
    "r1bqkb1r/pp1ppppp/2n2n2/2p5/4P3/2N2N2/PPPP1PPP/R1BQKB1R w KQkq -";
  const make = (level) => {
    const game = new ChessGame();
    loadFen(game, fen);
    game.aiDifficulty = level;
    return game;
  };
  const easy = make("easy");
  easy.rng = () => 0.99;
  assert.ok(easy.getBestMove("w"), "easy: getBestMove mengembalikan null");
  assert.equal(easy.lastSearchInfo.level, "easy", "level easy tidak tercatat");
  assert.equal(easy.lastSearchInfo.depth, 1, "easy bukan pencarian 1 ply");
  const medium = make("medium");
  assert.ok(medium.getBestMove("w"), "medium: getBestMove mengembalikan null");
  assert.equal(medium.lastSearchInfo.level, "medium", "level medium tidak tercatat");
  assert.equal(medium.lastSearchInfo.depth, 2, "medium bukan pencarian 2 ply");
  const hard = make("hard");
  const realNow = Date.now;
  let fakeNow = realNow();
  Date.now = () => {
    fakeNow += 1000;
    return fakeNow;
  };
  try {
    assert.ok(hard.getBestMove("w"), "hard: getBestMove mengembalikan null");
  } finally {
    Date.now = realNow;
  }
  assert.equal(hard.lastSearchInfo.level, "hard", "level hard tidak tercatat");
  assert.equal(
    hard.lastSearchInfo.depth,
    2,
    `hard tidak menyelesaikan depth 2 sebelum deadline (${hard.lastSearchInfo.depth})`,
  );
  const hardNormal = make("hard");
  assert.ok(hardNormal.getBestMove("w"), "hard normal: getBestMove mengembalikan null");
  assert.ok(
    hardNormal.lastSearchInfo.depth >= 2 && hardNormal.lastSearchInfo.depth <= 4,
    `hard normal berada di luar rentang depth 2..4 (${hardNormal.lastSearchInfo.depth})`,
  );
  const extreme = make("extreme");
  const realNowExtreme = Date.now;
  let fakeNowExtreme = realNowExtreme();
  Date.now = () => {
    fakeNowExtreme += 1000;
    return fakeNowExtreme;
  };
  try {
    assert.ok(extreme.getBestMove("w"), "extreme: getBestMove mengembalikan null");
  } finally {
    Date.now = realNowExtreme;
  }
  assert.equal(extreme.lastSearchInfo.level, "extreme", "level extreme tidak tercatat");
  assert.equal(
    extreme.lastSearchInfo.depth,
    2,
    `extreme tidak menyelesaikan depth 2 sebelum deadline (${extreme.lastSearchInfo.depth})`,
  );
  const extremeNormal = make("extreme");
  extremeNormal.aiDifficulty = "extreme";
  assert.ok(
    extremeNormal.getBestMove("w"),
    "extreme normal: getBestMove mengembalikan null",
  );
  assert.ok(
    extremeNormal.lastSearchInfo.depth >= 2,
    `extreme normal tidak mencapai depth 2 (${extremeNormal.lastSearchInfo.depth})`,
  );
  assert.ok(
    extremeNormal.lastSearchInfo.checkExtensions > 0,
    `check extension tidak dipakai (${extremeNormal.lastSearchInfo.checkExtensions})`,
  );
};

tests["ai-opening-book"] = async () => {
  const book = await import(pathToFileURL(path.join(__dirname, "..", "..", "..", "arcade", "chess", "assets", "js", "opening-book.js")).href);
  const lines = book.OPENING_BOOK_LINES;
  assert.ok(Array.isArray(lines) && lines.length >= 24, "buku pembukaan kurang lengkap");
  for (const line of lines) {
    assert.ok(line.length >= 6 && line.length <= 8, "panjang buku harus 6-8 ply");
  }
  for (const level of ["easy", "medium", "hard", "expert", "extreme"]) {
    const game = new ChessGame();
    game.muteSounds = true;
    game.useOpeningBook = true;
    game.aiDifficulty = level;
    game.rng = () => 0;
    const move = book.getOpeningBookMove(game);
    assert.equal(game.moveToUci(move), "e2e4", `${level}: buku tidak memilih e2e4`);
  }
  const game = new ChessGame();
  game.muteSounds = true;
  game.useOpeningBook = true;
  game.aiDifficulty = "hard";
  game.rng = () => 0;
  for (const uci of ["e2e4", "e7e5", "g1f3", "b8c6", "f1c4"]) {
    const move = game.uciToMove(uci);
    game.executeMove(move.from.r, move.from.c, move.to.r, move.to.c);
  }
  const bookMove = book.getOpeningBookMove(game);
  assert.equal(game.moveToUci(bookMove), "f8c5", "buku tidak melanjutkan garis Italia");
  for (const uci of ["f8c5", "d2d3", "g8f6"]) {
    const move = game.uciToMove(uci);
    game.executeMove(move.from.r, move.from.c, move.to.r, move.to.c);
  }
  const outside = new ChessGame();
  outside.muteSounds = true;
  outside.useOpeningBook = true;
  loadFen(outside, "7k/5Q2/6K1/8/8/8/8/8 w - - 0 1");
  assert.equal(book.getOpeningBookMove(outside), null, "buku aktif di luar posisi awal");
  assert.equal(book.getOpeningBookMove(game), null, "buku aktif setelah 8 ply");
};

tests["quiescence-terminal"] = () => {
  const stalemate = new ChessGame();
  stalemate.muteSounds = true;
  loadFen(stalemate, "7k/5Q2/6K1/8/8/8/8/8 b - - 0 1");
  assert.equal(
    stalemate.quiescence(-Infinity, Infinity, 0, 0),
    0,
    "stalemate di quiescence harus 0",
  );
  const mate = new ChessGame();
  mate.muteSounds = true;
  loadFen(mate, "7k/6Q1/6K1/8/8/8/8/8 b - - 0 1");
  assert.equal(
    mate.quiescence(-Infinity, Infinity, 3, 0),
    -100000 + 3,
    "checkmate di quiescence harus mate score",
  );
  const check = new ChessGame();
  check.muteSounds = true;
  loadFen(check, "7k/8/8/8/8/8/4r3/4K3 w - - 0 1");
  assert.equal(
    check.quiescence(-Infinity, Infinity, 0, 4),
    0,
    "check pada qdepth maksimum harus tetap mencari evasion",
  );
};

tests["insufficient-material-search"] = () => {
  const fens = [
    "k7/8/8/8/8/8/8/K7 w - - 0 1",
    "k7/8/8/8/8/8/8/KB6 w - - 0 1",
    "k7/8/8/8/8/8/8/KN6 w - - 0 1",
    "k1b5/8/8/8/8/8/8/K4B2 w - - 0 1",
  ];
  for (const fen of fens) {
    const game = new ChessGame();
    game.muteSounds = true;
    loadFen(game, fen);
    assert.equal(game.isInsufficientMaterial(), true, `bukan insufficient: ${fen}`);
    assert.equal(
      game.quiescence(-Infinity, Infinity, 0, 0),
      0,
      `quiescence insufficient bukan 0: ${fen}`,
    );
    assert.equal(
      game.search(1, -Infinity, Infinity, 0),
      0,
      `search depth 1 insufficient bukan 0: ${fen}`,
    );
    assert.equal(
      game.search(3, -Infinity, Infinity, 0),
      0,
      `search depth 3 insufficient bukan 0: ${fen}`,
    );
  }
};

tests["repetition-history-and-ep-hash"] = () => {
  const noEp = new ChessGame();
  const noEpPlain = new ChessGame();
  noEpPlain.muteSounds = noEp.muteSounds = true;
  loadFen(noEp, "rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq e3 0 1");
  loadFen(noEpPlain, "rnbqkbnr/pppppppp/8/8/4P3/8/PPPP1PPP/RNBQKBNR b KQkq - 0 1");
  assert.equal(noEp.getEnPassantHash(), "-", "ep tanpa penangkap tetap masuk hash");
  assert.equal(noEp.epHashIndex(), 8, "ep tanpa penangkap tetap masuk Zobrist");
  assert.equal(
    noEp.computeZobristHash(),
    noEpPlain.computeZobristHash(),
    "Zobrist ep tidak konsisten tanpa tangkapan legal",
  );
  assert.equal(
    noEp.getBoardHash(),
    noEpPlain.getBoardHash(),
    "board hash ep tidak konsisten tanpa tangkapan legal",
  );
  const pinned = new ChessGame();
  pinned.muteSounds = true;
  loadFen(pinned, "8/8/8/8/k2pP2R/8/8/K7 b - e3 0 1");
  assert.equal(pinned.getEnPassantHash(), "-", "ep pinned dianggap legal");
  assert.equal(pinned.epHashIndex(), 8, "ep pinned masuk Zobrist");
  const legal = new ChessGame();
  legal.muteSounds = true;
  loadFen(legal, "rnbqkbnr/ppp1pppp/8/8/3pP3/8/PPPP1PPP/RNBQKBNR b KQkq e3 0 1");
  assert.equal(legal.getEnPassantHash(), "e3", "ep legal tidak masuk hash");
  assert.equal(legal.epHashIndex(), 4, "ep legal tidak masuk Zobrist");

  const game = new ChessGame();
  game.muteSounds = true;
  game.reset();
  game.trackZobrist = true;
  game.zobristHash = game.computeZobristHash();
  const move = game
    .generateMoves("w")
    .find((m) => m.from.r === 6 && m.from.c === 4 && m.to.r === 4 && m.to.c === 4);
  assert.ok(move, "e2-e4 tidak ditemukan");
  const state = game.makeSearchMove(move);
  const childHash = game.zobristHash;
  const childBoardHash = game.getBoardHash();
  game.unmakeSearchMove(state);
  game.positionHistory[childBoardHash] = 2;
  const seeded = game.buildSearchRepetition();
  assert.equal(seeded.get(childHash), 2, "repetisi historis non-root tidak di-seed");
  assert.equal(seeded.get(game.zobristHash), 1, "hitungan root berubah");
  game.searchRepetition = seeded;
  const state2 = game.makeSearchMove(move);
  assert.equal(seeded.get(childHash), 3, "makeSearchMove tidak menaikkan hitungan");
  assert.equal(
    game.search(1, -Infinity, Infinity, 0),
    0,
    "posisi repetisi ketiga tidak bernilai draw",
  );
  game.unmakeSearchMove(state2);
  assert.equal(seeded.get(childHash), 2, "unmakeSearchMove tidak mengembalikan hitungan");
  game.searchRepetition = null;
};

tests["deadline-incomplete-iteration"] = () => {
  const fen =
    "r1bqkb1r/pp1ppppp/2n2n2/2p5/4P3/2N2N2/PPPP1PPP/R1BQKB1R w KQkq -";
  const realNow = Date.now;
  let fakeNow = realNow();
  Date.now = () => {
    fakeNow += 1000;
    return fakeNow;
  };
  const baseline = new ChessGame();
  baseline.muteSounds = true;
  loadFen(baseline, fen);
  baseline.zobristHash = baseline.computeZobristHash();
  baseline.positionHistory[baseline.getBoardHash()] = 1;
  baseline.aiDifficulty = "hard";
  const expectedMove = baseline.getBestMove("w");
  Date.now = realNow;
  assert.ok(expectedMove, "baseline depth 2 tidak menghasilkan langkah");
  const expectedScore = baseline.lastSearchInfo.scoreCp;
  assert.equal(baseline.lastSearchInfo.depth, 2, "baseline bukan depth 2");

  const game = new ChessGame();
  game.muteSounds = true;
  loadFen(game, fen);
  game.zobristHash = game.computeZobristHash();
  game.positionHistory[game.getBoardHash()] = 1;
  game.aiDifficulty = "hard";
  const snapshot = () =>
    JSON.stringify({
      board: game.board,
      turn: game.turn,
      kingPositions: game.kingPositions,
      castlingRights: game.castlingRights,
      enPassantTarget: game.enPassantTarget,
      halfMoveClock: game.halfMoveClock,
      history: game.history,
      positionHistory: game.positionHistory,
      zobristHash: game.zobristHash,
      isGameOver: game.isGameOver,
    });
  const before = snapshot();
  let calls = 0;
  Date.now = () => {
    calls += 1;
    return calls < 100 ? fakeNow : fakeNow + 100000;
  };
  let best;
  try {
    best = game.getBestMove("w");
  } finally {
    Date.now = realNow;
  }
  assert.equal(snapshot(), before, "state berubah setelah search dibatalkan");
  assert.ok(best, "iterasi tidak lengkap menghilangkan fallback langkah");
  assert.equal(
    game.moveToUci(best),
    baseline.moveToUci(expectedMove),
    "iterasi tidak lengkap mengganti langkah terbaik depth 2",
  );
  assert.equal(
    game.lastSearchInfo.scoreCp,
    expectedScore,
    "iterasi tidak lengkap mengganti skor depth 2",
  );
  assert.equal(game.lastSearchInfo.depth, 2, "lastCompletedDepth salah");
  const legal = game
    .getValidMoves(best.from.r, best.from.c)
    .some((m) => m.r === best.to.r && m.c === best.to.c);
  assert.ok(legal, "fallback langkah tidak legal");

  const direct = new ChessGame();
  direct.muteSounds = true;
  direct.reset();
  direct.trackZobrist = true;
  direct.zobristHash = direct.computeZobristHash();
  direct.searchRepetition = new Map([[direct.zobristHash, 1]]);
  direct.searchTT = new Map();
  direct.searchAborted = false;
  direct.searchDeadline = fakeNow + 100;
  const directBefore = JSON.stringify({
    board: direct.board,
    turn: direct.turn,
    kingPositions: direct.kingPositions,
    castlingRights: direct.castlingRights,
    enPassantTarget: direct.enPassantTarget,
    halfMoveClock: direct.halfMoveClock,
    history: direct.history,
    zobristHash: direct.zobristHash,
  });
  let directCalls = 0;
  Date.now = () => {
    directCalls += 1;
    return directCalls < 20 ? fakeNow : fakeNow + 100000;
  };
  try {
    direct.search(3, -Infinity, Infinity, 0);
  } finally {
    Date.now = realNow;
  }
  const directAfter = JSON.stringify({
    board: direct.board,
    turn: direct.turn,
    kingPositions: direct.kingPositions,
    castlingRights: direct.castlingRights,
    enPassantTarget: direct.enPassantTarget,
    halfMoveClock: direct.halfMoveClock,
    history: direct.history,
    zobristHash: direct.zobristHash,
  });
  assert.equal(direct.searchAborted, true, "deadline rekursif tidak membatalkan search");
  assert.equal(directAfter, directBefore, "search langsung tidak memulihkan state");
  assert.equal(
    direct.searchTT.has(direct.zobristHash),
    false,
    "TT menyimpan bagian search yang dibatalkan",
  );
};

(async () => {
  const engine = await loadEngine();
  ChessGame = engine.ChessGame;
  engineModule = engine;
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
