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

## [Unreleased] - core 2.7.0

### Added
- **Stockfish cache-first otomatis + fallback remote on-demand:** WASM Stockfish Full tetap di luar Git. Aset Stockfish Lite dan Full lokal (worker/WASM) diunduh dari server lokal saat pertama dipakai lalu otomatis disimpan ke Cache Storage `meel-chess-engines-v1` tanpa dialog konfirmasi dan tanpa UI kontrol cache; pemuatan berikutnya mengambil dari Cache Storage lebih dulu dan fallback ke server lokal bila cache belum ada, terhapus, tidak tersedia, atau Cache Storage tidak dapat ditulis (browser tanpa Cache Storage langsung memakai server lokal). Probe HEAD lokal dilakukan lebih dulu. Hanya bila aset lokal tidak ada, alur remote meminta persetujuan eksplisit, menampilkan progres dan tombol batal, memverifikasi ukuran terdekode `99,169,054` byte + SHA-256, lalu menyimpan sementara byte worker/WASM secara internal di Cache Storage agar Web Worker dapat memuatnya dari CDN `unpkg` yang dipatok (probe HEAD singkat 20 detik). Bila sumber lokal dan remote gagal, Full dinonaktifkan dengan fallback Stockfish Lite/MEeL-Chess.
- **Riwayat Lokal didesain ulang + kontrol aksesibel:** ringkasan total game, ulasan selesai, dan rata-rata akurasi; filter mode (semua/lokal/vs AI) dan status ulasan; urutan terbaru/terlama; pilih semua dan hapus tunggal/terpilih/semua dengan konfirmasi; meter slot 50 dan perkiraan penyimpanan. Checkbox/switch kustom dan pengganti select native (`ui-select.js`, listbox/keyboard) menjaga ID dan nilai select native tetap kompatibel.
- **Mode Belajar terkunci + umpan balik human-only vs AI:** Mode Belajar dipilih sebelum game dimulai (sebelum Mulai di setup bot atau langkah pertama lokal) lalu terkunci untuk game tersebut, dipulihkan bersama game tersimpan tanpa hidrasi yang mengaktifkan Belajar di tengah game; LAN/online menonaktifkan Belajar. Pada vs AI hanya langkah manusia yang dianalisis/diklasifikasi; petunjuk/saran sebelum langkah dan highlight `is-learn-from`/`is-learn-to` dihapus, diganti indikator klasifikasi pasca-langkah (pemain lokal tetap kedua sisi). Analisis melanjutkan pasangan langkah manusia terbaru dan dapat lanjut setelah Lens ditutup. Kartu Mode Belajar ditempatkan di bawah Riwayat Langkah di kolom kanan secara konsisten di mobile maupun desktop (tidak lagi dipindahkan ke panel navigasi).
- **Nama pemain Lawan Teman + hasil riwayat yang jelas:** sebelum permainan lokal **Lawan Teman** dimulai, card setup meminta nama Putih dan Hitam (default `Pemain 1`/`Pemain 2`); nama tampil di strip pemain papan, tersimpan bersama game (`players`) dan snapshot permainan terakhir, dipulihkan saat memuat game terakhir, serta tampil di judul riwayat. Badge hasil kini memakai `result-format.js` bersama: **bot menang sebagai putih/hitam** atau **pemain menang sebagai putih/hitam** di vs-AI, **{nama} menang sebagai putih/hitam** di lokal, dan **permainan seri · {alasan}** (`3 langkah berulang`, `tidak ada langkah legal (putih|hitam)` dengan sisi dari hasil/FEN, `kehabisan bidak`, `aturan 50 langkah`, atau `kesepakatan`). Tidak ada perubahan backend/database/skema.
- **Deteksi pengorbanan bersama + klasifikasi Brilian:** `detectSacrifice` berbasis SEE di petak tujuan dipakai bersama MEeL-Lens dan Mode Belajar melalui `lens-analysis.js`; hasil klasifikasi mengekspos `sacrifice`, dan **Brilian** diberikan untuk langkah terbaik/hampir terbaik yang merupakan pengorbanan dan mempertahankan peluang menang minimal 55%. Rentang Elo MEeL yang sudah ada tetap ditampilkan dan kaveat benchmark/heuristik SEE didokumentasikan. Mode Belajar dan MEeL-Lens berbagi helper klasifikasi buku (`buildBookPrefixes`/`applyBookClassification`) sehingga label/ikon **Buku** konsisten.
- **Pemilihan model Mode Belajar:** kartu Mode Belajar memiliki select aksesibel `learn-engine-select` (**Stockfish Lite** default, **Stockfish** Full, atau **MEeL-Chess**) yang tersimpan di `learn.engine`, terkunci setelah sesi game dimulai, dan memakai rantai fallback Full → Lite → MEeL (atau Lite → MEeL untuk default; MEeL langsung bila dipilih). Memilih Full memakai aset lokal secara cache-first otomatis bila tersedia, atau persetujuan unduhan remote on-demand yang sama dengan Full lainnya bila aset lokal tidak ada; status panel menampilkan model aktif/cadangan.
- **Ringkasan Game Review 11 klasifikasi + Tricky:** ringkasan ulasan kini mengikuti daftar ikon bulat ala Chess.com — **Brilian** (`!!`), **Bagus** (`!`), **Tricky** (`!?`), **Buku** (ikon buku), **Terbaik** (`★`), **Sangat Baik** (jempol), **Baik** (`✓`), **Tidak Akurat** (`?!`), **Kesalahan** (`?`), **Terlewat** (`✕`), dan **Blunder** (`??`) — dengan warna ikon/badge senada di MEeL-Lens, papan, Mode Belajar, dan daftar langkah; **Tricky** mendeteksi pengorbanan/fork/ancaman skakmat/skak non-terbaik yang sulit dihadapi (bukan mundur/rekaptur sederhana) dan label **Buku** menggantikan **Teori**. Ambang tetap heuristik proyek dan bukan skor resmi Chess.com.

### Changed
- **Dokumentasi EN/ID diselaraskan:** `chess-ai.md`, `modules.md`, `testing.md`, dan `arcade/benchmark.md` (EN/ID) diperbarui untuk perilaku cache-first otomatis Stockfish Lite/Full dengan fallback server lokal dan fallback remote on-demand, penghapusan UI cache engine, kunci/restore Mode Belajar, umpan balik human-only, nama pemain Lawan Teman dan label hasil riwayat, klasifikasi pengorbanan/Brilian dan kaveatnya, desain riwayat/kontrol aksesibel, rentang Elo, serta batasan benchmark/offline-PWA; klaim lama "tanpa panggilan remote" dihapus.
- **Muat Permainan Terakhir hanya untuk permainan belum selesai:** tombol **Muat Permainan Terakhir** disembunyikan/dinonaktifkan dan handler klik mengabaikan trigger saat permainan saat ini sudah berakhir (`game.isGameOver`), serta snapshot terminal (`snapshot.result`, misalnya skakmat yang tersimpan sebelum **Mulai Baru**) ditolak oleh `isResumableLastGame`; klik tidak bisa mengembalikan posisi checkmate lama lewat tombol ini.
- **Akurasi riwayat hanya vs AI:** baris riwayat dan kartu **Rata-rata akurasi** kini hanya memakai akurasi sisi manusia pada game mode `ai` (satu nilai per game lewat `humanAccuracyForGame`/`humanColorForGame`); review **Lawan Teman** tetap tersedia dan klasifikasinya tetap tersimpan, tetapi akurasi kedua pemain tidak ditampilkan dan tidak dihitung ke rata-rata sehingga tidak terjadi hitungan ganda pemain 1 + pemain 2. Kartu ringkasan menampilkan keterangan `dari ulasan vs AI`.
- **Terjemahan EN arcade:** `arcade-i18n.js` memuat pemetaan baru untuk teks Full/Lite, persetujuan/progres/batal unduhan remote (`Unduh Stockfish Full?`/`UNDUH`), catatan penyimpanan tanpa model cache, setup nama Lawan Teman, label hasil/pemenang/seri, Mode Belajar terkunci, klasifikasi langkah, serta pola dinamis (jumlah dipilih/slot, ukuran, sumber unduhan, nama pemain, error bertingkat).
- **Cache-bust modul JS catur:** query versi impor di graf modul catur dan harness dinaikkan ke `?v=20261223-10` agar browser/service worker mengambil modul terbaru setelah perubahan ini; tidak ada perubahan backend, database, atau skema.

### Removed
- **Kontrol cache engine di UI:** panel **Mesin Ulasan / Cache lokal** beserta tombol simpan/unduh/hapus cache dan wiringnya di tampilan riwayat/pengaturan dihapus; cache engine kini diisi otomatis secara internal (cache-first) tanpa kontrol manual.

### Fixed
- **Label pemenang vs-AI terbalik di riwayat:** `buildGameRecord` kini menyimpan `playerColor` (warna manusia) dan `formatGameResult` membandingkan pemenang dengan warna tersebut, bukan menganggap `aiColor` lama sebagai warna bot; snapshot/record lama yang berisi `aiColor` tetap dibaca sebagai warna manusia, sehingga pemain Putih yang checkmate bot Hitam kini tampil `pemain menang sebagai putih`, bukan `bot menang sebagai putih`.
- **Stabilitas cache/probe/analisis catur:** kegagalan simpan/hapus cache engine membersihkan cache dan metadata dengan benar serta tetap memancarkan status; probe ketersediaan Full diserialkan agar tidak balapan; guard ditambahkan untuk analisis/hidrasi/pemindaian ulasan yang mulai bersamaan, resume Belajar yang tidak aktif, dan antrean review terbaru dipusatkan.

## [1.2.0] - core 2.7.0 (2026-12-22)

### Added
- **Harness benchmark Elo AI catur:** harness manual di `benchmark/chess-elo/` (gitignored, artefak lokal) untuk mengukur MEeL Engine melawan Stockfish 19 Lite WASM single-thread; bukan bagian dari `node --test` atau `composer test:all`.
- **Benchmark Extreme/Berbahaya:** run final `extreme-20261222` (144 game: 72 melawan `2200` dan 72 melawan `2400`, `max-plies 160`, set `openings.json` lama yang sama dengan run Easy–Expert) selesai dengan 84 menang / 37 remis / 23 kalah, estimasi Elo 2469 (IK 95% 2416–2527), 0 record invalid; rentang UI Berbahaya ditetapkan `2400-2550`.
- **Dokumentasi benchmark Elo AI:** halaman pasangan `docs/en/arcade/benchmark.md` dan `docs/id/arcade/benchmark.md` berisi laporan benchmark 576 game final Easy–Expert (144 per tingkat) dan 144 game final Extreme, ditautkan dari indeks Arcade, daftar game, halaman testing, dan navigasi dokumentasi.
- **Fitur lokal catur:** riwayat permainan lokal/vs AI di IndexedDB browser `meel-chess` (maksimal 50 game, peringatan mulai 40/45, blokir simpan saat penuh tanpa hapus otomatis), ulasan MEeL-Lens tersimpan/lanjut, hapus satu/terpilih/semua dengan konfirmasi, mode **Belajar** langsung untuk kedua sisi (Stockfish cepat + fallback MEeL-Chess, nonaktif di LAN/online), dan cache engine ulasan opsional di Cache Storage `meel-chess-engines-v1` (default mati); tidak ada database server/API baru.
- **Muat permainan terakhir via `localStorage`:** permainan lokal/vs-AI terakhir disimpan sebagai snapshot `meelChessLastGame` setelah setiap langkah; tombol **Muat Permainan Terakhir** di panel mulai memulihkan langkah, mode, model/tingkat/warna AI, orientasi papan, dan overlay selesai. Snapshot divalidasi dengan replay sebelum dipulihkan, data rusak dibersihkan, dan permainan LAN/online tidak pernah di-snapshot.
- **Variasi pembukaan catur:** buku pembukaan `opening-book.js` (24 garis, 8 ply) dipakai semua level AI di permainan normal lokal/vs AI tanpa mengubah engine; set benchmark baru `openings-v2.json` (24 garis, 8 ply) dan `openings-match.json` (12 garis seimbang) tersedia terpisah dari `openings.json` lama, dengan dukungan `--openings` dan `--per-opening` di harness benchmark agar set lama/baru tidak dicampur.
- **Model bot Stockfish Lite dan Stockfish penuh:** setup Lawan Komputer memilih model lebih dulu (`MEeL`, `Stockfish Lite`, `Stockfish`), lalu warna dan tingkat Mudah–Ahli (MEeL tetap punya Berbahaya/Extreme). Stockfish memakai Stockfish 19 WASM lokal, `UCI_LimitStrength` + `UCI_Elo` nominal, fallback berurutan penuh → Lite → MEeL, dan riwayat mencatat model efektif `aiModelUsed`.
- **Stockfish penuh untuk Game Review dan Brotli default:** aset Stockfish 19 full Single ditambahkan dan didaftarkan sebagai engine review `stockfish-full` dengan preset depth/waktu sendiri; aset WASM Lite default memakai `.wasm.br` (Brotli) yang disajikan lewat `.htaccess` dengan `Content-Encoding: br` dan `Content-Type: application/wasm`; `.wasm.br` Stockfish penuh dan berkas `.wasm` mentah diabaikan lewat `.gitignore` (full Brotli melebihi batas unggah proyek dan disediakan lokal/opsional); cache engine menyimpan byte terdekode tanpa `Content-Encoding` agar tidak terdekompresi ganda. Cache Lite/penuh tetap opsional dan dikelola terpisah di tampilan riwayat.

### Changed
- **Rentang Elo bot catur di UI:** label tingkat kesulitan menampilkan rentang Elo hasil benchmark melawan Stockfish 19 Lite WASM — Mudah `750-950`, Sedang `1500-1650`, Sulit `1950-2100`, Ahli `2300-2450`, Berbahaya `2400-2550`; detail skala nominal dan keterbatasannya ada di halaman benchmark.
- **Pemisahan label Elo MEeL dan Stockfish:** rentang Elo MEeL hanya tampil untuk level MEeL; level Stockfish Lite/penuh hanya menampilkan nama kesulitan dan riwayat menampilkan model bot yang dipakai.
- **Mesin catur dimodularkan:** `engine.js` kini facade tipis yang mempertahankan API publik `ChessGame`, injeksi `sounds`, dan komposisi prototype; implementasi dipecah ke `engine/constants.js`, `rules.js`, `state.js`, `evaluation.js`, `search.js`, dan `ai.js`. Loader harness, match, dan benchmark ikut menyalin direktori `engine/` sehingga perilaku level Easy–Expert/Extreme dan evaluasi tidak berubah tanpa disengaja.

## [1.1.0] - core 2.7.0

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
- **MEeL-Lens (game review):** card hasil permainan menampilkan alasan hasil, ringkasan pelatih, statistik setelah analisis, dan tombol **Ulasan Permainan**; tampilan ulasan berisi papan navigasi, eval bar, grafik evaluasi interaktif dengan grid/area/kursor dan pilihan perspektif Putih/Hitam, daftar langkah berklasifikasi, badge klasifikasi di pojok petak tujuan, kartu akurasi per pemain, coach card bertone, panel ringkas sticky di desktop, progres/stop dengan indikator loading pada tombol Analisis, preset **Cepat/Seimbang/Mendalam**, serta registry engine **Stockfish WASM** dan **MEeL-Chess**. Ulasan permainan lokal/vs AI disimpan di IndexedDB dan dilanjutkan dari riwayat; permainan LAN/online hanya sesi berjalan. Navigasi langkah mendukung tombol panah kiri/kanan, langkah pembukaan yang cocok dengan buku kecil diberi klasifikasi **Buku** dengan ikon buku, dan langkah **Bagus** memakai aksen biru kelabu.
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
- **Benchmark engine catur:** harness manual `tests/arcade/js/chess-match.harness.js` untuk match antar-versi engine pada mode fixed-time dan fixed-nodes, dengan opening bervariasi, warna bergantian, laporan W/D/L, skor, estimasi Elo, dan margin 95%; engine juga mendukung batas node opsional (`nodeLimit`).
- **Verifikasi transposition table:** entri TT pada depth tertentu menyimpan board hash dan hanya dipakai bila hash posisi saat ini cocok, mengurangi risiko cutoff dari tabrakan hash 32-bit.
- **SEE untuk urutan tangkapan:** evaluasi pertukaran statis (swap-list) kini dipakai saat mengurutkan tangkapan, sehingga tangkapan yang kehilangan materi dipindah setelah langkah tenang/killer; test mencakup tangkapan bebas, tangkapan yang dibela, dan perbedaan skor ordering.
- **Standardisasi istilah catur Indonesia:** mode dan label kesulitan memakai Lawan Teman, Lawan Komputer, Mudah/Sedang/Sulit/Ahli, serta istilah Skak, Skakmat, Remis, Menyerah, Riwayat Langkah, Promosi Bidak, Tingkat Kesulitan AI, Kode Room, Tawarkan Remis, Putar Papan, dan Ulangi/Main Lagi; parameter URL `?bot=easy|medium|hard|expert` beserta alias `mudah`/`normal`/`sukar`/`ahli`/`master` tetap didukung.

### Fixed
- **Modul JS catur tersangkut cache lama:** seluruh impor modul catur kini memakai query versi `20261223-1` yang konsisten (termasuk `engine.js`, `lens.js`, `lens-engines.js`, `engine-cache.js`, dan `chess-db.js`) agar browser dan service worker mengambil modul terbaru; harness engine/lens ikut menyesuaikan impor audio berversi dan modul DB yang sama.
- **Pilihan engine MEeL-Lens terkunci pada Stockfish penuh:** memulai analisis setelah mengganti engine/preset memuat ulang ulasan tersimpan dan menimpa pilihan ke engine lama; pilihan manual kini menghentikan hidrasi ulasan lama sehingga MEeL-Chess, Stockfish Lite, dan Stockfish dapat dipilih dan tersimpan.
- **Bot Stockfish mengembalikan boolean sebagai langkah:** `findStockfishMove` memakai `.some(...)` sehingga hasilnya `true`/`false`, bukan objek langkah; diganti `.find(...)` agar langkah legal Stockfish benar-benar dijalankan.
- **Keandalan pencarian MEeL-Chess:** stalemate dan checkmate kini dikenali sebelum stand-pat di quiescence; posisi materi tidak cukup bernilai remis 0 di search/quiescence; evasion check tetap dicari pada batas kedalaman tangkapan dengan batas rantai check terpisah dan skor aman; hash en passant hanya memasukkan tangkapan legal; peta repetisi di-seed dari seluruh `positionHistory` dengan identitas Zobrist konsisten; deadline diperiksa rekursif di root/search/quiescence dan abort memulihkan state, tidak menyimpan entri TT, serta tidak mengganti langkah/skor iterasi selesai (depth 1–2 tetap dikecualikan dari deadline).
- **`bind_param` merusak data saat unggah rhythm:** kolom string di `arcade/rhythm/api/upload.php` di-bind dengan tipe integer, sehingga nilainya tersimpan `'0'`. Tipe bindnya dikoreksi dan sekarang diuji terhadap skema.
- **AI Sulit hanya memilih langkah pertama atau check:** pencarian tidak memperbarui giliran sehingga langkah lawan tidak pernah dievaluasi.
- **Bidak hitam tenggelam di petak gelap:** ukuran bidak dinormalisasi dan kontras dicapai lewat set Cburnett resmi tanpa rim/shadow buatan.
- **Panel bidak tertangkap ambigu:** label dan warna bidak kini sesuai pemiliknya; glyph Unicode yang bergantung font diganti SVG.
- **Status remis dilaporkan sebagai stalemate:** aturan 50 langkah, repetisi tiga kali, dan materi tidak cukup kini mengembalikan status draw dengan alasan benar.
- **Castling dan notasi:** castling memerlukan benteng hadir dan jalur aman; notasi aljabar didisambiguasi.
- **Stockfish MEeL-Lens gagal dimuat:** aset Stockfish semula berada di `assets/vendor/` yang diblokir aturan Apache `RedirectMatch 403`; aset dipindah ke `arcade/chess/assets/stockfish/` dan MIME `application/wasm` ditambahkan di `.htaccess` root.
- **Rewrite Brotli Stockfish tidak aktif di subdirektori:** aturan rewrite `.htaccess` root tidak diwariskan ke `arcade/` yang punya `.htaccess` sendiri; aturan `.wasm` → `.wasm.br` dipindah ke `arcade/.htaccess` dengan header `Content-Encoding: br`, `Content-Type: application/wasm`, dan `Vary: Accept-Encoding` hanya saat Brotli dipilih. Setelah perubahan ini `.wasm.br` Lite menjadi aset WASM default yang di-commit, `.wasm.br` penuh diabaikan Git karena melebihi batas unggah proyek dan disediakan lokal/opsional, dan `.wasm` mentah di-untrack/diabaikan Git.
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
