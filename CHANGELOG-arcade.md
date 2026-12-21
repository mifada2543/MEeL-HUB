# Changelog — MEeL Arcade (Ekstensi Terpisah)

Mencatat perubahan pada **ekstensi arcade** (10 game: Miku & Teto Run, Chess, Snake, 2048,
Tetris, Breakout, Simon Says, Ludo, MEeL!Mania, Tangkap Pukul). Arcade adalah ekstensi terpisah dari
MEeL-HUB core — mengelola database sendiri (`arcade/schema.sql` + `arcade/migrate.php`).

Perubahan core HUB dicatat terpisah di [CHANGELOG-core.md](CHANGELOG-core.md).

Format mengikuti [Keep a Changelog](https://keepachangelog.com/), versi mengikuti
[Semantic Versioning](https://semver.org/) dengan tag `arcade-vX.Y.Z`.

Kompatibilitas minimum versi core HUB dicatat di setiap entri (mis. "Membutuhkan core >= v1.0.0").

> **Catatan:** Sebelum menjadi ekstensi terpisah, arcade adalah modul bawaan
> HUB. Tabel `rooms`, `moves` sebelumnya ada di `database/schema.sql` core
> dan kolom chess room (`white_user_id`, `black_user_id`) ditambahkan di
> migrasi v12. Sekarang semua tabel arcade dielola oleh `arcade/schema.sql`
> + `arcade/migrate.php`, dan v12 core menjadi no-op.

## [Unreleased]

### Added
- **Tangkap Pukul:** mini-game reaksi ke-10 dan game statis ke-8 di `arcade/tangkap-pukul/` — 9 lubang, tikus biasa/emas/bom, 3 tingkat kesulitan, 2 durasi ronde, kombo hingga ×5, skin yang dibuka lewat tantangan, suara WebAudio tanpa aset eksternal, dan skor lokal `localStorage` (`whack.*`); tampilan diselaraskan dengan tema gelap MEeL Arcade dan halaman kostum menautkan kembali ke Arcade.
- **Pemilihan mode catur lewat URL:** `index.php` default Lawan Teman, `?bot=easy|medium|hard|expert` (alias `mudah`/`normal`/`sukar`/`ahli`/`master`) untuk Lawan Komputer, `?lan`/`?lan=1`/`?lan=menu` untuk menu LAN, dan `?lan=CODE` untuk langsung membuka room; peserta lama melanjutkan warna semula, non-peserta bergabung sebagai Hitam bila slot kosong. Request LAN tanpa login diarahkan ke halaman login.
- **Tombol Putar Papan:** papan bisa diputar manual di semua mode tanpa mengubah koordinat logika; klik, keyboard, highlight, dan sinkronisasi LAN tetap benar.
- **Diagnostik kesulitan AI:** `lastSearchInfo` (`level`, `depth`, `nodes`, `timeMs`) diisi setiap `getBestMove()` dan diverifikasi harness (`easy` depth 1, `medium` depth 2, `hard` minimal depth 2).
- **Tata letak catur ala chess.com dengan identitas MEeL:** papan 8×8 dengan koordinat a–h/1–8, strip pemain di atas dan bawah papan (nama warna, peran, bidak tertangkap, badge keunggulan materi `+n`, highlight giliran aktif), status bar di atas papan dengan badge status dan chip Kode Room (`Room CODE · Putih/Hitam`), Riwayat Langkah di kolom kanan, kartu aksi (Tawarkan Remis/Menyerah) khusus online aktif, panel navigasi inline sebelum langkah pertama yang berubah menjadi drawer hamburger setelah langkah pertama (tutup lewat X/backdrop/Escape), tombol mute suara di header, serta tata letak mobile responsif tanpa overflow horizontal.
- **Drag-and-drop papan catur untuk mouse dan sentuhan:** Pointer Events dengan legal dot/cincin tangkap, ghost bidak yang mengikuti pointer setelah ambang 5 px, highlight hover, dan eksekusi lewat jalur bersama `performMoveTo` sehingga modal promosi, simpan/polling LAN, balasan AI, auto-flip lokal, serta rotasi papan (`viewToBoard()`) tetap konsisten; klik-pindah dan keyboard panah + Enter/Space tetap didukung.
- **Suara catur kayu disintesis + tombol mute:** `assets/js/audio.js` (opsi B) mensintesis efek kayu WebAudio tanpa aset eksternal (tock langkah, ketukan capture berlapis, dua tock castling, chime skak dua nada, arpeggio promosi, frasa turun game over) dengan master gain kecil dan variasi pitch; tombol mute di header menyimpan preferensi di `localStorage` key `meelChessMuted` dan tetap menghormati `game.muteSounds` saat sinkronisasi LAN.
- **Pilihan warna & tombol Mulai di mode bot:** mode Lawan Komputer kini punya card setup di atas papan (dibuka saat memilih mode bot atau menekan **Ulangi**) berisi pilihan **Main sebagai** Putih/Hitam, empat tingkat kesulitan, dan tombol **Mulai**; bermain sebagai Hitam membalik orientasi papan, menukar strip pemain, dan membuat AI (Putih) melangkah lebih dulu. Strip sisi AI berlabel **Lawan Komputer (AI - {Mudah/Sedang/Sulit/Ahli})** sesuai tingkat aktif. Pilihan baru diterapkan saat Mulai; tombol X/Escape menutup card tanpa menghapus permainan aktif.
- **Tingkat Ahli dan konfigurasi bot terpusat:** level keempat `expert` memakai depth maksimum 6 dan batas 1800 ms, pengaturan difficulty dipusatkan, kandidat blunder Mudah dibatasi 4 teratas, dan `executeMove()` memvalidasi tipe promosi serta menolak promosi pada langkah non-promosi.
- **MEeL-Lens (game review):** card hasil permainan menampilkan alasan hasil, ringkasan pelatih, statistik setelah analisis, dan tombol **Ulasan Permainan**; tampilan ulasan berisi papan navigasi, eval bar, grafik evaluasi interaktif dengan grid/area/kursor dan pilihan perspektif Putih/Hitam, daftar langkah berklasifikasi, badge klasifikasi di pojok petak tujuan, kartu akurasi per pemain, coach card bertone, panel ringkas sticky di desktop, progres/stop dengan indikator loading pada tombol Analisis, preset **Cepat/Seimbang/Mendalam**, serta registry engine **Stockfish WASM** dan **MEeL Engine**. Ulasan hanya untuk permainan saat ini dan tidak disimpan ke database/IndexedDB. Navigasi langkah mendukung tombol panah kiri/kanan, langkah pembukaan yang cocok dengan buku kecil diberi klasifikasi **Teori** dengan ikon buku, dan langkah **Bagus Sekali** memakai aksen biru.
- **Stockfish WASM untuk MEeL-Lens:** Stockfish 19 Lite Single (JS + WASM, single-thread) disajikan lokal dengan MIME `application/wasm`, di-cache service worker, dan diberi atribusi GPL-3.0 di `NOTICE`/`NOTICE-id` beserta `Copying.txt`/`AUTHORS`; pengaturan Threads tidak ditampilkan.

### Changed
- **Resolusi path tidak lagi bergantung pada working directory:** seluruh `require`/`include` di `arcade/` memakai `__DIR__`, jadi controller yang di-`include` dari tempat lain tidak lagi bisa memuat berkas yang salah.
- **AI catur ditulis ulang:** level Mudah/Sedang/Sulit/Ahli kini benar-benar berbeda, AI mengevaluasi balasan lawan, dan dapat memainkan kedua warna.
- **Aset catur disatukan:** papan, modal promosi, dan panel bidak tertangkap memakai satu set SVG; tema papan dipusatkan di CSS.
- **Bidak catur memakai set Cburnett resmi:** papan, modal promosi, dan panel bidak tertangkap memakai 12 SVG resmi Cburnett (Wikipedia/Lichess) dengan atribusi CC BY-SA 3.0; rim/shadow buatan dihapus.
- **Card dan dialog catur diselaraskan dengan MEeL:** seluruh card memakai permukaan/border/aksen MEeL; konfirmasi dan alert memakai `meelConfirm`/`meelAlert` alih-alih SweetAlert mentah.
- **Kesulitan AI terkunci selama permainan:** di mode Lawan Komputer, tombol Mudah/Sedang/Sulit/Ahli, pilihan warna, dan tombol Mulai dinonaktifkan setelah langkah pertama (atau saat AI berpikir) sampai permainan selesai; Ulangi membuka card setup untuk menyiapkan permainan baru.
- **Konsistensi tingkat kesulitan AI:** langkah acak Mudah dibatasi ke jendela 90 cp dari langkah terbaik, Sulit selalu menyelesaikan minimal depth 2 sebelum batas waktu, dan pencarian mengenali repetisi tiga kali lewat Zobrist agar tidak memilih langkah remis saat ada langkah lebih baik.
- **Keamanan LAN catur diperketat:** `save_move.php` menolak langkah di luar giliran, room yang belum diisi lawan, game yang sudah berakhir, dan payload tidak valid; `check_room_status.php` mengembalikan warna peserta untuk melanjutkan room; `join_room.php` menormalisasi kode room.
- **Pencarian AI catur dipercepat:** MEeL Engine kini memakai transposition table, null-move pruning, late move reduction, serta killer/history heuristic; pada benchmark depth 4 posisi pembuka nodes turun 7548→2237 dan di posisi midgame 118009→30014 (~75%) dengan langkah terbaik tetap sama. `lastSearchInfo` menambahkan `ttHits`, `ttStores`, `nullCuts`, `lmrReductions`, dan `killerCuts` untuk verifikasi harness.
- **Evaluasi & pencarian AI catur diperkaya:** evaluasi tapered dengan struktur pion (passed/isolated/doubled/connected), king safety, mobilitas bidak, ditambah PVS di root; `lastSearchInfo` kini juga memuat `scoreCp`, `scoreMate`, `pvsSearches`, dan `pvsResearches`.
- **MEeL-Lens memakai skor pencarian MEeL:** adapter MEeL Engine tidak lagi memakai evaluasi statis untuk skor baris analisis, melainkan `scoreCp`/`scoreMate` dari pencarian, sehingga klasifikasi dan akurasi MEeL lebih konsisten.
- **Benchmark engine catur:** harness manual `tests/js/chess-match.harness.js` untuk match antar-versi engine pada mode fixed-time dan fixed-nodes, dengan opening bervariasi, warna bergantian, laporan W/D/L, skor, estimasi Elo, dan margin 95%; engine juga mendukung batas node opsional (`nodeLimit`).
- **Verifikasi transposition table:** entri TT pada depth tertentu menyimpan board hash dan hanya dipakai bila hash posisi saat ini cocok, mengurangi risiko cutoff dari tabrakan hash 32-bit.
- **SEE untuk urutan tangkapan:** evaluasi pertukaran statis (swap-list) kini dipakai saat mengurutkan tangkapan, sehingga tangkapan yang kehilangan materi dipindah setelah langkah tenang/killer; test mencakup tangkapan bebas, tangkapan yang dibela, dan perbedaan skor ordering.
- **Standardisasi istilah catur Indonesia:** mode dan label kesulitan memakai Lawan Teman, Lawan Komputer, Mudah/Sedang/Sulit/Ahli, serta istilah Skak, Skakmat, Remis, Menyerah, Riwayat Langkah, Promosi Bidak, Tingkat Kesulitan AI, Kode Room, Tawarkan Remis, Putar Papan, dan Ulangi/Main Lagi; parameter URL `?bot=easy|medium|hard|expert` beserta alias `mudah`/`normal`/`sukar`/`ahli`/`master` tetap didukung.

### Fixed
- **`bind_param` merusak data saat unggah rhythm:** kolom string di `arcade/rhythm/api/upload.php` di-bind dengan tipe integer, sehingga nilainya tersimpan `'0'`. Tipe bindnya dikoreksi dan sekarang diuji terhadap skema.
- **AI Sulit hanya memilih langkah pertama atau check:** pencarian tidak memperbarui giliran sehingga langkah lawan tidak pernah dievaluasi.
- **Bidak hitam tenggelam di petak gelap:** ukuran bidak dinormalisasi dan kontras dicapai lewat set Cburnett resmi tanpa rim/shadow buatan.
- **Panel bidak tertangkap ambigu:** label dan warna bidak kini sesuai pemiliknya; glyph Unicode yang bergantung font diganti SVG.
- **Status remis dilaporkan sebagai stalemate:** aturan 50 langkah, repetisi tiga kali, dan materi tidak cukup kini mengembalikan status draw dengan alasan benar.
- **Castling dan notasi:** castling memerlukan benteng hadir dan jalur aman; notasi aljabar didisambiguasi.
- **Stockfish MEeL-Lens gagal dimuat:** aset Stockfish semula berada di `assets/vendor/` yang diblokir aturan Apache `RedirectMatch 403`; aset dipindah ke `arcade/chess/assets/stockfish/` dan MIME `application/wasm` ditambahkan di `.htaccess` root.
- **Pemetaan bidak tertangkap dan keunggulan materi tertukar:** `game.captured.w` (bidak hitam yang ditangkap Putih) kini dirender ke strip Putih dengan bidak hitam, dan `game.captured.b` (bidak putih yang ditangkap Hitam) ke strip Hitam dengan bidak putih; skor materi dihitung dari sisi yang benar (pion=1, kuda=3, gajah=3, benteng=5, ratu=9) sehingga badge `+n` muncul di sisi yang unggul.

## [1.0.0] - 2026-09-19

> Membutuhkan core >= v1.0.0

### Added

- **Miku & Teto Run:** Game endless runner dengan karakter Miku dan Teto
- **Chess:** Catur multiplayer online dengan room system
- **Snake:** Klasik snake game
- **2048:** Puzzle game angka
- **Tetris:** Klasik block stacking
- **Breakout:** Pemecah brick dengan bola
- **Simon Says:** Memory game dengan pola warna dan suara
- **Ludo:** Board game klasik
- **MEeL!Mania:** Rhythm game dengan musik dari library MEeL Music
- **Room System:** Pembuatan dan pengelolaan room untuk chess multiplayer
- **Score System:** High score tracking untuk semua game
- **Separate Database:** Schema dan migration terpisah dari core (`arcade/schema.sql` + `arcade/migrate.php`)
- **Module System:** 3-lapis keputusan (Physical, Flag, Toggle) untuk enable/disable arcade
- **Admin Toggle:** Panel admin untuk mengaktifkan/menonaktifkan arcade tanpa restart
- **HTMX Integration:** Pembaruan dinamis untuk leaderboard dan room status

### Changed
- Arcade di-extract dari core HUB menjadi ekstensi terpisah
- Database tables (`rooms`, `moves`, `arcade_song`, `arcade_score`) dipindahkan ke `arcade/schema.sql`
- Migration dijalankan terpisah via `php arcade/migrate.php`

### Fixed
- Garbage collector tidak error saat arcade tidak terpasang
- PHPUnit tests chess auto-skip saat arcade disabled
- Router mengarahkan arcade routes ke optional route map saat tidak tersedia

<!--
## [1.1.0] - YYYY-MM-DD
> Membutuhkan core >= v1.0.0
### Added
-
-->
