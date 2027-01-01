# ♟️ MEeL-Chess Model

This page documents **MEeL-Chess**, the local chess AI model bundled with the
Arcade Chess game (`arcade/chess/`). It covers the rules engine, evaluation,
search, difficulty levels (including the highest **Extreme/Berbahaya** level),
MEeL-Lens integration, tests, and known limits.

## Overview

MEeL-Chess is a pure JavaScript, dependency-free chess engine that runs in the
browser. It is one of three selectable bot models in **Lawan Komputer**
(Player-vs-Computer), alongside **Stockfish Lite** and full **Stockfish**; it is
also the lightweight review engine in **MEeL-Lens**. The same `ChessGame` class
implements the legal-move rules used by local and LAN games. Older changelog
entries and documentation may still refer to the chess model as "MEeL Engine";
the current model name is **MEeL-Chess**.

The MEeL-Chess model is deterministic apart from the intentional randomness in
the Easy level and the benchmark RNG injection. Stockfish Lite runs locally from
bundled WebAssembly assets. Stockfish Lite and local Full worker/WASM assets
are downloaded from the local server on first use and cached automatically in
browser Cache Storage; later loads check that cache first and fall back to the
local server when the cache is missing, evicted, or unavailable (including
browsers without Cache Storage). Stockfish Full needs no confirmation dialog
when the local asset is available. Only when the local asset is missing does it
fall back to an on-demand remote WASM download (pinned unpkg CDN) after explicit
user consent; if neither source works, Full is disabled and Lite/MEeL-Chess
remain available. Availability uses a lightweight HEAD probe (cached briefly):
local first, then the pinned unpkg CDN only when local is missing; downloads
must match the expected decoded size and SHA-256 and are staged internally in
Cache Storage so the bundled worker can load them. There is no engine-cache
management UI in history or settings.
There are no application backend calls or new API endpoints. Local history,
saved Game Review, live **Belajar** mode, and the last local/vs-AI game snapshot
use browser storage only (IndexedDB `meel-chess`, `localStorage` key
`meelChessLastGame`; Cache Storage `meel-chess-engines-v1` is used internally
for automatic Lite/Full engine caching and remote Full fallback).

## Architecture

| Layer | File | Responsibility |
|---|---|---|
| Engine facade | `arcade/chess/assets/model-chess/meel-default/engine.js` | Exports `ChessGame`; injects `sounds` into rules and attaches module methods to the prototype |
| Rules | `arcade/chess/assets/model-chess/meel-default/rules.js` | Board reset, legal moves (castling, en passant, promotion), FEN/UCI notation, Zobrist/board hashes, check/termination rules, `executeMove` |
| State | `arcade/chess/assets/model-chess/meel-default/state.js` | `cloneState`, `restoreState`, `simulateRawMove`, `applyMove`, `undoMove` |
| Evaluation | `arcade/chess/assets/model-chess/meel-default/evaluation.js` | Material/PST, pawn structure, king safety, mobility, tapered evaluation |
| Search | `arcade/chess/assets/model-chess/meel-default/search.js` | Move ordering, SEE, PVS/alpha-beta, quiescence, TT, null move, LMR, repetition, deadlines |
| AI + constants | `arcade/chess/assets/model-chess/meel-default/ai.js`, `arcade/chess/assets/model-chess/meel-default/constants.js` | Easy picker, `getBestMove`/difficulty dispatch, `lastSearchInfo`; piece values, difficulty settings, Zobrist tables, PST, mate helper |
| Game UI | `arcade/chess/assets/js/main.js` | Model-first bot setup (`MEeL`, `Stockfish Lite`, `Stockfish`), local **Lawan Teman** name setup card before play, difficulty labels/Elo ranges, async Stockfish move scheduling with fallback, board rendering, LAN sync, automatic cache-first Stockfish loading / remote consent+progress, undo in local/vs-AI games, resign in local/vs-AI/online games, Learn lock/restore, Learn model selector (`Stockfish Lite`/`Stockfish`/`MEeL-Chess`), local game/review saving |
| Opening book | `arcade/chess/assets/js/opening-book.js` | 24-line, 8-ply position-prefix book for all AI levels; disabled in benchmark/harness/review |
| Local storage | `arcade/chess/assets/js/chess-db.js` | IndexedDB `meel-chess` (`games`, `reviews`, `settings`, `engineCache`) with in-memory fallback and 50-game cap |
| Last game | `arcade/chess/assets/js/last-game.js` | `localStorage` key `meelChessLastGame`: validated snapshot of the latest local/vs-AI moves, mode, AI settings, local player names, orientation, result (including stalemate side), and locked Learn state |
| History UI | `arcade/chess/assets/js/history.js` | Redesigned local history overview, mode/review filters, sorting, bulk selection/deletion, PGN export per saved game, warnings, storage usage, player-name titles, and clear outcome badges |
| PGN export | `arcade/chess/assets/js/pgn.js` | Converts saved local/vs-AI game records to standard PGN (headers for event/site/date/players/result, SAN movetext, `1-0`/`0-1`/`1/2-1/2`/`*`) and safe download filenames |
| Undo helper | `arcade/chess/assets/js/undo.js` | Computes undo depth (one ply for local; one or two plies for vs AI with no bot reply after undo) and rebuilds board state by replaying the retained move history |
| Result labels | `arcade/chess/assets/js/result-format.js` | Shared outcome text: bot/player win by color in vs-AI, named local winner by color, and draw reasons (threefold repetition, no legal moves with side, insufficient material, 50-move rule, agreement) |
| Live learn | `arcade/chess/assets/js/learn.js` | Locked per-game live feedback; both sides in local games or human moves only vs AI; selectable analysis model (Stockfish Lite default, Stockfish Full, or MEeL-Chess) with fallback chain; pause/resume |
| Engine resolver | `arcade/chess/assets/js/engine-cache.js` | Browser-side engine resolution helper (no cache UI): first Stockfish Lite/Full load downloads local worker+WASM and writes them internally to Cache Storage; later loads are cache-first with local-server fallback when cache is empty/evicted/unavailable/not writable; remote Full fallback stages verified decoded bytes in Cache Storage after explicit consent; availability probes local first |
| Accessible controls | `arcade/chess/assets/js/ui-select.js` | Progressive enhancement for native selects with accessible listbox/keyboard controls while preserving native IDs and values |
| Boot parser | `arcade/chess/controller/boot_config.php` | `?bot=` query parsing and aliases |
| Review adapter | `arcade/chess/assets/js/lens-engines.js` | Registry for Stockfish Lite (`stockfish`), full Stockfish (`stockfish-full`), and MEeL-Chess; shared by MEeL-Lens and Stockfish bots |
| Review analysis | `arcade/chess/assets/js/lens-analysis.js` | Shared classification, win-probability/accuracy, and SEE-based sacrifice detection used by MEeL-Lens and Learn Mode |
| Tests | `tests/arcade/js/chess-engine.harness.js` | Manual Node harness for rules, search, evaluation, and level diagnostics |
| Local tests | `tests/arcade/js/chess-local.harness.js` | Manual Node harness for storage, history cap/delete, internal engine-cache save/remove flow, cache-first local loading with server fallback and no-Cache-Storage direct fallback, removed cache UI contract, custom-select accessibility, review engine registry, last-game localStorage (including local names/stalemate/resign side), result labels/local-name setup contract, undo flow, PGN export, resign local/vs-AI flow, and Learn model selection/human-only/fallback behavior |

The engine exposes a single `ChessGame` class. Rules, state, and constants load
eagerly, while the AI modules (`evaluation.js`, `search.js`, `ai.js`) load
lazily via `import()` on first use; AI/review callers must `await game.loadAi()`
before `getBestMove(color)` or `evaluateBoard()`. `getBestMove(color)` returns a
legal move object and fills `lastSearchInfo` with the completed depth, nodes,
score, and pruning counters.

## Board & Rules

- 8×8 board with a–h / 1–8 coordinates and Cburnett SVG pieces in the UI.
- Legal move generation covers castling (including through-check rules),
  en passant, promotion (queen/rook/bishop/knight), and check evasion.
- Game termination covers checkmate, stalemate, 50-move rule, threefold
  repetition, and insufficient material.
- Incremental Zobrist hashing is used for repetition detection and the
  transposition table; the en passant file is hashed only when a legal en
  passant capture exists.
- FEN export and UCI move conversion are available for tests and tooling.

## Evaluation

The evaluation is a tapered, color-symmetric score in centipawns. It combines:

- material (`p=100`, `n=320`, `b=330`, `r=500`, `q=900`), piece-square tables,
  and a king middlegame/endgame blend based on remaining non-pawn material;
- bishop pair, rook on open/semi-open files, doubled/isolated/connected/passed
  pawns, and pawn-shield king safety;
- piece mobility for knights, bishops, rooks, and queens;
- an 8 cp side-to-move tempo bonus.

`evaluateBreakdown()` exposes the individual terms for debugging and tests.
The score is relative to the side to move inside the search and is always
white-positive when exposed through the evaluation API.

## Search

MEeL-Chess uses negamax alpha-beta with:

- iterative deepening and aspiration windows around the previous score;
- principal variation search (PVS) at the root;
- quiescence search for captures (up to 4 quiescence plies) and check evasions;
  checkmate, stalemate, and insufficient material are resolved before stand-pat,
  and check evasions use a separate 8-ply check-chain cap that returns a safe
  draw/unknown score instead of static evaluation;
- a transposition table (up to 200,000 entries) with board-hash verification
  for deeper entries;
- null-move pruning, late move reduction (LMR), and killer/history move
  ordering;
- static exchange evaluation (SEE) for capture ordering;
- repetition and 50-move awareness inside the search, with the repetition map
  seeded from the full game `positionHistory` using consistent Zobrist
  identities;
- recursive deadline abort in the root, search, and quiescence; aborted searches
  unwind state, skip TT stores, and keep the last completed iteration's move
  and score;
- an optional `nodeLimit` used by manual benchmarks.

The search runs synchronously in the browser main thread. Time caps are soft:
the engine checks the deadline at the root and recursively inside search and
quiescence and may exceed the nominal cap by the current node. Iterations at
depth 1–2 are explicitly exempt from the deadline so they always finish under
normal AI play; depth ≥3 is bounded by the deadline. The UI schedules AI moves
with a small delay so the board repaints before a search starts.

## Difficulty Levels

| Level | Internal key | UI label (ID / EN) | Search settings | Elo range / UI detail |
|---|---|---|---|---|
| Easy | `easy` | Mudah / Easy | depth 1, 25% blunder chance from top 4 moves within 90 cp | 750-950 |
| Medium | `medium` | Sedang / Medium | depth 2, no time cap | 1500-1650 |
| Hard | `hard` | Sulit / Hard | iterative depth 4, 900 ms cap | 1950-2100 |
| Expert | `expert` | Ahli / Expert | iterative depth 6, 1800 ms cap | 2300-2450 |
| Extreme | `extreme` | Berbahaya / Dangerous | iterative depth 8, 2600 ms cap, check extension (max 4 per line) | 2400-2550 |
| Expert - Upgrade | `expert-upgrade` | Expert Upgrade | WASM SIMD search in a Web Worker, 4000 ms max | UI button: `Expert Upgrade`; ~2500 target (no anchor yet); head-to-head +417 vs `expert`, +280 vs `extreme` |
| Extreme - Upgrade | `extreme-upgrade` | Extreme Upgrade | WASM SIMD search in a Web Worker, 6000 ms max | UI button: `Extreme Upgrade`; pre-optimization summary ~2476 (95% CI 2419–2540; run `merged`); head-to-head +374 vs `extreme` |

In the UI, the five standard levels appear in order (Easy, Medium, Hard, Expert,
Dangerous), followed by a separate **Upgrade Mode** group with
`Expert Upgrade` and `Extreme Upgrade`
and a note that both are stronger than their standard counterparts. The upgrade
group is hidden when a Stockfish model is selected. The ~2500 target and
pre-optimization ~2476 summary stay documented on the benchmark page rather
than in button labels so they are not mistaken for absolute Elo ratings
comparable to the head-to-head results. This order is supported by run
`h2h-20261225-extreme-vs-expert-upgrade`: `expert-upgrade` beat JS `extreme`
34W/12D/2L (83.33%, +280 Elo, 95% CI +191…+394, 0 failures/traps).

URL boot accepts `?bot=easy|medium|hard|expert|extreme`; Indonesian aliases
`mudah`, `normal`, `sukar`, `ahli`, `master`, `berbahaya`, and `ekstrem` are
also accepted. Unknown values fall back to `easy`.

### Bot models

The bot setup chooses a model first, then color and difficulty:

| Model | Levels | Play behavior |
|---|---|---|
| `MEeL` | Easy, Medium, Hard, Expert, Extreme + Upgrade Mode group (Expert - Upgrade, Extreme - Upgrade) | Local MEeL-Chess search with the Elo ranges above; upgrade modes use the WASM SIMD core |
| `Stockfish Lite` | Easy–Expert | Stockfish 19 Lite Single WASM with nominal `UCI_Elo` 1320/1600/1900/2400, depth 4/6/8/12, and movetime 250/400/700/1200 ms |
| `Stockfish` | Easy–Expert | Stockfish 19 full Single WASM (worker JS local; local asset cached automatically and loaded cache-first with local-server fallback, or from the pinned unpkg CDN on-demand only when local is missing) with the same level mapping; full WASM is `99,169,054` decoded bytes (~73 MB Brotli), and the option is disabled if neither local nor remote source is available |

Stockfish levels show only the difficulty name, not MEeL Elo ranges. Stockfish
uses `UCI_LimitStrength true` with nominal `UCI_Elo` anchors; these anchors are
not calibrated MEeL ratings. Full Stockfish WASM is not committed: when the
local full asset is served, the bundled worker caches it automatically in
Cache Storage on first use with no confirmation dialog, then serves later
loads from cache first with local-server fallback when the cache is missing,
evicted, or unavailable. Only when the local asset is missing does the UI show
an explicit consent for the pinned remote unpkg CDN on-demand download, with
progress and cancel; the WASM must match the expected decoded size and pinned
SHA-256 and is staged internally in Cache Storage so the worker can load it. If Full is unavailable from every source, its option is
disabled and play falls back in order: Stockfish Lite → MEeL. If an engine fails at load or search time,
the same fallback order applies (Full → Stockfish Lite → MEeL). History records
the requested model and the effective `aiModelUsed` when different. The opening
book has priority over all bot models for the first 8 plies.

## Extreme (Berbahaya) Design

The Extreme level is the highest MEeL-Chess variant. It is intentionally a
separate configuration so the existing Easy–Expert levels keep their measured
behavior and Elo ranges.

- **Deeper search:** maximum depth 8 instead of 6, with a 2600 ms soft cap
  instead of 1800 ms.
- **Check extension:** positions where the side to move is in check are
  searched one ply deeper, capped at 4 extensions per line to prevent endless
  forcing sequences. The root position is extended as well.
- **No shared-level regression:** check extension is enabled only for
  `extreme`; existing levels keep their previous search flags and parameters.
- **Measured result:** 2469 estimated Elo (95% CI 2416–2527; UI range
  **2400-2550**) from the 144-game final Extreme run: 84 wins, 37 draws, 23
  losses, scoring 77.1% against nominal `2200` and 65.3% against `2400`. It is
  clearly above Expert on the nominal scale, with the caveat that Expert and
  Extreme were measured in separate runs.

The benchmark method, anchors, confidence intervals, and limitations are
recorded on the [AI Elo Benchmark](benchmark.md) page.

### Upgrade modes (WASM)

`expert-upgrade` ("Ahli - Upgrade") and `extreme-upgrade` ("Berbahaya -
Upgrade") are separate MEeL-Chess levels that leave the original Expert and
Extreme configurations untouched. Their search core is an original C++ engine
compiled to WebAssembly with Emscripten `-O3`, LTO, and SIMD (`-msimd128`),
served from `arcade/chess/assets/model-chess/meel-upgrade/` as Brotli
`engine.wasm.br` (150,906 bytes / ~147 KiB, generated locally from the C++
source; build outputs are not tracked in Git).
The browser loads that Brotli asset directly into `WebAssembly.instantiate`
and runs the search inside a module Web Worker
(`assets/js/meel-wasm.js` + `assets/model-chess/meel-upgrade/worker.js`), keeping the board UI
responsive during the 4-second (Expert - Upgrade) and 6-second (Extreme -
Upgrade) budgets. If WASM loading/search fails, the mode falls back to the
existing JavaScript Expert/Extreme search. The runtime is rebuilt with a 1 MiB
WASM stack (Emscripten's 64 KiB default could overflow and trap in deep
searches). A pre-optimization 144-game summary run (`merged`) measured
`extreme-upgrade` at ~2476 Elo (95% CI 2419–2540) against anchors 2200/2400,
with 0 failures and 0 over-budget moves; see the [AI Elo Benchmark](benchmark.md).
The engine was later optimized (integer SIMD NNUE dot products, fused
incremental NNUE updates, bitboard pawn/handcrafted evaluation, target-square
SEE attacker generation, immediate play when only one root move is legal, and a
50%-budget soft stop when the best move and score stabilize while keeping
4000/6000 ms as caps). In the post-optimization head-to-head run
`h2h-20261224-final` (production budgets, 24 shared openings played with both
colors, 48 games per pair), `expert-upgrade` scored 41W/6D/1L (91.67%, +417 Elo,
95% CI +307…+597) against `expert`, and `extreme-upgrade` scored 38W/10D/0L
(89.58%, +374 Elo, 95% CI +280…+504) against `extreme`; all 96 games were
valid and replay-verified with zero traps/errors. The follow-up
`h2h-20261225-extreme-vs-expert-upgrade` run (48 games, 24 openings × 2 colors,
10 workers) showed `expert-upgrade` also beat JS `extreme` 34W/12D/2L (83.33%,
+280 Elo, 95% CI +191…+394; 87.5% White, 79.2% Black) with 0 failures/traps, so
both upgrade modes are placed after the standard levels in the UI's Upgrade
Mode group. These are relative head-to-head gains, not absolute
Stockfish-anchored Elo, so the ~3000 anchor target remains unmet and
`expert-upgrade` still has no direct Stockfish-anchor measurement (target
~2500). The NNUE weights were subsequently retrained as a direct 768→128→1
model on 90,252 Stockfish-labeled positions (85,862 train, 4,390 validation);
validation MAE is 221.3 cp, correlation is 0.910, and Q12 simulation has no
clipping. Direct evaluation replaces handcrafted evaluation in the Upgrade path. A
baseline-WASM-vs-JS match has completed, but it used the old baseline WASM, not
the direct-128 weights, so it does not validate the new model's strength. The
Elo figures above remain from the previous build.

## MEeL-Lens Integration

MEeL-Lens selects a review engine from a registry:

- **Stockfish Lite** (`stockfish`, default): Stockfish 19 Lite Single in a Web
  Worker with MultiPV 2.
- **Stockfish** (`stockfish-full`): Stockfish 19 full Single in a Web Worker
  with MultiPV 2; available for Game Review and as a bot model.
- **MEeL-Chess** (fallback/lightweight): replays the position and calls
  `getBestMove()`, using `scoreCp`/`scoreMate` from `lastSearchInfo`.
- **MEeL-upgrade** (`meel-upgrade`): runs the compiled WASM+NNUE upgrade engine
  in its Web Worker (`meel-wasm.js`) for review and Learn Mode analysis.

The review presets map to `medium` (Cepat), `hard` (Seimbang), and `expert`
(Mendalam) for MEeL-Chess, to 600/1200/2400 ms search budgets for MEeL-upgrade,
and to depth/movetime presets for both Stockfish engines (full Stockfish uses
slightly deeper budgets). Saved reviews keep their
engine ID; older reviews using `stockfish` remain compatible with Stockfish
Lite. For local and vs-AI games, review data is saved in IndexedDB and resumes
when the saved game is opened from history.

### Move classification

MEeL-Lens saved reviews and Learn Mode share `classifyMove` and
`detectSacrifice` from `lens-analysis.js`. The Game Review summary follows the
Chess.com-style icon list: **Brilian** (`!!`, teal), **Bagus** (`!`, blue-gray),
**Tricky** (`!?`, purple), **Buku** (book icon, tan), **Terbaik** (`★`, green),
**Sangat Baik** (thumbs-up, green), **Baik** (`✓`, light green), **Tidak
Akurat** (`?!`, yellow), **Kesalahan** (`?`, orange), **Terlewat** (`✕`, coral),
and **Blunder** (`??`, red); forced moves (`Terpaksa`) remain a separate badge
and are not counted in the 11-row summary. Labels/icons are based on Chess.com
Help Center's Game Review classification guide (Expected Points model and
special-move rules), but the exact cutoffs remain this project's own heuristic.

Classification uses win-loss change, best-move match, gap to the second
candidate, forced moves, mate evaluation, and shared SEE sacrifice detection
(`detectSacrifice` from `lens-analysis.js`). **Brilian** requires a best or
near-best move, a detected sacrifice (moved piece worth ≥3 pawns, net SEE loss
≥2 pawns), at least 55% win probability after the move, and not already being
completely winning before the move. **Bagus** is a best move with a ≥250 cp
second-best gap, or a ≥150 cp gap plus a critical win-probability swing. **Tricky** is a non-best,
non-forced Good/Inaccuracy-range move (2–10 win% loss) that is a sacrifice or
creates a fork, checkmate threat, or check, is not a retreat or simple recapture
of the previous move's destination, and when the best move makes the same kind
of threat. **Terlewat** marks missed mate/winning chances; **Tidak Akurat**,
**Kesalahan**, and **Blunder** use increasing win-loss ranges. Book moves come
from the small local opening book and are marked **Buku**. Sacrifice detection
runs static exchange evaluation (SEE) on the destination square from the
before/after boards; optional opponent legal moves restrict the recapture
filter. `classifyMove` also returns boolean `sacrifice` and `tricky`
properties. This is a heuristic: deeper recaptures are treated as pseudo-legal,
pins/check are ignored, and Tricky's fork/check/mate-threat checks are
approximate, so it should be revisited if classification disputes appear.

### Learn Mode

**Belajar** must be enabled before a game starts and is locked for that game.
The bot setup switch can be changed before **Mulai**; AI games lock on Start,
local games lock on the first move, and LAN/online games disable Learn Mode.
Restored saved games restore the locked Learn session state from the snapshot,
and hydration never enables Learn mid-game. In local games Learn Mode analyzes
and classifies both sides; in vs-AI games it analyzes and classifies only the
human player's moves. Pre-move hints/suggestions and their
`is-learn-from`/`is-learn-to` highlights are not shown. Instead, after a human
move the Learn panel shows the post-move classification indicator, explanation,
accuracy, evaluation change, and best move. The analysis model is selectable
before the game starts/locks: **Stockfish Lite** (default, depth 8, 180 ms,
MultiPV 2), **Stockfish** full (depth 10, 300 ms, MultiPV 2, with explicit load
consent/cache and full → Lite → MEeL fallback), **MEeL-Chess** directly, or
**MEeL-upgrade** (WASM+NNUE, 800 ms per analysis, falling back to MEeL-Chess).
Live analysis pre-analyzes the position after every move so the next human move
only needs its after-move search; the latest human move pair (or latest move
pair in local games) is still enqueued and resumes after closing the Lens view.
Classification uses the same
shared `classifyMove`/`detectSacrifice`/book-classification logic as MEeL-Lens.

### History & engine cache

Before a local **Lawan Teman** game starts, the setup card asks for White and
Black player names (defaults `Pemain 1`/`Pemain 2`); the names appear on the
board player strips, are stored with saved games and the last-game snapshot,
and are restored when loading the last game. The redesigned local history view
shows summary cards (total games, completed reviews, vs-AI human-side average accuracy), mode
and review-status filters, newest/oldest sort, bulk selection and confirmed
single/selected/clear-all deletion, a 50-slot usage meter, near-limit warnings,
browser storage usage estimate. History titles include local player names and outcome
badges clearly identify the winner — `bot menang sebagai putih/hitam` or
`pemain menang sebagai putih/hitam` in vs-AI, the local player name by color,
and `permainan seri · <reason>` for draws (`3 langkah berulang`, `tidak ada
langkah legal (putih|hitam)`, `kehabisan bidak`, `aturan 50 langkah`, or
`kesepakatan`; stalemate side comes from the saved result or final FEN).
Per-game accuracy and the average accuracy card apply only to vs-AI games and
use the human player's side only (one value per game); local **Lawan Teman**
reviews remain available but do not contribute accuracy or the average.
Native checkboxes, switches, and selects are progressively replaced by
accessible custom controls while preserving the native select IDs/values.
Local history stores at most **50 games** and only local or vs-AI games;
LAN/online games are not saved. At 50
games, saving a new game is blocked until the user deletes at least one game;
deletion is never automatic. Warnings appear from 40 games (near limit) and 45
games (critical). Local history and settings never leave the browser; if
IndexedDB is unavailable, storage falls back to memory for the current session.

**Undo and resign (local / vs AI):** the header **Urungkan** button is available only before game over; online/LAN games do not expose undo. In **Lawan Teman** each press removes exactly one ply (one move by the active side), and the board auto-flip is restored to face the player whose turn it is. In **Lawan Komputer** undo removes the human move plus the bot reply (or only the human move while the bot is thinking), cancelling any pending AI timer/worker and never scheduling another bot move after undo; if only an AI opening move exists there is nothing to undo. Replaying the retained history restores board, captures, castling, en passant, promotion, clocks, repetition, and last-move highlight. Undo after game over is intentionally unavailable. **Menyerah** is available from the action card in local, vs-AI, and online games (online still notifies the server): local resignation records the current side as the resigning side and awards the opponent, while vs-AI resignation awards the bot and cancels pending AI work. Resignation records `status: "resign"` with the winner and is saved to history/last-game snapshots.

**PGN export:** each saved game in the local history list has an **Ekspor PGN** button that downloads a `.pgn` file. PGN headers include event (`MEeL-Chess - Lawan Teman` or `Lawan Komputer`), site (`Lokal`), date (local date from the finish timestamp), White/Black player names (local names or `Pemain` vs bot model/difficulty), and result (`1-0`, `0-1`, `1/2-1/2`, or `*`). Movetext uses the stored SAN/algebraic moves with move numbers; PGN export is for saved local/vs-AI history only, and PGN import is not implemented.

There are no Save/Delete engine-cache controls in history or settings.
Stockfish Lite and local Full worker/WASM assets are downloaded from the local
server on first use and cached automatically in Cache Storage
`meel-chess-engines-v1`; subsequent loads are served cache-first by the service
worker, with fallback to the local server when the cache is missing, evicted,
unavailable, or cannot be written. When the local Full asset is missing, the
confirmed remote on-demand fallback (pinned unpkg CDN) stages the verified
decoded WASM/worker bytes internally in Cache Storage (without `Content-Encoding`
to avoid double-decompression) so the bundled worker can load them; if the local
and remote sources both fail, Full is disabled and Lite/MEeL-Chess remain usable.

The most recent local or vs-AI game is also snapshotted to `localStorage` after
every move. **Muat Permainan Terakhir** restores an unfinished snapshot's moves,
mode, AI model/level and color, local player names, board orientation, and
locked Learn state. It is hidden/disabled and ignores clicks while the current
game is over, rejects terminal snapshots (for example a checkmate stored before
**Mulai Baru**) through `isResumableLastGame`, so a finished position cannot be
reloaded from this button. Invalid snapshots are cleared, hydration never
enables Learn Mode mid-game, and LAN/online games are never snapshotted.

## Files & Tests

- `arcade/chess/assets/model-chess/meel-default/engine.js` — thin `ChessGame` facade (audio injection and prototype composition).
- `arcade/chess/assets/model-chess/meel-default/` — modules `constants.js`, `rules.js`, `state.js`, `evaluation.js`, `search.js`, and `ai.js`; loaders and harnesses copy the whole directory.
- `arcade/chess/assets/js/opening-book.js` — 24-line, 8-ply opening book used by normal local/vs-AI play for every level; benchmark and direct-match harnesses supply their own opening sets instead.
- `arcade/chess/assets/js/chess-db.js`, `last-game.js`, `result-format.js`, `lens-analysis.js`, `history.js`, `ui-select.js`, `learn.js`, `engine-cache.js`, `lens-engines.js`, `meel-wasm.js` — browser storage, last-game snapshot, outcome labels, shared classification/sacrifice detection, history/accessible controls, Learn Mode, internal engine resolution, review engine registry, and the upgrade WASM worker client.
- `arcade/chess/assets/model-chess/meel-upgrade/` — committed WASM upgrade runtime (`engine.wasm.br` Brotli, `worker.js` module worker); raw `.wasm`, Emscripten `engine.js`, C++ source, and build script are local/untracked build artifacts.
- `arcade/chess/assets/model-chess/stockfish/` — bundled Stockfish 19 Lite Single and full Single worker JS assets; the Lite `.wasm.br` asset is tracked, while full `.wasm.br` (`73 MB`) and raw `.wasm` files are gitignored/local optional or resolved on-demand for Full. `.htaccess` maps `.wasm` requests to `.wasm.br` with `Content-Encoding: br` and `application/wasm` when the browser accepts Brotli. License notices are in `Copying.txt` and `AUTHORS`.
- `tests/arcade/js/chess-engine.harness.js` — perft, tactical moves, legal
  moves per level, draw rules, Zobrist, TT, pruning, evaluation, SEE, search
  diagnostics, quiescence terminal/check cases, insufficient-material search,
  legal-en-passant hash consistency, historical repetition seeding, and
  deadline-abort state preservation.
- `tests/arcade/js/chess-local.harness.js` — memory storage fallback, settings,
  history status/limit/delete, internal engine cache save/remove/unsupported
  flow, cache-first local loading with server fallback and no-Cache-Storage
  direct fallback, removed cache UI contract, custom-select accessibility, last-game `localStorage`
  roundtrip/validation (including local player names and stalemate/resign side), result
  labels/local-name setup contract, undo flow, PGN export, resign local/vs-AI
  flow, review engine registry, and Learn human-only/fallback flow.
- `tests/arcade/js/chess-match.harness.js` — manual fixed-time/fixed-node
  match harness between engine versions.
- `tests/arcade/js/chess-lens.harness.js` — MEeL-Lens analysis classification
  tests, including shared SEE sacrifice detection and Brilliant conditions.
- `tests/arcade/unit/ChessEngineJsTest.php`, `ChessLocalJsTest.php`,
  `ChessLensJsTest.php`, and `ChessBootConfigTest.php` — PHPUnit wrappers.

Run the manual engine harness with:

```bash
node tests/arcade/js/chess-engine.harness.js
```

## Benchmark

The empirical Elo results are maintained separately in
[AI Elo Benchmark](benchmark.md). The benchmark harness lives in the
gitignored `benchmark/chess-elo/` folder and is not part of `node --test` or
`composer test:all`.

## Limitations

- **Relative Elo only:** benchmark ratings are relative to the nominal
  Stockfish 19 Lite `UCI_Elo` scale, not FIDE or online ratings.
- **No endgame tablebase:** theoretical endgames can be slow or drawish.
- **Single-threaded JavaScript:** search speed depends on the browser, device,
  and CPU load. Time caps are soft and hardware-dependent.
- **Opening book scope:** the built-in book covers only 24 lines / 8 plies and
  is used in normal play; benchmark results measure engine search with explicit
  benchmark openings, not the book.
- **Review depth:** MEeL-Lens uses the MEeL-Chess level selected by the preset;
  Stockfish Lite or full Stockfish is stronger when available. Full Stockfish
  is much larger and slower to initialize; its WASM loads directly from the
  local server asset, or from the pinned unpkg CDN on-demand only when local is
  missing, and the option is disabled when neither source is available
  (play/review/Learn falls back to Lite or MEeL-Chess).
- **Stockfish bot ratings are nominal:** Stockfish Easy–Expert anchors use
  nominal `UCI_Elo` plus depth/movetime caps and are not empirically calibrated
  in this project.
- **Benchmark and classification caveats:** MEeL Elo ranges in the table are
  relative estimates from the existing manual benchmark runs, not universal
  ratings, and were not rerun for this on-demand Full/Learn/history update.
  Move classifications and accuracy are heuristic coaching signals from the
  configured search depth; Brilliant depends on the shared SEE sacrifice
  heuristic above and is not an objective verdict.
- **Local-only history:** local history/reviews are browser-local (IndexedDB,
  max 50 games) and the last-game snapshot uses `localStorage`; both can be lost
  if browser storage is cleared or evicted. LAN/online games are not saved or
  snapshotted locally, and there is no server sync.
- **Stockfish assets use Brotli / cache-first loading:** deployments ship the
  Lite `.wasm.br` asset and may provide full `.wasm.br`/raw `.wasm` locally
  (above the upload limit, so not committed). Stockfish Lite and local Full
  worker/WASM assets are downloaded from the local server on first use and
  cached automatically in Cache Storage without confirmation, then served
  cache-first with local-server fallback when the cache is missing, evicted,
  unavailable, or cannot be written. Only when local Full is unavailable does
  it use the pinned unpkg CDN on-demand after explicit consent.
  Remote Full requires network/CORS access and WebCrypto for SHA-256
  verification; fallback remote is `99,169,054` decoded WASM bytes (~73 MB
  Brotli; `99,197,314` bytes with the bundled worker) and is staged internally
  in Cache Storage so the worker can load it. Local assets and Stockfish Brotli
  assets require Brotli content-encoding support (current browsers support it).
  Offline/PWA implementation is not part of this update.
- **No engine-cache UI:** history/settings have no Save/Remove cache controls;
  caching is automatic and internal. Browser Cache Storage can still be evicted
  or cleared, and browsers without usable Cache Storage fall back to direct
  local-server loading. Cache Storage `meel-chess-engines-v1` is used internally
  for cached Lite/Full assets and verified remote Full fallback.
- **Upgrade build artifacts are untracked:** only `engine.wasm.br` and the
  module worker are committed; `engine.wasm`, `engine.js`, `engine.cpp`, and
  `build.sh` are local build/training artifacts.
- **Upgrade Elo is only partially measured:** a pre-optimization 144-game
  summary run (`merged`) measured `extreme-upgrade` at ~2476 Elo (95% CI
  2419–2540) against Stockfish Lite anchors 2200/2400; raw PGNs/logs for that
  run were unavailable, so it was not independently replay-audited or broken
  down by opening/color. The optimized runtime later beat `expert` by +417 Elo
  and `extreme` by +374 Elo in the replay-validated 96-game head-to-head run
  `h2h-20261224-final` (91.67% and 89.58% scores, 0 failures), and in the
  follow-up 48-game run `h2h-20261225-extreme-vs-expert-upgrade`,
  `expert-upgrade` beat JS `extreme` by +280 Elo (34W/12D/2L, 83.33%, 95% CI
  +191…+394, 0 failures). All of those head-to-head runs are relative only and
  are not Stockfish-anchored. UI buttons show only `Expert Upgrade` /
  `Extreme Upgrade`, without technology or time-budget suffixes, so they are not mistaken
  for absolute Elo comparisons; the ~2500 target and ~3000 anchor target remain
  unverified against anchors, and the original Expert/Extreme levels keep their
  existing measured ranges.
- **PGN export, no PGN import:** saved local/vs-AI history games can be
  exported as PGN files from the history list; PGN import is not implemented,
  and online room moves remain on the server for LAN play.
