# 👨‍💻 Panduan Development & Kontribusi

Panduan untuk pengembang yang ingin berkontribusi atau memahami standar koding di MEeL-HUB.

---

## Daftar Isi

- [Lingkungan Development](#lingkungan-development)
- [Prinsip Zero-Build & Peta Cache](#prinsip-zero-build--peta-cache)
- [Standar Koding](#standar-koding)
- [Struktur Database](#struktur-database)
- [Coding Conventions](#coding-conventions)
- [Catatan `.htaccess` & Route Legacy](#catatan-htaccess--route-legacy)
- [Testing](#testing)
- [MFA / TOTP Development](#mfa--totp-development)
- [Pull Request Guide](#pull-request-guide)
- [Troubleshooting Development](#troubleshooting-development)
- [Kontrak Waktu](#kontrak-waktu)
- [Housekeeping & Throttle](#housekeeping--throttle)
- [Cache & Performa](#cache--performa)
- [Video Repair Service & Worker](#video-repair-service--worker)
- [Backfill Metadata Bahasa Inggris](#backfill-metadata-bahasa-inggris)
- [Anotasi untuk Static Analyzer](#anotasi-untuk-static-analyzer)
- [Notifikasi](#notifikasi)
- [Resource untuk Developer](#resource-untuk-developer)

---

## Lingkungan Development

### Setup Development

1. **Install dependencies:**
```bash
# Clone repo
git clone https://github.com/mifada2543/MEeL-HUB.git MEeL
cd MEeL

# Copy config
cp auth/settings.example.php auth/settings.php
cp auth/config.example.php auth/config.php

# Setup database (lihat installation.md)
```

2. **Aktifkan debug mode:**
```php
// Di awal file PHP yang sedang dikerjakan
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

3. **Nonaktifkan HDD check untuk development:**
```php
// modules/core/helpers.php - comment out baris berikut
// if (!is_dir(MEEL_HDD_BASE)) { ... }
```

4. **Path konfigurasi terpusat:**
   Semua path penyimpanan dikelola dari **satu tempat** (`auth/settings.php`):
   ```php
   define('MEEL_HDD_BASE', '/media/username/MEeL/media');
   ```
   Tidak perlu lagi mencari-cari path di banyak file. (`auth/config.php` hanya entry point — tidak berisi konstanta storage.)

4. **Tools yang disarankan:**
- Editor: VS Code dengan PHP Intelephense
- Database: MySQL Workbench / phpMyAdmin
- API Testing: Postman / Insomnia
- Browser: Chrome DevTools untuk debugging HTMX

### Catatan Lingkungan Dev

- ⚠️ `MEEL_TEST_DB_HOST=127.0.0.1` **wajib** untuk integration test. Socket MariaDB XAMPP ada di `/opt/lampp/var/mysql/mysql.sock`, sedangkan PHP CLI mencari `/var/run/mysqld/mysqld.sock` (`mysqli.default_socket`) → `No such file or directory`. `localhost` gagal, TCP `127.0.0.1` jalan. Ini masalah mesin dev saja — CI sudah benar (`ci.yml` memakai `127.0.0.1`).
- ⚠️ `StorageMountGuardTest` (menjalankan subprocess PHP via `proc_open`) pernah gagal 1× (`exit 255`) bila suite dijalankan **bersamaan** dengan proses test lain yang menyentuh `temp/`. Jangan dijalankan paralel dengan `security_test` / `check_deploy`.
- Angka pada kolom **IO/R** di `htop` adalah *laju baca*, bukan RSS.

## Prinsip Zero-Build & Peta Cache

MEeL sengaja tetap **zero-build**: tidak ada bundler, tidak ada `node_modules` yang wajib, dan CSS/JS dikirim sebagai aset jadi. Tailwind hanya dibangun manual lewat `scripts/build-css-bundle.php` bila memang perlu; hasilnya tetap file statis.

### Aturan yang tidak boleh dilanggar

- Jangan menambahkan Vite/Webpack/PostCSS/npm build ke runtime.
- Jangan menambahkan Redis/APCu/Memcached/Node/systemd worker. Runtime web saat ini PHP 8.0.30 (XAMPP) dan tidak memuat ekstensi tersebut.
- Cache persisten hanya lewat helper file di `temp/`: `meel_read_cache_file()`, `meel_write_cache_file()`, dan invalidator yang sudah ada.
- Optimasi hanya dilakukan setelah ada angka before/after. Jangan mengganti arsitektur tanpa bukti.
- Usahakan ≤3 file per perubahan; satu tujuan per commit.

### Peta cache

| Cache | Lokasi | TTL | Invalidasi |
|---|---|---|---|
| Statistik media | `temp/cache/media_stats_*.json` | 30 detik | `meel_invalidate_media_stats_cache($table)` |
| Ukuran direktori | `temp/dirsize_<md5>.cache` | 300 detik | `invalidate_dir_size_cache_path($path)` / `invalidate_dir_size_cache($username)` |
| Statistik server | `temp/cache/server_stats_info.json` | 300 detik | TTL / `GarbageCollector` |
| Orphan admin | `temp/cache/admin_orphans.json` | — | ikut invalidasi statistik media |

`temp/.htaccess` menolak akses web ke seluruh isi `temp/`. `GarbageCollector` membersihkan cache yang sudah kedaluwarsa; invalidator di atas dipakai saat upload/hapus agar angka langsung segar.

### Stream video

`authorize_stream()` dipanggil saat halaman watch dibuka. Token berlaku 12 jam, di-refresh otomatis setiap lebih dari 5 menit selama segmen masih diminta, dan daftar path/token dibatasi 500 entri per session. Jangan menurunkan TTL tanpa menguji playback panjang dan pause lama.

### Verifikasi wajib

```bash
/opt/lampp/bin/php -l path/ke/file.php
/opt/lampp/bin/php vendor/bin/phpunit --no-coverage --testsuite='MEeL Core Unit Tests'
php tests/security_test.php
```

---

## Standar Koding

### PHP

#### 1. PSR-12 Basic Coding Style

```php
<?php
// Gunakan PHP tags dengan benar
declare(strict_types=1);

namespace MEeL\Modules;

class MediaLibrary
{
    private mysqli $conn;
    
    public function __construct(mysqli $connection)
    {
        $this->conn = $connection;
    }
    
    public function getVideos(int $limit = 15, int $offset = 0): mysqli_result
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM video ORDER BY upload_date DESC LIMIT ? OFFSET ?"
        );
        $stmt->bind_param("ii", $limit, $offset);
        $stmt->execute();
        return $stmt->get_result();
    }
}
```

#### 2. Prepared Statements WAJIB

```php
// ✅ BENAR - Prepared Statement
$stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

// ❌ SALAH - Jangan gunakan query() dengan concatenation
// $result = $conn->query("SELECT * FROM users WHERE username = '$username'");
```

#### 3. Parameter Binding Types

| Type | PHP Type | SQL Type |
|---|---|---|
| `i` | int | INTEGER |
| `d` | float | DOUBLE/FLOAT |
| `s` | string | VARCHAR/TEXT |
| `b` | blob | BLOB/BINARY |

#### 4. Error Handling

```php
try {
    $stmt = $conn->prepare("INSERT INTO video (...) VALUES (...)");
    if (!$stmt) {
        throw new Exception($conn->error);
    }
    $stmt->bind_param("sss", $title, $filename, $description);
    if (!$stmt->execute()) {
        throw new Exception($stmt->error);
    }
} catch (Exception $e) {
    error_log("[MEeL] ERROR: " . $e->getMessage());
    return ['status' => 'error', 'msg' => $e->getMessage()];
}
```

#### 5. Class Naming Convention

```php
// Class: PascalCase
class MediaLibrary {}
class BookRepository {}
class DriveUserContext {}
class DriveViewRenderer {}

// Methods: camelCase
public function getVideos();
public function toggleLike();
public function processDownload();

// Properties: camelCase with $ prefix
private $user_id;
private $base_path;
private $conn;
```

#### 6. Constants

```php
// Class constants: UPPER_SNAKE_CASE
private const FFMPEG_THREADS = 8;
private const HLS_SEGMENT_DURATION = 10;
private const DOWNLOAD_TIMEOUT = 900;

// Global constants: MEEL_HDD_* untuk path terpusat (di auth/settings.php)
define('MEEL_HDD_BASE', '/media/username/MEeL/media');
define('MEEL_HDD_VIDEO_UPLOAD', MEEL_HDD_BASE . '/video/upload/');
```

#### 7. Type Hints

Properti class dan parameter constructor **wajib** memiliki type hints (PHP 8.1+):

```php
// ✅ BENAR - Type hints
private \mysqli $conn;
private int $user_id;
private string $username;

public function __construct(\mysqli $db_connection, int $session_user_id, string $session_username) { ... }

// ❌ SALAH - Tanpa type hint
// private $conn;
// public function __construct($db_connection, $session_user_id) { ... }
```

### JavaScript

#### 1. Event Handlers

```javascript
// ✅ BENAR - Named functions
function handleSearch(event) {
    const query = event.target.value;
    // ...logic
}

// ❌ SALAH - Inline anonymous functions in HTML
// onclick="doSomething()"
```

```javascript
// ✅ BENAR - Event listeners
document.getElementById('search-input').addEventListener('input', handleSearch);
```

#### 2. HTMX Integration

```javascript
// Monitor HTMX events
document.body.addEventListener('htmx:afterOnLoad', function(evt) {
    // Re-initialize Lucide icons after HTMX swap
    lucide.createIcons();
    
    // Re-attach event listeners
    setupMusicItemClicks();
});
```

#### 3. Variables & Functions

```javascript
// Variables: camelCase
let isMiniPlayerActive = false;
const miniPlayerIndex = document.getElementById('mini-player-index');

// Functions: camelCase
function updateIndexUI() {}
function toggleMiniLoopIndex() {}

// Global functions for HTML onclick: window scoped
window.miniPlayPauseIndex = function() {};
```

### CSS

Proyek menggunakan **TailwindCSS (self-hosted, purged)** untuk styling utama, dengan CSS kustom minimal untuk efek khusus.

```css
/* CSS kustom hanya untuk efek yang tidak bisa dicapai dengan Tailwind */
body::before {
    content: '';
    position: fixed;
    inset: 0;
    background-image: url("data:image/svg+xml,...");
    pointer-events: none;
    z-index: 0;
}

/* Animasi kustom */
@keyframes meel-fade-in {
    from { opacity: 0; backdrop-filter: blur(0px); }
    to { opacity: 1; backdrop-filter: blur(8px); }
}
```

### Database

#### Naming Convention

```sql
-- Tables: lowercase, plural
CREATE TABLE video (...);
CREATE TABLE music (...);
CREATE TABLE playlists (...);
CREATE TABLE playlist_tracks (...);

-- Columns: snake_case
id, user_id, created_at, is_active, path_folder

-- Foreign keys: descriptive
CONSTRAINT fk_parent_comment FOREIGN KEY (parent_id) REFERENCES comments (id)
```

#### Migration Pattern

Karena MEeL belum menggunakan migration framework, ikuti pattern ini:

```sql
-- File: migrations/001_add_description_column.sql
ALTER TABLE video ADD COLUMN description text DEFAULT NULL;
ALTER TABLE music ADD COLUMN description text DEFAULT NULL;

-- Update di update.php
-- Tambahkan entry di tabel updates
```

#### Migrasi v13/v14 — status encode & antrean perbaikan video

Migrasi ini menambah kolom pada `video` dan tabel antrean job. Jalankan
`php database/migrate.php` **sebelum** memakai halaman perbaikan video; tanpa
kolom tersebut panel disembunyikan dan publish mengarah ke `?msg=Invalid_Video`.
Deteksi kolom admin memakai `information_schema` (`meel_admin_video_column_exists`)
agar panel tidak error pada database yang belum termigrasi.

| Versi | Nama migrasi | Sumber | Isi |
|---|---|---|---|
| v13 | Status encode video & antrean perbaikan manual | `database/migrate.php:765-812` | Kolom `encode_status`, `repair_note`, `repair_request_status`, `repair_requested_by`, `repair_requested_at`, `repair_admin_comment`, `repair_completed_at` pada `video`; tabel `video_encode_jobs`; indeks `idx_video_encode_status`, `idx_video_repair_request_status` |
| v14 | Permintaan perbaikan video dari uploader + riwayat verifikasi admin | `database/migrate.php:813-852` | Lanjutan kolom/riwayat permintaan perbaikan dan verifikasi admin |

Skema bersih (`database/schema.sql:148-176`) sudah memuat kolom, tabel
`video_encode_jobs`, dan kedua indeks di atas — import schema tidak perlu
menjalankan v13/v14 lagi. Seperti biasa, perubahan skema wajib disinkronkan
antara `migrate.php` dan `schema.sql`.

---

## Struktur Database

### Entity Relationship Diagram

```
users ──1:N── video
users ──1:N── music
users ──1:N── books
users ──1:N── comments
users ──1:N── playlists
users ──1:N── interactions
users ──1:N── upload_queue
users ──1:N── drive_files

comments ──1:N── comments (parent_id, nested)

playlists ──1:N── playlist_tracks
music ──1:N── playlist_tracks
```

### Key Relationships

| Table | Foreign Key | References | Type |
|---|---|---|---|
| `video` | `user_id` | `users.id` | CASCADE |
| `music` | `user_id` | `users.id` | CASCADE |
| `books` | `user_id` | `users.id` | SET NULL |
| `comments` | `user_id` | `users.id` | CASCADE |
| `comments` | `parent_id` | `comments.id` | CASCADE |
| `interactions` | `user_id` | `users.id` | NO ACTION |
| `playlists` | `user_id` | `users.id` | CASCADE |
| `playlist_tracks` | `playlist_id` | `playlists.id` | CASCADE |
| `playlist_tracks` | `music_id` | `music.id` | CASCADE |

---

## Coding Conventions

### Gaya Komentar

- **Bebas untuk *why*** — alasan desain, trade-off, jebakan yang pernah terjadi
  (mis. "tanpa reset ini loop render berhenti senyap"), dan kontrak yang tidak
  terbaca dari kode.
- **Dilarang mengulang kode** — komentar yang hanya menceritakan apa yang baris
  di bawahnya lakukan tidak menambah informasi dan cepat basi.
- **Detail teknis panjang → dokumentasi** — kontrak API, alur pipeline, dan
  catatan perilaku yang butuh konteks panjang ditulis di file MD; file kode
  cukup menunjuk ke sana.
- **Tanpa banner seksi** — jangan pakai blok pemisah `/* ==== 1. Nama ==== */`;
  pemisah bab di file JS cukup baris kosong.

#### Kapan komentar dihapus

Berlaku untuk kode first-party. **Dikecualikan:** file vendor/pihak ketiga
(`assets/js/compatibilitas/`, `*.min.js`, `plyr.css`, `tailwind.min.css`,
`font.css`, dll.), marker `reference build:` hasil `marks.php`, dan file
konfigurasi (`.htaccess`, `install.sh`, `.github/workflows`). Daftar resmi file
pihak ketiga beserta versinya ada di `assets/README.md`.

**Dihapus:**

1. Banner & pemisah — `/* ==== */`, `/* ---- */`, `────`, `════`, `// 1. Nama`;
   blok cukup dipisah baris kosong.
2. Komentar yang mengulang kode (apa yang baris di bawahnya lakukan).
3. Komentar kosong dan duplikat berurutan (`//`, `/** */`).
4. Kode mati yang dikomentari — hapus kodenya, jangan disimpan sebagai komentar.
5. Docblock yang hanya mengulang nama fungsi/konstanta
   (`/** Tolak (nonaktif)? */` di atas `return ...`).
6. `@param`/`@return` yang hanya menduplikasi tipe dari signature; **disisakan**
   bila menambah kontrak (nilai balik khusus, format array, enum status).
7. Komentar langkah-demi-langkah di test (`// buat data`) — sisakan yang
   menjelaskan *mengapa* skenario itu dipilih.
8. Header naratif panjang → pindahkan ke `docs/id/development.md`
   (`docs/en/development.md`), file cukup pointer 1–2 baris.

**Dipertahankan:**

- Komentar *why*: trade-off, invarian keamanan/race, perilaku browser/GPU/DB
  yang tidak terbaca dari kode.
- PHPDoc yang menjelaskan kontrak nyata, bukan tipe ulangan.
- Marker `reference build:`, lisensi, dan attribution vendor.

### Keamanan

1. **Selalu Prepared Statement** — Tidak ada SQL concat
2. **Selalu htmlspecialchars()** — Untuk output
3. **CSRF Token** — Setiap form POST wajib
4. **Role Check** — Sebelum aksi sensitif
5. **Input Validation** — Tipe, ukuran, ekstensi file
6. **Tanpa `@` (error suppression) pada operasi filesystem** — gunakan guard proaktif
   `is_file()`/`is_dir()`/`is_readable()`/`is_writable()`, cek nilai balik, dan pakai
   helper bersama (trait `FfmpegUtils`, `GarbageCollector::removeFile()`/`removeDirectory()`,
   `meel_write_cache_file()`). Lihat [Konvensi Keamanan Filesystem](modules.md#konvensi-keamanan-filesystem-tanpa-).
7. **Session Boot Terpusat** — Setiap entry point wajib memanggil `meel_boot_session()`
   (dari `modules/auth/helpers/session.php`) — jangan `session_name()` + `session_start()`
   manual. Fungsi ini yang menjamin cookie sesi memakai flag `HttpOnly`/`SameSite=Lax`/
   `Secure` (auto-detect HTTPS) dan timeout 12 jam secara konsisten.

### File Structure per Modul

Setiap modul (video, music, books, drive) mengikuti pola. Halaman diakses via
**URL bersih** (front controller `router.php` → `modules/core/Router.php`),
contoh `video/beranda` → `video/index.php`, `music/watch?v=X` → `music/watch.php`:

```
[module]/
├── index.php          # Katalog / daftar (URL: [module]/beranda)
├── watch.php          # Player / detail (URL: [module]/watch?v=X)
├── upload.php         # Form upload (URL: [module]/upload)
├── search_[module].php  # Pencarian (HTMX) (URL: [module]/search)
├── load_more.php      # Infinite scroll — batch berikutnya + rantai sentinel (hx-trigger=revealed) (URL: [module]/load-more)
└── [module]_item.php  # Komponen kartu
```

### HTMX Pattern

```php
<!-- Trigger -->
<input type="text" name="search"
    hx-get="video/search"
    hx-trigger="keyup[key=='Enter']"
    hx-target="#video-container"
    hx-indicator="#search-indicator">

<!-- Target -->
<div id="video-container">
    <!-- Results loaded here -->
</div>

<!-- Indicator -->
<div id="search-indicator" class="htmx-indicator">
    <div class="animate-spin">⏳</div>
</div>
```

### Pola Infinite Scroll (Sentinel)

Dipakai library video & music, hasil search, sidebar rekomendasi watch, dan grid channel profil — menggantikan tombol "Muat Lebih Banyak" lama:

```html
<!-- Sentinel: elemen yang sama menjadi requester sekaligus target -->
<div id="load-more-area" role="status"
    hx-get="load-more?offset=15&page=1"
    hx-target="#load-more-area"
    hx-swap="outerHTML"
    hx-trigger="revealed">          <!-- htmx memicu saat masuk viewport -->
    <div class="animate-spin …"></div>
    <span>Memuat...</span>
</div>
```

**Aturan:**
- **Semantik rantai:** setiap respons berisi kartu berikutnya **plus sentinel
  pengganti**. Elemen hasil swap baru mulai tanpa `data-hx-revealed`, sehingga
  rantai terus terpicu selama sentinel terlihat di viewport.
- **Terminal:** saat `offset + limit ≥ total` (atau `hasMore` false) server
  mengirim end box **"Out Of Content · Konten sudah tidak ada lagi"** — respons
  kosong juga menghasilkan end box yang sama.
- **Retry saat gagal:** `assets/js/shared/sentinel-retry.js` menghapus
  `data-hx-revealed` dari sentinel yang request-nya gagal, sehingga scroll
  *berikutnya* memicunya lagi (retry by user scroll — tanpa loop otomatis).
- **Id itu penta:** pertahankan id sentinel (`#load-more-area`, `#load-more-music`,
  `#load-more-music-search`, `#channel-more-area`) — CSS `overflow-anchor: none`
  dan guard `isFromLoadMore` di `assets/js/music/index/index.js` bergantung padanya.
  Hasil search memakai id sentinel terpisah agar pembersihan pasca-search tidak mematikannya.
- **Gotcha:** pada swap `outerHTML`, `htmx:afterSwap` menyala **sekali per elemen
  baru** — kartu tidak punya `id` sehingga `targetId === ""`. Perlakukan fragment
  swap sebagai content update (lihat `isFragmentSwap` di
  `assets/js/music/index/index.js`), kalau tidak logika view-boot
  (`bootPlayerIndex()` termasuk scroll-to-active) jalan per kartu dan menarik
  halaman saat scroll.
- **Jangan** memasangkan `revealed` dengan smooth-scroll programatik — loop
  `scrollTo` akan terus menarik halaman tanpa henti (alasan `load-more.js` lama dihapus).

### CSS File Organization

```css
/* assets/css/[module].css */

/* 1. CSS Variables */
:root {
    --bg-main: #0b0f1a;
    --accent: #3b82f6;
}

/* 2. Base styles */
body { ... }

/* 3. Component styles */
.glass { ... }

/* 4. Utility overrides */
@media (max-width: 768px) { ... }
```

### Theme System (Light/Dark Mode)

MEeL mendukung light dan dark mode dengan arsitektur CSS variables:

```
assets/css/shared/
├── theme-tokens.css    # CSS variables (meel-bg, meel-surface, meel-text, dll.)
├── light-theme.css     # Light mode overrides untuk Tailwind utilities
└── design-tokens.php   # Shared tokens untuk upload forms
```

**Cara Kerja:**
1. `theme-tokens.css` mendefinisikan CSS variables untuk dark mode (default)
2. `light-theme.css` override variables saat `html[data-theme="light"]`
3. `theme.js` manage toggle, localStorage, dan DB sync
4. Toggle hanya tersedia di halaman Profile

**Adding Light Mode Support:**
- Gunakan CSS variables (`var(--meel-bg)`, `var(--meel-surface)`, dll.)
- Hindari hardcoded colors seperti `bg-[#0d1017]` atau `text-gray-300`
- Jika harus menggunakan Tailwind hardcoded, tambah override di `light-theme.css`
- Logo/icon harus di-exclude dari color overrides (gunakan `:not(.nav-logo-text)`)

**Theme Toggle Flow:**
```
User klik toggle → MEELTheme.toggle()
→ applyTheme('light'/'dark')
→ Save ke localStorage + DB (jika login)
→ Update CSS variables + icon + label
```

---

## Catatan `.htaccess` & Route Legacy

### `auto_prepend_file` gerbang arcade (portabel & fail-closed)

- `arcade/.htaccess` memakai `php_value auto_prepend_file _gate.php` dengan **filename polos tanpa path**: PHP me-resolve relatif terhadap cwd = direktori script utama yang dieksekusi, sehingga portabel di mesin mana pun (tanpa path absolut hardcoded).
- Konsekuensi fail-closed: skrip yang dieksekusi langsung di subdirektori wajib punya `_gate.php` sendiri — cukup satu baris `require __DIR__ . '/../../_gate.php';` (lihat `arcade/chess/controller/_gate.php`).
- Request clean-URL (router di root) **tidak** kena `php_value` ini — gating-nya oleh `modules/core/Modules.php` di Router.

### `controllers/.htaccess` menaungi aturan 301 legacy

`Deny from all` di `controllers/.htaccess` (file include-only; akses langsung 403 by design, diuji `security_test.php:419`) menaungi seluruh aturan 301 `controllers/*` di root `.htaccess` — aturan itu terlihat mati padahal hidup. Sifatnya **latent**: bila deny dilepas, aturan tetap mengarah 301 ke rute induk yang benar.

### Route dihapus (Fase 0/T7) & rute bersih

- `profile/manage-action`, `admin/actions`, `admin/data` dihapus dari `Router.php` — keduanya fragment include ber-guard `MEEL_MANAGE_ACCESS`/`MEEL_ADMIN_CONTEXT` sehingga route mandiri mustahil berdiri. URL lama di-301 ke induk (`/profile/manage`, `/admin`) di root `.htaccess`.
- `assets/js/drive/upload.js` memakai rute bersih `../api/ajax-refresh`; URL lama `controllers/api/ajax_refresh.php` selalu 403 oleh deny di atas.
- Catatan empiris: root 301 generik **tidak** diproses untuk subtree `arcade/` (seluruh `*.php` arcade dieksekusi langsung).

---

## Testing
### Debug Tools

```php
// 1. PHP Error Log
error_log("[MEeL] Debug message: " . $variable);

// 2. AJAX Response Log (server-side)
error_log("LIKE.PHP - POST: " . json_encode($_POST));

// 3. Browser Console
console.log('HTMX response received');
console.error('Error:', error);

// 4. Query Logging
$stmt = $conn->prepare("SELECT ...");
// Pastikan prepared statement tidak error
if (!$stmt) error_log("SQL Error: " . $conn->error);
```

### Properti Internal mysqli Tidak Bisa di-Fake

`num_rows`, `affected_rows`, dan properti internal serupa adalah **read-only virtual property** di PHP 8.x. Override method maupun `__get()` sama-sama **tidak mengintervensi** — `ReflectionMethod('mysqli_result', 'num_rows')` bahkan melempar *method does not exist*, yang membuktikan murni itu property.

Konsekuensi praktis: **kode produksi jangan bergantung pada membaca properti internal tersebut** kalau pemanggilannya ingin bisa diuji dengan `tests/unit/support/MysqlFake.php`. Kalau memang butuh nilai tersebut, kirim lewat parameter atau kembalikan lewat jalur lain.

### Cache Statis Lintas-Test

`get_user_role()` dan `get_user_active()` memakai `static $cache` per proses PHP. Cache ini **tidak** di-reset antar-test, jadi satu test bisa meracuni test lain yang jalan belakangan di proses yang sama. Contoh nyata: `MediaViewerTest` membuat `MediaViewer` dengan **koneksi mock**, dan konstruktor memanggil `get_user_role($mock, 1)`. Mock tidak punya baris, jadi fungsi itu mengembalikan fallback `'user'` — dan **memoisasi** nilai fallback itu ke `static $cache[1]`. Beberapa test kemudian, di proses yang sama, memakai DB test sungguhan dengan `role = 'admin'`, tapi cache basal lebih dulu.

Yang membuat ini sulit dideteksi: testnya **lulus saat dijalankan sendiri** (`--filter`), gagal hanya saat seluruh suite jalan.

Aturannya: **cache hanya boleh menyimpan fakta, bukan ketidakpastian.** Baris yang tidak ditemukan berarti "belum tahu", bukan "user ini punya role `user`". Jadi hasil negatif sengaja **tidak** di-memoisasi:

```php
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($row === null) {
    return 'user';          // fallback, TIDAK masuk cache
}

$role = (string)$row['role'];
$cache[$user_id] = $role;   // fakta → aman di-cache
```

`get_user_active()` punya masalah kembar: ia memoisasi `false` turunan dari baris yang tidak ada, sehingga user yang baru aktif tetap terbaca non-aktif sampai proses berakhir. Dikunci oleh `tests/unit/UserRoleCacheNotFoundTest.php`.

### Konstanta Media Dikunci di `tests/bootstrap.php`

Konstanta path media (`MEEL_HDD_*`) ditetapkan di `tests/bootstrap.php`, **sebelum** file produksi mana pun yang bisa mendefinisikannya saat di-`require`. `modules/core/TranscoderBase.php` mendefinisikan `MEEL_HDD_BASE` sebagai placeholder `'/path/to/your/media'` kalau konstantanya belum ada — dan `require_once` **tidak bisa dibatalkan**, jadi setiap test yang jalan sesudahnya melihat `meel_media_base_path('video')` bernilai placeholder yang tidak writable.

Solusinya konstantanya dikunci lebih dulu ke `temp/media-test/`. Dua efek sekaligus: urutan test tidak lagi menentukan hasil, dan tidak ada lagi direktori media yang bocor ke luar repo saat test berjalan.

### Infrastruktur Test

**`createMock(mysqli::class)` menghabiskan 8,86 GiB RAM.** PHPUnit membangun kelas mock lewat `eval()` dan **menahannya di static cache selama proses**. `mysqli` punya `bind_param(string $types, mixed &...$vars)` — parameter by-reference + variadik — sehingga kelas hasil generate-nya sangat besar, dan menumpuknya di beberapa test memindahkan proses ke territory GB.

Solusi: `tests/unit/support/MysqlFake.php` — `FakeMysqli`, `FakeMysqliStmt`, `FakeMysqliResult` sebagai subclass yang **tidak memanggil constructor parent** (tanpa koneksi, tanpa kelas yang di-generate, RAM ≈ 0). Ditambah `phpunit.xml` → `<ini name="memory_limit" value="2G"/>`; tanpa itu satu test salah bisa menghabiskan RAM mesin sebelum ketahuan. Hasil: **8,86 GiB → 453 MiB** (~19× lebih ringan), OOM hilang.

> **Aturan:** kalau menambah test yang butuh `mysqli`, pakai `FakeMysqli` — **jangan** `createMock(mysqli::class)`. Kalau memang perlu mock, buat di `setUp` **sekali** lalu pakai ulang.

### Gate Verifikasi

```bash
vendor/bin/phpunit --testsuite='MEeL Core Unit Tests'
MEEL_TEST_DB_HOST=127.0.0.1 vendor/bin/phpunit --testsuite='MEeL Integration Tests'
php tests/functional_test.php
php tests/security_test.php
php tools/check_deploy.php
php database/migrate.php   # 2× untuk idempotensi
php scripts/gc.php          # housekeeping berat (butuh $server = TCP)
```

---

## MFA / TOTP Development

### TOTP Implementation (Time-based One-Time Password)

Parameter TOTP (algoritma, digit, time step, window, encoding) dijelaskan di [`security.md` › TOTP Implementation](security.md#totp-implementation).

### Helper Functions

Implementasinya ada di `modules/auth/helpers/mfa.php` — berkas itu satu-satunya
sumber kebenaran, jadi tidak disalin ke dokumentasi. Fungsinya: `generate_mfa_secret()`,
`generate_totp()`, `verify_totp()`, `verify_totp_step()`, `generate_backup_codes()`,
`verify_backup_code()`, `generate_otpauth_url()`, `base32_decode()`.

### Backup Codes System

Format dan penyimpanan backup code (hash bcrypt, sekali pakai) dijelaskan di [`security.md` › Backup Codes](security.md#backup-codes). Implementasinya di `modules/auth/helpers/mfa.php`.

### Database Schema

3 kolom baru di tabel `users` (sekarang tercakup di migrasi **v1** — dulunya legacy v9):

```sql
ALTER TABLE users
    ADD COLUMN mfa_secret      VARCHAR(64)  DEFAULT NULL AFTER last_session_id,
    ADD COLUMN mfa_backup_codes TEXT        DEFAULT NULL AFTER mfa_secret,
    ADD COLUMN mfa_enabled     TINYINT(1)   DEFAULT 0     AFTER mfa_backup_codes;
```

### MFA Session Flow

Alur session MFA (login → `mfa_temp_uid` → verifikasi → session penuh) ada di [`api.md` › MFA Verification Flow](api.md#mfa-verification-flow).

### Rate Limiting

| Endpoint | Limit | Mekanisme |
|---|:---:|---|
| MFA Verify | 10 gagal → lock 5 menit | Session-based `mfa_fail_count` + `mfa_locked_until` |
| Backup Password | 5 gagal → lock 5 menit | Session-based `backup_pwd_attempts` + `backup_pwd_lock_until` |

### Security Considerations

Model keamanan MFA (secret, backup codes, brute force, admin reset) ada di [`security.md` › Multi-Factor Authentication](security.md#multi-factor-authentication-mfa). Catatan khas development:

- **QR Code** — 100% offline (library qrcode.min.js lokal, tidak ada data dikirim ke server eksternal)
- **Activity Log** — Semua event MFA (setup, verify, gagal, reset) dicatat di `activity_log`

### Testing MFA Locally

1. **Aktifkan MFA:** Buka `profile/index.php` → klik toggle MFA → ikuti setup
2. **Dapatkan TOTP:** Buka `auth/mfa_setup.php`, scan QR dengan Google Authenticator
3. **Simulate TOTP:** Gunakan `generate_totp($secret)` via script test untuk verifikasi
4. **Test rate limit:** Input kode salah 10× → cek lockout
5. **Test backup code:** Coba salah satu backup code untuk login
6. **Test admin reset:** Login sebagai admin → `admin/mfa_reset.php` → reset user

---

## Pull Request Guide

### 📜 Lisensi & Kontribusi

Proyek ini dilisensikan di bawah **GNU Affero General Public License v3.0 (AGPLv3)**. Lihat file [`LICENSE`](../../LICENSE) untuk teks lengkap.

> **Dengan mengirimkan Pull Request, Anda menyetujui bahwa kontribusi Anda akan dilisensikan di bawah AGPL v3** — lihat [Pasal 10](https://www.gnu.org/licenses/agpl-3.0.html#section10) (Automatic Licensing of Downstream Recipients).

#### Copyright Header pada File Baru

Setiap file sumber baru (PHP, JavaScript, CSS) **wajib** menyertakan header copyright berikut:

```php
/**
 * MEeL - Media Hub Platform
 *
 * @copyright Copyright (C) 2026 Mifada
 * @license   https://www.gnu.org/licenses/agpl-3.0.html GNU AGPL v3
 */
```

#### Atribusi & Modified Version

AGPL v3 mewajibkan (Pasal 5a):
1. Setiap file yang dimodifikasi harus diberi **notice perubahan** yang jelas
2. File yang dimodifikasi harus tetap **mengacu pada lisensi AGPL v3**
3. **Karya turunan** (derivative work) harus dirilis di bawah **lisensi yang sama**
### Git Commit Convention

```
[type]: Deskripsi singkat (max 50 chars)

- Detail perubahan jika perlu
- Bisa multi-line
```

**Type:**
| Type | Penggunaan |
|---|---|
| `feat` | Fitur baru |
| `fix` | Bug fix |
| `security` | Perbaikan keamanan |
| `perf` | Optimasi performa |
| `refactor` | Refactoring kode |
| `docs` | Dokumentasi |
| `style` | CSS/perbaikan UI |

**Contoh:**
```
feat: Add playlist queue next/prev navigation

- Implement auto-next on song end
- Add keyboard shortcuts for skip
- Fix mini player sync across pages
```

### Branch Strategy

```
main (stable)
  └── Experiment (development branch)
       ├── feature/[nama-fitur]
       └── fix/[nama-fix]
```

---

## Troubleshooting Development

Troubleshooting HTMX didokumentasikan di **[Panduan Troubleshooting](troubleshooting.md#masalah-ikon)**.

### ❌ "Headers already sent" error

**Penyebab:** Output sebelum `header()` atau `session_start()`.

**Solusi:**
```php
// Output buffering di awal
ob_start();

// Atau pindahkan session_start() ke paling atas
session_name('meel');
session_start();

// Redirect dengan JavaScript fallback
if (!headers_sent()) {
    header("Location: index.php");
} else {
    echo "<script>window.location.href='index.php';</script>";
}
```

### ❌ Session tidak tersimpan

**Cek:**
1. `session_name('meel')` dipanggil SEBELUM `session_start()`
2. `auth/config.php` di-include di setiap halaman
3. Tidak ada output sebelum `session_start()`
4. Folder session writable

### ❌ SweetAlert2 tidak muncul

**Cek:**
1. File `assets/js/compatibilitas/sweetalert2.all.min.js` ter-load
2. Fungsi `meelAlertRedirect()` didefinisikan di `assets/js/compatibilitas/script.min.js`
3. Tidak ada CSS conflict

---


## Kontrak Waktu

Kolom `DATETIME` di MySQL **tidak menyimpan timezone**. Nilai yang ditulis bisa datang dari dua jam berbeda:

| Sumber | Jam yang dipakai |
|---|---|
| `NOW()` / `CURRENT_TIMESTAMP` | jam server MySQL (`@@time_zone`) |
| `date()` / `time()` / `strtotime()` | jam PHP (`date_default_timezone_get()`) |

Hampir seluruh kode repo membaca kolom datetime lewat `strtotime()` → selalu jam PHP. Begitu jam PHP berbeda dari `time_zone` MySQL, kolom yang ditulis `NOW()` terlihat di masa depan, dan dua hal rusak: `$elapsed = max(0, time() - $ts)` jadi negatif lalu di-clamp `0` (countdown dan umur selalu penuh), serta ambang `col <= $threshold` tidak pernah true (logika refill/lockout mati total).

**Aturan repo:** kalau sebuah kolom `DATETIME` dibaca lewat `strtotime()`/`time()` dari PHP, kolom itu **wajib ditulis dari jam PHP**. Gunakan `meel_now()` / `meel_now_ago()` dari `modules/core/helpers/datetime.php`. `NOW()` hanya boleh tetap dipakai bila kolomnya dibaca murni sebagai DATETIME SQL (mis. `ORDER BY created_at DESC`) tanpa pernah dibandingkan dengan jam PHP.

| Kolom | Ditulis | Dibaca | Gejala kalau timezone meleset |
|---|---|---|---|
| `users.meelcoin_last_refill` | Jam SQL (`NOW()` / `DATE_ADD`) | Jam SQL (`TIMESTAMPDIFF`, `NOW()`) | Tidak terpengaruh; jangan campur dengan jam PHP |
| `users.last_activity` | 5 titik produksi (lihat di bawah) | 6+ titik | user yang di-"kick" tetap tampil ONLINE |

`users.meelcoin_last_refill` sengaja dikecualikan dari aturan konversi PHP: `MeelCoin::refill()` menghitung siklus, memajukan anchor, dan menghitung countdown sepenuhnya dengan jam database. API membawa `server_time` + `next_refill_at` ke UI, jadi browser tidak perlu membandingkan jam lokal dengan nilai DATETIME. Jangan mengubah jalur ini menjadi `strtotime()`/`time()`.

Titik tulis `last_activity` yang sudah dikonversi: `activity_logger.php` (UPDATE user terautentikasi + INSERT guest `ON DUPLICATE KEY UPDATE`), `auth/login.php` (×2), `auth/mfa_verify.php`, `auth/auth.php`, dan `admin_actions.php` (`kick_user`, yang sebelumnya memakai `DATE_SUB(NOW(), INTERVAL 10 MINUTE)`).

**Audit yang belum selesai:** kolom `created_at`, `login_attempts`, dan `rate_limit` **masih ditulis `NOW()`**. Untuk `created_at` dampaknya display-only (drift jam di `admin/activity_log.php`) — belum diaudit per-kolom. Lakukan audit ini sebelum membangun worker berbasis waktu, karena scheduler berbasis waktu makin sensitif terhadap skew.

Di mesin dev, PHP CLI memakai `date.timezone = UTC` sementara MariaDB `@@time_zone = SYSTEM` = WIB (UTC+7) — selisih 25195 detik ≈ 7 jam. Test integrasi refill menjaga agar perhitungan tetap memakai jam database, bukan jam PHP.

## Housekeeping & Throttle

### ActivityLogger

`ActivityLogger::onRequest($conn)` dipanggil dari `auth/config.php`. Yang dijaga adalah **biaya**, bukan perilakunya:

- **Throttle 60 detik.** Signature `last_page|device|access_via|ip_address` disimpan di `$_SESSION['_meel_touch']`; payload identik dalam window itu tidak ditulis ulang. Signature sengaja memuat halaman + perangkat + jaringan supaya perpindahan halaman tetap tercatat seketika, bukan menunggu window habis.
- **Skip respons non-HTML.** `shouldSkipTelemetry()` menolak partial htmx (`HTTP_HX_REQUEST`), `Accept` yang tidak memuat `text/html`/`*/*` (JSON & segmen HLS), dan endpoint `stream.php` / `file.php`.
- 🔒 **Bagian keamanan TIDAK di-throttle.** `enforceIpBan()` dan `enforceSingleSession()` selalu jalan. Throttle hanya untuk telemetry — throttle di sini akan membuka celah revoke.
- ⚠️ **`$hasRun` static tidak berguna di PHP-FPM.** Static tidak di-share antar-request, jadi guard itu hanya berguna di dalam satu proses. Motif sebenarnya throttle adalah **file**, bukan static.

### GarbageCollector

`run()` menjalankan dua hal mahal pada **setiap request**: scan direktori storage dan `RateLimiter::cleanup()`. Keduanya berada di balik satu file throttle (`temp/gc_run_last_run.txt`, `RUN_INTERVAL_SECONDS = 60`), dengan batas waktu 3 detik.

**Pemisahan CLI/web:** `ALTER TABLE ... AUTO_INCREMENT` memblokir metadata MySQL dan `syncViewsFromLogs()` menulis ulang kolom agregat — keduanya terlalu berat untuk request. Dipindah ke `GarbageCollector::runCliMaintenance()`, yang memiliki **seatbelt `PHP_SAPI !== 'cli'`**: dipanggil dari web request menjadi no-op, bukan error. Entry point `scripts/gc.php` (mode `--run-only` untuk housekeeping ringan).

## Cache & Performa

### Query yang benar-benar mahal

`isServerBusy()` hanya butuh **angka**, jadi memakai `COUNT(*)` per tabel — bukan menarik seluruh baris antrean (URL, username, `created_at`) lengkap dengan JOIN dan filesort. `getActiveQueues()` **dipertahankan** karena `server_stats.php`, `server_stats_sse.php`, dan `admin_actions.php` memang butuh detail baris.

Jumlah query tidak berkurang (`Com_select` tetap 2 di kedua jalur). Benefit-nya ada di **payload dan parse**: pada 2.001 baris `processing` × 200, jalur count 109 ms · 0 B, jalur penuh 7.088 ms · 1.366.920 B. `EXPLAIN`: jalur `COUNT(*)` → `type: ref`, `key: status`, `Using index` (covering, tak perlu menyentuh baris); jalur penuh → JOIN `users` + `Using temporary; Using filesort`.

`MediaViewer::__construct()` memakai `get_user_role()` dan `get_user_active()` (`modules/auth/helpers/user.php`, cached, `LIMIT 1`) — hampir selalu kena cache karena `MediaViewer` dipakai di halaman yang sudah punya sesi.

### Sampling id acak tanpa `ORDER BY RAND()`

| Fungsi | Peran |
|---|---|
| `meel_media_stats_all()` | **Satu** query `UNION ALL` untuk `video`/`music`/`books` (COUNT + MIN(id) + MAX(id)), cache file per tabel 30 detik |
| `meel_media_stats()` | Satu tabel; cache miss menghangatkan **ketiganya** sekaligus |
| `meel_pick_random_ids()` | Sampling **rentang acak** untuk rekomendasi |
| `meel_invalidate_media_stats_cache()` | Buang cache (dipanggil di 5 titik mutasi) **sekaligus** cache orphan admin |
| `meel_media_table_whitelist()` | Validasi nama tabel (anti injeksi lewat nama tabel) |

Strategi sampling: beberapa jendela `id >= ? ORDER BY id LIMIT ?` dengan titik awal acak, digabung jadi himpunan unik. Setiap jendela memakai indeks id (range scan) → biaya `O(log n + limit)`, tanpa filesort, dan tetap unbiased ke seluruh rentang id. **`ORDER BY RAND()` kini nol tersisa di seluruh query repo.**

Advice "ambil 500 id pertama dengan `LIMIT 500`" **ditolak** — itu akan membiasakan rekomendasi ke id terkecil. Sampling rentang acak tetap unbiased ke seluruh rentang dan **selalu** punya `LIMIT`, jadi memenuhi maksud "jangan tarik seluruh tabel" tanpa mengorbankan sebaran.

### Konvensi cache file

1. **Tulis lewat `meel_write_cache_file()` saja** — tidak pernah `file_put_contents()` langsung. Fungsi itu menulis file sementara lalu `rename()`, sehingga atomic. `LOCK_EX` **bukan** padanan atomic: ia hanya mengunci penulis, sedangkan pembaca tetap bisa membaca file yang sedang ditulis.
2. **Baca lewat `meel_read_cache_file()` saja** — jangan tulis ulang logika TTL per file. Kunci waktu yang dipakai: `ts` (bawaan), `time` (`dir_size`), `checked_at` (orphan admin).
3. **TTL pendek + invalidasi saat mutasi** — TTL bukan alat kesegaran. Cache yang harus disegarkan di-invalidate di titik mutasi (`meel_invalidate_media_stats_cache()` juga membuang cache orphan). TTL hanya menahan scan berulang saat refresh cepat.
4. **Hanya JSON** — tidak ada `serialize()`/pickle di cache.
5. **Direktori harus group-writable** — `temp/cache/` dibuat dengan mode `0775`. Untuk instalasi lama: `sudo chgrp daemon temp/cache && sudo chmod 775 temp/cache`.

Path cache bisa dialihkan lewat konstanta **`MEEL_MEDIA_CACHE_DIR`** (mengikuti pola `MEEL_SERVER_STATS_CACHE`) supaya test tidak bergantung pada hak akses `temp/cache/` milik Apache. Cache orphan admin mengikuti konstanta yang sama lewat `meel_admin_orphan_cache_path()` (override `MEEL_ADMIN_ORPHANS_CACHE`).

### Conditional request untuk media streaming

Tiga fungsi murni (bukan inline di dalam fungsi yang me-`exit()`), supaya bisa diuji:

| Fungsi | Peran |
|---|---|
| `meel_cache_is_fresh()` | Keputusan 304 dari `If-None-Match` / `If-Modified-Since` |
| `meel_media_etag()` | Strong ETag dari path+size+mtime |
| `meel_media_cache_control()` | `m3u8` → `private, no-cache`; lainnya → `private, max-age=31536000, immutable` |

Aturan yang harus dijaga:

- 🔒 **Tidak pernah 304 pada Range request.** 304 + 206/`Content-Range` bersamaan itu respons invalid. Syaratnya `if (!$isPartial && …)`.
- 🔒 **Tetap `private`, tidak pernah `public`.** Konten di-gate per sesi/pengguna; `public` berisiko bocor lewat shared cache/CDN ke pengguna lain.
- Playlist HLS berubah terus (segmen baru ditambahkan) → wajib divalidasi ulang. Segmen/berkas media immutable setelah ditulis → boleh dicache lama.
- `ETag`, `Last-Modified`, `Cache-Control` dikirim di **kedua** jalur (X-Sendfile **dan** streaming), bukan hanya satu.

`If-None-Match: *` harus dianggap fresh (RFC 7232 §3.2).

### Versi aset

`meel_asset_dir_version()` sengaja memakai max-mtime **direktori**, bukan versi per-file. Alasannya: `assets/js/{video/watch,music/index,music/watch}/main.js` membaca `?v=` dari `document.currentScript.src` lalu meneruskannya ke seluruh modul anak yang dimuat dinamis — kalau versinya per-file, perubahan pada modul anak **tidak akan menginvalidasi cache browser sama sekali**, hanya file entry yang berubah. Closure penuhnya ada di build content-hash. Daftar pemanggil `meel_asset_dir_version()` dikunci di `AssetVersioningTest`.

---

## Video Repair Service & Worker

Subsistem perbaikan video (commit `07ac232`) memisahkan antrean job, worker CLI,
dan verifikasi admin. Rujukan utama: `modules/transcoder/VideoRepairService.php`,
`scripts/video_repair_worker.php`, dan `controllers/admin/admin_actions.php`.

> **Kontrak upload:** video selalu dipublikasikan dengan `encode_status='ok'`
> disertai diagnostik di `repair_note`/warning. **Tidak ada** auto-repair saat
> upload, encode ulang otomatis, atau penghapusan media. Nilai `needs_repair`
> pada `encode_status` hanya data lama/manual; panel dan filter sengaja
> mencocokkan keduanya.

### Siklus job & status video

Job `video_encode_jobs` mengikuti state machine:

```
pending → processing(5) → processing(90) → completed(100)
```

`processing(5)` menandai job diambil, `processing(90)` menandai encoding
berjalan, dan `completed(100)` menandai output siap diperiksa. Status video
berganti mengikuti tahap:

```
repairing/repair_queued → repairing/repair_encoding → repairing/encoded_pending_verification
```

`completed` **belum** berarti tayang: admin masih harus membuka
`admin/verify-video?id=<id>` lalu **Tandai lolos & publikasikan**. Bila gagal,
job menjadi `failed`, `repair_note` ditulis (maks 6000 karakter), dan
`repair_request_status` di-reset ke `pending` agar bisa dicoba lagi.

### Dedup, lock & log

- Satu job aktif per video (dedup) — permintaan kedua tidak membuat job baru.
- Lock per video: `temp/video_repair/video-<id>.lock`.
- Log: `temp/video_repair/job-N/repair.log` dan `temp/video_repair/dispatch.log`.
- Input pekerjaan disimpan sebagai `options.json` dan `concat.txt` di folder job.
- Seluruh direktori berada di `temp/`, yang sudah ditolak akses webnya oleh
  `temp/.htaccess`.

### Engine fallback & output HEVC

Pilihan engine di halaman verifikasi diterjemahkan menjadi rantai fallback:

| Pilihan | Rantai |
|---|---|
| `gpu` / `auto` | `qsv, vaapi, cpu` |
| `vaapi` | `vaapi, cpu` |
| `cpu` | `cpu` |

QSV memakai `encgpu-qsv` lalu `hevc_qsv` dengan GOP tertutup. Output yang
dihasilkan: HEVC bertag `hvc1`, GOP 48 closed, segmen 10 detik,
`independent_segments`, AAC 128k; berkas VTT dan `thumb_sprite.webp`
dipertahankan. File asli dicadangkan ke `video/_repair_backups/` sebelum swap;
staging memakai `.repair-<job>-<nonce>`, nama segmen diberi awalan `_repair_`,
dan playlist tidak diubah.

Resolver encoder: `MEEL_VIDEO_ENCODER_FFMPEG` → `/usr/bin/ffmpeg` →
`/usr/local/bin/ffmpeg` → binary terkonfigurasi. Bundled `ffmpeg-lite`
**sengaja tidak dipakai** untuk encode video. `encgpu-qsv` diambil dari
`MEEL_ENCGPU_QSV_BIN` dengan fallback `command -v encgpu-qsv`; argumen dan input
dilewatkan terpisah, dan output parsial dibersihkan saat gagal. Tanpa `ffprobe`,
validasi output turun ke decode-only dan mencatat catatan LIMITATION di log.

### Validasi playlist aman & rollback

- Playlist harus berbentuk `video/<folder>/<file>.m3u8`, diverifikasi dengan
  `realpath`, tanpa symlink, `..`, atau NUL; segmen `.ts` divalidasi.
- Playlist terenkripsi maupun fragmented ditolak; sumber concat menolak newline.
- Output diterima hanya bila ada satu playlist + `EXT-X-ENDLIST`, segmen
  self-contained, dan `ffprobe` melaporkan `hevc` per segmen (decode-only bila
  `ffprobe` tidak ada).
- Kegagalan validasi atau DB memulihkan file asli dari backup dan mengembalikan
  `repair_request_status` ke `pending`.
- Penghapusan hasil verifikasi dibatasi `realpath` + `str_starts_with` ke root
  media, sekaligus menghapus baris `video_encode_jobs` dan notifikasi terkait.

### Auto-dispatch & worker CLI

Admin memicu worker lewat `shell_exec` dengan `nohup … >> temp/video_repair/dispatch.log`.
Path PHP CLI diambil dari `MEEL_PHP_PATH`, fallback `/usr/bin/php`. Bila
dispatch gagal, halaman kembali dengan `?msg=queued_cli` — operator wajib
menjalankan worker sendiri:

```bash
php scripts/video_repair_worker.php [job-id]
```

Perintah ini **CLI only**; tanpa argumen worker mengambil job `pending`
teroldest. Semua POST repair dilindungi CSRF + `MEEL_ADMIN_CONTEXT`/`is_admin`.

### Variabel lingkungan

| Variabel | Peran |
|---|---|
| `MEEL_VIDEO_ENCODER_FFMPEG` | Path encoder video; fallback ke `/usr/bin/ffmpeg`, `/usr/local/bin/ffmpeg`, lalu binary terkonfigurasi |
| `MEEL_ENCGPU_QSV_BIN` | Path binary `encgpu-qsv`; fallback `command -v encgpu-qsv` |
| `MEEL_PHP_PATH` | Binary PHP CLI untuk auto-dispatch worker; fallback `/usr/bin/php` |

> `auth/settings.example.php` **tidak** diubah oleh perubahan ini — ketiga
> variabel di atas belum tersedia di berkas contoh tersebut.

---

## Backfill Metadata Bahasa Inggris

`database/backfill_english_metadata.php` menambah token pencarian Bahasa
Inggris ke `search_metadata` video dan musik dengan ID yang sama.

```bash
php database/backfill_english_metadata.php            # default: dry-run
php database/backfill_english_metadata.php --ids=12,34 --apply
php database/backfill_english_metadata.php --all --limit=100 --apply
```

| Opsi | Fungsi |
|---|---|
| `--ids=...` | Batasi ke daftar ID tertentu |
| `--all` | Proses seluruh baris |
| `--apply` | Tulis perubahan (tanpa ini berarti dry-run) |
| `--dry-run` | Hitung perubahan tanpa menulis (default) |
| `--limit=N` | Batasi jumlah baris per proses |

- Defaultnya **dry-run**; `--apply` yang menyimpan hasil.
- `--ids` vs `--all` saling eksklusif, demikian juga `--dry-run` vs `--apply`.
  Tanpa `--ids`/`--all` skrip berhenti dengan error.
- Proses `video` dan `music` dengan ID sama, batch 50, `usleep(100000)` untuk
  `--all`, transaksi per tabel, lalu ringkasan `selected/changed/unchanged/
  updated/skipped`. Cache dibersihkan setelah update.

Helper di `modules/core/helpers/metadata.php`: `generate_english_search_terms()`
dan `merge_search_metadata()` — menambah token Inggris **tanpa menghapus** yang
lama, lowercase UTF-8, dan idempoten. Edit judul video di admin juga me-merge
`search_metadata` lama + baru (`admin/edit-video.php:136`). Alias Jepang baru di
`modules/core/japanese_aliases.php` mencakup `おどりゃんせ` → Odoryanse (Let's
Dance), `ユリイ・カノン`/`YurryCanon` → YurryCanon, `MIKU&GUMI` → Hatsune Miku
and GUMI, `Leo/need`, `KAITO`, dan `3DMV` → 3D Music Video. Cache pencarian
per-viewer (`viewer_user_id`) dibersihkan lewat `SearchEngine::clearCache()`.

## Anotasi untuk Static Analyzer

Halaman admin mewarisi variabel dari file yang di-`include` (`auth/config.php`, `controllers/admin/admin_data.php`) — sah saat runtime, tapi tidak terlihat oleh static analyzer karena analyzer tidak menelusuri variabel lintas `include`. Karena itu 12 halaman admin punya blok `@var` di awal file.

### Satu Variabel per Baris `@var`

```php
/** @var \mysqli_result $a, $b, $c; @var array $d */   // ❌ hanya baris pertama terbaca
```

Bentuk daftar berkoma **tidak dipahami analyzer mana pun** — hanya baris `@var` pertama yang dibaca, sisanya diabaikan diam-diam. Perbaikannya:

- satu variabel per baris `@var`;
- blok docblock **harus diletakkan sebelum pemakaian pertama** — `@var` hanya berlaku ke depan. Inilah alasan `$conn` masih dilaporkan error saat bloknya diletakkan setelah pemakaian pertama.

Baris `@var` ini **fungsional** (bukan komentar hiasan) — menghapusnya mengembalikan ratusan `P1008` di editor.

> **Catatan:** PHPStan pernah dicoba (level 2, scope `admin/`) dan berhasil menurunkan 165 error menjadi 0 — tapi **dicabut lagi**. Alasannya: config `scanFiles`-nya rapuh (path absolut; kalau salah satu di-rename, PHPStan hanya print "Scanned file … does not exist" lalu keluar diam-diam dan hasilnya menyesatkan), belum ada job CI yang menjalankannya, dan `require-dev` tidak ikut terpasang di build produksi. `@var` yang diperbaiki tetap valuable untuk IDE.

### `P1038` pada `FakeMysqliStmt::bind_param()`

`P1038` = "method signature incompatible with parent". Satu-satunya trigger di repo ini adalah test double mysqli, dan itu **false positive dari stub Intelephense**:

| Bentuk | Diterima PHP 8.3? |
|---|---|
| Stub Intelephense 1.18.5: `bind_param($types, &$var1, &...$_)` | ❌ **DITOLAK engine** |
| Nyata: `bind_param(string $types, mixed &...$vars): bool` | �
 DITERIMA |

Stub Intelephense belum menyusul perubahan signature `mysqli_stmt::bind_param()` di PHP 8.0, jadi analyzer dan engine **tidak bisa dipenuhi bersamaan**. Ditutup lewat `.vscode/settings.json` → `intelephense.diagnostics.exclude`, dikunci ke file dan kode saja (`["P1038"]`) supaya pemeriksaan lain di file yang sama tetap aktif. Konsekuensi praktis: `FakeMysqliResult::close()` ditulis `: void` mengikuti stub analyzer, meski runtime PHP menerima juga bentuk untyped — bentuk `: void` memenuhi keduanya.

## Notifikasi

Tujuan: notifikasi MEeLCoin **isi ulang** otomatis, sekaligus menghentikan pertumbuhan `user_notifications` tanpa batas.

### Aturan 1 — Notifikasi isi ulang otomatis

Dibuat di dalam `MeelCoin::refill()`, bukan di titik pemanggil. Alasannya: jumlah yang dikreditkan hanya diketahui di sana, jadi tidak ada pemanggil yang bisa lupa. `refill()` dipanggil dari 7 tempat produksi dan **tidak satu pun berubah**. Role `admin` sudah keluar lebih dulu di `refill()` (`if ($role === 'admin') return true;`), sehingga otomatis tidak menerima notifikasi.

Pesannya memakai jumlah yang benar-benar dikreditkan, bukan angka tetap:

> Saldo Anda bertambah {jumlah} dari isi ulang.

Hardcode "25" akan berbohong di dua kasus nyata:

| Sumber | Nilai |
|---|---|
| Default `meelcoin_user_refill` | **15** |
| Default `meelcoin_member_refill` | 25 |
| Semua nilai | bisa diubah admin di `admin/meelcoin.php` → `site_settings` |
| Jumlah nyata | `min($refillAmt, $maxCoins - $current)` — **dipotong sisa kapasitas** |

Jadi user `member` dengan saldo 45 (max 50) dan refill 25 hanya menerima **+5**. Tipe notifikasi memakai ulang `meelcoin` (bukan tipe baru), supaya `$validTypes`, `$ICONS`, dan filter di `notification.js` tidak perlu berubah dan seluruh histori koin tetap dalam satu tab.

### Aturan 2 — Coalescing notifikasi `like`

Satu video viral bisa menghasilkan ratusan like dalam hitungan menit. Tanpa penggabungan, uploader menerima ratusan baris notifikasi yang isinya cuma "X menyukai karyamu". Jadi `Notification::create()` menjadi no-op bila notifikasi `like` untuk pengguna yang sama sudah dibuat dalam **60 menit terakhir**. Atribut yang dikorbankan: identitas peng-`like` di dalam jendela tersebut (notifikasi menampilkan orang pertama yang memicu) dan video mana pun ikut tertunda. Batasnya jadi jelas: **maksimal satu notifikasi like per jam per pengguna**.

Hanya `like` yang digabung. Tipe lain **tidak boleh** di-throttle:

| Tipe | Alasan |
|---|---|
| `reply` | percakapan — tanpa notifikasi berarti komentar hilang |
| `admin_chat` | pesan admin harus masuk semuanya |
| `meelcoin` | terikat pada saldo — user perlu riwayat utuh |
| `system` | pengumuman sistem |

### Aturan 3 — Retensi: 50 baris & 15 hari

`Notification::pruneUser()` menghapus baris yang berumur lebih dari **15 hari**, atau berada di luar **50 terbaru** (urut `created_at DESC, id DESC`). Baris yang belum dibaca juga ikut terhapus bila sudah terdorong keluar batas 50 — sah karena halaman notifikasi memang tidak pernah menampilkan lebih dari itu.

Dijalankan dari `scripts/gc.php` (CLI/cron), bukan dari web request — prune membuat `DELETE` dan tidak pantas dipanggil per-request. `pruneAll()` mengembalikan jumlah **pengguna** yang dipangkas, bukan jumlah baris: `mysqli_stmt::$affected_rows` adalah properti internal yang tidak bisa dibaca pada test double, jadi menghitung baris akan membuat kode sulit diuji tanpa manfaat nyata.

Indeks `idx_un_user_type_created (user_id, type, created_at)` menopang lookup coalescing `like` sekaligus jadi covering untuk query pruning. Migrasi **v4** + `schema.sql` sudah disinkronkan (keduanya wajib ikut, sesuai konvensi T9) dan sudah diverifikasi idempoten 2×.

`tests/unit/NotificationRetentionTest.php` (11 test) mengunci: hanya `like` yang punya jendela coalescing, tipe lain tidak menyentuh DB sama sekali, kedua batas retensi benar, argumen tidak masuk akal di-clamp (keep ≥ 1), dan prune tidak menyentuh pengguna lain.
## Resource untuk Developer

### File Penting untuk Dipahami

| File | Alasan |
|---|---|
| `auth/config.php` | Entry point configurasi |
| `auth/auth.php` | Authentication middleware |
| `modules/core/helpers/` | Utilitas global (helpers.php = shim) |
| `modules/core/Transcoder.php` + `modules/transcoder/` | Facade + service terpecah: `EncodeService`, `DownloadService`, `TranscodeService` (extend `TranscoderBase`) |
| `modules/core/Uploader.php` | Proses upload file |
| `modules/core/System.php` | Queue & monitoring |
| `modules/auth/RateLimiter.php` | API Rate Limiter |
| `modules/core/ProgressObserver.php` | Kontrak event progress (interface + adapter callable) — lihat `modules.md` |
| `modules/core/BrowserProgressObserver.php` | Presenter browser — memetakan event engine ke overlay/JS `meel*` |
| `modules/core/GarbageCollector.php` | Auto-cleanup |
| `modules/media/SearchEngine.php` | FULLTEXT Search engine |
| `modules/core/japanese.php` | Japanese text processing |
| `modules/core/bootstrap.php` | Bootstrap & environment |
| `modules/exceptions/*.php` | Exception classes |
| `modules/transcoder/FfmpegUtils.php` | FFmpeg utilities trait |
| `modules/transcoder/VideoRepairService.php` | Service perbaikan video — state machine job, engine fallback, validasi playlist, backup/rollback, dan notifikasi |
| `auth/mfa_setup.php` | MFA Setup (multi-step: secret → QR → verify → backup) |
| `auth/mfa_verify.php` | MFA TOTP verification page (rate limited) |
| `controllers/system/mfa.php` | MFA backend controller (generate/download backup codes) |
| `admin/mfa_reset.php` | Admin MFA reset panel |
| `partials/ui.php` | Overlay UI system (JS heavy) |
| `assets/js/shared/keyboard.js` | Guard shortcut keyboard bersama (meelKeyShortcutIgnored) — dipakai misc/mini-player video & music |
| `assets/js/video/watch/misc.js` | Shortcut spesifik video (L=loop, A=auto-next, S=AI-upscale, B=ambient-glow) |
| `assets/js/video/watch/mini-player.js` | Shortcut video (N=next, I=mini-player) + logika mini-player |
| `assets/js/music/watch/misc.js` | Shortcut musik (L=loop, E=equalizer, V=visualizer, I=mini-player) |
| `assets/js/shared/temp-index.js` | Loader bersama index.php ke #temp-index-content tanpa reload (meelLoadTempIndex) — dipakai mini-player video & music |
| `assets/js/shared/plyr-config.js` | Konfigurasi dasar Plyr bersama (MEEL_PLYR_COMMON: iconUrl, speed, keyboard, tooltips) — dipakai player video & music |
| `assets/js/shared/upload-progress.js` | Animasi progress-bar upload bersama (meelUploadProgress) — dipakai halaman upload music & video |
| `assets/js/shared/resume-modal.js` | Modal resume bersama (meelResumeModal) + keyboard guard (flag `meelResumeModalActive`) — dipakai player-events video & player-core music |
| `assets/js/shared/format-time.js` | Formatter waktu mm:ss bersama (formatTime) — dipindah dari music/shared/utils.js, dipakai mini-player music & resume-modal |
| `assets/js/shared/mini-player-popstate.js` | Handler popstate bersama untuk keluar dari mode mini-player (meelMiniPlayerPopstate) — dipakai mini-player watch video & music |
| `assets/js/video/watch/main.js` | Entry point folder watch/ — memuat sibling secara sinkron (document.write) |
| `assets/js/video/watch/state.js` | Video player state management |
| `assets/js/video/watch/player-init.js` | Plyr + HLS.js initialization |
| `assets/js/video/watch/player-events.js` | Orkestrasi event (auto-next, glow edge-flow, resume) |
| `assets/js/video/watch/mini-player.js` | Mini-player floating mode |
| `assets/js/video/watch/recovery.js` | Player auto-recovery system — menggunakan factory dari `recovery-manager.js`, plus self-heal ber-grace-period untuk error decode/network |
| `assets/js/video/watch/gestures.js` | Mobile touch gestures |
| `assets/js/music/watch/main.js` | Entry point folder watch/ — memuat sibling secara sinkron (document.write) |
| `assets/js/music/watch/mini-player.js` | Mode mini-player music (Spotify-style) — dipisah dari player-core.js |
| `assets/js/music/watch/player-core.js` | Inti player music (visualizer, EQ, bitrate, Media Session, logika resume-modal & sesi) |
| `assets/js/music/watch/description-toggle.js` | Toggle "Selengkapnya" deskripsi music + deteksi overflow |
| `assets/js/shared/recovery-manager.js` | Recovery factory — stuck detector, waiting timeout, reconnect overlay (shared video & music) |
| `assets/js/shared/media-session.js` | Media Session API helper — memperbarui kontrol media OS dengan artwork/metadata |
| `assets/js/shared/media-preview.js` | Kontrol pratinjau kartu video HLS (hover/tap lewat `data-video-preview`) — play/suara/progress, auto-hide kontrol 1800 ms, buffer 45/90 detik, mulai dari awal, retry sekali saat `hls.js`/HLS fatal gagal, dan timeout pemuatan `hls.js` 10 detik; dimatikan saat mini-player video aktif |
| `assets/js/shared/video-mini-state.js` | State bersama video yang sedang diputar di `sessionStorage` (`meel_video_now_playing`) — `write`/`clear`/`setActive`/`savePosition`/`syncCards`, menandai kartu dengan `data-now-playing`, siarkan `meel:videomini:change`; hard-load tanpa shell mini-player membersihkan state stale |
| `assets/js/shared/audio-engine.js` | Mesin audio bersama (`meelGetAudioEngine` / `window.__meelAudioEngine`) — audio + Plyr, EQ Web Audio 6 band & analyser, mount/loadTrack/unloadTrack; dipakai pemutar musik |
| `assets/js/shared/view-router.js` | Navigasi tampilan SPA `meelNavigateView` — tukar body via fetch/DOMParser + pushState, script/style dimuat sekali, node `[data-meel-persist]` dipertahankan; skrip musik yang dimuat ulang menandai `window.__meelCurrentView` (`index`/`watch`) |
| `assets/js/music/watch/state.js` | Music player state, preset equalizer & marker sesi resume (`window.__meelResumeSessionActive`) |
| `assets/js/profile/manage.js` | Profile management (edit, delete media) |
| `assets/js/profile/avatar-crop.js` | Avatar cropping tool |
| `assets/js/profile/coin-countdown.js` | MEeLCoin refill countdown |
| `assets/js/profile/theme-init.js` | Theme initialization on profile page |
| `assets/js/admin/activity_log.js` | Activity log viewer with 3 tabs |
| `assets/js/admin/edit/video-repair-request.js` | Modal konfirmasi permintaan perbaikan video di editor (Iya/Batal + hitung mundur 5 detik, fallback `window.confirm`) |
| `assets/js/shared/nav.js` | Navigation bar behavior |
| `assets/js/shared/theme.js` | Theme toggle logic |
| `assets/js/shared/notification.js` | Notification polling system |
| `assets/css/video/player.css` | Plyr video player overrides (object-fit: contain) |
| `assets/css/profile/*.css` | Profile module CSS (10 files: base, cards, coin, edit, manage, notification, stat, mfa-switch, type-badge, empty-state) |
| `assets/js/video/watch/upscaler.js` | AI Upscale berbasis WebGPU (model/mode/scale, glow) — mengekspor `window.MEEL_UPSCALER` + `window.toggleUpscale()` untuk pintasan `S` |
| `assets/css/video/resume-modal.css` | Modal resume video — z-index fullscreen + cincin fokus tombol navigasi keyboard |
| `scripts/video_repair_worker.php` | Worker CLI perbaikan video — `php scripts/video_repair_worker.php [job-id]`, tanpa argumen ambil job `pending` teroldest |
| `database/backfill_english_metadata.php` | CLI backfill token pencarian Bahasa Inggris — dry-run by default, opsi `--ids`/`--all`/`--apply`/`--dry-run`/`--limit=N` |

### Video — Ambient Glow

Ambient glow halaman tonton digambar prosedural sebagai aliran warna dari tepi
video, bukan blur satu warna dari seluruh frame. Implementasi bersama ada di
`player-events.js` (`meelGlowCreate`) dengan buffer ring di `state.js`
(`GLOW_RING_SAMPLES = 192`) dan gaya kanvas di `assets/css/video/glow.css`.

- **Sampling pita tepi:** kanvas sampel 192 px; 192 titik mengelilingi perimeter
  video mengikuti sudut membulat (`meelGlowPerimeterPoint`), lalu warna diambil
  dari pita 4% sisi terpendek saja (dekat tepi, berbobot saturasi); piksel lebih
  ke dalam tidak menyumbang glow. Warna dasar memakai ring halus 5-tap, detail
  memakai ring mentah.
- **Ekstensi inline:** `meelGlowInlineBox()` mengatur kotak kanvas mengikuti DOM
  dengan margin simetris: 16% tinggi di atas dan bawah, serta 8% lebar di kiri
  dan kanan. Glow boleh meluas ke area title dan recommendation; elemen konten
  tetap berada di atas glow melalui layering. Fallback CSS memakai 116% × 132%
  (`top:-16%; left:-8%`) desktop dan 114% × 128% (`top:-14%; left:-7%`) mobile;
  hanya area luar video yang digambar sehingga pusat kanvas transparan dan
  wrapper video tetap di atasnya. `#video-glow-container` memakai
  `isolation: isolate`; `#watch-details-wrapper` di `z-index: 3` agar detail
  tidak tertimpa glow, dan `clip-path: inset(0)` menahan blur di kotak kanvas.
- **Optimasi:** geometri inline disimpan sampai `ResizeObserver` atau resize
  window menandai layout berubah; titik perimeter dan posisi tap pita hanya
  dihitung saat ukuran berubah. Renderer membuat rencana piksel aktif sekali
  per geometri; perubahan ukuran/layout membuang rencana dan backing image data
  lama sebelum membuat yang baru, sehingga piksel lama tidak tertinggal. Frame
  stabil berikutnya tidak mengulang `sqrt`, noise, `atan2`, atau mengosongkan
  seluruh `ImageData`. Fullscreen dengan rasio yang sama seperti viewport
  melewati render glow karena tidak memiliki letterbox terlihat.
- **Detail dan fade:** kanvas hasil berukuran sisi panjang 192 px; dua lapis
  warna (dasar halus + detail) dibengkokkan noise deterministik di sekitar
  perimeter. Detail memudar hingga 60% jarak ekstensi, lalu alpha memudar ke nol
  di tepi luar. CSS memakai `blur(8px)` desktop / `blur(6px)` mobile dengan
  opacity `0.68` / `0.62`.
- **Fullscreen:** mode `contain` menghitung persegi konten video
  (`object-fit: contain`) di dalam `.plyr__video-wrapper`; glow hanya mengisi
  sisa letterbox di luar konten dan terpotong wrapper. Alpha memakai lantai
  `0.26` di tepi layar (tidak memudar ke nol) sehingga seluruh letterbox tetap
  berwarna sesuai tepi gambar kecuali bila piksel tepi gambar itu sendiri hitam;
  kanvas memakai overscan 1,04 agar blur tidak menggerus lantai alpha di tepi.
- **Navbar & lifecycle:** `--navbar-glow-color` dihitung dari rata-rata
  berbobot saturasi/kecerahan ring atas (tepi atas + sudut atas), diperbarui
  hanya saat berubah. Sampling berhenti saat tab hidden, pause/ended,
  mini-player, light theme, atau kanvas tidak terlihat (`offsetParent === null`);
  toggle pengaturan, localStorage `MEEL_KEYS.GLOW_ENABLED`, dan pintasan `B`
  tetap sama. Test regresi: `tests/unit/web-ui/GlowLoopTest.php` dan
  `tests/js/glow-render.harness.js`.

### Video — Perilaku Resume Modal & Keyboard Guard

Player video menampilkan modal **"Lanjutkan Sesi?"** ketika video punya posisi
putar tersimpan (`video_pos_<id>` di `localStorage`) di atas 10 detik dan belum
dekat ke ujung durasi.

**Pemicu & jendela waktu.** `meelResumeModal()` dipanggil dari
`player.on("ready")`. Untuk HLS pemanggilan ini ** tertunda**: menunggu event
`FRAG_BUFFERED` (buffer ≥ 15 detik) atau **timeout 8 detik** (`player-events.js`).
Artinya user tetap bisa menekan layar penuh sebelum modal muncul — dan
`skipToNextVideo()` otomatis memanggil `player.fullscreen.toggle()` lagi setelah
transisi video seamless. Kombinasi ini yang membuat modal pernah tampil (atau
gagal tampil) dalam keadaan fullscreen.

#### Why modal tidak muncul di layar penuh

Plyr **tidak pernah memakai** `#main-video-wrapper` sebagai container-nya.
Constructor-nya selalu membuat `<div class="plyr">` baru dan menyisipkannya di
antara `#video-glow-container` dan `#main-video-wrapper`:

```html
#video-glow-container
└─ div.plyr.plyr--full-ui…          ← container Plyr + target fullscreen
   └─ #main-video-wrapper           ← z-index:2 (layout.css)
      ├─ .plyr__video-wrapper > video, .plyr__poster
      └─ #resume-modal              ← z-index:20
```

Modal yang ditulis di `watch.php` sebagai saudara `<video>` berakhir **satu
level di bawah** container Plyr. Pada mode normal `#main-video-wrapper` hanya
`position:relative; z-index:2` sehingga `z-index:20` masih menang atas
`.plyr__poster`(1), tombol play besar(2), dan `.plyr__controls`(3).

Pada fullscreen, `assets/css/video/fullscreen.css` menaikkan **tiga elemen
bersarang** sekaligus ke `position:fixed` + `z-index:999999`:
`#video-glow-container`, `.plyr`, dan `#main-video-wrapper`. Akibatnya
`.plyr__video-wrapper` menutupi modal — overlay tertimpa area video dan tidak
terlihat sama sekali. Terukur: `z-index:999999` masih tertimpa, `z-index:1000000`
sudah di atas. Perbaikannya `body.meel-fs-active #resume-modal { z-index: 1000001 }`
di `assets/css/video/resume-modal.css`.

> **Catatan:** `#meel-reconnect-overlay` (`recovery-manager.js`) memakai
> `z-index:60` dan juga di-append ke `#main-video-wrapper`, sehingga memiliki
> masalah yang sama di layar penuh. Belum diperbaiki.

#### Keyboard guard

Plyr mendaftarkan `keydown keyup` di `window` fase **bubble** dengan
`config.keyboard.global`, dan `keyboard.js`/`misc.js`/`mini-player.js`
mendaftarkan listener sendiri. Plyr hanya mengecualikan `Space` saat fokus berada
di `<button>`, sehingga `k`, `↑`/`↓`, `←`/`→`, `f`, `m`, `c`, `l`, dan angka `0–9`
tetap bereaksi walau fokus sudah di tombol modal.

`assets/js/shared/resume-modal.js` menutupnya dengan satu listener `window` fase
**capture** yang didaftarkan sekali saat file dimuat. Karena `resume-modal.js`
dimuat pada `video/watch.php` **sebelum** module loader `video/watch/main.js`,
pendaftarannya mendahului `mini-player.js` (yang juga capture di `window`).

| Kelas | Perlakuan |
|---|---|
| **Diizinkan** | `Tab` · `Shift+Tab` · `←` → Lanjut · `→` → Ulang (mengikuti posisi tombol) · `Home` `End` (pilihan pertama/terakhir) · `Enter` (native aktivasi `<button>`) · `Esc` (tetap keluar layar penuh) · semua kombinasi `Ctrl`/`Meta`/`Alt` |
| **Diblokir** | `Space` (dialihkan ke aktivasi pilihan terfokus) · `↑` `↓` · `k` `j` `l` `m` `f` `c` · `0`–`9` · `i` `n` `a` · dan key lain |
| **Pengaman tambahan** | `window.meelResumeModalActive` = `true` selama modal tampil; dipakai sebagai early-return di `video/watch/misc.js`, `video/watch/mini-player.js`, dan `music/watch/misc.js` |

Detail tambahan:

- Fokus awal otomatis ke `#btn-resume` (**Lanjut** — pilihan yang tidak menghapus
  progres). Setelah modal ditutup, fokus dikembalikan ke container player.
- `player-events.js` mengirim `onShow: () => player.pause()` agar video tidak
  tetap berjalan di belakang modal.
- `#resume-modal` memakai `role="dialog"` + `aria-modal="true"` +
  `aria-labelledby` / `aria-describedby`, dengan cincin fokus `:focus` yang
  terlihat di `assets/css/{video,music}/resume-modal.css`.
- **Bug yang ikut diperbaiki:** `countdownTimer` tidak pernah di-`clearInterval()`
  saat modal disembunyikan, sehingga label hitung mundur masih berubah selama 15
  detik di DOM. Sekarang semua timer dibersihkan lewat satu fungsi `close()`.
- Auto-restart 15 detik kini juga melewati `close()` sehingga flag dan hook ikut
  dibersihkan.
- `window.__meelResumeDismiss()` menutup instance sebelumnya — dipakai saat pindah
  track di halaman musik agar tidak ada dua timer aktif.

### Musik — Perilaku Resume Modal

Player musik menampilkan modal **"Lanjut Musik?"** ketika sebuah lagu punya
posisi putar tersimpan (`music_pos_<id>` di `localStorage`) dan user **tidak**
datang dari sesi mini-player yang aktif.

| Konteks | Perilaku |
|---|---|
| **Sesi mini-player** — user men-tap kartu / item playlist atau expand mini-player di `index.php`, dan masih mendengarkan | 🎧 **Auto-continue** — tanpa modal; semua lagu berikutnya di sesi itu langsung diputar otomatis |
| **Kunjungan dingin** — buka `watch.php` langsung, reload halaman, atau setelah pause/close eksplisit mini-player | ❓ **Modal muncul** — "Lanjut Musik?" menanyakan apakah lanjut dari posisi tersimpan |

**Mekanisme:**

- **Flag one-shot `skip_resume_once`** (`sessionStorage`) — dipasang sisi index
  saat tap kartu/playlist dan di `expandPlayerFromMiniPlayer()`. Dibaca dan
  dibuang di **setiap** pemanggilan `meelInitWatchPlayer()` (termasuk transisi
  gapless), jadi tidak pernah nyangkut di storage.
- **Marker sesi `window.__meelResumeSessionActive`** (in-memory, dideklarasikan
  di `assets/js/music/watch/state.js`) — diaktifkan saat flag one-shot
  dikonsumsi. Bertahan selama dokumen SPA, jadi **semua** perpindahan lagu
  berikutnya di watch (auto-next, ganti lagu) melewati modal.
- **Akhir sesi eksplisit** — `miniPlayPauseIndex()` (pause) dan
  `closeMiniPlayerIndex()` di `index.php` membersihkan flag one-shot dan marker
  sesi (`assets/js/music/shared/mini-player.js`). Setelah itu, membuka lagu
  dari link menampilkan modal lagi.
- **Kunjungan dingin** — full page load membuat dokumen baru di mana marker
  in-memory hilang, jadi modal bisa muncul (`skipOnce` di `player-core.js`
  mengecek `skipResumeModalOnce || window.__meelResumeSessionActive`).
- **Guard stuck-paused** — jika modal ditekan tapi lagu punya posisi tersimpan,
  `onFreshTrackReady()` auto putar dari awal, bukan membiarkan lagu diam.

> **Keputusan desain (2026-08):** sesi mendengarkan aktif auto-continue tanpa
> interupsi; hanya kunjungan dingin yang menanyakan resume.

### Video — AI Upscale & Play Recovery

Catatan perilaku player video yang tidak terbaca sekilas dari kode; rujukan
utamanya `assets/js/video/watch/upscaler.js` dan `recovery.js`.

#### Ketersediaan opsi (gating WebGPU)

Baris **AI Upscale** di menu Pengaturan selalu ada, termasuk saat browser tidak
mendukung WebGPU — tidak ada toast otomatis saat halaman dibuka:

- Tak didukung → baris diberi `aria-disabled="true"` + class
  `meel-upscale-unavail` (redup tapi **tetap bisa diklik**), nilai kolom jadi
  `Tidak tersedia`, dan panel normal (toggle/Model/Mode/Skala) tidak terjangkau.
- Klik baris → sub-panel read-only `upscale-why` berisi judul, alasan spesifik
  per penyebab, daftar persyaratan, dan tombol **"Cek ulang dukungan"** yang
  menjalankan `checkSupport(true)`; bila kini didukung → toast + panel beralih
  ke toggle normal.
- Saat pemeriksaan berjalan (`supportChecking`) baris menampilkan spinner dan
  **belum** disabled — anti-kedip, menu tidak berubah sendiri di tengah cek.
- Setelah cek selesai, `updateUI()` menyinkronkan baris (nilai + aria-disabled)
  lewat `setHomeRowValue()` → `applyHomeRowState()`.

Alasan bersumber tunggal: `unsupportedReason()` (juga diekspos sebagai
`MEEL_UPSCALER.unsupportedReason()`), dipakai `supportLabel()` dan
`diagnose()` lewat konstanta `WHY` — urutan pemeriksaan sama dengan `diagnose()`:

| Kode | Kondisi | Alasan |
| ---- | ------- | ------ |
| `insecure` | `!window.isSecureContext` | halaman non-HTTPS/non-localhost |
| `nogpu` | `!navigator.gpu` | browser tanpa WebGPU |
| `no-adapter` | `requestAdapter()` → `null` | GPU/driver diblokir, GPU blank, atau flag WebGPU mati |

#### Status on/off per video (sessionStorage)

Status AI Upscale disimpan di **sessionStorage** (`MEEL_KEYS.UPSCALE_ENABLED`:
`"true|<videoId>"` saat ON, `"false"` saat OFF) — bukan localStorage — sehingga
default-nya **OFF** dan hanya bertahan selama video yang sama:

| Peristiwa | Status |
| --------- | ------ |
| Tab baru / belum pernah dinyalakan | **OFF** (default) |
| Refresh halaman (video yang sama) | **ON tetap** |
| Video loop / ulang sendiri tanpa pindah halaman | **ON tetap** |
| Klik video lain (rekomendasi, tombol next, kartu mini-player) | **OFF** |
| Auto-next saat video habis | **OFF** |
| Buka URL video lain di tab yang sama (navigasi penuh) | **OFF** |

Dua lapis penjagaannya:

- `readEnabled()` hanya menganggap `"true|<videoId>"` bila id video saat ini
  cocok. `validateState()` menjalankannya lagi pada setiap `attach()` —
  termasuk saat instance Plyr tidak berubah — sehingga navigasi penuh ke video
  lain mematikan upscale sekaligus membuang nilai basi dari video sebelumnya.
- Jalur transisi in-place (tanpa reload halaman) memanggil
  `MEEL_UPSCALER.resetForNewVideo()`: `skipToNextVideo()` di `player-events.js`
  (klik manual **dan** auto-next sama-sama lewat sana) serta listener kartu
  mini-player di `mini-player.js`. Reset berjalan tanpa toast agar transisi
  tidak dibanjiri notifikasi; mati total disatukan di `turnOff()`.

`modelId`/`modeId`/`scaleId` tetap di localStorage sebagai preferensi lintas
sesi — hanya status on/off yang bersifat per video. Nilai `localStorage` lama
untuk key yang sama dihapus sekali saat skrip dimuat.

#### Skala: ukuran tekstur keluaran

Panel **Skala** hanya memilih ukuran *tekstur* hasil upscale — bukan ukuran
tampilan video (video selalu melar ke kotaknya sendiri lewat blit linear, jadi
membesarkan Skala tidak membuat video tampak lebih besar):

| Pilihan | Ukuran tekstur |
| ------- | -------------- |
| `auto` — *Auto (ikuti layar)* | pas dengan kotak tampilan × `devicePixelRatio` (maks 2×), **tidak pernah mengecil** dari resolusi native video |
| `1.5` | 1,5× piksel video (1920×1080 → 2880×1620) |
| `2` | 2× piksel video (1920×1080 → 3840×2160) |

- Cap `MAX_W × MAX_H` (3840×2160) tetap otoritas terakhir untuk semua pilihan
  — termasuk `auto`.
- `auto` dulu boleh menghasilkan tekstur **lebih kecil** dari native (kotak
  tampilan ~1217×685 pada layar 1080p): Skala terlihat "tak berpengaruh"
  karena tekstur dikecilkan lalu direntangkan ke kotak yang sama — kerja GPU
  tambahan tanpa hasil terlihat. Kini `s = max(s, 1)` (lihat
  `computeTarget()`), jadi hasil minimal setara native; saat target memang
  native, jalur resample dilewati (lihat MEeLScale).
- Baris info di bawah menu Skala (`<p class="meel-upscale-scale-info">`,
  `aria-live="polite"`) menampilkan `Video WxH → keluaran WxH (n×)` plus
  petunjuk bahwa Skala mengatur tekstur, bukan tampilan. Elemen itu disisipkan
  **sesudah** `<div role="menu">` (lihat `buildScaleList()`) supaya kontrak
  ARIA menu tetap utuh; teksnya dihitung dari `computeTarget()` yang sama
  dengan rebuild sehingga langsung benar walau rantai GPU belum selesai.
  Gaya di `assets/css/video/upscaler.css`.

#### Kontrak API model upscale

Model pluggable lewat `MEEL_UPSCALER.registerModel()`:

```javascript
MEEL_UPSCALER.registerModel({
  id, label, short,
  modes: [{ id, label, short }, ...],
  load: function () { return Promise; },      // lazy-load berat (bundle / bobot)
  buildChain: function ({ device, modeId, inputTexture, native, target }) {
    return [node, ...];
    // node = {
    //   pass(encoder): void,            // encode pass untuk frame ini
    //   getOutputTexture(): GPUTexture, // tekstur output node terakhir
    //   pipelines?: [GPUPipelineBase],  // didaftarkan untuk pembersihan
    //   destroy?(): void,               // opsional: bebaskan resource milik node;
    //                                   // bila ada, menggantikan getOutputTexture
    // };
  },
});
```

- `inputTexture` bertipe `rgba16float` seukuran `native`; ukuran akhir boleh
  berbeda dari `target` — blit linear meregangkannya ke ukuran canvas.
- File model ada di `assets/models/<id>/model.js` dan diinjeksi saat pertama
  dipilih. `registerModel()` di dalam file itu **menimpa** deskriptor statis
  yang didaftarkan shell, jadi `doRebuild()` selalu mengambil entri terbaru
  sebelum memanggil `buildChain()`.
- Model bawaan: `anime4k` (bundle vendor), `meelscale` (resampler lokal) dan
  `meelsharp` — **MEeLSharp** (Lanczos-3 + CAS, tanpa bobot). `meelvision` —
  **MEeLVision** (bobot di `assets/models/meelvision/weights.js`) masih ada
  filenya, tetapi sudah tidak didaftarkan di menu AI Upscaler.

#### Catatan model: MEeLVision (arsitektur FSRCNN) & MEeLScale

Keduanya model lokal di `assets/models/<id>/` — tanpa unduhan internet.
MEeLVision sudah tidak tampil di menu (deskriptornya dihapus dari `upscaler.js`);
catatan di bawah tetap berlaku untuk filenya.

**MEeLVision ×2** (`meelvision/model.js` + `meelvision/weights.js`)

- Nama produk **MEeLVision** (id `meelvision`, folder `assets/models/meelvision/`);
  istilah arsitektur tetap FSRCNN. Bobot = base64 `Float32Array(13163)` di
  `window.MEEL_VISION_WEIGHTS_B64`, dilatih lokal dengan trainer vanilla JS
  yang tidak ikut repo (regenerasi: `node scripts/train-meelvision.js` pada
  checkout lokal).
- Arsitektur: input LR (dikurangi 0.5) → conv1 5×5 pad2 3→24 + PReLU →
  shrink 1×1 24→16 + PReLU → 3× map 3×3 pad1 16→16 + PReLU → deconv 9×9
  stride2 fase (16→3) + bias 0.5 → clamp 0..1.
- Offset dalam blob (konstanta `OFF` di `model.js` wajib identik):
  `c1w 0, c1b 1800, c1p 1824, sw 1848, sb 2232, sp 2248, m1w 2264, m1b 4568,
  m1p 4584, m2w 4600, m2b 6904, m2p 6920, m3w 6936, m3b 9240, m3p 9256,
  dw 9272, db 13160`.
- Eksekusi bertile (T=512 px LR, halo 5/sisi) agar jejak memori antara tetap
  kecil berapa pun resolusi video; 16 kanal antara = 4 tekstur rgba16float
  per lapisan. Tiap tile = 5 render pass (P1 conv1+shrink terfusion, P2–P4 map,
  P5 deconv ke tekstur keluaran 2× dengan scissor) dan urutannya **tile-major**:
  rantai P1→P5 satu tile selesai dulu karena tekstur antara dipakai bersama.
- Semantik tepi identik dengan trainer CPU: baca di luar batas frame di-skip
  (zero-pad).
- Evaluasi (n=150, patch 64×64 HR, 1500 step): PSNR **32.409 dB** (bicubic
  32.390 dB, bilinear 31.308 dB).

**MEeLScale** (`meelscale/model.js`)

- Resampler separable tanpa bobot. `buildChain()` memilih jalur termurah dari
  selisih `target` vs `native`:

  | Selisih | Rantai pass |
  | ------- | ----------- |
  | `target == native` | **CAS saja** (resample dilewati — satu pass) |
  | hanya lebar beda | horizontal → CAS |
  | hanya tinggi beda | vertikal → CAS |
  | kedua sumbu beda | horizontal → vertikal → CAS (teksel antara `rgba16float`) |

  Tiap node memakai `destroy()` untuk membebaskan tekstur miliknya.
- Konvensi koordinat `src = pos * scale - 0.5` dengan `pos` = pusat piksel
  hasil (`@builtin(position)` sudah +0.5), sehingga pada `scale 1` hasil
  identik dengan sumber. Rumus lama `(pos + 0.5) * scale - 0.5` menambahkan
  geseran **setengah piksel** yang tampak sebagai blur pada resolusi native;
  konvensi yang sama ikut diperbaiki di `meelsharp/model.js`.
- Mode = nama algoritma (`bilinear`, `mitchell` B=1/3 C=1/3, `catrom` B=0
  C=1/2, `lanczos2`, `lanczos3`). Saat mengecilkan resolusi tap diperluas:
  `rx/ry = clamp(scale, 1, 8)`, jendela tap dibatasi 63 tap/sumbu, tepi
  clamp-to-edge lalu hasil dibagi total bobot (bila `wsum ≤ 0` jatuh ke sampel
  terdekat, bukan piksel hitam).
- Pass terakhir **CAS** (FidelityFX milik AMD, lisensi MIT — atensi dipertahankan
  di header file) selalu aktif dengan `SHARPNESS 0.45`, termasuk pada jalur 1:1,
  sehingga target native tetap mendapat penajeman adaptif.

#### Pipeline render & backpressure

- Hanya ada satu submit GPU *in-flight*: `renderFrame()` menahan submit
  selama `onSubmittedWorkDone()` sebelumnya belum selesai (`loopBp.busy`);
  frame yang dilewati ditandai `pendingRender` dan di-*catch-up* begitu GPU
  selesai. Tanpa aturan ini antrian menumpuk → GPU idle mendadak → video berhenti.
- Timeout antrian 3 detik sebanyak 3 kali berturut-turut → upscale dimatikan +
  toast. Bila `queue.onSubmittedWorkDone` tidak tersedia, jalur berjalan tanpa
  backpressure (bukan error).
- Metrik (jendela 120 sampel) dibaca lewat `MEEL_UPSCALER.diagnose().perf`
  atau `stats().perf` → `{msAvg, msP95, videoFps, renderFps, budgetMs,
  fitsBudget, samples, skipped, timeouts}`; `fitsBudget === null` berarti
  belum ada sampel.
- `stats()` juga memantau state loop (`loopPending`, `loopRvfc`, `loopRaf`,
  `pendingRender`, `gpuBusy`) dan `rebuildReason`
  (`enable|model|mode|scale|resolution|resize|attach`) untuk membedakan
  rebuild normal dari loop yang macet.

#### Anti-hitam, debounce resolusi, watchdog rVFC

- **Transisi anti-hitam:** class `meel-upscale-active` (menyembunyikan video
  asli) hanya dipasang `renderFrame()` setelah frame baru sukses, dan dilepas
  saat rebuild mulai serta selama debounce resolusi. Jangan memasang class ini
  di tempat lain.
- **Debounce resolusi 600 ms:** ganti kualitas HLS bisa membuat `videoWidth`
  berubah beberapa kali sebelum stabil; selama menunggu copy lintas ukuran
  dilewati (`skipped`) dan video asli tampil. Metadata yang belum siap menunda
  timer, bukan menyerah. Ukuran yang kembali sama cukup melanjutkan loop.
- **Watchdog rVFC tiap 500 ms:** Chrome membuang `requestVideoFrameCallback`
  saat transisi hidden↔visible atau saat `load()`; bila pemicu pertama jatuh,
  `loop.pending` mentok `true` dan canvas beku walau video terus bermain.
  Watchdog mendaftarkan ulang callback bila tab aktif, video bermain, tapi tak
  ada tick >700 ms. `loadstart` me-reset `loop.pending`, `loadeddata` men-kick
  loop kembali.

#### Recovery saat tab di-background

- `triggerPlayerRecovery()` menunda pemulihan sampai `visibilitychange` →
  aktif (aturan cooldown tetap berlaku untuk pemulihan tertunda), autoplay
  retry (`pendingPlayRetry`) menunggu tab aktif, dan `RecoveryManager`
  me-reset baseline `lastTime`/`lastTs` saat hidden — durasi ter-hidden tidak
  dihitung sebagai "stuck".
- Tanpa gate itu `play()` ditolak senyap oleh browser dan video freeze ketika
  user kembali ke tab.

#### Catatan CSP `blankVideo`

- Plyr memanggil `cancelRequests()` dengan `blankVideo` bawaan
  `https://cdn.plyr.io/static/blank.mp4`; URL eksternal itu melanggar
  `media-src 'self' data: blob:` dan memicu `MEDIA_ELEMENT_ERROR` berantai
  setelah `player.destroy()`.
- `assets/js/shared/plyr-config.js` menyetel `blankVideo` ke data URI lokal
  (berlaku untuk video, musik, dan audio). **Jangan kembalikan URL CDN** dan
  jangan melonggarkan CSP.

### Proses yang Perlu Dipahami

1. **Upload Pipeline** — Uploader → FFmpeg → HDD → DB
2. **Download Pipeline** — URL → yt-dlp → FFmpeg → HDD → DB
3. **Auth Flow** — Login → Session → RBAC → Activity Log
4. **HTMX Flow** — Event → Request → Server → Response → DOM swap
5. **MFA Flow** — Login password valid → Cek mfa_enabled → Redirect auth/mfa-verify → Verify TOTP → Set session penuh
6. **Sesi Music Player & Resume** — Tap kartu/playlist → mini-player (set `skip_resume_once`) → expand → watch (konsumsi flag, aktifkan marker sesi) → auto-continue; kunjungan dingin menampilkan resume-modal
7. **Video Upscale & Recovery** — toggle → lazy-load model → rebuild pipeline → satu submit in-flight (tunggu GPU, frame dilewati di-catch-up); ganti kualitas di-debounce 600 ms tanpa frame hitam; recovery & autoplay ditunda sampai tab aktif
8. **Video Repair Pipeline** — permintaan uploader → job `pending` → worker CLI → encode + validasi (backup/rollback) → `encoded_pending_verification` → verifikasi & publikasi admin

---

<div align="center">
  <sub><a href="index.md">← Kembali ke Index Dokumentasi</a></sub>
</div>
