# ⚙️ Konfigurasi MEeL

Panduan referensi untuk semua file konfigurasi dan parameter di MEeL-HUB.

---

## Daftar Isi

- [File Konfigurasi Utama](#file-konfigurasi-utama)
- [Database (`auth/settings.php`)](#database-authsettingsphp)
- [Pencarian semantik media](#pencarian-semantik-media)
  - [Pencarian berdasarkan thumbnail video](#pencarian-berdasarkan-thumbnail-video)
- [Session & Security](#session--security)
- [Media Storage Paths (TERPUSAT)](#media-storage-paths-terpusat)
- [Transcoder Configuration](#transcoder-configuration)
- [Uploader Configuration](#uploader-configuration)
- [System Configuration](#system-configuration)
- [Cookies & yt-dlp Authentication](#cookies--yt-dlp-authentication)
- [Daftar Define & Flag Fitur](#daftar-define--flag-fitur)
- [Environment Variables](#environment-variables)
- [Rate Limiting](#rate-limiting)

---

## File Konfigurasi Utama

| File | Tujuan | Variabel Kunci |
|---|---|---|
| `auth/config.php` | Entry point: bootstrap, session, CSRF, headers | (hanya logic init) |
| `auth/settings.php` | **Data murni**: DB credentials + **path terpusat** | `$server`, `$username`, `$password`, `$db`, `MEEL_HDD_*` |
| `auth/config.example.php` | Template entry point (copy ke config.php) | Sama dengan config.php |
| `auth/settings.example.php` | Template data konfigurasi (copy ke settings.php) | Sama dengan settings.php |
| `database/schema.sql` | Skema database standalone | — |
| `modules/core/TranscoderBase.php` | FFmpeg, yt-dlp, CPU threads | `FFMPEG_THREADS`, `DOWNLOAD_TIMEOUT`, `TRANSCODE_AUDIO_TIMEOUT` |
| `modules/core/Uploader.php` | Upload paths, FFmpeg | `$ffmpeg_bin`, `$ffprobe_bin` |
| `modules/core/helpers.php` | **Shim** — me-require `helpers/main.php` + `modules/auth/loader.php` (backward-compat) | — |
| `modules/core/helpers/*.php` | Utilitas per domain (main, storage, upload, audio, url) | `dir_size()`, `check_disk_space()`, `get_audio_mime_type()`, `resolve_binary()`, `log_drive_operation()`, `meel_serve_media_file()`, `meel_handle_upload()` |
| `modules/auth/helpers/user.php` | Helper user & role | `get_user_role()`, `get_user_usage()`, `invalidate_user_role_cache()` |
| `modules/core/System.php` | Queue management | Rate limit constants |
| `modules/core/GarbageCollector.php` | Auto-cleanup temp files + guest + chess rooms + rate limit | `STALE_SECONDS`, `GUEST_STALE_HOURS`, `ROOM_LOBBY_STALE_HOURS`, `ROOM_GAME_STALE_HOURS`, `CHESS_CLEANUP_INTERVAL` |
| `modules/auth/RateLimiter.php` | File-based API rate limiter | Per-endpoint limits (30 likes/min, 10 comments/min, dll.) |
| `modules/core/japanese.php` | Pemrosesan teks Jepang (MeCab + transliterasi) | `getRomajiName()`, `analyzeJapaneseText()` |
| `modules/core/activity_logger.php` | Activity logging, IP banning, session kick | `get_real_ip()`, `log_activity()`, `validate_and_format_ip()` |
| `modules/core/helpers/upload.php` | Helper upload/file (sanitasi, reserve nama unik, validasi codec, ffmpeg, handler upload terpusat) | `meel_sanitize_upload_filename()`, `meel_reserve_unique_filename()`, `meel_validate_video_codec()`, `meel_validate_audio_codec()`, `meel_handle_upload()` |
| `modules/core/helpers/storage.php` | Helper storage media/Drive + penyajian media | `meel_media_base_path()`, `meel_drive_base_path()`, `meel_storage_ready()`, `meel_storage_guard()`, `meel_serve_media_file()`, `meel_write_cache_file()` |
| `modules/core/helpers/storage_media_urls.php` | URL cache-busting thumbnail/gambar profil | `video_thumbnail_url()`, `music_thumbnail_url()`, `book_thumbnail_url()`, `meel_profile_image_url()` |
| `modules/core/bootstrap.php` | Bootstrap (env detection, error reporting, timezone) | `MEEL_ENV`, log error config |
| `modules/core/base_url.php` | Perhitungan base URL terpusat (`meel_base_url_path()`) | `MEEL_BASE_URL` (via `bootstrap.php`/`config.php`) |
| `modules/transcoder/FfmpegUtils.php` | **Trait** utilitas FFmpeg | `resolveBinary()`, `probeDuration()`, `generateSpriteAndVTT()` |
| `modules/autoload.php` | Class-map autoloader | Daftar direktori yang di-scan |
| `modules/core/SwPrecache.php` | Generator precache PWA (service worker) | `baseAssets()`, `moduleAssets()`, `all()`, `version()` |
| `sw.js.php` | Generator service worker dinamis (disajikan sebagai `/sw.js`) | `SW_VERSION`, `PRECACHE_URLS` (otomatis) |
| `database/migrate.php` | Database migration (sync ke skema terbaru) | FULLTEXT index, FK, UNIQUE KEY, MFA, MEeLCoin, index comments, interactions, user_notifications |

---

## Database (`auth/settings.php`)

### Koneksi Database

Kredensial database berada di **`auth/settings.php`** (data murni). `auth/config.php` me-require-nya lalu membuat koneksi:

```php
// File: auth/settings.php — bisa diambil dari settings.example.php

$server   = "localhost";   // Host database
$username = "root";        // Username database
$password = "";            // Password database
$db       = "MEeL";        // Nama database

// auth/config.php — entry point membuat koneksi:
$conn = new mysqli($server, $username, $password, $db);
$conn->set_charset('utf8mb4'); // charset koneksi dipaksa utf8mb4
```

### Error Handling

Jika kredensial database kosong, sistem akan menampilkan pesan error edukatif:

```
[MEeL SYSTEM ERROR]
Wah, tampaknya kamu terlalu terburu-buru!
Kamu belum mengisi konfigurasi database di file 'auth/config.php'.
```

---

## Pencarian semantik media

Fitur opsional ini menampilkan **media terkait** (video maupun musik) jika pencarian kata kunci tidak menemukan hasil. Hasil diurutkan dari yang paling mirip sampai habis, tanpa batas lima item. Model memproses judul dan deskripsi item serta kueri pencarian. Pencarian kata kunci tetap bisa dipakai saat model sedang offline.

Indeks disimpan di **satu tabel**, `media_embeddings`, untuk video dan musik. Satu baris hanya boleh mengisi `video_id` **atau** `music_id` (bukan keduanya). Tabel lama `video_embeddings` tidak dipakai lagi: migrasi v11 membuangnya dan indeks dibangun ulang dari awal.

Beranda HUB meneruskan pencarian ke halaman `/search` (form GET dengan parameter `q`, serta `semantic=1` saat model tersedia). Halaman `/search` menggabungkan hasil video dan musik dalam **satu urutan relevansi**: kecocokan kata kunci ditampilkan lebih dulu; bila tidak ada hasil kata kunci sama sekali dan indeks siap, hasil semantik dipakai sebagai pengganti. Parameter `q` adalah kata kunci (minimal 2 karakter), `offset` menggeser halaman hasil, dan `partial=1` mengembalikan hanya potongan kartu tanpa layout halaman. Baik panel "media terkait" maupun `/search` tidak membatasi lima item. Semua fallback semantik bawaan kini menampilkan peringkat relevansi lengkap tanpa ambang skor, sehingga kueri yang tidak cocok kata kunci tetap menampilkan konten terdekat, bukan halaman kosong. `/search` menggabungkan kedua jenis dalam satu urutan relevansi dan menampilkan 30 kartu per halaman dari seluruh hasil yang cocok; gulir lanjutan memuat batch berikutnya tanpa mengubah urutan. Model embedding hanya dipanggil bila hasil kata kunci kosong untuk kedua jenis; bucket rate limit `semantic_unified` = 12 permintaan per 60 detik. Endpoint `api/unified-search` tetap tersedia sebagai API terpisah.

Satu instance `llama-server` melayani **embedding teks dan thumbnail** dari model yang sama pada port 8081. Tidak ada server kedua. Cara paling singkat untuk menjalankannya:

```bash
./scripts/searchai.sh --gpu           # Vulkan / iGPU (disarankan)
./scripts/searchai.sh --cpu           # fallback CPU
./scripts/searchai.sh --gpu --log     # tulis log ke logs/<waktu>-searchai.log
./scripts/searchai.sh --stop          # matikan server yang berjalan
```

Tanpa mode eksplisit, skrip memakai env `MEEL_AI_MODE`/`AI_MODE`, lalu fallback ke `MEEL_AI_MODE` dan `MEEL_AI_DEVICE` dari `auth/settings.php` (hasil installer). Tanpa `--log`, skrip menjalankan server di **foreground** sehingga outputnya tetap tampil di terminal (tekan Ctrl+C atau pakai `--stop` untuk menghentikan). Dengan `--log`, server jalan di background dan log ditulis ke `logs/<waktu>-searchai.log`. Bila mode lain sudah berjalan, skrip meminta konfirmasi, misalnya `GPU sudah berjalan, ingin matikan dan beralih ke CPU? [y/N]` — jawab `y` untuk beralih atau `n` untuk membatalkan. `--stop` harus dipakai tanpa `--cpu`/`--gpu`. Perintah manual di bawah setara dengan skrip tersebut.

> 🧠 `llama-server` adalah **add-on opsional**, tidak dibundel di ZIP. Pasang dengan `./install.sh --with-ai=auto|cpu|vulkan`; installer membaca `tools/llama/manifest.json` (llama.cpp `b12774`, SHA256 dipin), memvalidasi perangkat, dan hanya menyimpan file runtime. Mode `auto` memilih Vulkan hanya bila perangkat lolos uji; mode `cpu` tidak mengunduh komponen Vulkan. Untuk memakai binary lain, set `MEEL_LLAMA_BIN=/path/ke/llama-server`. `MEEL_AI_MODE` berisi backend hasil validasi (`cpu`/`vulkan`/`none`) dan `MEEL_AI_DEVICE` berisi perangkat Vulkan terpilih, misalnya `Vulkan0`. `searchai.sh` tidak mematok ICD vendor; Vulkan loader memakai driver yang terpasang dan perangkat tersimpan divalidasi ulang saat start. Set `MEEL_AI_DEVICE=VulkanN` untuk memilih perangkat secara eksplisit, atau `--cpu`/`--gpu` untuk override mode sesaat.

1. Unduh GGUF teks `embeddinggemma-2-Q8_0.gguf` dan MMProj `mmproj-embeddinggemma-2-Q8_0.gguf` dari [ggml-org/embeddinggemma-2-GGUF](https://huggingface.co/ggml-org/embeddinggemma-2-GGUF), lalu jalankan satu instance:

   ```bash
   ./tools/llama-vulkan/llama-b12774/llama-server \
     -m assets/models/search/embeddinggemma-2-Q8_0.gguf \
     --mmproj assets/models/search/mmproj-embeddinggemma-2-Q8_0.gguf \
     --embeddings --pooling mean \
     --host 127.0.0.1 --port 8081 --alias embeddinggemma-2 --parallel 1 \
     --ctx-size 4096 --batch-size 4096 --ubatch-size 4096 \
     -ngl 99 --mmproj-offload --device Vulkan0
   ```

   Ganti atau hapus `--device Vulkan0` sesuai daftar `llama-server --list-devices`. Tidak perlu mematok ICD Intel; loader memilih driver yang terpasang. `-ngl 99` memindahkan layer model teks ke Vulkan dan `--mmproj-offload` melakukan hal yang sama untuk proyektor vision, sehingga beban CPU tetap rendah. Binary Vulkan ada di `tools/llama-vulkan/llama-b12774/`. Bila Vulkan tidak tersedia, pakai binary CPU di `tools/llama/llama-b12774/llama-server` dengan argumen sama tanpa `-ngl`/`--mmproj-offload`.

   **`--alias` harus sama persis** dengan nilai define `MEEL_EMBEDDING_MODEL` **dan** `MEEL_THUMBNAIL_EMBEDDING_MODEL`. Kedua URL memakai endpoint yang sama: `http://127.0.0.1:8081/v1/embeddings`.

2. Tambahkan pengaturan ini ke `auth/settings.php` (tanpa API key untuk server lokal):

   ```php
   define('MEEL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
   define('MEEL_EMBEDDING_MODEL', 'embeddinggemma-2');
   define('MEEL_EMBEDDING_MIN_SCORE', 0.67);

   define('MEEL_THUMBNAIL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
   define('MEEL_THUMBNAIL_EMBEDDING_MODEL', 'embeddinggemma-2');
   define('MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE', 0.70);
   ```

   `auth/settings.example.php` hanya template: semua define di atas dikomentari dan berkas itu tidak dipakai saat runtime. `auth/settings.php` adalah berkas lokal (di-gitignore) tempat Anda menulis nilai sebenarnya. **Jangan commit atau membagikan `settings.php`** karena bisa berisi kredensial.

   Untuk server di host lain, gunakan jaringan privat; bila endpoint memakai `--api-key`, tambahkan `MEEL_EMBEDDING_API_KEY` / `MEEL_THUMBNAIL_EMBEDDING_API_KEY` dan gunakan HTTPS. `MEEL_EMBEDDING_MIN_SCORE` dan `MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE` (masih `0.67` / `0.70` bila dipanggil eksplisit) tidak menyaring fallback pencarian bawaan; fallback selalu memakai `0.0` agar kueri dengan skor rendah tidak menghasilkan halaman kosong. Set `MEEL_EMBEDDING_OUTPUT_DIMENSIONS` (atau `MEEL_THUMBNAIL_EMBEDDING_OUTPUT_DIMENSIONS`) **hanya bila** endpoint mengembalikan panjang vektor yang bukan nilai default.

   Variabel lingkungan `MEEL_EMBEDDING_CONCURRENCY` mengatur jumlah worker saat mengindeks (default `4`, maksimal `16`; nilai di atas batas dibatasi menjadi `16`). Nilai bisa diset dari shell sebelum menjalankan skrip, atau dengan `putenv('MEEL_EMBEDDING_CONCURRENCY=8');` di `auth/settings.php`.

   ```bash
   export MEEL_EMBEDDING_CONCURRENCY=8
   ```

3. Jalankan migrasi dan pengisian indeks dari direktori MEeL, menggunakan PHP yang memiliki ekstensi `mysqli`, `mbstring`, dan `curl`:

   ```bash
   php database/migrate.php
   php scripts/index-media-embeddings.php --type=all
   php scripts/index-media-embeddings.php --type=thumbnail
   ```

   `--type=all` mengindeks video dan musik sekaligus; gunakan `--type=video` atau `--type=music` bila hanya ingin satu jenis; `--type=thumbnail` mengindeks thumbnail video. Jadwalkan **kedua** perintah indeks tiap 15 menit lewat cron. Upload dari form upload biasa maupun `upload_advanced.php` juga langsung mengindeks item baru setelah baris database-nya tersimpan (teks, plus thumbnail untuk video). Bila server embedding tidak dapat dijangkau atau belum dikonfigurasi, upload tetap berhasil dan cron akan melengkapi vektor kemudian; kegagalan indeks hanya dicatat di log, tidak dijadikan galat upload. Skrip hanya meminta vektor untuk item baru, item yang metadata-nya berubah, atau versi model baru. Bila GGUF atau MMProj diganti, ganti `--alias` di server **dan** nilai `MEEL_EMBEDDING_MODEL` / `MEEL_THUMBNAIL_EMBEDDING_MODEL`, lalu indeks ulang supaya vektor dibangun dari model yang sama. Model dan vektor disimpan di mesin yang Anda kelola. Hapus definisi `MEEL_EMBEDDING_URL` untuk mematikan fitur.

### Pencarian berdasarkan thumbnail video

Thumbnail dinormalkan menjadi JPEG 384px lalu dikirim ke endpoint yang **sama**
(`http://127.0.0.1:8081/v1/embeddings`) dengan payload gambar `image_url`:

```json
{
  "model": "embeddinggemma-2",
  "input": [{ "content": [
    { "type": "image_url", "image_url": { "url": "data:image/jpeg;base64,..." } }
  ]}]
}
```

Nilai `model` pada permintaan itu harus sama persis dengan
`MEEL_THUMBNAIL_EMBEDDING_MODEL` (yaitu `--alias` dari `llama-server`).

Indexer memerlukan ekstensi PHP **cURL** dan **GD**. GD dipakai untuk membaca JPEG,
PNG, atau WebP dan menormalkannya menjadi JPEG 384px; cURL dipakai untuk mengirim
gambar dan kueri ke endpoint. Jalankan migrasi dan indeks seperti langkah 3 di atas
(`php database/migrate.php` lalu `php scripts/index-media-embeddings.php --type=thumbnail`),
diulang tiap 15 menit lewat cron untuk menyinkronkan thumbnail baru, berubah, atau
hilang.

Bila indexer berhenti dengan pesan
`Isi MEEL_THUMBNAIL_EMBEDDING_URL dan MEEL_THUMBNAIL_EMBEDDING_MODEL di auth/settings.php. Pastikan PHP cURL aktif.`,
artinya salah satu define belum ada/kosong, URL atau model tidak valid, atau
ekstensi cURL tidak aktif. Pesan
`PHP GD diperlukan untuk mengindeks thumbnail.` berarti ekstensi GD belum aktif.
Keduanya adalah masalah konfigurasi lokal, bukan kerusakan data.

Pencarian kata kunci tetap diutamakan. Pencarian video di halaman koleksi/watch
mencoba maksimal lima kecocokan thumbnail hanya bila tidak ada vektor teks yang
terpakai, dan thumbnails itu diurutkan tanpa ambang skor. Di halaman pencarian
HUB, bila skor teks terbaik berada di bawah `MEEL_EMBEDDING_MIN_SCORE` (awal
`0.67`), maksimal lima kecocokan thumbnail dapat menggantikan daftar teks. Hasil
visual ini diberi label **Cocok dari thumbnail**. Atur
`MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE` (awal `0.70`) untuk menyetel fallback HUB
tersebut setelah menguji koleksi sendiri.

---

## Session & Security

Konfigurasi session, proteksi CSRF, dan header keamanan didokumentasikan di **[Panduan Keamanan](security.md#session-management)**.

### Trusted Proxy (`MEEL_TRUST_PROXY_HEADERS`)

**File:** `auth/settings.example.php` (dan `auth/settings.php`)

```php
// false = (default, aman) hanya pakai REMOTE_ADDR
// true  = percaya header proxy (hanya jika di belakang proxy terpercaya)
define('MEEL_TRUST_PROXY_HEADERS', false);
```

Header `HTTP_X_FORWARDED_FOR` / `HTTP_CF_CONNECTING_IP` hanya boleh dipercaya
jika request benar-benar lewat proxy/CDN yang Anda kendalikan (Cloudflare,
Nginx reverse proxy). Jika diset `true` padahal server diakses langsung,
attacker bisa memalsukan IP untuk mem-bypass IP-ban atau membanjiri activity log.

**Allowlist `MEEL_TRUSTED_PROXIES`** (nilai default `['127.0.0.1', '::1']`):
header proxy hanya dipercaya bila `REMOTE_ADDR` ada di daftar ini. Resolusi IP
terpusat di `modules/core/proxy.php` — `CF-Connecting-IP` → `X-Forwarded-For`
kanan-ke-kiri (Cloudflare menaruh IP klien asli di ujung kanan; entri yang
terpercaya dilewati) → fallback `REMOTE_ADDR`. Tanpa allowlist, siapa pun bisa
mengirim `X-Forwarded-For: 127.0.0.1` untuk bypass rate-limit login, lockout
MFA, dan IP-ban. `proxy.php` tanpa side-effect — aman di-require dari
bootstrap, logger, maupun test.

### Host Tepercaya (`MEEL_CANONICAL_HOST` + `MEEL_TRUSTED_HOSTS`)

**File:** `auth/settings.example.php` (dan `auth/settings.php`)

```php
// Host produksi Anda, TANPA port dan tanpa skema.
// Kosong = hanya host loopback yang dipercaya.
define('MEEL_CANONICAL_HOST', 'meel.my.id');

// Host tambahan yang boleh jadi target tombol "kembali" (tanpa skema & port).
// Dipisah dari MEEL_CANONICAL_HOST supaya satu host produksi tidak
// memblokir akses lewat IP LAN atau alias domain.
define('MEEL_TRUSTED_HOSTS', 'localhost,127.0.0.1,::1');
```

Kedua konstanta ini dipakai `meel_trusted_hosts()` di
`modules/core/helpers/url.php`, yang jadi dasar keputusan
`meel_same_origin_referer()` apakah `HTTP_REFERER` boleh dipakai sebagai
tombol "kembali".

**Host yang dipercaya:**

| Sumber | Contoh | Keterangan |
|---|---|---|
| `MEEL_CANONICAL_HOST` | `meel.my.id` | Host produksi |
| Host loopback (baku) | `localhost`, `127.0.0.1`, `::1` | Selalu dipercaya |
| `MEEL_TRUSTED_HOSTS` | `192.168.1.5, meel.local` | Host tambahan, opsional |

Host loopback selalu dipercaya tanpa perlu konfigurasi: loopback hanya
menunjuk ke mesin sendiri, jadi tidak pernah bisa dipakai mengarahkan
pengguna ke situs penyerang. Konsekuensinya, tombol "kembali" tetap jalan
di instalasi lokal yang diakses lewat `localhost` — hal yang mustahil
ketika hanya ada satu host kanonis.

Kenapa tidak memakai `HTTP_HOST` saja: pada vhost default Apache, `HTTP_HOST`
adalah header yang dikirim klien. Kalau pembandingannya memakainya, penyerang
dengan `Host: evil.com` + `Referer: https://evil.com/` lolos sebagai "same
origin" — itu open redirect. Karena itu `HTTP_HOST` **tidak pernah** dipakai
sebagai allowlist.

Helper ini menolak: host berbeda, skema selain http/https, URL protocol-relative
(`//evil.com`), serta trik `evil.meel.my.id` dan `meel.my.id.evil.com`.
Port diabaikan saat perbandingan — host yang sama dengan port berbeda tetap
satu situs.

Semua halaman yang memakai tombol kembali memakai helper yang sama:
`introduction.php`, `err/index.php`, `music/playlist_action.php`,
`profile/notification.php`, `profile/index.php`, `auth_back_url()` (dipakai
`auth/login.php` dan `auth/register.php`), `safe_comment_back_url()` (di
`controllers/api/delete_comment.php`), dan `meel_back_url()`. Kalau tidak ada
referer yang sah, semua tautan kembali jatuh ke default — gagal aman, bukan
membuka celah.

> **Perhatian:** jangan menambahkan `MEEL_TRUSTED_HOSTS` berisi host milik
> pihak ketiga. Host yang tercantum di sini boleh jadi tujuan redirect, jadi
> situs yang memakai domain itu bisa mengarahkan pengguna ke sana. Tambahkan
> hanya host milik Anda sendiri.

### Batas Unduhan (`MEEL_MAX_DOWNLOAD_*`)

**File:** `modules/core/helpers/upload.php`

```php
define('MEEL_MAX_DOWNLOAD_BYTES', 2 * 1024 * 1024 * 1024); // 2 GB
define('MEEL_MAX_DOWNLOAD_SECONDS', 7200);                 // 2 jam
```

Diterapkan sebagai `--max-filesize` dan `--match-filter "duration < N"` pada
perintah yt-dlp, lalu diperiksa ulang dari metadata sebelum unduhan dimulai
(`DownloadService::assertWithinDownloadLimits`). Tanpa ini, satu URL dengan
aliran 1080p yang panjang menulis ke staging `/dev/shm` tanpa batas.

### Antrean Paralel (`MEEL_MAX_CONCURRENT_QUEUES`)

**File:** `modules/core/System.php`

Jumlah job transcode yang boleh berjalan bersamaan (default 2). Diambil dengan
`System::maxConcurrentQueues()`.

Klaim slot memakai `GET_LOCK()` MySQL sehingga pemeriksaan "server sibuk" dan
INSERT baris `processing` terjadi dalam satu transaksi Advisory Lock — bukan
`COUNT(*)` bebas yang bisa diloloskan oleh permintaan bersamaan. Batas diatur
`System::MAX_CONCURRENT_QUEUES`.

### Charset Koneksi (`utf8mb4`)

```php
// auth/config.php & auth/config.example.php
$conn->set_charset('utf8mb4');
```

Koneksi MySQL dipaksa `utf8mb4` agar cocok dengan schema — emoji, aksara
Jepang, dan teks multibyte tersimpan/terbaca dengan benar.

Proteksi CSRF dan pengecekan timeout session didokumentasikan di **[Panduan Keamanan](security.md#csrf-protection)**.

### Transliterator (Romaji Conversion)

```php
function getRomajiName($text) {
    $rule = "Any-Latin; NFD; [:Nonspacing Mark:] Remove; NFC; Latin-ASCII; Any-Lower;";
    $transliterator = Transliterator::create($rule);
    $text = $transliterator->transliterate($text);
    $clean = preg_replace('/[^a-z0-9\-]/u', '-', $text);
    $clean = preg_replace('/-+/', '-', trim($clean, '-'));
    return $clean ?: 'untitled-media';
}
```

> ⚠️ Fungsi ini membutuhkan ekstensi PHP `intl`.

### Rate Limit Drive (`drive_files`)

Tabel `drive_files` menyimpan satu baris per unggahan drive, dan
`System::checkRateLimit('drive_files')` menghitung baris tersebut untuk
menerapkan batas 10 file/jam per pengguna.

Kalau tabel ini kosong — misalnya instalasi lama yang belum pernah mencatat —
`num_rows` selalu 0 sehingga batasnya tidak pernah aktif. `DriveStorage` kini
menulis baris itu setiap unggahan berhasil (`recordUpload()`), jadi penghitungnya
punya data.

### Antrean Hapus Tertunda (`pending_delete.json`)

Berkas `temp/pending_delete.json` berisi path yang akan dihapus setelah 30 menit.
`cleanupPendingDeletions()` hanya menghapus path yang `realpath()`-nya berada
di dalam salah satu root media (video/music/books) atau drive base. Path di luar
root dicatat ke `php_error.log` lalu dilewati.

Antrean ini berada di `temp/` yang world-writable, jadi tanpa cek containment
user lokal bisa menjadwalkan penghapusan file atau direktori mana pun sebagai user
web.

### Batas Ekspor Admin

`AdminActivityRepository::fetchAll()` dan `AdminUploadQueueRepository::fetchAll()`
menerima batas baris (default 50.000). Pratinjau 15 baris memakai
`countFiltered()` + `fetchPage(15, 0)` — bukan memuat seluruh tabel filter dulu.

---

## Media Storage Paths (TERPUSAT)

Semua path penyimpanan media **terpusat** di `auth/settings.php` melalui konstanta `MEEL_HDD_*`. Cukup ubah **satu baris** untuk memindahkan lokasi penyimpanan.

### Konfigurasi Path Utama

```php
// File: auth/settings.php — ★ Cukup ubah MEEL_HDD_BASE, sisanya otomatis
define('MEEL_HDD_BASE', '/media/[user]/MEeL/media');

// Path turunan (otomatis mengikuti MEEL_HDD_BASE)
define('MEEL_HDD_VIDEO_UPLOAD', MEEL_HDD_BASE . '/video/upload/');
define('MEEL_HDD_VIDEO_DIR',    MEEL_HDD_VIDEO_UPLOAD . 'video/');
define('MEEL_HDD_THUMB_DIR',    MEEL_HDD_VIDEO_UPLOAD . 'thumbnail/');
define('MEEL_HDD_MUSIC_UPLOAD', MEEL_HDD_BASE . '/music/upload/');
define('MEEL_HDD_BOOKS_UPLOAD', MEEL_HDD_BASE . '/books/upload/');
define('MEEL_HDD_DRIVE',        MEEL_HDD_BASE . '/drive/');
```

### Cara Mengubah

1. Tentukan path mount HDD Anda: `df -h` atau `lsblk`
2. Edit `auth/settings.php`:
   ```php
   define('MEEL_HDD_BASE', '/media/[username]/MEeL/media');
   ```
3. Selesai! Semua modul (video, music, books, drive) otomatis menggunakan path baru.

### Konfigurasi X-Sendfile (Akselerasi Streaming)

> Tersedia di: `auth/settings.php`

```php
define('MEEL_USE_XSENDFILE', false);
```

X-Sendfile mempercepat streaming file besar seperti FLAC (33MB+) dengan
membiarkan Apache mengirim file langsung dari disk (zero-copy), tanpa PHP
membaca file sama sekali.

**Endpoint yang mendukung X-Sendfile** (semuanya lewat helper `meel_xsendfile_*`
di `modules/core/helpers/storage.php`):

| Endpoint | Module |
|---|---|
| `video/stream.php` (termasuk rewrite `/video/upload/...`) | Video |
| `music/stream.php`, `music/file.php` (termasuk rewrite `/music/upload/...`) | Music |
| `books/file.php` (termasuk rewrite `/books/upload/...`) | Books |
| `drive/stream.php`, `drive/download.php` | Drive |
| `controllers/api/pdf.php` (viewer PDF) | Books |
| `controllers/api/download_transcode.php` | Music (transcode) |

**Perilaku aman (fallback otomatis):** aplikasi hanya mengirim header
`X-Sendfile` jika **keempatnya** terpenuhi: (1) `MEEL_USE_XSENDFILE === true`,
(2) modul `mod_xsendfile` benar-benar terpasang di Apache, (3) file berada
di salah satu `XSendFilePath` yang terbaca dari konfigurasi Apache, dan (4)
direktif `XSendFile on` berlaku untuk request tersebut — nilai `XSendFile
on|off` dibaca dari file konfigurasi Apache **dan** dari `.htaccess` sepanjang
jalur URL/direktori skrip (yang paling spesifik menang; tidak adanya direktif
dianggap `off`, sama seperti default `mod_xsendfile`). Jika salah satu syarat
gagal, endpoint otomatis kembali ke streaming PHP (chunking) — respons tetap
valid, tidak pernah kosong/404.

**Catatan Range:** saat X-Sendfile aktif, PHP **tidak** mengirim status `206`
sendiri (mod_xsendfile hanya jalan pada status `200`); `Range`/`Content-Range`
dan `416` dihitung oleh Apache. `XSendFileUnescape On` (default) men-decode
`%XX` pada header, jadi nama file ber-% otomatis di-escape oleh aplikasi.

**Dampak performa berdasarkan hasil tes (FLAC 33MB):**

| Metrik | Tanpa X-Sendfile (PHP chunking) | Dengan X-Sendfile |
|---|---|---|
| Full file 33MB | 0.020 detik | ~0.010 detik (2x lebih cepat) |
| Range request 256KB | 0.011 detik | ~0.003 detik (3x lebih cepat) |
| RAM server per request | ~33MB | 0 bytes |
| PHP process blocking | Ya, sampai stream selesai | Tidak, langsung exit |

**Cara aktivasi:** Lihat panduan di [`installation.md`](installation.md) bagian "Aktifkan mod_xsendfile".

### Contoh untuk Berbagai Skenario

| Skenario | Nilai `MEEL_HDD_BASE` |
|---|---|
| HDD eksternal | `/media/username/MEeL/media` |
| Lokal SSD | `/var/www/meel-storage/media` |
| Development (fallback) | `__DIR__ . '/../storage/media'` |
| Docker volume | `/data/media` |

### ⚠️ Penting

Jika `MEEL_HDD_BASE` tidak sesuai dengan mount point, halaman maintenance `err/?code=maintance` (HTTP 503) dapat ditampilkan.

### Struktur Direktori Media

```
/media/[user]/MEeL/media/
├── video/
│   ├── upload/
│   │   ├── video/
│   │   │   ├── [folder_name]/
│   │   │   │   ├── [folder_name].m3u8      # HLS playlist
│   │   │   │   ├── [folder_name]_000.ts    # HLS segments
│   │   │   │   ├── thumb_sprite.jpg        # Sprite thumbnail
│   │   │   │   └── thumbnails.vtt          # VTT timeline
│   │   └── thumbnail/
│   │       └── [video]_thumb.jpg
├── music/
│   ├── upload/
│   │   ├── file/
│   │   │   └── [song].ogg
│   │   └── thumbnail/
│   │       └── [song].thumb.webp
└── books/
    └── upload/
        ├── manga/
        ├── pdf/
        └── thumbnail/
```

---

## Transcoder Configuration

### File: `modules/core/TranscoderBase.php`

> ⚠️ **Perubahan:** Konstanta `HDD_BASE`, `HDD_VIDEO_DIR`, `HDD_THUMB_DIR` telah **dipindahkan** ke `auth/settings.php` menjadi `MEEL_HDD_*`.
> Konstanta konfigurasi transcoder kini berada di `TranscoderBase` (`protected const`,
> diwarisi oleh `EncodeService`, `DownloadService`, `TranscodeService` — bukan lagi `private`
> di `Transcoder.php`, karena service anak harus dapat mengaksesnya).

```php
// ─── KONSTANTA HARDWARE (modules/core/TranscoderBase.php) ──
protected const FFMPEG_THREADS        = 8;

// HLS segment duration (detik)
protected const HLS_SEGMENT_DURATION  = 10;

// Download timeout (detik)
protected const DOWNLOAD_TIMEOUT      = 900;

// Audio transcode timeout (detik)
protected const TRANSCODE_AUDIO_TIMEOUT = 600;

// PATH STORAGE — sekarang lihat auth/settings.php (MEEL_HDD_*)
// private const HDD_BASE = "..."; // DIPINDAHKAN
```

> ⚠️ **Perubahan:** Konstanta sprite `SPRITE_TILE_W/H/COLS` sudah **dihapus**.
> Dimensi sprite (160×90, 5 kolom) kini hardcoded di `modules/transcoder/FfmpegUtils.php`
> (`generateSpriteAndVTT()`: `$w = 160; $h = 90; $cols = 5;`) bersama interval dinamisnya.

### Binary Path Resolution

MEeL menggunakan `ffmpeg-lite` yang bundled di `tools/ffmpeg-lite` secara default. Resolver terpusat `meel_ffmpeg_bin()` / `meel_ffprobe_bin()` (di `modules/core/helpers/media_binary.php`) memeriksa:

1. Konstanta eksplisit `MEEL_FFMPEG_PATH` / `MEEL_FFPROBE_PATH` (jika di-set)
2. Binary bundled di `tools/ffmpeg-lite/ffmpeg` (atau `ffprobe`)
3. **System PATH** — hanya jika `MEEL_FFMPEG_ALLOW_SYSTEM=true` (opt-in eksplisit)

```php
// Pola resolusi default (digunakan di TranscoderBase.php, Uploader.php, dll.)
$this->ffmpeg_bin = meel_ffmpeg_bin();
$this->ffprobe_bin = meel_ffprobe_bin();
```

Untuk menggunakan path FFmpeg kustom, set konstanta di `auth/settings.php`:
```php
define('MEEL_FFMPEG_PATH', '/opt/ffmpeg/ffmpeg');
define('MEEL_FFPROBE_PATH', '/opt/ffmpeg/ffprobe');
```

Untuk secara eksplisit mengizinkan system FFmpeg sebagai fallback (bukan default):
```php
define('MEEL_FFMPEG_ALLOW_SYSTEM', true);
```

### Konfigurasi Perbaikan Video (Video Repair Configuration)

Encode ulang / perbaikan video memakai resolver binary terpisah dari HLS & transcoding biasa:

| Variabel | Resolusi / default | Catatan |
|---|---|---|
| `MEEL_VIDEO_ENCODER_FFMPEG` | `MEEL_VIDEO_ENCODER_FFMPEG` → `/usr/bin/ffmpeg` → `/usr/local/bin/ffmpeg` → binary terkonfigurasi | FFmpeg **sistem** yang dipakai untuk encode video; bundled `ffmpeg-lite` sengaja TIDAK dipakai di jalur ini |
| `MEEL_ENCGPU_QSV_BIN` | fallback `command -v encgpu-qsv` | Opsional, dipakai engine QSV; argumen dan input dilewatkan terpisah |
| `MEEL_PHP_PATH` | `/usr/bin/php` | Dipakai saat auto-dispatch worker perbaikan lewat `shell_exec` |

Direktori runtime yang dipakai worker:

- `temp/video_repair/` — lock `video-<id>.lock`, log `job-N/repair.log`, `dispatch.log`, `options.json`, `concat.txt`
- `temp/video_repair_uploads/` — staging file asli yang diunggah admin
- `video/_repair_backups/` — backup media sebelum swap, dipakai untuk rollback bila validasi/DB gagal

`shell_exec` **harus aktif** agar admin bisa auto-dispatch worker. Bila dinonaktifkan, job tetap masuk antrean tetapi berstatus `queued_cli` dan operator harus menjalankannya manual dengan `php scripts/video_repair_worker.php [job-id]`.

> ⚠️ Variabel di atas **belum** ditambahkan ke `auth/settings.example.php`. Definisikan di `auth/settings.php` (atau environment) bila ingin mengganti nilai default.

### yt-dlp Configuration

```php
$this->base_cmd = "export PATH=/usr/local/bin:/usr/bin:/bin; "
    . " " . escapeshellarg($this->ytdlp_bin) . " --js-runtime node:/usr/bin/node"
    . " --no-warnings --restrict-filenames"
    . " --user-agent " . escapeshellarg($this->user_agent)
    . " --referer " . escapeshellarg("https://www.youtube.com/");

// Cookie TIDAK dipaksa di sini. requireYtdlp(true) menambahkan
// --cookies <salinan sementara> hanya sesuai MEEL_YTDLP_COOKIES
// (auto: saat sumber butuh login · always · never).
```

### Video Format Resolution

```php
// YouTube: prefer H.264 + AAC/M4A untuk stream-copy
return "bestvideo[height<=1080][vcodec^=avc1]+bestaudio[ext=m4a]/best[height<=1080][vcodec^=avc1]";

// NicoNico: format standar
return "bestvideo[height<=1080]+bestaudio/best";

// TikTok/others
return "bestvideo+bestaudio/best";

// Fallback
return "bestvideo[height<=1080]+bestaudio/best";
```

### Sprite Interval (Dinamis)

```php
if ($duration > 3600) $interval = 300;   // > 1 jam → tiap 5 menit
elseif ($duration > 1800) $interval = 180;   // > 30 menit → tiap 3 menit
elseif ($duration > 300)  $interval = 60;    // > 5 menit → tiap 1 menit
else                       $interval = 10;    // ≤ 5 menit → tiap 10 detik
```

---

## Uploader Configuration

### File: `modules/core/Uploader.php`

> ⚠️ **Perubahan:** `$base_dir` sekarang mengambil path dari `MEEL_HDD_VIDEO_UPLOAD` (didefinisikan di `auth/settings.php`).

```php
$this->base_dir = defined('MEEL_HDD_VIDEO_UPLOAD')
    ? MEEL_HDD_VIDEO_UPLOAD
    : "/path/to/your/media/video/upload/"; // fallback
```

### Upload Limits

```php
// Admin: 200MB per file, 60 menit durasi
$max_size = ($this->user_role === 'admin') ? 200 * 1024 * 1024 : 50 * 1024 * 1024;
$max_dur  = ($this->user_role === 'admin') ? 3600 : 300; // 300 detik = 5 menit
```

### Allowed File Formats

```php
// Video
$allowed_ext = ['mp4', 'webm', 'mkv'];

// Music
$allowed_ext = ['mp3', 'opus', 'ogg', 'm4a', 'wav', 'flac'];
```

---

## System Configuration

### File: `modules/core/System.php`

```php
// Queue Processing
// Maksimal 2 proses simultan (download + transcode)
$active = count($this->getActiveQueues());
return $active >= 2; // isServerBusy()
```

---

## Cookies & yt-dlp Authentication

File `cookies.txt` digunakan untuk autentikasi yt-dlp. Sejak T2 file ini
disimpan di **`temp/`** (folder terproteksi `.htaccess`, bukan docroot — file
berisi sesi YouTube asli); file lama di root **otomatis dimigrasikan** saat
pertama dibuka, dan chmod `0600` diterapkan best-effort oleh `TranscoderBase`:

```php
// Path: <root>/temp/cookies.txt (migrasi otomatis dari <root>/cookies.txt)
$this->cookies_path = $this->base_path . "/temp/cookies.txt";
```

Sejak `MEEL_YTDLP_COOKIES` ada (default `auto`), cookie tidak lagi dikirim
untuk setiap unduhan: `auto` mencoba anonim lebih dulu dan hanya memakai cookie
bila sumber memang butuh login, `always` memakai cookie lebih dulu, `never`
tidak pernah. Saat cookie dipakai, `TranscoderBase` membuat **salinan
sementara** `0600` dari file ini untuk yt-dlp dan menghapusnya setelah request
selesai, jadi yt-dlp tidak menulis balik ke `temp/cookies.txt` (sesi browser
tidak ikut dirotasi).

### Cara Mendapatkan Cookies.txt

1. Install ekstensi browser "Get cookies.txt LOCALLY"
2. Login ke YouTube (atau platform lain) di browser
3. Klik ekstensi → Export cookies
4. Simpan file sebagai `cookies.txt` di `temp/` (atau root proyek — otomatis dimigrasikan)

---

## Daftar Define & Flag Fitur

`define(...)` di bawah adalah knob yang dibaca aplikasi. Taruh di **`auth/settings.php`** (berkas lokal, di-gitignore) atau biarkan nilai default yang didefinisikan di kode. `auth/settings.example.php` memuat contoh untuk sebagian besar nilai, dan `auth/config.php` menetapkan `MEEL_BASE_URL` otomatis. Untuk langkah pemasangan, lihat [Panduan Instalasi](installation.md#4-konfigurasi-aplikasi).

| Define | Default | Fungsi |
|---|---|---|
| `MEEL_BASE_URL` | `meel_base_url_path()` | Base URL absolut untuk sitemap & redirect (ditetapkan `auth/config.php`) |
| `MEEL_ENV` | `development` di localhost, `production` di host lain | Mode aplikasi; mengaktifkan `APP_DEBUG` saat development |
| `MEEL_TIMEZONE` | `Asia/Jakarta` | Timezone default PHP |
| `MEEL_DEFAULT_ARTIST` | `By Uploader` | Nama artis cadangan bila metadata kosong |
| `MEEL_DEFAULT_BIO` | `Pengguna ini terlalu malas untuk membuat bio …` | Bio cadangan untuk profil baru/guest |
| `MEEL_NODE_PATH` | kosong → `PATH` | Binary Node.js untuk `yt-dlp --js-runtime` |
| `MEEL_YTDLP_PATH` | kosong → `tools/yt-dlp/yt-dlp` → `PATH` | Binary yt-dlp |
| `MEEL_YTDLP_COOKIES` | `auto` | Kebijakan cookie yt-dlp: `auto` (hanya saat sumber butuh login), `always`, `never` |
| `MEEL_MAX_BOOK_FILE_BYTES` | `500 * 1024 * 1024` (500 MB) | Batas ukuran file manga/ZIP |
| `MEEL_MAX_THUMBNAIL_BYTES` | `25 * 1024 * 1024` (25 MB) | Batas ukuran thumbnail buku |
| `MAX_ARCHIVE_ENTRIES` | `5000` | Jumlah entri maksimal per arsip |
| `MAX_ARCHIVE_ENTRY_BYTES` | `200 * 1024 * 1024` (200 MB) | Ukuran maksimal per entri arsip |
| `MAX_ARCHIVE_UNCOMPRESSED_BYTES` | `2 * 1024 * 1024 * 1024` (2 GB) | Total ukuran hasil ekstraksi |
| `MAX_ARCHIVE_COMPRESSION_RATIO` | `300` | Rasio kompresi maksimal (perlindungan zip bomb) |
| `MAX_ARCHIVE_PATH_DEPTH` | `16` | Kedalaman path maksimal di dalam arsip |
| `MEEL_GUEST_OFFLINE_SECONDS` | `300` | Ambang "offline" guest di halaman admin |
| `CHESS_OPPONENT_OFFLINE_SECONDS` | `90` | Ambang "offline" lawan catur (opsional, arcade) |

Define yang sudah dijelaskan di bagian lain: kredensial DB & override lingkungan ([Environment Variables](#environment-variables)), host/proxy ([Session & Security](#session--security)), path storage ([Media Storage Paths](#media-storage-paths-terpusat)), batas unduhan & antrean ([Transcoder Configuration](#transcoder-configuration)), FFmpeg & perbaikan video ([Binary Path Resolution](#binary-path-resolution) dan [Konfigurasi Perbaikan Video](#konfigurasi-perbaikan-video-video-repair-configuration)), serta embedding ([Pencarian semantik media](#pencarian-semantik-media)).

> ⚠️ Jangan mendefinisikan sendiri `MEEL_ADMIN_CONTEXT`, `MEEL_API_CONTEXT`, `MEEL_MANAGE_ACCESS`, `ACCESS_GRANTED`, `MEEL_ROOT`, atau `MEEL_HDD_CHECKED`. Semuanya penanda internal yang dipasang aplikasi (guard akses dan inisialisasi path); menyetelnya manual tidak mengaktifkan fitur apa pun.

## Environment Variables

### Override Kredensial Database

`auth/config.php` menerima variabel lingkungan berikut sebagai pengganti nilai di `auth/settings.php`:

| Variabel lingkungan | Menggantikan |
|---|---|
| `MEEL_DB_HOST` | `$server` |
| `MEEL_DB_USER` | `$username` |
| `MEEL_DB_PASS` | `$password` |
| `MEEL_DB_NAME` | `$db` |

```php
// Di upload_advanced.php (override environment)
putenv("LD_LIBRARY_PATH=/usr/lib/x86_64-linux-gnu:/usr/local/lib");
putenv("PATH=/usr/local/bin:/usr/bin:/bin");
```

```php
// Di modules/core/TranscoderBase.php (dipakai service anak EncodeService/DownloadService/TranscodeService)
protected const ENV_PREFIX = "export LD_LIBRARY_PATH='/usr/lib/x86_64-linux-gnu:/usr/local/lib'; "
    . "export PATH=/usr/local/bin:/usr/bin:/bin; "
    . "export LC_ALL=en_US.UTF-8; ";
```

## Rate Limiting

### Upload Rate Limiting (System.php)

```php
// Default: 2 upload per jam (non-admin)
$max_upload = 2;

// Drive: 10 upload per jam
if ($type === 'drive_files') {
    $max_upload = 10;
}

// Admin: unlimited
if ($user_role === 'admin') return ['allowed' => true];
```

### API Rate Limiting (RateLimiter.php)

`modules/auth/RateLimiter.php` — file-based rate limiter untuk endpoint API (fail-closed pada storage error):

| Endpoint | Limit | Window | File |
|---|:---:|:---:|---|
| Like/Dislike | 30 | 1 menit | `controllers/api/like.php` |
| Comment | 10 | 1 menit | `controllers/api/delete_comment.php`, `WatchController.php` |
| Upload | 3 | 1 jam | — |
| Transcode | 5 | 1 jam | — |
| Auto Metadata | 5 | 1 jam | `controllers/api/auto_metadata.php` |
| Registrasi | 5 | 1 jam | `auth/register.php` |
| API Generic | 60 | 1 menit | — |

**Konfigurasi:** Edit langsung di `modules/auth/RateLimiter.php`:
```php
private static array $limits = [
    'like'          => ['requests' => 30, 'window' => 60],
    'comment'       => ['requests' => 10, 'window' => 60],
    'upload'        => ['requests' => 3,  'window' => 3600],
    'transcode'     => ['requests' => 5,  'window' => 3600],
    'auto_metadata' => ['requests' => 5,  'window' => 3600],
    'register'      => ['requests' => 5,  'window' => 3600],
    'api'           => ['requests' => 60, 'window' => 60],
];
```

> ⚠️ **Registrasi memakai bucket per-IP, dan hanya bertambah saat registrasi BERHASIL.**
> `register.php` memakai key `reg_ip:{IP}`, jadi:
> - Kuota **ikut dibagi** dengan siapa pun yang berada di IP yang sama (NAT
>   rumah, kantor, kampus, jaringan seluler). Di balik NAT, 5 akun/jam adalah
>   batas untuk seluruh gedung, bukan untuk satu orang.
> - Loopback (`127.0.0.1`, `::1`) **selalu bebas**, jadi instalasi lokal dan
>   environment test tidak pernah terkunci.
> - Percobaan gagal (username bentrok, sandi terlalu lemah) **tidak**
>   menghabiskan kuota; hanya INSERT yang berhasil yang dihitung. Artinya
>   enumerasi username tidak dibatasi oleh bucket ini.
>
> Naikkan/turunkan angka `register` di `RateLimiter.php` bila environment Anda
> cenderung shared-IP. Bucket tambahan per-username bisa ditambahkan, tapi
> **harus tetap berpasangan** dengan bucket per-IP — kalau berdiri sendiri,
> penyerang cukup melakukan cycling username untuk lolos.

**Storage:** File JSON di `temp/ratelimit/` dengan `flock()` untuk race condition safety. Auto-cleanup via `GarbageCollector::run()`.

---

<div align="center">
  <sub><a href="index.md">← Kembali ke Index Dokumentasi</a></sub>
</div>
