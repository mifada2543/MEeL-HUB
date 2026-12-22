# ⚙️ Konfigurasi Arcade

Arcade tidak punya file konfigurasi sendiri. Pengaturannya tersebar di tiga
tempat: metadata modul opsional (`modules/core/Modules.php`), `site_settings`
di database, dan konstanta di kode arcade (batas unggah, direktori, tema).

## Flag Modul

`Modules::enabled('arcade')` bernilai **true** hanya jika ketiganya lolos.
Semua kegagalan bersifat *fail-closed* (gagal membaca → dianggap nonaktif):

| Lapis | Cek | Kontrol |
|---|---|---|
| 1. **Fisik** | `arcade/index.php` ada di disk | Folder absen = ekstensi tidak terpasang |
| 2. **Flag** | File `arcade/.disabled` ada (diabaikan saat `MEEL_ENV=development`) | Kill-switch tingkat deploy |
| 3. **Toggle** | `site_settings.modules_arcade` ≠ `'0'` | Admin panel (runtime, persisten) |

Koneksi DB untuk lapis toggle *reuse* koneksi global `$conn` bila sudah ada,
atau membuat koneksi sendiri dari `auth/settings.php` — dan **tidak pernah
melempar exception**: tanpa DB/tabel, modul dianggap aktif (lapis 1 & 2 sudah
cukup).

Metadata modul didefinisikan di `Modules::OPTIONAL`:

| Kunci | Nilai arcade |
|---|---|
| `marker` | `arcade/index.php` |
| `flag_file` | `arcade/.disabled` |
| `setting` | `modules_arcade` |
| `home_route` | `arcade/beranda` |

### Toggle Admin

Perubahan dari panel admin disimpan di `site_settings` (key `modules_arcade`)
dan tercatat di activity log (`toggle_module_arcade_1` /
`toggle_module_arcade_0`). Efeknya langsung untuk semua user tanpa restart.

### Flag File `.disabled`

```bash
touch arcade/.disabled   # nonaktifkan
rm arcade/.disabled      # aktifkan kembali
```

Flag ini diabaikan di lingkungan `development`, sehingga developer lokal tidak
terkunci saat menguji.

## Database

- Koneksi memakai `$conn` (mysqli) dari `auth/config.php` — database yang sama
  dengan core, tetapi **skema arcade terpisah**: `rooms`, `moves`,
  `arcade_song`, `arcade_score`, dan tabel versi `arcade_db_version`.
- Tidak ada tabel arcade di `database/schema.sql` maupun `database/migrate.php`.
- Tabel `arcade_song` dan `arcade_score` punya foreign key ke `users` (`id`),
  jadi arcade membutuhkan database core yang sudah dimigrasi.
- Migrasi dijalankan manual: `php arcade/migrate.php` (detail di
  [Migrasi Database](migration.md)).

## Penyimpanan (Storage)

| Lokasi | Isi |
|---|---|
| `arcade/rhythm/uploads/audio/` | File audio lagu unggahan |
| `arcade/rhythm/uploads/cover/` | Cover lagu unggahan |
| `arcade/rhythm/uploads/beatmap/` | Beatmap JSON unggahan (`beatmap_<song_id>.json`) |
| `arcade/rhythm/songs/<id>/` | Lagu bawaan: `beatmap.json`, cover, audio |
| `arcade/rhythm/songs/_index.json` | Metadata lagu bawaan |

Folder `uploads/` dan `songs/` dilindungi `.htaccess` (mesin PHP dimatikan,
MIME dibatasi, `Options -Indexes`). Batas unggahan berasal dari
`arcade/rhythm/api/config.php` dan divalidasi di `upload.php`:

| Item | Batas |
|---|---|
| Ukuran audio | 20 MB |
| Durasi audio | 300 detik |
| Format audio | mp3, ogg, opus, flac, wav (MIME dicek via `finfo`) |
| Ukuran cover | 5 MB |
| Format cover | jpeg, png, gif, webp |
| Jumlah note beatmap | 10–5000 |
| Panjang judul | 120 karakter |
| BPM | 60–300 |
| Difficulty | 1–5 |
| Unggahan per jam | 10 lagu per user (admin dikecualikan) |

FLAC ditranscode ke Opus (`.ogg`) lewat `ffmpeg` bila encoder tersedia; cover
jpeg/png/webp dioptimalkan menjadi WebP maksimal 512 px.

## Aset

- `arcade/assets/css/arcade-theme.css` — tema bersama hub dan game.
- `arcade/assets/js/arcade-i18n.js` — kamus terjemahan halaman statis.
- `arcade/assets/img/` — gambar bersama (thumbnail game, banner).
- `<game>/assets/` — aset milik game masing-masing (CSS/JS/gambar).
- Tailwind arcade dibangun terpisah dari core: `tailwind.arcade.config.js`
  menghasilkan `arcade/assets/css/tailwind-arcade.min.css` lewat
  `npm run css:build:arcade`. Tidak ada bundler saat runtime.

## Tema

Tema arcade memakai CSS custom property yang didefinisikan di
`arcade/assets/css/arcade-theme.css`:

- Identitas gelap khas MEeL untuk hub dan game statis (`--bg-deep`,
  `--bg-surface`, `--text-primary`, `--border`, dan seterusnya).
- Halaman catur memakai vars `--chess-*` (papan, permukaan, border, bayangan)
  dengan skema terang agar bidak terbaca jelas.
- Setiap game boleh menambah CSS sendiri di `<game>/assets/css/`; jangan
  menduplikasi variabel yang sudah ada di tema bersama.
