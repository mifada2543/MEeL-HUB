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
tingkat Mudah dan injeksi RNG benchmark. Stockfish Lite berjalan lokal dari aset
WebAssembly bawaan. Stockfish Lite dan aset Full lokal (worker/WASM) diunduh
dari server lokal saat pertama dipakai lalu otomatis disimpan di Cache Storage
browser; pemuatan berikutnya mengambil dari cache lebih dulu dan fallback ke
server lokal bila cache belum ada, terhapus, tidak tersedia, atau Cache Storage
tidak dapat ditulis (termasuk browser tanpa Cache Storage). Stockfish Full
tidak perlu dialog konfirmasi bila aset lokal tersedia; hanya bila aset lokal
tidak ada ia beralih ke unduhan WASM on-demand remote (CDN unpkg yang dipatok)
setelah persetujuan eksplisit pengguna. Bila kedua sumber gagal, Full
dinonaktifkan dan Stockfish Lite/MEeL-Chess tetap tersedia. Pemeriksaan
ketersediaan memakai HEAD ringan (cache singkat): aset lokal dulu, lalu CDN
unpkg yang dipatok hanya bila lokal tidak ada; unduhan harus cocok dengan ukuran
terdekode/SHA-256 dan disimpan sementara secara internal di Cache Storage agar
worker bawaan dapat memuatnya. Tidak ada UI pengelolaan cache engine di riwayat
atau pengaturan. Tidak ada panggilan backend aplikasi atau endpoint API baru.
Riwayat lokal, ulasan tersimpan, mode **Belajar** langsung, dan snapshot
permainan lokal/vs-AI terakhir hanya memakai penyimpanan browser (IndexedDB
`meel-chess`, kunci `localStorage` `meelChessLastGame`; Cache Storage
`meel-chess-engines-v1` dipakai internal untuk cache otomatis Lite/Full dan
fallback Full remote).

## Arsitektur

| Lapisan | Berkas | Tanggung jawab |
|---|---|---|
| Facade engine | `arcade/chess/assets/model-chess/meel-default/engine.js` | Mengekspor `ChessGame`; menyuntikkan `sounds` ke rules dan memasang metode modul ke prototype |
| Aturan | `arcade/chess/assets/model-chess/meel-default/rules.js` | Reset papan, langkah legal (castling, en passant, promosi), notasi FEN/UCI, hash Zobrist/papan, aturan check/terminasi, `executeMove` |
| State | `arcade/chess/assets/model-chess/meel-default/state.js` | `cloneState`, `restoreState`, `simulateRawMove`, `applyMove`, `undoMove` |
| Evaluasi | `arcade/chess/assets/model-chess/meel-default/evaluation.js` | Material/PST, struktur pion, keamanan raja, mobilitas, evaluasi tapered |
| Pencarian | `arcade/chess/assets/model-chess/meel-default/search.js` | Move ordering, SEE, PVS/alpha-beta, quiescence, TT, null move, LMR, repetisi, deadline |
| AI + konstanta | `arcade/chess/assets/model-chess/meel-default/ai.js`, `arcade/chess/assets/model-chess/meel-default/constants.js` | Pemilih langkah Mudah, `getBestMove`/dispatch kesulitan, `lastSearchInfo`; nilai bidak, pengaturan kesulitan, tabel Zobrist, PST, helper mate |
| UI game | `arcade/chess/assets/js/main.js` | Setup bot model-first (`MEeL`, `Stockfish Lite`, `Stockfish`), card nama pemain **Lawan Teman** sebelum mulai, label/rentang Elo kesulitan, penjadwalan langkah Stockfish async dengan fallback, render papan, sinkronisasi LAN, muat Stockfish cache-first otomatis / persetujuan+progres Full remote, urungkan di lokal/vs-AI, menyerah di lokal/vs-AI/online, kunci/restore Belajar, pemilih model Belajar (`Stockfish Lite`/`Stockfish`/`MEeL-Chess`), simpan game/ulasan lokal |
| Buku pembukaan | `arcade/chess/assets/js/opening-book.js` | Buku 24 garis, 8 ply berbasis prefiks posisi untuk semua level AI; nonaktif di benchmark/harness/ulasan |
| Penyimpanan lokal | `arcade/chess/assets/js/chess-db.js` | IndexedDB `meel-chess` (`games`, `reviews`, `settings`, `engineCache`) dengan fallback memori dan batas 50 game |
| Permainan terakhir | `arcade/chess/assets/js/last-game.js` | Snapshot `localStorage` kunci `meelChessLastGame`: langkah, mode, pengaturan AI, nama pemain lokal, orientasi, hasil (termasuk sisi stalemate), dan state Belajar terkunci terakhir yang tervalidasi |
| UI riwayat | `arcade/chess/assets/js/history.js` | Ringkasan riwayat lokal yang didesain ulang, filter mode/ulasan, urutan, pilih/hapus banyak, ekspor PGN per game tersimpan, peringatan, pemakaian penyimpanan, judul dengan nama pemain, dan badge hasil yang jelas |
| Ekspor PGN | `arcade/chess/assets/js/pgn.js` | Mengonversi record game lokal/vs-AI tersimpan menjadi PGN standar (header event/site/tanggal/pemain/hasil, movetext SAN, `1-0`/`0-1`/`1/2-1/2`/`*`) dan nama berkas unduhan yang aman |
| Helper urungkan | `arcade/chess/assets/js/undo.js` | Menghitung kedalaman undo (satu ply untuk lokal; satu atau dua ply untuk vs AI tanpa langkah bot setelah undo) dan membangun ulang state papan dengan replay riwayat yang tersisa |
| Label hasil | `arcade/chess/assets/js/result-format.js` | Teks hasil bersama: bot/pemain menang dengan warna di vs-AI, nama pemenang lokal dengan warna, dan alasan seri (3 langkah berulang, tidak ada langkah legal dengan sisi, kehabisan bidak, aturan 50 langkah, kesepakatan) |
| Belajar langsung | `arcade/chess/assets/js/learn.js` | Umpan balik langsung terkunci per game; kedua sisi di lokal atau hanya langkah manusia vs AI; model analisis dapat dipilih (Stockfish Lite default, Stockfish penuh, atau MEeL-Chess) dengan rantai fallback; jeda/lanjut |
| Resolver engine | `arcade/chess/assets/js/engine-cache.js` | Helper resolusi engine sisi browser (tanpa UI cache): pemuatan pertama aset Stockfish Lite/Full lokal mengunduh worker+WASM dari server lalu menulisnya otomatis ke Cache Storage; pemuatan berikutnya cache-first dengan fallback server lokal bila cache kosong/terhapus/tidak tersedia/tidak dapat ditulis (langsung ke server lokal bila Cache Storage tidak didukung); fallback Full remote menyimpan sementara byte terdekode terverifikasi ke Cache Storage setelah persetujuan eksplisit; probe ketersediaan lokal dulu |
| Kontrol aksesibel | `arcade/chess/assets/js/ui-select.js` | Peningkatan progresif select native dengan kontrol listbox/keyboard aksesibel sambil mempertahankan ID/nilai native |
| Parser boot | `arcade/chess/controller/boot_config.php` | Parsing query `?bot=` dan alias |
| Adapter ulasan | `arcade/chess/assets/js/lens-engines.js` | Registry Stockfish Lite (`stockfish`), Stockfish penuh (`stockfish-full`), dan MEeL-Chess; dipakai MEeL-Lens dan bot Stockfish |
| Analisis ulasan | `arcade/chess/assets/js/lens-analysis.js` | Klasifikasi bersama, probabilitas menang/akurasi, dan deteksi pengorbanan berbasis SEE untuk MEeL-Lens dan Mode Belajar |
| Test | `tests/arcade/js/chess-engine.harness.js` | Harness Node manual untuk aturan, pencarian, evaluasi, dan diagnostik level |
| Test lokal | `tests/arcade/js/chess-local.harness.js` | Harness Node manual untuk penyimpanan, batas/hapus riwayat, alur simpan/hapus cache engine internal, pemuatan cache-first lokal dengan fallback server dan fallback langsung tanpa Cache Storage, kontrak UI cache yang dihapus, aksesibilitas select kustom, registry engine ulasan, `localStorage` permainan terakhir (termasuk nama lokal/sisi stalemate/menyerah), label hasil/kontrak setup nama lokal, alur urungkan, ekspor PGN, alur menyerah lokal/vs-AI, serta pemilihan model/human-only/fallback Belajar |

Engine mengekspos satu class `ChessGame`. Aturan, state, dan konstanta dimuat
eager, sedangkan modul AI (`evaluation.js`, `search.js`, `ai.js`) dimuat lazy
lewat `import()` saat pertama dibutuhkan; pemanggil AI/review harus
`await game.loadAi()` sebelum `getBestMove(color)` atau `evaluateBoard()`.
`getBestMove(color)` mengembalikan objek langkah legal dan mengisi
`lastSearchInfo` dengan kedalaman selesai, node, skor, dan penghitung pruning.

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

| Tingkat | Kunci internal | Label UI (ID / EN) | Pengaturan pencarian | Rentang Elo / detail UI |
|---|---|---|---|---|
| Mudah | `easy` | Mudah / Easy | depth 1, peluang blunder 25% dari 4 langkah teratas dalam 90 cp | 750-950 |
| Sedang | `medium` | Sedang / Medium | depth 2, tanpa batas waktu | 1500-1650 |
| Sulit | `hard` | Sulit / Hard | iterative depth 4, batas 900 ms | 1950-2100 |
| Ahli | `expert` | Ahli / Expert | iterative depth 6, batas 1800 ms | 2300-2450 |
| Extreme | `extreme` | Berbahaya / Dangerous | iterative depth 8, batas 2600 ms, check extension (maks 4 per jalur) | 2400-2550 |
| Ahli - Upgrade | `expert-upgrade` | Expert Upgrade | pencarian WASM SIMD di Web Worker, maks 4000 ms | label tombol: `Expert Upgrade`; target ~2500 belum beracuan; head-to-head +417 vs `expert`, +280 vs `extreme` |
| Berbahaya - Upgrade | `extreme-upgrade` | Extreme Upgrade | pencarian WASM SIMD di Web Worker, maks 6000 ms | label tombol: `Extreme Upgrade`; ringkasan pra-optimasi ~2476 (IK 95% 2419–2540; run `merged`); head-to-head +374 vs `extreme` |

Di UI, lima tingkat standar tampil berurutan (Mudah, Sedang, Sulit, Ahli,
Berbahaya), lalu dua mode upgrade ditempatkan di grup terpisah **Mode Upgrade**
sebagai `Expert Upgrade` dan `Extreme Upgrade` dengan catatan bahwa keduanya lebih kuat dari level standar
padanannya. Grup upgrade disembunyikan saat model Stockfish dipilih. Angka
target ~2500 dan ringkasan pra-optimasi ~2476 tetap didokumentasikan di halaman
benchmark, bukan di label tombol, agar tidak disalahartikan sebagai
perbandingan Elo absolut yang setara dengan hasil head-to-head. Urutan ini
didukung run `h2h-20261225-extreme-vs-expert-upgrade`: `expert-upgrade`
mengalahkan `extreme` JS 34M/12R/2K (83,33%, +280 Elo, IK 95% +191…+394, 0
kegagalan/trap).

Boot URL menerima `?bot=easy|medium|hard|expert|extreme`; alias Indonesia
`mudah`, `normal`, `sukar`, `ahli`, `master`, `berbahaya`, dan `ekstrem` juga
diterima. Nilai tidak dikenal jatuh ke `easy`.

### Model bot

Setup bot memilih model terlebih dahulu, lalu warna dan tingkat kesulitan:

| Model | Tingkat | Perilaku permainan |
|---|---|---|
| `MEeL` | Mudah, Sedang, Sulit, Ahli, Berbahaya + grup Mode Upgrade (Ahli - Upgrade, Berbahaya - Upgrade) | Pencarian MEeL-Chess lokal dengan rentang Elo di atas; mode upgrade memakai inti WASM SIMD |
| `Stockfish Lite` | Mudah–Ahli | Stockfish 19 Lite Single WASM dengan `UCI_Elo` nominal 1320/1600/1900/2400, depth 4/6/8/12, dan movetime 250/400/700/1200 ms |
| `Stockfish` | Mudah–Ahli | Stockfish 19 full Single WASM (worker JS lokal; aset lokal di-cache otomatis di Cache Storage lalu diambil cache-first dengan fallback server lokal, atau dari CDN unpkg yang dipatok secara on-demand hanya bila lokal tidak ada) dengan pemetaan tingkat sama; WASM penuh `99,169,054` byte terdekode (~73 MB Brotli), dan opsi dinonaktifkan bila sumber lokal maupun remote tidak tersedia |

Tingkat Stockfish hanya menampilkan nama kesulitan, bukan rentang Elo MEeL.
Stockfish memakai `UCI_LimitStrength true` dengan acuan `UCI_Elo` nominal; acuan
ini bukan rating MEeL yang telah dikalibrasi. WASM Stockfish Full tidak
di-commit: bila aset Full lokal tersedia, worker bawaannya menyimpannya
otomatis ke Cache Storage saat pertama dipakai tanpa dialog konfirmasi, lalu
pemuatan berikutnya cache-first dengan fallback server lokal bila cache belum
ada, terhapus, atau tidak tersedia. Hanya bila aset lokal tidak ada, UI
menampilkan persetujuan eksplisit untuk unduhan on-demand dari CDN unpkg yang
dipatok, lengkap dengan progres dan batalkan; WASM harus cocok dengan ukuran
terdekode dan SHA-256 yang dipatok lalu disimpan sementara secara internal di
Cache Storage agar worker dapat memuatnya. Bila Full tidak tersedia dari semua sumber, opsinya dinonaktifkan
dan permainan beralih berurutan: Stockfish Lite → MEeL. Bila engine gagal saat dimuat atau mencari, urutan fallback yang
sama berlaku (Full → Stockfish Lite → MEeL). Riwayat mencatat model yang diminta
dan `aiModelUsed` efektif bila berbeda. Buku pembukaan tetap diprioritaskan
untuk semua model bot pada 8 ply pertama.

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

### Mode Upgrade (WASM)

`expert-upgrade` ("Ahli - Upgrade") dan `extreme-upgrade` ("Berbahaya -
Upgrade") adalah level MEeL-Chess terpisah sehingga konfigurasi Expert dan
Extreme lama tidak berubah. Inti pencariannya adalah engine C++ asli MEeL-Chess
yang dikompilasi ke WebAssembly dengan Emscripten `-O3`, LTO, dan SIMD
(`-msimd128`), disajikan dari `arcade/chess/assets/model-chess/meel-upgrade/` dan dikompresi
menjadi `engine.wasm.br` dengan Brotli (150.906 byte / ~147 KiB, dibangun lokal
dari source C++; hasil build tidak di-commit). Browser memuat aset Brotli itu
langsung ke `WebAssembly.instantiate` dan menjalankan pencarian
di dalam Web Worker module (`assets/js/meel-wasm.js` + `assets/model-chess/meel-upgrade/worker.js`)
agar UI papan tetap responsif selama batas 4 detik (Ahli - Upgrade) dan 6 detik
(Berbahaya - Upgrade). Jika WASM gagal dimuat/dicari, mode fallback ke engine
JavaScript Expert/Extreme lama. Runtime dibangun ulang dengan stack WASM 1 MiB
(stack bawaan Emscripten 64 KiB dapat overflow dan memicu trap pada pencarian
dalam). Ringkasan run 144 game (`merged`) sebelum optimasi mengukur
`extreme-upgrade` sekitar ~2476 Elo (IK 95% 2419–2540) melawan acuan
2200/2400, dengan 0 kegagalan dan 0 langkah melewati batas waktu; lihat
[Benchmark Elo AI](benchmark.md). Engine kemudian dioptimalkan (dot product
NNUE integer SIMD, update NNUE inkremental yang digabung, evaluasi bidak/catur
buatan berbasis bitboard, pencarian penyerang SEE dari petak tujuan, langsung
memilih langkah saat hanya ada satu langkah root legal, dan soft stop pada 50%
anggaran saat langkah terbaik serta skor stabil dengan batas tetap 4000/6000
ms). Pada run head-to-head pasca-optimasi `h2h-20261224-final` (budget
produksi, 24 pembukaan bersama dengan kedua warna, 48 game per pasangan),
`expert-upgrade` mencetak 41M/6R/1K (91,67%, +417 Elo, IK 95% +307…+597)
melawan `expert`, dan `extreme-upgrade` mencetak 38M/10R/0K (89,58%, +374 Elo,
IK 95% +280…+504) melawan `extreme`; semua 96 game valid dan tervalidasi replay
tanpa trap/error. Run lanjutan `h2h-20261225-extreme-vs-expert-upgrade` (48
game, 24 pembukaan × 2 warna, 10 worker) menunjukkan `expert-upgrade` juga
mengalahkan `extreme` JS 34M/12R/2K (83,33%, +280 Elo, IK 95% +191…+394; Putih
87,5%, Hitam 79,2%) dengan 0 kegagalan/trap, sehingga kedua mode upgrade
ditempatkan setelah tingkat standar di grup Mode Upgrade pada UI. Semua ini
keunggulan relatif head-to-head, bukan Elo absolut beracuan Stockfish. Tombol
hanya menampilkan nama level; batas 4/6 detik tetap menjadi detail teknis
dokumentasi. Target acuan ~3000 belum tercapai dan `expert-upgrade` belum
memiliki pengukuran langsung beracuan Stockfish (target ~2500). Bobot NNUE
kemudian dilatih ulang sebagai model direct 768→128→1 dengan 90.252 posisi
berlabel Stockfish (85.862 latih, 4.390 validasi); MAE validasi 221,3 cp,
korelasi 0,910, dan simulasi Q12 tidak mengalami clipping. Evaluasi direct
menggantikan evaluasi handcrafted di jalur Upgrade. Match baseline WASM
melawan engine JS telah selesai, tetapi memakai baseline WASM lama, bukan bobot
direct-128; hasilnya tidak memvalidasi kekuatan model baru. Metrik Elo di atas
tetap berasal dari build sebelumnya.

## Integrasi MEeL-Lens

MEeL-Lens memilih mesin ulasan dari registry:

- **Stockfish Lite** (`stockfish`, default): Stockfish 19 Lite Single di Web
  Worker dengan MultiPV 2.
- **Stockfish** (`stockfish-full`): Stockfish 19 full Single di Web Worker
  dengan MultiPV 2; tersedia untuk ulasan permainan dan model bot.
- **MEeL-Chess** (fallback/ringan): memutar ulang posisi lalu memanggil
  `getBestMove()`, memakai `scoreCp`/`scoreMate` dari `lastSearchInfo`.
- **MEeL-upgrade** (`meel-upgrade`): menjalankan engine upgrade WASM+NNUE
  terkompilasi di Web Worker (`meel-wasm.js`) untuk ulasan dan Mode Belajar.

Preset ulasan memetakan ke `medium` (Cepat), `hard` (Seimbang), dan `expert`
(Mendalam) untuk MEeL-Chess, ke anggaran 600/1200/2400 ms untuk MEeL-upgrade,
serta preset depth/movetime untuk kedua engine Stockfish (Stockfish penuh
memakai anggaran sedikit lebih dalam). Ulasan
tersimpan mempertahankan ID engine; ulasan lama dengan `stockfish` tetap
kompatibel dengan Stockfish Lite. Untuk permainan lokal dan vs AI, data ulasan
disimpan di IndexedDB dan dilanjutkan saat game tersimpan dibuka dari riwayat.

### Klasifikasi langkah

Ulasan tersimpan MEeL-Lens dan Mode Belajar berbagi `classifyMove` dan
`detectSacrifice` dari `lens-analysis.js`. Ringkasan Game Review mengikuti
daftar ikon ala Chess.com: **Brilian** (`!!`, toska), **Bagus** (`!`, biru
kelabu), **Tricky** (`!?`, ungu), **Buku** (ikon buku, tan), **Terbaik** (`★`,
hijau), **Sangat Baik** (jempol, hijau), **Baik** (`✓`, hijau muda), **Tidak
Akurat** (`?!`, kuning), **Kesalahan** (`?`, oranye), **Terlewat** (`✕`,
koral), dan **Blunder** (`??`, merah); langkah terpaksa (`Terpaksa`) tetap
menjadi badge terpisah dan tidak dihitung dalam ringkasan 11 baris. Label/ikon
mengacu pada panduan klasifikasi Game Review Chess.com Help Center (model
Expected Points dan aturan langkah khusus), tetapi batas ambang pastinya tetap
heuristik proyek ini.

Klasifikasi memakai perubahan win-loss, kecocokan langkah terbaik, selisih
kandidat kedua, langkah terpaksa, evaluasi mate, dan deteksi pengorbanan SEE
bersama (`detectSacrifice` dari `lens-analysis.js`). **Brilian** mensyaratkan
langkah terbaik/hampir terbaik, pengorbanan terdeteksi (bidak bergerak bernilai
≥3 pion, kerugian SEE bersih ≥2 pion), peluang menang minimal 55% setelah
langkah, dan belum sepenuhnya menang sebelum langkah. **Bagus** adalah langkah
terbaik dengan selisih kandidat kedua ≥250 cp, atau ≥150 cp disertai
perubahan peluang menang kritis. **Tricky** adalah langkah non-terbaik/non-terpaksa dalam rentang
Good/Inaccuracy (kehilangan 2–10% win) yang merupakan pengorbanan atau membuat
fork, ancaman skakmat, atau skak, bukan mundur/rekaptur sederhana ke petak
tujuan langkah sebelumnya, dan bukan jenis ancaman yang sama dengan langkah
terbaik. **Terlewat** menandai peluang skakmat/menang yang terlewat; **Tidak
Akurat**, **Kesalahan**, dan **Blunder** memakai rentang win-loss yang makin
besar. Langkah buku berasal dari buku pembukaan lokal dan ditandai **Buku**.
Deteksi pengorbanan menjalankan static exchange evaluation (SEE) pada petak
tujuan dari papan sebelum/sesudah; daftar langkah legal lawan opsional
membatasi filter rekaptur. `classifyMove` juga mengembalikan properti boolean
`sacrifice` dan `tricky`. Ini heuristik: rekaptur lebih dalam diperlakukan
sebagai pseudo-legal, pin/check diabaikan, dan pemeriksaan fork/skak/ancaman
skakmat Tricky bersifat perkiraan, jadi tinjau ulang bila muncul sengketa
klasifikasi.

### Mode Belajar

**Belajar** harus diaktifkan sebelum permainan dimulai dan terkunci untuk game
tersebut. Sakelar setup bot dapat diubah sebelum **Mulai**; game AI terkunci
saat Mulai, game lokal terkunci pada langkah pertama, dan mode LAN/online
menonaktifkan Mode Belajar. Game tersimpan yang dipulihkan mengembalikan state
sesi Belajar terkunci dari snapshot, dan hidrasi tidak pernah mengaktifkan
Belajar di tengah game. Pada game lokal Mode Belajar menganalisis dan
mengklasifikasi kedua sisi; pada game vs AI hanya langkah pemain manusia.
Petunjuk/saran sebelum langkah dan highlight `is-learn-from`/`is-learn-to`
tidak ditampilkan. Sebagai gantinya, setelah langkah manusia panel Belajar
menampilkan indikator klasifikasi pasca-langkah, penjelasan, akurasi, perubahan
evaluasi, dan langkah terbaik. Model analisis dapat dipilih sebelum game
dimulai/terkunci: **Stockfish Lite** (default, depth 8, 180 ms, MultiPV 2),
**Stockfish** penuh (depth 10, 300 ms, MultiPV 2, dengan cache-first lokal otomatis,
persetujuan unduhan remote bila lokal tidak ada, dan fallback penuh → Lite → MEeL), **MEeL-Chess**
langsung, atau **MEeL-upgrade** (WASM+NNUE, 800 ms per analisis, fallback ke MEeL-Chess). Analisis langsung menganalisis lebih awal posisi setelah setiap langkah sehingga langkah manusia berikutnya hanya perlu satu pencarian pasca-langkah; pasangan langkah manusia terbaru (atau
pasangan langkah terbaru pada game lokal) tetap diantrekan dan melanjutkan setelah tampilan Lens
ditutup. Klasifikasi memakai logika bersama `classifyMove`/`detectSacrifice`/
klasifikasi buku yang sama dengan MEeL-Lens.

### Riwayat & cache engine

Sebelum permainan **Lawan Teman** lokal dimulai, card setup meminta nama pemain
Putih dan Hitam (default `Pemain 1`/`Pemain 2`); nama tampil di strip pemain
papan, tersimpan pada game dan snapshot permainan terakhir, serta dipulihkan
saat memuat permainan terakhir. Tampilan riwayat lokal yang didesain ulang
menampilkan kartu ringkasan (total game, ulasan selesai, rata-rata akurasi sisi manusia vs AI),
filter mode dan status ulasan, urutan terbaru/terlama, pilih banyak dan hapus
tunggal/terpilih/semua dengan konfirmasi, meter pemakaian 50 slot, peringatan
mendekati batas, dan perkiraan pemakaian penyimpanan browser. Judul riwayat memuat
nama pemain lokal dan badge hasil menunjukkan pemenang dengan jelas —
`bot menang sebagai putih/hitam` atau `pemain menang sebagai putih/hitam` di
vs-AI, nama pemain lokal dengan warnanya, dan `permainan seri · <alasan>`
untuk seri (`3 langkah berulang`, `tidak ada langkah legal (putih|hitam)`,
`kehabisan bidak`, `aturan 50 langkah`, atau `kesepakatan`; sisi stalemate
diambil dari hasil tersimpan atau FEN akhir). Akurasi per game dan kartu
rata-rata akurasi hanya berlaku untuk game vs AI serta memakai sisi manusia
saja (satu nilai per game); ulasan **Lawan Teman** tetap tersedia tetapi tidak
menyumbang akurasi maupun rata-rata. Checkbox, switch, dan select
native diganti secara progresif oleh kontrol kustom aksesibel sambil
mempertahankan ID/nilai select native. Riwayat lokal menyimpan maksimal **50
game** dan hanya permainan lokal atau vs AI; permainan LAN/online tidak
disimpan. Saat 50 game, penyimpanan game
baru diblokir sampai pengguna menghapus minimal satu game; penghapusan tidak
pernah otomatis. Peringatan muncul mulai 40 game (mendekati batas) dan 45 game
(kritis). Riwayat dan pengaturan lokal tidak keluar dari browser; bila
IndexedDB tidak tersedia, penyimpanan memakai memori untuk sesi saat ini.

**Urungkan dan menyerah (lokal / vs AI):** tombol header **Urungkan** hanya tersedia sebelum game over; game LAN/online tidak menampilkan undo. Di **Lawan Teman** setiap tekan menghapus tepat satu ply (satu langkah sisi yang aktif), dan auto-flip papan dipulihkan menghadap pemain yang gilirannya aktif. Di **Lawan Komputer** undo menghapus langkah manusia beserta balasan bot (atau hanya langkah manusia saat bot masih berpikir), membatalkan timer/worker AI yang tertunda dan tidak pernah menjadwalkan langkah bot lagi setelah undo; bila riwayat hanya berisi langkah pembuka AI, tidak ada yang bisa diurungkan. Replay riwayat yang tersisa memulihkan papan, tangkapan, castling, en passant, promosi, jam, repetisi, dan highlight langkah terakhir. Undo setelah game over sengaja tidak tersedia. **Menyerah** tersedia dari kartu aksi di permainan lokal, vs-AI, dan online (online tetap memberi tahu server): menyerah lokal mencatat sisi yang sedang jalan sebagai pihak yang menyerah dan memberikan kemenangan ke lawan, sedangkan menyerah vs-AI memberikan kemenangan ke bot dan membatalkan pekerjaan AI yang tertunda. Menyerah menyimpan `status: "resign"` beserta pemenangnya ke riwayat/snapshot permainan terakhir.

**Ekspor PGN:** setiap game tersimpan di daftar riwayat lokal memiliki tombol **Ekspor PGN** yang mengunduh berkas `.pgn`. Header PGN mencakup event (`MEeL-Chess - Lawan Teman` atau `Lawan Komputer`), site (`Lokal`), tanggal (tanggal lokal dari waktu selesai), nama Putih/Hitam (nama lokal atau `Pemain` vs model/tingkat bot), dan hasil (`1-0`, `0-1`, `1/2-1/2`, atau `*`). Movetext memakai langkah SAN/algebraic tersimpan dengan nomor langkah; ekspor PGN hanya untuk riwayat lokal/vs-AI tersimpan, dan impor PGN tidak diimplementasikan.

Tidak ada kontrol Simpan/Hapus cache engine di riwayat maupun pengaturan.
Aset Stockfish Lite dan Full lokal (worker/WASM) diunduh dari server lokal saat
pertama dipakai lalu otomatis di-cache di Cache Storage `meel-chess-engines-v1`;
pemuatan berikutnya dilayani service worker secara cache-first dengan fallback
server lokal bila cache kosong, terhapus, tidak tersedia, atau tidak dapat
ditulis. Bila aset Full lokal tidak tersedia, fallback unduhan on-demand remote
terkonfirmasi (CDN unpkg yang dipatok) menyimpan sementara byte WASM/worker
terdekode terverifikasi secara internal di Cache Storage (tanpa `Content-Encoding`
agar tidak mengalami dekompresi ganda) sehingga worker bawaan dapat memuatnya;
bila sumber lokal dan remote gagal, Full dinonaktifkan dan Stockfish
Lite/MEeL-Chess tetap dapat dipakai.

Permainan lokal atau vs-AI terakhir juga disimpan sebagai snapshot di
`localStorage` setelah setiap langkah. **Muat Permainan Terakhir** memulihkan
snapshot yang belum selesai: langkah, mode, model/tingkat/warna AI, nama pemain
lokal, orientasi papan, dan state Belajar terkunci. Tombol ini
disembunyikan/dinonaktifkan dan mengabaikan klik saat permainan saat ini sudah
berakhir, serta menolak snapshot terminal (misalnya skakmat yang tersimpan
sebelum **Mulai Baru**) lewat `isResumableLastGame`, sehingga posisi selesai
tidak bisa dimuat ulang lewat tombol ini. Snapshot tidak valid dibersihkan,
hidrasi tidak pernah mengaktifkan Mode Belajar di tengah game, dan permainan
LAN/online tidak pernah di-snapshot.

## Berkas & Test

- `arcade/chess/assets/model-chess/meel-default/engine.js` — facade tipis `ChessGame` (injeksi audio dan komposisi prototype).
- `arcade/chess/assets/model-chess/meel-default/` — modul `constants.js`, `rules.js`, `state.js`, `evaluation.js`, `search.js`, dan `ai.js`; loader dan harness menyalin seluruh direktori.
- `arcade/chess/assets/js/opening-book.js` — buku pembukaan 24 garis, 8 ply untuk permainan lokal/vs-AI normal di semua level; harness benchmark dan match langsung memakai set opening masing-masing.
- `arcade/chess/assets/js/chess-db.js`, `last-game.js`, `result-format.js`, `lens-analysis.js`, `history.js`, `ui-select.js`, `learn.js`, `engine-cache.js`, `lens-engines.js`, `meel-wasm.js` — penyimpanan browser, snapshot permainan terakhir, label hasil, deteksi pengorbanan/klasifikasi bersama, riwayat/kontrol aksesibel, Mode Belajar, resolusi engine internal, registry engine ulasan, dan klien Web Worker WASM upgrade.
- `arcade/chess/assets/model-chess/meel-upgrade/` — runtime WASM upgrade yang di-commit (`engine.wasm.br` Brotli, `worker.js` module worker); `.wasm` mentah, `engine.js` Emscripten, source C++, dan skrip build adalah artefak lokal yang tidak di-track.
- `arcade/chess/assets/model-chess/stockfish/` — aset worker JS Stockfish 19 Lite Single dan full Single bawaan; aset `.wasm.br` Lite di-commit, sedangkan `.wasm.br` full (`73 MB`) dan berkas `.wasm` mentah diabaikan Git/lokal opsional atau diambil on-demand untuk Full. `.htaccess` memetakan permintaan `.wasm` ke `.wasm.br` dengan `Content-Encoding: br` dan `application/wasm` bila browser menerima Brotli. Lisensi ada di `Copying.txt` dan `AUTHORS`.
- `tests/arcade/js/chess-engine.harness.js` — perft, langkah taktis, langkah
  legal per level, aturan draw, Zobrist, TT, pruning, evaluasi, SEE, diagnostik
  pencarian, kasus terminal/check quiescence, pencarian materi tidak cukup,
  konsistensi hash en passant legal, seed repetisi historis, dan pemulihan state
  saat deadline membatalkan pencarian.
- `tests/arcade/js/chess-local.harness.js` — fallback penyimpanan memori, pengaturan,
  status/batas/hapus riwayat, alur simpan/hapus cache engine internal/jalur
  tidak didukung, pemuatan cache-first lokal dengan fallback server dan fallback
  langsung tanpa Cache Storage, kontrak UI cache yang dihapus, aksesibilitas select kustom, roundtrip/validasi `localStorage`
  permainan terakhir (termasuk nama pemain lokal/sisi stalemate/menyerah), label hasil/
  kontrak setup nama lokal, alur urungkan, ekspor PGN, alur menyerah lokal/vs-AI,
  registry engine ulasan, dan alur Belajar human-only/fallback.
- `tests/arcade/js/chess-match.harness.js` — harness match manual fixed-time/
  fixed-node antar versi engine.
- `tests/arcade/js/chess-lens.harness.js` — test klasifikasi analisis
  MEeL-Lens, termasuk deteksi pengorbanan SEE bersama dan syarat Brilian.
- `tests/arcade/unit/ChessEngineJsTest.php`, `ChessLocalJsTest.php`,
  `ChessLensJsTest.php`, dan `ChessBootConfigTest.php` — wrapper PHPUnit.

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
  jauh lebih besar dan lambat inisialisasi; aset lokalnya di-cache otomatis dan
  diambil cache-first dengan fallback server lokal, atau dari CDN unpkg yang
  dipatok secara on-demand hanya bila lokal tidak ada, dan opsi dinonaktifkan
  bila kedua sumber tidak tersedia
  (permainan/ulasan/Belajar beralih ke Lite atau MEeL-Chess).
- **Rating bot Stockfish bersifat nominal:** tingkat Mudah–Ahli Stockfish
  memakai acuan `UCI_Elo` nominal ditambah batas depth/movetime dan belum
  dikalibrasi empiris di proyek ini.
- **Kaveat benchmark dan klasifikasi:** rentang Elo MEeL di tabel adalah
  estimasi relatif dari run benchmark manual yang sudah ada, bukan rating
  universal, dan tidak dijalankan ulang untuk pembaruan Full on-demand/Belajar/
  riwayat ini. Klasifikasi langkah dan akurasi adalah sinyal bimbingan heuristik
  dari kedalaman pencarian yang dikonfigurasi; Brilian bergantung pada heuristik
  pengorbanan SEE bersama di atas dan bukan penilaian objektif.
- **Riwayat hanya lokal:** riwayat/ulasan lokal berada di browser (IndexedDB,
  maksimal 50 game) dan snapshot permainan terakhir memakai `localStorage`; semuanya
  bisa hilang bila penyimpanan browser dibersihkan atau dihapus. Permainan
  LAN/online tidak disimpan atau di-snapshot lokal, dan tidak ada sinkronisasi server.
- **Aset Stockfish memakai Brotli / pemuatan cache-first:** deployment membawa
  aset `.wasm.br` Lite dan dapat menyediakan `.wasm.br`/`.wasm` Full secara lokal
  (di atas batas unggah, jadi tidak di-commit). Aset Stockfish Lite dan Full
  lokal (worker/WASM) diunduh dari server lokal saat pertama dipakai lalu
  otomatis di-cache di Cache Storage tanpa konfirmasi, kemudian dilayani
  cache-first dengan fallback server lokal bila cache belum ada, terhapus,
  tidak tersedia, atau tidak dapat ditulis. Hanya bila Full lokal tidak tersedia
  ia memakai CDN unpkg yang dipatok secara on-demand setelah persetujuan
  eksplisit. Full remote membutuhkan akses jaringan/CORS dan WebCrypto untuk
  verifikasi SHA-256; fallback remote berukuran `99,169,054` byte WASM
  terdekode (~73 MB Brotli; `99,197,314` byte termasuk worker bawaan) dan
  disimpan sementara secara internal di Cache Storage agar worker dapat
  memuatnya. Aset lokal dan Stockfish Brotli membutuhkan dukungan
  content-encoding Brotli (browser saat ini mendukungnya). Implementasi
  offline/PWA bukan bagian dari pembaruan ini.
- **Tanpa UI cache engine:** riwayat/pengaturan tidak punya kontrol Simpan/Hapus
  cache; cache berjalan otomatis secara internal. Cache Storage browser tetap
  bisa terhapus atau dievict, dan browser tanpa Cache Storage yang dapat dipakai
  beralih langsung ke server lokal. Cache Storage `meel-chess-engines-v1` dipakai
  internal untuk cache aset Lite/Full dan fallback Full remote terverifikasi.
- **Artefak build mode upgrade tidak di-track:** hanya `engine.wasm.br` dan
  module worker yang di-commit; `engine.wasm`, `engine.js`, `engine.cpp`, dan
  `build.sh` adalah artefak build/training lokal.
- **Elo mode upgrade baru terukur sebagian:** ringkasan run 144 game (`merged`)
  sebelum optimasi mengukur `extreme-upgrade` sekitar ~2476 Elo (IK 95%
  2419–2540) melawan acuan Stockfish Lite 2200/2400; PGN/log mentah run
  tersebut tidak tersedia, jadi belum diaudit ulang per langkah atau dirinci
  per pembukaan/warna. Runtime pasca-optimasi kemudian mengalahkan `expert`
  sebesar +417 Elo dan `extreme` sebesar +374 Elo pada run head-to-head 96 game
  `h2h-20261224-final` yang tervalidasi replay (skor 91,67% dan 89,58%, 0
  kegagalan), dan pada run lanjutan 48 game
  `h2h-20261225-extreme-vs-expert-upgrade`, `expert-upgrade` mengalahkan
  `extreme` JS sebesar +280 Elo (34M/12R/2K, 83,33%, IK 95% +191…+394, 0
  kegagalan). Semua run head-to-head itu relatif saja dan tidak beracuan
  Stockfish. Label tombol UI hanya menampilkan `Expert Upgrade` / `Extreme
  Upgrade` (tanpa teknologi atau durasi) agar tidak disalahartikan sebagai
  perbandingan Elo absolut; target ~2500 dan acuan ~3000 tetap belum
  terverifikasi terhadap acuan, sementara Expert/Extreme lama tetap memakai
  rentang terukur yang sudah ada.
- **Ekspor PGN, tanpa impor PGN:** game lokal/vs-AI yang tersimpan di riwayat
  bisa diekspor sebagai berkas PGN dari daftar riwayat; impor PGN belum
  diimplementasikan, dan langkah room online tetap di server untuk permainan LAN.
