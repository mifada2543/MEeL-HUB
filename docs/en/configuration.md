# ⚙️ MEeL Configuration

Reference guide for all configuration files and parameters in MEeL-HUB.

---

## Table of Contents

- [Main Configuration Files](#main-configuration-files)
- [Database (`auth/settings.php`)](#database-authsettingsphp)
- [Semantic Media Search](#semantic-media-search)
  - [Search by video thumbnail](#search-by-video-thumbnail)
- [Session & Security](#session--security)
- [Media Storage Paths (CENTRALIZED)](#media-storage-paths-centralized)
- [Transcoder Configuration](#transcoder-configuration)
- [Uploader Configuration](#uploader-configuration)
- [System Configuration](#system-configuration)
- [Cookies & yt-dlp Authentication](#cookies--yt-dlp-authentication)
- [Define & Feature-Flag Reference](#define--feature-flag-reference)
- [Environment Variables](#environment-variables)
- [Rate Limiting](#rate-limiting)

---

## Main Configuration Files

| File | Purpose | Key Variables |
|---|---|---|
| `auth/config.php` | Entry point: bootstrap, session, CSRF, headers | (init logic only) |
| `auth/settings.php` | **Pure data**: DB credentials + **centralized paths** | `$server`, `$username`, `$password`, `$db`, `MEEL_HDD_*` |
| `auth/config.example.php` | Entry point template (copy to config.php) | Same as config.php |
| `auth/settings.example.php` | Config data template (copy to settings.php) | Same as settings.php |
| `database/schema.sql` | Standalone database schema | — |
| `modules/core/TranscoderBase.php` | FFmpeg, yt-dlp, CPU threads | `FFMPEG_THREADS`, `DOWNLOAD_TIMEOUT`, `TRANSCODE_AUDIO_TIMEOUT` |
| `modules/core/Uploader.php` | Upload paths, FFmpeg | `$ffmpeg_bin`, `$ffprobe_bin` |
| `modules/core/helpers.php` | **Shim** — requires `helpers/main.php` + `modules/auth/loader.php` (backward-compat) | — |
| `modules/core/helpers/*.php` | Per-domain utilities (main, storage, upload, audio, url) | `dir_size()`, `check_disk_space()`, `get_audio_mime_type()`, `resolve_binary()`, `log_drive_operation()`, `meel_serve_media_file()`, `meel_handle_upload()` |
| `modules/auth/helpers/user.php` | User & role helpers | `get_user_role()`, `get_user_usage()`, `invalidate_user_role_cache()` |
| `modules/core/System.php` | Queue management | Rate limit constants |
| `modules/core/GarbageCollector.php` | Auto-cleanup temp files + guests + chess rooms + rate limits | `STALE_SECONDS`, `GUEST_STALE_HOURS`, `ROOM_LOBBY_STALE_HOURS`, `ROOM_GAME_STALE_HOURS`, `CHESS_CLEANUP_INTERVAL` |
| `modules/auth/RateLimiter.php` | File-based API rate limiter | Per-endpoint limits (30 likes/min, 10 comments/min, etc.) |
| `modules/core/japanese.php` | Japanese text processing (MeCab + transliterator) | `getRomajiName()`, `analyzeJapaneseText()` |
| `modules/core/activity_logger.php` | Activity logging, IP banning, session kick | `get_real_ip()`, `log_activity()`, `validate_and_format_ip()` |
| `modules/core/helpers/upload.php` | Upload/file helpers (sanitization, unique-name reservation, codec validation, ffmpeg, centralized upload handler) | `meel_sanitize_upload_filename()`, `meel_reserve_unique_filename()`, `meel_validate_video_codec()`, `meel_validate_audio_codec()`, `meel_handle_upload()` |
| `modules/core/helpers/storage.php` | Media/Drive storage helpers + media serving | `meel_media_base_path()`, `meel_drive_base_path()`, `meel_storage_ready()`, `meel_storage_guard()`, `meel_serve_media_file()`, `meel_write_cache_file()` |
| `modules/core/helpers/storage_media_urls.php` | Cache-busting URLs for thumbnails/profile images | `video_thumbnail_url()`, `music_thumbnail_url()`, `book_thumbnail_url()`, `meel_profile_image_url()` |
| `modules/core/bootstrap.php` | Bootstrap (env detection, error reporting, timezone) | `MEEL_ENV`, error log config |
| `modules/core/base_url.php` | Centralized base URL computation (`meel_base_url_path()`) | `MEEL_BASE_URL` (via `bootstrap.php`/`config.php`) |
| `modules/transcoder/FfmpegUtils.php` | **Trait** for FFmpeg utilities | `resolveBinary()`, `probeDuration()`, `generateSpriteAndVTT()` |
| `modules/autoload.php` | Class-map autoloader | List of scanned directories |
| `modules/core/SwPrecache.php` | PWA precache generator (service worker) | `baseAssets()`, `moduleAssets()`, `all()`, `version()` |
| `sw.js.php` | Dynamic service worker generator (served as `/sw.js`) | `SW_VERSION`, `PRECACHE_URLS` (auto) |
| `database/migrate.php` | Database migration (sync to latest schema) | FULLTEXT index, FK, UNIQUE KEY, MFA, MEeLCoin, comments indexes, interactions, user_notifications |

---

## Database (`auth/settings.php`)

### Database Connection

DB credentials live in **`auth/settings.php`** (pure data). `auth/config.php` requires it and creates the connection:

```php
// File: auth/settings.php — can be copied from settings.example.php

$server   = "localhost";   // Database host
$username = "root";        // Database username
$password = "";            // Database password
$db       = "MEeL";        // Database name

// auth/config.php — entry point creates the connection:
$conn = new mysqli($server, $username, $password, $db);
$conn->set_charset('utf8mb4'); // charset forced to utf8mb4
```

### Error Handling


```php
// In auth/config.php
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error["type"], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        meel_log_critical("Fatal error: " . $error["message"] . " in " . $error["file"] . ":" . $error["line"]);
    }
});
```

If database credentials are empty, the system displays an educational error message.

---

## Semantic Media Search

This optional feature shows **related media** (both video and music) when keyword search on a collection page finds nothing. The model processes each item's title and description together with the search query. Keyword search still works while the model is offline.

The index lives in a **single table**, `media_embeddings`, for both videos and music. A row fills in `video_id` **or** `music_id`, never both: both columns are nullable with `ON DELETE CASCADE` foreign keys, a `CHECK` constraint enforces exactly one of them, and each column has its own `UNIQUE` key. The legacy `video_embeddings` table is no longer used — migration v11 drops it and the index is rebuilt from scratch.

The HUB homepage forwards searches to `/search` (a GET form with `q`, plus `semantic=1` when the model is available). `/search` merges video and music results into **one relevance order**: keyword matches come first, and semantic results are used as a fallback when keyword search returns nothing for both kinds and the index is ready. `q` is the keyword (minimum 2 characters), `offset` pages through the results, and `partial=1` returns only the card fragment without the page layout. Unlike the related-media panels on collection/watch pages, `/search` has **no 5-result cap** — it renders 30 cards per page from the full matching set. Those panels are no longer capped at five either. Every built-in semantic fallback (`/search`, `api/unified-search`, and the video/music collection and watch searches) now renders the full relevance ranking with no minimum-score cutoff, so a query with no keyword match still shows the closest items first instead of an empty page. The embedding model is called only when keyword results are empty for both kinds; the `semantic_unified` rate-limit bucket allows 12 requests per 60 seconds. The `api/unified-search` endpoint remains available as a separate API.

One `llama-server` instance serves **both text and thumbnail embeddings** from the same model on port 8081. There is no second server. The easiest way to start it is:

```bash
./scripts/searchai.sh --gpu           # Vulkan / iGPU (recommended)
./scripts/searchai.sh --cpu           # CPU fallback
./scripts/searchai.sh --gpu --log     # write logs/<time>-searchai.log
./scripts/searchai.sh --stop          # stop the running server
```

Without an explicit mode, the script reads the `MEEL_AI_MODE`/`AI_MODE` environment variables, then falls back to `MEEL_AI_MODE` and `MEEL_AI_DEVICE` from `auth/settings.php` (written by the installer). Without `--log`, the script runs the server in the foreground so its output stays in the terminal (press Ctrl+C or use `--stop` to stop it). With `--log`, it runs in the background and writes `logs/<time>-searchai.log`. If another mode is already running, the script asks for confirmation, for example `GPU sudah berjalan, ingin matikan dan beralih ke CPU? [y/N]`; answer `y` to switch or `n` to cancel. `--stop` must be used without `--cpu`/`--gpu`. The manual command below is equivalent.

> 🧠 `llama-server` is an **optional add-on**, not bundled in the ZIP. Install it with `./install.sh --with-ai=auto|cpu|vulkan`; the installer reads `tools/llama/manifest.json` (llama.cpp `b12774`, SHA256 pinned), validates the device, and keeps only the runtime files. `auto` selects Vulkan only when a device passes validation; `cpu` does not download Vulkan components. To use a different binary, set `MEEL_LLAMA_BIN=/path/to/llama-server`. `MEEL_AI_MODE` stores the validated backend (`cpu`/`vulkan`/`none`) and `MEEL_AI_DEVICE` stores the selected Vulkan device such as `Vulkan0`. `searchai.sh` does not pin a vendor ICD; the Vulkan loader uses installed drivers and the stored device is revalidated at startup. Set `MEEL_AI_DEVICE=VulkanN` to choose a device explicitly, or use `--cpu`/`--gpu` for one-off mode overrides.

1. Download the text GGUF `embeddinggemma-2-Q8_0.gguf` and the MMProj `mmproj-embeddinggemma-2-Q8_0.gguf` from [ggml-org/embeddinggemma-2-GGUF](https://huggingface.co/ggml-org/embeddinggemma-2-GGUF), then run a single instance:

   ```bash
   ./tools/llama-vulkan/llama-b12774/llama-server \
     -m assets/models/search/embeddinggemma-2-Q8_0.gguf \
     --mmproj assets/models/search/mmproj-embeddinggemma-2-Q8_0.gguf \
     --embeddings --pooling mean \
     --host 127.0.0.1 --port 8081 --alias embeddinggemma-2 --parallel 1 \
     --ctx-size 4096 --batch-size 4096 --ubatch-size 4096 \
     -ngl 99 --mmproj-offload --device Vulkan0
   ```

   Replace or remove `--device Vulkan0` according to `llama-server --list-devices`. No Intel ICD pin is needed; the loader selects installed drivers. `-ngl 99` offloads the text model layers to Vulkan and `--mmproj-offload` does the same for the vision projector, so CPU usage stays low. The Vulkan build lives in `tools/llama-vulkan/llama-b12774/`. If Vulkan is unavailable, use the CPU build at `tools/llama/llama-b12774/llama-server` with the same arguments but without `-ngl`/`--mmproj-offload`.

   **`--alias` must match the `MEEL_EMBEDDING_MODEL` and `MEEL_THUMBNAIL_EMBEDDING_MODEL` defines exactly.** Both URLs use the same endpoint: `http://127.0.0.1:8081/v1/embeddings`.

2. Add these settings to `auth/settings.php` (no API key for a local server):

   ```php
   define('MEEL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
   define('MEEL_EMBEDDING_MODEL', 'embeddinggemma-2');
   define('MEEL_EMBEDDING_MIN_SCORE', 0.67);

   define('MEEL_THUMBNAIL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
   define('MEEL_THUMBNAIL_EMBEDDING_MODEL', 'embeddinggemma-2');
   define('MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE', 0.70);
   ```

   `auth/settings.example.php` is only a template: all defines above are commented out and the file is not used at runtime. `auth/settings.php` is the local, git-ignored file where you put the real values. **Never commit or share `settings.php`** because it may contain credentials.

   For a server on another host, use a private network; if the endpoint uses `--api-key`, add `MEEL_EMBEDDING_API_KEY` / `MEEL_THUMBNAIL_EMBEDDING_API_KEY` and use HTTPS. The optional `MEEL_EMBEDDING_MIN_SCORE` and `MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE` constants (still `0.67` / `0.70` when a caller passes them explicitly) do not filter the built-in search fallbacks; those always use `0.0` so a low-scoring query never returns an empty page. Set `MEEL_EMBEDDING_OUTPUT_DIMENSIONS` (or `MEEL_THUMBNAIL_EMBEDDING_OUTPUT_DIMENSIONS`) **only when** the endpoint returns a vector size other than the default.

   The `MEEL_EMBEDDING_CONCURRENCY` environment variable sets the number of workers used while indexing (default `4`, maximum `16`; higher values are clamped to `16`). Set it from the shell before running the script, or with `putenv('MEEL_EMBEDDING_CONCURRENCY=8');` in `auth/settings.php`.

   ```bash
   export MEEL_EMBEDDING_CONCURRENCY=8
   ```

   The rate-limit buckets `semantic_video`, `semantic_music`, and `semantic_unified` each allow 12 requests per 60 seconds.

3. Run the migration and build both indexes from the MEeL directory, using a PHP build with the `mysqli`, `mbstring`, and `curl` extensions:

   ```bash
   php database/migrate.php
   php scripts/index-media-embeddings.php --type=all
   php scripts/index-media-embeddings.php --type=thumbnail
   ```

   `--type=all` indexes videos and music together; use `--type=video` or `--type=music` for one kind only, and `--type=thumbnail` for video thumbnails. Schedule **both** indexing commands every 15 minutes via cron. Uploads from the normal upload form and from `upload_advanced.php` also index the new item immediately after its database row is committed (text, plus the thumbnail for videos). If the embedding server is unreachable or not configured, the upload still succeeds and the cron run backfills the vector later; indexing failures are logged, never shown as an upload error. The script only requests vectors for new items, items whose metadata changed, or a new model version. If you replace the GGUF or MMProj, change `--alias` on the server **and** the `MEEL_EMBEDDING_MODEL` / `MEEL_THUMBNAIL_EMBEDDING_MODEL` values, then re-index so all vectors come from the same model. The model and vectors stay on infrastructure you manage. Remove the `MEEL_EMBEDDING_URL` definition to disable the feature.

### Search by video thumbnail

Thumbnails are normalized to 384px JPEG and sent to the **same** endpoint (`http://127.0.0.1:8081/v1/embeddings`) using an `image_url` payload:

```json
{
  "model": "embeddinggemma-2",
  "input": [{ "content": [
    { "type": "image_url", "image_url": { "url": "data:image/jpeg;base64,..." } }
  ]}]
}
```

The `model` value in that request must match `MEEL_THUMBNAIL_EMBEDDING_MODEL` (the `llama-server` `--alias`) exactly.

The indexer requires the PHP **cURL** and **GD** extensions. GD reads JPEG, PNG, or WebP thumbnails and normalizes them to 384px JPEG; cURL sends images and queries to the endpoint. Run the migration and thumbnail indexing as in step 3 above (`php database/migrate.php` then `php scripts/index-media-embeddings.php --type=thumbnail`), repeating every 15 minutes via cron to pick up new, changed, or removed thumbnails.

If the indexer stops with
`Isi MEEL_THUMBNAIL_EMBEDDING_URL dan MEEL_THUMBNAIL_EMBEDDING_MODEL di auth/settings.php. Pastikan PHP cURL aktif.`,
one of the defines is missing/empty, the URL or model is invalid, or cURL is not enabled. The message
`PHP GD diperlukan untuk mengindeks thumbnail.` means the GD extension is not enabled. Both are local configuration problems, not data corruption.

Keyword search still comes first. Collection/watch video searches try up to five thumbnail matches only when no text vectors are available, and those thumbnails are ranked with no cutoff. On the HUB search page, when the best text score is below `MEEL_EMBEDDING_MIN_SCORE` (default `0.67`), up to five thumbnail matches can replace the text list. Those visual matches are labelled **Cocok dari thumbnail** (“Matched from thumbnail”); `MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE` (default `0.70`) tunes that HUB fallback after testing your own collection.

---

## Session & Security

Session configuration, CSRF protection, and security headers are documented in the **[Security Guide](security.md#session-management)**.

### Trusted Proxy (`MEEL_TRUST_PROXY_HEADERS`)

**File:** `auth/settings.example.php` (and `auth/settings.php`)

```php
// false = (default, safe) use only REMOTE_ADDR
// true  = trust proxy headers (only if behind a trusted proxy)
define('MEEL_TRUST_PROXY_HEADERS', false);
```

Header `HTTP_X_FORWARDED_FOR` / `HTTP_CF_CONNECTING_IP` should only be trusted if the request actually goes through a proxy/CDN you control (Cloudflare, Nginx reverse proxy). If set to `true` while the server is accessed directly, an attacker can spoof IPs to bypass IP bans or flood the activity log.

**`MEEL_TRUSTED_PROXIES` allowlist** (default `['127.0.0.1', '::1']`): proxy headers are only trusted when `REMOTE_ADDR` is in this list. IP resolution is centralized in `modules/core/proxy.php` — `CF-Connecting-IP` → `X-Forwarded-For` right-to-left (Cloudflare puts the real client IP at the far right; trusted entries are skipped) → fallback `REMOTE_ADDR`. Without the allowlist, anyone can send `X-Forwarded-For: 127.0.0.1` to bypass login rate limits, MFA lockout, and IP bans. `proxy.php` has no side effects — safe to require from bootstrap, logger, or tests.

### Connection Charset (`utf8mb4`)

```php
// auth/config.php & auth/config.example.php
$conn->set_charset('utf8mb4');
```

MySQL connection is forced to `utf8mb4` to match the schema — emoji, Japanese scripts, and multibyte text store/retrieve correctly.

CSRF protection and session timeout handling are documented in the **[Security Guide](security.md#csrf-protection)**.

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

> ⚠️ This function requires the PHP `intl` extension.

---

### Trusted Hosts (`MEEL_CANONICAL_HOST` + `MEEL_TRUSTED_HOSTS`)

**File:** `auth/settings.example.php` (and `auth/settings.php`)

```php
// Your production host, WITHOUT port and WITHOUT scheme.
// Empty = only loopback hosts are trusted.
define('MEEL_CANONICAL_HOST', 'meel.my.id');

// Extra hosts allowed as a "back" target (no scheme, no port).
// Kept apart from MEEL_CANONICAL_HOST so a single production host does not
// block access through a LAN IP or a domain alias.
define('MEEL_TRUSTED_HOSTS', 'localhost,127.0.0.1,::1');
```

Both constants feed `meel_trusted_hosts()` in `modules/core/helpers/url.php`,
which is what `meel_same_origin_referer()` consults to decide whether
`HTTP_REFERER` may be used as a "back" target.

**Trusted hosts:**

| Source | Example | Notes |
|---|---|---|
| `MEEL_CANONICAL_HOST` | `meel.my.id` | Production host |
| Loopback (built in) | `localhost`, `127.0.0.1`, `::1` | Always trusted |
| `MEEL_TRUSTED_HOSTS` | `192.168.1.5, meel.local` | Extra hosts, optional |

Loopback is trusted without any configuration: it only ever points at the
machine itself, so it can never be used to send a user to an attacker's site.
The practical upshot is that the back button keeps working on a local install
reached through `localhost` — impossible when only one canonical host exists.

Why not compare against `HTTP_HOST`: on an Apache default vhost, `HTTP_HOST` is
the header sent by the client. If the comparison used it, an attacker sending
`Host: evil.com` plus `Referer: https://evil.com/` would pass as "same origin" —
that is an open redirect. `HTTP_HOST` is therefore **never** used as an allowlist.

The helper rejects: a different host, any scheme other than http/https,
protocol-relative URLs (`//evil.com`), and the tricks `evil.meel.my.id` and
`meel.my.id.evil.com`. The port is ignored when comparing — the same host on a
different port is still the same site.

Every page using a back button now shares this helper: `introduction.php`,
`err/index.php`, `music/playlist_action.php`, `profile/notification.php`,
`profile/index.php`, `auth_back_url()` (used by `auth/login.php` and
`auth/register.php`), `safe_comment_back_url()` (in
`controllers/api/delete_comment.php`), and `meel_back_url()`. When there is no
valid referer, every back link falls back to its default — it fails closed
rather than opening a hole.

> **Warning:** never put a third party's host in `MEEL_TRUSTED_HOSTS`. A host
> listed there may become a redirect target, so any site on that domain could
> steer users there. Only add hosts you own.
and was itself the source of the open redirect.

### Download Limits (`MEEL_MAX_DOWNLOAD_*`)

**File:** `modules/core/helpers/upload.php`

```php
define('MEEL_MAX_DOWNLOAD_BYTES', 2 * 1024 * 1024 * 1024); // 2 GB
define('MEEL_MAX_DOWNLOAD_SECONDS', 7200);                 // 2 hours
```

Applied as `--max-filesize` and `--match-filter "duration < N"` on the yt-dlp
command, then re-checked from metadata before the download starts
(`DownloadService::assertWithinDownloadLimits`). Without this, a single URL with
a long 1080p stream writes into `/dev/shm` staging with no ceiling.

### Concurrent Queues (`MEEL_MAX_CONCURRENT_QUEUES`)

**File:** `modules/core/System.php`

How many transcode jobs may run at once (default 2), read via
`System::maxConcurrentQueues()`.

Slot claiming uses MySQL `GET_LOCK()` so the "server busy" check and the INSERT of
the `processing` row happen inside one Advisory Lock — not a free-running
`COUNT(*)` that concurrent requests can all pass. The ceiling is
`System::MAX_CONCURRENT_QUEUES`.

### Drive Rate Limit (`drive_files`)

The `drive_files` table stores one row per drive upload, and
`System::checkRateLimit('drive_files')` counts those rows to enforce 10 files per
hour per user.

If that table is empty — for example an older install that never recorded
anything — `num_rows` stays 0 and the limit never fires. `DriveStorage` now writes
the row on every successful upload (`recordUpload()`), so the counter has data.

### Pending Deletion Queue (`pending_delete.json`)

`temp/pending_delete.json` holds paths to delete after 30 minutes.
`cleanupPendingDeletions()` only deletes paths whose `realpath()` sits inside one
of the media roots (video/music/books) or the drive base. Paths outside are logged
to `php_error.log` and skipped.

This queue lives in the world-writable `temp/`, so without the containment check a
local user could schedule deletion of any file or directory as the web user.

### Admin Export Ceiling

`AdminActivityRepository::fetchAll()` and `AdminUploadQueueRepository::fetchAll()`
take a row limit (default 50,000). The 15-row preview uses `countFiltered()` plus
`fetchPage(15, 0)` instead of loading the whole filtered table first.

## Media Storage Paths (CENTRALIZED)

All media storage paths are **centralized** in `auth/settings.php` through `MEEL_HDD_*` constants. Change just **one line** to relocate storage.

### Main Path Configuration

```php
// File: auth/settings.php — ★ Just change MEEL_HDD_BASE, everything else follows
define('MEEL_HDD_BASE', '/media/[user]/MEeL/media');

// Derived paths (automatically follow MEEL_HDD_BASE)
define('MEEL_HDD_VIDEO_UPLOAD', MEEL_HDD_BASE . '/video/upload/');
define('MEEL_HDD_VIDEO_DIR',    MEEL_HDD_VIDEO_UPLOAD . 'video/');
define('MEEL_HDD_THUMB_DIR',    MEEL_HDD_VIDEO_UPLOAD . 'thumbnail/');
define('MEEL_HDD_MUSIC_UPLOAD', MEEL_HDD_BASE . '/music/upload/');
define('MEEL_HDD_BOOKS_UPLOAD', MEEL_HDD_BASE . '/books/upload/');
define('MEEL_HDD_DRIVE',        MEEL_HDD_BASE . '/drive/');
```

### How to Change

1. Determine your HDD mount path: `df -h` or `lsblk`
2. Edit `auth/settings.php`:
   ```php
   define('MEEL_HDD_BASE', '/media/[username]/MEeL/media');
   ```
3. Done! All modules (video, music, books, drive) automatically use the new path.

### X-Sendfile Configuration (Streaming Acceleration)

> Available in: `auth/settings.php`

```php
define('MEEL_USE_XSENDFILE', false);
```

X-Sendfile speeds up streaming of large files like FLAC (33MB+) by letting Apache serve files directly from disk (zero-copy), without PHP reading the file at all.

**Endpoints that support X-Sendfile** (all via the `meel_xsendfile_*` helpers in `modules/core/helpers/storage.php`):

| Endpoint | Module |
|---|---|
| `video/stream.php` (incl. rewrite `/video/upload/...`) | Video |
| `music/stream.php`, `music/file.php` (incl. rewrite `/music/upload/...`) | Music |
| `books/file.php` (incl. rewrite `/books/upload/...`) | Books |
| `drive/stream.php`, `drive/download.php` | Drive |
| `controllers/api/pdf.php` (PDF viewer) | Books |
| `controllers/api/download_transcode.php` | Music (transcode) |

**Safe behaviour (automatic fallback):** the app only sends the `X-Sendfile` header when **all four** conditions hold: (1) `MEEL_USE_XSENDFILE === true`, (2) the `mod_xsendfile` module is actually loaded in Apache, (3) the file lies under one of the `XSendFilePath` entries read from Apache's configuration, and (4) the `XSendFile on` directive is in effect for the request — the `XSendFile on|off` value is read from Apache's configuration files **and** from the `.htaccess` files along the URL path/script directory (most specific wins; a missing directive counts as `off`, matching the `mod_xsendfile` default). If any condition fails, the endpoint falls back to PHP chunk streaming — the response stays valid and is never empty/404.

**Range note:** while X-Sendfile is active, PHP does **not** send the `206` status itself (mod_xsendfile only runs on status `200`); `Range`/`Content-Range` and `416` are computed by Apache. `XSendFileUnescape On` (default) decodes `%XX` in the header, so filenames containing `%` are escaped automatically by the app.

**Performance impact based on testing (FLAC 33MB):**

| Metric | Without X-Sendfile (PHP chunking) | With X-Sendfile |
|---|---|---|
| Full file 33MB | 0.020 seconds | ~0.010 seconds (2× faster) |
| Range request 256KB | 0.011 seconds | ~0.003 seconds (3× faster) |
| Server RAM per request | ~33MB | 0 bytes |
| PHP process blocking | Yes, until stream finishes | No, exits immediately |

**Activation:** See the guide in [`installation.md`](installation.md) section "Enable mod_xsendfile".

### Examples for Different Scenarios

| Scenario | `MEEL_HDD_BASE` Value |
|---|---|
| External HDD | `/media/username/MEeL/media` |
| Local SSD | `/var/www/meel-storage/media` |
| Development (fallback) | `__DIR__ . '/../storage/media'` |
| Docker volume | `/data/media` |

### ⚠️ Important

If `MEEL_HDD_BASE` doesn't match the mount point, the maintenance page `err/?code=maintance` (HTTP 503) may be displayed.

### Storage Directory Structure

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

> ⚠️ **Change:** Transcoding constants now live in `TranscoderBase` as `protected const`
> (inherited by `EncodeService`, `DownloadService`, `TranscodeService` — no longer `private`
> in `Transcoder.php`, since child services must access them).

```php
// ─── HARDWARE CONSTANTS (modules/core/TranscoderBase.php) ──
protected const FFMPEG_THREADS        = 8;

// HLS segment duration (seconds)
protected const HLS_SEGMENT_DURATION  = 10;

// Download timeout (seconds)
protected const DOWNLOAD_TIMEOUT      = 900;

// Audio transcode timeout (seconds)
protected const TRANSCODE_AUDIO_TIMEOUT = 600;
```

> ⚠️ **Change:** Sprite constants `SPRITE_TILE_W/H/COLS` have been **removed**.
> Sprite dimensions (160×90, 5 columns) are now hardcoded in `modules/transcoder/FfmpegUtils.php`
> (`generateSpriteAndVTT()`: `$w = 160; $h = 90; $cols = 5;`) together with the dynamic interval.

### Binary Path Resolution

MEeL uses `ffmpeg-lite` bundled in `tools/ffmpeg-lite` by default. The centralized resolver `meel_ffmpeg_bin()` / `meel_ffprobe_bin()` (in `modules/core/helpers/media_binary.php`) checks:

1. Explicit `MEEL_FFMPEG_PATH` / `MEEL_FFPROBE_PATH` constant (if set)
2. Bundled binary at `tools/ffmpeg-lite/ffmpeg` (or `ffprobe`)
3. **System PATH** — only if `MEEL_FFMPEG_ALLOW_SYSTEM=true` (explicit opt-in)

```php
// Default resolution pattern (used in TranscoderBase.php, Uploader.php, etc.)
$this->ffmpeg_bin = meel_ffmpeg_bin();
$this->ffprobe_bin = meel_ffprobe_bin();
```

To use a custom FFmpeg path, set the constant in `auth/settings.php`:
```php
define('MEEL_FFMPEG_PATH', '/opt/ffmpeg/ffmpeg');
define('MEEL_FFPROBE_PATH', '/opt/ffmpeg/ffprobe');
```

To explicitly allow system FFmpeg as fallback (not default):
```php
define('MEEL_FFMPEG_ALLOW_SYSTEM', true);
```

### Video Repair Configuration

Re-encoding / video repair uses a binary resolver separate from the one for HLS and ordinary transcoding:

| Variable | Resolution / default | Notes |
|---|---|---|
| `MEEL_VIDEO_ENCODER_FFMPEG` | `MEEL_VIDEO_ENCODER_FFMPEG` → `/usr/bin/ffmpeg` → `/usr/local/bin/ffmpeg` → configured binary | **System** FFmpeg used for video encoding; the bundled `ffmpeg-lite` is deliberately NOT used on this path |
| `MEEL_ENCGPU_QSV_BIN` | falls back to `command -v encgpu-qsv` | Optional, used by the QSV engine; arguments and input are passed separately |
| `MEEL_PHP_PATH` | `/usr/bin/php` | Used when auto-dispatching the repair worker via `shell_exec` |

Runtime directories used by the worker:

- `temp/video_repair/` — `video-<id>.lock` locks, `job-N/repair.log`, `dispatch.log`, `options.json`, `concat.txt`
- `temp/video_repair_uploads/` — staging area for source files uploaded by an admin
- `video/_repair_backups/` — media backups taken before the swap, used to roll back when validation/DB fails

`shell_exec` **must be enabled** for an admin to auto-dispatch the worker. When it is disabled, the job is still queued but with status `queued_cli`, and the operator must run it manually with `php scripts/video_repair_worker.php [job-id]`.

> ⚠️ These variables have **not** been added to `auth/settings.example.php`. Define them in `auth/settings.php` (or the environment) if you want to override the defaults.

### yt-dlp Configuration

```php
$this->base_cmd = "export PATH=/usr/local/bin:/usr/bin:/bin; "
    . " " . escapeshellarg($this->ytdlp_bin) . " --js-runtime node:/usr/bin/node"
    . " --no-warnings --restrict-filenames"
    . " --user-agent " . escapeshellarg($this->user_agent)
    . " --referer " . escapeshellarg("https://www.youtube.com/");

// Cookies are NOT forced here. requireYtdlp(true) appends
// --cookies <temporary copy> only according to MEEL_YTDLP_COOKIES
// (auto: when a source needs login · always · never).
```

### Video Format Resolution

```php
// YouTube: prefer H.264 + AAC/M4A for stream-copy
return "bestvideo[height<=1080][vcodec^=avc1]+bestaudio[ext=m4a]/best[height<=1080][vcodec^=avc1]";

// NicoNico: standard format
return "bestvideo[height<=1080]+bestaudio/best";

// TikTok/others
return "bestvideo+bestaudio/best";

// Fallback
return "bestvideo[height<=1080]+bestaudio/best";
```

### Sprite Interval (Dynamic)

```php
if ($duration > 3600) $interval = 300;   // > 1 hour → every 5 minutes
elseif ($duration > 1800) $interval = 180;   // > 30 min → every 3 minutes
elseif ($duration > 300)  $interval = 60;    // > 5 min → every 1 minute
else                       $interval = 10;    // ≤ 5 min → every 10 seconds
```

---

## Uploader Configuration

### File: `modules/core/Uploader.php`


```php
// In modules/core/Uploader.php
class Uploader {
    public function __construct(
        private string $basePath,
        private array $allowedMimes,
        private int $maxSize
    ) {}

    public function handleUpload(array $file, string $module): array {
        // Validate MIME, size, extension
        // Generate secure filename
        // Move to temporary location
        // Return metadata array
    }

    private function validateMime(string $mime): bool {
        return in_array($mime, $this->allowedMimes, true);
    }
}
```

### Upload Limits

```php
// Admin: 200MB per file, 60 minute duration
$max_size = ($this->user_role === 'admin') ? 200 * 1024 * 1024 : 50 * 1024 * 1024;
$max_dur  = ($this->user_role === 'admin') ? 3600 : 300; // 300 seconds = 5 minutes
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
// Maximum 2 simultaneous processes (download + transcode)
$active = count($this->getActiveQueues());
return $active >= 2; // isServerBusy()
```

---

## Cookies & yt-dlp Authentication

The `cookies.txt` file is used for yt-dlp authentication. Since T2 it lives in **`temp/`** (an `.htaccess`-protected folder, not the docroot — the file contains real YouTube sessions); legacy files in the project root are **auto-migrated** on first open, and chmod `0600` is applied best-effort by `TranscoderBase`:

```php
// Path: <root>/temp/cookies.txt (auto-migrated from <root>/cookies.txt)
$this->cookies_path = $this->base_path . "/temp/cookies.txt";
```

Since `MEEL_YTDLP_COOKIES` exists (default `auto`), cookies are no longer sent
for every download: `auto` tries anonymously first and only uses cookies when
the source really needs a login, `always` tries cookies first, and `never` never
uses them. When cookies are used, `TranscoderBase` gives yt-dlp a **temporary
`0600` copy** of this file and deletes it when the request ends, so yt-dlp
never writes back to `temp/cookies.txt` (the browser session is not rotated).

### How to Get cookies.txt

1. Install browser extension "Get cookies.txt LOCALLY"
2. Log in to YouTube (or other platform) in your browser
3. Click the extension → Export cookies
4. Save the file as `cookies.txt` in `temp/` (or the project root — auto-migrated)

---

## Define & Feature-Flag Reference

The `define(...)` values below are knobs the app reads. Put them in **`auth/settings.php`** (a local, git-ignored file) or leave the defaults defined in code. `auth/settings.example.php` contains examples for most of them, and `auth/config.php` sets `MEEL_BASE_URL` automatically. For setup steps, see the [Installation Guide](installation.md#4-application-configuration).

| Define | Default | Purpose |
|---|---|---|
| `MEEL_BASE_URL` | `meel_base_url_path()` | Absolute base URL for sitemap and redirects (set by `auth/config.php`) |
| `MEEL_ENV` | `development` on localhost, `production` elsewhere | Application mode; enables `APP_DEBUG` in development |
| `MEEL_TIMEZONE` | `Asia/Jakarta` | Default PHP timezone |
| `MEEL_DEFAULT_ARTIST` | `By Uploader` | Fallback artist name when metadata is empty |
| `MEEL_DEFAULT_BIO` | `Pengguna ini terlalu malas untuk membuat bio …` | Fallback bio for new/guest profiles |
| `MEEL_NODE_PATH` | empty → `PATH` | Node.js binary for `yt-dlp --js-runtime` |
| `MEEL_YTDLP_PATH` | empty → `tools/yt-dlp/yt-dlp` → `PATH` | yt-dlp binary |
| `MEEL_YTDLP_COOKIES` | `auto` | Cookie policy for yt-dlp: `auto` (only when a source needs login), `always`, `never` |
| `MEEL_MAX_BOOK_FILE_BYTES` | `500 * 1024 * 1024` (500 MB) | Size ceiling for manga/ZIP uploads |
| `MEEL_MAX_THUMBNAIL_BYTES` | `25 * 1024 * 1024` (25 MB) | Size ceiling for book thumbnails |
| `MAX_ARCHIVE_ENTRIES` | `5000` | Maximum entries per archive |
| `MAX_ARCHIVE_ENTRY_BYTES` | `200 * 1024 * 1024` (200 MB) | Maximum size per archive entry |
| `MAX_ARCHIVE_UNCOMPRESSED_BYTES` | `2 * 1024 * 1024 * 1024` (2 GB) | Total extracted size |
| `MAX_ARCHIVE_COMPRESSION_RATIO` | `300` | Maximum compression ratio (zip-bomb guard) |
| `MAX_ARCHIVE_PATH_DEPTH` | `16` | Maximum path depth inside an archive |
| `MEEL_GUEST_OFFLINE_SECONDS` | `300` | Guest "offline" threshold in the admin area |
| `CHESS_OPPONENT_OFFLINE_SECONDS` | `90` | Chess opponent offline threshold (optional, arcade) |

Defines already covered elsewhere: DB credentials and environment overrides ([Environment Variables](#environment-variables)), host/proxy ([Session & Security](#session--security)), storage paths ([Media Storage Paths](#media-storage-paths-centralized)), download limits and queues ([Transcoder Configuration](#transcoder-configuration)), FFmpeg and repair ([Binary Path Resolution](#binary-path-resolution) and [Video Repair Configuration](#video-repair-configuration)), and embeddings ([Semantic Media Search](#semantic-media-search)).

> ⚠️ Do not define `MEEL_ADMIN_CONTEXT`, `MEEL_API_CONTEXT`, `MEEL_MANAGE_ACCESS`, `ACCESS_GRANTED`, `MEEL_ROOT`, or `MEEL_HDD_CHECKED` yourself. They are internal markers set by the app (access guards and path initialization); setting them manually enables nothing.

## Environment Variables

### Database Credential Overrides

`auth/config.php` accepts the following environment variables in place of the values in `auth/settings.php`:

| Environment variable | Replaces |
|---|---|
| `MEEL_DB_HOST` | `$server` |
| `MEEL_DB_USER` | `$username` |
| `MEEL_DB_PASS` | `$password` |
| `MEEL_DB_NAME` | `$db` |

```php
// In upload_advanced.php (override environment)
putenv("LD_LIBRARY_PATH=/usr/lib/x86_64-linux-gnu:/usr/local/lib");
putenv("PATH=/usr/local/bin:/usr/bin:/bin");
```

```php
// In modules/core/TranscoderBase.php (used by child services EncodeService/DownloadService/TranscodeService)
protected const ENV_PREFIX = "export LD_LIBRARY_PATH='/usr/lib/x86_64-linux-gnu:/usr/local/lib'; "
    . "export PATH=/usr/local/bin:/usr/bin:/bin; "
    . "export LC_ALL=en_US.UTF-8; ";
```

---

## Rate Limiting

### Upload Rate Limiting (`System.php`)

Upload and drive rate limits are enforced in `modules/core/System.php`:

```php
// Default: 2 upload per hour (non-admin)
$max_upload = 2;

// Drive: 10 uploads per hour
if ($type === 'drive_files') {
    $max_upload = 10;
}

// Admin: unlimited
if ($user_role === 'admin') return ['allowed' => true];
```

### API Rate Limiting (`RateLimiter.php`)

`modules/auth/RateLimiter.php` — file-based rate limiter for API endpoints (fail-closed on storage errors):

| Endpoint | Limit | Window | File |
|---|:---:|:---:|---|
| Like/Dislike | 30 | 1 minute | `controllers/api/like.php` |
| Comment | 10 | 1 minute | `controllers/api/delete_comment.php`, `WatchController.php` |
| Upload | 3 | 1 hour | — |
| Transcode | 5 | 1 hour | — |
| Auto Metadata | 5 | 1 hour | `controllers/api/auto_metadata.php` |
| Registration | 5 | 1 hour | `auth/register.php` |
| API Generic | 60 | 1 minute | — |

**Configuration:** Edit directly in `modules/auth/RateLimiter.php`:
```php
private static array $limits = [
    'like'          => ['requests' => 30, 'window' => 60],
    'comment'       => ['requests' => 10, 'window' => 60],
    'upload'        => ['requests' => 3,  'window' => 3600],
    'transcode'     => ['requests' => 5,  'window' => 3600],
    'auto_metadata' => ['requests' => 5, 'window' => 3600],
    'register'      => ['requests' => 5, 'window' => 3600],
    'api'           => ['requests' => 60, 'window' => 60],
];
```

> ⚠️ **Registration is a per-IP bucket, and it only increments on a SUCCESSFUL
> registration.** `register.php` keys on `reg_ip:{IP}`, so:
> - The quota is **shared** with everyone behind the same IP (home NAT, office,
>   campus, carrier-grade NAT). Behind NAT, 5 registrations/hour is a limit for
>   the whole building, not per person.
> - Loopback (`127.0.0.1`, `::1`) is **always exempt**, so local installs and test
>   environments are never locked out.
> - Failed attempts (duplicate username, weak password) **do not** consume quota;
>   only a successful INSERT counts. Username enumeration is therefore not
>   throttled by this bucket.
>
> Raise or lower the `register` value in `RateLimiter.php` if your deployment is
> mostly shared-IP. A per-username bucket can be layered on top, but it **must
> stay paired** with the per-IP bucket — on its own an attacker just cycles
> usernames to get around it.

**Storage:** JSON files in `temp/ratelimit/` with `flock()` for race condition safety. Auto-cleanup via `GarbageCollector::run()`.

---

<div align="center">
  <sub><a href="index.md">← Back to Documentation Index</a></sub>
</div>
