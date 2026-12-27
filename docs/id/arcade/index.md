# 🕹️ MEeL Arcade

> **Prinsip:** MEeL-HUB harus tetap berfungsi 100% tanpa Arcade — tanpa
> satu pun error, broken link, atau jejak yang tersisa. Arcade adalah
> *ekstensi*, bukan dependensi core.

Arcade adalah kumpulan **10 mini-game** (Miku & Teto Run, Chess, Snake, 2048,
Tetris, Breakout, Simon Says, Ludo, MEeL!Mania, Tangkap Pukul). Folder `arcade/`
tidak wajib ada — bisa diinstal kapan saja atau dihapus sepenuhnya tanpa
memengaruhi HUB.

## Daftar Halaman

- [🎮 Game & Kontrol](games.md)
- [⚙️ Konfigurasi](configuration.md)
- [👨‍💻 Pengembangan](development.md)
- [🗄️ Migrasi Database](migration.md)
- [🧪 Testing](testing.md)
- [♟️ Model MEeL-Chess](chess-ai.md)
- [📊 Benchmark Elo AI](benchmark.md)
- [🔌 API Rhythm](api.md)

## Ringkasan

Ekstensi arcade mengelola **skema database sendiri** (`arcade/schema.sql` +
`arcade/migrate.php`) — tabel `rooms`, `moves`, `arcade_song`, dan `arcade_score`
bukan bagian dari skema inti HUB. Migrasinya punya runner sendiri, terpisah dari
`database/migrate.php`:

```bash
php arcade/migrate.php
```

## Ekstensi, Bukan Dependensi Core

### Perbedaan dengan Sebelumnya

| Aspek | Sebelumnya (built-in) | Sekarang (ekstensi) |
|---|---|---|
| Folder `arcade/` | Bagian dari repo HUB | Ekstensi terpisah, bisa absen |
| DB `rooms`, `moves` | Di `database/schema.sql` | Di `arcade/schema.sql` |
| DB `arcade_song`, `arcade_score` | Di `arcade/rhythm/migration.sql` | Di `arcade/schema.sql` |
| Migrasi | `php database/migrate.php` (core) | `php arcade/migrate.php` (terpisah) |
| install.sh | Hanya migrasi core | Hanya core — arcade diinstal manual |

## Versi & Kompatibilitas Core

Arcade dan core HUB dirilis **terpisah**, dengan track versi masing-masing.
Manifest ekstensi ada di `arcade/module.php`:

```php
return [
    'name' => 'MEeL Arcade',
    'slug' => 'arcade',
    'version' => '1.2.2',
    'core' => '2.7.0',
    'home_route' => 'arcade/beranda',
    'docs' => 'docs/{locale}/arcade/index.md',
    'tests' => 'tests/arcade',
    'migration' => 'arcade/migrate.php',
    'schema' => 'arcade/schema.sql',
];
```

| Hal | Keterangan |
|---|---|
| Versi arcade | `version` di `arcade/module.php` (saat ini `1.2.2`), sejalan dengan tag rilis `arcade-vX.Y.Z` |
| Kompatibilitas core | `core` di `arcade/module.php` (saat ini `2.7.0`) = versi core minimum; catatan per rilis juga ada di [CHANGELOG-arcade.md](../../../CHANGELOG-arcade.md) |
| Tag rilis | `core-vX.Y.Z` untuk HUB, `arcade-vX.Y.Z` untuk Arcade |
| Paket | Tag `arcade-v*` hanya membangun paket addon Arcade (`MEeL-Arcade-vX.Y.Z.zip`) |
| Pemasangan | Paket Arcade disalin ke root instalasi Core, lalu migrasi dijalankan |
| Versi skema DB | Dilacak di tabel `arcade_db_version` (lihat [Migrasi Database](migration.md)) |

Karena rilisnya terpisah, memperbarui core tidak otomatis memperbarui Arcade,
dan sebaliknya. Periksa `core` di manifest dan entri changelog Arcade sebelum
memasang paket Arcade baru. Checklist upgrade serta disable/enable ada di
`arcade/README.md`.

## Instalasi

### Memasang Arcade

1. Salin folder `arcade/` ke root proyek HUB.
2. Jalankan migrasi arcade:
   ```bash
   php arcade/migrate.php
   ```
3. Login sebagai admin, lalu aktifkan modul dari **☰ Modules** (lihat di bawah).

`install.sh` hanya menangani instalasi core; arcade dipasang terpisah seperti di
atas.

### Menghapus Arcade Sepenuhnya

```bash
rm -rf arcade/
```

Tidak ada langkah lain yang diperlukan:

- Router memindahkan seluruh rute arcade ke peta rute opsional — yang
  hilang secara fisik otomatis dilayani redirect 302 ke HUB.
- Semua link/menu/sitemap bergantung pada `Modules::enabled()` → otomatis
  tidak dirender.
- `GarbageCollector::cleanChessRooms()` menjadi no-op.

Data di tabel arcade **tidak** ikut terhapus (lihat [FAQ](#faq)).

## Mengaktifkan & Menonaktifkan

### Panel Admin (disarankan)

1. Login sebagai admin → menu **☰ Modules** (atau buka `/admin/modules`).
2. Kartu **MEeL Arcade** → geser toggle.
3. Selesai. Efeknya langsung untuk semua user — tanpa restart, tanpa deploy.

Perubahan disimpan di `site_settings` (key `modules_arcade`) dan tercatat di
activity log (`toggle_module_arcade_1` / `toggle_module_arcade_0`).

### Flag File `.disabled`

Untuk tingkat deploy/CLI:

```bash
# nonaktifkan
touch arcade/.disabled

# aktifkan kembali
rm arcade/.disabled
```

Flag ini diabaikan otomatis di lingkungan `development` agar developer lokal
tidak terkunci. Detail lapisan keputusan ada di [Konfigurasi](configuration.md#flag-modul).

## Perilaku Saat Tidak Terpasang

| Permukaan | Perilaku |
|---|---|
| `/arcade/*` (halaman: beranda, chess, rhythm, editor, manage, edit) | **302 → HUB** (`/`) — redirect 302, bukan 301, agar arcade bisa diaktifkan lagi kapan saja |
| `/arcade/rhythm/api/*` + semua endpoint `arcade/chess/controller/*.php` | **JSON 404** `{"error": "Module not available"}` |
| File fisik di bawah `arcade/` (game statis html/js/css, lagu rhythm) | Di-gate oleh `arcade/.htaccess` saat flag `.disabled` terpasang atau folder tidak ada |
| Logo MEeL di home HUB | Dirender sebagai gambar biasa (bukan link arcade) |
| Menu admin "Chess Room" | Tidak dirender |
| `sitemap.xml` | URL `/arcade/beranda` + 9 halaman game dikecualikan |
| Garbage Collector | `cleanChessRooms()` return 0 tanpa query |
| PHPUnit | Suite chess & GC chess otomatis **skipped** |
| Database | **Tidak ada perubahan** — tidak ada tabel arcade di skema core |

## FAQ

**Apakah menghapus arcade menghapus data?**
Tidak. Data arcade tersimpan di tabel DB ekstensi (`rooms`, `moves`,
`arcade_song`, `arcade_score`). Menghapus folder `arcade/` hanya menghapus
kode PHP/JS — data tetap aman di DB.

**Bagaimana cara memasang arcade setelah HUB berjalan?**
1. Salin folder `arcade/` ke root proyek
2. Jalankan `php arcade/migrate.php`
3. Aktifkan dari Admin → Modules (toggle)

**Kenapa redirect-nya 302, bukan 301?**
301 di-cache browser secara permanen; 302 memungkinkan arcade diaktifkan ulang tanpa masalah cache.

**Apa yang terjadi kalau DB mati?**
Gate tetap bekerja dari deteksi fisik + flag. Toggle DB gagal dibaca → modul dianggap aktif (fail-open hanya pada lapis toggle; tidak pernah memblokir HUB).
