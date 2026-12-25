# 📊 AI Elo Benchmark

This page reports the empirical strength of the five Arcade chess AI levels
(Easy, Medium, Hard, Expert, Extreme/Berbahaya) against Stockfish 19 Lite WASM.
It covers two final runs on the same nominal scale, opponent build, and legacy
12-opening set: the **576-game Easy–Expert run** (`full-20261222`, 144 games per
level) and the **144-game Extreme run** (`extreme-20261222`, 72 games vs `2200`
and 72 vs `2400`). A separate aggregate summary for the WASM
`extreme-upgrade` mode from run `merged` (144 games, 72 per anchor) is also
reported below; raw games/logs for that run were unavailable. A later 96-game
head-to-head run (`h2h-20261224-final`) compares both upgrade modes directly
against their production JS baselines on shared openings, with replay
validation. A follow-up 48-game run (`h2h-20261225-extreme-vs-expert-upgrade`)
compares `extreme` JS against `expert-upgrade` to check cross-mode placement.
The manual benchmark harness lives in the gitignored
`benchmark/chess-elo/` folder and is not part of `node --test` or
`composer test:all`.

## Executive Summary

The Easy–Expert run played **576 final games** (144 per difficulty), preceded by
**288 screening games** and **192 anchor-calibration games**. The Extreme run
played **144 final games** with no separate screening or calibration phase.
Every final game in both runs passed move-by-move replay validation; there were
no crashes, illegal moves, or time forfeits in the final sets. The estimates
below use only the 720 final games across both runs; the Easy–Expert screening
and calibration games are used for anchor selection and scale diagnostics.

Estimated relative Elo on the nominal Stockfish `UCI_Elo` scale (95% bootstrap
confidence interval):

- **Easy:** 860 (95% CI 775–926; UI range **750-950**)
- **Medium:** 1563 (95% CI 1513–1616; UI range **1500-1650**)
- **Hard:** 2015 (95% CI 1951–2078; UI range **1950-2100**)
- **Expert:** 2358 (95% CI 2304–2414; UI range **2300-2450**)
- **Extreme:** 2469 (95% CI 2416–2527; UI range **2400-2550**)

The five levels separate on the nominal scale: every adjacent pair has
non-overlapping 95% confidence intervals (Easy < Medium < Hard < Expert <
Extreme). Easy is extrapolated well below the minimum nominal anchor; Medium
sits near 1560; Hard is just above 2000; Expert is around 2360; Extreme is
around 2470, scoring 77.1% against the `2200` anchor and 65.3% against `2400`.
Expert and Extreme were measured in separate runs, so the narrow gap between
their confidence bounds (2414 vs 2416) should not be over-interpreted.

The headline scale uses the nominal `UCI_Elo` labels configured on Stockfish,
not the self-play anchor ratings; the calibration below shows why those labels
must not be treated as a linear Elo ruler.

## Elo Results

Estimated Elo is relative to the nominal Stockfish `UCI_Elo` reference scale
(see [Limitations](#limitations)). The confidence interval is a 95% percentile
bootstrap interval over the final games. Win/Draw/Loss are final-game counts
and Games is their sum.

| Difficulty | Estimated Elo | Confidence Interval | Win | Draw | Loss | Games |
|---|---|---|---|---|---|---|
| Easy | 860 | 775–926 | 0 | 19 | 125 | 144 |
| Medium | 1563 | 1513–1616 | 77 | 26 | 41 | 144 |
| Hard | 2015 | 1951–2078 | 52 | 28 | 64 | 144 |
| Expert | 2358 | 2304–2414 | 64 | 38 | 42 | 144 |
| Extreme | 2469 | 2416–2527 | 84 | 37 | 23 | 144 |

Final anchor pairings (each difficulty played 144 games):

| Difficulty | Final anchors | Games per anchor |
|---|---|---|
| Easy | `w1`, `w2`, `1320` | 48 each |
| Medium | `1320`, `1600` | 72 each |
| Hard | `1900`, `2200` | 72 each |
| Expert | `2200`, `2400` | 72 each |
| Extreme | `2200`, `2400` | 72 each |

Extreme used the same anchor pair as Expert in a separate 144-game run
(`extreme-20261222`). That run had no initial screening or calibration phase;
its per-anchor confidence intervals are descriptive.

### Anchor Calibration

Stockfish's `UCI_Elo` labels are not linearly spaced in this build. A separate
self-play calibration (24 games per pair, two independent Stockfish 19 Lite
single-thread processes, `movetime 100`) gave the following relative ratings
anchored at `1320 = 1320`:

| Pair (A:B) | Games | Score B | Rating B | 95% CI |
|---|---:|---:|---:|---|
| `1320:1600` | 24 | 0.9792 | 1989 | 1790–2916 |
| `1600:1900` | 24 | 0.6042 | 2062 | 1931–2221 |
| `1900:2200` | 24 | 0.7292 | 2234 | 2091–2436 |
| `2200:2400` | 24 | 0.7500 | 2425 | 2292–2608 |
| `2400:max` | 24 | 1.0000 | 3927* | 3927–3927 |
| `1320:w1` | 24 | 0.3958 | 1247 | 1088–1378 |
| `w1:w2` | 24 | 0.4583 | 1218 | 1075–1351 |
| `w2:w3` | 24 | 0.6250 | 1307 | 1174–1473 |

\* `max` won all 24 games; its fitted value is an extrapolated lower bound.
`w1` is `UCI_Elo 1320` with `movetime 10`; `w2` is `UCI_Elo 1320` with
`go nodes 100`; `w3` is `UCI_Elo 1320` with `go nodes 1`; `max` is full-strength
Stockfish with `movetime 100`.

The main MEeL estimates therefore use the **nominal configured labels** as the
reference scale. In particular, a gap of 300 label units (for example `1600` to
`1900`) is not 300 Elo on this build. The weak anchors `w1`, `w2`, and `w3`
carry the nominal label `1320`; their self-play ratings show that they are
slightly weaker in practice, which adds model uncertainty to Easy.

## Performance Results

Thinking time is in milliseconds (ms) per MEeL move; nodes are MEeL search
nodes per move. CPU and RAM are per-game system snapshots. Stability records
replay failures, illegal moves, crashes, or timeouts in the final games.

| Difficulty | Avg thinking time | Max thinking time | Avg nodes | CPU | RAM | Stability |
|---|---|---|---|---|---|---|
| Easy | 0.2 ms | 3.34 ms | 18.7 | 15.1% avg / 45.9% max | 181 MB avg / 190 MB max | 144 valid, 0 replay failures |
| Medium | 6.2 ms | 58.88 ms | 713.4 | 13.4% avg / 18.2% max | 188.8 MB avg / 192 MB max | 144 valid, 0 replay failures |
| Hard | 91.6 ms | 907.4 ms | 9415.4 | 12.0% avg / 22.9% max | 197.5 MB avg / 218 MB max | 144 valid, 0 replay failures |
| Expert | 600.9 ms | 2400.4 ms | 74452 | 12.3% avg / 25.2% max | 218.8 MB avg / 220 MB max | 144 valid, 0 replay failures |
| Extreme | 1978.5 ms | 7888.04 ms | 252566.4 | 15.3% avg / 28.5% max | 240.9 MB avg / 262 MB max | 144 valid, 0 replay failures |

- Time caps are soft for Hard (900 ms), Expert (1800 ms), and Extreme (2600 ms):
  4 Hard moves, 489 Expert moves, and 3525 Extreme moves exceeded the nominal cap
  in wall-clock time (maxima 907.4 ms, 2400.4 ms, and 7888.04 ms); Easy and
  Medium have no time cap. Expert's average completed depth was 5.8 (maximum
  depth 6); Extreme's average completed depth was 7.
- All 720 final games across both runs passed replay validation with 0 replay
  failures and 0 invalid records. Checkmates / normal draws / stalemates /
  160-ply adjudications were: Easy 125/0/0/19; Medium 118/7/1/18; Hard
  116/7/0/21; Expert 106/12/0/26; Extreme 107/6/0/31. The 160-ply cap counts as a
  draw.
- System snapshots stayed below the 95°C thermal cutoff (max 82°C Easy, 83°C
  Medium, 83°C Hard, 84°C Expert, 83°C Extreme); the benchmark ran one game at a
  time with the existing `powersave` governor and no GPU.

## Anchored Upgrade Summary (`extreme-upgrade`, run `merged`)

A separate 144-game summary for the WASM `extreme-upgrade` mode (72 games each
against `2200` and `2400`) was recorded from run `merged`. Only aggregate
summary data was available; raw games/logs were not accessible, so per-opening
and color breakdowns and an independent replay audit could not be performed.
The summary reports **144/144 games completed, 0 failures**.

| Difficulty | Anchor | Games | W | D | L | Score | Est Elo | 95% CI |
|---|---:|---:|---:|---:|---:|---:|---:|---|
| `extreme-upgrade` | 2200 | 72 | 55 | 7 | 10 | 81.25% | 2455 | 2372–2561 |
| `extreme-upgrade` | 2400 | 72 | 39 | 12 | 21 | 62.50% | 2489 | 2410–2566 |
| **Overall** | — | **144** | **94** | **19** | **31** | **71.88%** | **2476** | **2419–2540** |

Performance summary: average thinking time **5546 ms**, maximum **6051 ms**,
**0 over-budget moves**, average **1,582,526 nodes**, average depth **10.17**,
and **8,779 total moves**. The maximum is 51 ms above the nominal 6000 ms cap
but is still counted as 0 over budget by the harness tolerance. Average
throughput is roughly 285k nodes/second, or about 13.89 billion nodes across
the run.

Compared with the original JS Extreme run (2469 Elo, 95% CI 2416–2527; average
1978.5 ms, 252,566 nodes, depth 7, 3525 over-cap moves), `extreme-upgrade`
uses substantially more time/nodes and depth but its estimated Elo is only
about 7 points higher; the confidence intervals overlap heavily. The ~3000
development target remains unmet in this summary, and `expert-upgrade` has not
been benchmarked against anchors yet. This summary also predates the subsequent
WASM optimization and stack fix, so anchored Elo, average time, and node counts
were not re-measured.

## Head-to-Head Upgrade Benchmark (run `h2h-20261224-final`)

The post-optimization WASM runtime was compared head-to-head against the
production JavaScript `expert` and `extreme` levels using the same harness
(`benchmark/chess-elo/head-to-head.mjs`, local/gitignored) and the exact
production worker/search code. Each pair played all 24 `openings-v2.json`
openings once with each color (48 games per pair, 96 total), with 10 parallel
worker processes, no opening book, no UI delay, and a 160-ply draw cap.
Upgrade modes used the production 4000 ms / depth 64 (`expert-upgrade`) and
6000 ms / depth 64 (`extreme-upgrade`) budgets; JS baselines used Expert's
1800 ms / depth 6 and Extreme's 2600 ms / depth 8. Every game was
replay-validated. Raw logs and summaries remain local/gitignored.

| Pair (production JS vs upgrade) | Games | W | D | L | Upgrade score | Elo diff | 95% CI | White / Black |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `expert` vs `expert-upgrade` | 48 | 41 | 6 | 1 | 91.67% | +417 | +307…+597 | 91.7% / 91.7% |
| `extreme` vs `extreme-upgrade` | 48 | 38 | 10 | 0 | 89.58% | +374 | +280…+504 | 89.6% / 89.6% |

All 96 games completed with **0 invalid records, 0 failures/traps, and 0 replay
errors**. Both upgrade levels scored positively with both colors, supporting
the conclusion that the optimized modes are stronger than their corresponding
JS baselines under these conditions. Representative performance (upgrade vs
JS): average thinking time 2902 vs 957 ms (Expert) and 4356 vs 2314 ms
(Extreme); average depth 12.09 vs 5.65 and 12.48 vs 6.41; average nodes
1,145,075 vs 41,124 and 1,853,680 vs 121,532. Max observed times were 4060 ms
(Expert upgrade), 6007 ms (Extreme upgrade), 1841 ms (Expert JS), and 2614 ms
(Extreme JS); the harness counted 0 moves over its cap+100 ms tolerance
allowance. These are relative head-to-head estimates on shared openings, not
absolute Stockfish-anchored ratings, and their budgets/conditions differ from
the anchor runs above.

## Cross-Mode Benchmark (`extreme` vs `expert-upgrade`, run `h2h-20261225-extreme-vs-expert-upgrade`)

The follow-up 48-game run compared production JavaScript `extreme` (2600 ms /
depth 8) against `expert-upgrade` (4000 ms / depth 64) using the same production
worker and search code, all 24 `openings-v2.json` openings once with each
color, 10 parallel workers, no opening book/UI delay, and 160-ply draw
adjudication. All 48 games were valid with 0 invalid records, 0 traps/errors,
and 0 replay-validation failures.

```bash
node benchmark/chess-elo/head-to-head.mjs --run h2h-20261225-extreme-vs-expert-upgrade --games 48 --max-plies 160 --workers 10 --pairs extreme-vs-expert-upgrade
```

| Pair (production JS vs upgrade) | Games | W | D | L | Upgrade score | Elo diff | 95% CI | White / Black |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| `extreme` vs `expert-upgrade` | 48 | 34 | 12 | 2 | 83.33% | +280 | +191…+394 | 87.5% / 79.2% |

There were 36 checkmates, 9 draws (3 of them 160-ply adjudications), and 0
stalemates; average game length was 104.83 plies. Representative performance:
`extreme` averaged 2118.83 ms (maximum 2625.49 ms), 6.63 average depth, and
120,981 nodes; `expert-upgrade` averaged 2908.23 ms (maximum 4005.13 ms), 12.7
average depth, and 1,373,884 nodes; the harness counted 0 moves over its
cap+100 ms tolerance allowance for either side. The `expert-upgrade` advantage
is significant on this sample and held with both colors (87.5% White, 79.2%
Black), so `expert-upgrade` is stronger than JS `extreme` despite its Expert-tier
name. This is a relative head-to-head estimate, not absolute Stockfish-anchored
Elo. `expert-upgrade` and `extreme-upgrade` have not been played directly
against each other; their order inside the upgrade group follows tier/budget,
not a measured ranking between the two.

## Strength Analysis

- **Ordering and separation:** The final nominal estimates are Easy 860 (95%
  CI 775–926), Medium 1563 (1513–1616), Hard 2015 (1951–2078), Expert 2358
  (2304–2414), and Extreme 2469 (2416–2527). Adjacent confidence intervals do
  not overlap, so the five levels are ordered as intended on this scale. Raw
  overall scores are not monotonic (Easy 6.6%, Medium 62.5%, Hard 45.8%, Expert
  57.6%, Extreme 71.2%) because each level faced a different anchor pair;
  compare the nominal estimates instead.
- **Cross-tier upgrade placement:** In the 96-game run, `expert-upgrade` beat
  `expert` (+417 Elo) and `extreme-upgrade` beat `extreme` (+374 Elo). The
  follow-up 48-game run showed `expert-upgrade` also beat JS `extreme` (+280
  Elo, 95% CI +191…+394, 83.33%), consistently with both colors. The UI
  therefore places both upgrade modes after the five standard levels in a
  separate **Upgrade Mode** group; these numbers are relative head-to-head
  results, not absolute Elo, and `expert-upgrade` vs `extreme-upgrade` has not
  been measured directly.
- **Per-anchor results:** Easy scored 1.0% vs 1320 (0W/1D/47L), 4.2% vs `w1`
  (0/4/44), and 14.6% vs `w2` (0/14/34), with no wins. Medium scored 87.5% vs
  1320 (59/8/5) and 37.5% vs 1600 (18/18/36). Hard scored 52.1% vs 1900
  (32/11/29) and 39.6% vs 2200 (20/17/35). Expert scored 59.7% vs 2200
  (32/22/18) and 55.6% vs 2400 (32/16/24). Extreme scored 77.1% vs 2200
  (48/15/9; estimated 2411, 95% CI 2337–2507) and 65.3% vs 2400 (36/22/14;
  estimated 2510, 95% CI 2444–2584). This supports the nominal ordering while
  showing that the label gap from 2200 to 2400 is small in practice for the
  top two levels.
- **Failure modes and game shape:** Easy's depth-1 random/blunder-limited move
  selection rarely survives tactical play: 125 of 144 games were checkmates,
  and all 19 draws were 160-ply adjudications. Medium (depth 2) converted
  strongly against 1320 but lost 36 games to 1600; its 26 draws included 18
  adjudications, 7 normal draws, and one stalemate. Hard (depth 4, 900 ms cap)
  was close to 1900 but lost 35 games to 2200; it scored 50.0% as White and
  41.7% as Black, with 21 adjudicated draws. Expert (depth 6, 1800 ms cap) was
  above 50% against both anchors but had 26 adjudicated draws and 12 normal
  draws, so converting advantages into wins remains the main gap. Extreme
  (depth 8, 2600 ms cap, check extension) converted more often: 107 checkmates
  and only 6 normal draws, with 31 adjudicated draws and 23 losses. Its 3525
  over-cap moves show the soft time cap is frequently exceeded on long searches.
- **Color and openings:** Medium (White 68.1%, Black 56.9%) and Expert (White
  64.6%, Black 50.7%) were stronger with White; Easy was essentially even
  (6.3% vs 6.9%) and Hard was slightly better with White (50.0% vs 41.7%).
  Extreme scored 72.9% as White and 69.4% as Black (72 games each). Opening
  scores varied with 12 games per opening: Medium Caro-Kann 79.2% vs London
  45.8%; Hard Italian 62.5% vs Slav/Caro-Kann 29.2%; Expert Sicilian Najdorf
  75.0% vs French 33.3%; Extreme French/Nimzo-Indian 83.3% vs King's Indian
  41.7%. Easy had no win in any opening (best 12.5% via draws). Opening samples
  are small, so these are descriptive, not stable opening evaluations.

## Recommendations

- **Keep the current level separation:** The final confidence intervals are
  disjoint on the nominal scale; avoid retuning levels based only on the small
  per-opening samples. Re-run the final tournaments after any engine or
  Stockfish-build change.
- **Easy:** If a stronger beginner level is desired, improve tactical safety
  and king safety before reducing the blunder/randomness window (currently
  depth 1, blunderRate 0.25, windowCp 90, randomPool 4). If it should remain a
  very weak level, keep it documented as extrapolated below the nominal 1320
  anchor; it won no final games.
- **Medium:** Focus on the gap against 1600 (37.5% score) and on converting
  draws: 18 of its 26 draws reached the 160-ply cap. Depth-2 tactical/endgame
  improvements or a selective deeper search are the first tuning targets.
- **Hard:** It is close to 1900 but below 2200; improve Black-side consistency
  and conversion (21 adjudicated draws) before increasing the 900 ms cap,
  which was rarely binding (4 moves over cap).
- **Expert:** It is the strongest of the original four levels (2358, above 50%
  vs both 2200 and 2400). Prioritize converting advantages (26 adjudicated plus
  12 normal draws) and improving Black play (50.7% vs 64.6% White). Review time
  management if the nominal 1800 ms cap needs to be strict (489 moves exceeded
  it in wall-clock time).
- **Extreme:** It is the strongest measured level (2469, 77.1% vs 2200 and
  65.3% vs 2400) and clearly above Expert on the nominal scale, with fewer
  draws than Expert. Keep it as the top MEeL level; if the 2600 ms soft cap or
  the 7888 ms maximum move time needs tightening, add stricter deadline checks
  inside the search (3525 moves exceeded the soft cap in this run). The 31
  adjudicated draws remain the main conversion target.
- **Sample size and cadence:** 144 final games per difficulty is enough to
  separate adjacent levels in this run, but individual anchor/opening cells
  remain noisy. Use the full 576-game Easy–Expert final budget plus a separate
  144-game Extreme run for the next release, and do not compare results across
  different Stockfish builds or hardware without re-running.

## Limitations

- **Relative Elo only:** estimates are relative to the nominal Stockfish 19
  Lite `UCI_Elo` scale running single-threaded; they are not absolute strength
  ratings and cannot be compared directly with FIDE or online Elo.
- **Source revision:** both final runs used the pre-modularization single-file
  `engine.js` (SHA-256 `98d8...`). The current modular facade plus `engine/`
  modules keeps the public API, difficulty settings, and intended evaluation,
  but its search-reliability fixes were applied after these runs; results were
  not re-run against the current modular source.
- **Two final runs:** the Easy–Expert levels come from the 576-game
  `full-20261222` run and Extreme from the separate 144-game
  `extreme-20261222` run. Both used the same MEeL engine hash, Stockfish Lite
  build, and legacy 12-opening set, but Extreme skipped screening/calibration,
  so cross-run comparisons carry extra uncertainty.
- **Anchored upgrade benchmark is summary-only:** the separate
  `extreme-upgrade` run `merged` reports aggregate totals only (144 games,
  W/D/L, estimated Elo, timing, node count, depth). Raw games, logs,
  engine/commit hash, opening and color breakdowns, and replay validation were
  not available for that anchor run, so it is weaker evidence than the
  720-game Easy–Expert/Extreme dataset above; `expert-upgrade` has no anchored
  Stockfish rating yet. The newer `h2h-20261224-final` run (96 games) and
  `h2h-20261225-extreme-vs-expert-upgrade` run (48 games) add fully validated
  relative head-to-head games for both upgrade modes and a cross-mode
  comparison, but neither is anchored to Stockfish and they cannot replace the
  absolute Elo estimates.
- **`UCI_Elo` labels are nominal and non-linear:** the self-play calibration
  above shows that equal label gaps are not equal Elo gaps in this build. The
  headline uses nominal labels for comparability with the configured opponent,
  not calibrated anchor ratings.
- **Weak-anchor extrapolation:** Easy's final anchors are all nominal `1320`
  (the minimum Stockfish `UCI_Elo`) and Easy scores well below 50% against
  them. Its estimate is extrapolated below the anchor cluster and has extra
  model uncertainty; the calibration rates `w1`/`w2` slightly below 1320.
- **Lite is not full Stockfish:** Stockfish 19 Lite is a reduced build; its
  play differs from full Stockfish builds, so results do not transfer directly.
  The full Stockfish bot and review engine are available in the UI via automatic
  cache-first loading (the local server asset is cached on first use; pinned
  remote CDN on-demand fallback only when local is missing), but were not used
  as benchmark opponents or entries here.
- **Hardware-dependent time caps:** per-move time limits depend on CPU,
  runtime, and load; thinking time and time-cutoff results vary by hardware.
  Both runs used one game at a time, no GPU, and the system's existing
  `powersave` governor.
- **Adjudication:** games are capped at 160 plies and scored as draws at the
  cap (`max-plies`). There is no chess clock or time forfeit; draws also follow
  normal threefold, 50-move, and insufficient-material rules.
- **Opening sample:** both runs use the same legacy 12-opening benchmark set;
  the newer 24-line benchmark opening set and the in-app opening book were not
  mixed into these results. Opening diversity is limited.
- **Gitignored artifacts:** the harness, raw games, logs, and results under
  `benchmark/chess-elo/` are gitignored local artifacts; they are not in the
  repository, CI, or release packages. Only this summary page is committed.

## Reproducibility

### Commands

Run from the repository root with Node.js (ES modules):

```bash
# Calibration: main anchor chain (default pairs)
node benchmark/chess-elo/run.mjs --phase calibrate --run full-20261222 --games 24 --max-plies 160

# Calibration: high end and weak anchors
node benchmark/chess-elo/run.mjs --phase calibrate --run full-20261222 --games 24 --max-plies 160 --pairs "2200:2400,2400:max,1320:w1,w1:w2,w2:w3"

# Write ratings.json and calibration.json
node benchmark/chess-elo/run.mjs --phase calibrate-summary --run full-20261222

# Initial screening: 288 games
node benchmark/chess-elo/run.mjs --phase initial --run full-20261222 --games 24 --max-plies 160 --anchor-plan "easy=w1,w2,1320;medium=1320,1600,1900;hard=1320,1600,1900;expert=1600,1900,2200" --resume

# Final tournament: Easy (3 anchors x 48) then the other levels (2 anchors x 72)
node benchmark/chess-elo/run.mjs --phase final --run full-20261222 --games 48 --max-plies 160 --anchor-plan "easy=w1,w2,1320" --resume
node benchmark/chess-elo/run.mjs --phase final --run full-20261222 --games 72 --max-plies 160 --anchor-plan "medium=1320,1600;hard=1900,2200;expert=2200,2400" --resume

# Analysis and human-readable report
node benchmark/chess-elo/analyze.mjs full-20261222
node benchmark/chess-elo/report.mjs full-20261222

# Extreme/Berbahaya final run (144 games: 72 vs 2200, 72 vs 2400)
node benchmark/chess-elo/run.mjs --phase final --run extreme-20261222 --games 72 --max-plies 160 --anchor-plan "extreme=2200,2400" --resume
node benchmark/chess-elo/analyze.mjs extreme-20261222
node benchmark/chess-elo/report.mjs extreme-20261222
```

### Engine Version

| Item | Value |
|---|---|
| Arcade version | 1.2.2 (`arcade/module.php`) |
| MEeL Engine source (benchmark run) | `arcade/chess/assets/model-chess/meel-default/engine.js` pre-modularization single-file — SHA-256 `98d8121104557f5399a5c48da982063a860c9894f2f8af93b5763077650fea0a` |
| MEeL Engine source (current) | `arcade/chess/assets/model-chess/meel-default/engine.js` facade — SHA-256 `0d939e93010d9d7c133cae7ee3819dd8c3faae6c8becf43d2181c83ee9bce6ca` + `arcade/chess/assets/model-chess/meel-default/{constants,rules,state,evaluation,search,ai}.js`; modularization and search-reliability fixes landed after the benchmark runs and were not re-benchmarked |
| Reference opponent | Stockfish 19 Lite WASM single-thread (`arcade/chess/assets/model-chess/stockfish/stockfish-19-lite-single.js` — SHA-256 `2ecba87750dc4dbd47085c1975610980f0cedba87ebab2e47a91f43ba5c3404c`; `.wasm` — SHA-256 `ee4f115bdb2d32cadf96cada104a05b5ec257d7ad6f57582190b49bc71f096de`) |
| Full Stockfish assets | `stockfish-19-single.js` — 28,260 bytes, SHA-256 `e0e7d840d43fdd3070ff90390573dc75f89ff36798ac94b9daf1e5a83343fd08` (bundled worker); `.wasm` — 99,169,054 bytes, SHA-256 `991bede2f253ebb08ff01fcc48270f4b9c8e66b12d5bd5f8d6f52eb3e3b3a740` (gitignored; automatically cached from the local server on first use and served cache-first with local-server fallback, pinned remote CDN on-demand fallback only when local is missing); `.wasm.br` — 73,358,868 bytes, SHA-256 `904246fbb589d8d1dca7e4ea67986caebee22085fac5ecfb802630b95ed5481d` (local/optional only; gitignored because it exceeds the project upload limit) |
| Opponent settings | Threads 1, Hash 16 MB, Move Overhead 0, Ponder false, MultiPV 1; `UCI_LimitStrength true` with `UCI_Elo` 1320/1600/1900/2200/2400; `go movetime 100` (weak anchors: `w1` 10 ms, `w2` 100 nodes, `w3` 1 node; `max` full strength 100 ms); `ucinewgame` + `Clear Hash` per game |
| Run date / commit | 2026-12-22; base commit `f1d458bbe883ed30b07b544a5ae4550361eb8a24` (working tree includes uncommitted docs/UI changes) |

### Tournament Configuration

| Setting | Value |
|---|---|
| Difficulty levels | Easy, Medium, Hard, Expert (576-game run); Extreme/Berbahaya (144-game run) |
| Games per pairing | Final Easy–Expert: Easy 48 per anchor × 3 anchors; Medium/Hard/Expert 72 per anchor × 2 anchors — 144 games per difficulty, 576 total. Initial screening: 24 per anchor × 3 anchors per difficulty — 288 total. Calibration: 24 per pair × 8 pairs — 192 total. Extreme final: 72 per anchor × 2 anchors — 144 total. |
| Colors | Alternating; each opening is played once with MEeL White and once with MEeL Black per block. |
| Per-move time / depth / node limits | MEeL: Easy depth 1, blunderRate 0.25, windowCp 90, randomPool 4; Medium depth 2; Hard depth 4, time cap 900 ms; Expert depth 6, time cap 1800 ms; Extreme depth 8, time cap 2600 ms, check extension capped at 4 per line. Stockfish: `movetime 100` at nominal `UCI_Elo` 1320/1600/1900/2200/2400 (plus weak variants and `max` for calibration). |
| Opening set and count | 12 openings from `benchmark/chess-elo/openings.json` (6–8 plies each), used unchanged by both runs; see [Opening List](#opening-list). |
| Adjudication and draw rules | Standard chess rules; checkmate/stalemate; threefold, 50-move, and insufficient-material draws; 160-ply cap scored as draw (`max-plies`); no time forfeit; replay validation on every game. |
| Stockfish `UCI_Elo` / opponent level | Nominal labels on the reference scale; final anchors: Easy `w1`/`w2`/`1320`, Medium `1320`/`1600`, Hard `1900`/`2200`, Expert and Extreme `2200`/`2400`. |

### Opening List

The opening list is `benchmark/chess-elo/openings.json` (gitignored, SHA-256
`39000c094679b5f16765e403e8521b46cd8d46a5f9b3e4f3694224fa79698e30`):

| Opening | Moves (UCI) |
|---|---|
| Italian | `e2e4 e7e5 g1f3 b8c6 f1c4 f8c5` |
| Ruy Lopez | `e2e4 e7e5 g1f3 b8c6 f1b5 a7a6` |
| Sicilian Najdorf | `e2e4 c7c5 g1f3 d7d6 d2d4 c5d4 f3d4 g8f6` |
| French | `e2e4 e7e6 d2d4 d7d5 b1c3 g8f6` |
| Caro-Kann | `e2e4 c7c6 d2d4 d7d5 b1c3 d5e4 c3e4 c8f5` |
| Queen's Gambit | `d2d4 d7d5 c2c4 e7e6 b1c3 g8f6` |
| Slav | `d2d4 d7d5 c2c4 c7c6 g1f3 g8f6` |
| King's Indian | `d2d4 g8f6 c2c4 g7g6 b1c3 f8g7 e2e4 d7d6` |
| Nimzo-Indian | `d2d4 g8f6 c2c4 e7e6 b1c3 f8b4` |
| English | `c2c4 e7e5 b1c3 g8f6 g1f3 b8c6` |
| Reti | `g1f3 d7d5 c2c4 e7e6` |
| London | `d2d4 d7d5 g1f3 g8f6 c1f4 c7c5` |

Each final opening appears four times per anchor for Easy (two blocks) and six
times per anchor for Medium/Hard/Expert/Extreme (three blocks), split evenly by
color.

### Raw Results and Logs

- Run directories: `benchmark/chess-elo/results/full-20261222/` and
  `benchmark/chess-elo/results/extreme-20261222/` (gitignored).
- Raw games: `full-20261222/games.jsonl` (1056 records total: 192 calibration +
  288 initial + 576 final) and `extreme-20261222/games.jsonl` (144 final records);
  each record includes moves, opening, result, per-move timing, and system data.
- Monitor samples: `monitor.jsonl` in each run directory.
- Run logs: `run.log` in each run directory.
- Ratings and calibration: `ratings.json`, `calibration.json` (full run).
- Analysis and report: `analysis.json`, `report.txt` in each run directory.
- Keep both directories together to audit the summary.

### Scripts

- Harness: `benchmark/chess-elo/run.mjs` (orchestrator, calibration, phases,
  resume, thermal cutoff).
- Analysis: `benchmark/chess-elo/analyze.mjs`,
  `benchmark/chess-elo/report.mjs`, `benchmark/chess-elo/compare-scales.mjs`,
  `benchmark/chess-elo/calib-scale.mjs`.
- Libraries: `benchmark/chess-elo/lib/uci.mjs`,
  `benchmark/chess-elo/lib/engine.mjs`, `benchmark/chess-elo/lib/stats.mjs`,
  `benchmark/chess-elo/lib/sf-proxy.mjs`,
  `benchmark/chess-elo/lib/sf-worker.mjs`.
- Head-to-head: `benchmark/chess-elo/head-to-head.mjs` (pairs `expert`, `extreme`,
  and `extreme-vs-expert-upgrade`; 48 games per pair by default; supports
  `--resume` and `--pairs`).
- Data: `benchmark/chess-elo/openings.json` (legacy set used by both runs;
  SHA-256 `39000c094679b5f16765e403e8521b46cd8d46a5f9b3e4f3694224fa79698e30`),
  plus the separate `openings-v2.json` and `openings-match.json` sets;
  notes: `benchmark/chess-elo/README.md`.
- Runtime: Node.js v22.23.4, PHP 8.4.27, Linux 6.17, Intel i3-1220P, 15 GiB
  RAM, no GPU. The harness is manual and not part of `node --test` or
  `composer test:all` (see [Testing](testing.md)).
