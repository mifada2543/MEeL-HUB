# ♟️ Model MEeL-Chess

Halaman ini mendokumentasikan **MEeL-Chess**, model AI catur lokal yang
disertakan pada game Arcade Chess (`arcade/chess/`). Isinya mencakup mesin
aturan, evaluasi, pencarian, tingkat kesulitan (termasuk tingkat tertinggi
**Extreme/Berbahaya**), integrasi MEeL-Lens, pengujian, dan batasannya.

## Ringkasan

MEeL-Chess adalah mesin catur JavaScript murni tanpa dependensi yang berjalan
di browser. Model ini salah satu dari tiga model bot yang dapat dipilih di
**Lawan Komputer**, bersama **Stockfish Lite** dan **Stockfish** penuh; model ini
juga menjadi mesin ulasan ringan di **MEeL-Lens**. Class `ChessGame` yang sama
menjalankan aturan langkah legal untuk permainan lokal dan LAN. Entri changelog
dan dokumentasi lama masih bisa menyebut model catur ini sebagai "MEeL Engine";
nama model saat ini adalah **MEeL-Chess**.

Model MEeL-Chess bersifat deterministik kecuali randomisasi yang disengaja pada
tingkat Mudah dan injeksi RNG benchmark. Bot Stockfish dan mesin ulasan Stockfish
berjalan lokal sebagai Web Worker WebAssembly tanpa memanggil layanan remote.
Riwayat lokal, ulasan tersimpan, mode **Belajar** langsung, snapshot permainan
lokal/vs-AI terakhir, dan cache engine opsional hanya memakai penyimpanan
browser (IndexedDB `meel-chess`, kunci `localStorage` `meelChessLastGame`, dan
Cache Storage `meel-chess-engines-v1`); tidak ada database server atau API baru.

## Arsitektur

| Lapisan | Berkas | Tanggung jawab |
|---|---|---|
| Facade engine | `arcade/chess/assets/js/engine.js` | Mengekspor `ChessGame`; menyuntikkan `sounds` ke rules dan memasang metode modul ke prototype |
| Aturan | `arcade/chess/assets/js/engine/rules.js` | Reset papan, langkah legal (castling, en passant, promosi), notasi FEN/UCI, hash Zobrist/papan, aturan check/terminasi, `executeMove` |
| State | `arcade/chess/assets/js/engine/state.js` | `cloneState`, `restoreState`, `simulateRawMove`, `applyMove`, `undoMove` |
| Evaluasi | `arcade/chess/assets/js/engine/evaluation.js` | Material/PST, struktur pion, keamanan raja, mobilitas, evaluasi tapered |
| Pencarian | `arcade/chess/assets/js/engine/search.js` | Move ordering, SEE, PVS/alpha-beta, quiescence, TT, null move, LMR, repetisi, deadline |
| AI + konstanta | `arcade/chess/assets/js/engine/ai.js`, `arcade/chess/assets/js/engine/constants.js` | Pemilih langkah Mudah, `getBestMove`/dispatch kesulitan, `lastSearchInfo`; nilai bidak, pengaturan kesulitan, tabel Zobrist, PST, helper mate |
| UI game | `arcade/chess/assets/js/main.js` | Setup bot model-first (`MEeL`, `Stockfish Lite`, `Stockfish`), label/rentang Elo kesulitan, penjadwalan langkah Stockfish async dengan fallback, render papan, sinkronisasi LAN, simpan game/ulasan lokal, integrasi belajar langsung |
| Buku pembukaan | `arcade/chess/assets/js/opening-book.js` | Buku 24 garis, 8 ply berbasis prefiks posisi untuk semua level AI; nonaktif di benchmark/harness/ulasan |
| Penyimpanan lokal | `arcade/chess/assets/js/chess-db.js` | IndexedDB `meel-chess` (`games`, `reviews`, `settings`, `engineCache`) dengan fallback memori dan batas 50 game |
| Permainan terakhir | `arcade/chess/assets/js/last-game.js` | Snapshot `localStorage` kunci `meelChessLastGame`: langkah, mode, pengaturan AI, orientasi, dan hasil permainan lokal/vs-AI terakhir yang tervalidasi |
| UI riwayat | `arcade/chess/assets/js/history.js` | Daftar riwayat lokal, hapus satu/banyak/semua, peringatan mendekati batas, pemakaian penyimpanan, kontrol cache engine opsional |
| Belajar langsung | `arcade/chess/assets/js/learn.js` | Umpan balik per langkah di memori untuk kedua sisi, Stockfish cepat dengan fallback MEeL-Chess, jeda/lanjut |
| Cache engine | `arcade/chess/assets/js/engine-cache.js` | Simpan/hapus/status Cache Storage eksplisit untuk Stockfish Lite dan Stockfish penuh; menyimpan byte hasil dekompresi |
| Parser boot | `arcade/chess/controller/boot_config.php` | Parsing query `?bot=` dan alias |
| Adapter ulasan | `arcade/chess/assets/js/lens-engines.js` | Registry Stockfish Lite (`stockfish`), Stockfish penuh (`stockfish-full`), dan MEeL-Chess; dipakai MEeL-Lens dan bot Stockfish |
| Test | `tests/arcade/js/chess-engine.harness.js` | Harness Node manual untuk aturan, pencarian, evaluasi, dan diagnostik level |
| Test lokal | `tests/arcade/js/chess-local.harness.js` | Harness Node manual untuk penyimpanan, batas riwayat, metadata cache engine, registry engine ulasan, `localStorage` permainan terakhir, dan fallback belajar |

Engine mengekspos satu class `ChessGame`. `getBestMove(color)` mengembalikan
objek langkah legal dan mengisi `lastSearchInfo` dengan kedalaman selesai,
node, skor, dan penghitung pruning.

## Papan & Aturan

- Papan 8×8 dengan koordinat a–h / 1–8 dan bidak SVG Cburnett di UI.
- Generasi langkah legal mencakup castling (termasuk aturan melewati check),
  en passant, promosi (ratu/benteng/gajah/kuda), dan menghindari check.
- Akhir permainan mencakup checkmate, stalemate, aturan 50 langkah, repetisi
  tiga kali, dan materi tidak cukup.
- Zobrist hashing inkremental dipakai untuk deteksi repetisi dan transposition
  table; file en passant hanya di-hash bila tangkapan en passant legal tersedia.
- Ekspor FEN dan konversi langkah UCI tersedia untuk test dan tooling.

## Evaluasi

Evaluasi adalah skor tapered simetris warna dalam centipawn. Komponennya:

- materi (`p=100`, `n=320`, `b=330`, `r=500`, `q=900`), piece-square table,
  dan campuran PST raja middlegame/endgame berdasarkan materi non-pion;
- bishop pair, benteng di file terbuka/semi-terbuka, pion bertumpuk/terisolasi/
  terhubung/bebas, dan keamanan raja lewat perisai pion;
- mobilitas kuda, gajah, benteng, dan ratu;
- bonus tempo 8 cp untuk pihak yang melangkah.

`evaluateBreakdown()` membuka komponen individual untuk debugging dan test.
Skor relatif terhadap pihak yang melangkah di dalam pencarian dan selalu
positif untuk Putih saat diekspos lewat API evaluasi.

## Pencarian

MEeL-Chess memakai negamax alpha-beta dengan:

- iterative deepening dan aspiration window di sekitar skor sebelumnya;
- principal variation search (PVS) di root;
- quiescence search untuk tangkapan (maksimum 4 ply quiescence) dan evasion
  check; checkmate, stalemate, dan materi tidak cukup diselesaikan sebelum
  stand-pat, dan evasion check memakai batas rantai check terpisah 8 ply yang
  mengembalikan skor draw/unknown aman alih-alih evaluasi statis;
- transposition table (hingga 200.000 entri) dengan verifikasi board hash
  untuk entri dalam;
- null-move pruning, late move reduction (LMR), dan killer/history move
  ordering;
- static exchange evaluation (SEE) untuk urutan tangkapan;
- kesadaran repetisi dan aturan 50 langkah di dalam pencarian, dengan peta
  repetisi di-seed dari seluruh `positionHistory` permainan memakai identitas
  Zobrist yang konsisten;
- pembatalan deadline rekursif di root, search, dan quiescence; pencarian yang
  dibatalkan memulihkan state, melewati penyimpanan TT, dan mempertahankan
  langkah serta skor iterasi selesai terakhir;
- `nodeLimit` opsional yang dipakai benchmark manual.

Pencarian berjalan sinkron di main thread browser. Batas waktu bersifat lunak:
engine memeriksa deadline di root dan secara rekursif di search serta quiescence
dan bisa melewati batas nominal sebesar node aktif. Iterasi depth 1–2
dikecualikan secara eksplisit dari deadline agar selalu selesai pada permainan AI
normal; depth ≥3 dibatasi deadline. UI menjadwalkan langkah AI dengan jeda kecil
agar papan sempat dirender sebelum pencarian dimulai.

## Tingkat Kesulitan

| Tingkat | Kunci internal | Label UI (ID / EN) | Pengaturan pencarian | Rentang Elo (nominal) |
|---|---|---|---|---|
| Mudah | `easy` | Mudah / Easy | depth 1, peluang blunder 25% dari 4 langkah teratas dalam 90 cp | 750-950 |
| Sedang | `medium` | Sedang / Medium | depth 2, tanpa batas waktu | 1500-1650 |
| Sulit | `hard` | Sulit / Hard | iterative depth 4, batas 900 ms | 1950-2100 |
| Ahli | `expert` | Ahli / Expert | iterative depth 6, batas 1800 ms | 2300-2450 |
| Extreme | `extreme` | Berbahaya / Dangerous | iterative depth 8, batas 2600 ms, check extension (maks 4 per jalur) | 2400-2550 |

Boot URL menerima `?bot=easy|medium|hard|expert|extreme`; alias Indonesia
`mudah`, `normal`, `sukar`, `ahli`, `master`, `berbahaya`, dan `ekstrem` juga
diterima. Nilai tidak dikenal jatuh ke `easy`.

### Model bot

Setup bot memilih model terlebih dahulu, lalu warna dan tingkat kesulitan:

| Model | Tingkat | Perilaku permainan |
|---|---|---|
| `MEeL` | Mudah–Ahli, Extreme | Pencarian MEeL-Chess lokal dengan rentang Elo di atas |
| `Stockfish Lite` | Mudah–Ahli | Stockfish 19 Lite Single WASM dengan `UCI_Elo` nominal 1320/1600/1900/2400, depth 4/6/8/12, dan movetime 250/400/700/1200 ms |
| `Stockfish` | Mudah–Ahli | Stockfish 19 full Single WASM dengan pemetaan tingkat sama; unduhan lebih besar (~70 MB Brotli `.wasm.br`, ~95 MB terdekode; `.wasm.br` penuh lokal/opsional karena melebihi batas unggah proyek) |

Tingkat Stockfish hanya menampilkan nama kesulitan, bukan rentang Elo MEeL.
Stockfish memakai `UCI_LimitStrength true` dengan acuan `UCI_Elo` nominal; acuan
ini bukan rating MEeL yang telah dikalibrasi. Bila engine Stockfish yang dipilih
gagal dimuat atau mencari, permainan beralih berurutan: Stockfish penuh →
Stockfish Lite → MEeL. Riwayat mencatat model yang diminta dan `aiModelUsed`
efektif bila berbeda. Buku pembukaan tetap diprioritaskan untuk semua model bot
pada 8 ply pertama.

## Rancangan Extreme (Berbahaya)

Tingkat Extreme adalah varian MEeL-Chess tertinggi. Konfigurasinya sengaja
dipisah agar tingkat Mudah–Ahli mempertahankan perilaku dan rentang Elo yang
sudah diukur.

- **Pencarian lebih dalam:** kedalaman maksimum 8 alih-alih 6, dengan batas
  lunak 2600 ms alih-alih 1800 ms.
- **Check extension:** posisi saat pihak yang melangkah sedang check dicari
  satu ply lebih dalam, dibatasi maksimum 4 extension per jalur agar rangkaian
  check tidak berulang tanpa akhir. Posisi root juga diperluas.
- **Tanpa regresi level lain:** check extension hanya aktif untuk `extreme`;
  tingkat lain mempertahankan flag dan parameter pencarian sebelumnya.
- **Hasil terukur:** estimasi Elo 2469 (IK 95% 2416–2527; rentang UI
  **2400-2550**) dari run final Extreme 144 game: 84 menang, 37 remis, 23
  kalah, dengan skor 77.1% melawan nominal `2200` dan 65.3% melawan `2400`.
  Tingkat ini jelas di atas Ahli pada skala nominal, dengan catatan Ahli dan
  Extreme diukur pada run terpisah.

Metode benchmark, acuan, interval kepercayaan, dan keterbatasannya dicatat di
halaman [Benchmark Elo AI](benchmark.md).

## Integrasi MEeL-Lens

MEeL-Lens memilih mesin ulasan dari registry:

- **Stockfish Lite** (`stockfish`, default): Stockfish 19 Lite Single di Web
  Worker dengan MultiPV 2.
- **Stockfish** (`stockfish-full`): Stockfish 19 full Single di Web Worker
  dengan MultiPV 2; tersedia untuk ulasan permainan dan model bot.
- **MEeL-Chess** (fallback/ringan): memutar ulang posisi lalu memanggil
  `getBestMove()`, memakai `scoreCp`/`scoreMate` dari `lastSearchInfo`.

Preset ulasan memetakan ke `medium` (Cepat), `hard` (Seimbang), dan `expert`
(Mendalam) untuk MEeL-Chess, serta preset depth/movetime untuk kedua engine
Stockfish (Stockfish penuh memakai anggaran sedikit lebih dalam). Ulasan
tersimpan mempertahankan ID engine; ulasan lama dengan `stockfish` tetap
kompatibel dengan Stockfish Lite. Untuk permainan lokal dan vs AI, data ulasan
disimpan di IndexedDB dan dilanjutkan saat game tersimpan dibuka dari riwayat.
Mode **Belajar** memberi umpan balik langsung untuk kedua pemain pada permainan
lokal dan vs AI dengan Stockfish Lite cepat (depth 8, 180 ms, MultiPV 2) serta
fallback MEeL-Chess; mode ini dinonaktifkan di LAN/online. Cache engine mati
secara default untuk Stockfish Lite maupun Stockfish penuh; masing-masing hanya
diisi saat pengguna menyimpannya dari tampilan riwayat/penyimpanan. Respons
cache disimpan sebagai byte terdekode tanpa `Content-Encoding` agar tidak
mengalami dekompresi ganda saat diputar ulang.

Riwayat lokal menyimpan maksimal **50 game** dan hanya permainan lokal atau vs AI;
permainan LAN/online tidak disimpan. Saat 50 game, penyimpanan game baru diblokir
sampai pengguna menghapus minimal satu game; penghapusan tidak pernah otomatis.
Peringatan muncul mulai 40 game (mendekati batas) dan 45 game (kritis). Riwayat
dan pengaturan lokal tidak keluar dari browser; bila IndexedDB tidak tersedia,
penyimpanan memakai memori untuk sesi saat ini.

Permainan lokal atau vs-AI terakhir juga disimpan sebagai snapshot di
`localStorage` setelah setiap langkah. **Muat Permainan Terakhir** memulihkan
langkah, mode, model/tingkat/warna AI, orientasi papan, dan overlay selesai;
snapshot tidak valid dibersihkan, dan permainan LAN/online tidak pernah
di-snapshot.

## Berkas & Test

- `arcade/chess/assets/js/engine.js` — facade tipis `ChessGame` (injeksi audio dan komposisi prototype).
- `arcade/chess/assets/js/engine/` — modul `constants.js`, `rules.js`, `state.js`, `evaluation.js`, `search.js`, dan `ai.js`; loader dan harness menyalin seluruh direktori.
- `arcade/chess/assets/js/opening-book.js` — buku pembukaan 24 garis, 8 ply untuk permainan lokal/vs-AI normal di semua level; harness benchmark dan match langsung memakai set opening masing-masing.
- `arcade/chess/assets/js/chess-db.js`, `last-game.js`, `history.js`, `learn.js`, `engine-cache.js` — penyimpanan lokal, snapshot `localStorage` permainan terakhir, UI riwayat, mode belajar langsung, dan cache engine eksplisit.
- `arcade/chess/assets/stockfish/` — aset JS Stockfish 19 Lite Single dan full Single; aset `.wasm.br` Lite di-commit, sedangkan `.wasm.br` full Single dan berkas `.wasm` mentah diabaikan Git/lokal opsional karena aset Brotli penuh melebihi batas unggah proyek. `.htaccess` memetakan permintaan `.wasm` ke `.wasm.br` dengan `Content-Encoding: br` dan `application/wasm` bila browser menerima Brotli. Lisensi ada di `Copying.txt` dan `AUTHORS`.
- `tests/arcade/js/chess-engine.harness.js` — perft, langkah taktis, langkah
  legal per level, aturan draw, Zobrist, TT, pruning, evaluasi, SEE, diagnostik
  pencarian, kasus terminal/check quiescence, pencarian materi tidak cukup,
  konsistensi hash en passant legal, seed repetisi historis, dan pemulihan state
  saat deadline membatalkan pencarian.
- `tests/arcade/js/chess-local.harness.js` — fallback penyimpanan memori, pengaturan,
  status/batas riwayat, metadata cache engine/jalur tidak didukung, roundtrip/
  validasi `localStorage` permainan terakhir, dan alur fallback belajar.
- `tests/arcade/js/chess-match.harness.js` — harness match manual fixed-time/
  fixed-node antar versi engine.
- `tests/arcade/js/chess-lens.harness.js` — test klasifikasi analisis
  MEeL-Lens.
- `tests/arcade/unit/ChessEngineJsTest.php`, `ChessLocalJsTest.php`, dan
  `ChessBootConfigTest.php` — wrapper PHPUnit.

Jalankan harness engine manual dengan:

```bash
node tests/arcade/js/chess-engine.harness.js
```

## Benchmark

Hasil Elo empiris dikelola terpisah di [Benchmark Elo AI](benchmark.md).
Harness benchmark berada di folder `benchmark/chess-elo/` yang di-gitignore
dan bukan bagian dari `node --test` atau `composer test:all`.

## Batasan

- **Elo relatif saja:** rating benchmark relatif terhadap skala nominal
  `UCI_Elo` Stockfish 19 Lite, bukan rating FIDE atau online.
- **Tanpa endgame tablebase:** endgame teoretis bisa lambat atau remis.
- **JavaScript single-thread:** kecepatan pencarian bergantung pada browser,
  perangkat, dan beban CPU. Batas waktu lunak dan bergantung hardware.
- **Cakupan buku pembukaan:** buku bawaan hanya 24 garis / 8 ply dan dipakai di
  permainan normal; hasil benchmark mengukur pencarian engine dengan opening
  benchmark eksplisit, bukan buku.
- **Kedalaman ulasan:** MEeL-Lens memakai level MEeL-Chess sesuai preset;
  Stockfish Lite atau Stockfish penuh lebih kuat bila tersedia. Stockfish penuh
  jauh lebih besar dan lambat inisialisasi; aset Brotli-nya lokal/opsional
  (diabaikan Git karena melebihi batas unggah), dan mode bot beralih ke Lite
  bila tidak tersedia.
- **Rating bot Stockfish bersifat nominal:** tingkat Mudah–Ahli Stockfish
  memakai acuan `UCI_Elo` nominal ditambah batas depth/movetime dan belum
  dikalibrasi empiris di proyek ini.
- **Riwayat hanya lokal:** riwayat/ulasan lokal berada di browser (IndexedDB,
  maksimal 50 game) dan snapshot permainan terakhir memakai `localStorage`; semuanya
  bisa hilang bila penyimpanan browser dibersihkan atau dihapus. Permainan
  LAN/online tidak disimpan atau di-snapshot lokal, dan tidak ada sinkronisasi server.
- **Aset Stockfish memakai Brotli:** deployment membawa aset `.wasm.br` Lite;
  aset `.wasm.br` penuh tidak di-commit (73 MB, melebihi batas unggah) dan harus
  disediakan lokal di server untuk Stockfish penuh. Berkas `.wasm` mentah
  di-untrack dari Git. Engine Stockfish membutuhkan browser dengan dukungan
  content-encoding Brotli (browser saat ini mendukungnya).
- **Cache engine opsional:** berkas Stockfish Lite dan Stockfish penuh tidak
  di-cache otomatis di Cache Storage; browser masih bisa memakai cache HTTP
  normal, dan penyimpanan bisa dihapus oleh browser. Stockfish penuh berukuran
  ~95 MB terdekode (~70 MB Brotli), sehingga pemakaian cache cukup besar.
- **Tanpa impor/ekspor PGN:** game lokal tidak bisa diekspor/impor sebagai PGN;
  langkah room online tetap di server untuk permainan LAN.
