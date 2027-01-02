# 🔧 Troubleshooting & FAQ

Panduan pemecahan masalah umum di MEeL-HUB.

---

## Daftar Isi

- [Masalah Database](#masalah-database)
- [Masalah Storage & HDD](#masalah-storage--hdd)
- [Masalah HLS Streaming](#masalah-hls-streaming)
- [Masalah Transcoding](#masalah-transcoding)
- [Masalah yt-dlp](#masalah-yt-dlp)
- [Masalah Sesi & Login](#masalah-sesi--login)
- [Masalah Upload](#masalah-upload)
- [Masalah Performa](#masalah-performa)
- [Masalah Ikon](#masalah-ikon)
- [Masalah Pencarian & Pratinjau Media](#masalah-pencarian--pratinjau-media)
  - [Pencarian semantik tidak muncul / embedding tidak aktif](#pencarian-semantik-tidak-muncul--embedding-tidak-aktif)
  - [Pratinjau video HLS tidak muncul / kontrol tidak tampil](#pratinjau-video-hls-tidak-muncul--kontrol-tidak-tampil)
- [Error Codes](#error-codes)
- [FAQ](#faq)
- [Advanced Upload & Antrean](#advanced-upload--antrean)

---

## Masalah Database

### ❌ "Koneksi ke database gagal"

**Penyebab:**
- MySQL/MariaDB tidak berjalan
- Kredensial di `auth/settings.php` salah
- Database `MEeL` belum dibuat

**Solusi:**
```bash
# Cek status MySQL
sudo systemctl status mysql
# atau untuk LAMPP
sudo /opt/lampp/lampp status

# Jika tidak berjalan
sudo systemctl start mysql

# Verifikasi kredensial
mysql -u root -p -e "SHOW DATABASES;"

# Buat database jika belum ada
mysql -u root -p -e "CREATE DATABASE MEeL DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
```

**Khusus MariaDB: `root` memakai plugin `unix_socket`**

Pada instalasi MariaDB default, `root` ter-autentikasi lewat plugin
`unix_socket` — koneksi hanya sah dari proses yang berjalan sebagai user OS
`root` (via socket). Akibatnya `mysql -u root` sukses di CLI, tapi koneksi dari
proses web server (`www-data`) gagal **"Access denied"** meskipun password
kosong. Solusi yang disarankan: buat user database khusus untuk aplikasi:

```sql
CREATE USER 'meel'@'localhost' IDENTIFIED BY 'password_kuat';
GRANT ALL PRIVILEGES ON MEeL.* TO 'meel'@'localhost';
FLUSH PRIVILEGES;
```

Lalu pakai kredensial itu di `auth/settings.php` (`$username`/`$password`).
Alternatif (kurang disarankan): ubah `root` ke `mysql_native_password`:
```sql
ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING PASSWORD('password_baru');
```

### ❌ "Tabel tidak ditemukan"

**Penyebab:** SQL belum di-import

**Solusi:**
```bash
mysql -u root -p MEeL < database/schema.sql
```
File `database/schema.sql` berisi seluruh skema (23 tabel + admin default) — import langsung.

### ❌ "Column 'description' cannot be null" (atau error kolom lain)

**Penyebab:** Versi skema database tidak sesuai dengan kode

**Solusi:** Jalankan ALTER TABLE untuk menambahkan kolom yang hilang:
```sql
ALTER TABLE video ADD COLUMN description text DEFAULT NULL;
ALTER TABLE music ADD COLUMN description text DEFAULT NULL;
ALTER TABLE video ADD COLUMN duration int(11) DEFAULT 0;
ALTER TABLE music ADD COLUMN duration int(11) DEFAULT 0;
ALTER TABLE video ADD COLUMN search_metadata text DEFAULT NULL;
ALTER TABLE music ADD COLUMN search_metadata text DEFAULT NULL;
ALTER TABLE users ADD COLUMN last_session_id varchar(128) DEFAULT NULL;
ALTER TABLE users ADD COLUMN access_via varchar(100) DEFAULT NULL;
ALTER TABLE comments ADD COLUMN comment text NOT NULL;
```

---

## Masalah Storage & HDD

### ❌ Halaman maintenance muncul (`err/?code=maintance`)

**Penyebab:** `MEEL_HDD_BASE` di `auth/settings.php` tidak cocok dengan mount point.

**Solusi:**

1. Cek mount point HDD (dan pastikan partisi sudah ter-mount):
   ```bash
   df -h
   lsblk
   sudo mount | grep media
   ```

2. Sesuaikan path di `auth/settings.php` — **cukup satu baris**:
   ```php
   define('MEEL_HDD_BASE', '/correct/path');
   ```
   Semua modul otomatis mengikuti.

3. Untuk development/testing, matikan sementara pengecekan HDD:
   ```php
   // modules/core/helpers.php - comment out pengecekan
   // if (!is_dir($hdd_check_path)) { ... }
   ```

4. Perbaiki permission bila perlu:
   ```bash
   sudo chown -R www-data:www-data /media/[user]/MEeL
   sudo chmod -R 775 /media/[user]/MEeL
   ```

Mount manual bila partisi belum terpasang:
```bash
sudo mkdir -p /media/<user>/MEeL/media
sudo mount /dev/sdX1 /media/<user>/MEeL/media
```

### ❌ "File tidak ditemukan di HDD" setelah upload

**Penyebab:** Permission filesystem atau `MEEL_HDD_BASE` salah.

**Solusi:**
```bash
# Cek apakah folder tujuan bisa diakses
ls -la /media/[user]/MEeL/media/video/upload/

# Perbaiki permission
sudo setfacl -R -m u:daemon:rx /media/[user]/MEeL/media

# Atau beri akses penuh
sudo chmod -R 777 /opt/lampp/htdocs/MEeL/temp/

# Pastikan direktori upload dapat ditulis user web
sudo chown -R www-data:www-data data_drive temp profile/upload music/upload books/upload
find data_drive temp profile/upload music/upload books/upload -type d -exec chmod 770 {} \;
find data_drive temp profile/upload music/upload books/upload -type f -exec chmod 640 {} \;
```

### Debug Mode untuk Admin

Halaman maintenance kini disatukan di `err/?code=maintance` (HTTP 503) dan hanya menampilkan status maintenance. Diagnosis path storage dilakukan lewat perintah filesystem (lihat contoh `ls -la` dan `df -h` di atas).

### ⚠️ Redirect ke `err/?code=storage` — "Storage Belum Siap" (HTTP 503)

**Gejala:**
- Membuka Drive / halaman upload dialihkan ke `err/?code=storage` (HTTP 503)
- Streaming video/musik/buku merespons **503 kosong** (tanpa body)
- Endpoint Drive `upload`/`delete` merespons JSON
  `{"status":"error","code":"storage_unmounted"}`
- Log berisi
  `[MEeL] Peringatan: MEEL_HDD_BASE tidak dapat diakses: /media/<user>/MEeL/media`

**Penyebab:** volume `MEEL_HDD_BASE` (`auth/settings.php`) belum termount — HDD eksternal terlepas, `mount` belum dijalankan, atau path salah. Sebelumnya ini berakhir dengan `mkdir(): Permission denied ... RuntimeException: Folder penyimpanan gagal dibuat`; kini setiap path dicek dulu oleh `meel_storage_ready()` dan diarahkan ke halaman error aman, jadi tidak ada folder sampah yang dibuat di root filesystem.

**Diagnosis:**
```bash
df -h | grep MEeL
ls -la "$(php -r "require 'auth/settings.php'; echo MEEL_HDD_BASE;")"
php -r "require 'auth/settings.php'; require 'modules/core/helpers.php'; var_dump(meel_storage_ready());"
```

**Perbaikan:**
```bash
sudo mount /dev/sdX? /media/<user>/MEeL          # sesuaikan fstab
touch "$(php -r "require 'auth/settings.php'; echo MEEL_HDD_BASE;")/.meel_mount"
```

**Marker `.meel_mount`** dibuat oleh `install.sh` dan ada di `.gitignore` (**jangan commit**). Marker ini memberi tahu `meel_storage_ready()` bahwa folder tersebut adalah volume yang di-mount, bukan direktori kosong sisa mountpoint. Tanpa marker: folder **kosong** dianggap belum termount (fail-safe: blokir), folder berisi konten (volume legacy) tetap dilayani dengan peringatan di log. Marker yang hilang juga dilaporkan oleh `tools/check_deploy.php`.

### ❌ Modul Drive crash: "Storage folder creation failed" (RuntimeException)

**Gejala:**
- Membuka `drive/index.php`, upload, download, atau streaming melempar
  `RuntimeException: Folder penyimpanan gagal dibuat` dari `drive/DriveService.php`
  (`ensureDirectoryExists()`)
- Terjadi pada clone baru atau mesin yang symlink repo lamanya rusak

**Penyebab & Solusi:**

1. **Symlink legacy ke path absolut mati** (checkout lama): repo dulu melacak `data_drive/public` & `data_drive/private_admins` sebagai **symlink** ke `/media/<devuser>/MEeL/media/drive/...` — rusak di mesin lain. Update repo (symlink dihapus dan folder kini direktori nyata), atau perbaiki lokal:
   ```bash
   rm -f data_drive/public data_drive/private_admins   # hapus symlink lama
   mkdir -p data_drive/public data_drive/private_admins
   ```

2. **`MEEL_HDD_DRIVE` menunjuk path yang tidak bisa dibaca/tidak ada:** bila didefinisikan, modul Drive membaca storage langsung dari `MEEL_HDD_DRIVE` (diturunkan dari `MEEL_HDD_BASE` di `auth/settings.php`) — **tanpa symlink**. Verifikasi path aktual:
   ```bash
   php -r "require 'auth/settings.php'; echo defined('MEEL_HDD_DRIVE') ? MEEL_HDD_DRIVE : 'NOT SET';"
   php -r "require 'auth/settings.php'; require 'modules/core/helpers.php'; echo meel_drive_base_path();"
   ```
   Jika path hasil resolve tidak ada atau tidak writable, perbaiki `MEEL_HDD_BASE` di `auth/settings.php` (atau biarkan unset agar memakai fallback `data_drive/`).

3. **Folder fallback tidak writable** (bila `MEEL_HDD_DRIVE` tidak didefinisikan):
   ```bash
   sudo chown -R www-data:www-data data_drive
   sudo chmod -R 775 data_drive
   ```
   `data_drive/public` & `data_drive/private_admins` dibuat otomatis oleh `DriveStorage::ensureDirectoryExists()`.

> ⚠️ **Jangan pernah commit symlink di dalam `data_drive/`** — `.gitignore` memblokirnya. `tools/check_deploy.php` hanya memberi warning symlink yang mengarah KE LUAR `MEEL_HDD_DRIVE` (mis. `/media/<user>/...`); symlink deploy yang mengarah ke dalam `MEEL_HDD_DRIVE` dinilai PASS. Lihat [Instalasi §5a](installation.md#6-media-storage-meel_hdd_base--endpoint-php--rewrite-tanpa-symlink) untuk layout storage Drive (`MEEL_HDD_DRIVE` vs fallback `data_drive/`).

---

## Masalah HLS Streaming

### ❌ Overlay "Sambungan Terputus" muncul sendiri saat meng-loop video

**Gejala:** setelah video di-loop 2–4 kali (~10 menit), overlay "Connection Lost" muncul dan playback melompat / berpindah posisi sendiri. Console menampilkan:

```
HTML5 video error: PipelineStatus::PIPELINE_ERROR_DECODE: video decode error! code: 3
Checking media file availability at: upload/video/.../....m3u8
Media detected online! Starting recovery via HTMX...
```

**Penyebab:** atribut native `loop` membuat browser melakukan seek `duration → 0` tanpa memberi tahu hls.js. `HLS_CONFIG.backBufferLength` hanya **10 detik**, jadi data di posisi 0 sudah terbuang dari `SourceBuffer`. Chromium lalu seek di luar buffer dan melempar `PIPELINE_ERROR_DECODE` — padahal file media sehat (probe HEAD `.m3u8` mengembalikan 200). Versi sebelumnya menaikkan error code 3 langsung ke *full recovery*: HEAD probe → `htmx` swap → seluruh player dibangun ulang, padahal tidak ada gangguan nyata.

**Perbaikan (sudah ada di MEeL core):**

| Lapisan | File | Fungsinya |
|-------|------|--------------|
| Self-heal | `recovery.js` | Code 2 & 3 mendapat *grace period* 8 detik — `hls.recoverMediaError()`, lalu memantau apakah `currentTime` maju. Jika maju, selesai: tanpa recovery. |
| Loop wrap | `player-events.js` | Handler `ended` memberi tahu hls.js posisi target (`hls.startLoad()`) agar memuat ulang segmen alih-alih bereaksi buta terhadap seek. |
| Back buffer | `player-init.js` | Video pendek (≤2 menit) tetap ter-buffer penuh, jadi loop tidak perlu flush sama sekali. |

Log `[MEeL] Error media self-healed, playback continues normal.` berarti grace period bekerja. Jika melihat `Error media not recovered within 8 seconds, proceeding to recovery`, media benar-benar rusak dan recovery berjalan sesuai desain.

**Masih terjadi?** Naikkan `MEDIA_ERROR_GRACE_MS` di `assets/js/video/watch/state.js` (default `8e3`).

### ❌ Status Loop Playback hilang tiap refresh

**Gejala:** tombol Loop aktif, tetapi setelah refresh — atau setelah auto-recovery, atau setelah ganti kualitas — statusnya kembali normal, padahal video itu memang diputar loop. Sebaliknya, loop yang "on" terbawa ke video berikutnya.

**Penyebab:** status loop hanya hidup di instance player, jadi hilang setiap kali player dibangun ulang. Lebih halus lagi, tidak ada yang membersihkannya saat pindah ke video lain.

**Perbaikan (sudah ada di MEeL core):**

| Lokasi | Fungsinya |
|--------|--------------|
| `assets/js/video/watch/state.js` | Membaca `MEEL_KEYS.VIDEO_LOOP` (`meel_video_loop`) saat boot, dan mengekspor `persistVideoLoop()`, `restoreVideoLoop()`, `clearVideoLoop()` |
| `setupMeelPlayerEvents()` | Memanggil `restoreVideoLoop()`, jadi loop dipulihkan di **setiap** jalur pembuatan player: load awal, auto-recovery, rebuild setelah ganti kualitas, dan pindah video lewat mini player |
| Switching video & Auto Next | `clearVideoLoop()` dipanggil di `skipToNextVideo`, klik kartu mini player, guard klik `.recommendation-item`, dan saat Auto Next aktif — jadi loop tidak terbawa ke video berikutnya |

Auto Next dan Loop saling membatalkan di kedua arah: mengaktifkan Auto Next menghapus kunci loop, mengaktifkan Loop mematikan Auto Next, dan state basi saat keduanya aktif dibersihkan saat boot.

### ❌ Video hasil upload tidak terlihat oleh pengunjung / ditandai perlu perbaikan

**Gejala:** upload melaporkan `status: success` disertai `warning`, berkas di
disk utuh, tetapi pengunjung mendapat `err?code=denied` dan kartu video tidak
muncul di koleksi.

**Penyebab:** segmen HLS tidak memenuhi pemeriksaan *self-contained*, sehingga
diagnostiknya disimpan di `repair_note` dan video menunggu keputusan admin.
`encode_status` selain `ok` (`needs_repair`, `repairing`, `failed`) yang
mengunci halaman watch dan pratinjau. Video berstatus `pending`/`processing`
juga disembunyikan dan hanya terlihat oleh owner/admin.

**Solusi:**
1. Buka `/admin` lalu panel **Video Perlu Perbaikan** (`#video_repair`), atau
   `/admin/stats?type=needs_repair`.
2. Klik **Verifikasi** pada baris tersebut → `/admin/verify-video?id=<id>`,
pilih engine (`GPU`, `VAAPI`, `CPU`, atau `Auto`), lampirkan file asli bila
perlu, lalu jalankan perbaikan.
3. Bila validasi lolos, tekan **Tandai lolos & publikasikan** agar hasil
perbaikan tayang — status job `completed` belum berarti publik.

**Perbaikan tidak pernah berjalan sendiri.** Bila `shell_exec` dinonaktifkan
atau dispatch latar gagal, halaman kembali dengan `?msg=queued_cli` dan job
tetap antre sampai operator menjalankan worker:

```bash
php scripts/video_repair_worker.php [job-id]
```

Log ada di `temp/video_repair/job-N/repair.log` dan
`temp/video_repair/dispatch.log`. Bila publish menjawab `?msg=Invalid_Video`
dan panel perbaikan tidak tampil, skema masih v12 — jalankan
`php database/migrate.php` (v13/v14).

---

## Masalah Transcoding

### ❌ Proses transcoding gagal / macet

**Penyebab 1: Antrean macet**
1. Buka Admin Panel → **Active Background Tasks**
2. Klik **Clean Stuck Queues** atau **Force Stop** pada tugas terkait

**Penyebab 2: Error FFmpeg**
```bash
# Cek instalasi FFmpeg
ffmpeg -version
which ffmpeg

# resolveBinary() (trait modules/transcoder/FfmpegUtils.php) mendeteksi otomatis
# Bila ingin path kustom, set MEEL_FFMPEG_PATH / MEEL_FFPROBE_PATH di auth/settings.php
```

**Penyebab 3: Batas resource**
```bash
# Pantau CPU/RAM
htop

# Cek proses yang berjalan
ps aux | grep ffmpeg

# Paksa matikan bila perlu
killall -9 ffmpeg
```

### ❌ "FFmpeg gagal menghasilkan file output"

**Solusi:**
1. Cek ruang disk:
   ```bash
   df -h
   ```

2. Cek permission folder temp:
   ```bash
   ls -la /opt/lampp/htdocs/MEeL/temp/
   sudo chmod -R 777 /opt/lampp/htdocs/MEeL/temp/
   ```

3. Coba transcode manual untuk debugging:
   ```bash
   ffmpeg -i input.mp4 -codec copy -hls_time 10 output.m3u8
   ```

4. Jika encoder/decoder yang dibutuhkan tidak tersedia (format output tidak didukung), build ulang FFmpeg lokal:
   ```bash
   cd tools/ffmpeg-build
   ./build-all.sh
   ```

### ❌ Transcoding lambat

**Optimasi:**
```php
// Sesuaikan FFMPEG_THREADS dengan CPU Anda
// Di modules/core/TranscoderBase.php (diwarisi semua service transcoder)
protected const FFMPEG_THREADS = 8; // Ubah sesuai jumlah core (nproc)
```

Cek CPU:
```bash
nproc  # Jumlah core
lscpu  # Detail CPU
```

**Penyebab lain:** video resolusi tinggi atau format tidak efisien. Untuk video yang sudah H.264/AAC, gunakan stream copy:
```bash
ffmpeg -i input.mp4 -c copy output.mp4
```

---

## Masalah yt-dlp

### ❌ "Gagal mengambil metadata" atau "Gagal mem-parsing metadata"

**Penyebab 1: yt-dlp tidak ditemukan di path yang diharapkan**
Paket MEeL tidak lagi membundel yt-dlp. `install.sh` mengunduh binary ke `tools/yt-dlp/yt-dlp`; jika gagal, pasang yt-dlp sistem dan set `MEEL_YTDLP_PATH` di `auth/settings.php`.
```bash
# Cek binary lokal
ls -la tools/yt-dlp/yt-dlp
tools/yt-dlp/yt-dlp --version

# Update binary lokal
cd tools/yt-dlp && ./update.sh
```

**Penyebab 2: Node.js tidak terpasang**
```bash
which node
# Jika tidak ditemukan:
sudo apt install nodejs
```

**Penyebab 3: Cookies tidak valid/kedaluwarsa**
- Ekspor ulang cookies dari browser
- Pastikan login ke YouTube/platform target
- Simpan sebagai `cookies.txt` di `temp/` (file lama di root auto-migrasi)

**Penyebab 4: Update yt-dlp**
```bash
# Update binary lokal (direkomendasikan)
cd tools/yt-dlp && ./update.sh

# Atau jika pakai yt-dlp sistem
yt-dlp -U
# atau
pip3 install -U yt-dlp
```

### ❌ "Download gagal" / error yt-dlp

Cek error log:
```bash
cat /tmp/ytdlp_error.log
```

**Solusi umum:**
1. Update yt-dlp ke versi terbaru (lokal: `cd tools/yt-dlp && ./update.sh`)
2. Update cookies.txt
3. Coba URL langsung di terminal:
   ```bash
   tools/yt-dlp/yt-dlp --cookies temp/cookies.txt "https://youtube.com/watch?v=..."
   ```
4. Jika video private/terkunci region, tidak bisa diunduh

### ❌ Debug Metadata

Saat metadata gagal di-parse, Transcoder menampilkan overlay debug:
```
╔═══════════════════════════════════════════════════╗
║ ⚠️ DEBUG: GAGAL PARSING METADATA                  ║
║                                                   ║
║ URL: https://youtube.com/watch?v=...              ║
║ Kode Kembali: 1 (0 = sukses)                      ║
║ Output: ...                                       ║
║                                                   ║
║ Cek Path Sistem:                                  ║
║ - Node:    /usr/bin/node                          ║
║ - yt-dlp:  tools/yt-dlp/yt-dlp (lokal)            ║
║ - ffmpeg:  tools/ffmpeg-lite/ffmpeg (bundled)     ║
╚═══════════════════════════════════════════════════╝
```

---

## Masalah Sesi & Login

### ❌ Sesi Tiba-tiba Berakhir

**Penyebab:**
- Timeout sesi (12 jam)
- Sesi di-kick oleh admin
- Login dari perangkat lain

**Solusi:**
1. Login ulang
2. Jika sering terjadi, cek waktu server:
   ```bash
   timedatectl status
   ```
3. Pastikan folder sesi PHP dapat ditulis:
   ```bash
   sudo chmod 777 /var/lib/php/sessions
   # atau
   sudo chmod 777 /tmp
   ```

### ❌ Redirect ke `/err/?code=revoked` (Sesi Dicabut)

**Penyebab:** ID sesi di browser tidak cocok dengan yang terdaftar di database (misal: di-kick admin, login dari perangkat lain, atau cookie sesi dihapus/tidak persisten).

**Solusi:**
1. Klik **Back** pada layar error, lalu login ulang (atau buka `auth/login.php`)
2. Hapus cache dan cookies browser secara spesifik untuk domain platform ini
3. Jika menggunakan Cloudflare Tunnel, pastikan pengaturan cookie sesi dikonfigurasi untuk tetap persisten
4. Coba akses menggunakan mode Incognito/Private Window di browser

### ❌ Redirect ke `/err/?code=ban` (Akses Diblokir)

**Penyebab:** Alamat IP Anda terdaftar di tabel blokir firewall internal (`ip_ban`)

**Solusi:**
1. Hubungi Admin MEeL-HUB untuk menghapus IP Anda dari daftar melalui Admin Panel → **Firewall & Banned IPs**
2. Jika Anda seorang Admin, Anda dapat melewati blokir secara default (karena peran admin dikecualikan dari pemeriksaan ban di `activity_logger.php`), atau login menggunakan koneksi lokal/IP lain terlebih dahulu untuk menghapus IP melalui dashboard

### ❌ Login Berulang Gagal (Terkunci)

**Penyebab:** 5 percobaan login gagal dalam waktu singkat

**Solusi:**
- Tunggu 5 menit (hitung mundur otomatis)
- Atau hapus kunci sesi dari database:
  ```sql
  -- Hapus login_fail_count dari sesi (tidak bisa langsung dari DB)
  -- Alternatif: restart Apache
  sudo systemctl restart apache2
  ```

---

## Masalah Upload

### ❌ "Upload gagal: ukuran file terlalu besar"

**Solusi:** Tingkatkan `upload_max_filesize` di `php.ini`:
```ini
upload_max_filesize = 500M
post_max_size = 500M
max_execution_time = 300
max_input_time = 300
memory_limit = 512M
```

Restart Apache setelah mengubah:
```bash
sudo systemctl restart apache2
```

### ❌ "Batas upload tercapai!"

Pengguna non-admin memiliki batas:
- **2 upload per jam** untuk video & musik
- **10 upload per jam** untuk drive

Tunggu kuota reset, atau minta admin mengunggah untuk Anda.

### ❌ Error URL Advanced Upload

**Checklist:**
1. URL harus valid (https://)
2. URL tidak boleh lebih dari 500 karakter
3. Server tidak sibuk (maks 2 proses bersamaan)
4. yt-dlp terpasang dan cookies valid
5. Ruang penyimpanan cukup

---

## Masalah Performa

### ❌ Halaman lambat

**Optimasi:**
1. **Aktifkan OPcache** di `php.ini`:
   ```ini
   opcache.enable=1
   opcache.memory_consumption=128
   opcache.max_accelerated_files=4000
   ```

2. **Pantau database:**
   ```sql
   SHOW PROCESSLIST;
   EXPLAIN SELECT * FROM video ORDER BY upload_date DESC;
   ```
   Tambahkan indeks bila perlu:
   ```sql
   ALTER TABLE video ADD INDEX idx_upload_date (upload_date);
   ALTER TABLE music ADD INDEX idx_upload_date (upload_date);
   ```

3. **Cek koneksi internet** untuk aset eksternal (bila memuat CDN seperti Google Fonts di file testing)

### ❌ CPU 100% saat Transcoding

**Penyebab:** transcoding HLS atau pembuatan sprite

**Solusi:**
1. Turunkan `FFMPEG_THREADS`:
   ```php
   protected const FFMPEG_THREADS = 4; // Dari 8
   ```
2. Batasi proses bersamaan (sudah diterapkan: maks 2)
3. Jadwalkan transcoding di luar jam sibuk lewat cron

### ❌ HDD/SSD penuh

**Pembersihan rutin:**
1. Admin Panel → **Database Sync Check** → bersihkan file orphan
2. Hapus file sementara:
   ```bash
   rm -rf /opt/lampp/htdocs/MEeL/temp/*
   ```
3. Bersihkan guest tidak aktif: Admin Panel → **Clean Inactive Guests**
4. Hapus antrean macet: Admin Panel → **Clean Stuck Queues**
5. Hapus file drive yang tidak perlu

> **Catatan "Database Sync Check":** baris *"{n} 256px thumbnail variants (X MB) kept — not orphans"* memang diharapkan. Setiap video punya dua file thumbnail: file asli (terdaftar di DB) dan varian 256px turunan `<stem>_sm.webp` yang sengaja tidak didaftarkan karena dipakai kartu grid. Jangan hapus manual lewat "Bersihkan SSD Thinkpad" — baris tersebut hanya informasional.

---

## Masalah Ikon

### ❌ Ikon Lucide tidak muncul

**Solusi:**
```html
<script src="/MEeL/assets/js/compatibilitas/lucide.js"></script>
<script>lucide.createIcons();</script>
```

### ❌ Ikon hilang setelah swap HTMX

**Gejala:** ikon ada saat halaman dimuat, tetapi begitu ada bagian yang di-swap di tempat — misalnya menekan like/dislike — ikon di area itu menghilang. Refresh mengembalikannya, lalu swap berikutnya menghilangkannya lagi. Tidak ada pesan di console.

**Penyebab:** ikon adalah elemen `<i data-lucide="...">` yang diganti Lucide dengan SVG. Penggantian hanya terjadi saat `lucide.createIcons()` berjalan. Server mengirim markup `<i data-lucide>` polos pada setiap fragmen swap, jadi harus ada yang merendernya lagi sesudahnya.

`assets/js/shared/htmx-lucide.js` melakukannya pada `htmx:afterOnLoad`. File itu mendaftarkan listener pada `document`, **bukan** `document.body` — sengaja. File dimuat di `<head>` pada beberapa halaman, dan saat itu `document.body` masih `null`; listener yang dipasang di `document.body` tidak akan pernah terpasang, dan setiap swap berikutnya diam-diam membiarkan ikon tidak ter-render.

**Cek:**
- `assets/js/shared/htmx-lucide.js` dimuat di halaman
- halaman tidak memuat salinan file itu sendiri
- di console: `typeof lucide` adalah `"object"` dan `lucide.createIcons` ada

### ❌ Emoji tidak muncul

**Penyebab:** Font emoji tidak terinstall di server

**Solusi:**
```bash
# Install noto-fonts
sudo apt install fonts-noto-color-emoji
# Restart Apache
sudo systemctl restart apache2
```

---

## Masalah Pencarian & Pratinjau Media

### ❌ "Pencarian semantik tidak muncul / embedding tidak aktif"

**Gejala:** panel "media terkait" tidak menampilkan hasil, atau `/search?semantic=1` tidak memakai hasil semantik.

**Penyebab & pengecekan:**
- Server embedding belum berjalan. Jalankan `./scripts/searchai.sh` untuk memakai backend tersimpan, atau `--gpu`/`--cpu` untuk override. Tanpa backend tersimpan, skrip membaca `AI_MODE`/`MEEL_AI_MODE`.
- `llama-server` tidak ditemukan: add-on AI bersifat opsional dan tidak dibundel. Jalankan `./install.sh --with-ai=auto` (Vulkan bila lolos validasi, selain itu CPU), `cpu`, atau `vulkan`; installer mengunduh build `b12774` dari `tools/llama/manifest.json`, memverifikasi SHA256, dan menyimpan backend ke `auth/settings.php`. Untuk memakai binary lain, set `MEEL_LLAMA_BIN=/path/ke/llama-server`.
- Muncul `no backends are loaded` saat memuat model: file runtime tidak lengkap. Pasang ulang add-on; `libggml-cpu-x64.so` harus ada di samping `llama-server`, termasuk pada mode Vulkan.
- Endpoint yang dipakai harus `http://127.0.0.1:8081/v1/embeddings` dengan model/alias `embeddinggemma-2`. Alias di server harus sama dengan nilai model yang dikonfigurasi untuk embedding teks maupun thumbnail.
- `--log` menjalankan server di background dan menulis `logs/<waktu>-searchai.log`; tanpa `--log`, output tetap tampil di terminal. `--stop` mematikan server yang berjalan (pakai tanpa `--cpu`/`--gpu`).
- Indeks belum terisi: jalankan indexer setelah server dan konfigurasi siap.
- "Hasil kosong" bukan otomatis berarti skor terlalu rendah: fallback pencarian kini tetap menampilkan peringkat tanpa ambang skor. Bila tetap kosong, periksa server, indeks, dan kata kunci (minimal 2 karakter), bukan hanya menaikkan ambang skor.

**Solusi:**
```bash
# Jalankan backend tersimpan, atau pilih mode untuk sesi ini
./scripts/searchai.sh --gpu
./scripts/searchai.sh --cpu

# Opsi: log ke logs/<waktu>-searchai.log, atau matikan server
./scripts/searchai.sh --gpu --log
./scripts/searchai.sh --stop

# Bangun/mutakhirkan indeks
php scripts/index-media-embeddings.php --type=all
php scripts/index-media-embeddings.php --type=thumbnail
```

### ❌ "Pratinjau video HLS tidak muncul / kontrol tidak tampil"

**Penyebab & perilaku yang diharapkan:**
- Hanya kartu video yang bersumber dari berkas `.m3u8` yang memiliki pratinjau. Pastikan halaman Koleksi Video memuat `assets/js/shared/media-preview.js` (cek Network/konsol browser bila berkas gagal dimuat).
- Desktop: pratinjau mulai setelah sekitar 400 ms saat kursor hover dengan presisi (`hover:hover`, `pointer:fine`) dan tanpa `prefers-reduced-motion`. Perangkat tanpa hover presisi atau dengan reduced-motion memakai tombol **Pratinjau**.
- Sentuh: gunakan tombol **Pratinjau** di kartu; tap area video saat kontrol tersembunyi untuk menampilkannya kembali.
- Kontrol memudar setelah 1800 ms dan tetap tampil saat bar seek atau slider volume digeser.
- Pratinjau berhenti ketika kartu keluar layar, kursor meninggalkan kartu, tautan Watch dibuka, `Esc` ditekan, tab tersembunyi, atau stream mengalami error. Ini perilaku normal. Bila stream error, periksa akses ke playlist `.m3u8` (lihat bagian Masalah HLS Streaming).

---

## Error Codes

### Kode Status HTTP

| Kode | Arti | Penyebab Umum |
|---|---|---|
| **401** | Unauthorized | Pengguna belum login |
| **403** | Forbidden | IP diblokir, user nonaktif, role tidak cukup |
| **404** | Not Found | Media tidak ada, file hilang |
| **500** | Internal Server Error | Error database, error PHP |
| **503** | Service Unavailable | HDD offline, server sibuk |

### Pesan Error Sistem

| Pesan | Arti | Solusi |
|---|---|---|
| "Storage Offline" | HDD eksternal belum di-mount | Cek `df -h` dan path di `helpers.php` |
| "Server is busy" | Antrean penuh (maks 2) | Tunggu atau bersihkan antrean macet |
| "Upload limit reached!" | Rate limit aktif | Tunggu 1 jam atau minta admin |
| "File too large!" | Melebihi kuota | Unggah file lebih kecil |
| "Duration too long!" | Melebihi batas durasi | Gunakan video lebih pendek |
| "Security Error" | File mencurigakan | Unggah file dengan format benar |

---

## FAQ

### T: Apakah MEeL bisa diakses dari internet?

**J:** Bisa, tetapi disarankan memakai Cloudflare Tunnel atau VPN. Jangan ekspos langsung tanpa HTTPS.

### Q: Bagaimana cara backup data?

**A:** Backup database + folder media:
```bash
mysqldump -u root -p MEeL > backup_meel.sql
tar -czf media_backup.tar.gz /media/[user]/MEeL/
```

Restore database:
```bash
mysql -u root -p MEeL < backup_meel.sql
```

### T: Kenapa thumbnail video tidak muncul?

**J:** Thumbnail dibuat otomatis dari frame ke-5 video. Pastikan FFmpeg terpasang.

### T: Format musik apa saja yang didukung?

**J:** MP3, OGG/Opus, M4A/AAC, FLAC, WAV. Semua akan ditranskode ke Opus/OGG.

### T: Bagaimana cara menambah admin?

**J:** Daftarkan user biasa, lalu ubah role di database:
```sql
UPDATE users SET role = 'admin', is_active = 1 WHERE id = [user_id];
```

### T: Bisakah saya streaming video 4K?

**J:** Secara teknis bisa, tetapi bandwidth dan storage menjadi faktor pembatas. 1080p disarankan.

### T: Kenapa sesi guest tidak valid?

**J:** Guest dibuat otomatis saat akses pertama. Jika ada masalah, hapus guest tidak aktif lewat Admin Panel.

---

## Advanced Upload & Antrean

Panduan troubleshooting untuk unduhan yt-dlp dan pemrosesan antrean background.

### Gejala Umum & Masalah

Advanced Upload memakai library CLI `yt-dlp` dipadukan dengan wrapper PHP async untuk mengunduh media dari URL eksternal (YouTube, NicoNico, TikTok, dll.) dan mentranskodenya otomatis. Masalah biasanya tampak sebagai status antrean macet di `"processing"` atau notifikasi **"Server is busy"** padahal tidak ada proses aktif.

---

### Manajemen Antrean

- **Lihat antrean download:** `mysql -u root -p MEeL -e "SELECT * FROM upload_queue WHERE status='processing' ORDER BY id DESC;"`
- **Batalkan entri antrean:** `mysql -u root -p MEeL -e "DELETE FROM upload_queue WHERE id=123;"`
- **Prioritaskan entri antrean:** edit `modules/transcoder/DownloadService.php` dan sesuaikan urutan pemrosesan di `buildDownloadContext()`.
- **Debug download yang gagal:** cek `/tmp/ytdlp_error.log`, lalu jalankan `tools/yt-dlp/yt-dlp --cookies temp/cookies.txt "URL_VIDEO"` secara manual.

### Masalah 1: Antrean Macet / Server Sibuk

Sistem membatasi maksimal **2 proses download/transcode simultan** agar CPU stabil. Jika proses terputus tak terduga (mis. koneksi hilang atau server crash mendadak), status antrean di database tetap macet di `"processing"`.

#### Solusi A — Via Admin Panel (Disarankan)

1. Login sebagai **Admin**.
2. Buka **Admin Dashboard** (`admin/index.php`).
3. Gulir ke bagian **Active Background Tasks**.
4. Klik **Clean Stuck Queues** (membersihkan tugas yang macet lebih dari 30 menit).
5. Atau klik ikon **Force Stop** (×) pada tugas macet tertentu.

#### Solusi B — Via Database (SQL Manual)

Jalankan SQL berikut lewat phpMyAdmin atau MySQL Client untuk mereset antrean:
```sql
-- Hapus antrean yang macet
DELETE FROM `upload_queue`
WHERE `status` = 'processing';
```

#### Solusi C — Matikan Proses di Level OS (Linux)

Jika proses FFmpeg atau yt-dlp masih berjalan di background dan memakan CPU:
```bash
# Cek proses aktif
ps aux | grep -E "yt-dlp|ffmpeg"

# Paksa matikan semua proses download/transcode
sudo killall -9 yt-dlp
sudo killall -9 ffmpeg
```

---

### Masalah 2: Download Macet di 0%

**Penyebab:**
1. **yt-dlp tidak ditemukan**: cek instalasi
2. **Tidak ada koneksi internet**: verifikasi jaringan
3. **URL diblokir**: cek apakah URL bisa diakses
4. **Cookies kedaluwarsa**: ekspor ulang cookies.txt

**Solusi:**
```bash
# Verifikasi yt-dlp
yt-dlp --version

# Tes URL langsung
yt-dlp --simulate "https://www.youtube.com/watch?v=..."
```

---

### Masalah 3: Download Selesai tetapi File Tidak Ditemukan

**Penyebab:**
- Pemilihan format salah
- FFmpeg tidak terpasang atau terlalu lama
- Ruang disk penuh

**Solusi:**
```bash
# Cek FFmpeg
ffmpeg -version

# Cek ruang disk
df -h

# Bersihkan direktori temp
rm -rf /opt/lampp/htdocs/MEeL/temp/*
```

---

### Masalah 4: Masalah YouTube & Platform Tertentu

#### ❌ "Video ini tidak tersedia" / Video private

**Solusi:**
- Pastikan Anda login ke YouTube di browser sebelum mengekspor cookies
- Cek apakah video terkunci region
- Sebagian video private/usia tertentu mungkin tidak bisa diunduh

#### ❌ "Sign in to confirm your age"

**Solusi:**
Ekspor cookies setelah login ke akun YouTube yang sudah verifikasi usia.

#### ❌ Konten terkena geo-restriction

**Workaround:**
- Gunakan VPN di negara target
- Gunakan pengaturan proxy dengan yt-dlp

---

### Force Reset Semua Antrean

```bash
# Via MySQL
mysql -u root -p -e "UPDATE MEeL.upload_queue SET status='failed' WHERE status='processing';"
mysql -u root -p -e "UPDATE MEeL.transcode_queue SET status='failed' WHERE status='processing';"
```

### Matikan Proses Manual

```bash
# Cari dan matikan proses yang macet
ps aux | grep -E 'yt-dlp|ffmpeg' | grep -v grep
sudo kill -9 [PID]
```

---
