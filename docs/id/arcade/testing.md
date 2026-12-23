# 🧪 Testing Arcade

Test arcade berada di `tests/arcade/` dan didaftarkan sebagai suite PHPUnit
tersendiri di `phpunit.xml`.

## Lokasi Test

| Folder | Isi |
|---|---|
| `tests/arcade/unit/` | Test unit PHP (chess boot, engine JS, MEeL-Lens, chess local, guard modul nonaktif, Tangkap Pukul) |
| `tests/arcade/integration/` | Test integrasi chess + garbage collector yang membutuhkan MySQL |
| `tests/arcade/js/` | Test JS (`node:test`) dan harness manual |

## Menjalankan Suite PHPUnit

`composer test:arcade` menjalankan kedua suite arcade (unit lalu integrasi).
`composer test:all` tidak menyertakan arcade kecuali diminta dengan flag
`--arcade` (diteruskan ke `scripts/ci/test_all.php`):

```bash
# Kedua suite arcade (unit + integrasi)
composer test:arcade

# Semua test termasuk arcade
composer test:all -- --arcade

# Hanya unit arcade
vendor/bin/phpunit --testsuite 'MEeL Arcade Unit'

# Test integrasi arcade (butuh MySQL)
vendor/bin/phpunit --testsuite 'MEeL Arcade Integration'

# Satu file
vendor/bin/phpunit tests/arcade/unit/TangkapPukulGameTest.php
```

Nama suite berasal dari `phpunit.xml` (`MEeL Arcade Unit`, `MEeL Arcade
Integration`). Test integrasi memakai `tests/DbTestHelper.php` dan
otomatis **skip** bila MySQL tidak tersedia; test chess juga skip bila modul
arcade tidak terpasang/nonaktif.

## Menjalankan Test JavaScript

Test JS memakai `node:test` + `node:assert/strict` (ES module):

```bash
node --test "tests/arcade/js/tangkap-pukul/*.test.js"
```

File `tests/arcade/js/*.harness.js` (chess engine, MEeL-Lens, chess local, chess match)
adalah harness manual/benchmark, bukan bagian dari `node --test`.

Harness benchmark Elo catur manual melawan Stockfish berada di
`benchmark/chess-elo/` (artefak lokal yang di-gitignore) dan bukan bagian dari
`node --test` maupun `composer test:all`. Lihat [Benchmark Elo AI](benchmark.md)
untuk laporan benchmark-nya.

## Cakupan

- **Kontrak dokumentasi** — `TangkapPukulGameTest` memastikan README, docs
  arcade, i18n, dan changelog tetap menyebut 10 game.
- **Kontrak skema** — `BindParamTypeTest` dan test data-db lain membaca
  `arcade/schema.sql` untuk memastikan tipe kolom cocok dengan kode.
- **Guard modul** — `ModuleDisabledChessTest` memverifikasi endpoint chess
  berperilaku benar saat modul nonaktif.
- **Rute opsional** — `RouterDispatchTest` (suite core) mencakup rute arcade
  di `OPTIONAL_ROUTES`.

Jalankan `php arcade/migrate.php` terlebih dahulu bila test integrasi
membutuhkan tabel arcade di database lokal.
