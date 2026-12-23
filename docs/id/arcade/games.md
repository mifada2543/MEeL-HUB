# 🎮 Game & Kontrol

Halaman ini mendaftar 10 game yang disediakan ekstensi Arcade beserta kontrolnya.
Data yang sama dipakai halaman hub (`arcade/index.php`) untuk pencarian, filter
kategori, pengurutan, favorit, dan modal detail.

## Daftar Game

| # | Game | Folder | Tipe | Pemain | Kontrol |
|---|---|---|---|---|---|
| 1 | Miku & Teto Run | `arcade/dino/` | Statis | 1 | Panah Atas (↑) lompat, Panah Bawah (↓) merunduk |
| 2 | Chess | `arcade/chess/` | PHP + DB | 2 | Mouse/sentuh (klik atau drag bidak), panah keyboard + Enter/Space |
| 3 | Snake | `arcade/snake/` | Statis | 1 | Tombol panah & WASD |
| 4 | 2048 | `arcade/2048/` | Statis | 1 | Tombol panah, WASD, swipe |
| 5 | Tetris | `arcade/tetris/` | Statis | 1 | Tombol panah & WASD |
| 6 | Breakout | `arcade/breakout/` | Statis | 1 | Mouse, sentuh, tombol panah |
| 7 | Simon Says | `arcade/simon-says/` | Statis | 1 | Klik, tap, tombol 1–4 |
| 8 | Ludo | `arcade/ludo/` | Statis | 2–4 | Mouse, tap, dadu |
| 9 | MEeL!Mania | `arcade/rhythm/` | PHP + DB | 1 | Tombol A, S, K, L & sentuh |
| 10 | Tangkap Pukul | `arcade/tangkap-pukul/` | Statis | 1 | Mouse, tap, tombol 1–9 |

## Catatan per Game

- **Miku & Teto Run** (`arcade/dino/`) — endless runner bergaya Chrome Dino;
  lompati rintangan atau merunduk di bawahnya. Nama folder tetap `dino/`.
- **Chess** (`arcade/chess/`) — catur multiplayer LAN real-time dengan 5 tingkat
  AI (Mudah/Sedang/Sulit/Ahli/Extreme-Berbahaya), mode Lawan Teman, Lawan
  Komputer, dan LAN. Papan mendukung drag-and-drop, klik-pindah, dan navigasi
  keyboard. Dokumentasi model: [Model MEeL-Chess](chess-ai.md).
  Benchmark kekuatan AI: [Benchmark Elo AI](benchmark.md).
- **Snake** (`arcade/snake/`) — snake klasik di grid.
- **2048** (`arcade/2048/`) — puzzle menggabungkan tile bernomor hingga 2048.
- **Tetris** (`arcade/tetris/`) — tetromino klasik dengan rotasi dan drop.
- **Breakout** (`arcade/breakout/`) — bola pantul untuk menghancurkan bata.
- **Simon Says** (`arcade/simon-says/`) — game memori urutan warna; tombol 1–4
  mewakili empat pad.
- **Ludo** (`arcade/ludo/`) — board game dadu untuk 2–4 pemain atau melawan bot.
- **MEeL!Mania** (`arcade/rhythm/`) — rhythm game 4 lane ala osu!mania dengan
  note tekan dan hold, lagu bawaan, serta lagu unggahan pengguna.
- **Tangkap Pukul** (`arcade/tangkap-pukul/`) — whack-a-mole 9 lubang dengan
  tikus biasa/emas/bom; tombol 1–9 memetakan ke lubang.

## Hub Arcade

Halaman `/arcade` (alias `/arcade/beranda`) menyediakan:

- pencarian judul/developer, filter kategori, dan pengurutan (tahun terbaru,
  tahun terlama, nama A–Z, rating tertinggi);
- filter "Hanya Favorit" — status favorit disimpan di `localStorage` browser
  dengan key `arcade_games`;
- modal detail berisi kategori, tahun, kontrol, jumlah pemain, rating, dan
  deskripsi tiap game.

Kontrol di atas diringkas dari metadata `$games` di `arcade/index.php`; lihat
[Pengembangan](development.md#menambah-game-baru) untuk menambah entri game.
