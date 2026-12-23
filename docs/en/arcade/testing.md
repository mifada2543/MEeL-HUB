# 🧪 Arcade Testing

Arcade tests live in `tests/arcade/` and are registered as their own PHPUnit
suites in `phpunit.xml`.

## Test Locations

| Folder | Contents |
|---|---|
| `tests/arcade/unit/` | PHP unit tests (chess boot, JS engine, MEeL-Lens, chess local, disabled-module guard, Tangkap Pukul) |
| `tests/arcade/integration/` | Chess + garbage collector integration tests that need MySQL |
| `tests/arcade/js/` | JS tests (`node:test`) and manual harnesses |

## Running the PHPUnit Suites

`composer test:arcade` runs both arcade suites (unit, then integration).
`composer test:all` does not include arcade unless requested with the
`--arcade` flag (passed through to `scripts/ci/test_all.php`):

```bash
# Both arcade suites (unit + integration)
composer test:arcade

# Every test including arcade
composer test:all -- --arcade

# Arcade unit tests only
vendor/bin/phpunit --testsuite 'MEeL Arcade Unit'

# Arcade integration tests (needs MySQL)
vendor/bin/phpunit --testsuite 'MEeL Arcade Integration'

# A single file
vendor/bin/phpunit tests/arcade/unit/TangkapPukulGameTest.php
```

Suite names come from `phpunit.xml` (`MEeL Arcade Unit`, `MEeL Arcade
Integration`). Integration tests use `tests/DbTestHelper.php` and are
automatically **skipped** when MySQL is unavailable; chess tests are also
skipped when the arcade module is not installed/disabled.

## Running JavaScript Tests

JS tests use `node:test` + `node:assert/strict` (ES modules):

```bash
node --test "tests/arcade/js/tangkap-pukul/*.test.js"
```

The `tests/arcade/js/*.harness.js` files (chess engine, MEeL-Lens, chess local, chess match)
are manual harnesses/benchmarks, not part of `node --test`.

The manual chess Elo benchmark against Stockfish lives in `benchmark/chess-elo/`
(gitignored local artifacts) and is not part of `node --test` or
`composer test:all`. See [AI Elo Benchmark](benchmark.md) for the benchmark
report.

## Coverage

- **Documentation contract** — `TangkapPukulGameTest` keeps README, arcade
  docs, i18n, and the changelog mentioning all 10 games.
- **Schema contract** — `BindParamTypeTest` and other data-db tests read
  `arcade/schema.sql` to keep column types aligned with the code.
- **Module guard** — `ModuleDisabledChessTest` verifies chess endpoints behave
  correctly while the module is disabled.
- **Optional routes** — `RouterDispatchTest` (core suite) covers arcade routes
  in `OPTIONAL_ROUTES`.

Run `php arcade/migrate.php` first if integration tests need the arcade tables
in your local database.
