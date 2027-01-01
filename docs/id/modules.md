# 🏗️ Modul & Arsitektur

Dokumentasi detail tentang arsitektur modul, class diagram, dan business logic layer MEeL-HUB.

---

## Daftar Isi

- [Arsitektur Aplikasi](#arsitektur-aplikasi)
- [Core Modules (`modules/core/`, `modules/media/`, `modules/exceptions/`, `modules/transcoder/`)](#core-modules-modulescore-modulesmedia-modulesexceptions-modulestranscoder)
- [Media Pipeline](#media-pipeline)
- [Autentikasi Flow](#autentikasi-flow)
- [26. Modularisasi JS/CSS](#26-modularisasi-jscss)
- [27. Adaptive Aspect Ratio Player](#27-adaptive-aspect-ratio-player)
- [28. Chat API](#28-chat-api)
- [Arsitektur ProgressObserver](#arsitektur-progressobserver)
- [Konvensi Keamanan Filesystem (tanpa @)](#konvensi-keamanan-filesystem-tanpa-)

---

## Arsitektur Aplikasi

```
┌─────────────────────────────────────────────────────────────┐
│                     Browser (User)                          │
├─────────────────────────────────────────────────────────────┤
│              TailwindCSS · HTMX · Plyr.js                   │
└──────────────────────┬──────────────────────────────────────┘
                       │ HTTP / AJAX
┌──────────────────────▼──────────────────────────────────────┐
│              Apache Web Server (mod_rewrite)                │
├─────────────────────────────────────────────────────────────┤
│  ┌─────────┐ ┌──────────┐ ┌──────────┐ ┌────────────────┐   │
│  │ Video   │ │ Music    │ │ Books    │ │ Cloud Drive    │   │
│  │ Module  │ │ Module   │ │ Module   │ │ Module         │   │
│  └────┬────┘ └────┬─────┘ └────┬─────┘ └───────┬────────┘   │
│       │           │            │               │            │
│  ┌────▼───────────▼────────────▼───────────────▼────────┐   │
│  │              Core Modules (modules/)                 │   │
│  │  MediaLibrary · MediaViewer · MediaInteraction       │   │
│  │  Uploader · Transcoder · System · activity_logger    │   │
│  └──────────────────────┬───────────────────────────────┘   │
│                         │                                   │
│  ┌──────────────────────▼────────────────────────────────┐  │
│  │              Database (MySQL/MariaDB)                 │  │
│  └───────────────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────────────┘
```

---

## Core Modules (`modules/core/`, `modules/media/`, `modules/exceptions/`, `modules/transcoder/`)

### 📁 Struktur Direktori Modul

```
modules/
├── core/                   # Core business logic
│   ├── System.php          # Queue management, storage monitoring
│   ├── Uploader.php        # Upload file lokal (video + music)
│   ├── Transcoder.php      # Facade download yt-dlp & transcoding → delegasi ke modules/transcoder/
│   ├── TranscoderBase.php  # Base class: konstanta bersama, manajemen proses/PID, resolusi path
│   ├── helpers.php         # Shim backward-compat → require helpers/main.php + auth/loader.php
│   ├── helpers/            # Utilitas per domain: main.php, storage.php, audio.php, url.php, metadata.php, text_upload.php, subtitle.php, upload.php, settings.php
│   ├── Router.php          # MeelRouter — tabel rute front controller (routeFor/url/dispatch)
│   ├── bootstrap.php       # Environment detection & error reporting
│   ├── base_url.php        # Perhitungan base URL terpusat (meel_base_url_path)
│   ├── activity_logger.php # Activity logging, IP banning, session kick
│   ├── GarbageCollector.php# Auto-cleanup temp files & guests
│   ├── ProgressObserver.php # Kontrak event progress (interface + adapter callable)
│   ├── BrowserProgressObserver.php # Presenter browser — event progress → overlay/JS
│   ├── CommentRenderer.php # Render komentar nested
│   ├── japanese.php        # Pemrosesan teks Jepang (MeCab)
│   └── SwPrecache.php      # Generator precache PWA (service worker)
├── auth/                   # Infrastruktur keamanan terpusat (dimuat via loader.php)
│   ├── RateLimiter.php     # File-based API rate limiter
│   ├── SsrfGuard.php       # Validasi URL SSRF-safe
│   ├── ValidatingProxy.php # Forward proxy SSRF-defense
│   ├── ValidatingProxyProtocol.php # Aturan protokol proxy (parsing, penerusan, relay)
│   └── helpers/            # authz.php, csrf.php, session.php, stream_auth.php, mfa.php, user.php
├── media/                  # Modul query media
│   ├── MediaLibrary.php    # Query DB, pagination, BookRepository, BookUploader
│   ├── MediaViewer.php     # View tracking, komentar, rekomendasi
│   ├── MediaInteraction.php# Like/dislike, hapus komentar
│   ├── SearchEngine.php    # FULLTEXT search dengan sanitizer + filtering
│   ├── ArchiveGuard.php    # Ekstraksi aman ZIP/CBZ — limit anti zip-bomb
│   ├── PlaylistRepository.php # Query playlist & route slug playlist
│   ├── MediaAdminRepository.php # Query metadata media untuk panel admin (edit video/music)
│   ├── ProfileRepository.php # Query data profil (count video, music)
│   ├── AdminFilteredRepository.php # Basis bersama untuk dua repository admin di bawah
│   ├── AdminActivityRepository.php # Query & filter activity log untuk admin viewer
│   └── AdminUploadQueueRepository.php # Query upload queue, stats & filter untuk admin viewer
├── exceptions/             # Class exception
│   ├── ProcessException.php
│   ├── DownloadException.php
│   └── TranscodeException.php
├── transcoder/             # Service hasil pemecahan Transcoder (extend TranscoderBase)
│   ├── EncodeService.php   # encodeMusic() — download → encode Opus → thumbnail → INSERT music
│   ├── DownloadService.php # processDownload() — unduh URL (yt-dlp) + finalisasi video HLS
│   ├── DownloadMetadataTrait.php # Helper metadata yt-dlp: parsing, deteksi error, batas unduhan
│   ├── DownloadPipelineHelpersTrait.php # Helper staging/rollback/HLS job untuk DownloadService
│   ├── TranscodeService.php# transcodeVideo() + ownsTranscodeFile() — transcode audio/video
│   └── FfmpegUtils.php     # Trait: probeDuration(), generateSpriteAndVTT(), helper filesystem
└── autoload.php            # Class-map autoloader

# ── Di ROOT PROJECT (bukan di modules/) ────────────────────────────────
sw.js.php                   # Generator service worker — disajikan sebagai /sw.js via rewrite .htaccess
```

---

### Subtitle video terpisah

`admin/subtitle/` menyediakan dashboard dan editor cue WebVTT untuk video. Admin dapat mengelola semua video, sedangkan uploader hanya dapat mengelola video miliknya. `profile/subtitle/` memakai editor yang sama dengan konteks pemilik. URL memakai `v={video_id}` dan `lang` opsional. File `.srt` diimpor di browser lalu disimpan sebagai sidecar `.vtt` di folder HLS video; path dibentuk server dari nama folder video dan bahasa yang disanitasi.

### 1. `modules/media/MediaLibrary.php`

**Class:** `MediaLibrary`, `BookRepository`, `BookUploader`

Fungsi utama query database untuk katalog media — dengan **pagination metadata dan cache getCounts()**:

```php
class MediaLibrary {
    protected function paginateResult($result, int $total, int $page, int $perPage): array;
    public function getCounts(): array;
    public static function clearCountsCache(): void;
    public function getVideosWithMeta(int $page = 1, int $perPage = 15): array;
    public function getVideos(int $limit, int $offset);
    public function countVideos(): int;
    private function searchMedia(array $cfg): ?\mysqli_result;
    private function countSearchMedia(array $cfg): int;
    public function searchVideo(string $q, int $exclude = 0, bool $sidebar = false, int $offset = 0);
    public function searchMusic(string $q, int $exclude = 0, bool $sidebar = false, int $offset = 0);
    public function searchBooks(string $q, string $type = 'all', int $offset = 0, int $limit = 24);
    public function getUserPlaylists(int $user_id);
}
```

`searchVideo()` dan `searchMusic()` adalah thin wrapper yang memanggil `searchMedia()` / `countSearchMedia()` dengan config spesifik modul (tabel, kolom pencarian, session key).

**Resilience search:** `searchVideo()`, `searchMusic()`, dan `searchBooks()`
membungkus query FULLTEXT-nya dengan `try/catch (\mysqli_sql_exception)` —
query boolean-mode yang malformed jatuh ke hasil kosong, bukan error 500.

### 2. `modules/media/MediaViewer.php`

**Class:** `MediaViewer` — view tracking, komentar, rekomendasi.

### 3. `modules/media/MediaInteraction.php`

**Class:** `MediaInteraction` — like/dislike dan hapus komentar.

#### Tombol like/dislike (`partials/like_dislike.php`)

Kontainer ini dirender dari **satu** partial, yang di-include oleh
`music/watch.php`, `video/watch.php`, dan `controllers/api/like.php`.

Itu penting karena kontainer diganti seluruhnya: tombolnya memakai
`hx-swap="outerHTML"`, jadi apa pun yang dikirim server menjadi kontainer
yang baru. Markup-nya dulunya ditulis tiga kali, dan ketiganya sudah
melenceng — salinan di API masih memakai ikon `plus` dan teks "Playlist"
padahal halamannya sudah `list-plus` dan "Simpan"; warna aksennya juga
beda (`red-500` vs `red-600`, orange vs putih untuk dislike aktif). Yang
basi justru yang menang, karena yang menjawab swap adalah API. Jadi begitu
like diklik, bentuk tombolnya berubah di depan mata: kembali jadi plus polos
bertuliskan "Playlist".

Sekarang kedua sisi merender partial yang sama, jadi kontainer yang
dimasukkan setelah swap identik byte-per-byte dengan yang sudah tampil.

Partial menerima perbedaan-perbedaan itu sebagai data, bukan sebagai salinan
kedua:

| Variabel | Arti |
|---|---|
| `$like_dislike_media_id` | id media |
| `$like_dislike_media_type` | `music` atau `video` — menentukan warna aksen dan apakah tombol simpan muncul |
| `$like_dislike_state` | `''`, `like`, atau `dislike` |
| `$like_dislike_likes` / `$like_dislike_dislikes` | pencacah |
| `$like_dislike_csrf` | token CSRF untuk payload `hx-vals` |
| `$like_dislike_rate_limit` | detik tersisa saat rate limiter menolak; `0` berarti normal |

`LikeDislikePartialTest` menjaga agar salinannya tidak muncul lagi: testnya
gagal kalau markup kontainer ada di lebih dari satu berkas.

#### Aturan Balas Komentar

| Aturan | Nilai |
|---|---|
| Validasi induk | `resolveParentId()` memeriksa induknya ada **dan** punya kolom media yang sama. Kalau tidak, `parent_id` diset `NULL` sehingga komentarnya menjadi komentar root — deterministik dan tetap terlihat. |
| Kedalaman rantai | `MediaViewer::MAX_COMMENT_DEPTH` = 5. Melewati batas dipromosikan ke root, jadi satu orang tidak bisa membuat rantai tak terbatas hanya dengan memposting balasan ke balasan. |
| Urutan & paginasi | `getComments()` memakai urutan `created_at DESC, id DESC` dan menerima parameter `$offset`. Dengan urutan lama (`created_at ASC` + `LIMIT 200`), komentar baru bisa terdorong keluar jendela dan tidak pernah muncul lagi. Komentar yang sudah terlanjur ditulis tidak dihapus. |

### 4. `modules/core/Uploader.php`

**Class:** `Uploader` (menggunakan `FfmpegUtils` trait) — upload file lokal dengan:
- Validasi magic bytes (MP4/WebM/MKV)
- Active upload limit (max 3 simultan)
- Pre-flight disk space check (`require_disk_space()`)
- RAM disk staging (`/dev/shm`) untuk HLS
- Atomic DB transaction dengan rollback + file cleanup

**Delegasi ke helper bersama (`helpers/upload.php`)** — untuk menghindari duplikasi,
Uploader, `EncodeService`, `DownloadService`, dan admin editor memakai fungsi global yang sama:
- `meel_reserve_unique_filename()` — alokasi nama atomik `fopen(..., 'x')` (anti race condition)
- `meel_allocate_unique_dir()` — alokasi direktori unik tanpa menimpa
- `meel_sanitize_clean_name()` / `meel_sanitize_upload_filename()` — sanitasi nama
- `meel_convert_image_to_webp()` — satu-satunya jalur konversi gambar → WebP (ffmpeg-lite → system ffmpeg → ImageMagick)
- `meel_is_valid_webp()` — memastikan hasil konversi benar-benar WebP dan berdimensi valid
- `meel_image_mime_allowlist()` / `meel_image_source_ok()` — matriks format gambar bersama
- `meel_ffmpeg_thumbnail_webp()` — pemanggilan ffmpeg sekali pakai untuk ambil frame dan re-scale
- `meel_ffmpeg_encode_opus()` — satu-satunya jalur encode audio → Ogg/Opus
- `meel_insert_music_row()` — satu-satunya jalur INSERT baris tabel `music`
- `meel_magic_extension_ok()` — validasi magic bytes + ekstensi per jenis media

`processVideo()` tidak lagi menerima argumen `$upload_dir`. Argumen itu tidak
pernah dibaca, dan satu-satunya pemanggil mengirim `__DIR__ . "/"` ke sana.

Kedua jalur upload kini orkestrator di atas helper privat, bukan satu metode
panjang. Semua helper memakai satu konvensi: **kembalikan `null` untuk lanjut,
atau kembalikan array hasil akhir untuk berhenti.**

| Metode | Tanggung jawab |
|---|---|
| `assertVideoUploadAllowed()` / `assertMusicUploadAllowed()` | rate limit, batas upload bersamaan, cek ruang disk |
| `inspectVideoCodecs()` | magic bytes, codec video, codec audio |
| `buildVideoCleanName()` / `buildVideoThumbnail()` | nama bersih romaji, thumbnail dari user atau frame ffmpeg, sprite kecil |
| `prepareVideoWorkFolder()` | folder unik di bawah lock, `/dev/shm` bila cukup ruang |
| `runVideoHlsTranscode()` | pemanggilan ffmpeg untuk HLS |
| `stageVideoSubtitle()` | subtitle `.srt`/`.vtt`, hanya bila transcode berhasil |
| `moveVideoFilesToHdd()` | loop rename ke storage, di bawah move lock |
| `insertVideoRecord()` | transaksi; pemanggil membersihkan berkas kalau gagal |
| `validateMusicUpload()` / `stageMusicFile()` | ekstensi, magic bytes, ukuran, durasi |
| `buildMusicThumbnail()` | thumbnail dari user atau satu frame dari audio |
| `maybeTranscodeToOgg()` | encode ulang ke Ogg kecuali admin melewatinya |

#### Matriks format gambar (unggah thumbnail & cover)

Hanya ada satu daftar format gambar yang diterima, yaitu di
`modules/core/helpers/upload.php`. Halaman upload, editor admin, dan
`BookUploader` semuanya membaca daftar itu, sehingga sebuah format tidak bisa
lagi diterima di satu halaman tapi ditolak di halaman lain.

| | Keterangan |
|---|---|
| Format diterima | JPEG, PNG, WebP, GIF, AVIF, BMP, ICO |
| Deteksi | `meel_image_source_ok()` — `getimagesize()` lebih dulu (mengenali ICO/BMP), libmagic sebagai cadangan untuk format yang tidak dibaca PHP (sebagian build AVIF) |
| Rantai konversi | `meel_ffmpeg_bin()` (wrapper `ffmpeg-lite` bawaan) → **system ffmpeg hanya jika `MEEL_FFMPEG_ALLOW_SYSTEM=true`** → ImageMagick `convert` |
| Verifikasi hasil | `meel_is_valid_webp()` — MIME harus `image/webp` **dan** kedua dimensi > 0, kalau tidak file dihapus |
| Bentuk tersimpan | selalu WebP asli dengan nama `.webp` |

Dua aturan menjaga integritas berkas:

1. **Tidak ada WebP palsu.** Konversi yang gagal tidak pernah jatuh ke
   penyalinan byte asli ke target `.webp`. Pemanggil hanya mendapat WebP yang
   terverifikasi, atau thumbnail default / pesan error. Inilah yang dulu
   menghasilkan `fire-bird_cover.webp` yang isinya sebenarnya PNG.
2. **ICO ditangani biner bawaan.** `ffmpeg-lite` dibangun dengan
   `--enable-demuxer=ico`, jadi decode ICO tidak lagi bergantung pada ffmpeg
   sistem atau ImageMagick; keduanya tinggal sebagai cadangan untuk format yang
   tidak dibaca build lite. Lihat `tools/ffmpeg-lite/BUILD-INFO.txt`.
3. **System FFmpeg adalah opt-in eksplisit.** Saat `MEEL_FFMPEG_ALLOW_SYSTEM=false` (default), biner bundled yang rusak **tidak** akan diam-diam jatuh ke `/usr/bin/ffmpeg`. Konversi akan gagal dengan error yang jelas.

### 5. `modules/core/Transcoder.php` — facade + layanan terpecah

**Class:** `Transcoder` — **facade** yang mempertahankan kontrak publik lama
(konstruktor, `processDownload`, `encodeMusic`, `transcodeVideo`) sambil
mendelegasikan implementasi ke service-service di `modules/transcoder/`
(yang semuanya `extends TranscoderBase`):

```
Caller existing
    ↓
Transcoder (facade, modules/core/Transcoder.php)
    ↓
├── EncodeService    (modules/transcoder/EncodeService.php)    encodeMusic()
├── DownloadService  (modules/transcoder/DownloadService.php)  processDownload() + finalisasi video
└── TranscodeService (modules/transcoder/TranscodeService.php) transcodeVideo() + ownsTranscodeFile()
    ↓
TranscoderBase (modules/core/TranscoderBase.php) — konstanta bersama, proses/PID, resolusi path
```

**`TranscoderBase`** menampung tanggung jawab bersama: konstanta konfigurasi
(`FFMPEG_THREADS=8`, `HLS_SEGMENT_DURATION=10`, `DOWNLOAD_TIMEOUT=900`,
`TRANSCODE_AUDIO_TIMEOUT=600`, `PID_DIR`, `FFMPEG_LIB_PATH`, `ENV_PREFIX` —
semuanya `protected` agar terlihat oleh service anak), konstruktor dengan
`ProgressObserver`, manajemen proses (`terminateAllProcesses()`, static
`killByPidFile()`, `cleanupStalePidFiles()`), serta resolusi path aman
(`getTranscodeFilePath()`, `resolveMusicInputPath()` — path server-side,
bukan dari input client).

Kontrak publik facade:
```php
class Transcoder {
    public function __construct(\mysqli $db_connection, int $session_user_id,
                                callable|ProgressObserver|null $progressListener = null);
    public function setProgressListener(callable|ProgressObserver|null $listener): void;
    public function terminateAllProcesses(): void;   // Hook shutdown yang graceful
    public function processDownload(string $url, string $type): string;
    public function encodeMusic($temp_file, $title, $artist, $album, $duration, $description);
    public function transcodeVideo(int $video_id, string $format, int $coinCost = 0): array;
}
```

Fitur (diwarisi bersama dari `TranscoderBase` + `FfmpegUtils`):
- RAM disk priority (`/dev/shm/meel/`) dengan fallback otomatis
- Per-platform format resolution (YouTube H.264+AAC, NicoNico, TikTok)
- Real-time progress via event `ProgressObserver` — overlay browser
  (`partials/ui.php` + JS `meel*`) dirender oleh `BrowserProgressObserver`, bukan class ini
- **Finalisasi transaksional** — finalisasi video memindahkan file HLS ke USB HDD
  *dan* memasukkan record database di dalam satu transaksi MySQL. Kegagalan apa pun
  di-rollback dan otomatis menghapus folder HLS/thumbnail yang sudah tersalin ke
  HDD (tidak ada file yatim di storage)
- **Terminasi proses berbasis PID** — proses anak (yt-dlp, ffmpeg) di-spawn via
  `proc_open()` dan dilacak dengan PID/process-group; timeout dihentikan dengan
  `posix_kill()` (SIGTERM → grace period → SIGKILL) menggantikan pencocokan string
  `pkill -f`. Caller mendaftarkan `terminateAllProcesses()` sebagai shutdown function
- **Manajemen PID file** — setiap proses yang di-spawn menulis PID ke `/tmp/meel_pids/{type}_{id}.pid`, memungkinkan panel admin membunuh proses lintas-request via `killByPidFile()`
- **Path library FFmpeg** — `proc_open()` env mengatur `LD_LIBRARY_PATH` secara eksplisit untuk mencegah FFmpeg hang ketika env parent process berbeda dari child
- **Timeout transcode** — audio transcode memiliki batas 600 detik (`TRANSCODE_AUDIO_TIMEOUT`); HLS remux memiliki batas 120 detik; stream read menggunakan `stream_set_timeout(30)` untuk mendeteksi pipe stall
- **Validasi cache** — file transcode divalidasi berdasarkan `filesize > 10KB` DAN `duration ≥ 50%` dari durasi sumber untuk menolak file corrupt/stub
- **Cek hasil FFmpeg** — exit code `proc_close()` dan output diperiksa bersama. Exit non-zero tetap diterima bila file output lolos validasi ukuran/durasi (untuk menghindari hasil `.m4a` yang sudah jadi tetapi dilaporkan gagal); output invalid, `proc_open()` gagal, atau proses tanpa output menandai queue `failed`.
- **Accounting MEeLCoin transcode** — biaya asli dicatat pada `transcode_queue`; kegagalan mengembalikan biaya tepat satu kali melalui `coin_refunded`, termasuk saat shutdown/sweeper. Queue tidak ditandai gagal sebelum refund berhasil agar retry tidak kehilangan saldo.
- **Sanitasi nama file** — regex whitelist (`[^a-zA-Z0-9_\x{3000}-\x{9fff}...]`) mempertahankan karakter CJK sambil mencegah path traversal
- Cached directory size via `dir_size()`
- Thumbnail sprite + VTT

#### Alur internal `transcodeVideo()`

`transcodeVideo()` dulunya satu metode 341 baris. Sekarang jadi orkestrator 71
baris di atas beberapa helper privat, sehingga tiap langkah bisa dibaca dan
diuji sendiri:

| Langkah | Metode | Tanggung jawab |
|---|---|---|
| 1 | `prepareOutputDirectory()` | buat direktori shm, tolak mulai bila sisa RAM < 256 MB |
| 2 | `purgeStaleArtifacts()` | buang output lebih tua dari 2 jam dan baris queue lebih tua dari 15 menit |
| 3 | `loadTranscodeSource()` | ambil baris video, playlist HLS, segmen `.ts` terurut, durasi, total ukuran |
| 4 | `enforceSourceQuota()` | batas non-admin 200 MB / 10 menit |
| 5 | `claimTranscodeSlot()` | di bawah lock eksklusif: pakai cache yang valid, buang yang rusak, klaim marker, lalu `System::claimQueueSlot()` |
| 6 | `writeConcatList()` | susun manifest concat ffmpeg dengan kutip tunggal di-escape |
| 7 | `resolveAudioFormat()` | codec, bitrate, kelayakan thumbnail, metadata ID3 |
| 8 | `buildFfmpegArgv()` | rakit array argv yang diteruskan ke `proc_open()` |
| 9 | `runFfmpeg()` | jalankan proses, stream stderr, laporkan progres, tegakkan timeout |
| 10 | `reportProgress()` | ubah penanda `time=` dari ffmpeg menjadi persentase |

Semua helper privat memakai satu konvensi: **kembalikan `null` untuk lanjut, atau
kembalikan array hasil akhir untuk berhenti**. `claimTranscodeSlot()` punya
keadaan ketiga — `null` berarti "lanjutkan transcode", array berarti "cache hit
atau kegagalan, berhenti di sini". Lock di langkah 5 dilepas dengan
`try`/`finally`, bukan di tiga titik keluar yang terpisah.

Dua hal dibuang, bukan dipindahkan:

- **Builder perintah kedua yang tidak terpakai.** Kode lama merakit `$cmd`
  (string shell) sekaligus `$tc_cmd` (array argv). Hanya `$tc_cmd` yang pernah
  masuk ke `proc_open()`; `$cmd` dibangun lalu dibuang. Keduanya sudah lama tidak
  sinkron — `$cmd` meminta `-c:v copy` sedangkan builder yang benar memakai
  `-c:v mjpeg` — sehingga salinan yang tak terpakai itu jebakan bagi siapa pun
  yang tanpa sengaja memperbaiki yang salah.
- **`escapeshellarg()` pada string mati tersebut.** Setelah dihapus, berkas ini
  tidak lagi menyusun string shell sama sekali; `TranscodeService` hanya
  memanggil ffmpeg lewat array argv.

`tests/unit/TranscodeArgvTest.php` mengikat invariant argv. Berkas ini ada karena
pemecahan sempat memperkenalkan regresi: `use_thumb` hanya diinisialisasi
di cabang `ogg` pada switch format, sehingga `mp3`/`m4a`/`flac` membaca variabel
yang belum diinisialisasi dan diam-diam menghasilkan audio tanpa cover art. Test-nya
memassert perilaku yang teramati (stream mana yang dipetakan, flag mana yang
muncul), bukan menyalin ulang builder-nya.

#### Finalisasi video di `DownloadService`

`finalizeVideo()` dipecah menjadi beberapa langkah yang masing-masing punya
satu tanggung jawab. Dua di antaranya perlu dicatat karena bentuknya menentukan
betapa amannya langkah itu:

**`runParallelFfmpeg()`** menjalankan beberapa proses ffmpeg sekaligus lalu
mengawasi sampai semuanya selesai. Ini bagian yang paling rawan salah:
kebocoran pipe, anak proses yang tidak pernah di-reap (zombie plus PID file
yang tak pernah dihapus), dan jalur timeout yang meninggalkan ffmpeg berjalan
di belakang.

Dipisah dari `finalizeVideo()` pada T19, saat metodenya 268 baris dengan
sembilan fase. Yang menentukan bentuknya: **ini tetap metode, bukan kelas
baru** (`FfmpegProcess`). Semua hook yang dibutuhkan ber-`protected` di
`TranscoderBase`, dan daftar anak proses (`$childProcesses`) adalah
state per-instance yang dipindai `terminateAllProcesses()` saat shutdown.
Kelas terpisah tidak bisa menjangkau itu tanpa melebarkannya jadi `public`
atau memindahkan daftar anak ke collaborator bersama — dan dua-duanya jatuh
persis di mekanisme yang tugasnya **mencegah** proses ffmpeg yatim ketika
request mati di tengah transcode. Seam-nya dibiarkan: begitu ada harness uji
yang bisa mengujinya ujung ke ujung, kelasnya bisa diekstrak tanpa menurunkan
logikanya dari nol.

Helper murni `DownloadService` dipisah ke dua trait di direktori yang sama:
`DownloadMetadataTrait` (parsing metadata yt-dlp, klasifikasi error, batas unduhan)
dan `DownloadPipelineHelpersTrait` (staging, rollback, job HLS paralel). Trait
dipakai oleh kelas yang sama sehingga state akuntansi antrean dan hook proses
anak di `TranscoderBase` tetap utuh; `runParallelFfmpeg()` tetap method kelas.

**Pemindahan ke HDD + pencatatan database** dibungkus dalam satu transaksi,
dan sifat pentingnya: kalau ada apa pun yang gagal di tengah, sistem TIDAK
boleh tertinggal setengah jadi — file sudah pindah tapi baris database belum
ada, atau sebaliknya. Karena itu `moveFile()` melempar, bukan mengembalikan
`false`, dan `catch` melakukan rollback database **ditambah** pembatalan efek
filesystem. Urutan pembatalannya penting dan tidak boleh dibalik:

1. rollback transaksi (baris database tidak jadi ada)
2. `rollbackFinalizeVideo()` (hapus folder target + thumbnail)
3. hapus folder kerja

`finalizeVideo()` sebagai pemanggil tidak perlu tahu detailnya — ia hanya
perlu tahu berhasil atau tidak; pesan errornya sudah di-emit di dalam.

### 6. `modules/core/System.php`

**Class:** `System` — queue management, storage monitoring, rate limiting.

Metode kunci — `forceStopQueue(int $id, string $task_type): bool`:
- **Kill PID inline** — membaca PID file dari `/tmp/meel_pids/` dan mengirim `SIGTERM` → `SIGKILL` secara langsung (tanpa dependency `Transcoder.php`, menghindari masalah output-before-headers di panel admin)
- Menghapus record queue dari `upload_queue` atau `transcode_queue`
- Mengembalikan `true` jika berhasil, `false` jika gagal

#### Verifikasi identitas PID (`killByPidFile`)

PID file bisa **basi**: kalau prosesnya sudah mati, OS akan mendaur ulang nomor
PID-nya untuk proses lain. Kill tanpa verifikasi berarti panel admin bisa
mematikan proses yang **tidak ada hubungannya**. Karena itu cmdline PID dicek
terlebih dahulu (`ffmpeg`, `ffprobe`, `yt-dlp`, `youtube-dl`, `setsid`, `sh`).

Dua kondisi gagal dibedakan secara sengaja:

| Kondisi | Sikap | Alasan |
|---|---|---|
| `/proc` tersedia, cmdline tidak cocok | **fail-closed** (tolak kill) | PID kemungkinan besar sudah didaur ulang — inilah yang dilindungi |
| `/proc` tidak tersedia (platform tanpa procfs, atau `hidepid`) | **fail-open** (kill tetap dilakukan) + `error_log` | Kita tidak bisa membuktikan apa pun; menolak kill akan membuat ffmpeg yatim selamanya |

Kalau PID adalah *process group leader*, kill diarahkan ke `-PID` sehingga
seluruh anak ffmpeg ikut mati. `kill -- -PID` memakai `--` agar PID negatif
tidak ditafsirkan sebagai opsi.

#### Record antrean tidak dihapus bila proses tak terbunuh

`forceStopQueue()` hanya menghapus record queue **bila tidak ada proses yang
menyelamatkannya perlu dibunuh**. Kalau PID file ada tapi kill ditolak,
record **dipertahankan** — kalau tidak, prosesnya akan jadi yatim permanen
tanpa jejak di DB dan tidak bisa lagi dihentikan dari UI.

Dua kondisi ini dibedakan lewat `TranscoderBase::hadPidFile()`, yang **wajib
dipanggil sebelum `killByPidFile()`** karena fungsi itu menghapus PID file di
akhir (sukses maupun gagal). Cases:

| Kondisi | Hasil |
|---|---|
| Tidak ada PID file (job selesai / belum mulai) | Record dihapus — queue tidak boleh macet |
| PID file ada, kill ditolak | Record dipertahankan, `error_log`, `return false` |

### 7. `modules/core/activity_logger.php`

Activity logging & IP Banning:
- `get_real_ip()` — Anti-Cloudflare masking
- `validate_and_format_ip()` — Normalize IP
- `get_access_method()` — Direct/Proxy/Cloudflare
- `get_connection_protocol()` — IPv4 vs IPv6
- `log_activity(...)` — INSERT INTO activity_log

Fitur: Guest auto-registration (ON DUPLICATE KEY UPDATE), session kick detection, stream.php throttling, device/page detection, IPv4-mapped IPv6.

### 8. `modules/core/helpers/` (utilitas global)

`helpers.php` kini shim yang me-require `helpers/main.php` + `modules/auth/loader.php`.
Fungsi-fungsi dibungkus `function_exists()` guard dan tersebar di subfolder per domain:
- `resolve_binary(array): string` — Binary path (MEEL_*_PATH override)
- `base_url(string): string` — Dynamic base URL (fallback via `meel_base_url_path()`, lihat `base_url.php`)
- `detectProtocol(): string` — HTTPS + Cloudflare
- `time_ago($timestamp)` — Waktu relatif (ID)
- `format_bytes($bytes)` — Ukuran file readable
- `music_thumbnail_url($thumbnail)` — Resolve thumbnail
- `video_thumbnail_sm_name(?string): string` — Turunkan nama varian 256px dari nama thumbnail
- `video_thumbnail_sm(?string): string` — Sama seperti di atas, tapi hanya mengembalikan nama bila file benar-benar ada
- `meel_is_default_thumbnail(string $name): bool` — True bila nama itu `default_thumb.jpg`/`default_thumb.webp` (case-insensitive, aman terhadap path)
- `meel_default_thumbnail_name(): string` — Nama file fallback yang disimpan di database (`default_thumb.webp`)
- `meel_default_thumbnail_asset(): string` — Path absolut sumber fallback yang dipaketkan di repo (`assets/img/video0.webp`)
- `meel_default_thumbnail_path(string $module = 'video'): string` — Path absolut fallback di dalam storage modul
- `meel_ensure_default_thumbnail(string $module = 'video'): bool` — Seed fallback ke storage bila belum ada (idempoten, file valid tidak pernah ditimpa)
- `meel_resolve_fallback_thumbnail(string $module = 'video'): string` — Nama fallback hanya bila file-nya benar-benar ada, selain itu string kosong
- `get_user_usage($username)` — Usage drive
- `get_user_role(mysqli, int): string` — 3-level cache
- `invalidate_user_role_cache()`
- `get_csrf_token()`, `verify_csrf_token()`
- `check_disk_space(int, string): array`, `require_disk_space(...)`
- `dir_size(string, int): float` — Cached directory size
- `get_audio_mime_type(string): string`
- `get_audio_format_label(string): string`
- `get_audio_format_description(string): string`
- `log_drive_operation(...)`
- `meel_validate_text_upload(string $path, int $max_bytes = 2097152): bool` — Validasi berkas teks hasil unggah

#### Validasi berkas teks hasil unggah

Lirik (`.lrc`, `.txt`) dan subtitle (`.vtt`, `.srt`) menerima jenis berkas yang
sama: teks murni, maksimal 2 MB, tanpa byte NUL, dan tanpa tag PHP. Aturan itu
dulu ditulis dua kali — satu di `helpers/lyrics.php`, satu di
`helpers/subtitle.php` — dengan badan fungsi yang identik byte per byte. Dua
salinan aturan keamanan berarti salah satunya bisa melenceng sementara yang
lain sudah diperketat.

Kini aturannya ada di `meel_validate_text_upload()` di
`modules/core/helpers/text_upload.php`. `validate_lyrics_file()` dan
`validate_subtitle_file()` menjadi pembungkus tipis, jadi semua pemanggil
lama tetap bekerja tanpa perubahan. `helpers/main.php` memuat berkas baru itu
sebelum keduanya. `TextUploadValidationTest` mengunci bahwa pembungkus dan
aturan bersama selalu selaras.

#### Titik muat helper penyimpanan

`modules/core/helpers/storage.php` sengaja tetap ada meski isinya nyaris
kosong: `main.php` memuatnya dengan satu baris, dan hampir 50 berkas di luar
tests/ memanggil fungsi-fungsinya. Memecah titik muat itu jauh lebih berisiko
daripada manfaatnya.

Isinya sudah dipecah per domain, mengikuti konvensi folder ini:

| Berkas | Isi | Fungsi |
|---|---|---:|
| `storage_paths.php` | base path, thumbnail, PID, guard mount | 14 |
| `storage_disk.php` | kapasitas disk, cache file, audit log | 8 |
| `storage_xsendfile.php` | deteksi & header X-Sendfile | 11 |
| `storage_stream.php` | validator cache + serving media | 9 |

Urutan `require` tidak boleh diacak, karena mengikuti arah ketergantungan:
`paths` → `disk` → `xsendfile` → `stream`. PHP menunda definisi fungsi sampai
berkas selesai dibaca, jadi urutan hanya penting untuk efek samping saat
muat — satu-satunya efek samping itu blok `MEEL_HDD_CHECKED` di
`storage_paths.php`. Semua definisi tetap dibungkus `function_exists()`, jadi
berkas aman dimuat berkali-kali.

#### Helper ekspor data (CSV, JSON, SpreadsheetML)

`admin/activity_log.php` dulunya punya dua blok ekspor dan total enam
definisi pemetaan baris yang identik: preamble XML SpreadsheetML, closure
`$xls_cell`, header antrean unggah, serta pemetaan enam kolom baris antrean.
Konsekuensinya bukan cuma berkas panjang — kalau satu kolom diubah, ada lima
tempat lain yang harus ikut berubah dan tidak ada yang memberi tahu kalau
lupa. Ekspor CSV bisa diam-diam punya kolom berbeda dari ekspor JSON.

Yang dikumpulkan di `modules/core/helpers/export.php` adalah bentuk, bukan isi
data: daftar kolom milik tiap dataset tetap didefinisikan di halaman yang
memakainya, karena itu domain data, bukan utilitas.

Dua perbedaan semantik yang harus dijaga:

- `meel_export_values()` memakai `??` untuk kolom yang punya `default` — kunci
  yang tidak ada **dan** kunci bernilai `null` sama-sama menghasilkan
  default. Kolom tanpa `default` meneruskan null apa adanya.
- `meel_export_map()` untuk kolom bertipe `int?` membaca nilai mentah, bukan
  hasil `??`. Kalau `default` ikut diterapkan lebih dulu, null berubah jadi
  `''` lalu jadi `0`: JSON yang tadinya `"user_id": null` tiba-tiba
  melaporkan `"user_id": 0`. Null berarti "tidak diketahui", 0 berarti
  "user 0".

#### Penamaan thumbnail video

Aturan ini berlaku di `Uploader.php` dan dipakai ulang di mana pun nama
varian perlu diturunkan:

| Jenis | Pola nama | Sumber |
|---|---|---|
| Thumbnail utama | `{folder_name}_thumb.webp` | `Uploader.php` |
| Varian 256px (sm) | `{folder_name}_thumb_sm.webp` | `Uploader.php` |
| Default (fallback) | `default_thumb.webp` / `default_thumb.jpg` | di-seed installer + runtime, tidak ikut dihapus |

Tiga hal yang sering bikin salah paham:

1. **`folder_name`, bukan `clean_name`.** `folder_name` berasal dari
   `meel_allocate_unique_dir()` sehingga dijamin unik; `clean_name` (hasil
   `getRomajiName()`) bisa sama antar video. Kalau thumbnail ikut memakai
   `clean_name`, dua video berjudul sama akan saling menimpa file thumbnail.
2. **Varian `_sm` sengaja TIDAK disimpan di DB.** Hanya `video.thumbnail` yang
   disimpan; keberadaan varian `_sm` dicek via `is_file()`. Karena itu scan
   "Cek Sinkronisasi Database" di admin memakai pengecualian yang sama agar
   varian tidak pernah dianggap sampah.
3. **`default_thumb.*` tidak pernah dihapus.** Semua jalur hapus (ganti
   thumbnail di `admin/edit-video.php`, hapus media di `fun-manage.php`, dan
   rollback di `Uploader.php`) meng-cek `meel_is_default_thumbnail()` dulu.
   Menghapus default thumbnail akan mematikan seluruh fallback gambar.

#### Fallback thumbnail yang benar-benar ada

Nama `default_thumb.webp` hanya berguna kalau file-nya benar-benar ada di
storage. Storage video yang dikonfigurasi tidak pernah berisi file itu, sehingga
video yang thumbnail-nya gagal dibuat menyimpan referensi ke file yang tidak
ada — dan gambar fallback-nya tidak pernah tampil.

Sekarang file fallback di-seed ke `video/upload/thumbnail/default_thumb.webp`
dari `assets/img/video0.webp` (WebP 1280x720 yang sudah dipakai sebagai fallback
Open Graph di halaman watch):

- **Saat instalasi**, `lib/install/storage.sh` menyalinnya ke direktori
  thumbnail video. Penyalinan lewat berkas sementara di direktori tujuan lalu
  `mv`, jadi rename-nya atomik dan instalasi yang terputus tidak meninggalkan
  file separuh. File yang sudah ada tidak pernah ditimpa.
- **Saat runtime**, `meel_ensure_default_thumbnail()` melakukan hal yang sama
  secara lazy, hanya bila file-nya belum ada.

`meel_resolve_fallback_thumbnail()` hanya mengembalikan nama `default_thumb.webp`
bila file itu benar-benar ada dan valid; kalau tidak, hasilnya string kosong.
Jadi ketika thumbnail tidak bisa dibuat, **nama thumbnail disimpan kosong** —
bukan referensi ke file yang absen — dan lapisan tampilan memakai placeholder
bawaan untuk nama yang kosong.

Aturan varian kecil (`_sm`) tetap sama seperti sebelumnya: hanya
`video.thumbnail` yang disimpan ke database, dan keberadaan varian `_sm` dicek
via `is_file()`.

### 9. `modules/core/CommentRenderer.php`

`render_comments()` — render komentar nested dengan 2 tema (video/music); `comment_preview()` — preview komentar terbaru untuk header kolom komentar.

### 10. `modules/core/GarbageCollector.php`

`GarbageCollector` (static methods) — auto-cleanup:
- Temp files di RAM disk (`/dev/shm/meel/*`) dan project `temp/`
- Guest accounts (>2 jam) dengan throttle (1x/jam)
- Room catur multiplayer terbengkalai via `cleanChessRooms()` (throttle 1x/jam):
  - Lobby basi: `black_joined = 0` dan dibuat >24 jam yang lalu
  - Game ditinggalkan di tengah: sudah dimulai, **tanpa event terminal** (`resign`/`draw_accept`/`disconnect`/`game_over`) dan tanpa aktivitas >7 hari (beserta riwayat `moves`)
  - **Game yang sudah selesai TIDAK pernah dihapus** — riwayatnya dipertahankan
- Expired rate limit cache via `RateLimiter::cleanup()`
- Antrean hapus tertunda (`temp/pending_delete.json`) via `cleanPendingFileDeletions()` (throttle 1x/5 menit, TTL entri 30 menit)
- Timeboxed execution (max 3 detik)
- `removeFile()`/`removeDirectory()` helper dengan guard `is_writable()` proaktif — subtree milik user lain dilewati dengan error log, bukan warning PHP

#### TTL cache media (`cleanCacheDirectory()`)

Setiap prefix cache punya TTL sendiri; file yang **masih** dalam TTL dipejamkan
(tidak dihapus):

| Prefix | TTL | Sumber |
|---|:---:|---|
| `media_stats_` | 30 detik | `media.php` |
| `admin_orphans` | 120 detik | `admin_data.php` |
| `dirsize_` | 300 detik | `storage.php` |
| `server_stats_info` | 300 detik | `System.php` |
| `xsendfile_roots` | 86400 detik | `storage.php` |
| `.tmp.<epoch>.<hash>` | 300 detik | temp yatim |

File dengan **prefix tak dikenal** dihapus bila lebih tua dari 1 hari (86400 detik).

> **Kenapa fallback ini pakai flag `$prefixMatched`, bukan `isset($ttlMap)`?**
> Versi lama menulis `if (!$expired && !isset($ttlMap))`. `$ttlMap` adalah array
> lokal yang **selalu** di-set sebelum loop, jadi `isset($ttlMap)` selalu `true`
> dan fallback tersebut menjadi dead code — file prefix tak dikenal tidak pernah
> dihapus dan `temp/cache/` tumbuh tanpa batas. Sekarang flag-nya mencatat
> "apakah ada prefix yang cocok" secara eksplisit, sehingga fallback benar-benar
> berjalan.

**Bagaimana TTL-nya sebenarnya diukur.** Keluarga cache tidak sepakat soal key
waktu: `media_stats_` dan `server_stats_info` menulis `ts`, `dirsize_` dan
`xsendfile_roots` menulis `time`, `admin_orphans` menulis `checked_at`. Karena
itu key-nya dicari berurutan, dan file yang tidak punya satu pun key itu jatuh
ke waktu modifikasi supaya tidak ada cache yang menggantung selamanya.

> **Shortcut yang diam-diam merusak seluruh tabel.** Pemeriksaan kedaluwarsa
> dulu membaca `meel_read_cache_file($path, 0, [], '')`, dan helper itu
> langsung mengembalikan `null` begitu TTL-nya `0` — artinya "belum kedaluwarsa"
> dibaca sebagai "sudah kedaluwarsa". Akibatnya **semua** file ber-prefix yang
> dikenal dihapus di setiap sweep, termasuk yang baru saja ditulis. Cache tidak
> pernah berlaku: statistik, ukuran direktori, dan daftar root xsendfile
> dihitung ulang di setiap request. Panggilan itu dihapus, dan pencarian key
> yang ditulis sebagai fallback-nya — dan tidak pernah terjangkau — kini jadi
> satu-satunya jalur.

**Di mana cache berada.** Kolektor mencari direktori lewat
`meel_media_cache_dir()`, helper yang sama dengan yang dipakai aplikasi.
Dulu ia punya salinan sendiri yang hanya melihat konstanta
`MEEL_MEDIA_CACHE_DIR` dan mengabaikan environment variable dengan nama yang
sama — jadi deployment yang mengatur cache lewat environment menulis ke satu
direktori sementara sweeper membersihkan direktori lain.

#### Guard keamanan orphan cleaner (`controllers/admin/admin_actions.php`)

Daftar orphan berasal dari cache 10 menit, jadi **tidak dipercaya buta**.
Sebelum menghapus, isi daftar diverifikasi ulang ke DB dan dua hal dikecualikan:
- varian thumbnail `*_sm.*` (tidak pernah masuk DB, hanya dicek via `is_file()`)
- berkas yang ternyata masih terdaftar di DB

#### Auto-increment `users` sengaja TIDAK di-reset

Historically setelah guest dihapus, `ALTER TABLE users AUTO_INCREMENT = MAX(id)+1`
dipakai untuk "membersihkan" nomor. Ini **dihapus** karena `auth/auth.php`
memvalidasi `$_SESSION['user_id']` langsung ke tabel `users`: id yang didaur ulang
berarti sesi milik user A bisa diam-diam menjadi user B. Sekarang nomor grows
monoton, dan `GarbageCollector::resetGuestsAutoIncrement()` (namamethodinggal
historis) hanya memanggil `cleanGuests()`.

### 11. `modules/auth/RateLimiter.php`

File-based rate limiter dengan `flock()` safety. Role-based (admin = unlimited, member = 2x).

| Endpoint | Max/Window | Keterangan |
|---|:---:|---|
| `like` | 30/menit | HTMX 429 HTML response |
| `comment` | 10/menit | Flash message redirect |
| `upload` | 3/jam | — |
| `transcode` | 5/jam | — |
| `auto_metadata` | 5/jam | CPU-intensive (ffprobe + ffmpeg) |
| `register` | 5/jam | Bucket **per-IP**, hanya sukses yang dihitung, loopback bebas |
| `api` | 60/menit | Generic fallback |

Perilaku fail-closed rate limiter didokumentasikan di **[Panduan Keamanan](security.md#api-rate-limiting)**.

Endpoint `transcode` diperiksa **sebelum** spend koin dan pekerjaan berat dimulai (urutan di `transcode.php`: rate-limit → validasi → spend); admin lolos tanpa batas (diteruskan ke `RateLimiter` internal).

### 12. `modules/exceptions/`

Tiga class exception yang extends `\RuntimeException`:

| Class | Deskripsi | Method Ekstra |
|---|---|---|
| `ProcessException` | Gagal proses eksternal (FFmpeg, yt-dlp) | `getCommand()`, `getExitCode()`, `getOutput()` |
| `DownloadException` | Gagal download URL | `getUrl()`, `getStage()` (validation/metadata/download) |
| `TranscodeException` | Gagal transcoding FFmpeg | `getInput()`, `getOutput()`, `getFfmpegLog()` |

### 13. `modules/transcoder/FfmpegUtils.php` (Trait)

Digunakan oleh `Uploader`, `TranscoderBase`, dan service-service `modules/transcoder/`:
```php
trait FfmpegUtils {
    protected function resolveBinary(array $candidates): string;
    protected function probeDuration(string $file): int;
    protected function generateSpriteAndVTT(string $video, string $work_folder): void;

    // Helper filesystem — tanpa @ suppression (lihat Konvensi Keamanan Filesystem)
    protected function ensureDir(string $dir, int $perms = 0755): bool;
    protected function removeFile(string $path): void;
    protected function removeDir(string $dir): void;
    protected function moveFile(string $src, string $dst): bool;  // Aman lintas device (RAM → HDD)
}
```

> Catatan: `cleanupDir()` (alias `removeDir()`) telah dihapus — tidak ada pemanggilnya di seluruh project; gunakan `removeDir()` langsung.

Helper `moveFile()` membandingkan device ID `stat()` sebelum mencoba `rename()`: pemindahan dari RAM disk (`/dev/shm`) ke USB HDD adalah kasus lintas-device yang normal, sehingga kegagalan `EXDEV` yang diduga dilewati sama sekali dan fallback copy+unlink berjalan tanpa warning menyesatkan.

### 14. `modules/core/japanese.php`

Pemrosesan teks Jepang:
```php
function getRomajiName(string $text): string;           // Kana → Romaji untuk filename
function analyzeJapaneseText(string $text): array;       // MeCab analysis → [romaji, english]
function getMecabPath(): string;                         // MeCab binary resolver
```

### 15. `modules/core/bootstrap.php`

Bootstrap terpusat: auto-detect `MEEL_ENV`, konfigurasi error reporting per environment, set `MEEL_BASE_URL`, default timezone.

#### Jam aplikasi

Zona waktu diset **tanpa syarat** — `date_default_timezone_set()` jalan apa pun
yang kata `php.ini`. Dulu ada penjaga `if (!ini_get('date.timezone'))`, tetapi
default PHP untuk directive itu adalah "UTC", jadi `ini_get()` selalu
mengembalikan "UTC" dan penjaga itu tidak pernah jalan. Hasilnya, jam aplikasi
berbeda antar SAPI: CLI memakai UTC, Apache memakai Asia/Jakarta.

 itu penting karena MySQL mengonversi kolom `TIMESTAMP` memakai `time_zone`
**sesi** saat membacanya. Jadi nilai yang ditulis sebagai string jam PHP lalu
dibaca kembali sebagai string jam MySQL akan melewati geseran tujuh jam setiap
kali kedua sisi berbeda. Gejalanya: hitung mundur MEeLCoin yang kembali ke
lima jam tiap refresh, dan indikator "online" di panel admin yang bertentangan
dengan kenyataan.

Dua aturan menjaga jam tetap satu:

| Aturan | Di mana |
|---|---|
| PHP selalu jalan di zona waktu aplikasi (`MEEL_TIMEZONE`, default `Asia/Jakarta`) | `modules/core/bootstrap.php` |
| `time_zone` sesi MySQL disejajarkan dengan offset PHP di setiap koneksi | `auth/config.php` |

Dengan keduanya, timestamp yang ditulis PHP lalu dibaca MySQL adalah instants
yang sama, dan kode yang membandingkan kolom database dengan jam PHP
(`strtotime($row['last_activity'])`) jadi benar. `DateTimeSourceTest` menjaga
kedua aturan itu, dan menyimpan daftar eksplisit berkas yang memang sengaja
mencampur jam database dengan jam PHP.

### 15a. `modules/core/base_url.php`

Perhitungan **base URL terpusat** — satu-satunya sumber kebenaran untuk path base URL proyek (relatif terhadap `DOCUMENT_ROOT`):

```php
function meel_base_url_path(): string;   // Root proyek relatif DOCUMENT_ROOT (mis. "/MEeL")
```

Dipakai oleh `bootstrap.php` (fallback `MEEL_BASE_URL`), `auth/config.php`, `auth/config.example.php`, dan fallback `base_url()` di `helpers.php`. Dihitung dari lokasi file ini (`dirname(__DIR__, 2)`), bukan dari `dirname(SCRIPT_NAME)` — sehingga konsisten untuk semua halaman di subdirektori (admin/, video/, dll).

### 15b. Halaman Error (`err/`)

Error handling terpusat di satu halaman dinamis `err/index.php` — konten & tema menyesuaikan sumber error:

| File | Fungsi |
|---|---|
| `err/index.php` | Halaman error dinamis terpadu — dipanggil via `?code=...` |
| `err/offline.php` | Halaman offline PWA (fallback service worker) — wajib dipertahankan |

**Parameter `err/index.php`:**

| Param | Nilai | Efek |
|---|---|---|
| `code` | `denied` / `not_found` / `banned` / `revoked` / `maintance` | Jenis error + status HTTP (403 / 404 / 403 / 401 / 503). Default `not_found` |
| `reason` | teks | Baris alasan tambahan (dipakai redirect IP-ban) |

**Adaptasi sumber:** modul asal dideteksi dari `HTTP_REFERER` (video/music/books/drive/admin/profile) → warna aksen + label sumber berubah otomatis. Deteksi ini memakai `meel_same_origin_referer()`, jadi referer dari host lain diabaikan.

**Target tombol "Kembali" di halaman ini** selalu beranda (`index.php`) — halaman error butuh satu jalan keluar yang pasti, bukan halaman yang mungkin juga bermasalah.

> Parameter `?back=` pernah disebut di dokumen ini, tapi tidak pernah ada
> implementasinya. Sengaja tidak ditambahkan: parameter query yang menimpa
> tujuan redirect adalah celah open redirect kalau tidak divalidasi.

### 15c. Shortcut Keyboard

Shortcut keyboard diimplementasikan dalam JavaScript dan di-guard oleh `assets/js/shared/keyboard.js` (`meelKeyShortcutIgnored()`) — mencegah shortcut aktif saat mengetik di input, menahan modifier key (Ctrl/Alt/Meta), atau saat key di-repeat.

**Video Watch (`assets/js/video/watch/`):**

Saat Auto Next mengganti video, thumbnail tujuan menutup frame video sebelumnya
hingga gambar thumbnail selesai dimuat dan playback video baru mulai. Jika
thumbnail gagal dimuat, penutup dilepas setelah playback baru mulai.

| Key | Aksi | Sumber |
|-----|------|--------|
| `0–9` | Loncat ke 0–90% durasi | Plyr default |
| `Space / K` | Play / Pause | Plyr default |
| `←` / `→` | Mundur / Maju (seek) | Plyr default |
| `↑` / `↓` | Volume naik / turun | Plyr default |
| `M` | Mute / Unmute | Plyr default |
| `F` | Layar penuh | Plyr default |
| `C` | Toggle caption | Plyr default |
| `L` | Toggle loop | `misc.js` |
| `A` | Toggle auto-next | `misc.js` |
| `S` | Toggle AI Upscale | `misc.js` → `toggleUpscale()` di `upscaler.js` |
| `B` | Toggle ambient glow | `misc.js` → `toggleGlow()` di `player-events.js` |
| `N` | Video berikutnya | `mini-player.js` |
| `I` | Toggle mini player | `mini-player.js` |

> **Dikunci saat modal resume terbuka.** Selama modal "Lanjutkan Sesi?" tampil,
> `meelResumeModalActive` bernilai `true` dan seluruh pintasan di atas
> dinonaktifkan (kecuali `Esc`), sehingga video tidak bisa dikendalikan di
> belakang layar. `←` / `→` dipakai untuk berpindah pilihan mengikuti posisi
> tombol — **← Lanjut**, **→ Ulang**; `Home` / `End` ke pilihan pertama/terakhir,
> lalu `Enter` atau `Spasi` menjalankan pilihan yang disorot.
> Dijaga oleh `window` listener fase `capture` di `assets/js/shared/resume-modal.js`
> yang beating Plyr (`window` bubble) dan `mini-player.js` (`window` capture).

Troubleshooting ikon/HTMX didokumentasikan di **[Panduan Troubleshooting](troubleshooting.md#masalah-ikon)**.

**Music Watch (`assets/js/music/watch/`):**

| Key | Aksi | Sumber |
|-----|------|--------|
| `0–9` | Loncat ke 0–90% durasi | Plyr default |
| `Space / K` | Play / Pause | Plyr default |
| `←` / `→` | Mundur / Maju (seek) | Plyr default |
| `↑` / `↓` | Volume naik / turun | Plyr default |
| `M` | Mute / Unmute | Plyr default |
| `L` | Toggle loop | `misc.js` |
| `E` | Toggle equalizer | `misc.js` |
| `V` | Toggle visualizer | `misc.js` |
| `I` | Kembali ke library / mini player | `misc.js` |

### 16. `modules/media/SearchEngine.php`

**Class:** `SearchEngine` — FULLTEXT search engine (video, music, books) dengan sanitizer query:

```php
class SearchEngine {
    public const VIDEO_LIMIT    = 20;
    public const MUSIC_LIMIT    = 20;
    public const MIN_SEARCH_QUERY = 3;   // Query pendek (< 3) tidak diproses
    public const MAX_SEARCH_QUERY = 255; // Batas panjang query

    public function __construct(mysqli $db_connection);
    public function parseParams(): array;                    // q (sanitized), offset, dll.
    public static function sanitizeQuery(string $q): string; // FULLTEXT-safe: buang operator murni, seimbangkan kutip, buang asterisk di awal token
    public function searchVideo(array $params): array;
    public function searchMusic(array $params): array;
    public static function clearCache(): void;
}
```

**Perilaku kunci:**
- `sanitizeQuery()` bersifat **public static** — dipakai semua entry point search
  sehingga sintaks FULLTEXT selalu valid (tidak ada `mysqli_sql_exception` pada input malformed).
- `parseParams()` membaca `$_GET['search']` + `$_GET['offset']`; offset ikut
  dalam **cache key**, sehingga pagination tidak pernah menyajikan halaman basi.
- `searchVideo()` / `searchMusic()` selalu menghitung **total** — termasuk untuk
  hasil kosong — sehingga `hasMore` dan metadata pagination dapat dipercaya
  (memperbaiki tampilan progres "1/1 → 2/1" yang salah).
- `MIN_SEARCH_QUERY = 3` — query lebih pendek diabaikan (efisiensi index)

### 17. `modules/autoload.php`

Class-map via `spl_autoload_register()`. Auto-load 19 class dari `modules/core/`, `modules/media/`, `modules/transcoder/`, `modules/auth/`, `drive/`, dll.

### 18. WatchController (`controllers/api/WatchController.php`)

```php
class VideoWatchController { public function getViewData(): array; }
class MusicWatchController { public function getViewData(): array; public function requireMedia(): void; }
```

### 19. Migration System (`database/migrate.php`)

Migration system bersifat **idempotent** — aman dijalankan berulang kali. Tabel `db_version` melacak migrasi mana yang sudah dijalankan (satu baris per versi, setiap versi hanya dieksekusi sekali).

> ⚠️ **Baca dulu kalau pernah melihat nomor migrasi yang berbeda.**
>
> Nomor **v1–v15 adalah riwayat lama** yang sudah di-*redunisasi* pada
> 17 Sep 2026 dan kini terkonsolidasi menjadi **v1** — v13 (MEeLCoin), v14
> (index `view_logs`), dan v15 (tabel `user_notifications`) semuanya tercakup
> di dalamnya. Nomor **v2 ke atas dihitung ulang dari nol** setelah reset, dan
> baris `db_version` dibersihkan menjadi `{1..5}`; loop hanya mengeksekusi
> versi `> MAX(db_version)`.
>
> Jadi dokumen atau kode yang menyebut "Migration v9" atau "v15" sebagai
> **versi aktif** memakai angka legacy — bukan bug.

**v1 — konsolidasi skema (hasil redunisasi legacy v1–v15)**

| Apa yang di-Sync | Detail |
|---|---|
| FULLTEXT indexes | Pencarian `video`, `music`, `books` |
| Performance indexes | `upload_date` pada video, music, books, drive_files |
| Foreign keys | `upload_queue`, `transcode_queue`, `drive_files` → `users.id` |
| Tipe title | `VARCHAR(255)` → `TEXT` (video, music, books) |
| Tabel activity_log | Audit trail untuk aksi user |
| UNIQUE KEY | `users.username` (dedup akun guest) |
| Kolom role | `varchar(20)` — mendukung admin, member, user, guest |
| Kolom MFA | `mfa_secret`, `mfa_backup_codes`, `mfa_enabled` |
| Index comments | Komposit `(video_id, created_at)` & `(music_id, created_at)` |
| Unique key interactions | Dipisah menjadi `(user_id, video_id)` & `(user_id, music_id)` |
| Sistem MEeLCoin | Kolom `meelcoin` + `meelcoin_last_refill`, tabel `site_settings`, `meelcoin_log` |
| Index view_logs | `(video_id)`, `(music_id)` — percepat `syncViewsFromLogs` |
| user_notifications | Sistem notifikasi untuk like, reply, MEeLCoin, chat admin |

**v2 — normalisasi state MEeLCoin**

| Apa yang di-Sync | Detail |
|---|---|
| Biaya upload MEeLCoin | `meelcoin_upload_cost` & `meelcoin_advanced_cost` dinormalkan minimum `1` (biaya `0` membuat `spend()` tidak memotong apa pun) |

**v3 — indeks hot query + FK komentar**

| Apa yang di-Sync | Detail |
|---|---|
| `activity_log` | `(created_at)`, `(user_id, created_at)`, `(action, created_at)` — feed admin (urut waktu), filter per-user & per-aksi |
| `upload_queue` | `(status, created_at)` (poll status antrean), `(user_id, media_type, id)` (daftar antrean per user/media) |
| `transcode_queue` | `(status)` (poll), `(created_at)` (histori) |
| `interactions` | `(video_id, type)`, `(music_id, type)` — count like/dislike per media |
| `users` | `(role, is_active, last_activity)` (listing admin + deteksi idle), `(last_activity)` |
| FK `comments.video_id → video.id` | `ON DELETE CASCADE`; baris orphan dibersihkan dulu sebelum FK dipasang |
| Buang indeks redundan | `site_settings.idx_setting_key`, `view_logs.idx_vl_user_video` (duplikat terhadap UNIQUE/PRIMARY) |

**v4 — indeks coalescing notifikasi**

| Apa yang di-Sync | Detail |
|---|---|
| `user_notifications` | `idx_un_user_type_created (user_id, type, created_at)` — menopang lookup coalescing `like` sekaligus covering untuk query pruning retensi. Tanpa ini `isCoalesced()` menyisir seluruh baris notifikasi pengguna tersebut per-press like |

**v5 — FK `interactions`**

| Apa yang di-Sync | Detail |
|---|---|
| Bersihkan baris yatim | `interactions` yang `user_id`/`video_id`/`music_id`-nya sudah tak ada dihapus lebih dulu |
| FK `interactions.user_id → users.id` | `ON DELETE CASCADE` |
| FK `interactions.video_id → video.id` | `ON DELETE CASCADE` |
| FK `interactions.music_id → music.id` | `ON DELETE CASCADE` |

**v6 — rekam biaya MEeLCoin di antrean (dasar refund pengembalian)**

| Apa yang di-Sync | Detail |
|---|---|
| `upload_queue` / `transcode_queue` | Kolom `coin_cost` (MEeLCoin yang benar-benar dipotong saat job dibuat) dan `coin_refunded` (0/1, mencegah refund ganda) |
| Indeks sweeper | `idx_uq_status_created`, `idx_tq_status_created` untuk mencari baris macet |

> **Mengapa biaya harus disimpan, bukan dihitung ulang?** Kalau sweeper menghitung
> ulang dari `site_settings`, dan admin mengubah harga setelah user upload,
> jumlah yang dikembalikan akan meleset — user mendapat kurang atau lebih.
> `coin_cost` merekam **angka saat transaksi terjadi**, jadi hasilnya selalu benar.

Refund-nya sendiri berjalan dalam satu transaksi: baris antrean dikunci dengan
`FOR UPDATE`, `MeelCoin::refund()` dijalankan, dan baru setelah itu
`coin_refunded` di-set ke 1. Langkah yang gagal membatalkan seluruh
transaksi — jadi user tidak mungkin menerima koinnya kembali tanpa penanda
terpasang, atau penanda terpasang tanpa koin yang kembali.
`refundQueueRow()` memegang transaksinya; kunci dan penanda dipisah jadi
helper sendiri supaya urutannya tetap terbaca.

Catatan migrasi:

- Pemasangan FK memakai **existence check** via `information_schema` (`meel_mig_add_fk`) — menolak FK ganda, baik yang sudah bernama sama maupun FK lain pada kolom yang sama dengan nama constraint berbeda.
- Entri FULLTEXT + `idx_*_upload_date` tetap dipertahankan di **v1 selain** sudah ada di `schema.sql` — idempoten (`has_index`) dan menopang DB lama yang belum pernah import schema terbaru; instalasi segar cukup import `schema.sql`.

> Fresh install pakai `database/schema.sql` (import langsung). Migration untuk **database yang sudah ada** agar sync ke skema terbaru.

> 💡 **Modul Rhythm (MEeL!Mania) TIDAK memakai migration system utama.** Tabel
> `rooms`, `moves`, `arcade_song`, & `arcade_score` dibuat lewat
> `arcade/schema.sql` + `arcade/migrate.php` (ekstensi terpisah —
> lihat [Arcade Collection](#21a-ekstensi-arcade-arcade)).

### 20. MFA System

Multi-Factor Authentication (TOTP) melindungi akun user:

| File | Fungsi |
|---|---|
| `auth/mfa_setup.php` | Setup MFA — generate secret, scan QR/barcode, verifikasi TOTP, backup codes |
| `auth/mfa_verify.php` | Verifikasi TOTP setelah login — rate limit 10 percobaan gagal, lock 5 menit |
| `admin/mfa_reset.php` | Admin reset MFA user yang kehilangan akses Authenticator |
| `controllers/system/mfa.php` | Backend controller — AJAX verify, regenerate backup codes, email backup |

**Flow:** `login.php` → cek `mfa_enabled` → redirect `mfa_verify.php` → valid TOTP → set session penuh

**Helper functions** (di `modules/auth/helpers/mfa.php`):
```php
function generate_mfa_secret(): string;      // Base32 random secret
function generate_totp(string $secret): string;// TOTP kode 6 digit
function verify_totp(string $secret, string $code): bool; // Verifikasi dengan window ±1
function generate_backup_codes(): array;      // 8 backup codes (6 digit, password_hash/bcrypt)
function verify_backup_code(string $stored, string $code): array; // Verify + consume code
```

### 21. Chess (`arcade/chess/`) — Ekstensi Arcade

> ⚠️ **Bagian dari ekstensi arcade** — tidak ada di MEeL-HUB core. Folder
> `arcade/` diinstal secara terpisah. Lihat [§21a](#21a-ekstensi-arcade-arcade).

Modul catur dengan tiga mode: **Lawan Teman** (lokal, 2 pemain satu perangkat,
papan berbalik setiap langkah), **Lawan Komputer** (AI lokal), dan
**Multiplayer LAN** (room + polling). Istilah UI memakai bahasa Indonesia:
Skak, Skakmat, Remis, Menyerah, Riwayat Langkah, Promosi Bidak, Tingkat
Kesulitan AI, Kode Room, Tawarkan Remis, Putar Papan, Ulangi/Mulai Ulang, dan
Main Lagi. Mode bot punya lima tingkat kesulitan MEeL (Mudah, Sedang, Sulit, Ahli,
Berbahaya/Extreme) serta bot **Stockfish Lite** dan **Stockfish** penuh dengan
pilihan model lebih dulu, dan **MEeL-Lens** menyediakan ulasan permainan dengan
engine lokal. Permainan lokal/vs-AI juga mendukung urungkan (satu ply di lokal;
langkah manusia + balasan bot di vs-AI) dan menyerah, game riwayat tersimpan bisa diekspor sebagai PGN, serta dua level
upgrade berbasis WASM (`expert-upgrade` 4 dtk, `extreme-upgrade` 6 dtk)
menjalankan pencarian MEeL-Chess di Web Worker. UI tingkat kesulitan menampilkan
lima tingkat standar lebih dulu, lalu grup terpisah **Mode Upgrade** berisi `Expert Upgrade` / `Extreme Upgrade` dengan catatan bahwa keduanya lebih kuat dari
level standar padanannya; keunggulan relatif head-to-head adalah +417 untuk
`expert-upgrade` vs `expert`, +374 untuk `extreme-upgrade` vs `extreme`, dan
+280 untuk `expert-upgrade` vs `extreme` JS
(`h2h-20261225-extreme-vs-expert-upgrade`). Target ~2500 dan ringkasan
pra-optimasi ~2476 (IK 95% 2419–2540) tetap menjadi kaveat
belum-beracuan/relatif di halaman benchmark, bukan label ringkas tombol.
Permainan lokal dan vs AI juga mendukung riwayat lokal browser
(maksimal 50 game, UI ringkasan/filter/hapus banyak yang didesain ulang), ulasan
tersimpan/lanjut, umpan balik **Belajar** terkunci per game (kedua sisi di lokal,
hanya langkah manusia vs AI, klasifikasi pasca-langkah saja), serta cache-first otomatis Stockfish Lite/Full (pemuatan pertama dari server lokal,
selanjutnya Cache Storage lebih dulu dengan fallback server lokal) dengan
fallback CDN unpkg on-demand hanya bila aset lokal tidak ada, card setup nama pemain sebelum bermain **Lawan Teman**
dengan nama tampil di strip papan/riwayat, serta label hasil riwayat yang jelas
(bot/pemain atau nama lokal + warna, alasan seri termasuk sisi stalemate/tiga
pengulangan/materi tidak cukup); permainan LAN/online tidak disimpan lokal dan
tidak mendapat bantuan engine. Tidak ada database server atau API baru untuk fitur lokal ini;
unduhan Full remote menghubungi sumber CDN unpkg yang dipatok hanya setelah
persetujuan.

**Pemilihan mode lewat URL** (`index.php`):

| URL | Mode |
|---|---|
| `index.php` | Lawan Teman (lokal, default) |
| `index.php?bot=easy` / `?bot=medium` / `?bot=hard` / `?bot=expert` / `?bot=extreme` | Lawan Komputer dengan tingkat kesulitan Mudah/Sedang/Sulit/Ahli/Berbahaya; alias `mudah`/`normal`/`sukar`/`ahli`/`master`/`berbahaya`/`ekstrem` tetap diterima, nilai tidak dikenal jatuh ke `easy` |
| `index.php?lan` atau `?lan=1` / `?lan=menu` | Menu Multiplayer LAN (pilih warna); wajib login |
| `index.php?lan=CODE` | Langsung membuka room; peserta lama melanjutkan sebagai warna semula, non-peserta bergabung sebagai Hitam bila slot kosong; wajib login |

Parameter `lan` diprioritaskan bila digabung dengan `bot`. Parsing dilakukan
server-side di `controller/boot_config.php`; request LAN tanpa sesi login
diarahkan ke halaman login, dan semua controller LAN tetap memeriksa sesi,
CSRF, keanggotaan room, serta giliran.

| File | Fungsi |
|---|---|
| `index.php` | Markup papan 8×8 dengan koordinat a–h/1–8, strip pemain di atas & bawah papan (nama warna, subjudul peran, bidak tertangkap, badge materi `+n`, highlight giliran), status bar di atas papan (badge status + chip Kode Room `Room CODE · Putih/Hitam`), Riwayat Langkah di kolom kanan dengan kartu/panel Mode Belajar tepat di bawahnya pada semua ukuran layar, kartu aksi online, panel navigasi inline yang menjadi drawer hamburger setelah langkah pertama, setup bot model-first (**MEeL**/**Stockfish Lite**/**Stockfish**), kontrol **Main sebagai** (Putih/Hitam) + tombol **Mulai** di mode bot, status simpan game, tombol/badge riwayat di header, card review game-over (alasan, coach, statistik, tombol Ulasan Permainan), tampilan riwayat/penyimpanan, tampilan MEeL-Lens, modal (promosi, pilih warna, game over), tombol tiga mode, tombol muat permainan terakhir, tombol mute suara; menyuntikkan `window.MEEL_CHESS_BOOT` |
| `controller/boot_config.php` | Parser parameter URL (`?bot`, `?lan`, `?lan=CODE`) + flag wajib login |
| `assets/model-chess/meel-default/engine.js` | Facade default `ChessGame` di direktori model; menyuntikkan `sounds` ke rules/state eager dan memuat modul AI (`evaluation.js`, `search.js`, `ai.js`) secara lazy lewat `loadAi()` |
| `assets/model-chess/meel-default/{constants,rules,state,evaluation,search,ai}.js` | Modul AI lokal MEeL-Chess: konstanta/Zobrist/PST/kesulitan, aturan/generasi langkah/FEN/hash/terminasi/`executeMove`, apply/undo state, evaluasi tapered, pencarian (PVS, quiescence, TT, null-move, LMR, killer/history, SEE, deadline, repetisi), dispatch AI dan `lastSearchInfo` (`level`, `depth`, `nodes`, `timeMs`, `scoreCp`, `scoreMate`, `ttHits`, `ttStores`, `nullCuts`, `lmrReductions`, `killerCuts`, `pvsSearches`, `pvsResearches`, `checkExtensions`); perbaikan keandalan mencakup stalemate/checkmate/materi tidak cukup di quiescence, hash en passant legal, seed repetisi historis, dan abort deadline rekursif dengan rollback state/TT |
| `assets/js/opening-book.js` | Buku pembukaan 24 garis, 8 ply untuk permainan lokal/vs-AI normal di semua level; benchmark, harness, dan engine ulasan memakai opening sendiri atau pencarian langsung |
| `assets/js/chess-db.js` | IndexedDB lokal browser `meel-chess` v1 (`games`, `reviews`, `settings`, `engineCache`), fallback memori saat IndexedDB tidak tersedia, batas 50 game, ambang peringatan riwayat (40/45), helper game/review/setting/metadata engine |
| `assets/js/last-game.js` | Snapshot `localStorage` lokal browser (`meelChessLastGame`) untuk permainan lokal/vs-AI terakhir: memvalidasi dan menyimpan langkah, mode, pengaturan AI, nama pemain lokal, orientasi papan, petunjuk tersimpan, state Belajar terkunci, dan hasil terminal (termasuk sisi stalemate dan pemenang menyerah); membersihkan data rusak; mengecualikan permainan LAN/online |
| `assets/js/result-format.js` | Formatter hasil riwayat bersama: bot/pemain menang dengan warna di vs-AI memakai `playerColor` manusia yang tersimpan (fallback `aiColor` lama), nama pemain lokal menang dengan warna, label alasan seri (3 langkah berulang, tidak ada langkah legal dengan sisi, kehabisan bidak, aturan 50 langkah, kesepakatan), dan `humanAccuracyForGame` yang membatasi akurasi riwayat ke sisi manusia di vs-AI; menormalkan nama pemain |
| `assets/js/history.js` | Tampilan riwayat/penyimpanan yang didesain ulang: kartu ringkasan (total game, ulasan selesai, rata-rata akurasi sisi manusia vs-AI; ulasan lokal dikecualikan), filter mode/status ulasan, urutan terbaru/terlama, daftar game tersimpan dengan status ulasan dan akurasi sisi manusia vs-AI, buka game tersimpan di MEeL-Lens, unduh **Ekspor PGN** per game tersimpan, pilih banyak dan hapus satu/terpilih/semua dengan konfirmasi, peringatan mendekati batas/penuh, perkiraan pemakaian penyimpanan |
| `assets/js/pgn.js` | Serializer PGN untuk record game lokal/vs-AI tersimpan: header event/site/tanggal/Putih/Hitam/Hasil, movetext SAN dengan nomor langkah, dan helper nama berkas `.pgn` yang aman |
| `assets/js/undo.js` | Penentu kedalaman undo (1 ply lokal; 1/2 ply vs-AI sesuai balasan bot yang tertunda; diblokir online/game over) dan helper pemulihan papan berbasis replay |
| `assets/js/learn.js` | Analisis Belajar langsung terkunci per game: kedua sisi di permainan lokal atau hanya langkah manusia vs AI; indikator klasifikasi/penjelasan/akurasi/evaluasi/langkah terbaik pasca-langkah; model dapat dipilih (Stockfish Lite default depth 8/180 ms, Stockfish Full depth 10/300 ms, atau MEeL-Chess) dengan rantai fallback; jeda/lanjut saat visibilitas tab berubah, antrean pasangan langkah manusia terbaru, payload ulasan di memori disimpan saat game selesai |
| `assets/js/meel-wasm.js` | Klien Web Worker untuk engine WASM MEeL-Chess mode upgrade (`expert-upgrade` 4 dtk, `extreme-upgrade` 6 dtk) dengan timeout init/search, pembatalan lewat terminasi worker, dan error yang aman untuk fallback |
| `assets/model-chess/meel-upgrade/` | Runtime WASM upgrade yang di-commit: `engine.wasm.br` Brotli (323.481 byte / ~316 KiB dengan NNUE, stack WASM 1 MiB) dimuat langsung ke `WebAssembly.instantiate` oleh module worker; `.wasm` mentah, loader Emscripten, source C++, dan skrip build adalah artefak lokal yang tidak di-track |
| `assets/js/engine-cache.js` | Helper resolusi engine sisi browser tanpa UI pengelolaan cache: pemuatan pertama Stockfish Lite/Full lokal mengunduh worker+WASM dari server lokal lalu menyimpannya otomatis di Cache Storage; pemuatan berikutnya cache-first dengan fallback server lokal bila cache kosong, terhapus, tidak tersedia, atau tidak dapat ditulis (langsung ke server lokal bila Cache Storage tidak didukung); fallback Full remote menyimpan sementara byte JS+WASM terdekode terverifikasi secara internal di Cache Storage `meel-chess-engines-v1` tanpa `Content-Encoding` setelah persetujuan eksplisit (CDN unpkg dipatok, cache probe HEAD 20 dtk), verifikasi ukuran terdekode (Full `99,169,054` byte) dan SHA-256, Full dinonaktifkan bila sumber lokal dan remote gagal |
| `assets/js/ui-select.js` | Peningkatan progresif select native: listbox/trigger aksesibel, dukungan keyboard/ARIA, mempertahankan ID dan nilai select native |
| `assets/js/assets.js` | Satu set bidak SVG resmi Cburnett (12 bidak, CC BY-SA 3.0) yang dipakai papan, modal promosi, dan bidak tertangkap di strip pemain |
| `assets/js/audio.js` | Suara kayu disintesis WebAudio tanpa aset eksternal (opsi B): burst noise terfilter + body sine — tock langkah, ketukan capture berlapis, dua tock castling ~90 ms, chime dua nada skak, arpeggio promosi naik, frasa turun game over; master gain kecil, AudioContext lazy + resume saat gestur, pitch jitter; API `muted`/`setMuted`/`toggleMuted`/`isMuted`, preferensi di `localStorage` key `meelChessMuted` (`"1"`/`"0"`) |
| `assets/js/lens.js` | MEeL-Lens UI/sesi: membangun snapshot posisi dari riwayat, papan ulasan, navigasi langkah, grafik evaluasi, move list + klasifikasi, akurasi, coach card, progres/stop, preset Cepat/Seimbang/Mendalam, pemilihan engine dari registry, hidrasi/penyimpanan ulasan tersimpan, dan replay game tersimpan |
| `assets/js/lens-analysis.js` | Fungsi murni ulasan: konversi skor/mate ke win%, formula akurasi dari win-loss, klasifikasi langkah (Brilian/Bagus/Tricky/Buku/Terbaik/Sangat Baik/Baik/Tidak Akurat/Kesalahan/Terlewat/Blunder, plus Terpaksa terpisah), `detectSacrifice` SEE bersama (bidak bergerak ≥3 pion, kerugian bersih ≥2, filter langkah legal lawan opsional) yang mengembalikan `sacrifice`/`tricky` pada `classifyMove`, ringkasan akurasi per warna, dan format evaluasi |
| `assets/js/lens-engines.js` | Registry engine review (`stockfish` Stockfish Lite, `stockfish-full` Stockfish, `meel` MEeL-Chess) + adapter; Stockfish berjalan di Web Worker UCI (pemuatan cache-first otomatis untuk Lite/Full lokal, fallback remote terverifikasi yang disimpan sementara hanya bila Full lokal tidak ada) dengan opsi per panggilan, MEeL-Chess memakai `getBestMove()` pada posisi yang diputar ulang; juga dipakai bot Stockfish |
| `assets/model-chess/stockfish/` | Worker JS Stockfish 19 Lite Single dan full Single (bawaan) + WASM single-thread untuk bot dan MEeL-Lens, GPL-3.0; menyertakan `Copying.txt` dan `AUTHORS`; `.wasm.br` Lite di-commit, sedangkan `.wasm.br` penuh dan berkas `.wasm` mentah diabaikan Git/lokal opsional (Brotli penuh melebihi batas unggah proyek) dan worker+WASM Lite/Full lokal di-cache otomatis saat pertama dipakai lalu dilayani cache-first dengan fallback server lokal; WASM Full beralih ke CDN unpkg on-demand hanya bila lokal tidak ada; `.htaccess` menambahkan `application/wasm`, `Content-Encoding: br`, dan memetakan permintaan `.wasm` ke `.wasm.br` bila browser menerima Brotli |
| `assets/js/main.js` | Render papan + koordinat, overlay setup nama pemain **Lawan Teman** sebelum mulai (nama tampil di strip pemain dan disimpan), drag-and-drop Pointer Events (mouse + sentuhan) dengan legal dot/ring, ghost, hover, ambang 5 px, eksekusi jalur bersama `performMoveTo`, klik & keyboard, rotasi papan via `viewToBoard()`, tombol Putar Papan manual, ganti mode, boot dari parameter URL, setup bot model-first, pilihan warna bot (Putih/Hitam), tombol Mulai, penjadwalan langkah AI untuk kedua warna termasuk Stockfish async dengan fallback penuh→Lite→MEeL dan pembatalan pencarian basi, pemuatan Stockfish cache-first otomatis / persetujuan+progres Full remote, kunci kesulitan/warna/model, aksi urungkan (lokal/vs-AI) dan menyerah (lokal/vs-AI/online), polling multiplayer, Kode Room, Riwayat Langkah, strip pemain + bidak tertangkap + keunggulan materi, kartu Belajar di bawah Riwayat Langkah di kolom kanan pada semua ukuran layar dengan pemilih model Belajar (Stockfish Lite/Stockfish/MEeL-Chess), drawer navigasi, kartu aksi online, card review game-over + pembuka MEeL-Lens, simpan game/ulasan lokal dengan penanganan batas 50 game dan nama pemain lokal, snapshot dan pemulihan permainan terakhir via `localStorage` (langkah, mode, pengaturan AI, nama lokal, orientasi, hasil/sisi, overlay selesai, state Belajar terkunci), integrasi Belajar terkunci tanpa highlight saran pra-langkah, tombol/event riwayat, tombol mute suara, dialog MEeL, modal promosi/pilih warna/game over |
| `assets/css/chess.css` | Token card/aksen MEeL, tema papan kayu klasik lewat CSS variables, strip pemain atas/bawah + status bar/chip Kode Room, drawer navigasi slide-in + backdrop, legal dot/ring + hover target, drag ghost, animasi bidak, tampilan MEeL-Lens (board, grafik, move list, toolbar), select/listbox kustom aksesibel dan kontrol riwayat, panel/switch/indikator pasca-langkah Belajar, status simpan, tata letak ringkasan/filter/hapus banyak/cache riwayat yang didesain ulang, tata letak responsif mobile tanpa overflow horizontal, dukungan reduced-motion |
| `controller/create_room.php` | Buat ruang baru, return room code |
| `controller/join_room.php` | Gabung ruang dengan kode (normalisasi kode uppercase, hanya sebagai Hitam bila slot kosong) |
| `controller/get_move.php` | Ambil langkah lawan + flag `opponent_online` (polling) |
| `controller/save_move.php` | Simpan langkah; validasi login, peserta, room sudah terisi, belum game over, giliran sesuai warna server, dan bentuk payload; data disimpan dalam bentuk tersanitasi |
| `controller/check_room_status.php` | Cek keanggotaan room + kembalikan `color` (`white`/`black`) dan `joined` |
| `controller/game_action.php` | Resign / tawaran remis / terima / tolak / `disconnect_win` / `game_over` (skakmat & stalemate) |
| `controller/chess_helpers.php` | Helper bersama: `chess_opponent_online()` (deteksi offline), status terminal, warna langkah terakhir |

**AI lokal** (`engine.js` facade + modul `engine/`):

- **Mudah** (`easy`): evaluasi satu ply; dengan peluang 25% memilih langkah lain dari maksimal 4 kandidat teratas dalam jendela 90 cp dari langkah terbaik.
- **Sedang** (`medium`): pencarian dua ply dengan quiescence.
- **Sulit** (`hard`): iterative deepening sampai kedalaman 4 dengan batas waktu 900 ms, depth 1–2 dikecualikan dari deadline agar selalu selesai, dan quiescence; menghindari repetisi tiga kali di root dan di dalam pencarian.
- **Ahli** (`expert`): kedalaman maksimum 6 dengan batas waktu 1800 ms, depth 1–2 dikecualikan dari deadline; pada pengukuran lokal setelah pass keandalan posisi pembuka mencapai depth 6 (~245 ms) dan middlegame depth 6 (~1,2 dtk) dalam batas 1800 ms.
- **Berbahaya / Extreme** (`extreme`): kedalaman maksimum 8, batas lunak 2600 ms, dan check extension maksimum 4 per jalur; level lain mempertahankan flag sebelumnya. Dokumentasi model lengkap: [Model MEeL-Chess](arcade/chess-ai.md).
- **Engine modular & keandalan pencarian:** `engine.js` adalah facade tipis atas enam modul; harness dan loader benchmark menyalin seluruh direktori `engine/`. Quiescence menyelesaikan checkmate/stalemate/materi tidak cukup sebelum stand-pat, mencari evasion check pada kedalaman tangkapan maksimum dengan batas rantai check terpisah 8 ply, meng-hash en passant hanya saat tangkapan legal tersedia, men-seed repetisi pencarian dari identitas Zobrist seluruh `positionHistory`, dan membatalkan pencarian rekursif saat deadline tanpa menyimpan entri TT atau mengganti langkah/skor iterasi selesai terakhir sambil memulihkan state game.
- **Mode upgrade MEeL:** `expert-upgrade` dan `extreme-upgrade` mempertahankan level Expert/Extreme JS lama tanpa perubahan, sambil menambahkan inti pencarian C++-ke-WASM SIMD di Web Worker khusus; budget 4000 ms dan 6000 ms, dengan fallback ke pencarian JS Expert/Extreme lama bila WASM gagal. Inti WASM memakai dot product NNUE integer SIMD, update NNUE inkremental yang digabung, evaluasi bidak/catur buatan berbasis bitboard, dan pencarian penyerang SEE dari petak tujuan; posisi dengan satu langkah legal langsung selesai, dan iterative deepening berhenti lunak setelah setengah anggaran bila langkah terbaik dan skor stabil. Runtime memakai stack WASM 1 MiB untuk mencegah overflow pada pencarian dalam. Ringkasan run 144 game (`merged`) sebelum optimasi mengukur `extreme-upgrade` sekitar ~2476 Elo (IK 95% 2419–2540) melawan acuan Stockfish Lite; run head-to-head pasca-optimasi `h2h-20261224-final` (96 game tervalidasi replay, 24 pembukaan bersama dengan kedua warna) mencetak +417 Elo untuk `expert-upgrade` vs `expert` dan +374 Elo untuk `extreme-upgrade` vs `extreme`, dengan 0 kegagalan/trap. Run lanjutan 48 game `h2h-20261225-extreme-vs-expert-upgrade` mencetak +280 Elo untuk `expert-upgrade` vs `extreme` JS (34M/12R/2K, 83,33%, IK 95% +191…+394, 0 kegagalan/trap), mendukung grup Mode Upgrade terpisah setelah tingkat standar di UI; tombol hanya menampilkan nama `Expert Upgrade` / `Extreme Upgrade`, tanpa durasi. Angka head-to-head itu relatif saja; target acuan Stockfish ~3000 belum tercapai dan `expert-upgrade` (target ~2500) masih belum diukur langsung terhadap acuan.
- **Bot Stockfish Lite / Stockfish:** pilihan model-first menampilkan Mudah–Ahli untuk kedua model Stockfish dengan `UCI_LimitStrength true` serta `UCI_Elo` nominal 1320/1600/1900/2400 dan batas depth/movetime; tingkat Stockfish tidak menampilkan rentang Elo MEeL. WASM Stockfish penuh tetap di luar Git, dan aset Lite/Full lokal diunduh dari server lokal saat pertama dipakai lalu di-cache otomatis di Cache Storage kemudian dimuat cache-first dengan fallback server lokal; hanya bila Full lokal tidak ada ia memakai unduhan on-demand CDN setelah persetujuan; bila kedua sumber tidak tersedia opsinya dinonaktifkan dan permainan beralih ke Stockfish Lite → MEeL. Bila gagal dimuat/mencari, bot juga beralih Stockfish penuh → Stockfish Lite → MEeL, dan riwayat mencatat `aiModelUsed` bila berbeda dari model yang diminta. Buku pembukaan berlaku untuk semua model bot.
- AI sadar warna (`getBestMove(color)`), selalu mengembalikan langkah legal, dan di mode bot pemain bisa memilih Putih atau Hitam lewat card setup + tombol **Mulai**; bermain sebagai Hitam membuat AI (Putih) melangkah lebih dulu, dan strip sisi AI berlabel **Lawan Komputer (AI - {Mudah/Sedang/Sulit/Ahli/Berbahaya})** sesuai tingkat kesulitan aktif.
- Setiap pemanggilan `getBestMove()` mengisi `lastSearchInfo` (`level`, `depth`, `nodes`, `timeMs`, `scoreCp`, `scoreMate`, `ttHits`, `ttStores`, `nullCuts`, `lmrReductions`, `killerCuts`, `pvsSearches`, `pvsResearches`, `checkExtensions`) sehingga kedalaman pencarian aktual, skor, dan efektivitas pruning bisa diverifikasi; harness menguji `easy` = depth 1, `medium` = depth 2, dan `hard`/`expert`/`extreme` selalu depth 2 saat deadline habis (rentang normal hard 2..4, expert 2..6).
- Validasi promosi di `executeMove()` menolak tipe promosi di luar ratu/benteng/gajah/kuda dan menolak parameter promosi pada langkah yang bukan promosi.
- Diukur di Node 22: langkah pembuka Sulit ~110 ms, Kiwipete Sulit ~330 ms.

**Putar papan manual:** tombol **Putar Papan** di header membalik orientasi tampilan di semua mode tanpa mengubah koordinat internal papan; klik, keyboard, drag-and-drop, highlight langkah, dan sinkronisasi LAN tetap memakai koordinat papan yang benar lewat `viewToBoard()`. Di mode lokal papan tetap berbalik otomatis tiap langkah; tombol menambah rotasi manual. Orientasi online default mengikuti warna pemain (Hitam di bawah untuk Hitam) dan direset saat permainan dimulai ulang; orientasi bot mengikuti warna yang sedang dimainkan (Hitam di bawah saat bermain Hitam).

**Drag-and-drop & sentuhan:** drag-and-drop memakai Pointer Events untuk mouse dan sentuhan; papan/petak memakai `touch-action: none` dan `user-select: none`. `pointerdown` pada bidak sendiri memilih bidak dan menampilkan legal dot (`.is-legal`) / cincin tangkap (`.is-capture`); ghost bidak mengikuti pointer setelah ambang gerak 5 px, bidak asli disembunyikan, dan petak tujuan legal mendapat highlight hover. Lepas di petak legal dijalankan lewat jalur bersama `performMoveTo` sehingga modal promosi, simpan/polling LAN, penjadwalan balasan AI, dan auto-flip lokal tetap sama; lepas tidak valid menghapus seleksi dan mengembalikan bidak; `pointercancel`/Escape/window blur membatalkan drag. Drag nonaktif saat giliran AI, giliran lawan online, game over, atau overlay (pilih warna/promosi/game over), dan memakai `viewToBoard()` agar kompatibel dengan rotasi papan. Klik-pindah dan tombol panah keyboard + Enter/Space tetap didukung.

**Aksesibilitas papan:** setiap petak dapat dinavigasi keyboard dengan tombol
panah + Enter/Space dan memiliki label ARIA; koordinat hanya digambar di sisi
kiri dan bawah papan.

**Urungkan & menyerah (lokal / vs-AI):** **Urungkan** di header menghapus tepat satu ply di permainan lokal (auto-flip dipulihkan ke sisi yang aktif) dan menghapus langkah manusia + balasan bot di vs-AI (atau hanya langkah manusia saat bot masih berpikir), membatalkan timer/worker AI dan tidak pernah menjadwalkan balasan bot lagi setelah undo. Undo dinonaktifkan setelah game over serta disembunyikan/nonaktif saat online. **Menyerah** tersedia di permainan lokal, vs-AI, dan online dari kartu aksi; menyerah lokal/vs-AI langsung mengakhiri game dengan `status: "resign"` dan lawan sebagai pemenang, sedangkan menyerah online tetap memberi tahu server.

**Layout & drawer navigasi:** tata letak mengikuti hierarki ala chess.com dengan identitas MEeL (card gelap, aksen merah, papan kayu, bidak Cburnett, modal MEeL). Papan 8×8 tetap dominan dengan koordinat a–h / 1–8 di kiri dan bawah; strip pemain berada di atas dan bawah papan (nama warna Putih/Hitam, subjudul peran Pemain 1/Pemain 2, Anda, Lawan, atau Lawan Komputer (AI - {tingkat}), bidak tertangkap, badge keunggulan materi `+n`, highlight/dot giliran aktif) dan ikut bertukar posisi saat orientasi papan berubah (rotasi manual maupun auto-flip lokal) melalui `.board-area.is-flipped { flex-direction: column-reverse; }`. Status bar di atas papan menampilkan badge status (`Berlangsung`/`Online`/`Selesai`), chip Kode Room (`Room CODE · Putih/Hitam`) saat online, dan teks giliran (`Giliran Putih`, `Giliran Anda (Putih)`, `Lawan Komputer (AI) sedang berpikir...`, `Menunggu lawan (Giliran Hitam)...`). Riwayat Langkah tetap di kolom kanan; kartu Mode Belajar ditempatkan di bawah Riwayat Langkah di kolom kanan baik di mobile maupun desktop; kartu aksi (`Tawarkan Remis`/`Menyerah`) muncul di kolom kanan dekat riwayat dengan Menyerah untuk permainan lokal/vs-AI aktif setelah minimal satu langkah, serta kedua aksi saat permainan online aktif yang sudah bergabung dan memiliki minimal satu langkah (tombol keluar room tetap di panel Multiplayer). Panel navigasi/pengaturan (tombol mode dan panel room) tampil inline sebelum langkah pertama; setelah langkah pertama panel diciutkan menjadi drawer hamburger geser dari tombol header, tetap dapat diakses setelah game over untuk ganti mode/mulai ulang, dan ditutup lewat tombol X/backdrop/Escape; Kode Room tetap terlihat sebagai chip di luar drawer. Card setup bot (warna, kesulitan, Mulai) tampil sebagai overlay di atas papan dan dibuka lewat mode bot atau **Ulangi**. Header memuat tombol mute suara, Urungkan, Putar Papan, dan Ulangi (Ulangi disembunyikan saat online seperti sebelumnya). Kartu aksi menampilkan Menyerah untuk permainan lokal dan vs-AI setelah minimal satu langkah (Tawarkan Remis tetap khusus online). Tata letak responsif mobile tanpa overflow horizontal; footer `© 2026 MEeL Arcade · Arena Catur`.

**Panel bidak tertangkap:** strip pemain di atas/bawah papan menampilkan bidak yang ditangkap beserta badge keunggulan materi. `game.captured.w` berisi jenis bidak yang ditangkap **oleh Putih** (bidak hitam) dan dirender ke `#captured-white` memakai SVG bidak hitam; `game.captured.b` berisi bidak yang ditangkap **oleh Hitam** (bidak putih) dan dirender ke `#captured-black` memakai SVG bidak putih. Skor materi Putih = jumlah nilai `game.captured.w` dan Hitam = jumlah nilai `game.captured.b` (pion=1, kuda=3, gajah=3, benteng=5, ratu=9); sisi yang unggul menampilkan badge `+n` di strip-nya.

**Bidak & papan:** set bidak memakai 12 SVG resmi **Cburnett** (Wikipedia/Lichess,
`viewBox="0 0 45 45"`) dengan atribusi di `NOTICE`/`NOTICE-id`. Papan memakai
palet kayu klasik lewat CSS variables (`--square-light: #F0D9B5`,
`--square-dark: #B58863`, `--board-frame: #3B2A1D`) dengan highlight aksen
merah/oranye MEeL.

**Card & dialog:** seluruh card memakai token permukaan MEeL (`#0D1017`,
sub-panel `#141820`, border subtle, aksen merah `#DC2626`). Konfirmasi dan alert
memakai `meelConfirm`/`meelAlert` (card gelap dengan border atas merah); dialog
khusus (Kode Room, timer, modal ketat) memakai helper lokal dengan kelas MEeL
yang sama.

**Mulai & pilih warna (mode bot):** card setup di atas papan (dibuka saat memilih mode bot atau menekan **Ulangi**) memilih model lebih dulu (**MEeL**, **Stockfish Lite**, **Stockfish**), lalu **Putih**/**Hitam**, tingkat kesulitan, dan **Mulai**. Memilih model, warna, atau kesulitan hanya mengubah pilihan di card; permainan aktif di belakangnya tetap berjalan sampai **Mulai** ditekan, dan tombol X/Escape menutup card tanpa menghapus permainan. Saat bermain sebagai Hitam, papan otomatis berorientasi Hitam di bawah, strip pemain bertukar, dan AI (Putih) melakukan langkah pertama. Setelah langkah pertama, kontrol untuk permainan berjalan terkunci sampai permainan selesai, tetapi **Ulangi** selalu dapat membuka card untuk menyiapkan permainan baru; boot `?bot=...` tetap langsung memulai permainan MEeL tanpa card.

**Kunci kesulitan:** selama permainan bot berjalan, tombol model, tombol
Mudah/Sedang/Sulit/Ahli/Berbahaya, pilihan warna, dan tombol Mulai di card setup
dinonaktifkan setelah langkah pertama atau saat AI berpikir, sampai permainan
selesai. Card dapat dibuka lagi lewat **Ulangi** untuk menyiapkan permainan baru,
dan pilihan baru diterapkan saat **Mulai**. Tombol terkunci memakai `disabled` +
`aria-disabled`.

**Benchmark engine:** `tests/arcade/js/chess-match.harness.js` memainkan match antar-versi engine (git ref atau path; direktori `engine/` modular saat ini disalin) dengan opening bervariasi dan warna bergantian, mode fixed-time (Sulit 900 ms) atau fixed-nodes (`nodeLimit`), lalu melaporkan W/D/L, skor, estimasi Elo, dan margin 95%. Tool ini manual dan tidak dijalankan di suite unit.

**Suara & mute:** `assets/js/audio.js` memakai opsi B tanpa aset eksternal — semua efek disintesis WebAudio dari burst noise terfilter ber-cache + body sine frekuensi rendah (bukan nada retro oscillator): `playMove` tock kayu lembut, `playCapture` ketukan berlapis lebih berat, `playCastle` dua tock lembut berjarak ~90 ms, `playCheck` chime dua nada lembut, `playPromotion` arpeggio naik hangat, `playGameOver` frasa turun yang menyelesaikan. Master gain kecil, `AudioContext` dibuat lazy dan di-resume saat gestur, semua dibungkus `try/catch`, plus pitch jitter untuk variasi alami. Tombol mute di header (`#btn-sound-toggle`, ikon `volume-2`/`volume-x`, `aria-pressed`, title/aria-label bahasa Indonesia) menyimpan status di `localStorage` key `meelChessMuted` (`"1"`/`"0"`); API `muted`, `setMuted`, `toggleMuted`, `isMuted`; metode `play*` berhenti lebih awal tanpa membuat node saat muted; `game.muteSounds` tetap menahan suara saat replay sinkronisasi LAN.

**MEeL-Lens (ulasan permainan):** card hasil game menampilkan alasan hasil (Skakmat/Remis/Menyerah/Terputus), ringkasan pelatih, dan tombol **Ulasan Permainan**; statistik serta akurasi baru muncul setelah analisis nyata dijalankan. Ulasan tersedia untuk permainan saat ini di semua mode (lokal, bot, LAN), tetapi hanya game lokal dan vs AI yang disimpan ke IndexedDB `meel-chess` (maksimal 50 game) dan dapat dibuka/dilanjutkan dari riwayat; game LAN/online tidak disimpan lokal dan tidak mendapat bantuan engine. Tampilan MEeL-Lens berisi papan ulasan bernavigasi, eval bar, grafik evaluasi yang bisa diklik (perspektif Putih/Hitam dapat dipilih), daftar langkah berklasifikasi, coach card, ringkasan akurasi, pemilih engine (select kustom aksesibel), preset, progres, dan tombol berhenti. Navigasi langkah mendukung tombol panah kiri/kanan; ringkasan langkah menampilkan 11 baris ala Chess.com dengan ikon bulat berwarna (Brilian/Bagus/Tricky/Buku/Terbaik/Sangat Baik/Baik/Tidak Akurat/Kesalahan/Terlewat/Blunder), sedangkan langkah pembukaan yang cocok dengan buku kecil diberi klasifikasi **Buku** dengan ikon buku dan **Bagus** memakai aksen biru kelabu. **Belajar** harus dipilih sebelum permainan dimulai dan terkunci untuk game tersebut (setup bot sebelum **Mulai**, lokal pada langkah pertama; game tersimpan memulihkan state terkunci; LAN/online menonaktifkannya). Mode ini menganalisis kedua sisi di game lokal atau hanya langkah manusia vs AI, menampilkan indikator klasifikasi/penjelasan/akurasi/evaluasi/langkah terbaik pasca-langkah, mendukung pilihan model Belajar terkunci per game (Stockfish Lite, Stockfish Full cache-first lokal dengan persetujuan unduhan remote, atau MEeL-Chess), dan menghapus petunjuk/saran pra-langkah serta highlight `is-learn-from`/`is-learn-to`; analisis langsung melanjutkan setelah Lens ditutup.

Engine review dipilih dari registry: **Stockfish Lite** (`stockfish`, default), **Stockfish** penuh (`stockfish-full`), dan **MEeL-Chess** (fallback/ringan). Stockfish berjalan sebagai Web Worker single-thread: build Lite memakai `.wasm.br` yang di-commit, sedangkan `.wasm.br` penuh dan `.wasm` mentah diabaikan Git/lokal opsional. Aset Stockfish Lite dan Full lokal (worker/WASM) diunduh dari server lokal saat pertama dipakai lalu disimpan otomatis di Cache Storage tanpa dialog konfirmasi; pemuatan berikutnya dilayani cache-first dengan fallback server lokal bila cache belum ada, terhapus, tidak tersedia, atau tidak dapat ditulis. Hanya bila Full lokal tidak tersedia ia memakai CDN unpkg yang dipatok secara on-demand (probe ketersediaan HEAD, persetujuan eksplisit, progres/batal, verifikasi ukuran terdekode/SHA-256, penyimpanan sementara internal di Cache Storage agar worker bawaan dapat memuatnya); Full dinonaktifkan bila kedua sumber gagal. Permainan lokal/vs-AI terakhir juga di-snapshot ke `localStorage` (`meelChessLastGame`) beserta state Belajar terkuncinya dan dipulihkan lewat **Muat Permainan Terakhir**; hidrasi tidak pernah mengaktifkan Belajar di tengah game dan permainan LAN/online tidak pernah di-snapshot. Preset **Cepat**, **Seimbang**, dan **Mendalam** memetakan depth/waktu untuk masing-masing engine Stockfish serta level MEeL; pengaturan Threads tidak ditampilkan karena build Stockfish yang dipakai single-thread. Analisis berjalan berurutan per posisi di Web Worker, memakai MultiPV 2 untuk Stockfish bila tersedia, menyimpan hasil sementara di cache memori, dan bisa dihentikan tanpa memblokir UI. Setiap baris riwayat tersimpan memiliki tombol **Ekspor PGN** yang mengunduh berkas PGN (header + movetext SAN + hasil); impor PGN belum diimplementasikan. Tidak ada kontrol Simpan/Hapus cache engine di riwayat atau pengaturan. Aset Stockfish Lite dan Full lokal (worker/WASM) di-cache otomatis dan dilayani cache-first oleh service worker, dengan fallback ke server lokal bila cache tidak ada atau tidak dapat dipakai (termasuk browser tanpa Cache Storage). Cache Storage `meel-chess-engines-v1` dipakai internal untuk aset cache tersebut dan byte fallback Full remote terdekode terverifikasi (tanpa `Content-Encoding`) setelah persetujuan eksplisit.

Klasifikasi langkah memakai perubahan win-loss, kecocokan dengan langkah terbaik, jarak ke kandidat kedua, langkah terpaksa, evaluasi mate, dan deteksi pengorbanan SEE bersama (`detectSacrifice` dari `lens-analysis.js`); **Brilian** mensyaratkan langkah terbaik/hampir terbaik, pengorbanan terdeteksi (bidak bergerak bernilai ≥3 pion, kerugian SEE bersih ≥2 pion), peluang menang minimal 55% setelah langkah, dan belum sepenuhnya menang. **Bagus** memakai langkah terbaik dengan selisih kandidat kedua ≥250 cp (atau ≥150 cp dengan perubahan kritis); **Tricky** mendeteksi pengorbanan/fork/ancaman skakmat/skak dalam rentang Good/Inaccuracy yang bukan mundur/rekaptur sederhana dan berbeda dari ancaman langkah terbaik. Heuristik SEE memperlakukan rekaptur lebih dalam sebagai pseudo-legal, mengabaikan pin/check, dan pemeriksaan taktik Tricky bersifat perkiraan, jadi tinjau ulang bila muncul sengketa klasifikasi. Akurasi per warna dihitung dari win% logistik `50 + 50 * (2 / (1 + exp(-0.00368208 * cp)) - 1)` lalu kurva `clamp(103.1668 * exp(-0.04354 * winLoss) - 3.1669, 0, 100)`; ini **bukan** skor resmi Chess.com. Keterbatasan saat ini: ekspor PGN tersedia untuk riwayat lokal/vs-AI tersimpan (belum ada impor PGN), database pembukaan ECO lengkap, dan belum ada benchmark ulang untuk pembaruan Full on-demand/Belajar/riwayat (rentang Elo yang ada adalah estimasi relatif); engine MEeL-Chess memakai `scoreCp`/`scoreMate` pencariannya untuk skor ulasan.

**Alur multiplayer (color picker):**

```
Klik "Multiplayer LAN" → konfirmasi MEeL
  → overlay "Pilih Warna" (papan disembunyikan & terkunci)
      ├── Putih = createRoom() → state "Menunggu Lawan" + Kode Room
      │        → lawan join → overlay tertutup → polling mulai
      └── Hitam = joinRoom() (prompt Kode Room) → sync papan → overlay tertutup
```

**Deteksi disconnect lawan:**
- `get_move.php` mengembalikan `opponent_online` berdasarkan `users.last_activity` (diperbarui di setiap request oleh `activity_logger`)
- Ambang offline: `CHESS_OPPONENT_OFFLINE_SECONDS` (default 90 detik) — di atas throttle timer tab background browser
- Aksi `disconnect_win` di `game_action.php`: klaim kemenangan, **server memverifikasi ulang** lawan benar-benar offline sebelum mencatat event terminal `disconnect`
- Aksi `game_over` di `game_action.php`: client mencatat checkmate/stalemate (hanya bisa dideteksi di sisi client) agar GC mempertahankan game yang sudah selesai

**Security guards (semua controller):**
- Wajib login — respons JSON `401` + `login_required: true` (JS `arcade/chess/assets/js/api.js` redirect ke login); request `?lan` tanpa sesi login diarahkan ke login sebelum halaman dimuat, dan tombol LAN di UI meminta login lebih dulu
- Semua aksi POST wajib `csrf_token` valid (403 jika tidak)
- `save_move.php` memvalidasi peserta room, room sudah diisi lawan, belum ada event terminal, giliran sesuai warna server, serta koordinat/jenis bidak/promosi; payload disimpan tanpa field asing dan token CSRF tidak pernah disimpan ke `moves.move_data`
- `check_room_status.php` dan `get_move.php` hanya mengembalikan data untuk peserta room; `join_room.php` menolak room sendiri/penuh dan menormalisasi kode
- `admin/catur.php?auto_cleanup=1` juga wajib `csrf_token` (dikirim JS via `window.MEEL_ADMIN_CSRF`)

### 21a. Ekstensi Arcade (`arcade/`)

Ekstensi arcade adalah **modul terpisah** dari MEeL-HUB core. Folder `arcade/`
bisa diinstal atau dihapus tanpa memengaruhi fungsi HUB. Ekstensi ini
mengelola database sendiri (`arcade/schema.sql` + `arcade/migrate.php`).

Selain catur multiplayer, ekstensi arcade menyediakan **10 game** — 8 game
statis (HTML/JS murni, tanpa backend) + Chess (PHP multiplayer) + Rhythm
(PHP + DB sendiri):

| Game | Folder | Tipe | Deskripsi |
|---|---|---|---|
| Miku & Teto Run | `arcade/dino/` | Statis | Endless runner ala Chrome Dino |
| Snake | `arcade/snake/` | Statis | Snake klasik |
| 2048 | `arcade/2048/` | Statis | Puzzle gabung tile |
| Tetris | `arcade/tetris/` | Statis | Tetromino legendaris |
| Breakout | `arcade/breakout/` | Statis | Bola pantul & bata |
| Simon Says | `arcade/simon-says/` | Statis | Game memori |
| Ludo | `arcade/ludo/` | Statis | Board game 2–4 pemain / vs Bot |
| Tangkap Pukul | `arcade/tangkap-pukul/` | Statis | Whack-a-mole tikus kartun |
| Chess | `arcade/chess/` | PHP + DB | Multiplayer LAN real-time (lihat §21) |
| **MEeL!Mania** | `arcade/rhythm/` | PHP + DB | Rhythm game 4-lane ala osu!mania |

**Modul Rhythm (`arcade/rhythm/`):**

| File | Fungsi |
|---|---|
| `index.php` | Lobby — daftar lagu (builtin + custom), filter/sort/search |
| `game.php` | Gameplay 4-lane — A/S/K/L atau sentuh, 4 tingkat kecepatan |
| `editor/` | Beatmap editor — buat/simpan beatmap di browser (localStorage) |
| `manage/` | Manajemen lagu custom (list, edit, hapus) |
| `api/songs.php` | GET — daftar lagu (builtin + custom, sort/filter/search, limit 100) |
| `api/beatmap.php` | GET — ambil beatmap per lagu (builtin via slug, custom via ID numerik; increment `play_count`) |
| `api/upload.php` | POST — upload lagu custom (auth + CSRF; non-admin 10/jam; MP3/OGG/OPUS/FLAC/WAV ≤ 20MB & ≤ 5 menit; beatmap 10–5000 notes; FLAC otomatis di-transcode ke Opus; cover → WebP) |
| `api/delete.php` | POST — hapus lagu custom (owner/admin saja) |
| `migration.sql` | **Tabel DB ekstensi** — `rooms`, `moves`, `arcade_song` & `arcade_score` |

> ⚠️ **Instalasi:** jalankan migrasi arcade sekali:
> `php arcade/migrate.php` — bukan bagian dari `database/schema.sql`
> (23 tabel) maupun `database/migrate.php`. Atau gunakan
> `install.sh` yang menawarkan instalasi arcade secara interaktif.

### 22. `modules/core/Router.php` — front controller

`router.php` menerjemahkan path permintaan lalu menyerahkannya ke
`MeelRouter::dispatch()`. Tabel rutenya dua konstanta: `ROUTES` untuk halaman
inti dan `OPTIONAL_ROUTES` untuk modul yang bisa dimatikan (`arcade`).

`dispatch()` dulu memuat seluruh cabangnya di satu fungsi 50 baris, dengan
`exit` di hampir setiap cabang. Sekarang ia terbaca sebagai rangkaian
keputusan pendek, masing-masing di tempatnya:

| Langkah | Di mana | Apa yang diputuskan |
|---|---|---|
| Alias profil | `profileAliasRedirect()` | `/profile?u=<nama>` dan `/profile/<nama>/<tab>` sama-sama menunjuk `/profile/<nama>` dengan tab sebagai query. Murni — mengembalikan URL tujuan atau `null` |
| Pencarian rute | `routeFor()` | tabel eksak dulu, lalu rute opsional, lalu pola slug (`music/<slug>`, `profile/<nama>`, `admin/chat/<nama>`) |
| Penjaga opsional | `guardOptionalRoute()` | modul halaman yang nonaktif dialihkan ke hub, modul API yang nonaktif menjawab JSON 404 |
| Menjalankan handler | `runHandler()` | menyetel `SCRIPT_NAME`, pindah ke direktori handler supaya path relatifnya bekerja, lalu me-`include` |

`profileAliasRedirect()` yang murni justru inti dari ini: aturan pengalihan
bisa diuji tanpa mengirim permintaan. `RouterDispatchTest` menguji itu, dan
sekaligus memastikan setiap rute di kedua tabel menunjuk berkas yang benar-benar
ada — rute yang menunjuk berkas hilang menggagalkan seluruh halaman dengan 500
yang tidak menjelaskan apa pun.

Satu rute seperti itu ada. `/arcade/rhythm/editor` menunjuk
`arcade/rhythm/editor/index.php`, direktori yang sudah tidak ada sejak editor
dipindah ke `arcade/rhythm/manage/`. Meminta URL itu menghasilkan
"500 — Gagal mengubah working directory." Sekarang rute tersebut menunjuk
`arcade/rhythm/manage/edit.php`, berkas yang sama sudah dituju dua URL editor
lainnya.

#### Tabel Rute Utama

Sejak migrasi routing, semua URL publik menggunakan URL bersih (tanpa ekstensi `.php`). Request masuk ke front controller `router.php` yang me-resolve path ke file handler melalui tabel rute di `modules/core/Router.php`.

**Cara kerja:**

```
Request: /MEeL/music/beranda?format=ogg
  → .htaccess: semua request non-file/non-dir di-rewrite ke router.php (kecuali media upload/)
  → modules/core/Router.php: routeFor('music/beranda') → handler 'music/index.php'
  → require music/index.php dengan query string asli
```

**Aturan `.htaccess` (root):**
- Semua URL bersih (contoh `video/watch`, `music/beranda`, `admin/stats`) → `router.php`
- File `.php` lama (contoh `video/watch.php`, `music/index.php`, `upload_advanced.php`,
  `admin/cookies.php`, `admin/analys`, `admin/content.php`, `admin/content`) → **301** ke URL bersih (query terjaga, bookmark lama tetap jalan)
- Varian trailing-slash (contoh `/video/upload/`) → **301** ke non-slash
- `DirectorySlash Off` di direktori media (`video/upload`, `music/upload`, `books/upload`)
  agar `/video/upload` dilayani router (bukan redirect mod_dir)

**Skema `beranda`:** tiap modul punya halaman utama `beranda`
(`video/beranda`, `music/beranda`, `books/beranda`, `drive/beranda`, `admin/beranda`,
`arcade/beranda`). Halaman `index.php` lama tetap jalan sebagai alias.

**Tabel rute utama (`modules/core/Router.php`):**

| URL | Handler (file) |
|---|---|
| `/`, `/beranda` | `index.php` (hub) |
| `/introduction`, `/update`, `/upload`, `/transcode` | `introduction.php`, `update.php`, `upload_advanced.php`, `transcode.php` |
| `/err`, `/err/offline` | `err/index.php` (dinamis `?code=`), `err/offline.php` (PWA) |
| `/video/beranda`, `/video/watch`, `/video/search`, `/video/load-more`, `/video/upload`, `/video/stream` | `video/*.php` |
| `/music/beranda`, `/music/watch`, `/music/search`, `/music/load-more`, `/music/upload`, `/music/playlist`, `/music/playlist-action`, `/music/stream`, `/music/file` | `music/*.php` |
| `/music/<nama-playlist>` | `music/view_playlist.php` (route slug playlist — lihat di bawah) |
| `/books/beranda`, `/books/read`, `/books/read-pdf`, `/books/search`, `/books/upload`, `/books/file` | `books/*.php` |
| `/drive/beranda`, `/drive/upload`, `/drive/delete`, `/drive/download`, `/drive/stream` | `drive/*.php` |
| `/profile/<username>` (`?tab=all\|video\|music`), `/profile/channel-more`, `/profile/edit`, `/profile/manage`, `/profile/edit-video`, `/profile/edit-music`, `/profile/notification` | `profile/index.php` (profil + grid channel publik, tab via query), `profile/channel_more.php` (fragment HTMX), `profile/edit-video.php` (pemilik, non-admin), `profile/edit-music.php` (pemilik, non-admin), `profile/notification.php`, `controllers/profile/*.php` |
| `/admin/beranda`, `/admin/edit-video`, `/admin/edit-music`, `/admin/stats`, `/admin/user-management`, `/admin/meelcoin`, `/admin/activity-log`, `/admin/catur`, `/admin/mfa-reset`, `/admin/chat` | `admin/*.php` (edit-video/edit-music khusus admin), `controllers/admin/*.php` |
| `/auth/login`, `/auth/register`, `/auth/logout`, `/auth/mfa-setup`, `/auth/mfa-verify` | `auth/*.php` |
| `/arcade/beranda`, `/arcade/chess`, `/arcade/rhythm`, `/arcade/rhythm/game`, `/arcade/rhythm/editor`, `/arcade/rhythm/manage`, `/arcade/rhythm/edit` | `arcade/*.php` *(ekstensi — memerlukan folder arcade terpasang)*. Ketiga URL editor (`/arcade/rhythm/editor`, `/arcade/rhythm/edit`, `/arcade/rhythm/manage/edit`) menuju berkas yang sama, `arcade/rhythm/manage/edit.php` |
| `/arcade/rhythm/api/songs`, `/arcade/rhythm/api/beatmap`, `/arcade/rhythm/api/upload`, `/arcade/rhythm/api/delete` | `arcade/rhythm/api/*.php` (MEeL!Mania) *(ekstensi)* |
| `/api/like`, `/api/comment`, `/api/delete-comment`, `/api/auto-metadata`, `/api/pdf`, `/api/download-transcode`, `/api/post-encode`, `/api/theme`, `/api/ajax-refresh`, `/api/server-stats`, `/api/server-stats-sse`, `/api/notification`, `/api/chat`, `/api/meelcoin` | `controllers/api/*.php` |
| `/system/mfa` | `controllers/system/mfa.php` |

> **Route slug playlist:** playlist punya URL berbasis nama — `/music/<nama-playlist>`
> (contoh `/music/leo-need`). Slug dibuat dari nama playlist (`playlistSlug()`),
> dijamin unik per user (`getUserPlaylistRoutes()`); nama non-ASCII jatuh ke `playlist`,
> nama bentrok dengan rute modul atau slug lain diberi akhiran `-<id>`. Route eksak
> (`beranda`, `watch`, dll.) selalu menang; selain itu dianggap slug playlist
> (`resolvePlaylistSlug()`). URL lama `music/playlist?id=X` tetap didukung.


### 23. `modules/auth/` dan konfigurasi bersama

`auth/config.php` di-include setiap halaman: ia memuat kredensial dari
`auth/settings.php`, membuka koneksi database, memulai sesi, dan menyetel
header keamanan.

Jalur gagalnya dulu melapor lewat `fwrite(STDERR, ...)`. `STDERR` hanya ada di
SAPI CLI dan CGI — di Apache konstanta itu tidak ada, jadi koneksi database
yang gagal berubah menjadi "Undefined constant STDERR", yaitu fatal yang
menutupi pesan yang justru ingin disampaikan. Berkas itu sekarang memakai
`error_log()`, yang jalan di semua SAPI dan tetap menulis ke stderr di CLI.

`WebSafeErrorOutputTest` menjaga supaya ini tidak kembali: sebuah berkas
hanya boleh memakai `STDERR`, `STDOUT`, atau `STDIN` kalau ia hidup di
direktori perkakas CLI, menjaga dirinya sendiri dengan pemeriksaan `PHP_SAPI`
yang menghentikan eksekusi, atau tidak di-include berkas mana pun.

### Editor Media Admin (musik + video)

`admin/edit-music.php` dan `admin/edit-video.php` tadinya salinan satu sama
lain: sekitar 50% logika PHP mereka identik, termasuk blok unggah thumbnail
beserta daftar MIME, batas ukuran, dan pemanggilan ffmpeg. Graph
`codebase-memory` menunjukkan kedua berkas berubah bersama 20 kali (coupling
0,87) — ciri khas salinan yang seharusnya disatukan.

Bagian yang sama sekarang tinggal di satu tempat:

| Berkas | Tanggung jawab |
|---|---|
| `admin/includes/media_editor.php` | `meel_editor_media_config()` — label, nama berkas default, dan wording error per jenis media; `meel_editor_context_redirect()` — pengalihan admin/profil; `meel_editor_upload_thumbnail()` — seluruh jalur unggah |
| `admin/partials/edit_media_uploader_card.php` | kartu "diunggah oleh" di sidebar |
| `admin/partials/edit_media_stats.php` | deretan views/likes/dislikes |
| `admin/edit-music.php` | bagian khusus musik: artis, album, seksi lirik, penulisan database |
| `admin/edit-video.php` | bagian khusus video: unggah subtitle, penulisan database |

`admin/edit-music.php` mengecil dari 427 ke 357 baris dan `admin/edit-video.php`
dari 468 ke 398. Panggilan shell ke ffmpeg keluar dari kedua halaman: editor
kini memakai `meel_convert_image_to_webp()` dari `helpers/upload.php`, fungsi
yang sama dengan jalur upload, jadi ada tepat satu tempat ter-audit untuk
konversi gambar.

Satu perbedaan sengaja dipertahankan. Kalau unggah thumbnail gagal, halaman
musik tetap menyimpan judul dan deskripsi, sedangkan halaman video tidak
menyimpan apa pun. Asimetri itu muncul dari dua salinan yang lama melenceng
berbeda-bedanya; ini bukan efek penyatuan, dan mengubahnya adalah keputusan
produk, bukan refactor. `AdminEditorSharedTest` menguncinya supaya tidak
berubah tanpa sengaja.

### Repository admin — basis bersama

`AdminActivityRepository` dan `AdminUploadQueueRepository` menopangi dua tab
di admin activity log viewer. Query mereka dulunya salinan satu sama lain:
filter waktu, pencarian, hitung, halaman, ekspor, dan pembersihan identik.
Yang benar-benar berbeda cuma nama tabel, alias-nya, dan dua kolom yang
disaring — dan salinan yang tertinggal satu perubahan query tetap melayani
hasil basi tanpa itu terlihat.

Query bersama sekarang ada di `modules/media/AdminFilteredRepository.php`.
Masing-masing subclass hanya menyediakan bagian yang memang berbeda:

| Subclass | Tabel | Alias | Filter utama | Kolom pencarian |
|---|---|---|---|---|
| `AdminActivityRepository` | `activity_log` | `al` | `action` | `u.username`, `al.ip_address` |
| `AdminUploadQueueRepository` | `upload_queue` | `uq` | `status` (dibatasi `processing`, `completed`, `failed`) | `u.username`, `uq.url` |

Pembatasan status itu cocok dengan empat opsi yang ditawarkan UI admin;
`pending` sengaja tidak termasuk. Status di luar daftar itu berarti "tanpa
filter status", bukan "tanpa baris" — kalau tidak, memfilter nilai tak
dikenal membuat tab terlihat kosong tanpa alasan yang jelas.

Yang tetap di masing-masing subclass: `getDistinctActions()`, `getWeeklyStats()`
dan `clearAll()` untuk activity log; `getStats()` untuk antrean.

`AdminFilteredRepositoryTest` dan
`AdminFilteredRepositoryIntegrationTest` mengunci ini: query bersama tidak
boleh disalin balik ke subclass, tiap repository harus tetap menunjuk tabelnya
sendiri, dan perilaku filter keduanya harus tetap berbeda.

### Admin Activity Log Viewer

`admin/activity_log.php` — viewer audit trail dengan 3 tab. Berkas induknya
memegang pemrosesan request (324 baris); markup tiap tab hidup di partial
sendiri di `admin/partials/`:

| Berkas | Isi |
|---|---|
| `admin/activity_log.php` | handler POST, export, pemilih tab — 402 baris |
| `admin/partials/activity_log_log.php` | tab activity |
| `admin/partials/activity_log_views.php` | tab statistik view |
| `admin/partials/activity_log_uploads.php` | tab antrean unggah |

Partial itu berada di direktori yang bisa diakses lewat web, jadi masing-masing
mengembalikan 403 alih-alih berjalan tanpa koneksi database.
`admin/partials/live-monitor-manage.php` adalah kasus sebaliknya: diambil lewat
AJAX, jadi ia memuat dirinya sendiri dan memeriksa peran admin.

**Tab Activity** (tema biru-600):
- Filter berdasarkan tipe aksi, username/IP, rentang waktu
- Pagination (50/halaman)
- Stats cards (aktivitas 7 hari, user unik, total entri)
- Badge aksi berwarna (login=biru, upload=hijau, ban=merah)
- Cleanup manual log (>7, 14, 30, 90, 365 hari) dengan CSRF

**Tab Admin Actions** (tema ungu-600):
- Filter berdasarkan username admin, tipe aksi, rentang waktu
- Stats cards (aksi admin 7 hari, admin unik, total entri)
- Badge berwarna (coin=kuning, reset=merah, login=biru, lainnya=abu-abu)
- Maintenance: hapus yang lebih lama dari 7–365 hari

**Tab Upload Queue** (tema hijau-600):
- Filter berdasarkan status (`processing`/`completed`/`failed` — sesuai enum `upload_queue.status`), uploader, rentang waktu
- Stats cards (total upload, selesai, gagal, aktif)
- Badge status berwarna
- Export CSV/JSON/XLS dengan preview modal
- Maintenance: hapus yang selesai/gagal lebih lama dari 7–365 hari

> **Catatan:** User admin dikecualikan dari dropdown MEeLCoin manual adjustment
> (`WHERE role NOT IN ('guest', 'admin')`) — saldo admin dikelola melalui auto-refill
> dan biaya upload saja.

### 22. PWA Service Worker (`sw.js.php` + `modules/core/SwPrecache.php`)

Service worker **dibangkitkan dinamis oleh PHP** — panduan lengkap di
[`pwa.md`](pwa.md).

| Komponen | Peran |
|---|---|
| `modules/core/SwPrecache.php` | `baseAssets()` + `moduleAssets()` (semua `assets/css/*/manifest.php`) → `all()`; `version()` = hash konten → update SW otomatis |
| `sw.js.php` | Skrip SW lengkap, `Content-Type: application/javascript`, output deterministik |
| `.htaccess` | `RewriteRule ^sw\.js$ sw.js.php [L]` — URL `/sw.js` dipertahankan |

Menambah folder modul baru (`assets/css/<folder>/manifest.php`) otomatis menambahkan CSS-nya ke precache — **tanpa perubahan SW manual**.

### 23. Theme System (`assets/css/shared/theme-tokens.css` + `light-theme.css` + `assets/js/shared/theme.js`)

Sistem light/dark mode dengan CSS variables dan JavaScript toggle.

| Komponen | Peran |
|---|---|
| `assets/css/shared/theme-tokens.css` | CSS variables untuk dark mode (default) — `--meel-bg`, `--meel-surface`, `--meel-text`, dll. |
| `assets/css/shared/light-theme.css` | Override Tailwind utilities saat `html[data-theme="light"]` — 500+ baris overrides |
| `assets/js/shared/theme.js` | `MEELTheme` — toggle manager, localStorage + DB sync, smooth transition |
| `controllers/api/theme.php` | REST API (GET/POST) untuk theme preference |
| `database/schema.sql` | Kolom `custom_theme` di tabel `users` |

**Arsitektur:**
```
theme-tokens.css (variables)
       ↓
light-theme.css (overrides saat data-theme="light")
       ↓
theme.js (toggle + persist)
       ↓
localStorage (source of truth, anti-flash, hanya guest)
+ DB custom_theme (sync untuk logged-in user)
```

**Behavior guest:** Theme preference hanya disimpan di `localStorage` (tanpa tulis DB). `MEELTheme.init({ isLoggedIn: false })` → `toggle()` hanya simpan ke localStorage tanpa panggil API.

**Behavior logged-in:** Theme disimpan ke `localStorage` DAN `users.custom_theme` (DB). Saat halaman dimuat, localStorage diterapkan dulu (anti-flash), lalu disinkronkan dengan DB jika berbeda.

### 24. Profile Module (`profile/index.php` + `controllers/profile/`)

Halaman profil pengguna dengan visibilitas berbasis role, theme toggle, dan grid channel publik.

| Komponen | Peran |
|---|---|
| `profile/index.php` | Halaman profil — menampilkan avatar, bio, statistik, tombol aksi, grid konten channel |
| `profile/channel_more.php` | Fragment HTMX untuk infinite scroll load-more pada profile channel (sentinel auto-load) |
| `profile/content_card.php` | Komponen kartu konten channel, dipakai bersama oleh `index.php` dan `channel_more.php` |
| `controllers/profile/profile_edit.php` | Handler edit profil |
| `controllers/profile/manage.php` | Manajemen konten (video/music) |
| `modules/media/ProfileRepository.php` | Query data profil (count video, music, feed paginated) |

**Variabel kunci:**
- `$is_logged_in` — apakah pengunjung punya session aktif
- `$is_guest_profile` — apakah profil yang dilihat adalah profil "Guest" sintetis
- `$is_owner` — apakah pengunjung melihat profil diri sendiri
- `$active_tab` — tab filter konten (`all`, `video`, `music`)

**Aturan visibilitas:**

| Elemen | Owner | Visitor (login) | Guest |
|---|:---:|:---:|:---:|
| Edit Profile, Kelola Konten, MFA | ✅ | ❌ | ❌ |
| Theme Toggle | ✅ | ❌ | ✅ (profil sendiri saja) |
| Upload Stats | ✅ | ✅ | ❌ |
| Channel Tabs (All/Video/Music) | ✅ | ✅ | ❌ |
| Content Grid + Load More | ✅ | ✅ | ❌ |
| Bio | dari DB | dari DB | "Akun Guest" |
| Badge | Staff/Member | Staff/Member | Guest |

**Profile sebagai Channel:** Halaman profil sekaligus channel publik. Untuk user yang login, menampilkan grid konten dengan batch awal 12 item. Infinite scroll via HTMX memuat lebih banyak melalui `profile/channel-more` — sentinel `#channel-more-area` memakai `hx-trigger=revealed`, jadi batch berikutnya dimuat sendiri saat masuk viewport (retry via `assets/js/shared/sentinel-retry.js`, end box saat konten habis). Kartu dirender partial `profile/content_card.php`. Profil guest hanya menampilkan card profil — tab dan grid konten tersembunyi.

**Canonical redirects:**
- `profile/?u=X` → 301 → `profile/X`
- `profile/<user>/<all|video|music>` → 301 → `profile/<user>?tab=<type>`

**Akses profil guest & inisialisasi session:** Aturan akses dan alasan `meel_boot_session()` ada di [`security.md` › Akses Profil Guest](security.md#akses-profil-guest).

### 25. Notification Module (`modules/core/Notification.php` + `controllers/api/notification.php`)

Sistem notifikasi berbasis database dengan user scoping dan actor tracking.

**Database:** tabel `user_notifications` (bagian dari migrasi **v1** — dulunya legacy v15, sekarang dikonsolidasikan)

```php
class Notification {
    public static function create(mysqli $conn, int $userId, string $type, string $title, string $message, ?int $relatedId = null, ?string $relatedSlug = null, ?int $actorUserId = null): void;
    public static function getUnreadCount(mysqli $conn, int $userId): int;
    public static function getList(mysqli $conn, int $userId, int $limit = 20): array;
    public static function markRead(mysqli $conn, int $notifId, int $userId): void;
    public static function markAllRead(mysqli $conn, int $userId): void;
    public static function deleteOne(mysqli $conn, int $notifId, int $userId): bool;
    public static function deleteAllByUser(mysqli $conn, int $userId): bool;
    public static function deleteByChat(mysqli $conn, int $userId, string $message, int $actorUserId): bool;
}
```

**Tipe notifikasi:** `like`, `reply`, `admin_chat`

**Generasi link:** Kolom `related_slug` menyimpan tipe media (`video`/`music`) atau key kompon (`type:id` untuk reply). Halaman notifikasi membangun link secara dinamis menggunakan prefix `meel_base_url_path()`.

**API:** `controllers/api/notification.php` — POST only untuk aksi yang mengubah state (mark_read, delete, delete_all) dengan verifikasi CSRF. Aksi read-only (unread_count, list) menerima GET.

---

**Adding Light Mode ke Halaman Baru:**
1. Gunakan CSS variables (`var(--meel-bg)`, `var(--meel-surface)`) alih-alih hardcoded colors
2. Jika pakai Tailwind hardcoded (`bg-[#0d1017]`), tambah override di `light-theme.css`
3. Logo/icon harus di-exclude dari color changes

---

### 26. MEeLCoin System (`modules/core/MeelCoin.php`)

Mata uang internal untuk membatasi upload per-user. Semua perubahan saldo memakai **satu statement `UPDATE` dengan guard saldo** — tanpa pola read-modify-write — sehingga potongan tidak bisa tertimpa request lain yang berjalan bersamaan.

**Database:** kolom `users.meelcoin` & `users.meelcoin_last_refill`, tabel `site_settings` (kunci `meelcoin_*`), tabel `meelcoin_log` (audit kredit/debit).

```php
class MeelCoin {
    public static function spend(mysqli $conn, int $userId, int $amount, string $reason): array; // [ok, error]
    public static function refund(mysqli $conn, int $userId, int $amount, string $reason): bool;
    public static function refill(mysqli $conn, int $userId, string $role): bool;              // catch-up + transaksi
    public static function getDueRefillUsers(mysqli $conn, int $limit = 500): array;           // untuk cron
    public static function refillDueUsers(mysqli $conn, int $limit = 500): array;               // untuk cron
    public static function getRefillStatus(mysqli $conn, int $userId, string $role): array;     // countdown + jam server
    public static function getRefillCountdown(mysqli $conn, int $userId, string $role): int;    // 0 = siap refill
}
```

| Aturan | Implementasi |
|---|---|
| Potong saldo | `SET meelcoin = meelcoin - ? WHERE id = ? AND meelcoin >= ?` — 0 baris terpengaruh = saldo kurang |
| Refund | `SET meelcoin = meelcoin + ?` (ditambah dari nilai DB terkini) |
| Reset jendela | Saat saldo **turun dari maksimum ke bawah maksimum**, `meelcoin_last_refill = NOW()` di statement `UPDATE` yang sama. Berlaku untuk `spend()`, capture reservasi (`captureHoldInTransaction()`), dan penghapusan manual admin — bukan hanya spend |
| Refill | Catch-up semua siklus yang terlewat. `cycles = floor(TIMESTAMPDIFF(SECOND, meelcoin_last_refill, NOW()) / cycle)`, grant = `min(cycles * refill, max - saldo)`, lalu anchor dimajukan `applied_cycles * cycle` lewat `DATE_ADD`, **bukan** di-reset ke `NOW()`. Anchor `NULL` dianggap satu siklus. Guest, admin, dan akun nonaktif dilewati; `meelcoin_refill_hours` minimal 1 |
| Penjadwal | `scripts/meelcoin_refill.php` dijalankan cron setiap 5 menit; lock file mencegah proses overlap. Dukungan `--dry-run`, `--limit`, dan `--user`. Refill lazy di halaman/API tetap menjadi fallback bila cron terlambat |
| Countdown | Mengikuti `meelcoin_last_refill` user tersebut, diukur dengan `TIMESTAMPDIFF(..., NOW())` — jam database di kedua sisi. API mengembalikan `server_time`, `next_refill_at`, dan `cycle_seconds`; UI menghitung sisa waktu dari jam server + `performance.now()`, poll 60 detik, dan refetch saat tab kembali aktif. Saldo penuh ditampilkan sebagai **Maks** |
| Biaya | Wajib ≥ 1 (ditegakkan panel admin). Biaya ≤ 0 → alur coin dilewati di runtime |
| Admin | Dikecualikan dari pemotongan (`$is_admin`) dan dari dropdown penyesuaian manual |
| Refund `upload_advanced.php` | Hanya untuk sentinel gagal eksplisit (`''`, `DISCONNECTED`, `Download gagal*`, `File audio tidak ditemukan*`); hasil tak dikenal tidak direfund + `error_log` |
| Refund antrean gagal | Dijalankan **di momen kegagalan**: `modules/core/helpers/upload.php` (`upload_failed_refund` — download/upload) dan `transcode.php` (`transcode_refund` — transcode). Idempoten via `reason` unik |

Cron produksi (sesuaikan path dengan instalasi):

```cron
*/5 * * * * /usr/bin/php /opt/lampp/htdocs/MEeL/scripts/meelcoin_refill.php >> /opt/lampp/htdocs/MEeL/logs/meelcoin_refill.log 2>&1
```

Contoh verifikasi tanpa mengubah saldo:

```bash
php scripts/meelcoin_refill.php --dry-run --limit=20
php scripts/meelcoin_refill.php --user=123
```

**Status antrean & PID (`modules/transcoder/DownloadService.php`):**

- Status ditulis jujur oleh `releaseQueue()` **setelah** `finalizeVideo()`/`finalizeMusic()` sukses (`DONE:…` / `ENCODE_MUSIC:…` → `completed`; selain itu → `failed`). Enum `upload_queue.status` hanya `processing/completed/failed` — tidak ada nilai `orphaned`.
- Class `QueueReconciler` **dihapus**: nol panggilan produksi, `checkDownloadedFile()` mengabaikan argumennya (menandai antrean gagal sebagai `completed` berdasarkan file temp siapa pun), dan ia menulis/mencari status `orphaned` yang di luar enum. Tak ada sweeper global untuk antrean `processing` basi — bila diperlukan, buat job CLI (rencana T16/T17), bukan penebak file temp.
- PID file memakai taskType `transcode_dl_{upload_queue_id}` (bukan `transcode`): `transcode` dipakai `TranscodeService` dengan id dari `transcode_queue` — tabel berbeda → rentang id berbeda → tabrakan kunci bila nama sama. `queue_id` asli (bukan `0`) membuat antrean paralel tidak saling menimpa file pid.

**Sinkronisasi UI:** `meelRefreshCoinBalance()` (`assets/js/engine/result.js`) menyegarkan elemen `#coin-balance` setelah overlay `meelDone`/`meelError` — halaman tidak di-render ulang oleh overlay.

---

## Media Pipeline

### Video Pipeline

```
Upload → FFmpeg Transcode → HLS (.m3u8 + .ts)
                                ↓
                          Sprite Generator
                                ↓
                         VTT Thumbnails
                                ↓
                         Move to HDD
                                ↓
                          DB Insert
```

#### Kartu video (`video/cards.php`)

Satu berkas, dua fungsi, dan keduanya **tidak bisa ditukar**:

| Fungsi | Dipakai di |
|---|---|
| `meel_render_video_card()` | kartu grid di beranda/library video |
| `meel_render_video_rec_card()` | kartu sidebar rekomendasi di `video/watch.php` |

Pola ini sengaja meniru `music/cards.php`. Markup sidebar sebelumnya disalin
mentah di dua tempat (`video/watch.php` dan `video/search_video.php`), dan dua
berkas terpisah dengan `include` hanya memindahkan kontrak implisit "isi
variabel ini dulu sebelum include" ke tempat lain — variabelnya tetap bocor ke
scope pemanggil. Fungsi membuat kontraknya eksplisit lewat argumen.

Dua sumber data memberi nama kolom berbeda untuk username yang sama:
`MediaViewer::getRecommendations()` menyelect `u.username AS uploader`,
sedangkan `MediaLibrary::searchVideo()` menyelect
`u.username AS uploader_name`. Dua-duanya `users.username`, jadi di sini
keduanya dibaca.

##### Pratinjau Video HLS

Kartu grid pada halaman Koleksi Video yang bersumber dari berkas HLS (`.m3u8`)
memiliki pratinjau langsung. Pratinjau mengambil stream lewat
`video/stream.php?preview=<id>` dan diputar oleh
`assets/js/shared/media-preview.js`, dengan dukungan HLS bawaan bila tersedia
atau `hls.js` jika tidak. Tombol **Pratinjau** dipakai pada perangkat sentuh;
pada desktop dengan hover presisi tombol ini disembunyikan.

**Desktop (mouse).** Arahkan kursor ke kartu video; pratinjau mulai setelah
sekitar 400 ms. Gerakkan kursor di area thumbnail untuk menampilkan kontrol.
Kontrol memudar sekitar 1,8 detik setelah gerakan terakhir. Saat bar seek atau
slider volume sedang digeser, kontrol tetap tampil sampai penyeretan selesai.
Slider volume hanya muncul ketika area speaker di-hover atau menerima fokus
keyboard.

**Perangkat sentuh.** Tap tombol **Pratinjau** di thumbnail untuk memulai.
Ketika kontrol sedang tersembunyi, tap area video yang sedang dipreview untuk
menampilkannya kembali.

**Kontrol.** Tombol Play/Jeda menjeda atau melanjutkan pratinjau. Tombol speaker
mengaktifkan atau mematikan suara, sedangkan slider volume mengatur level 0–1.
Bar seek menampilkan waktu berjalan dan total durasi dalam format `menit:detik`
(atau `jam:menit:detik` untuk video lebih dari satu jam). Saat bar digeser,
waktu target ditampilkan lebih dulu; video baru melompat ke posisi itu ketika
penyeretan dilepas.

**Playback dan penghentian.** Pratinjau selalu dimulai dalam keadaan mute dan
dapat diputar sampai habis selama pratinjau tetap aktif. Pratinjau berhenti
ketika kursor meninggalkan kartu, kartu keluar dari area layar, tautan kartu
dibuka ke halaman Watch, tombol **Pratinjau** ditekan lagi, atau `Esc` ditekan.
Pratinjau juga berhenti saat tab tidak terlihat, halaman ditutup, kartu dihapus
dari halaman, atau stream mengalami galat. Perangkat tanpa hover presisi atau
dengan `prefers-reduced-motion` memakai tombol **Pratinjau**, bukan hover.

**Posisi terakhir.** Keluar dari kartu lalu kembali ke video yang sama
melanjutkan dari posisi terakhir selama halaman masih terbuka. Memuat ulang
halaman atau memutar pratinjau sampai selesai menghapus posisi tersebut,
sehingga pratinjau berikutnya dimulai dari awal. Posisi pratinjau disimpan di
memori halaman dan terpisah dari Resume Modal di halaman Watch.

##### Kartu Sedang Diputar

`video/cards.php` memberi setiap kartu grid atribut `data-video-id` dan badge
**Sedang diputar**. `assets/js/shared/video-mini-state.js` menyimpan video aktif
di `sessionStorage.meel_video_now_playing` (`MEEL_KEYS.VIDEO_NOW_PLAYING`) dan
menandai kartu yang cocok dengan `data-now-playing`, yang menampilkan badge tetap
dan ring merah di sekeliling kartu.

Saat mini-player aktif, pratinjau hover dimatikan dan fokus tetap di mini-player.
Klik kartu lain mengganti video di mini-player; klik kartu yang sedang diputar
memulihkan player penuh (`video/watch.php?v=<id>`), sama seperti menekan `i`.
Menutup mini-player menghapus state dan mengaktifkan kembali pratinjau hover.

Mini-player berada di dalam `video/watch.php` (`#mini-player-shell`, yang
memuat grid Koleksi ke `#temp-index-content`). Hard-load `video/index.php` tanpa
shell mini-player aktif akan membersihkan state tersimpan; refresh halaman
Koleksi dimuat dengan mini-player tertutup.

### Audio Pipeline

```
Upload/Download → FFmpeg Encode → Opus (.ogg)
                                      ↓
                            Thumbnail Extraction
                                (ID3 → JPG)
                                      ↓
                               DB Insert
```

### Download URL Pipeline

```
URL Input → yt-dlp Metadata → Download → Type Check
                                            ↓
                              ┌──────────────┴──────────────┐
                              ↓                             ↓
                          Video                         Music
                              ↓                             ↓
                     FFmpeg HLS                    FFmpeg Opus
                     (codec copy)                   (libopus)
                              ↓                             ↓
                      Sprite + VTT                  Cover Art
                              ↓                             ↓
                         DB Insert                    DB Insert
```

---

## Autentikasi Flow

```
Request → auth.php
  ↓
Session exists? → Tidak → Redirect ke login.php
  ↓ Ya
Validasi last_session_id
  ↓
Berbeda? → Ya → Session Destroy → Redirect ke /err/?code=revoked
  ↓ Tidak
Update last_activity
  ↓
Lanjutkan ke halaman yang diminta
```

### Login Flow

```
POST login
  ↓
Verify CSRF token
  ↓
Validasi username & password
  ↓
Gagal 5x? → Lock 5 menit
  ↓ Berhasil
Cek MFA (mfa_enabled)
  ↓
Aktif? → Simpan mfa_temp_uid → Redirect ke mfa_verify.php
  ↓ Tidak
Set session variables (user_id, username, role)
  ↓
Update last_session_id
  ↓
Redirect ke index.php
```

### MFA Verification Flow

Alur lengkap login → verifikasi MFA ada di [`api.md` › MFA Verification Flow](api.md#mfa-verification-flow).

---

## 26. Modularisasi JS/CSS

MEeL menggunakan pendekatan modular untuk JavaScript dan CSS — setiap modul memiliki file-file terpisah yang dimuat secara dinamis.

### Struktur Direktori Assets

```
assets/
├── css/
│   ├── video/           # Video module CSS (13 file)
│   │   ├── autonext.css   # Overlay auto-next
│   │   ├── base.css     # Base styles
│   │   ├── cards.css    # Video card styles
│   │   ├── fullscreen.css # Fullscreen player
│   │   ├── glow.css     # Ambient glow prosedural edge-flow
│   │   ├── layout.css   # Player layout
│   │   ├── mini-player.css # Floating mini player
│   │   ├── navbar.css   # Video navbar
│   │   ├── player.css   # Plyr overrides
│   │   ├── resume-modal.css # Modal resume playback
│   │   ├── seek.css     # Seek indicator
│   │   ├── toast.css    # Toast notifications
│   │   ├── utility.css  # Utility classes
│   │   └── watch/       # Watch page specific
│   ├── profile/         # Profile module CSS (10 file)
│   │   ├── base.css     # Base profile styles
│   │   ├── cards.css    # Media cards
│   │   ├── coin.css     # MEeLCoin display
│   │   ├── edit.css     # Edit profile
│   │   ├── manage.css   # Profile management
│   │   ├── notification.css # Notification settings
│   │   ├── stat.css     # Statistics
│   │   ├── mfa-switch.css # MFA toggle
│   │   ├── type-badge.css # User role badges
│   │   └── empty-state.css # Empty state displays
│   ├── admin/           # Admin module CSS (6 file)
│   │   ├── activity_log.css # Activity log viewer
│   │   ├── chat.css     # Admin chat styles
│   │   ├── catur.css    # Chess admin
│   │   ├── index.css    # Admin dashboard
│   │   ├── mfa_reset.css # Halaman reset MFA
│   │   └── stats.css    # Halaman statistik
│   ├── music/           # Music module CSS (10 file)
│   │   ├── base.css     # Base music styles
│   │   ├── cards.css    # Music card styles
│   │   ├── layout.css   # Music layout
│   │   ├── mini-player.css # Music mini player
│   │   ├── player.css   # Music player
│   │   ├── playlist.css # Playlist styles
│   │   ├── playlist-modal.css # Modal playlist
│   │   ├── resume-modal.css # Modal resume playback
│   │   ├── utility.css  # Utility classes
│   │   └── visualizer.css # Audio visualizer
│   ├── books/           # Books module CSS (6 file)
│   │   ├── base.css     # Base books styles
│   │   ├── cards.css    # Book card styles
│   │   ├── manga.css    # Manga reader
│   │   ├── pdf.css      # PDF reader
│   │   ├── reader.css   # Book reader base
│   │   └── utility.css  # Utility classes
│   └── shared/          # Shared CSS (10 file)
│       ├── comment.css  # Comment section
│       ├── design-tokens.css # Design tokens
│       ├── htmx-anim.css # Animasi transisi htmx
│       ├── light-theme.css  # Light mode overrides
│       ├── media-preview.css # Gaya pratinjau kartu video
│       ├── nav.css      # Navigation bar
│       ├── notification.css # Notification styles
│       ├── share-modal.css # Modal berbagi
│       ├── theme-tokens.css # Theme CSS variables
│       └── upload-form.css  # Upload form styles
├── js/
│   ├── video/watch/     # Video watch page JS (12 files)
│   │   ├── state.js     # Global state variables
│   │   ├── lifecycle.js # Page lifecycle management
│   │   ├── player-init.js # Player initialization
│   │   ├── player-events.js # Player event handlers + aspect ratio + glow
│   │   ├── recovery.js  # Error recovery & stuck detector
│   │   ├── mini-player.js # Floating mini player
│   │   ├── gestures.js  # Touch gestures
│   │   ├── search.js    # Search functionality
│   │   ├── seek-indicator.js # Seek visual feedback
│   │   ├── vtt-sprites.js # VTT sprite thumbnails
│   │   └── misc.js      # Miscellaneous utilities
│   ├── shared/          # Shared JS (27 file)
│   │   ├── audio-engine.js # Audio engine bersama
│   │   ├── comment.js   # Comment section
│   │   ├── download-backup-codes.js # Unduh kode cadangan
│   │   ├── format-helpers.js # Helper format bersama
│   │   ├── format-time.js # Format waktu mm:ss
│   │   ├── head-meta.js # Pembaruan tag head/meta
│   │   ├── health-reminder.js # Pengingat kesehatan
│   │   ├── htmx-lucide.js # Render ikon Lucide setelah swap htmx
│   │   ├── index-hub.js # Homepage hub
│   │   ├── keyboard.js  # Guard shortcut keyboard
│   │   ├── lang-dropdown.js # Dropdown bahasa
│   │   ├── media-preview.js # Pratinjau kartu video
│   │   ├── video-mini-state.js # State bersama video yang sedang diputar di mini-player
│   │   ├── media-session.js # Media Session API: artwork/metadata kontrol media OS
│   │   ├── mini-player-popstate.js # Keluar mini-player lewat popstate
│   │   ├── nav.js       # Navigation behavior
│   │   ├── notification.js # Notification system
│   │   ├── plyr-config.js # Plyr configuration
│   │   ├── recovery-manager.js # Recovery factory: stuck detector, waiting timeout, reconnect overlay
│   │   ├── resume-modal.js # Resume playback modal
│   │   ├── sentinel-retry.js # Retry sentinel htmx
│   │   ├── share-modal.js # Modal berbagi
│   │   ├── state-keys.js # Kunci state bersama
│   │   ├── temp-index.js # Loader temp index untuk mini-player
│   │   ├── theme.js     # Theme toggle
│   │   ├── upload-heartbeat.js # Heartbeat upload
│   │   ├── upload-progress.js # Progres upload
│   │   └── view-router.js # Router navigasi SPA
│   ├── profile/         # Profile JS (5 files)
│   │   ├── manage.js    # Profile management
│   │   ├── avatar-crop.js # Avatar cropping
│   │   ├── coin-countdown.js # MEeLCoin countdown
│   │   └── theme-init.js # Theme initialization
│   ├── admin/           # Admin JS (3 files)
│   │   ├── activity_log.js # Activity log viewer
│   │   └── chat/        # Admin chat
│   ├── music/           # Music JS
│   │   └── watch/       # Music watch page JS
│   │       ├── player-core.js # Music player core (visualizer, EQ, Media Session)
│   │       ├── description-toggle.js # Toggle "Selengkapnya" untuk deskripsi music
│   │       └── ...
│   └── books/           # Books JS
│       └── read/reader.js # Book reader
```

### Pemetaan CSS per Module

Setiap modul CSS memiliki `manifest.php` yang mendaftarkan file-file CSS-nya. `SwPrecache` membaca manifest ini untuk menghasilkan daftar precache service worker secara otomatis.

```php
// assets/css/video/manifest.php
return ['base.css', 'cards.css', 'fullscreen.css', 'glow.css', 'layout.css',
        'mini-player.css', 'navbar.css', 'player.css', 'seek.css', 'toast.css'];
```

#### Bundle CSS per modul

`scripts/build-css-bundle.php` menggabungkan file-file yang terdaftar di
`manifest.php` menjadi satu `assets/css/<module>/bundle.css`.

- **Manifest tetap daftar utama.** Satu kebenaran; file asli tidak dihapus,
  jadi halaman yang belum memakai bundle tetap jalan.
- **Urutan file dijaga persis** seperti di manifest, karena urutan CSS
  menentukan kaskade — `light-theme.css` harus tetap paling akhir.
- **Bundle tidak di-commit.** `assets/css/*/bundle.css` ada di `.gitignore`,
  jadi clone baru otomatis jatuh ke daftar file individual.

```bash
php scripts/build-css-bundle.php --dry-run   # lihat hasilnya tanpa menulis
php scripts/build-css-bundle.php
```

### Loader Dinamis

JavaScript dimuat secara dinamis oleh `main.js` di setiap halaman modul. File-file JS di-load berurutan sesuai dependency:

```javascript
// Contoh: video/watch/main.js memuat script secara berurutan
const scripts = [
    'state.js', 'recovery.js', 'player-init.js', 'player-events.js',
    'lifecycle.js', 'mini-player.js', 'gestures.js', 'vtt-sprites.js',
    'seek-indicator.js', 'misc.js'
];
```

Halaman watch music juga menggunakan view-router (`shared/view-router.js`) untuk navigasi SPA. Script yang terdaftar di `DIRECT_SCRIPTS` (mis. `recovery-manager.js`, `description-toggle.js`) dimuat via `loadScriptOnce()` saat transisi SPA — memastikan global seperti `meelCreateReconnectOverlay` tersedia saat `player-core.js` dieksekusi.

---

## 27. Adaptive Aspect Ratio Player

Player video MEeL mendukung adaptive aspect ratio untuk berbagai format video (4:3, 16:9, 21:9, portrait).

### Cara Kerja

1. **Placeholder:** Server merender wrapper dengan `style="aspect-ratio: 16/9;"` sebagai default
2. **Runtime:** Saat video metadata loaded, JavaScript `applyMeelVideoAspect()` mengubah aspect-ratio sesuai dimensi aktual
3. **Constraint:** Video non-16:9 mendapat `max-width` proporsional agar height setara 16:9

### Logika `applyMeelVideoAspect(wrapper, videoW, videoH)`

| Kondisi | Behavior |
|---|---|
| Portrait (videoW < videoH) | `max-height: 80vh`, width auto, center horizontal |
| Landscape < 16:9 (4:3, 5:4, 1:1) | `max-width: calc(100% × 9 × videoW / (16 × videoH))`, center |
| 16:9 atau lebih lebar (21:9) | Full width, height natural |

### Contoh Perhitungan untuk 4:3

```
max-width = calc(100% × 9 × 4 / (16 × 3))
         = calc(100% × 36/48)
         = 75% dari parent width
```

Pada parent 1000px:
- **4:3:** 750px × 562.5px (centered)
- **16:9:** 1000px × 562.5px (full width)

Keduanya memiliki height yang sama — video 4:3 lebih kecil dan centered, seperti YouTube.

### CSS Support

```css
/* player.css — mencegah stretching */
.plyr__video-wrapper video {
    object-fit: contain;
}
```

### File Terkait Video Player

| File | Peran |
|---|---|
| `assets/js/video/watch/player-events.js` | Fungsi `applyMeelVideoAspect()` + `meelGlowInlineBox()` + `meelGlowCreate()` |
| `assets/css/video/player.css` | `object-fit: contain` untuk video |
| `assets/css/video/watch/main.css` | Mobile max-height constraint |

---

## 28. Chat API

Sistem chat didokumentasikan di **[Referensi API](api.md#chat-api)**.

---

## Arsitektur ProgressObserver

`Transcoder` adalah class **business-layer murni** — tidak pernah meng-echo HTML/JS. Progress dilaporkan sebagai event terstruktur ke `ProgressObserver`, sehingga engine yang sama berjalan bersih di browser, script CLI, cron, maupun endpoint API tanpa mencemari output buffer.

### File

| File | Peran |
|---|---|
| `modules/core/ProgressObserver.php` | Interface `ProgressObserver` + adapter `CallableProgressObserver` |
| `modules/core/BrowserProgressObserver.php` | Presenter browser: memetakan event ke overlay MEeL (`partials/ui.php`) + panggilan JS `meel*` |

### Penggunaan

```php
// CLI / cron / API — tanpa output sama sekali
$tc = new Transcoder($conn, $uid);

// Overlay streaming browser (upload_advanced.php, transcode.php)
require_once 'modules/core/BrowserProgressObserver.php';
$tc = new Transcoder($conn, $uid, new BrowserProgressObserver());

// Observer kustom atau callable mentah
$tc = new Transcoder($conn, $uid, function (string $stage, array $data): void {
    fwrite(STDERR, "[{$stage}] " . json_encode($data) . PHP_EOL);
});
```

### Kontrak event — `ProgressObserver::onProgress(string $stage, array $data)`

| Stage | Payload | Arti |
|---|---|---|
| `download_start` | `['url' => string]` | Unduh dimulai (titik injeksi overlay) |
| `transcode_start` | `[]` | Transcode dimulai (titik injeksi overlay) |
| `phase` | `['phase' => string]` | Pergantian fase overlay (`transcode`, `sprite`, ...) |
| `download_progress` | `['pct' => int]` + opsional `eta`, `speed`, `size`, `frag` | Progress yt-dlp |
| `transcode_progress` | `['pct' => int, 'label' => ?string]` | Progress FFmpeg |
| `sprite_progress` | `['pct' => int, 'label' => ?string]` | Progress sprite/VTT |
| `done` | `['title' => string, 'url' => string]` | Video selesai difinalisasi |
| `done_transcode` | `['title' => string, 'download_link' => string]` | Transcode audio selesai |
| `error` | `['message' => string]` | Error fatal yang ditampilkan ke user |

Tidak ada stage `redirect`. Observer versi lama punya case `redirect` yang
kosong untuk navigasi browser, tapi tidak pernah ada yang memancarkannya —
navigasi musik lewat string berawalan `REDIRECT:` yang ditangani di
`upload_advanced.php`, bukan lewat event progres. Case itu sudah dihapus.

Tiap stage ditangani method private sendiri, yang dijangkau lewat peta
`BrowserProgressObserver::STAGE_HANDLERS`. `onProgress()` hanya mencari
handler-nya, jadi stage yang dipancarkan tapi tak terpetakan akan hilang
diam-diam; `BrowserProgressObserverTest` membaca sumber transcoder dan
memastikan setiap stage yang dipancarkan punya handler.

**Jaminan:**
- Exception observer ditangkap dan di-log di dalam `emit()` — tidak pernah merambat ke pipeline media (tidak ada proses yatim atau file setengah pindah)
- Tanpa observer terpasang, `emit()` adalah no-op — nol polusi output buffer
- Download musik mengembalikan string berawalan `REDIRECT:` sehingga *caller* yang memutuskan kelanjutan (tidak ada `exit` di business layer)

---

## Konvensi Keamanan Filesystem (tanpa @)

Setelah audit engine pemrosesan media, codebase **tidak pernah memakai operator `@` (error suppression) pada operasi filesystem** (`unlink`, `rmdir`, `mkdir`, `copy`, `rename`, `fopen`, `scandir`, `file_put_contents`, ...). `@` yang serampangan menyembunyikan kegagalan permission/IO yang nyata — mis. USB HDD yang ter-mount read-only, atau folder temp milik proses lain — dan membuat debugging mustahil.

Setiap akses filesystem mengikuti tiga aturan:

1. **Cek keberadaan & permission secara proaktif** — guard dengan `is_file()`, `is_dir()`, `is_readable()`, `is_writable()` sebelum menyentuh filesystem. Ingat: `unlink`/`rmdir` butuh **parent directory yang writable**, bukan hanya file yang ada.
2. **Cek nilai balik** — perlakukan `false`/`null` sebagai kegagalan dan log via `error_log()` (atau logger khusus) termasuk path yang terlibat.
3. **Pakai helper bersama, bukan `@` inline** — gunakan helper terpusat di bawah daripada menebar suppression ad-hoc.

### Helper filesystem bersama

| Helper | Lokasi | Tujuan |
|---|---|---|
| `ensureDir()` | trait `FfmpegUtils` | Pembuatan ala `mkdir -p` dengan logging |
| `removeFile()` | trait `FfmpegUtils` | unlink ber-guard (keberadaan + parent writable) |
| `removeDir()` | trait `FfmpegUtils` | Pembersihan dir datar (glob → removeFile → rmdir) |
| `moveFile()` | trait `FfmpegUtils` | Pindah lintas-device dengan cek device `stat()` |
| `GarbageCollector::removeFile()` | `GarbageCollector.php` | unlink statis ber-guard |
| `GarbageCollector::removeDirectory()` | `GarbageCollector.php` | Pembersihan rekursif ber-guard (melewati subtree non-writable, `rmdir` hanya saat kosong) |
| `meel_write_cache_file()` | `helpers/storage.php` | Tulis cache **atomic** (file sementara + `rename()`), bukan `LOCK_EX` |
| `meel_read_cache_file()` | `helpers/storage.php` | Baca cache JSON + cek TTL + kunci wajib (satu-satunya implementasi di repo) |
| `meel_sweep_stale_cache_tmp()` | `helpers/storage.php` | Buang sisa `.tmp.*` dari proses yang mati saat menulis cache |

---

<div align="center">
  <sub><a href="index.md">← Kembali ke Index Dokumentasi</a></sub>
</div>
