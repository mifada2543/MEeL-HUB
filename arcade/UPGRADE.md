# Upgrade MEeL Arcade

Arcade adalah ekstensi terpisah dari MEeL-HUB core. Versi aplikasi Arcade ada di
`arcade/module.php`; versi skema database ada di tabel `arcade_db_version`.

## Kompatibilitas

- Arcade **1.2.0** disarankan berjalan dengan core **2.7.0**.
- Core dan Arcade boleh di-upgrade sendiri-sendiri selama rentang kompatibilitas
  di atas terpenuhi.
- Perubahan core dicatat di `CHANGELOG-core.md`; perubahan Arcade di
  `CHANGELOG-arcade.md` dengan tag `arcade-vX.Y.Z`.

## Langkah upgrade Arcade

1. Backup database dan folder `arcade/` (termasuk aset dan data lagu rhythm).
2. Ganti file Arcade dengan versi baru.
3. Jalankan migrasi database Arcade:
   ```bash
   php arcade/migrate.php
   ```
4. Pastikan versi skema terbaru:
   ```sql
   SELECT MAX(version) FROM arcade_db_version;
   ```
5. Cek `arcade/module.php` untuk versi aplikasi dan minimum core.
6. Buka `/arcade/` dan uji satu game dari tiap jenis (PHP, rhythm, chess,
   game statis).

## Disable / enable

- Flag fisik: `arcade/.disabled`
- Setting: `modules_arcade`
- Gate: `arcade/_gate.php`

Bila Arcade dimatikan, core tetap berjalan dan test Arcade di-skip.
