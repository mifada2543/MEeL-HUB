# 👨‍💻 Pengembangan Arcade

Arcade adalah ekstensi PHP/JS prosedural tanpa build step runtime. Ikuti pola
yang sudah ada di core: tidak ada framework, tidak ada bundler, dan penjelasan
arsitektur hidup di dokumentasi (bukan komentar kode).

## Struktur Folder

```text
arcade/
├── index.php                 # Hub: daftar game, filter, favorit, modal detail
├── _gate.php                 # Guard: 302 halaman / JSON 404 API saat modul nonaktif
├── migrate.php               # Runner migrasi database arcade
├── schema.sql                # Referensi skema lengkap tabel arcade
├── module.php                # Manifest ekstensi: versi, core minimum, path
├── README.md                 # Kompatibilitas, langkah upgrade, disable/enable
├── assets/
│   ├── css/arcade-theme.css   # Tema bersama
│   ├── js/arcade-i18n.js      # Kamus i18n halaman statis
│   └── img/                  # Thumbnail & banner game
├── lang/
│   ├── id/arcade.php         # String bahasa Indonesia
│   └── en/arcade.php         # String bahasa Inggris
├── 2048/ breakout/ dino/ ludo/ simon-says/ snake/ tangkap-pukul/ tetris/
│   └── index.html + assets/  # 8 game statis (dino = Miku & Teto Run)
├── chess/
│   ├── index.php
│   ├── controller/           # Endpoint PHP + chess_helpers.php
│   └── assets/
└── rhythm/
    ├── index.php             # Lobby MEeL!Mania
    ├── game.php              # Layar bermain
    ├── manage/               # index.php (daftar lagu), edit.php (editor beatmap)
    ├── api/                  # config, songs, beatmap, upload, delete
    ├── songs/                # Lagu bawaan + _index.json
    ├── uploads/              # audio, cover, beatmap unggahan
    └── assets/
```

Sepuluh game terdiri dari 8 game statis (HTML/JS/CSS murni) ditambah Chess dan
MEeL!Mania yang memakai PHP + database. Subfolder yang berupa halaman atau API
memiliki `_gate.php` sendiri yang meng-include `arcade/_gate.php`.

## Titik Integrasi dengan Core

| File | Peran |
|---|---|
| `modules/core/Modules.php` | Gate terpusat: `exists()`, `enabled()`, `guardRedirect()`, `guardJson()`, `guardJson404()` |
| `modules/core/Router.php` | `OPTIONAL_ROUTES` (dipisah dari `ROUTES` inti) + penjaga rute opsional (`guardOptionalRoute()`), yang mengalihkan modul halaman yang nonaktif dan menjawab JSON 404 untuk modul API yang nonaktif |
| `arcade/.htaccess` | Gate statis untuk file fisik saat flag `.disabled` terpasang |
| `arcade/_gate.php` | Guard PHP — modul opsional, page path → 302, API path → JSON 404 |
| `arcade/chess/controller/chess_helpers.php` | Guard JSON 404 untuk semua endpoint chess (di-skip saat CLI/PHPUnit) |
| `index.php` | Logo HUB kondisional |
| `admin/header-admin.php` | Menu "Chess Room" kondisional + menu "Modules" |
| `admin/modules.php` + `controllers/admin/admin_actions.php` | Halaman & handler toggle admin |
| `modules/core/GarbageCollector.php` | `cleanChessRooms()` no-op saat nonaktif |
| `sitemap.php` | Entri arcade kondisional |
| `tests/integration/Chess*Test.php`, `GarbageCollectorChessRoomsIntegrationTest.php` | Guard skip |

Rute halaman/API arcade didaftarkan di `Modules::OPTIONAL_ROUTES`
(`modules/core/Router.php`), bukan di `ROUTES` inti.

## Menambah Game Baru

1. Buat folder `arcade/<slug>/` berisi `index.html` (game statis) atau
   `index.php` (butuh server). Simpan aset di `<slug>/assets/`.
2. Daftarkan entri di `$games` pada `arcade/index.php`: `id`, `title`,
   `developer`, `year`, `category`, `controls`, `maxPlayers`, `rating`,
   `description`, `image`, dan `play_url`.
3. Tambahkan kunci deskripsi `arcade.hub.game_<N>` di
   `arcade/lang/id/arcade.php` **dan** `arcade/lang/en/arcade.php`.
4. Tambahkan slug game ke `$arcade_games` di `sitemap.php` agar halaman ikut
   sitemap saat arcade aktif (file sumber dihitung sebagai `index.html`, atau
   `index.php` untuk chess).
5. Untuk game statis, tambahkan string UI ke kamus
   `arcade/assets/js/arcade-i18n.js` (lihat [i18n](#i18n)).
6. Tambahkan test di `tests/arcade/` dan dokumentasi berpasangan di
   `docs/id/arcade/` + `docs/en/arcade/`.

## i18n

Arcade memakai dua mekanisme terjemahan.

### Halaman PHP: `arcade/lang`

Halaman PHP memanggil `meel_t('arcade...')`. Katalog `arcade` dimuat oleh
`meel_lang_catalog()` (`modules/core/helpers/i18n.php`):

1. `lang/<locale>/arcade.php` di core bila ada;
2. jika tidak ada, fallback ke `*/lang/<locale>/arcade.php` milik modul →
   `arcade/lang/<locale>/arcade.php`.

Kunci disusun berdomain, misalnya `arcade.hub.*` untuk hub dan
`arcade.rhythm.api.*` untuk pesan error API Rhythm. Locale server dibaca dari
cookie `meel_lang` (`meel_locale()`, default `id`, didukung `id` dan `en`).

### Halaman Statis: `arcade-i18n.js`

Game statis adalah HTML murni tanpa PHP, jadi terjemahan dilakukan di browser
oleh `arcade/assets/js/arcade-i18n.js`:

- Kamus `DICT.en` memakai **teks sumber bahasa Indonesia sebagai kunci** dan
  terjemahan Inggris sebagai nilai.
- Bahasa dibaca dari `localStorage` key `meel_lang` (sumber yang sama dengan
  aplikasi utama).
- `MutationObserver` menerjemahkan node teks dan atribut yang ditambahkan
  setelah load, jadi elemen dinamis ikut diterjemahkan.
- String tanpa entri kamus tetap tampil dalam bahasa Indonesia (fallback aman).

### Menambah String

- PHP: tambahkan kunci yang sama di `arcade/lang/id/arcade.php` dan
  `arcade/lang/en/arcade.php`.
- Statis: tulis teks Indonesia di HTML, lalu tambahkan pasangan
  `"teks Indonesia": "English text"` di `DICT.en`.

## Menambah Modul Opsional Baru

Tambahkan entri baru di `Modules::OPTIONAL` (marker, flag_file, setting,
home_route), pindahkan rutenya ke `OPTIONAL_ROUTES` bila lewat router, lalu
tambahkan kartu modulnya di `admin/modules.php`.
