# 🗄️ Migrasi Database Arcade

## Mengapa Migrasi Terpisah

Dulu arcade adalah modul bawaan HUB: tabel `rooms` dan `moves` ada di
`database/schema.sql`, dan kolom chess room ditambahkan lewat migrasi core v12.
Sekarang seluruh tabel arcade dikelola ekstensi, sehingga migrasi core v12
menjadi no-op dan tidak ada tabel arcade di `database/schema.sql` maupun
`database/migrate.php`.

Dua file bekerja bersama:

| File | Peran |
|---|---|
| `arcade/schema.sql` | Skema lengkap (referensi & pembuatan DB test) |
| `arcade/migrate.php` | Runner migrasi bertahap untuk instalasi yang sudah berjalan |

`arcade/schema.sql` dipakai oleh helper test (`tests/DbTestHelper.php`,
`HttpEndpointStubTrait`) untuk membangun database uji, dan diminta oleh
`scripts/ci/build-package.sh` saat memaketkan addon. `arcade/module.php`
mendeklarasikan keduanya (`schema`, `migration`).

## Tabel Arcade

| Tabel | Asal | Keterangan |
|---|---|---|
| `rooms` | `arcade/schema.sql` | Room catur multiplayer |
| `moves` | `arcade/schema.sql` | Langkah catur |
| `arcade_song` | `arcade/schema.sql` | Lagu rhythm (built-in + custom) |
| `arcade_score` | `arcade/schema.sql` | Skor rhythm |

Foreign key `arcade_song.user_id` dan `arcade_score.user_id` menunjuk ke
`users.id`; `arcade_score.song_id` menunjuk ke `arcade_song.id` (keduanya
`ON DELETE CASCADE`).

## `arcade_db_version`

Setara `db_version` di core, tabel ini melacak migrasi yang sudah diterapkan:

```sql
CREATE TABLE arcade_db_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version INT NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

Runner membaca `MAX(version)`, lalu menjalankan setiap entri `$migrations`
dengan nomor lebih besar. Saat ini hanya **v1** yang membuat keempat tabel.

## Menjalankan Migrasi

```bash
# Dari root proyek (XAMPP/LAMPP: /opt/lampp/bin/php)
php arcade/migrate.php
```

Perilaku runner:

- **CLI saja** — akses lewat web ditolak `403`.
- Terhubung memakai `auth/config.php` (`$conn`); gagal koneksi → keluar dengan
  kode 1.
- Membuat `arcade_db_version` bila belum ada, membaca versi saat ini, lalu
  menjalankan migrasi yang tertunda secara berurutan.
- Langkah memakai `CREATE TABLE IF NOT EXISTS` dan toleran terhadap error
  "already exists"/"Duplicate key name", sehingga aman dijalankan berulang.
- Versi **hanya dicatat setelah semua langkah sukses**. Bila satu langkah
  gagal, runner keluar dengan kode 1 tanpa mencatat versi, dan langkah yang
  gagal dicoba lagi pada eksekusi berikutnya.
- Database yang sudah terbaru hanya menampilkan pesan up-to-date.

## Menambah Migrasi Baru

1. Tambahkan entri baru di array `$migrations` pada `arcade/migrate.php`
   (nomor berikutnya, `description`, dan daftar langkah SQL/closure).
2. Perbarui `arcade/schema.sql` agar skema referensi tetap sama dengan hasil
   migrasi.
3. Jalankan `php arcade/migrate.php` dan pastikan versi baru tercatat di
   `arcade_db_version`.
4. Jalankan test arcade yang menyentuh skema (lihat [Testing](testing.md)).

## Upgrade Mandiri

Checklist lengkap (backup, ganti file, migrasi, verifikasi) ada di
`arcade/README.md`.

- Memperbarui core **tidak** menyentuh database arcade.
- Memperbarui paket Arcade: salin file baru, lalu jalankan
  `php arcade/migrate.php`.
- Data di `rooms`, `moves`, `arcade_song`, dan `arcade_score` dipertahankan;
  migrasi hanya menambah/mengubah struktur.
- Menghapus folder `arcade/` tidak menghapus tabel maupun data.
