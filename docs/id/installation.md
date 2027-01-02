# 🚀 Panduan Instalasi MEeL

Langkah-langkah setup MEeL di server lokal Anda.

---

## Daftar Isi

- [⚡ Instalasi Otomatis (install.sh)](#-instalasi-otomatis-installsh)
- [Backup dan Restore Database](#backup-dan-restore-database)
- [Persyaratan Sistem](#persyaratan-sistem)
- [Jalur Minimum vs Opsional](#jalur-minimum-vs-opsional)
- [Instalasi Langkah demi Langkah](#instalasi-langkah-demi-langkah)
- [Verifikasi Instalasi](#verifikasi-instalasi)
- [Troubleshooting Instalasi](#troubleshooting-instalasi)

---

## ⚡ Instalasi Otomatis (install.sh)

Installer otomatis yang menjalankan sebagian besar langkah panduan ini dalam satu perintah (diuji di Ubuntu/Debian):

```bash
./install.sh                 # mode interaktif (tanya konfigurasi)
./install.sh --yes           # non-interaktif, pakai semua default
./install.sh --hdd=/path     # set MEEL_HDD_BASE langsung
./install.sh --skip-apt      # lewati instalasi paket sistem (sudah ada)
./install.sh --skip-ytdlp    # lewati unduhan yt-dlp (pasang manual)
./install.sh --with-ai=auto  # opsional: Vulkan bila lolos validasi, selain itu CPU
./install.sh --with-ai=cpu   # paksa CPU tanpa mengunduh komponen Vulkan
./install.sh --with-ai=vulkan # paksa Vulkan; gagal bila GPU tidak tersedia
./install.sh --xsendfile     # aktifkan MEEL_USE_XSENDFILE (wajib mod_xsendfile Apache)
```

Add-on AI hanya tersedia untuk Linux `x86_64`. Mode `auto` memeriksa loader Vulkan,
ICD, dan render node sebelum mengunduh, lalu memvalidasi paket dengan
`llama-server --list-devices`. GPU software seperti lavapipe tidak dihitung.
Bila validasi Vulkan gagal, `auto` memasang CPU dan mencatat alasannya; mode
`vulkan` eksplisit tidak berpindah diam-diam. Backend dan perangkat yang lolos
disimpan ke `auth/settings.php` (`MEEL_AI_MODE`, `MEEL_AI_DEVICE`). Tanpa
`--with-ai`, add-on dan pengaturan AI yang sudah ada tidak diubah.

Installer berjalan mandiri dalam tiga fase sebelum langkah database:

- **Phase 0 — Preflight:** mendeteksi OS, PHP, Apache/XAMPP, MariaDB, service
  manager (systemd/sysv/openrc/XAMPP), dan mode database (lokal/remote).
- **Phase 1 — Validasi dependency:** memastikan PHP 8.2+, ekstensi wajib, Apache,
  klien MariaDB, dan service manager tersedia. `--skip-apt` hanya melewati
  instalasi paket, bukan validasi; `--dry-run` tidak mengubah apa pun.
- **Phase 2 — Service bootstrap:** menyalakan Apache (dan MariaDB lokal bila DB
  tidak remote), menunggu DB siap, memverifikasi koneksi + probe HTTP, lalu
  mengaktifkan service saat boot bila didukung. Kegagalan menghentikan
  installer sebelum setup database.

### Dua mode instalasi

| Mode | Perintah | Untuk siapa |
|---|---|---|
| **Quick** (default) | `./install.sh` | Pengguna baru. Semua yang bisa dideteksi diisi otomatis |
| **Advanced** | `./install.sh --advanced` | Pengguna yang ingin menentukan DB, storage, vhost, dan modul |

Quick memakai default aman untuk pertanyaan rutin dan hanya berhenti untuk pertanyaan yang benar-benar perlu (persetujuan rencana dan akun admin). Advanced membuka opsi teknis yang sudah tersedia sebagai flag; bila `--db-host`, `--db-name`, `--db-user`, dan `--db-pass` belum diberikan, installer menanyakan kredensial database sebelum plan disusun. `--yes` tetap non-interaktif dan membutuhkan `--admin-user` serta `--admin-pass` untuk pembuatan akun admin.

### Plan sebelum perubahan

Setelah pemeriksaan lingkungan, installer menampilkan **Installation Plan**: daftar nyata perubahan yang akan dilakukan (paket, database, storage, konfigurasi, verifikasi). Plan bisa dilihat ulang dengan `[D]`, dilanjutkan `[Y]`, atau dibatalkan `[N]`. Tidak ada perubahan sistem sebelum plan disetujui. Aksi berisiko (mis. menimpa VirtualHost yang sudah ada atau `auth/settings.php` yang berbeda dari template) meminta konfirmasi terpisah dengan mengetik `yes`; mode non-interaktif memerlukan `MEEL_NONINTERACTIVE_RISK_OK=true`.

### Log, ringkasan, dan resume

- Log dan laporan disimpan di `logs/installation/` (`install-*.log`, `environment-report.txt`, `installation-plan.txt`), permission `750`/`640`, tidak dapat diakses web.
- Setiap tahap diakhiri dengan status `DONE`/`FAILED` dan durasi.
- Jika gagal, installer menampilkan tahap yang gagal dan alasannya. Lanjutkan dengan `./install.sh --resume`.
- Layar akhir menampilkan status, runtime, database, storage, URL akses nyata, dan lokasi log. Status `SUCCESS` hanya muncul bila verifikasi deployment lolos.

### Coba MEeL untuk pertama kali

1. Siapkan Linux dengan PHP 8.2+ dan MariaDB/MySQL (atau XAMPP).
2. Clone repo lalu jalankan `./install.sh`.
3. Baca ringkasan **Environment Inspection** dan **Installation Plan**, lalu tekan `Y`.
4. Isi akun admin saat diminta. Password tidak ditampilkan dan tidak dicatat.
5. Tunggu hingga layar **MEeL INSTALLATION COMPLETE** muncul, lalu buka URL yang tertera.
6. Bila gagal, baca tahap dan alasannya, perbaiki, lalu jalankan `./install.sh --resume`.

Urutan langkah yang dijalankan (idempotent untuk sebagian besar langkah):

1. **Cek dependency** — PHP 8.2+ dengan ekstensi `mysqli`, `pdo_mysql`,
   `fileinfo`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `curl`, plus
   MariaDB/MySQL; diinstall via apt bila perlu (`--skip-apt` untuk melewati).
2. **Setup database** — schema tidak punya CREATE DATABASE/USE; installer buat DB jika belum ada dan import schema.sql dengan nama DB eksplisit. Schema asli tidak diubah. Jika schema mengandung USE/CREATE DATABASE, installer peringatkan. Jika DB sudah ada berisi tabel, import dilewati (reimport hanya atas konfirmasi eksplisit; mode `--yes` memaksa reimport).
3. **Buat akun admin** — Anda **wajib** membuat username dan password sendiri
   (tidak ada kredensial default). Script akan meminta input dan menyimpannya
   ke database dengan bcrypt hash.
4. **Konfigurasi aplikasi** — buat `auth/settings.php` & `auth/config.php`
   dari template, patch kredensial DB + `MEEL_HDD_BASE`, dan (opsional)
   aktifkan `MEEL_USE_XSENDFILE` via `--xsendfile`.
5. **Direktori storage** — buat struktur lengkap di `MEEL_HDD_BASE`
   (termasuk `music/upload/{file,thumbnail}` dan
   `books/upload/{manga,pdf,thumbnail}`), biarkan
   `{video,music,books}/upload` serta `data_drive/public` sebagai folder nyata
   (tanpa symlink), dan **salin `.htaccess` hardening ke target**. Pratinjau
   Drive publik dilayani `drive/public.php` lewat rewrite `.htaccess`.
6. **Apache** — aktifkan `mod_rewrite` (best-effort).
7. **Migration** — `php database/migrate.php`.
8. **Verifikasi akhir** — `php tools/check_deploy.php`; **exit code `1` jika
   ada FAIL** dan banner akhir dibedakan antara "deployment sehat" vs "server
   belum siap dipakai".

> 💡 Langkah 8 memvalidasi `MEEL_HDD_BASE` asli di `auth/settings.php` (tanpa override `--hdd`) — konfigurasi yang diuji adalah konfigurasi yang digunakan aplikasi.

---

## Backup dan Restore Database

`scripts/backup.sh` mencadangkan **database saja** (media berada di drive terpisah) memakai kredensial dari `auth/settings.php`. Tanpa `--to`, tujuan default adalah `$MEEL_HDD_BASE/backup`; skrip menolak berjalan bila drive `MEEL_HDD_BASE` tidak ada di tabel mount atau penanda `$MEEL_HDD_BASE/.meel_mount` tidak ditemukan, sehingga dump tidak mendarat diam-diam di disk sistem saat drive media belum terpasang.

```bash
./scripts/backup.sh --help
./scripts/backup.sh                                  # backup + restore uji
./scripts/backup.sh --to /mnt/backup --keep 14
./scripts/backup.sh --list --to /mnt/backup
./scripts/backup.sh --verify-only --to /mnt/backup
./scripts/backup.sh --no-verify --to /mnt/backup
```

- File backup bernama `MEeL-YYYY-MM-DD_HHMMSS.sql` dengan permission `0600`; `--keep HARI` menghapus backup yang lebih tua dari N hari (`0` menonaktifkan rotasi).
- Dump memakai `--single-transaction --quick --routines --triggers --events`; password dikirim lewat `MYSQL_PWD`, bukan argumen `-p`. Variabel `MEEL_DB_HOST`, `MEEL_DB_USER`, `MEEL_DB_PASS`, dan `MEEL_DB_NAME` menimpa nilai `auth/settings.php`; `MEEL_PHP`, `MEEL_MYSQL_BIN`, dan `MEEL_MYSQLDUMP_BIN` dapat menimpa biner default.
- Tanpa `--no-verify`, skrip membuat database sementara unik `meel_backup_verify_*`, me-restore dump ke sana, memastikan minimal 20 tabel, lalu menghapus database tersebut — termasuk saat restore gagal (cleanup trap). Verifikasi membutuhkan hak `CREATE`/`DROP DATABASE`; akun aplikasi yang tidak memilikinya dapat memakai `--no-verify` atau verifikasi dijalankan dengan kredensial admin.
- Restore manual: buat database kosong lalu jalankan `mysql -h HOST -u USER -p NAMA_DB < MEeL-YYYY-MM-DD_HHMMSS.sql`. Skrip tidak pernah me-restore otomatis ke database aplikasi yang sedang dipakai.
- Jika database sudah berisi tabel sebelum instalasi, installer mencadangkan database ke `logs/installation/pre-migrate-*.sql` (permission `0600`) sebelum migrasi; kegagalan backup membatalkan migrasi. Database baru yang dibuat installer tidak memerlukan backup pre-migrasi.
- Sebelum `auth/settings.php` ditimpa, installer menyalin versi lama ke `auth/settings.php.bak` (`0600`). VirtualHost lama juga dicadangkan ke `meel.conf.bak` di direktori vhost sebelum ditimpa.

---

## Persyaratan Sistem

### Minimum Requirements

| Komponen | Versi | Keterangan |
|---|---|---|
| **PHP** | **8.2+** | — |
| **MySQL** | 5.7+ / MariaDB 10.2+ | Encoding `utf8mb4` |
| **Apache** | 2.4+ | Wajib `mod_rewrite` |
| **FFmpeg** | 6.1.1 (ffmpeg-lite bundled) | Untuk HLS & transcoding — sudah termasuk encoder AAC, demuxer HLS, filter pad/crop |
| **FFprobe** | (bundled with ffmpeg-lite) | Untuk probing media |
| **yt-dlp** | Versi terbaru | Untuk download URL |
| **RAM** | 2 GB (4 GB+) | 4 GB+ untuk transcoding |
| **Storage** | 10 GB+ | Tergantung ukuran media |

### Translator mecab (opsional)

```bash
sudo apt install mecab mecab-ipadic-utf8 libmecab-dev
```

### PHP Extensions yang Diperlukan

```bash
# Pada Ubuntu/Debian
sudo apt install php8.2-mysqli php8.2-pdo-mysql php8.2-gd php8.2-fileinfo \
                 php8.2-mbstring php8.2-intl php8.2-zip php8.2-xml php8.2-curl

# FFmpeg tidak perlu diinstall via apt — sudah bundled (tools/ffmpeg-lite)
```

Atau aktifkan di `php.ini`:
```ini
extension=mysqli
extension=pdo_mysql
extension=gd
extension=fileinfo
extension=json
extension=mbstring
extension=intl
extension=zip
extension=curl
```

> ⚠️ **Ekstensi `intl`** diperlukan untuk fitur transliterasi nama file (karakter Jepang/Kana → Romaji).
> ⚠️ **Ekstensi `zip`** diperlukan untuk upload manga (ZIP/CBZ).
> 💡 **Ekstensi `mecab`** opsional — dipakai untuk hasil translate yang lebih baik.

> 💡 `install.sh` menginstal dan memverifikasi semua ekstensi di atas otomatis (termasuk `pdo_mysql` dan `fileinfo`) — lihat [Instalasi Otomatis](#-instalasi-otomatis-installsh).

### OS yang Direkomendasikan

**Linux (Ubuntu Server / Debian)** sangat direkomendasikan. Windows memiliki keterbatasan:
- Manajemen sinyal proses FFmpeg berbeda
- Sistem permission file berbeda
- Case-sensitive path pada file PHP

---

## Jalur Minimum vs Opsional

Ikuti langkah wajib dulu. Langkah lain hanya menambah fitur dan boleh dilewati.

- **Wajib:** 1 Web server · 2 Clone · 3 Database · 4 Konfigurasi · 5 Direktori runtime · 6 Media storage · 7 Apache · 10 Migration · 12 Verifikasi
- **Hanya verifikasi:** 8 FFmpeg (`ffmpeg-lite` sudah bundled)
- **Opsional:** 9 yt-dlp (unduh dari URL) · 9b AI (pencarian semantik) · 11 cookies.txt (unduhan yang butuh login) · mod_xsendfile (akselerasi streaming) · mecab (transliterasi lebih baik)
- **Disarankan untuk production:** 13 Cron MEeLCoin

## Instalasi Langkah demi Langkah

### 1. Install Web Server (XAMPP/LAMPP atau Manual)

**Opsi A — LAMPP (Linux):**
```bash
# Download XAMPP for Linux
wget https://www.apachefriends.org/xampp-files/8.2.12/xampp-linux-x64-8.2.12-0-installer.run
chmod +x xampp-linux-*.run
sudo ./xampp-linux-*.run
```

**Opsi B — Manual (Ubuntu/Debian):**
```bash
sudo apt update
sudo apt install apache2 mysql-server php8.2 php8.2-mysqli php8.2-gd \
                 php8.2-mbstring php8.2-intl php8.2-zip php8.2-fileinfo
```

### 2. Kloning Repositori

```bash
cd /opt/lampp/htdocs  # Untuk XAMPP/LAMPP
# atau
cd /var/www/html      # Untuk Apache manual

git clone https://github.com/mifada2543/MEeL-HUB.git MEeL
cd MEeL
```

### 3. Setup Database

> **📁 File skema database sudah tersedia di [`database/schema.sql`](../../database/schema.sql).**
> Setelah impor, jalankan migrasi untuk menyelesaikan setup.

> ⚠️ `schema.sql` **tidak** memuat `CREATE DATABASE` / `USE`. Nama database wajib disebut di baris perintah — inilah yang mencegah impor mendarat diam-diam di database yang salah. Untuk nama DB selain `MEeL`, sebutkan nama itu langsung di perintah; `install.sh` memakai cara yang sama.

#### Opsi A — Via MySQL CLI (cepat):

```bash
mysql -u root -p MEeL < database/schema.sql
```

#### Opsi B — Via MySQL prompt:

```bash
mysql -u root -p
```
```sql
CREATE DATABASE IF NOT EXISTS `MEeL` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `MEeL`;
SOURCE /path/ke/MEeL/database/schema.sql;
```

#### Opsi C — Via phpMyAdmin / GUI lainnya:

1. Buka phpMyAdmin → **pilih atau buat database target terlebih dahulu**
2. Pergi ke tab **Import**
3. Pilih file `database/schema.sql`
4. Klik **Go**

### 4. Konfigurasi Aplikasi

```bash
PROJECT_ROOT=/opt/lampp/htdocs/MEeL   # ganti ke /var/www/html/MEeL untuk Apache manual
cd "$PROJECT_ROOT/auth"
cp settings.example.php settings.php
cp config.example.php config.php
```

> 💡 `install.sh` menerapkan `chmod 640` + `chgrp` ke grup web pada `auth/settings.php` **hanya bila `$CAN_ELEVATE` terisi** (privilege elevation terdeteksi). Pada instalasi baru tanpa elevation, file tetap default (biasanya 644) — konfigurasi DB **bukan** "never world-readable" secara default. Untuk production, jalankan eksplisit:
> ```bash
> sudo chgrp "$WEB_GROUP" auth/settings.php auth/config.php
> sudo chmod 640 auth/settings.php auth/config.php
> ```

Edit `auth/settings.php`:
```php
$server   = "localhost";
$username = "root";       // User database Anda
$password = "";           // Password database Anda
$db       = "MEeL";       // Nama database
```

> `auth/config.php` adalah entry point yang me-require `auth/settings.php`.

> 💡 Daftar lengkap `define(...)` yang dibaca aplikasi beserta nilai default-nya ada di [Daftar Define & Flag Fitur](configuration.md#daftar-define--flag-fitur).

Setelah `auth/config.php` sudah diisi, jalankan migrasi database:
```bash
php database/migrate.php
```

> 💡 Migrasi akan menambahkan FULLTEXT index, foreign key, dan pengoptimalan lainnya secara otomatis.

### 5. Buat Direktori Runtime

```bash
PROJECT_ROOT=/opt/lampp/htdocs/MEeL   # ganti ke /var/www/html/MEeL untuk Apache manual
cd "$PROJECT_ROOT"
mkdir -p data_drive/public data_drive/private_admins temp profile/upload music/upload/file music/upload/thumbnail books/upload/manga books/upload/pdf books/upload/thumbnail

# Deteksi user web server (Apache: www-data di Debian/Ubuntu, apache di RHEL/CentOS, _www di macOS)
WEB_USER="${WEB_USER:-$(ps aux | grep -E '(apache|httpd)' | grep -v grep | head -1 | awk '{print $1}')}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-$(id -gn "$WEB_USER" 2>/dev/null || echo "$WEB_USER")}"

# Baseline: dirs 750, files 640 (tanpa akses world, file tidak executable)
sudo find data_drive temp profile/upload music/upload books/upload -type d -exec chmod 750 {} \;
sudo find data_drive temp profile/upload music/upload books/upload -type f -exec chmod 640 {} \;

# Direktori writable: 770 (group write) — hanya tempat app menulis saat runtime
sudo chmod 770 data_drive/public data_drive/private_admins temp profile/upload music/upload/file music/upload/thumbnail books/upload/manga books/upload/pdf books/upload/thumbnail

# Ownership: hanya direktori runtime, bukan seluruh repo
sudo chown -R "$WEB_USER:$WEB_GROUP" data_drive temp profile/upload music/upload books/upload
```

> 💡 Override dengan `WEB_USER=apache WEB_GROUP=apache` jika auto-deteksi salah pilih user. **Jangan** `chown` seluruh repo atau `MEEL_HDD_BASE` — hanya direktori runtime yang tercantum di atas.
> ⚠️ `books/upload`, `music/upload`, `video/upload` adalah folder nyata yang ter-track di repo (placeholder `.gitkeep` + `.htaccess` hardening) — **bukan symlink**. Isinya (file upload) di-ignore; file media disimpan di bawah `MEEL_HDD_BASE` dan disajikan lewat endpoint PHP (lihat [6. Media Storage](#6-media-storage-meel_hdd_base--endpoint-php--rewrite-tanpa-symlink)).
> ℹ️ `data_drive/public` dan `data_drive/private_admins` adalah folder nyata yang ter-track di repo (bukan symlink) — keduanya storage bawaan (fallback) modul Drive dan dibuat/dipakai otomatis. Untuk storage Drive di HDD eksternal, set `MEEL_HDD_DRIVE` di `auth/settings.php` (lihat di bawah). **Jangan pernah commit symlink di dalam `data_drive/`** — `.gitignore` memblokirnya.

### 6. Media Storage (MEEL_HDD_BASE) — Endpoint PHP + Rewrite (tanpa symlink)

Semua path media terpusat di `auth/settings.php` — ubah satu baris dan seluruh sistem mengikuti:

```php
// auth/settings.php
// WAJIB DIGANTI sebelum produksi — nilai default hanya placeholder!
define('MEEL_HDD_BASE', '/media/CHANGE_ME/MEeL/media');
```

> Semua path turunan (`MEEL_HDD_VIDEO_UPLOAD`, `MEEL_HDD_MUSIC_UPLOAD`, `MEEL_HDD_BOOKS_UPLOAD`, `MEEL_HDD_DRIVE`, dst.) mengikuti `MEEL_HDD_BASE` otomatis dan didaftar di [Konfigurasi › Media Storage Paths](configuration.md#media-storage-paths-terpusat).

#### Cara file media disajikan (tanpa perlu symlink)

Repositori men-track `books/upload`, `music/upload`, dan `video/upload` sebagai folder nyata (placeholder `.gitkeep` + `.htaccess` hardening) — storage fallback bawaan. **Tidak ada symlink yang di-commit atau diperlukan.** File media disimpan di bawah `MEEL_HDD_BASE` (via konstanta turunan `MEEL_HDD_*_UPLOAD`) dan disajikan lewat **endpoint PHP** yang dipetakan oleh **internal rewrite** di `.htaccess` root:

```apache
<IfModule mod_rewrite.c>
    RewriteRule ^video/upload/(.+)$ video/stream.php?f=$1 [END,QSA,B]
    RewriteRule ^music/upload/(.+)$ music/file.php?f=$1 [END,QSA,B]
    RewriteRule ^books/upload/(.+)$ books/file.php?f=$1 [END,QSA,B]
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^data_drive/public/(.+)$ drive/public.php?f=$1 [END,QSA,B]
</IfModule>
```

> ℹ️ `data_drive/.htaccess` mendefinisikan `RewriteEngine On`, sehingga Apache memakai aturan dari file itu untuk subtree `data_drive/`. Rewrite `public/(.+)` → `../drive/public.php` karena itu juga ada di `data_drive/.htaccess`; aturan yang sama di `.htaccess` root tetap dipertahankan untuk deployment yang tidak memakai `.htaccess` subtree.

URL di browser tetap `.../upload/...` (segmen HLS relatif seperti `.ts` tetap resolve dengan benar), tetapi Apache secara internal meneruskan request ke endpoint, yang me-resolve file asli via `meel_media_base_path()`. Rule-rule ini dibungkus `<IfModule mod_rewrite.c>` dan ditempatkan **sebelum** routing front controller (`router.php`) — pengecualian eksplisit agar request streaming/range langsung mengenai endpoint tanpa lewat router. Flag `END` menghentikan seluruh proses rewrite (bukan hanya ronde saat ini, beda dengan `L`), dan flag `B` meng-escape backreference sehingga nama file yang mengandung spasi atau karakter khusus tetap lolos rewrite tanpa merusak query string:

- `MEEL_HDD_*_UPLOAD` terdefinisi → file dibaca dari path HDD;
- tidak terdefinisi → file dibaca dari folder fallback repo
  `<root>/{module}/upload`.

Endpoint menerapkan proteksi path traversal, whitelist ekstensi, dukungan Range (206 — diperlukan untuk HLS `.ts` dan video besar), serta referer gate untuk HLS video (anti-hotlink). Seluruh module (video, music, books, drive) juga mendukung akselerasi X-Sendfile opsional dengan fallback otomatis — lihat [mod_xsendfile](#-aktifkan-mod_xsendfile-opsional--lanjutan--untuk-akselerasi-streaming). Pemutaran audio memakai `music/stream?id=...` (otorisasi session + referer gate ketat).

`.gitignore` secara eksplisit memblokir commit symlink dengan nama folder ini (sebelumnya pernah ter-commit symlink absolut `/media/<user>/...` yang membocorkan username OS dan broken di mesin lain).

#### Storage Cloud Drive — `MEEL_HDD_DRIVE`

**Modul Drive memakai pola konstanta yang sama**: base path-nya dibaca langsung dari `MEEL_HDD_DRIVE` (turunan `MEEL_HDD_BASE` di `auth/settings.php`), persis seperti Video/Music/Books yang membaca konstanta `MEEL_HDD_*_UPLOAD` — tanpa symlink di mana pun:

```php
// auth/settings.php
define('MEEL_HDD_DRIVE', MEEL_HDD_BASE . '/drive/'); // base = public/ + private_admins/
```

- **Mode HDD (`MEEL_HDD_DRIVE` terdefinisi):** Drive membaca/menulis file langsung di bawah `<MEEL_HDD_DRIVE>/public/<type>` dan `<MEEL_HDD_DRIVE>/private_admins/<username>/<type>`; kedua sub-tree dibuat otomatis. File private hanya dilayani lewat endpoint ber-otorisasi `drive/stream.php` / `drive/download.php` (yang membaca `MEEL_HDD_DRIVE` langsung). Pratinjau publik dilayani endpoint `drive/public.php`; URL lama `data_drive/public/...` di-rewrite ke endpoint ini oleh `.htaccess` root, jadi **tidak ada symlink** yang diperlukan.
- **Mode fallback (`MEEL_HDD_DRIVE` tidak terdefinisi):** Drive memakai folder ter-track `data_drive/public` & `data_drive/private_admins` (folder nyata, dibuat otomatis oleh `DriveStorage::ensureDirectoryExists()`). Ini perilaku bawaan pada clone baru
- **Kebijakan v2.6.1: tanpa symlink.** `install.sh` tidak membuat symlink untuk `data_drive/public` maupun `data_drive/private_admins`. `.gitignore` memblokir keduanya sebagai symlink. Symlink absolut yang ter-commit membocorkan username OS lewat repo publik dan membuat modul Drive crash di mesin lain (`RuntimeException: Folder penyimpanan gagal dibuat`). `tools/check_deploy.php` menilai folder nyata **PASS** dan symlink sisa sebagai **WARN** (rusak = **FAIL**)
- Subtree private tetap di-deny oleh `data_drive/.htaccess` yang ter-track (`RewriteRule ^private_admins/ - [F,L]`) plus `data_drive/private_admins/.htaccess` (`Require all denied` — ter-track di folder fallback dan dibuat ulang saat deploy pada target storage eksternal)

#### Mount / Buat Storage

```bash
df -h   # cek mount point yang tersedia

# Contoh /etc/fstab untuk mount permanen (opsional):
# /dev/sdb1  /media/<user>/MEeL/media  ext4  defaults,nofail  0 2
sudo mount -a
```

#### Buat Struktur Direktori Storage

```bash
BASE=/media/<user>/MEeL/media   # ganti dengan path ANDA
mkdir -p "$BASE"/video/upload/video "$BASE"/video/upload/thumbnail
mkdir -p "$BASE"/music/upload/file   "$BASE"/music/upload/thumbnail
mkdir -p "$BASE"/books/upload/manga  "$BASE"/books/upload/pdf "$BASE"/books/upload/thumbnail
mkdir -p "$BASE"/drive/public "$BASE"/drive/private_admins
touch "$BASE"/.meel_mount
```

`.meel_mount` adalah **penanda volume ter-mount**: dibuat `install.sh`, diblokir `.gitignore`, dan dibaca `meel_storage_ready()` untuk membedakan volume yang benar-benar ter-mount dengan folder kosong sisa di mountpoint. Tanpa penanda, folder storage yang kosong dianggap *belum ter-mount* dan semua halaman Drive/media jatuh ke layar aman `err/?code=storage` (HTTP 503) alih-alih crash.

#### Tidak Ada Symlink untuk Semua Direktori

Folder upload books/music/video, `data_drive/public`, dan `data_drive/private_admins` adalah folder nyata. Media disajikan lewat endpoint PHP yang membaca konstanta `MEEL_HDD_*` / `MEEL_HDD_DRIVE`, sehingga `tools/check_deploy.php` menilai folder nyata sebagai **PASS** selama target storage terpusat ada dan writable. `.htaccess` hardening tetap diverifikasi di folder repo yang ter-track.

`install.sh` **tidak pernah** membuat symlink dan tidak mengganti symlink yang sudah ada. Symlink sisa dari versi lama dilaporkan sebagai **WARN** oleh `tools/check_deploy.php`. Hapus manual bila ingin kembali ke layout murni folder nyata:

```bash
cd /opt/lampp/htdocs/MEeL
for d in books music video; do [ -L "$d/upload" ] && rm "$d/upload" && mkdir -p "$d/upload"; done
[ -L data_drive/public ] && rm data_drive/public && mkdir -p data_drive/public
```

> ⚠️ Pastikan `.htaccess` hardening (pola `data_drive/.htaccess`: `php_flag engine off` + `ForceType` + `Options -Indexes`) tetap ada di folder upload repo dan di target storage.

#### Perizinan

```bash
# Deteksi user web server (sama seperti langkah 5)
WEB_USER="${WEB_USER:-$(ps aux | grep -E '(apache|httpd)' | grep -v grep | head -1 | awk '{print $1}')}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-$(id -gn "$WEB_USER" 2>/dev/null || echo "$WEB_USER")}"

# Hanya chown storage tree yang dibuat, bukan seluruh mount point
sudo chown -R "$WEB_USER:$WEB_GROUP" "$BASE"

# Baseline: dirs 750, files 640
sudo find "$BASE" -type d -exec chmod 750 {} \;
sudo find "$BASE" -type f -exec chmod 640 {} \;

# Subdir writable: 770
sudo chmod 770 "$BASE"/video/upload/video "$BASE"/video/upload/thumbnail \
    "$BASE"/music/upload/file "$BASE"/music/upload/thumbnail \
    "$BASE"/books/upload/manga "$BASE"/books/upload/pdf "$BASE"/books/upload/thumbnail \
    "$BASE"/drive/public "$BASE"/drive/private_admins
```

> ⚠️ **Jangan** jalankan `chmod -R 775` atau `chown -R` pada seluruh mount point — membuat file executable dan bisa memengaruhi file tak terkait di mount bersama. Hanya subdirektori storage MEeL yang butuh permission disesuaikan.

#### .htaccess Keamanan di Folder Upload (Wajib)

Setiap direktori upload wajib berisi `.htaccess` yang mematikan eksekusi PHP (`php_flag engine off`), guard MIME `ForceType`, dan `Options -Indexes` — pola yang sama dengan `data_drive/.htaccess`. `tests/security_test.php` memverifikasi ini:

```bash
php tests/security_test.php
```

> Security test sekarang melaporkan **0 FAIL di semua environment** — aturan deny `.htaccess` folder upload ter-track di repo dan diverifikasi secara statis. Ia bisa mengeluarkan **5 warning non-kritis** (review query mentah MediaViewer, cek MIME profile_edit, dan deteksi parameter session) — itu item review, bukan masalah deployment. Untuk verifikasi level storage gunakan `tools/check_deploy.php` (lihat [6. Media Storage](#6-media-storage-meel_hdd_base--endpoint-php--rewrite-tanpa-symlink)).

#### Verifikasi Storage

```bash
df -h "$BASE"
test -d "$BASE/video/upload/video" && echo "storage OK"
php -r "require 'auth/settings.php'; echo defined('MEEL_HDD_BASE') ? MEEL_HDD_BASE : 'NOT SET';"
```

#### Cek Deployment Otomatis (Satu Perintah)

Project menyertakan health-check CLI (`tools/check_deploy.php`) yang memverifikasi area kritis deployment. Dokumentasi lengkap ada di **[Panduan Testing](testing.md#deployment-check-check_deployphp)**.

```bash
php tools/check_deploy.php                           # cek lokal + probe HTTP otomatis
php tools/check_deploy.php --url=http://localhost/MEeL   # probe HTTP eksplisit
php tools/check_deploy.php --hdd=/tmp/meel-storage/media  # override MEEL_HDD_BASE (testing/CI)
php tools/check_deploy.php --no-color                # tanpa warna ANSI (untuk CI/log)
```

> 💡 `install.sh` menjalankan health-check ini sebagai langkah verifikasi terakhir **tanpa `--hdd`** (konfigurasi asli `auth/settings.php` yang diuji) dan **keluar dengan code `1`** jika ada minimal satu FAIL — banner akhir dibedakan antara "deployment sehat" dan "server belum siap dipakai".

### 7. Konfigurasi Apache

#### Aktifkan mod_rewrite dan mod_headers:

```bash
sudo a2enmod rewrite headers
sudo systemctl restart apache2
```

> 💡 `.htaccess` root memakai `Header` (nosniff, Referrer-Policy, cache thumbnail). Tanpa `mod_headers`, blok tersebut dilewati diam-diam. `install.sh` mengaktifkan keduanya.

> ⚠️ **Letakkan proyek secara fisik di dalam DocumentRoot** (mis. `/var/www/html/MEeL`), seperti langkah [2. Kloning Repositori](#2-kloning-repositori). Base URL dihitung dari path fisik proyek dikurangi `DOCUMENT_ROOT`; proyek yang hanya di-*symlink* ke dalam docroot menghasilkan redirect loop (`…/MEeL-HUB-main/err/MEeL-HUB-main/err/…`). Gunakan VirtualHost (`--vhost=DOMAIN`) bila proyek harus berada di luar docroot.

#### Konfigurasi AllowOverride untuk MEeL (hanya development — production harus pakai VirtualHost dengan `AllowOverride None`):

Edit `/etc/apache2/apache2.conf` atau config site-specific di `/etc/apache2/sites-available/`:
```apache
# Scoped ke MEeL saja (sesuaikan path bila proyek ada di /var/www/html/MEeL)
<Directory /opt/lampp/htdocs/MEeL>
    Options -Indexes +FollowSymLinks
    # Set minimal untuk .htaccess jalan (dev only):
    #   Options — untuk Options -Indexes di .htaccess
    #   FileInfo — untuk mod_rewrite, AddType, dll.
    #   AuthConfig — untuk directive Require
    #   Limit — untuk Order/Allow/Deny (legacy)
    #   Indexes — untuk DirectoryIndex (dipakai .htaccess root; tanpa ini → 500)
    AllowOverride Options FileInfo AuthConfig Limit Indexes
    Require all granted
</Directory>
```

> ⚠️ **Hanya development.** `<Directory /var/www/html>` luas dengan `AllowOverride All` dan `Options Indexes` tidak aman — mengaktifkan directory listing dan mengizinkan `.htaccess` di mana saja. Deployment production harus pakai VirtualHost dedicated dengan `AllowOverride None` dan taruh semua rewrite/access rule langsung di config VirtualHost.

#### 📱 mod_rewrite & PWA (wajib)

**PWA bergantung pada mod_rewrite + pemrosesan .htaccess**: service worker dibangkitkan oleh `sw.js.php` dan disajikan sebagai `/sw.js` via rewrite `.htaccess` root. Verifikasi bahwa ini bekerja:

```bash
curl -sI http://localhost/MEeL/sw.js | grep -i content-type
# Content-Type: application/javascript; charset=utf-8   ← benar
```

Jika `.htaccess` tidak diproses (`AllowOverride` dinonaktifkan), `/sw.js` mengembalikan 404 dan PWA menurun secara diam-diam — situs tetap berfungsi, tetapi **mode offline dan "Add to Home Screen" berhenti bekerja**.

#### ⚡ Aktifkan mod_xsendfile (Opsional / Lanjutan — untuk akselerasi streaming)

mod_xsendfile mempercepat streaming file besar (FLAC 33MB+, MKV 4K) dengan membiarkan Apache mengirim file langsung dari disk tanpa melalui PHP. Ini **opsional** — aplikasi otomatis fallback ke streaming PHP jika modul tidak ada atau path tidak di-whitelist.

**Instalasi berbeda tergantung flavor Apache:**

---

**A. Apache Standar (Ubuntu/Debian — terinstall via `apt`)**

Gunakan paket distro — tidak perlu kompilasi manual:

```bash
sudo apt update
sudo apt install libapache2-mod-xsendfile
sudo a2enmod xsendfile
sudo systemctl restart apache2
```

**B. XAMPP / LAMPP (Apache dari Apache Friends)**

Tidak ada paket distro — kompilasi manual terhadap `apxs` milik XAMPP:

```bash
git clone --depth 1 https://github.com/nmaier/mod_xsendfile.git /tmp/mod_xsendfile
cd /tmp/mod_xsendfile

# Kompilasi dengan apxs XAMPP
/opt/lampp/bin/apxs -c mod_xsendfile.c

# Jika apxs gagal dengan error libtool, kompilasi manual:
# gcc -c -I/opt/lampp/include -I/opt/lampp/include/apr-1 -fPIC -DPIC mod_xsendfile.c -o mod_xsendfile.o
# gcc -shared -o mod_xsendfile.so mod_xsendfile.o -L/opt/lampp/lib -lapr-1

sudo cp mod_xsendfile.so /opt/lampp/modules/
sudo chmod 755 /opt/lampp/modules/mod_xsendfile.so
```

**Konfigurasi (kedua flavor)**

Tambahkan ke config Apache (mis. `/etc/apache2/conf-available/meel-xsendfile.conf` untuk Apache standar, atau `httpd.conf` untuk XAMPP):

```apache
LoadModule xsendfile_module modules/mod_xsendfile.so

# Kernel sendfile: opsional, mempercepat pengiriman file statis oleh Apache
EnableSendfile on

<IfModule xsendfile_module>
    XSendFile on
    # Whitelist HANYA direktori media/storage aktual yang butuh akselerasi:
    # 1. Storage media terpusat (MEEL_HDD_BASE dari auth/settings.php)
    XSendFilePath "/media/<user>/MEeL/media"
    # 2. Upload profile (jika MEEL_HDD_BASE tidak dipakai untuk profile)
    XSendFilePath "/path/ke/MEeL/profile/upload"
    # 3. Output transcode sementara (segmen HLS, dll.)
    XSendFilePath "/dev/shm/meel"
    # 4. Drive public storage (jika pakai MEEL_HDD_DRIVE eksternal)
    # XSendFilePath "/media/<user>/MEeL/media/drive/public"
</IfModule>
```

> ⚠️ **JANGAN** gunakan `XSendFilePath "/opt/lampp/htdocs/MEeL"` — ini me-whitelist seluruh webroot. Hanya whitelist subdirektori spesifik tempat file media benar-benar berada.
>
> ✅ Jika `XSendFilePath` tidak mencakup path storage, **streaming tidak rusak**: aplikasi membaca `XSendFilePath` dari konfigurasi Apache dan hanya mengirim header `X-Sendfile` untuk path yang di-whitelist — sisanya otomatis fallback ke streaming PHP (hanya kehilangan akselerasi).

**Restart Apache:**

```bash
# Apache Standar:
sudo systemctl restart apache2

# XAMPP/LAMPP:
sudo /opt/lampp/lampp restart
```

**Verifikasi modul ter-load:**

```bash
# Apache Standar:
apache2ctl -M | grep xsendfile
# Output: xsendfile_module (shared)

# XAMPP/LAMPP:
/opt/lampp/bin/httpd -M | grep xsendfile
# Output: xsendfile_module (shared)
```

**Aktifkan di aplikasi** — edit `auth/settings.php`:

```php
define('MEEL_USE_XSENDFILE', true);
```

**Uji akselerasi bekerja:**

1. Putar file FLAC besar atau MKV 4K
2. Cek log akses Apache: header `X-Sendfile` harus muncul di response (pakai `curl -I` atau devtools browser)
3. Penggunaan CPU saat playback harus signifikan lebih rendah dibanding streaming PHP

---

### 8. Setup FFmpeg (ffmpeg-lite — bundled)

MEeL menyertakan `ffmpeg-lite` yang sudah dikompilasi dengan komponen yang dibutuhkan (H.264, HEVC, AAC, HLS, filter pad/crop, decoder AV1) dan **library runtime dibundel** di `tools/ffmpeg-lite/lib/`. Tidak perlu instalasi via apt.

```bash
# Verifikasi ffmpeg-lite terpasang
./tools/ffmpeg-lite/ffmpeg -version
./tools/ffmpeg-lite/ffprobe -version

# Jalankan test suite
./tools/ffmpeg-lite/test-ffmpeg-lite.sh
```

Binary sistem (`/usr/bin/ffmpeg`) **tidak dipakai sebagai fallback** secara default. Untuk secara eksplisit memilih system FFmpeg, set `MEEL_FFMPEG_ALLOW_SYSTEM=true` di `auth/settings.php` atau jalankan `./install.sh --use-system-ffmpeg`. Konfigurasi default di `auth/settings.php` mengarah ke `tools/ffmpeg-lite`.

> 💡 `install.sh` otomatis mengonfigurasi `auth/settings.php` untuk memakai ffmpeg-lite. Jika ingin rebuild dengan komponen tambahan, lihat `tools/ffmpeg-lite/build-ffmpeg-lite.sh`.

### 9. Setup yt-dlp

> 📦 Paket rilis tidak membundel yt-dlp. `install.sh` mengunduh binary terbaru ke `tools/yt-dlp/yt-dlp` (atau memakai yt-dlp sistem jika sudah ada) dan membatalkan pemasangan bila `SHA2-256SUMS` tidak tersedia atau checksum tidak cocok. Langkah manual di bawah hanya diperlukan jika unduhan otomatis gagal.
>
> **Mode offline:** unduh binary di mesin lain, letakkan di `tools/yt-dlp/yt-dlp` (atau set `MEEL_YTDLP_PATH`), lalu jalankan `./install.sh --skip-ytdlp`.

```bash
# Install via pip
sudo apt install python3-pip
pip3 install yt-dlp

# Atau download langsung
sudo wget https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp -O /usr/local/bin/yt-dlp
sudo chmod +x /usr/local/bin/yt-dlp

# Verifikasi
yt-dlp --version
```

### 9b. Pencarian Semantik AI (opsional)

> 🧠 Pencarian semantik memerlukan `llama-server` dari [llama.cpp](https://github.com/ggml-org/llama.cpp). Binary-nya **tidak dibundel** di ZIP; installer mengunduhnya saat diminta dan memverifikasi checksum dari `tools/llama/manifest.json` (versi `b12774`).

```bash
./install.sh --with-ai=auto      # Vulkan bila lolos validasi, selain itu CPU
./install.sh --with-ai=cpu       # CPU saja, tanpa unduhan Vulkan
./install.sh --with-ai=vulkan    # paksa Vulkan; gagal bila GPU tidak tersedia
./install.sh --with-ai=none      # nonaktifkan add-on
./install.sh --with-ai=cpu --ai-base=https://mirror.example/llama  # mirror khusus
```

Installer hanya menyimpan file runtime (`llama-server`, library pendamping, `LICENSE`) di `tools/llama/llama-b12774/` atau `tools/llama-vulkan/llama-b12774/`. Paket divalidasi di direktori sementara sebelum dipindahkan; instalasi yang sudah ada diperiksa ulang, termasuk keberadaan GPU Vulkan. Backend hasil validasi disimpan ke `auth/settings.php`, dan opsi `auto` hanya jatuh ke CPU setelah validasi Vulkan gagal. Model **tidak** diunduh: letakkan sendiri file GGUF dan MMProj seperti di [Pencarian Media Semantik](configuration.md#pencarian-media-semantik).

### 10. Migration System

Setelah semua setup selesai, jalankan migrasi database untuk mengoptimalkan skema:
```bash
# Dari root proyek (XAMPP/LAMPP: /opt/lampp/bin/php)
php database/migrate.php
```

Migration bersifat **idempotent** — aman dijalankan berulang kali. Mensync database ke skema terbaru (FULLTEXT, FK, UNIQUE KEY, MFA, MEeLCoin, index comments, interactions, user_notifications):

`php database/migrate.php` kini juga menerapkan dua langkah untuk fitur perbaikan video:

- **v13 — "Status encode video & antrean perbaikan manual"** — menambah kolom status encode, catatan diagnostik, dan tabel antrean `video_encode_jobs`.
- **v14 — "Permintaan perbaikan video dari uploader + riwayat verifikasi admin"** — menambah kolom permintaan perbaikan (peminta, waktu, komentar admin, waktu selesai) serta riwayat verifikasi admin.

Untuk instalasi baru, `database/schema.sql` sudah diperbarui: kolom `encode_status`, `repair_note`, `repair_request_status`, `repair_requested_by`, `repair_requested_at`, `repair_admin_comment`, `repair_completed_at`, tabel `video_encode_jobs`, dan indeks `idx_video_encode_status` / `idx_video_repair_request_status`. Jalankan migrasi **sebelum** memakai halaman verifikasi/perbaikan video — tanpa kolom tersebut panel disembunyikan dan publish di-redirect ke `?msg=Invalid_Video`.

#### Prasyarat perbaikan video

- **FFmpeg sistem dengan encoder `libx264` hanya diperlukan** untuk encode ulang / perbaikan video. HLS & transcoding biasa tetap memakai `ffmpeg-lite` yang dibundel; jalur encoder video sengaja tidak memakainya (lihat [Konfigurasi Perbaikan Video](configuration.md#konfigurasi-perbaikan-video-video-repair-configuration)).
- **`encgpu-qsv` opsional** — dipakai untuk engine GPU (QSV) bila tersedia; tanpa itu engine fallback ke VAAPI → CPU.
- **Worker perbaikan memerlukan PHP CLI** dan `shell_exec` yang aktif untuk auto-dispatch. Bila `shell_exec` dinonaktifkan, job tetap masuk antrean dengan status `queued_cli` dan harus dijalankan manual: `php scripts/video_repair_worker.php [job-id]`.

> ✅ Kontrak skema ini dijaga oleh `tests/unit/data-db/EncodeStatusVisibilityTest.php` — jalankan setelah migrasi untuk memastikan kolom, tabel, dan indeks yang dipakai panel repair benar-benar ada.

> 💡 **Ekstensi Arcade (MEeL!Mania, Chess, dll.) punya migrasi DB sendiri** — tabel `rooms`, `moves`, `arcade_song` & `arcade_score` dibuat lewat `arcade/migrate.php`, **bukan** bagian dari `database/migrate.php`. Install opsional:
> ```bash
> php arcade/migrate.php
> ```
> Lihat [Panduan Arcade](arcade/index.md) untuk detail.

### 11. Setup cookies.txt (untuk yt-dlp)

Cookie hanya dibutuhkan untuk unduhan yang memang butuh login. Langkah ekspor mengikuti [Konfigurasi › Cara Mendapatkan Cookies.txt](configuration.md#cara-mendapatkan-cookiestxt), lalu simpan di `temp/` (folder terproteksi `.htaccess`; file lama di root otomatis dimigrasikan):

```bash
cp /path/to/cookies.txt /opt/lampp/htdocs/MEeL/temp/cookies.txt
```

> Kebijakan `MEEL_YTDLP_COOKIES` (`auto`/`always`/`never`), pembuatan salinan sementara, dan rotasinya dijelaskan di [Konfigurasi › Cookies & yt-dlp Authentication](configuration.md#cookies--yt-dlp-authentication).

#### ⚠️ Peringatan Keamanan

- **JANGAN PERNAH commit `cookies.txt`** ke version control
- **JANGAN PERNAH bagikan** cookies di chat, issue, log, atau screenshot
- Set permission ketat:
  ```bash
  chmod 600 /opt/lampp/htdocs/MEeL/temp/cookies.txt
  chown www-data:www-data /opt/lampp/htdocs/MEeL/temp/cookies.txt
  ```
- Gunakan **akun YouTube khusus**, bukan akun utama Anda
- **Rotasi cookies segera** jika pernah terekspos
- Verifikasi proteksi: cek `.gitignore` mengandung `temp/cookies.txt` dan `temp/.htaccess` memblokir akses web

> Lihat [Konfigurasi](configuration.md#cookies--yt-dlp-authentication) untuk detail lebih lanjut tentang penanganan dan rotasi cookie.

---

### 12. Verifikasi Instalasi

1. Nyalakan Apache & MySQL:
   ```bash
   # LAMPP
   sudo /opt/lampp/lampp start
   
   # Manual
   sudo systemctl start apache2 mysql
   ```

2. Buka browser: `http://localhost/MEeL/`

3. Login dengan kredensial yang Anda buat saat instalasi (`install.sh` meminta membuat akun admin)

4. Cek halaman Admin: `http://localhost/MEeL/admin/`

### 13. Cron Refill MEeLCoin

Refill MEeLCoin tidak boleh bergantung pada user yang sedang online. Pasang cron setiap 5 menit agar saldo semua user yang due terisi otomatis:

```bash
crontab -e
```

```cron
*/5 * * * * /usr/bin/php /opt/lampp/htdocs/MEeL/scripts/meelcoin_refill.php >> /opt/lampp/htdocs/MEeL/logs/meelcoin_refill.log 2>&1
```

Sesuaikan path PHP dan folder proyek. Gunakan PHP CLI yang sama dengan web server (minimal PHP 8.2). Verifikasi tanpa mengubah saldo:

```bash
php scripts/meelcoin_refill.php --dry-run --limit=20
```

Script memakai lock file di `temp/`, jadi dua proses cron tidak akan berjalan bersamaan. Refill lazy di halaman/API tetap menjadi fallback bila cron terlambat.

### Pemeriksaan Keamanan Instalasi

| Aturan | Kenapa |
|---|---|
| Installer tidak pernah menimpa kredensial database | Patcher memverifikasi hasilnya dengan `re.search`, berhenti dengan `die` bila gagal, lalu mengecek `php -r 'require auth/settings.php'`. Kegagalan diam-diam di sini berarti instalasi melapor sukses padahal kredensial operator dibuang dan yang dipakai adalah nilai default. |
| Migrasi gagal berhenti, bukan melanjutkan | `database/migrate.php` mengumpulkan kegagalan bersama nomor langkahnya, menulis ke STDERR, **tidak** mencatat versi, dan keluar dengan kode 1. Kalau versi tetap naik padahal langkahnya gagal, skema bisa setengah termigrasi permanen — `SELECT MAX(version)` melewati migrasi itu selamanya. |
| `UseCanonicalName On` di VirtualHost | `install.sh` menulisnya ke VirtualHost yang di-generate. Tanpa itu `SERVER_NAME` disalin dari header `Host:` kiriman klien, dan `MEEL_ENV` bisa dipengaruhi penyerang luar. |

---

## Troubleshooting Instalasi

### ❌ "Koneksi ke database gagal"

> Gejala, penyebab, dan solusi lengkap ada di [Troubleshooting › Masalah Database](troubleshooting.md#masalah-database). Saat instalasi, pastikan service DB menyala dan kredensial `auth/settings.php` cocok.

### ❌ "Penyimpanan Offline" / Redirect ke maintenance

- Periksa path HDD di `auth/settings.php`:
  ```php
  define('MEEL_HDD_BASE', '/media/[user]/MEeL/media');
  ```
- Sesuaikan dengan mount point Anda: `df -h` untuk cek mount point
- Pastikan storage ter-mount dan endpoint media me-resolve-nya:
  ```bash
  php -r "require 'auth/settings.php'; require 'modules/core/helpers.php'; echo meel_media_base_path('video');"
  # Output harus path storage Anda, mis. /media/<user>/MEeL/media/video/upload
  ```
- Folder upload (`books/upload`, `music/upload`, `video/upload`) adalah folder nyata ter-track di repo (tanpa perlu symlink). Media disajikan lewat endpoint PHP (`video/stream.php`, `music/file.php`, `books/file.php`) yang dipetakan rewrite `.htaccess` — lihat [6. Media Storage](#6-media-storage-meel_hdd_base--endpoint-php--rewrite-tanpa-symlink)
- Atau nonaktifkan sementara untuk development

### ❌ Deployment Check melaporkan FAIL pada folder upload

- **Gejala:** `php tools/check_deploy.php` → `FAIL` pada folder upload / `.htaccess` folder upload (storage tidak ter-mount atau `MEEL_HDD_BASE` salah)
- **Penyebab:** storage HDD (`MEEL_HDD_BASE`) tidak ter-mount / salah di `auth/settings.php`. Folder upload adalah folder nyata di repo — tidak ada symlink yang perlu diperbaiki. Symlink sisa yang targetnya hilang dilaporkan **FAIL**
- **Perbaikan:** mount storage, set `MEEL_HDD_BASE` dengan benar, dan pastikan setiap folder upload punya `.htaccess` (lihat [6. Media Storage](#6-media-storage-meel_hdd_base--endpoint-php--rewrite-tanpa-symlink)). Jalankan ulang `php tools/check_deploy.php` sampai muncul `✅ Deployment sehat.`

### ❌ Redirect loop `…/MEeL-HUB-main/err/MEeL-HUB-main/err/…`

- Penyebab: proyek hanya di-*symlink* ke DocumentRoot, sehingga base URL (path fisik − `DOCUMENT_ROOT`) salah
- Perbaikan: pindahkan/clone proyek secara fisik ke dalam DocumentRoot (mis. `/var/www/html/MEeL`), atau pakai VirtualHost. Setelah dipindah, perbarui path absolut `MEEL_FFMPEG_PATH` / `MEEL_FFPROBE_PATH` di `auth/settings.php`

### ❌ "403 Forbidden" pada halaman

- Periksa `.htaccess` di direktori terkait
- Pastikan `AllowOverride All` di konfigurasi Apache

### ❌ "500 Internal Server Error"

- Cek error log: `sudo tail -f /var/log/apache2/error.log`
- Pesan `.htaccess: DirectoryIndex not allowed here` → tambahkan `Indexes` ke `AllowOverride` (lihat [7. Konfigurasi Apache](#7-konfigurasi-apache))
- Aktifkan error reporting di PHP: `ini_set('display_errors', 1);`

### ❌ FFmpeg/yt-dlp tidak ditemukan

- Pastikan binary terinstall: `which ffmpeg && which yt-dlp`
- Transcoder dan Uploader sudah auto-detect via `resolveBinary()`

---

<div align="center">
  <sub><a href="index.md">← Kembali ke Index Dokumentasi</a></sub>
</div>
