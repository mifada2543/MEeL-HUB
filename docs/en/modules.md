# 🏗️ Modules & Architecture

In-depth documentation of module architecture, class diagrams, and business logic layer of MEeL-HUB.

---

## Table of Contents

- [Application Architecture](#application-architecture)
- [Core Modules (`modules/core/`, `modules/media/`, `modules/exceptions/`, `modules/transcoder/`)](#core-modules-modulescore-modulesmedia-modulesexceptions-modulestranscoder)
- [Media Pipeline](#media-pipeline)
- [Authentication Flow](#authentication-flow)
- [26. JS/CSS Modularization](#26-jscss-modularization)
- [27. Adaptive Aspect Ratio Player](#27-adaptive-aspect-ratio-player)
- [28. Chat API](#28-chat-api)
- [ProgressObserver Architecture](#progressobserver-architecture)
- [Filesystem Safety Convention (no @ suppression)](#filesystem-safety-convention-no--suppression)

---

## Application Architecture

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
│  ┌─────────┐ ┌──────────┐ ┌──────────┐ ┌────────────────┐  │
│  │ Video   │ │ Music    │ │ Books    │ │ Cloud Drive    │  │
│  │ Module  │ │ Module   │ │ Module   │ │ Module         │  │
│  └────┬────┘ └────┬─────┘ └────┬─────┘ └───────┬────────┘  │
│       │           │            │               │           │
│  ┌────▼───────────▼────────────▼───────────────▼────────┐  │
│  │              Core Modules (modules/)                  │  │
│  │  MediaLibrary · MediaViewer · MediaInteraction        │  │
│  │  Uploader · Transcoder · System · RateLimiter         │  │
│  └──────────────────────┬────────────────────────────────┘  │
│                         │                                   │
│  ┌──────────────────────▼────────────────────────────────┐  │
│  │              Database (MySQL/MariaDB)                  │  │
│  └───────────────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────────────┘
```

---

## Core Modules (`modules/core/`, `modules/media/`, `modules/exceptions/`, `modules/transcoder/`)

### 📁 Modules Directory Structure

```
modules/
├── core/                   # Core business logic
│   ├── System.php          # Queue management, storage monitoring
│   ├── Uploader.php        # Local file upload (video + music)
│   ├── Transcoder.php      # Facade: yt-dlp download & transcoding → delegates to modules/transcoder/
│   ├── TranscoderBase.php  # Base class: shared constants, process/PID management, path resolution
│   ├── helpers.php         # Backward-compat shim → requires helpers/main.php + auth/loader.php
│   ├── helpers/            # Per-domain utilities: main.php, storage.php, audio.php, url.php, metadata.php, text_upload.php, subtitle.php, upload.php, settings.php
│   ├── Router.php          # MeelRouter — front-controller route table (routeFor/url/dispatch)
│   ├── bootstrap.php       # Environment detection & error reporting
│   ├── base_url.php        # Centralized base URL computation (meel_base_url_path)
│   ├── activity_logger.php # Activity logging, IP banning, session kick
│   ├── GarbageCollector.php# Auto-cleanup temp files & guests
│   ├── ProgressObserver.php# Progress event contract (interface + callable adapter)
│   ├── BrowserProgressObserver.php # Browser presenter — progress events → overlay/JS
│   ├── CommentRenderer.php # Nested comment rendering
│   ├── japanese.php        # Japanese text processing (MeCab)
│   └── SwPrecache.php      # PWA precache generator (service worker)
├── auth/                   # Centralized security infrastructure (loaded via loader.php)
│   ├── RateLimiter.php     # File-based API rate limiter
│   ├── SsrfGuard.php       # SSRF-safe URL validation
│   ├── ValidatingProxy.php # SSRF-defense forward proxy
│   ├── ValidatingProxyProtocol.php # Proxy protocol rules (parsing, forwarding, relay)
│   └── helpers/            # authz.php, csrf.php, session.php, stream_auth.php, mfa.php, user.php
├── media/                  # Media query modules
│   ├── MediaLibrary.php    # DB queries, pagination, BookRepository, BookUploader
│   ├── MediaViewer.php     # View tracking, comments, recommendations
│   ├── MediaInteraction.php# Like/dislike, comment deletion
│   ├── SearchEngine.php    # FULLTEXT search with sanitizer + parameter filtering
│   ├── ArchiveGuard.php    # Safe ZIP/CBZ extraction — anti zip-bomb limits
│   ├── PlaylistRepository.php # Playlist queries & playlist slug routes
│   ├── MediaAdminRepository.php # Media metadata queries for the admin panel (edit video/music)
│   ├── ProfileRepository.php # Profile data queries (video/music counts)
│   ├── AdminFilteredRepository.php # Shared base for the two admin repositories below
│   ├── AdminActivityRepository.php # Activity-log queries & filters for the admin viewer
│   └── AdminUploadQueueRepository.php # Upload-queue queries, stats & filters for the admin viewer
├── exceptions/             # Exception classes
│   ├── ProcessException.php
│   ├── DownloadException.php
│   └── TranscodeException.php
├── transcoder/             # Services extracted from Transcoder (extend TranscoderBase)
│   ├── EncodeService.php   # encodeMusic() — download → Opus encode → thumbnail → INSERT music
│   ├── DownloadService.php # processDownload() — URL download (yt-dlp) + video HLS finalization
│   ├── DownloadMetadataTrait.php # yt-dlp metadata helpers: parsing, error detection, download limits
│   ├── DownloadPipelineHelpersTrait.php # staging/rollback/HLS job helpers for DownloadService
│   ├── TranscodeService.php# transcodeVideo() + ownsTranscodeFile() — audio/video transcode
│   └── FfmpegUtils.php     # Trait: probeDuration(), generateSpriteAndVTT(), filesystem helpers
└── autoload.php            # Class-map autoloader

# ── IN ROOT PROJECT (not in modules/) ────────────────────────────────
sw.js.php                   # Service worker generator — served as /sw.js via .htaccess rewrite
```

---

### Dedicated video subtitles

`admin/subtitle/` provides a dashboard and WebVTT cue editor for videos. Admins can manage every video, while uploaders can manage only their own videos. `profile/subtitle/` reuses the editor with owner context. URLs use `v={video_id}` with optional `lang`. `.srt` files are imported in the browser and saved as `.vtt` sidecars in the HLS video folder; the server builds the path from the video folder name and sanitized language.

### 1. `modules/media/MediaLibrary.php`

**Class:** `MediaLibrary`, `BookRepository`, `BookUploader`

Database query functions for media catalog — with **pagination metadata**:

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
    public function getMusicListWithMeta(string $format, string $artist, int $page = 1, int $perPage = 10): array;
    public function getMusicList(string $format, string $artist, int $limit, int $offset);
    public function countMusic(string $format, string $artist): int;
    public function getArtists();
    public function searchMusic(string $q, int $exclude = 0, bool $sidebar = false, int $offset = 0);
    public function searchBooks(string $q, string $type = 'all', int $offset = 0, int $limit = 24);
    public function getUserPlaylists(int $user_id);
}
```

`searchVideo()` and `searchMusic()` are thin wrappers that call `searchMedia()` / `countSearchMedia()` with module-specific config (table, match columns, session key).

**Search resilience:** `searchVideo()`, `searchMusic()`, and `searchBooks()`
wrap their FULLTEXT queries in `try/catch (\mysqli_sql_exception)` — a malformed
boolean-mode query falls back to an empty result instead of a 500 error.

### 2. `modules/media/MediaViewer.php`

**Class:** `MediaViewer` — view tracking, comments, recommendations.

### 3. `modules/media/MediaInteraction.php`

**Class:** `MediaInteraction` — like/dislike and comment deletion.

#### The like/dislike buttons (`partials/like_dislike.php`)

The container is rendered from **one** partial, included by `music/watch.php`,
`video/watch.php` and `controllers/api/like.php`.

That matters because the container is replaced wholesale: the buttons carry
`hx-swap="outerHTML"`, so whatever the server sends back becomes the new
container. The markup used to be written out three times, and the copies had
drifted apart — the API copy still had the old `plus` icon and the word
"Playlist" where the pages had `list-plus` and "Simpan", and the accent
colour differed too (`red-500` vs `red-600`, orange vs white for the active
dislike). Whichever copy was stale was the one that won, because the API
answers the swap. So pressing like made the button change shape in front of
you: it came back as a plain plus, labelled "Playlist" instead of "Simpan".

Now both sides render the same partial, so the swapped-in container is
byte-for-byte the one that was already on screen.

The partial takes the differences as data instead of as a second copy:

| Variable | Meaning |
|---|---|
| `$like_dislike_media_id` | media id |
| `$like_dislike_media_type` | `music` or `video` — picks the accent colour and whether the save button appears |
| `$like_dislike_state` | `''`, `like` or `dislike` |
| `$like_dislike_likes` / `$like_dislike_dislikes` | counters |
| `$like_dislike_csrf` | CSRF token for the `hx-vals` payload |
| `$like_dislike_rate_limit` | seconds left when the rate limiter rejects the request; `0` means normal |

`LikeDislikePartialTest` keeps the copies from coming back: it fails if the
container markup exists in more than one file.

#### Comment Reply Rules

| Rule | Value |
|---|---|
| Parent validation | `resolveParentId()` checks that the parent exists **and** has the same media column. Otherwise `parent_id` is set to `NULL` so the comment becomes a root comment — deterministic and still visible. |
| Reply depth | `MediaViewer::MAX_COMMENT_DEPTH` = 5. Going past the limit is promoted to root, so one person cannot build an unbounded chain just by replying to a reply. |
| Order & pagination | `getComments()` uses `created_at DESC, id DESC` and takes an `$offset` parameter. With the old order (`created_at ASC` + `LIMIT 200`), new comments could be pushed out of the window and never appear again. Comments already written are not deleted. |

### 4. `modules/core/Uploader.php`

**Class:** `Uploader` (uses `FfmpegUtils` trait) — local file uploads with:
- Magic bytes validation (MP4/WebM/MKV)
- Active upload limit (max 3 simultaneous)
- Pre-flight disk space check via `require_disk_space()`
- RAM disk staging (`/dev/shm`) for HLS transcoding
- Atomic DB transaction with rollback + file cleanup

**Delegation to shared helpers (`helpers/upload.php`)** — to avoid duplication,
`Uploader`, `EncodeService`, `DownloadService`, and the admin editors all use the
same global functions:
- `meel_reserve_unique_filename()` — atomic `fopen(..., 'x')` name reservation (race-safe)
- `meel_allocate_unique_dir()` — unique directory allocation without overwrites
- `meel_sanitize_clean_name()` / `meel_sanitize_upload_filename()` — name sanitization
- `meel_convert_image_to_webp()` — the only image → WebP path (ffmpeg-lite → system ffmpeg → ImageMagick)
- `meel_is_valid_webp()` — verifies the converted file really is WebP with valid dimensions
- `meel_image_mime_allowlist()` / `meel_image_source_ok()` — the single image format matrix
- `meel_ffmpeg_thumbnail_webp()` — one-shot ffmpeg call for frame extraction and re-scaling
- `meel_ffmpeg_encode_opus()` — single audio → Ogg/Opus encode path
- `meel_insert_music_row()` — single INSERT path for the `music` table
- `meel_magic_extension_ok()` — magic-bytes + extension validation per media kind

`processVideo()` no longer takes a `$upload_dir` argument. It was never read, and
the one caller passed `__DIR__ . "/"` to it.

Both upload paths are now orchestrators over private helpers rather than one
long method. The helpers follow a single convention: **return `null` to continue,
or return the final result array to stop.**

| Method | Responsibility |
|---|---|
| `assertVideoUploadAllowed()` / `assertMusicUploadAllowed()` | rate limit, concurrent-upload limit, pre-flight disk space |
| `inspectVideoCodecs()` | magic bytes, video codec, audio codec |
| `buildVideoCleanName()` / `buildVideoThumbnail()` | romaji-clean name, user thumbnail or ffmpeg frame, small sprite |
| `prepareVideoWorkFolder()` | unique folder under lock, `/dev/shm` when it has room |
| `runVideoHlsTranscode()` | the ffmpeg HLS invocation |
| `stageVideoSubtitle()` | `.srt`/`.vtt` subtitle, only when the transcode succeeded |
| `moveVideoFilesToHdd()` | the rename loop into storage, under a move lock |
| `insertVideoRecord()` | the transaction; the caller cleans up files when it fails |
| `validateMusicUpload()` / `stageMusicFile()` | extension, magic bytes, size, duration |
| `buildMusicThumbnail()` | user thumbnail or one frame from the audio |
| `maybeTranscodeToOgg()` | re-encode to Ogg unless the admin skipped it |

#### Image format matrix (thumbnail & cover uploads)

There is exactly one list of accepted image formats, in
`modules/core/helpers/upload.php`. Upload pages, the admin editors and
`BookUploader` all read it, so a format can no longer be accepted on one page and
rejected on another.

| | Detail |
|---|---|
| Accepted formats | JPEG, PNG, WebP, GIF, AVIF, BMP, ICO |
| Detection | `meel_image_source_ok()` — `getimagesize()` first (it recognises ICO/BMP), libmagic as fallback for formats PHP cannot parse (some AVIF builds) |
| Conversion chain | `meel_ffmpeg_bin()` (bundled `ffmpeg-lite` wrapper) → **system ffmpeg only if `MEEL_FFMPEG_ALLOW_SYSTEM=true`** → ImageMagick `convert` |
| Output check | `meel_is_valid_webp()` — MIME must be `image/webp` **and** both dimensions > 0, otherwise the file is deleted |
| Stored form | always real WebP under a `.webp` name |

Two rules keep the files honest:

1. **No fake WebP.** A failed conversion never falls back to copying the source
   bytes into the `.webp` target. Callers either get a verified WebP or a
   default thumbnail / error. This is what previously produced
   `fire-bird_cover.webp` whose bytes were actually PNG.
2. **ICO is handled by the bundled binary.** `ffmpeg-lite` is built with
   `--enable-demuxer=ico`, so ICO decoding no longer relies on the system ffmpeg
   or ImageMagick; those two stay in the chain only as fallbacks for formats the
   lite build cannot read. See `tools/ffmpeg-lite/BUILD-INFO.txt`.
3. **System FFmpeg is explicit opt-in.** When `MEEL_FFMPEG_ALLOW_SYSTEM=false` (default), a broken bundled binary will not silently fall back to `/usr/bin/ffmpeg`. The conversion will fail with a clear error instead.

### 5. `modules/core/Transcoder.php` — facade + split services

**Class:** `Transcoder` — **facade** that keeps the legacy public contract
(constructor, `processDownload`, `encodeMusic`, `transcodeVideo`) while delegating
implementation to the services in `modules/transcoder/` (all `extends TranscoderBase`):

```
Existing caller
    ↓
Transcoder (facade, modules/core/Transcoder.php)
    ↓
├── EncodeService    (modules/transcoder/EncodeService.php)    encodeMusic()
├── DownloadService  (modules/transcoder/DownloadService.php)  processDownload() + video finalization
└── TranscodeService (modules/transcoder/TranscodeService.php) transcodeVideo() + ownsTranscodeFile()
    ↓
TranscoderBase (modules/core/TranscoderBase.php) — shared constants, processes/PID, path resolution
```

**`TranscoderBase`** holds the shared responsibilities: configuration constants
(`FFMPEG_THREADS=8`, `HLS_SEGMENT_DURATION=10`, `DOWNLOAD_TIMEOUT=900`,
`TRANSCODE_AUDIO_TIMEOUT=600`, `PID_DIR`, `FFMPEG_LIB_PATH`, `ENV_PREFIX` — all
`protected` so child services can resolve them), the `ProgressObserver` constructor,
process management (`terminateAllProcesses()`, static `killByPidFile()`,
`cleanupStalePidFiles()`), and safe path resolution (`getTranscodeFilePath()`,
`resolveMusicInputPath()` — server-side paths, never client input).

**Pure business logic — no HTML/JS output:** progress is reported through a
`ProgressObserver` (see [ProgressObserver Architecture](#progressobserver-architecture)),
so the same engine runs cleanly in browsers, CLI scripts, cron jobs, and API endpoints.

Public facade contract:
```php
class Transcoder {
    public function __construct(\mysqli $db_connection, int $session_user_id,
                                callable|ProgressObserver|null $progressListener = null);
    public function setProgressListener(callable|ProgressObserver|null $listener): void;
    public function terminateAllProcesses(): void;   // Graceful shutdown hook
    public function processDownload(string $url, string $type): string;
    public function encodeMusic($temp_file, $title, $artist, $album, $duration, $description);
    public function transcodeVideo(int $video_id, string $format, int $coinCost = 0): array;
}
```

Features:
- RAM disk priority (`/dev/shm/meel/`) with automatic fallback
- Per-platform format resolution (YouTube H.264+AAC, NicoNico, TikTok)
- Real-time progress via `ProgressObserver` events — the browser overlay
  (`partials/ui.php` + `meel*` JS) is rendered by `BrowserProgressObserver`, not by this class
- **Transactional finalization** — `finalizeVideo()` moves HLS files to the USB HDD
  *and* inserts the database record inside a single MySQL transaction. Any failure
  rolls back and automatically deletes the HLS folder/thumbnail already copied to
  the HDD (no orphaned files on storage)
- **PID-based process termination** — child processes (yt-dlp, ffmpeg) are spawned
  via `proc_open()` and tracked by PID/process-group; timeout aborts use
  `posix_kill()` (SIGTERM → grace period → SIGKILL) instead of `pkill -f` string
  matching. Callers register `terminateAllProcesses()` as a shutdown function
- **PID file management** — each spawned process writes its PID to `/tmp/meel_pids/{type}_{id}.pid`, enabling the admin panel to kill processes across requests via `killByPidFile()`
- **FFmpeg library path** — `proc_open()` env sets `LD_LIBRARY_PATH` explicitly to prevent FFmpeg hangs when the parent process env differs from the child
- **Transcode timeout** — audio transcode has a 600-second max (`TRANSCODE_AUDIO_TIMEOUT`); HLS remux has a 120-second max; stream reads use `stream_set_timeout(30)` to detect pipe stalls
- **Cache validation** — transcoded files are validated by both `filesize > 10KB` and `duration ≥ 50%` of source duration to reject corrupt/stub files
- **FFmpeg result validation** — the `proc_close()` exit code and output file are checked together. A non-zero exit is accepted when the output passes size/duration validation (so an already-created `.m4a` is not reported as failed); invalid output, failed `proc_open()`, or a process with no output marks the queue `failed`.
- **Transcode MEeLCoin accounting** — the original cost is recorded on `transcode_queue`; failures refund it exactly once through `coin_refunded`, including shutdown/sweeper recovery. The queue is not marked failed before the refund succeeds, so a retry cannot lose the balance.
- **Filename sanitization** — whitelist regex (`[^a-zA-Z0-9_\x{3000}-\x{9fff}...]`) preserves CJK characters while preventing path traversal
- Cached directory size via `dir_size()`
- Thumbnail sprite + VTT generation

#### `transcodeVideo()` pipeline

`transcodeVideo()` used to be a single 341-line method. It is now a 71-line
orchestrator over focused private helpers, so each step can be read and tested on
its own:

| Step | Method | Responsibility |
|---|---|---|
| 1 | `prepareOutputDirectory()` | create the shm directory, refuse to start with under 256 MB free |
| 2 | `purgeStaleArtifacts()` | drop outputs older than 2 h and queue rows older than 15 min |
| 3 | `loadTranscodeSource()` | resolve the video row, HLS playlist, sorted `.ts` segments, duration, total size |
| 4 | `enforceSourceQuota()` | non-admin ceiling of 200 MB / 10 min |
| 5 | `claimTranscodeSlot()` | under an exclusive lock: reuse a valid cache, drop an invalid one, claim a marker, then `System::claimQueueSlot()` |
| 6 | `writeConcatList()` | build the ffmpeg concat manifest with single quotes escaped |
| 7 | `resolveAudioFormat()` | codec, bitrate, thumbnail eligibility, ID3 metadata |
| 8 | `buildFfmpegArgv()` | assemble the argv array passed to `proc_open()` |
| 9 | `runFfmpeg()` | spawn the process, stream stderr, report progress, enforce the timeout |
| 10 | `reportProgress()` | translate ffmpeg's `time=` marker into a percentage |

Private helpers follow one convention: **return `null` to continue, or return the
final result array to stop**. `claimTranscodeSlot()` returns a third state —
`null` means "proceed with the transcode", an array means "cache hit or failure,
stop here". The lock in step 5 is released with `try`/`finally` instead of being
unlocked at three separate exit points.

Two things were removed rather than carried forward:

- **A dead second command builder.** The old code assembled both `$cmd` (a shell
  string) and `$tc_cmd` (an argv array). Only `$tc_cmd` was ever passed to
  `proc_open()`; `$cmd` was built and discarded. They had already drifted apart —
  `$cmd` asked for `-c:v copy` while the live builder used `-c:v mjpeg` — so the
  unused copy was a trap for whoever tried to "fix" the wrong one.
- **`escapeshellarg()` on that dead string.** With it gone, the file performs no
  shell string-building at all; `TranscodeService` now only ever invokes ffmpeg
  through an argv array.

`tests/unit/TranscodeArgvTest.php` pins the argv invariants. It exists because
the split initially introduced a regression: `use_thumb` was only assigned in the
`ogg` branch of the format switch, so `mp3`/`m4a`/`flac` read an uninitialised
variable and silently produced audio with no cover art. The tests assert
observable behaviour (which streams get mapped, which flags appear) rather than
re-implementing the builder.

#### Video finalization in `DownloadService`

`finalizeVideo()` is split into steps that each have one responsibility. Two of
them are worth spelling out, because their shape is what makes them safe:

**`runParallelFfmpeg()`** runs several ffmpeg processes at once and supervises
them until all of them finish. This is the part most prone to going wrong:
leaked pipes, child processes that are never reaped (zombies plus PID files
that are never removed), and a timeout path that leaves ffmpeg running in the
background.

It was split out of `finalizeVideo()` in T19, when that method was 268 lines
with nine phases. What decided the shape: **it stays a method, not a new class**
(`FfmpegProcess`). Every hook it needs is `protected` in `TranscoderBase`, and
the child process list (`$childProcesses`) is per-instance state that
`terminateAllProcesses()` scans at shutdown. A separate class could not reach
that without widening those to `public` or moving the child list into a shared
collaborator — and both land exactly on the mechanism whose job is to
**prevent** orphaned ffmpeg processes when a request dies mid-transcode. The
seam is left open: as soon as there is a test harness that can exercise it end
to end, the class can be extracted without rewriting its logic from scratch.

Pure `DownloadService` helpers are split into two traits in the same directory:
`DownloadMetadataTrait` (yt-dlp metadata parsing, error classification, download
limits) and `DownloadPipelineHelpersTrait` (staging, rollback, parallel HLS job
helpers). The traits are used by the same class so queue accounting state and
child-process hooks in `TranscoderBase` stay intact; `runParallelFfmpeg()` remains
a class method.

**Moving the result to the HDD and recording it in the database** happen inside
one transaction, and the important property is this: if anything fails midway,
the system must not be left half-done — the file moved but the database row
missing, or the other way round. That is why `moveFile()` throws instead of
returning `false`, and the `catch` performs a database rollback **plus**
cancellation of the filesystem effect. The cancellation order matters and must
not be reversed:

1. roll back the transaction (the database row never comes into existence)
2. `rollbackFinalizeVideo()` (delete the target folder and the thumbnail)
3. delete the work folder

`finalizeVideo()` as the caller does not need to know those details — it only
needs to know whether it succeeded; the error message is already emitted
inside.

### 6. `modules/core/System.php`

**Class:** `System` — queue management, monitoring, rate limiting.

Key method — `forceStopQueue(int $id, string $task_type): bool`:
- **Inline PID kill** — reads PID file from `/tmp/meel_pids/` and sends `SIGTERM` → `SIGKILL` directly (no `Transcoder.php` dependency, avoiding output-before-headers issues in the admin panel)
- Deletes the queue record from `upload_queue` or `transcode_queue`
- Returns `true` on success, `false` on failure

#### PID identity verification (`killByPidFile`)

PID files can be **stale**: once the process is gone, the OS recycles that PID
number for something else. Killing without verification means the admin panel
could kill a process it has **nothing to do with**. So the PID's cmdline is
checked first (`ffmpeg`, `ffprobe`, `yt-dlp`, `youtube-dl`, `setsid`, `sh`).

Two failure conditions are deliberately treated differently:

| Condition | Behaviour | Why |
|---|---|---|
| `/proc` available, cmdline doesn't match | **fail-closed** (refuse to kill) | The PID was most likely recycled — this is the case being protected |
| `/proc` unavailable (platform without procfs, or `hidepid`) | **fail-open** (kill anyway) + `error_log` | Nothing can be proven; refusing would orphan ffmpeg forever |

When the PID is a *process group leader*, the kill is aimed at `-PID` so the
whole ffmpeg child tree dies with it. `kill -- -PID` uses `--` so a negative PID
isn't parsed as an option.

#### Queue records are NOT deleted when the process survives

`forceStopQueue()` only deletes the queue record **when there is no live
process left to stop**. If a PID file exists but the kill was refused, the
record is **kept** — otherwise the process becomes a permanent orphan with no
trace in the DB and can never be stopped from the UI.

The two cases are distinguished via `TranscoderBase::hadPidFile()`, which
**must be called before `killByPidFile()`** because that function removes the
PID file at the end (on success and on failure alike):

| Condition | Result |
|---|---|
| No PID file (job finished / never started) | Record deleted — the queue must not jam |
| PID file present, kill refused | Record kept, `error_log`, `return false` |

### 7. `modules/core/activity_logger.php`

Activity logging & IP Banning:
- `get_real_ip()` — Anti-Cloudflare masking
- `validate_and_format_ip()` — Normalize IP
- `get_access_method()` — Direct/Proxy/Cloudflare
- `get_connection_protocol()` — IPv4 vs IPv6 detection
- `log_activity(...)` — INSERT INTO activity_log (audit trail)

**Features:**
- Guest auto-registration with `ON DUPLICATE KEY UPDATE`
- Session kick detection (last_session_id mismatch)
- Device & page detection ("Browsing Music Library", "Watching: ..., "Listening: ...")
- Stream.php throttling (avoids DB query on every range request)
- IP ban check with admin bypass
- IPv4-mapped IPv6 support (`::ffff:192.168.x.x`)

### 8. `modules/core/helpers/` (global utilities)

`helpers.php` is now a shim that requires `helpers/main.php` + `modules/auth/loader.php`.
Functions are wrapped in `function_exists()` guard and split across per-domain subfolders:
- `resolve_binary(array $candidates): string` — Binary path discovery (with MEEL_*_PATH constant override)
- `base_url(string $path = ''): string` — Dynamic base URL (fallback via meel_base_url_path(), see base_url.php)
- `detectProtocol(): string` — HTTPS detection with Cloudflare support
- `time_ago($timestamp)` — Relative time (ID locale)
- `format_bytes($bytes)` — Human-readable file size
- `music_thumbnail_url($thumbnail)` — Thumbnail path resolver
- `video_thumbnail_sm_name(?string): string` — Derives the 256px variant name from a thumbnail name
- `video_thumbnail_sm(?string): string` — Same as above, but returns the name only when the file really exists
- `meel_is_default_thumbnail(string $name): bool` — True when the name is `default_thumb.jpg`/`default_thumb.webp` (case-insensitive, path-safe)
- `meel_default_thumbnail_name(): string` — Name of the fallback file that gets persisted (`default_thumb.webp`)
- `meel_default_thumbnail_asset(): string` — Absolute path of the packaged fallback source (`assets/img/video0.webp`)
- `meel_default_thumbnail_path(string $module = 'video'): string` — Absolute path of the fallback inside the module storage
- `meel_ensure_default_thumbnail(string $module = 'video'): bool` — Seeds the fallback into storage when missing (idempotent, never overwrites a valid file)
- `meel_resolve_fallback_thumbnail(string $module = 'video'): string` — Fallback name only when the file really exists, otherwise an empty string
- `get_user_usage($username)` — User drive usage
- `get_user_role(mysqli $conn, int $user_id): string` — Role with 3-level cache
- `invalidate_user_role_cache()` — Force refresh role cache
- `get_csrf_token()` — Get CSRF token
- `verify_csrf_token($token = null)` — Verify CSRF
- `check_disk_space(int $required, string $path)` — Disk capacity check
- `require_disk_space(...)` — Pre-flight disk guard
- `dir_size(string $path, int $cache_ttl = 300): float` — Cached directory size
- `get_audio_mime_type(string $ext): string` — MIME type resolver
- `get_audio_format_label(string $ext): string` — Format label
- `get_audio_format_description(string $ext): string`
- `log_drive_operation(...)` — Drive audit trail
- `meel_validate_text_upload(string $path, int $max_bytes = 2097152): bool` — Uploaded text file guard

#### Uploaded text file validation

Lyrics (`.lrc`, `.txt`) and subtitles (`.vtt`, `.srt`) accept the same kind of
file: plain text, at most 2 MB, no NUL byte and no PHP tag. That rule used to
be written twice — once in `helpers/lyrics.php`, once in `helpers/subtitle.php`
— with byte-for-byte identical bodies. Two copies of a security rule means one
of them can drift while the other has already been tightened.

`meel_validate_text_upload()` in `modules/core/helpers/text_upload.php` now
holds the rule. `validate_lyrics_file()` and `validate_subtitle_file()` are
thin wrappers over it, so every existing caller keeps working unchanged.
`helpers/main.php` loads the new file before both of them.
`TextUploadValidationTest` pins that the wrappers and the shared rule agree.

#### Storage helper entry point

`modules/core/helpers/storage.php` deliberately still exists even though its
own body is nearly empty: `main.php` loads it in a single line, and almost 50
files outside tests/ call its functions. Splitting that entry point is far
riskier than the benefit it would bring.

Its contents are already split per domain, following this folder's
convention:

| File | Contents | Functions |
|---|---|---:|
| `storage_paths.php` | base path, thumbnail, PID, mount guard | 14 |
| `storage_disk.php` | disk capacity, cache file, audit log | 8 |
| `storage_xsendfile.php` | detection & X-Sendfile header | 11 |
| `storage_stream.php` | cache validator + media serving | 9 |

The `require` order must not be shuffled, because it follows the dependency
direction: `paths` → `disk` → `xsendfile` → `stream`. PHP defers function
definitions until a file has been read completely, so the order only matters
for load-time side effects — the only one being the `MEEL_HDD_CHECKED` block
in `storage_paths.php`. Every definition stays wrapped in
`function_exists()`, so the file is safe to load more than once.

#### Data export helpers (CSV, JSON, SpreadsheetML)

`admin/activity_log.php` used to have two export blocks and six identical
row-mapping definitions in total: the SpreadsheetML preamble, the `$xls_cell`
closure, the upload-queue header, and the six-column upload-queue row
mapping. The consequence was not just long files — change one column and
five other places have to change with it, and nothing tells you when you
forget. The CSV export could silently end up with different columns than the
JSON export.

What `modules/core/helpers/export.php` collects is the shape, not the data:
each dataset's column list stays defined in the page that uses it, because
that is data domain, not utility.

Two semantic differences that must be preserved:

- `meel_export_values()` uses `??` for columns that declare a `default` — a
  missing key **and** a `null` value both produce the default. Columns
  without a `default` pass `null` through unchanged.
- `meel_export_map()` reads the raw value for `int?` columns instead of the
  `??` result. Applying the `default` first turns `null` into `''` and then
  into `0`: JSON that used to report `"user_id": null` suddenly reports
  `"user_id": 0`. Null means "unknown", 0 means "user 0".

#### Video thumbnail naming convention

These rules live in `Uploader.php` and are reused wherever a variant name must
be derived:

| Kind | Name pattern | Source |
|---|---|---|
| Main thumbnail | `{folder_name}_thumb.webp` | `Uploader.php` |
| 256px variant (sm) | `{folder_name}_thumb_sm.webp` | `Uploader.php` |
| Default (fallback) | `default_thumb.webp` / `default_thumb.jpg` | seeded by the installer + at runtime, never deleted |

Three things that are easy to get wrong:

1. **`folder_name`, not `clean_name`.** `folder_name` comes from
   `meel_allocate_unique_dir()` and is therefore guaranteed unique;
   `clean_name` (from `getRomajiName()`) can collide between videos. If
   thumbnails were derived from `clean_name`, two videos with the same title
   would overwrite each other's thumbnail file.
2. **The `_sm` variant is deliberately NOT stored in the DB.** Only
   `video.thumbnail` is persisted; the `_sm` variant's existence is probed via
   `is_file()`. The admin "Check Database Sync" scan therefore uses the same
   exemption so the variant is never mistaken for junk.
3. **`default_thumb.*` is never deleted.** Every deletion path (thumbnail
   replacement in `admin/edit-video.php`, media deletion in `fun-manage.php`,
   and rollback in `Uploader.php`) checks `meel_is_default_thumbnail()` first.
   Deleting the default thumbnail would break the image fallback entirely.

#### A fallback thumbnail that actually exists

The name `default_thumb.webp` is only useful when the file itself exists in
storage. The configured video storage never contained that file, so a video
whose thumbnail could not be produced stored a reference to a file that was not
there — and the fallback image never rendered.

The fallback file is now seeded into `video/upload/thumbnail/default_thumb.webp`
from `assets/img/video0.webp` (a 1280x720 WebP that is already used as the Open
Graph fallback on the watch page):

- **At install time**, `lib/install/storage.sh` copies it into the video
  thumbnail directory. The copy goes through a temporary file in the
  destination directory followed by `mv`, so the rename is atomic and an
  interrupted install never leaves a half-written file. An existing file is
  never overwritten.
- **At runtime**, `meel_ensure_default_thumbnail()` does the same lazily, and
  only when the file is not there yet.

`meel_resolve_fallback_thumbnail()` returns the name `default_thumb.webp` only
when that file really exists and is valid; otherwise it returns an empty
string. So when a thumbnail cannot be produced, the **thumbnail name is stored
empty** — instead of pointing at an absent file — and the display layer renders
the packaged placeholder for an empty name.

The small-variant (`_sm`) rule is unchanged: only `video.thumbnail` is
persisted to the database, and the existence of the `_sm` variant is probed via
`is_file()`.

### 9. `modules/core/CommentRenderer.php`

**Functions:** `render_comments()` — nested comment rendering with 2 themes (video/music); `comment_preview()` — latest comment preview for the comment header.

### 10. `modules/core/GarbageCollector.php`

**Class:** `GarbageCollector` (static methods) — auto-cleanup:
- Temp files in RAM disk (`/dev/shm/meel/*`) and project `temp/`
- Guest accounts (>2 hours inactive) with throttle (1x/hour)
- Abandoned multiplayer chess rooms via `cleanChessRooms()` (throttle 1x/hour):
  - Stale lobby: `black_joined = 0` and created >24 hours ago
  - Abandoned mid-game: started, **no terminal event** (`resign`/`draw_accept`/`disconnect`/`game_over`) and no activity for >7 days (moves history removed too)
  - **Finished games are never deleted** — their history is preserved
- Expired rate limit cache via `RateLimiter::cleanup()`
- Deferred deletion queue (`temp/pending_delete.json`) via
  `cleanPendingFileDeletions()` (throttle 1x/5 minutes, entry TTL 30 minutes)
- Timeboxed execution (max 3 seconds)
- Static `removeFile()`/`removeDirectory()` helpers with proactive `is_writable()`
  guards — subtrees owned by other users (e.g. `temp/cache/` owned by another
  process) are skipped with an error log instead of a PHP warning

#### Media cache TTLs (`cleanCacheDirectory()`)

Each cache prefix has its own TTL; files **still within** their TTL are
protected (never deleted):

| Prefix | TTL | Source |
|---|:---:|---|
| `media_stats_` | 30 seconds | `media.php` |
| `admin_orphans` | 120 seconds | `admin_data.php` |
| `dirsize_` | 300 seconds | `storage.php` |
| `server_stats_info` | 300 seconds | `System.php` |
| `xsendfile_roots` | 86400 seconds | `storage.php` |
| `.tmp.<epoch>.<hash>` | 300 seconds | orphaned temp |

Files with an **unknown prefix** are deleted once older than 1 day (86400 seconds).

> **Why the fallback uses a `$prefixMatched` flag instead of `isset($ttlMap)`?**
> The old code read `if (!$expired && !isset($ttlMap))`. `$ttlMap` is a local
> array that is **always** assigned before the loop, so `isset($ttlMap)` was
> always `true` and the fallback became dead code — unknown-prefix files were
> never deleted and `temp/cache/` grew without bound. The flag now records
> "did any prefix match" explicitly, so the fallback actually runs.

**How the TTL is actually measured.** The cache families do not agree on a
time key: `media_stats_` and `server_stats_info` write `ts`, `dirsize_` and
`xsendfile_roots` write `time`, `admin_orphans` writes `checked_at`. The keys
are therefore looked up in that order, and a file with none of them falls back
to its modification time so nothing hangs around forever.

> **A shortcut that silently broke the whole table.** The expiry check used to
> read `meel_read_cache_file($path, 0, [], '')`, and that helper returns `null`
> outright when the TTL is `0` — which meant "not expired" was read as
> "expired". Every file with a known prefix was therefore deleted on every
> sweep, including one that had just been written. The cache never took
> effect: the statistics, the directory sizes and the xsendfile root list were
> recomputed on every request. The call is gone, and the key lookup that was
> written as its fallback — and never reached — is now the only path.

**Where the cache lives.** The collector resolves the directory through
`meel_media_cache_dir()`, the same helper the application uses. It used to
have its own copy that only looked at the `MEEL_MEDIA_CACHE_DIR` constant and
ignored the environment variable of the same name, so a deployment that
configured the cache through the environment had the application writing to
one directory and the sweeper cleaning another.

#### Orphan cleaner safety guards (`controllers/admin/admin_actions.php`)

The orphan list comes from a 10-minute cache, so it is **not trusted blindly**.
Before deleting anything, entries are re-verified against the DB, with two
exclusions:
- `*_sm.*` thumbnail variants (never stored in the DB, only checked via `is_file()`)
- files that turn out to still be registered in the DB

#### `users` AUTO_INCREMENT is deliberately NOT reset

After guests are deleted, `ALTER TABLE users AUTO_INCREMENT = MAX(id)+1` was
historically used to "tidy up" numbering. This was **removed** because
`auth/auth.php` validates `$_SESSION['user_id']` straight against the `users`
table: a recycled id means a session belonging to user A can silently become
user B. Ids now grow monotonically, and
`GarbageCollector::resetGuestsAutoIncrement()` (method name kept for history)
only calls `cleanGuests()`.

### 11. `modules/auth/RateLimiter.php`

File-based rate limiter with `flock()` safety. Role-based limits (admin = unlimited, member = 2x).

| Endpoint | Max/Window | Notes |
|---|:---:|---|
| `like` | 30/min | HTMX 429 HTML response |
| `comment` | 10/min | Flash message redirect |
| `upload` | 3/hour | — |
| `transcode` | 5/hour | — |
| `auto_metadata` | 5/hour | CPU-intensive (ffprobe + ffmpeg) |
| `register` | 5/hour | **Per-IP** bucket, only successful inserts counted, loopback exempt |
| `api` | 60/min | Generic fallback |

The rate limiter's fail-closed behavior is documented in the **[Security Guide](security.md#api-rate-limiting)**.

The `transcode` endpoint is checked **before** the coin spend and heavy work start (order in `transcode.php`: rate-limit → validation → spend); admins pass without a limit (delegated to the internal `RateLimiter`).

### 12. `modules/exceptions/`

Three typed exception classes extending `\RuntimeException`:

| Class | Description | Extra Methods |
|---|---|---|
| `ProcessException` | External process failure (FFmpeg, yt-dlp) | `getCommand()`, `getExitCode()`, `getOutput()` |
| `DownloadException` | URL download failure | `getUrl()`, `getStage()` (validation/metadata/download) |
| `TranscodeException` | FFmpeg transcoding failure | `getInput()`, `getOutput()`, `getFfmpegLog()` |

### 13. `modules/transcoder/FfmpegUtils.php` (Trait)

Used by `Uploader`, `TranscoderBase`, and the `modules/transcoder/` services:

```php
trait FfmpegUtils {
    protected function resolveBinary(array $candidates): string;
    protected function probeDuration(string $file): int;
    protected function generateSpriteAndVTT(string $video, string $work_folder): void;

    // Filesystem helpers — no @ suppression (see Filesystem Safety Convention)
    protected function ensureDir(string $dir, int $perms = 0755): bool;
    protected function removeFile(string $path): void;
    protected function removeDir(string $dir): void;
    protected function moveFile(string $src, string $dst): bool;  // Cross-device safe (RAM → HDD)
}
```

> Note: `cleanupDir()` (alias of `removeDir()`) has been **removed** — it had no
> callers anywhere in the project; use `removeDir()` directly.

The `moveFile()` helper compares `stat()` device IDs before attempting
`rename()`: moving from the RAM disk (`/dev/shm`) to the USB HDD is the *normal*
cross-device case, so the expected `EXDEV` failure is skipped entirely and the
copy+unlink fallback runs without emitting a misleading warning.

### 14. `modules/core/japanese.php`

Japanese text processing:

```php
function getRomajiName(string $text): string;           // Kana → Romaji for filenames
function analyzeJapaneseText(string $text): array;       // MeCab analysis → [romaji, english]
function getMecabPath(): string;                         // MeCab binary resolver
```

Uses MeCab + PHP `Transliterator` (`intl` extension). Custom kana-to-romaji mapping for better accuracy.

### 15. `modules/core/bootstrap.php`

Centralized bootstrap for all entry points:
- Auto-detect `MEEL_ENV` (development/production/maintenance)
- Configures error reporting and logging per environment
- Sets `MEEL_BASE_URL` constant
- Default timezone (Asia/Jakarta)

#### The application clock

The timezone is set **unconditionally** — `date_default_timezone_set()` runs
whatever `php.ini` says. It used to be guarded by `if (!ini_get('date.timezone'))`,
but PHP's default for that directive is "UTC", so `ini_get()` always returned
"UTC" and the guard never fired. The result was a clock that differed by SAPI:
the CLI ran in UTC while Apache ran in Asia/Jakarta.

That matters because MySQL converts `TIMESTAMP` columns using the **session**
`time_zone` when it reads them. A value written as a PHP wall-clock string and
read back as a MySQL wall-clock string therefore crossed a seven-hour
displacement whenever the two sides disagreed. The symptoms were a MEeLCoin
countdown that jumped back to five hours on every refresh, and an "online"
indicator in the admin panel that disagreed with reality.

Two rules keep the clock single:

| Rule | Where |
|---|---|
| PHP always runs in the application timezone (`MEEL_TIMEZONE`, default `Asia/Jakarta`) | `modules/core/bootstrap.php` |
| MySQL's session `time_zone` is aligned with PHP's offset on every connection | `auth/config.php` |

With both in place, a timestamp written by PHP and read back by MySQL is the
same instant, and code that compares a database column with PHP's clock
(`strtotime($row['last_activity'])`) is correct. `DateTimeSourceTest` holds
both rules in place, and keeps an explicit inventory of the files that
deliberately mix the database clock with PHP's.

### 15a. `modules/core/base_url.php`

Centralized **base URL computation** — the single source of truth for the project's base URL path (relative to `DOCUMENT_ROOT`):

```php
function meel_base_url_path(): string;   // Project root relative to DOCUMENT_ROOT (e.g. "/MEeL")
```

Used by `bootstrap.php` (`MEEL_BASE_URL` fallback), `auth/config.php`, `auth/config.example.php`, and the `base_url()` fallback in `helpers.php`. Computed from this file's location (`dirname(__DIR__, 2)`) rather than `dirname(SCRIPT_NAME)` — consistent for all pages in subdirectories (admin/, video/, etc.).

### 15b. Error Pages (`err/`)

Error handling is centralized in one dynamic page `err/index.php` — content & theme adapt to the error source:

| File | Purpose |
|---|---|
| `err/index.php` | Unified dynamic error page — invoked via `?code=...` |
| `err/offline.php` | PWA offline page (service worker fallback) — must be kept |

**`err/index.php` parameters:**

| Param | Values | Effect |
|---|---|---|
| `code` | `denied` / `not_found` / `banned` / `revoked` / `maintance` | Error type + HTTP status (403 / 404 / 403 / 401 / 503). Default `not_found` |
| `reason` | text | Extra reason line (used by IP-ban redirect) |

**Source adaptation:** the origin module is detected from `HTTP_REFERER` (video/music/books/drive/admin/profile) → accent color & source label change automatically. Detection goes through `meel_same_origin_referer()`, so a referer from another host is ignored.

**The "Back" target on this page** is always the home page (`index.php`) — an error page needs one reliable way out, not another page that might be broken too.

> The `?back=` parameter used to be listed here but was never implemented. It is
> deliberately not added: a query parameter that overrides a redirect target is
> an open redirect hole unless it is validated.

### 15c. Keyboard Shortcuts

Keyboard shortcuts are implemented in JavaScript and guarded by `assets/js/shared/keyboard.js` (`meelKeyShortcutIgnored()`) — prevents shortcuts from firing when typing in inputs, holding modifier keys (Ctrl/Alt/Meta), or on key repeat.

**Video Watch (`assets/js/video/watch/`):**

When Auto Next switches videos, the target thumbnail covers the previous video
frame until the thumbnail has loaded and the new video starts playing. If the
thumbnail fails to load, the cover is removed once the new playback starts.

| Key | Action | Source |
|-----|--------|--------|
| `0–9` | Jump to 0–90% duration | Plyr default |
| `Space / K` | Play / Pause | Plyr default |
| `←` / `→` | Seek backward / forward | Plyr default |
| `↑` / `↓` | Volume up / down | Plyr default |
| `M` | Mute / Unmute | Plyr default |
| `F` | Fullscreen | Plyr default |
| `C` | Toggle captions | Plyr default |
| `L` | Toggle loop | `misc.js` |
| `A` | Toggle auto-next | `misc.js` |
| `S` | Toggle AI Upscale | `misc.js` → `toggleUpscale()` in `upscaler.js` |
| `B` | Toggle ambient glow | `misc.js` → `toggleGlow()` in `player-events.js` |
| `N` | Skip to next video | `mini-player.js` |
| `I` | Toggle mini player | `mini-player.js` |

> **Locked while the resume modal is open.** While the "Lanjutkan Sesi?" modal is
> visible, `meelResumeModalActive` is `true` and every shortcut above is disabled
> (except `Esc`), so the video cannot be controlled behind the dialog. `←` / `→`
> move the selection following button position — **← Lanjut**, **→ Ulang**;
> `Home` / `End` jump to the first/last choice; `Enter` or `Space` runs the
> highlighted choice. Enforced by a `window` listener in the **capture** phase in
> `assets/js/shared/resume-modal.js`, which pre-empts Plyr (`window` bubble) and
> `mini-player.js` (`window` capture).

Icon/HTMX troubleshooting is documented in the **[Troubleshooting Guide](troubleshooting.md#htmxajax-issues)**.

**Music Watch (`assets/js/music/watch/`):**

| Key | Action | Source |
|-----|--------|--------|
| `0–9` | Jump to 0–90% duration | Plyr default |
| `Space / K` | Play / Pause | Plyr default |
| `←` / `→` | Seek backward / forward | Plyr default |
| `↑` / `↓` | Volume up / down | Plyr default |
| `M` | Mute / Unmute | Plyr default |
| `L` | Toggle loop | `misc.js` |
| `E` | Toggle equalizer | `misc.js` |
| `V` | Toggle visualizer | `misc.js` |
| `I` | Go back to library / mini player | `misc.js` |

### 16. `modules/media/SearchEngine.php`

**Class:** `SearchEngine` — FULLTEXT search engine (video, music, books) with query sanitizer:

```php
class SearchEngine {
    public const VIDEO_LIMIT    = 20;
    public const MUSIC_LIMIT    = 20;
    public const MIN_SEARCH_QUERY = 3;   // Short queries (< 3) are ignored
    public const MAX_SEARCH_QUERY = 255; // Maximum query length

    public function __construct(mysqli $db_connection);
    public function parseParams(): array;                    // q (sanitized), offset, etc.
    public static function sanitizeQuery(string $q): string; // FULLTEXT-safe: strip bare operators, balance quotes, strip leading asterisks from tokens
    public function searchVideo(array $params): array;
    public function searchMusic(array $params): array;
    public static function clearCache(): void;
}
```

**Key behaviors:**
- `sanitizeQuery()` is **public static** — shared by every search entry point so
  the FULLTEXT syntax is always valid (no `mysqli_sql_exception` on malformed input).
- `parseParams()` reads `$_GET['search']` + `$_GET['offset']`; offset is included
  in the **cache key**, so pagination never serves a stale page.
- `searchVideo()` / `searchMusic()` always compute the **total** — even for an
  empty result set — so `hasMore` and the pagination metadata are trustworthy
  (fixes the bogus "1/1 → 2/1" progress display).
- `MIN_SEARCH_QUERY = 3` — shorter queries are ignored (index efficiency)

### 17. `modules/autoload.php`

Class-map autoloader via `spl_autoload_register()`. Auto-loads 19 classes from `modules/core/`, `modules/media/`, `modules/transcoder/`, `modules/auth/`, `drive/`, etc.

### 18. WatchController (`controllers/api/WatchController.php`)

```php
class VideoWatchController { public function getViewData(): array; }
class MusicWatchController { public function getViewData(): array; public function requireMedia(): void; }
```

### 19. Migration System (`database/migrate.php`)

The migration system is **idempotent** — safe to run multiple times. The `db_version` table tracks which migrations have been applied (one row per version; each version runs exactly once).

> ⚠️ **Read this first if you have seen a different migration number.**
>
> Numbers **v1–v15 are the old history**, which was *redunized* on 17 Sep 2026
> and is now consolidated into **v1** — v13 (MEeLCoin), v14 (`view_logs`
> indexes) and v15 (the `user_notifications` table) are all covered by it.
> Numbers **from v2 up were recounted from zero** after the reset, and the
> `db_version` rows were cleaned to `{1..5}`; the loop only runs versions
> `> MAX(db_version)`.
>
> So if you find docs or code mentioning "Migration v9" or "v15" as an
> **active version**, that is a legacy number — not a bug.

**v1 — schema consolidation (result of redunizing legacy v1–v15)**

| What v1 Syncs | Detail |
|---|---|
| FULLTEXT indexes | `video`, `music`, `books` search |
| Performance indexes | `upload_date` on video, music, books, drive_files |
| Foreign keys | `upload_queue`, `transcode_queue`, `drive_files` → `users.id` |
| title type | `VARCHAR(255)` → `TEXT` (video, music, books) |
| activity_log table | Audit trail for user actions |
| UNIQUE KEY | `users.username` (dedup guest accounts) |
| Role column | `varchar(20)` — supports admin, member, user, guest |
| MFA columns | `mfa_secret`, `mfa_backup_codes`, `mfa_enabled` |
| Comments indexes | Composite `(video_id, created_at)` & `(music_id, created_at)` |
| Interactions unique keys | Split into `(user_id, video_id)` & `(user_id, music_id)` |
| MEeLCoin system | `meelcoin` + `meelcoin_last_refill` columns, `site_settings`, `meelcoin_log` tables |
| view_logs indexes | `(video_id)`, `(music_id)` — accelerates `syncViewsFromLogs` |
| user_notifications | Notification system for likes, replies, MEeLCoin, admin chat |

**v2 — MEeLCoin state normalization**

| What v2 Syncs | Detail |
|---|---|
| MEeLCoin upload costs | `meelcoin_upload_cost` & `meelcoin_advanced_cost` normalized to a minimum of `1` (a cost of `0` makes `spend()` deduct nothing) |

**v3 — hot-query indexes + comment FK**

| What v3 Syncs | Detail |
|---|---|
| `activity_log` | `(created_at)`, `(user_id, created_at)`, `(action, created_at)` — admin feed (time-ordered), per-user & per-action filters |
| `upload_queue` | `(status, created_at)` (status polling), `(user_id, media_type, id)` (per-user/media queue listing) |
| `transcode_queue` | `(status)` (polling), `(created_at)` (history) |
| `interactions` | `(video_id, type)`, `(music_id, type)` — like/dislike counts per media |
| `users` | `(role, is_active, last_activity)` (admin listing + idle detection), `(last_activity)` |
| FK `comments.video_id → video.id` | `ON DELETE CASCADE`; orphan rows are cleaned up before the FK is added |
| Dropped redundant indexes | `site_settings.idx_setting_key`, `view_logs.idx_vl_user_video` (duplicates of UNIQUE/PRIMARY) |

**v4 — notification coalescing index**

| What v4 Syncs | Detail |
|---|---|
| `user_notifications` | `idx_un_user_type_created (user_id, type, created_at)` — supports the `like` coalescing lookup and doubles as a covering index for retention pruning. Without it `isCoalesced()` scans every notification row of that user on each like press |

**v5 — `interactions` foreign keys**

| What v5 Syncs | Detail |
|---|---|
| Orphan cleanup | `interactions` rows whose `user_id`/`video_id`/`music_id` no longer exist are deleted first |
| FK `interactions.user_id → users.id` | `ON DELETE CASCADE` |
| FK `interactions.video_id → video.id` | `ON DELETE CASCADE` |
| FK `interactions.music_id → music.id` | `ON DELETE CASCADE` |

**v6 — record MEeLCoin cost in the queues (basis for refunds)**

| What v6 Syncs | Detail |
|---|---|
| `upload_queue` / `transcode_queue` | Columns `coin_cost` (the MEeLCoin actually deducted when the job was created) and `coin_refunded` (0/1, prevents double refunds) |
| Sweeper indexes | `idx_uq_status_created`, `idx_tq_status_created` for finding stuck rows |

> **Why the cost must be stored rather than recomputed?** If the sweeper
> recomputed it from `site_settings`, and an admin changed the price after a
> user uploaded, the refunded amount would be off — the user would get less

The refund itself is one transaction: the queue row is locked with
`FOR UPDATE`, `MeelCoin::refund()` runs, and only then is `coin_refunded`
set to 1. Any failed step rolls the whole thing back, so a user can never
end up with the coin back but the row unmarked, or the row marked without
the coin coming back. `refundQueueRow()` holds the transaction; the lock
and the mark are separate helpers so the sequence stays readable.
> or more than they paid. `coin_cost` records **the amount at transaction
> time**, so the result is always correct.

Migration notes:

- FK installation uses an **existence check** via `information_schema` (`meel_mig_add_fk`) — rejects duplicate FKs, whether same-named or another FK on the same column under a different constraint name.
- The FULLTEXT + `idx_*_upload_date` entries remain in **v1 in addition to** `schema.sql` — idempotent (`has_index`) and supporting old databases that never imported the latest schema; fresh installs only need to import `schema.sql`.

> Fresh installs use `database/schema.sql` (import directly). The migration is for **existing databases** to sync to the latest schema.

> 💡 **Rhythm module (MEeL!Mania) does NOT use the main migration system.** The
> `rooms`, `moves`, `arcade_song`, & `arcade_score` tables come from
> `arcade/schema.sql` + `arcade/migrate.php` (separate extension —
> see [Arcade Collection](#21a-arcade-extension-arcade)).

### 20. MFA System

Multi-Factor Authentication (TOTP) protects user accounts:

| File | Function |
|---|---|
| `auth/mfa_setup.php` | MFA Setup — generate secret, scan QR/barcode, verify TOTP, backup codes |
| `auth/mfa_verify.php` | TOTP verification after login — rate limit 10 failed attempts, lock 5 minutes |
| `admin/mfa_reset.php` | Admin reset MFA for users who lost Authenticator access |
| `controllers/system/mfa.php` | Backend controller — AJAX verify, regenerate backup codes, email backup |

**Flow:** `login.php` → check `mfa_enabled` → redirect `mfa_verify.php` → valid TOTP → set full session

**Helper functions** (in `modules/auth/helpers/mfa.php`):
```php
function generate_mfa_secret(): string;      // Base32 random secret
function generate_totp(string $secret): string;// TOTP 6-digit code
function verify_totp(string $secret, string $code): bool; // Verify with window ±1
function generate_backup_codes(): array;      // 8 backup codes (6 digits, password_hash/bcrypt)
function verify_backup_code(string $stored, string $code): array; // Verify + consume code
```

### 21. Chess (`arcade/chess/`) — Arcade Extension

> ⚠️ **Part of the arcade extension** — not included in MEeL-HUB core. The
> `arcade/` folder is installed separately. See [§21a](#21a-arcade-extension-arcade).

Chess module with three modes: **Lawan Teman** (local, 2 players on one device,
the board flips every move), **Lawan Komputer** (local AI), and **Multiplayer
LAN** (rooms + polling). UI terms are in Indonesian: Skak, Skakmat, Remis,
Menyerah, Riwayat Langkah, Promosi Bidak, Tingkat Kesulitan AI, Kode Room,
Tawarkan Remis, Putar Papan, Ulangi/Mulai Ulang, and Main Lagi. Bot mode has
five MEeL difficulty levels (Mudah, Sedang, Sulit, Ahli, Berbahaya/Extreme),
plus model-first **Stockfish Lite** and full **Stockfish** bots, and
**MEeL-Lens** provides game review with a local engine. Local/vs-AI games also
support undo (one ply in local games; human move + bot reply in vs-AI) and
resignation, saved history games can be exported as PGN, and two WASM-backed
upgrade levels (`expert-upgrade` 4s, `extreme-upgrade` 6s) run MEeL-Chess search
in a Web Worker. The difficulty UI lists the five standard levels first, then a
separate **Upgrade Mode** group with `Expert Upgrade` / `Extreme Upgrade`
with a note that both are stronger than their standard counterparts; head-to-head
relative gains are +417 for `expert-upgrade` vs `expert`, +374 for
`extreme-upgrade` vs `extreme`, and +280 for `expert-upgrade` vs JS `extreme`
(`h2h-20261225-extreme-vs-expert-upgrade`). The ~2500 target and
pre-optimization ~2476 summary (95% CI 2419–2540) remain unanchored/relative
caveats documented in the benchmark page rather than compact button labels.
Local and vs-AI games
also support browser-local history (max 50 games, redesigned overview/filter/bulk
UI), saved/resumed Game Review, **Belajar** feedback locked per game (both sides
in local games, human moves only vs AI, post-move classification only), and
automatic cache-first Stockfish WASM caching (first load from the local server,
then Cache Storage-first with local-server fallback) with pinned unpkg CDN
on-demand fallback only when the local asset is missing, a local name setup card before
**Lawan Teman** play with names shown on board strips/history, and clear history result
labels (bot/player or local name + color, draw reasons including stalemate
side/threefold/insufficient material); LAN/online games are not saved locally
and get no engine assistance. No new server database or API is used for these local
features; remote Full downloads contact the pinned unpkg CDN only after consent.

**Mode selection via URL** (`index.php`):

| URL | Mode |
|---|---|
| `index.php` | Lawan Teman (local, default) |
| `index.php?bot=easy` / `?bot=medium` / `?bot=hard` / `?bot=expert` / `?bot=extreme` | Lawan Komputer at Mudah/Sedang/Sulit/Ahli/Berbahaya difficulty; aliases `mudah`/`normal`/`sukar`/`ahli`/`master`/`berbahaya`/`ekstrem` are still accepted, unknown values fall back to `easy` |
| `index.php?lan` or `?lan=1` / `?lan=menu` | Multiplayer LAN menu (color picker); login required |
| `index.php?lan=CODE` | Open a room directly; existing participants resume with their original color, non-participants join as Black when the slot is open; login required |

The `lan` parameter takes precedence when combined with `bot`. Parsing happens
server-side in `controller/boot_config.php`; LAN requests without a login
session are redirected to login, and all LAN controllers still check session,
CSRF, room membership, and turn order.

| File | Function |
|---|---|
| `index.php` | 8×8 board markup with a–h/1–8 coordinates, player strips above and below the board (color name, role subtitle, captured pieces, material badge `+n`, turn highlight), status bar above the board (status badge + Kode Room chip `Room CODE · Putih/Hitam`), Riwayat Langkah in the right column with Mode Belajar card/panel directly below it on all screen sizes, online action card, inline navigation panel that becomes a hamburger drawer after the first move, model-first bot setup (**MEeL**/**Stockfish Lite**/**Stockfish**), **Main sebagai** (Putih/Hitam) + **Mulai** controls in bot mode, save-status line, header history button/badge, game-over review card (reason, coach, stats, Ulasan Permainan button), history/storage view, MEeL-Lens view, modals (promotion, color picker, game over), three mode buttons, load-last-game button, sound mute button; injects `window.MEEL_CHESS_BOOT` |
| `controller/boot_config.php` | URL parameter parser (`?bot`, `?lan`, `?lan=CODE`) + login-required flag |
| `assets/model-chess/meel-default/engine.js` | Default `ChessGame` facade under the model directory; injects `sounds` into eager rules/state and lazy-loads AI modules (`evaluation.js`, `search.js`, `ai.js`) through `loadAi()` |
| `assets/model-chess/meel-default/{constants,rules,state,evaluation,search,ai}.js` | Local MEeL-Chess modules: constants/Zobrist/PST/difficulty, rules/move generation/FEN/hash/termination/`executeMove`, state apply/undo, tapered evaluation, search (PVS, quiescence, TT, null-move, LMR, killer/history, SEE, deadlines, repetition), AI dispatch and `lastSearchInfo` (`level`, `depth`, `nodes`, `timeMs`, `scoreCp`, `scoreMate`, `ttHits`, `ttStores`, `nullCuts`, `lmrReductions`, `killerCuts`, `pvsSearches`, `pvsResearches`, `checkExtensions`); reliability fixes cover stalemate/checkmate/insufficient material in quiescence, legal-en-passant hashes, historical repetition seeding, and recursive deadline abort with state/TT rollback |
| `assets/js/opening-book.js` | 24-line, 8-ply opening book used by normal local/vs-AI play for all levels; benchmark, harnesses, and review engines supply their own openings or search directly |
| `assets/js/chess-db.js` | Browser-local IndexedDB `meel-chess` v1 stores (`games`, `reviews`, `settings`, `engineCache`), in-memory fallback when IndexedDB is unavailable, 50-game cap, history warning thresholds (40/45), game/review/settings/engine metadata helpers |
| `assets/js/last-game.js` | Browser-local `localStorage` snapshot (`meelChessLastGame`) of the most recent local/vs-AI game: validates and stores moves, mode, AI settings, local player names, board orientation, saved hint, locked Learn state, and terminal result (including stalemate side and resign winner); clears corrupted data; excludes LAN/online games |
| `assets/js/result-format.js` | Shared history outcome formatter: bot/player win by color in vs-AI using the stored human `playerColor` (legacy `aiColor` fallback), named local player win by color, draw reason labels (threefold repetition, no legal moves with side, insufficient material, 50-move rule, agreement), and `humanAccuracyForGame` restricting history accuracy to the human side in vs-AI; normalizes player names |
| `assets/js/history.js` | Redesigned history/storage view: summary cards (total games, completed reviews, vs-AI human-side average accuracy; local reviews excluded), mode/review-status filters, newest/oldest sort, saved game list with review status and vs-AI human-side accuracy, open saved game in MEeL-Lens, **Ekspor PGN** download per saved game, bulk selection and confirmed single/selected/all deletion, near-limit/full warnings, storage usage estimate |
| `assets/js/pgn.js` | PGN serializer for saved local/vs-AI game records: event/site/date/White/Black/Result headers, SAN movetext with move numbers, and safe `.pgn` filename helper |
| `assets/js/undo.js` | Undo depth resolver (1 ply for local; 1/2 plies for vs-AI depending on pending bot reply; blocked online/game-over) and replay-based board restore helper |
| `assets/js/learn.js` | Locked per-game live Belajar analysis: both sides in local games or human moves only vs AI; post-move classification indicator/explanation/accuracy/eval/best move; selectable model (Stockfish Lite default depth 8/180 ms, Stockfish Full depth 10/300 ms, or MEeL-Chess) with fallback chain; pause/resume on tab visibility, latest human move-pair enqueueing, in-memory review payload saved on game completion |
| `assets/js/meel-wasm.js` | Web Worker client for the MEeL-Chess WASM upgrade engine (`expert-upgrade` 4s, `extreme-upgrade` 6s) with init/search timeout, cancellation via worker termination, and fallback-friendly error handling |
| `assets/model-chess/meel-upgrade/` | Committed WASM upgrade runtime: Brotli `engine.wasm.br` (323,481 bytes / ~316 KiB with NNUE, 1 MiB WASM stack) loaded directly into `WebAssembly.instantiate` by the module worker; raw `.wasm`, Emscripten loader, C++ source, and build script are local/untracked build artifacts |
| `assets/js/engine-cache.js` | Browser-side engine resolution helper with no cache management UI: first Stockfish Lite/local Full load downloads worker+WASM from the local server and caches them automatically in Cache Storage; later loads are cache-first with local-server fallback when cache is empty, evicted, unavailable, or not writable (direct local loading when Cache Storage is unsupported); Full remote fallback stages verified decoded JS+WASM bytes internally in Cache Storage `meel-chess-engines-v1` without `Content-Encoding` after explicit consent (pinned unpkg CDN, 20s HEAD probe cache), verifies decoded size (Full `99,169,054` bytes) and SHA-256, disables Full when both local and remote sources fail |
| `assets/js/ui-select.js` | Progressive enhancement for native selects: accessible listbox/trigger, keyboard/ARIA support, preserves native select IDs and values |
| `assets/js/assets.js` | Single official Cburnett SVG piece set (12 pieces, CC BY-SA 3.0) used by the board, promotion modal, and captured pieces in player strips |
| `assets/js/audio.js` | WebAudio-synthesized wooden sounds with no external assets (option B): cached filtered noise bursts + sine body — move tock, layered capture knock, two castle tocks ~90 ms apart, two-note check chime, warm ascending promotion arpeggio, resolving descending game-over phrase; modest master gain, lazy AudioContext + resume on gesture, pitch jitter; API `muted`/`setMuted`/`toggleMuted`/`isMuted`, persisted in `localStorage` key `meelChessMuted` (`"1"`/`"0"`) |
| `assets/js/lens.js` | MEeL-Lens UI/session: builds position snapshots from move history, review board, move navigation, evaluation graph, classified move list, accuracy, coach card, progress/stop, Cepat/Seimbang/Mendalam presets, engine selection from the registry, saved review hydration/persistence and stored-game replay |
| `assets/js/lens-analysis.js` | Pure review functions: score/mate to win%, accuracy from win-loss, move classification (Brilian/Bagus/Tricky/Buku/Terbaik/Sangat Baik/Baik/Tidak Akurat/Kesalahan/Terlewat/Blunder, plus separate Terpaksa), shared SEE `detectSacrifice` (moved piece ≥3 pawns, net loss ≥2, optional opponent legal-move filter) returning `sacrifice`/`tricky` on `classifyMove`, per-color accuracy summary, and evaluation formatting |
| `assets/js/lens-engines.js` | Review engine registry (`stockfish` Stockfish Lite, `stockfish-full` Stockfish, `meel` MEeL-Chess) + adapters; Stockfish runs in a UCI Web Worker (automatic cache-first loading for Lite/local Full, verified staged remote fallback only when local Full is missing) with per-call options, MEeL-Chess uses `getBestMove()` on a replayed position; also used by Stockfish bots |
| `assets/model-chess/stockfish/` | Stockfish 19 Lite Single and full Single worker JS (bundled) + single-thread WASM for bots and MEeL-Lens, GPL-3.0; includes `Copying.txt` and `AUTHORS`; Lite `.wasm.br` is tracked, while full `.wasm.br` and raw `.wasm` files are gitignored/local optional (full Brotli exceeds the project upload limit) and Lite/local Full worker+WASM assets are cached automatically on first use and served cache-first with local-server fallback; Full falls back to unpkg CDN on-demand only when local is missing; `.htaccess` adds `application/wasm`, `Content-Encoding: br`, and maps `.wasm` requests to `.wasm.br` when the browser accepts Brotli |
| `assets/js/main.js` | Board rendering + coordinates, local **Lawan Teman** name setup overlay before play (names shown on player strips and saved), Pointer Events drag-and-drop (mouse + touch) with legal dots/rings, ghost, hover, 5 px threshold, shared `performMoveTo` execution, click & keyboard, board rotation via `viewToBoard()`, manual Putar Papan button, mode switching, URL boot, model-first bot setup, bot color choice (Putih/Hitam), Mulai button, AI move scheduling for both colors including async Stockfish with full→Lite→MEeL fallback and stale-search cancellation, automatic cache-first Stockfish loading / remote consent+progress, difficulty/color/model lock, undo (local/vs-AI) and resign (local/vs-AI/online) actions, multiplayer polling, Kode Room, Riwayat Langkah, player strips + captured pieces + material advantage, Belajar card below Riwayat Langkah in the right column on all screen sizes with Learn model selector (Stockfish Lite/Stockfish/MEeL-Chess), navigation drawer, online action card, game-over review card + MEeL-Lens opener, local game/review saving with 50-game limit and local player names, last-game `localStorage` snapshot and restore (moves, mode, AI settings, local names, orientation, result/side, finished overlay, locked Learn state), locked Belajar integration without pre-move suggestion highlights, history buttons/events, sound mute toggle, MEeL dialogs, promotion/color-picker/game-over modals |
| `assets/css/chess.css` | MEeL card/accent tokens, classic wood board theme via CSS variables, player strips above/below + status bar/Kode Room chip, slide-in navigation drawer + backdrop, legal dots/rings + drag hover target, drag ghost, piece animations, MEeL-Lens layout (board, graph, move list, toolbar), custom accessible select/listbox and history controls, learn panel/switch/post-move indicators, save status, redesigned history overview/filter/bulk/cache layout, responsive mobile layout without horizontal overflow, reduced-motion support |
| `controller/create_room.php` | Create new room, return room code |
| `controller/join_room.php` | Join room with code (uppercase normalization, joins as Black only when the slot is open) |
| `controller/get_move.php` | Fetch opponent's move + `opponent_online` flag (polling) |
| `controller/save_move.php` | Save move; validates login, participant, opponent joined, no terminal event, turn matching server color, and payload shape; stores sanitized data |
| `controller/check_room_status.php` | Check room membership + return `color` (`white`/`black`) and `joined` |
| `controller/game_action.php` | Resign / draw offer / accept / decline / `disconnect_win` / `game_over` (checkmate & stalemate) |
| `controller/chess_helpers.php` | Shared helpers: `chess_opponent_online()` (offline detection), terminal status, last move color |

**Local AI** (`engine.js` facade + `engine/` modules):

- **Mudah** (`easy`): one-ply evaluation; with a 25% chance it picks another move from the top 4 candidates within a 90 cp window of the best move.
- **Sedang** (`medium`): two-ply search with quiescence.
- **Sulit** (`hard`): iterative deepening up to depth 4 with a 900 ms time cap, depth 1–2 exempt from the deadline so they always finish, and quiescence; avoids threefold repetition at the root and inside the search.
- **Ahli** (`expert`): maximum depth 6 with an 1800 ms time cap, depth 1–2 exempt from the deadline; locally measured after the reliability pass: opening position reached depth 6 (~245 ms) and middlegame depth 6 (~1.2 s) within 1800 ms.
- **Berbahaya / Extreme** (`extreme`): maximum depth 8, 2600 ms soft cap, and check extension capped at 4 per line; existing levels keep their previous flags. Full model documentation: [MEeL-Chess Model](arcade/chess-ai.md).
- **Modular engine & search reliability:** `engine.js` is a thin facade over six modules; harnesses and benchmark loaders copy the whole `engine/` directory. Quiescence resolves checkmate/stalemate/insufficient material before stand-pat, searches check evasions at maximum capture depth with a separate 8-ply check-chain cap, hashes en passant only when a legal capture exists, seeds search repetition from full `positionHistory` Zobrist identities, and aborts recursive search on deadline without storing TT entries or replacing the last completed iteration's move/score while restoring game state.
- **MEeL upgrade modes:** `expert-upgrade` and `extreme-upgrade` keep the original Expert/Extreme JS levels unchanged while adding a C++-to-WASM SIMD search core in a dedicated Web Worker; budgets are 4000 ms and 6000 ms, with fallback to the old JS Expert/Extreme search if WASM fails. The WASM core uses integer SIMD NNUE dot products, fused incremental NNUE updates, bitboard pawn/handcrafted evaluation, and target-square SEE attacker generation; single-legal-move positions return immediately, and iterative deepening soft-stops after half the budget when the best move and score stabilize. The runtime uses a 1 MiB WASM stack to prevent deep-search stack overflows. A pre-optimization 144-game summary run (`merged`) measured `extreme-upgrade` at ~2476 Elo (95% CI 2419–2540) against Stockfish Lite anchors; the post-optimization head-to-head run `h2h-20261224-final` (96 replay-validated games, 24 shared openings with both colors) scored +417 Elo for `expert-upgrade` vs `expert` and +374 Elo for `extreme-upgrade` vs `extreme`, with 0 failures/traps. The follow-up 48-game run `h2h-20261225-extreme-vs-expert-upgrade` scored +280 Elo for `expert-upgrade` vs JS `extreme` (34W/12D/2L, 83.33%, 95% CI +191…+394, 0 failures/traps), supporting the UI's separate Upgrade Mode group placed after the standard levels, with `Expert Upgrade` / `Extreme Upgrade` button labels. Those head-to-head numbers are relative only; the ~3000 Stockfish-anchor target remains unmet and `expert-upgrade` (target ~2500) is still not directly anchored.
- **Stockfish Lite / Stockfish bots:** model-first selection exposes Easy–Expert for both Stockfish models using `UCI_LimitStrength true` with nominal `UCI_Elo` 1320/1600/1900/2400 and depth/movetime caps; Stockfish levels show no MEeL Elo ranges. Full Stockfish WASM stays out of Git, and Lite/local Full assets are downloaded from the local server on first use and cached automatically in Cache Storage, then loaded cache-first with local-server fallback; only when local Full is missing does it use the pinned remote CDN on-demand download after explicit consent, staging verified bytes internally in Cache Storage; if neither source is available its option is disabled and play falls back Stockfish Lite → MEeL. On load/search failure the bot also falls back full Stockfish → Stockfish Lite → MEeL, and history records `aiModelUsed` when it differs from the requested model. The opening book applies to all bot models.
- The AI is color-aware (`getBestMove(color)`) and always returns a legal move; in bot mode the player can choose White or Black via the setup card + **Mulai** button, playing as Black makes the AI (White) move first, and the AI strip is labelled **Lawan Komputer (AI - {Mudah/Sedang/Sulit/Ahli/Berbahaya})** according to the active difficulty.
- Every `getBestMove()` call populates `lastSearchInfo` (`level`, `depth`, `nodes`, `timeMs`, `scoreCp`, `scoreMate`, `ttHits`, `ttStores`, `nullCuts`, `lmrReductions`, `killerCuts`, `pvsSearches`, `pvsResearches`, `checkExtensions`) so the actual search depth, score, and pruning effectiveness can be verified; the harness checks `easy` = depth 1, `medium` = depth 2, and `hard`/`expert`/`extreme` still reach depth 2 when the deadline is exhausted (hard normal range 2..4, expert 2..6).
- Promotion validation in `executeMove()` rejects promotion types outside queen/rook/bishop/knight and rejects a promotion parameter on a non-promotion move.
- Measured on Node 22: the Sulit opening move takes ~110 ms, Sulit Kiwipete ~330 ms.

**Manual board rotation:** the **Putar Papan** button in the header flips the view orientation in every mode without changing internal board coordinates; clicks, keyboard input, drag-and-drop, move highlights, and LAN sync still use the correct board coordinates through `viewToBoard()`. In local mode the board still flips automatically after each move; the button adds manual rotation. Online orientation defaults to the player's color (Black at the bottom for Black) and resets when the game restarts; bot orientation follows the color being played (Black at the bottom when playing Black).

**Drag-and-drop & touch:** drag-and-drop uses Pointer Events for mouse and touch; the board/squares set `touch-action: none` and `user-select: none`. `pointerdown` on an own piece selects it and shows legal dots (`.is-legal`) / capture rings (`.is-capture`); a floating drag ghost follows the pointer after a 5 px movement threshold, the original piece is hidden, and a legal target gets a hover highlight. Dropping on a legal square runs through the shared `performMoveTo` path so the promotion modal, LAN save/polling, AI reply scheduling, and local auto-flip stay intact; an invalid drop clears selection and returns the piece; `pointercancel`/Escape/window blur cancels the drag. Drag is disabled during the AI turn, opponent's online turn, game over, or overlays (color picker/promotion/game over), and uses `viewToBoard()` so it is compatible with board rotation. Click-to-move and keyboard arrows + Enter/Space remain supported.

**Board accessibility:** cells are keyboard-navigable with the arrow keys +
Enter/Space and have ARIA labels; coordinates are drawn on the left and bottom
of the board only.

**Undo & resign (local / vs-AI):** **Urungkan** in the header removes exactly one ply in local games (auto-flip restored to the active side) and removes the human move plus bot reply in vs-AI games (or only the human move while the bot is thinking), cancelling AI timers/workers and never rescheduling a bot reply after undo. Undo is disabled after game over and hidden/disabled online. **Menyerah** is available in local, vs-AI, and online games from the action card; local/vs-AI resignation ends the game immediately with `status: "resign"` and the opponent as winner, while online resignation continues to notify the server.

**Layout & navigation drawer:** layout follows a chess.com-style hierarchy with MEeL identity (dark cards, red accent, wood board, Cburnett pieces, MEeL modals). The 8×8 board stays dominant with a–h / 1–8 coordinates on the left and bottom; player strips sit above and below the board (color name Putih/Hitam, role subtitle Pemain 1/Pemain 2, Anda, Lawan, or Lawan Komputer (AI - {level}), captured pieces, material advantage badge `+n`, active-turn highlight/dot) and swap positions with board orientation (manual rotation and local auto-flip) through `.board-area.is-flipped { flex-direction: column-reverse; }`. The status bar above the board shows a status badge (`Berlangsung`/`Online`/`Selesai`), a Kode Room chip (`Room CODE · Putih/Hitam`) when online, and turn text (`Giliran Putih`, `Giliran Anda (Putih)`, `Lawan Komputer (AI) sedang berpikir...`, `Menunggu lawan (Giliran Hitam)...`). Riwayat Langkah stays in the right column; the Mode Belajar card sits below Riwayat Langkah in the right column on both mobile and desktop; the action card (`Tawarkan Remis`/`Menyerah`) appears in the right column near history with Menyerah for active local/vs-AI games after at least one move, and both actions during an active joined online game with at least one move (the leave-room button stays in the Multiplayer panel). The navigation/settings panel (mode buttons and room panel) is inline before the first move; after the first move it collapses into a slide-in hamburger drawer opened from a header button, remains accessible after game over to switch mode/restart, and closes via X/backdrop/Escape; the Kode Room remains visible as a chip outside the drawer. The bot setup card (color, difficulty, Mulai) appears as an overlay above the board and is opened from bot mode or **Ulangi**. The header contains the sound mute button, Urungkan, Putar Papan, and Ulangi (Ulangi hidden in online mode as before). The action card shows Menyerah for local and vs-AI games after at least one move (Tawarkan Remis remains online-only). Responsive mobile layout with no horizontal overflow; footer `© 2026 MEeL Arcade · Arena Catur`.

**Captured-piece panel:** player strips above/below the board show captured pieces plus the material advantage badge. `game.captured.w` holds piece types captured **by White** (black pieces) and is rendered into `#captured-white` with black-piece SVGs; `game.captured.b` holds pieces captured **by Black** (white pieces) and is rendered into `#captured-black` with white-piece SVGs. White's material score = sum of values in `game.captured.w` and Black's = sum of values in `game.captured.b` (pawn=1, knight=3, bishop=3, rook=5, queen=9); the leading side shows a `+n` badge in its strip.

**Pieces & board:** the piece set uses the 12 official **Cburnett** SVGs
(Wikipedia/Lichess, `viewBox="0 0 45 45"`) with attribution in
`NOTICE`/`NOTICE-id`. The board uses a classic wood palette through CSS
variables (`--square-light: #F0D9B5`, `--square-dark: #B58863`,
`--board-frame: #3B2A1D`) with MEeL red/orange highlight accents.

**Cards & dialogs:** every card uses MEeL surface tokens (`#0D1017`, sub-panel
`#141820`, subtle border, red `#DC2626` accent). Confirmations and alerts use
`meelConfirm`/`meelAlert` (dark card with a red top border); special dialogs
(Kode Room, timer, strict modals) use a local helper with the same MEeL classes.

**Start & color choice (bot mode):** the setup card above the board (opened when choosing bot mode or pressing **Ulangi**) chooses the model first (**MEeL**, **Stockfish Lite**, **Stockfish**), then **Putih**/**Hitam**, difficulty, and **Mulai**. Choosing a model, color, or difficulty only changes the card selection; the active game behind it keeps running until **Mulai** is pressed, and the X/Escape closes the card without discarding the game. Playing Black flips the board (Black at the bottom), swaps the player strips, and lets the AI (White) make the first move. After the first move, controls for the running game stay locked until it ends, but **Ulangi** can always reopen the card to set up a new game; `?bot=...` boot still starts a MEeL game directly without the card.

**Difficulty lock:** during a bot game, the model buttons, Mudah/Sedang/Sulit/Ahli/Berbahaya
buttons, color choice, and Mulai button in the setup card are disabled after the first
move or while the AI is thinking, until the game ends. The card can be reopened
via **Ulangi** to set up a new game, and the new choices apply on **Mulai**.
Locked buttons use `disabled` + `aria-disabled`.

**Engine benchmark:** `tests/arcade/js/chess-match.harness.js` plays matches between engine versions (git ref or path; the current modular `engine/` directory is copied) with varied openings and alternating colors in fixed-time (Sulit 900 ms) or fixed-nodes (`nodeLimit`) mode, then reports W/D/L, score, Elo estimate, and a 95% margin. It is a manual tool and is not part of the unit suite.

**Sound & mute:** `assets/js/audio.js` uses option B with no external assets — all effects are synthesized with WebAudio from cached filtered noise bursts + a low sine body (not harsh retro oscillator tones): `playMove` soft wooden tock, `playCapture` heavier layered knock, `playCastle` two soft tocks ~90 ms apart, `playCheck` gentle two-note chime, `playPromotion` warm ascending arpeggio, `playGameOver` soft resolving descending phrase. Modest master gain, lazy `AudioContext` resumed on gesture, `try/catch` guards, and pitch jitter for natural variation. The header mute button (`#btn-sound-toggle`, `volume-2`/`volume-x` icon, `aria-pressed`, Indonesian title/aria-label) persists state in `localStorage` key `meelChessMuted` (`"1"`/`"0"`); API `muted`, `setMuted`, `toggleMuted`, `isMuted`; `play*` methods early-return without creating nodes when muted; `game.muteSounds` still suppresses sounds during remote LAN sync replay.

**MEeL-Lens (game review):** the game-over card shows the result reason (Skakmat/Remis/Menyerah/Terputus), a coach summary, and an **Ulasan Permainan** button; stats and accuracy appear only after real analysis runs. Review is available for the current game in every mode (local, bot, LAN), but only local and vs-AI games are saved to IndexedDB `meel-chess` (max 50 games) and can be reopened/resumed from history; LAN/online games are not saved locally and get no engine assistance. Move navigation supports the left/right arrow keys; the move summary lists the 11 Chess.com-style rows with colored circular icons (Brilian/Bagus/Tricky/Buku/Terbaik/Sangat Baik/Baik/Tidak Akurat/Kesalahan/Terlewat/Blunder), while opening moves matching the small book are classified **Buku** with a book icon and **Bagus** uses a blue-gray accent. The MEeL-Lens view contains a navigable review board, eval bar, clickable evaluation graph (White/Black perspective toggle), classified move list, coach card, accuracy summary, engine selector (custom accessible select), presets, progress, and a stop button. **Belajar** must be chosen before game start and is locked for that game (bot setup before **Mulai**, local on first move; restored games restore locked state; LAN/online disables it). It analyzes both sides in local games or only human moves vs AI, shows post-move classification indicators/explanation/accuracy/eval/best move, supports a locked per-game Learn model choice (Stockfish Lite, Stockfish Full cache-first local loading with remote-download consent, or MEeL-Chess), and removes pre-move hints/suggestions and `is-learn-from`/`is-learn-to` highlights; live analysis resumes after Lens closes.

The review engine is chosen from a registry: **Stockfish Lite** (`stockfish`, default), full **Stockfish** (`stockfish-full`), and **MEeL-Chess** (fallback/lightweight). Stockfish runs as single-thread Web Workers: the Lite build uses the tracked `.wasm.br`, while full `.wasm.br` and raw `.wasm` are gitignored/local optional. Stockfish Lite and local Full worker/WASM assets are downloaded from the local server on first use and stored automatically in Cache Storage without a confirmation dialog; later loads are served cache-first with local-server fallback when the cache is missing, evicted, unavailable, or not writable. Only when local Full is missing does it use the pinned unpkg CDN on-demand (HEAD availability probe, explicit consent, progress/cancel, expected decoded size/SHA-256 verification, internal Cache Storage staging so the bundled worker can load it); Full is disabled when neither source works. The most recent local/vs-AI game is also snapshotted to `localStorage` (`meelChessLastGame`) with its locked Learn state and restored with **Muat Permainan Terakhir**; hydration never enables Learn mid-game and LAN/online games are never snapshotted. The **Cepat**, **Seimbang**, and **Mendalam** presets map to depth/time for each Stockfish engine and to MEeL levels; Threads settings are not shown because the bundled builds are single-threaded. Analysis runs position-by-position in a Web Worker, uses MultiPV 2 for Stockfish when available, keeps interim results in a memory cache, and can be stopped without blocking the UI. Each saved history row has an **Ekspor PGN** button that downloads a PGN file (headers + SAN movetext + result); PGN import is not implemented. There are no engine-cache Save/Remove controls in history or settings. Stockfish Lite and local Full worker/WASM assets are cached automatically and served cache-first by the service worker, with fallback to the local server when cache is absent or unusable (including browsers without Cache Storage). Cache Storage `meel-chess-engines-v1` is used internally for those cached assets and for verified decoded remote Full fallback bytes (without `Content-Encoding`) after explicit consent.

Move classification uses win-loss change, best-move match, gap to the second candidate, forced moves, mate evaluation, and shared SEE sacrifice detection (`detectSacrifice` from `lens-analysis.js`); **Brilian** requires a best/near-best move, a detected sacrifice (moved piece worth ≥3 pawns, net SEE loss ≥2 pawns), at least 55% win probability after the move, and not already completely winning. **Bagus** uses a best move with a ≥250 cp second-best gap (or ≥150 cp with a critical swing); **Tricky** detects a non-best Good/Inaccuracy-range sacrifice/fork/checkmate-threat/check that is not a retreat or simple recapture and differs from the best move's threat. The SEE heuristic treats deeper recaptures as pseudo-legal, ignores pins/check, and the Tricky tactical checks are approximate, so review it if classification disputes appear. Per-color accuracy is derived from the logistic win% `50 + 50 * (2 / (1 + exp(-0.00368208 * cp)) - 1)` and the curve `clamp(103.1668 * exp(-0.04354 * winLoss) - 3.1669, 0, 100)`; this is **not** an official Chess.com score. Current limitations: PGN export is available for saved local/vs-AI history (no PGN import), no full ECO opening database, and no benchmark rerun for the on-demand Full/Learn/history update (existing Elo ranges are relative estimates); the MEeL-Chess review engine uses its search `scoreCp`/`scoreMate` for the line score.

**Multiplayer flow (color picker):**

```
Klik "Multiplayer LAN" → MEeL confirmation
  → overlay "Pilih Warna" (papan disembunyikan & terkunci)
      ├── Putih = createRoom() → state "Menunggu Lawan" + Kode Room
      │        → lawan join → overlay tertutup → polling mulai
      └── Hitam = joinRoom() (prompt Kode Room) → sync papan → overlay tertutup
```

**Disconnect detection:**
- `get_move.php` returns `opponent_online` based on `users.last_activity` (updated on every request by `activity_logger`)
- Offline threshold: `CHESS_OPPONENT_OFFLINE_SECONDS` (default 90s) — above background-tab timer throttling
- `game_action.php` action `disconnect_win`: claim win, **server re-verifies** the opponent is actually offline before recording a `disconnect` terminal event
- `game_action.php` action `game_over`: client records checkmate/stalemate (only detectable client-side) so the GC preserves finished games

**Security guards (all controllers):**
- Login required — JSON response `401` + `login_required: true` (JS `arcade/chess/assets/js/api.js` redirects to login); `?lan` requests without a login session are redirected to login before the page renders, and the LAN button in the UI asks for login first
- All POST actions require a valid `csrf_token` (403 otherwise)
- `save_move.php` validates room participant, opponent joined, no terminal event, turn matching server color, and coordinate/piece/promotion shape; the stored payload drops unknown fields and CSRF tokens are never stored in `moves.move_data`
- `check_room_status.php` and `get_move.php` only return data to room participants; `join_room.php` rejects own/full rooms and normalizes the code
- `admin/catur.php?auto_cleanup=1` also requires `csrf_token` (sent by JS via `window.MEEL_ADMIN_CSRF`)

### 21a. Arcade Extension (`arcade/`)

The arcade extension is a **separate module** from MEeL-HUB core. The `arcade/`
folder can be installed or removed without affecting HUB functionality. This
extension manages its own database (`arcade/schema.sql` + `arcade/migrate.php`).

Beyond multiplayer chess, the arcade extension provides **10 games** — 8 static
games (pure HTML/JS, no backend) + Chess (PHP multiplayer) + Rhythm (PHP with
its own DB):

| Game | Folder | Type | Description |
|---|---|---|---|
| Miku & Teto Run | `arcade/dino/` | Static | Endless runner inspired by Chrome Dino |
| Snake | `arcade/snake/` | Static | Classic Snake |
| 2048 | `arcade/2048/` | Static | Tile-merging puzzle |
| Tetris | `arcade/tetris/` | Static | Legendary tetromino game |
| Breakout | `arcade/breakout/` | Static | Bouncing ball & bricks |
| Simon Says | `arcade/simon-says/` | Static | Memory game |
| Ludo | `arcade/ludo/` | Static | 2–4 player board game / vs Bot |
| Tangkap Pukul | `arcade/tangkap-pukul/` | Static | Cartoon whack-a-mole |
| Chess | `arcade/chess/` | PHP + DB | Real-time LAN multiplayer (see §21) |
| **MEeL!Mania** | `arcade/rhythm/` | PHP + DB | 4-lane rhythm game inspired by osu!mania |

**Rhythm module (`arcade/rhythm/`):**

| File | Function |
|---|---|
| `index.php` | Lobby — song list (builtin + custom), filter/sort/search |
| `game.php` | 4-lane gameplay — A/S/K/L or touch, 4 speed levels |
| `editor/` | Beatmap editor — create/save beatmaps in the browser (localStorage) |
| `manage/` | Custom song management (list, edit, delete) |
| `api/songs.php` | GET — song list (builtin + custom, sort/filter/search, limit 100) |
| `api/beatmap.php` | GET — fetch beatmap per song (builtin via slug, custom via numeric ID; increments `play_count`) |
| `api/upload.php` | POST — upload custom song (auth + CSRF; non-admin 10/hour; MP3/OGG/OPUS/FLAC/WAV ≤ 20MB & ≤ 5 min; beatmap 10–5000 notes; FLAC auto-transcoded to Opus; cover → WebP) |
| `api/delete.php` | POST — delete custom song (owner/admin only) |
| `migration.sql` | **Extension DB tables** — `rooms`, `moves`, `arcade_song` & `arcade_score` |

> ⚠️ **Installation:** run the arcade migration once:
> `php arcade/migrate.php` — not part of `database/schema.sql`
> (23 tables) nor `database/migrate.php`. Alternatively,
> `install.sh` offers interactive arcade installation.

### 22. `modules/core/Router.php` — front controller

`router.php` resolves the request path and hands it to `MeelRouter::dispatch()`.
The route table is two constants: `ROUTES` for core pages and
`OPTIONAL_ROUTES` for modules that may be switched off (`arcade`).

`dispatch()` used to hold every branch in one 50-line method, with an `exit`
in almost every one of them. It now reads as a short sequence of decisions,
each one in a named place:

| Step | Where | What it decides |
|---|---|---|
| Profile alias | `profileAliasRedirect()` | `/profile?u=<name>` and `/profile/<name>/<tab>` both point at `/profile/<name>` with the tab as a query parameter. Pure — returns the target URL or `null` |
| Route lookup | `routeFor()` | exact table first, then optional routes, then the slug patterns (`music/<slug>`, `profile/<name>`, `admin/chat/<name>`) |
| Optional guard | `guardOptionalRoute()` | a disabled page module redirects to the hub, a disabled API module answers JSON 404 |
| Handler run | `runHandler()` | sets `SCRIPT_NAME`, moves to the handler's directory so its relative paths work, then includes it |

`profileAliasRedirect()` being pure is the point: the redirect rules can be
tested without sending a request. `RouterDispatchTest` does exactly that,
and also checks that every route in both tables points at a file that
actually exists — a route pointing at a missing file fails the whole page
with a 500 that says nothing about the cause.

One such route existed. `/arcade/rhythm/editor` pointed at
`arcade/rhythm/editor/index.php`, a directory that has not existed since the
editor moved into `arcade/rhythm/manage/`. Requesting it produced
"500 — Gagal mengubah working directory." It now points at
`arcade/rhythm/manage/edit.php`, the same file the two other editor URLs
already reach.

#### Main Route Table

Since the routing migration, all public URLs use clean URLs (no `.php` extension). Requests are handled by the `router.php` front controller, which resolves paths to handler files via the route table in `modules/core/Router.php`.

**How it works:**

```
Request: /MEeL/music/beranda?format=ogg
  → .htaccess: every non-file/non-dir request is rewritten to router.php (except media upload/)
  → modules/core/Router.php: routeFor('music/beranda') → handler 'music/index.php'
  → require music/index.php with the original query string
```

**`.htaccess` rules (root):**
- All clean URLs (e.g. `video/watch`, `music/beranda`, `admin/stats`) → `router.php`
- Legacy `.php` files (e.g. `video/watch.php`, `music/index.php`, `upload_advanced.php`,
  `admin/cookies.php`, `admin/analys`, `admin/content.php`, `admin/content`) → **301** to the clean URL (query preserved, old bookmarks still work)
- Trailing-slash variants (e.g. `/video/upload/`) → **301** to the non-slash form
- `DirectorySlash Off` in media directories (`video/upload`, `music/upload`, `books/upload`)
  so `/video/upload` is served by the router (not a mod_dir redirect)

**`beranda` scheme:** each module has a `beranda` home page
(`video/beranda`, `music/beranda`, `books/beranda`, `drive/beranda`, `admin/beranda`,
`arcade/beranda`). Legacy `index.php` pages remain as aliases.

**Main route table (`modules/core/Router.php`):**

| URL | Handler (file) |
|---|---|
| `/`, `/beranda` | `index.php` (hub) |
| `/introduction`, `/update`, `/upload`, `/transcode` | `introduction.php`, `update.php`, `upload_advanced.php`, `transcode.php` |
| `/err`, `/err/offline` | `err/index.php` (dynamic `?code=`), `err/offline.php` (PWA) |
| `/video/beranda`, `/video/watch`, `/video/search`, `/video/load-more`, `/video/upload`, `/video/stream` | `video/*.php` |
| `/music/beranda`, `/music/watch`, `/music/search`, `/music/load-more`, `/music/upload`, `/music/playlist`, `/music/playlist-action`, `/music/stream`, `/music/file` | `music/*.php` |
| `/music/<playlist-name>` | `music/view_playlist.php` (playlist slug route — see below) |
| `/books/beranda`, `/books/read`, `/books/read-pdf`, `/books/search`, `/books/upload`, `/books/file` | `books/*.php` |
| `/drive/beranda`, `/drive/upload`, `/drive/delete`, `/drive/download`, `/drive/stream` | `drive/*.php` |
| `/profile/<username>` (`?tab=all\|video\|music`), `/profile/channel-more`, `/profile/edit`, `/profile/manage`, `/profile/edit-video`, `/profile/edit-music`, `/profile/notification` | `profile/index.php` (profile + public channel grid, tab via query), `profile/channel_more.php` (HTMX fragment), `profile/edit-video.php` (owner, non-admin), `profile/edit-music.php` (owner, non-admin), `profile/notification.php`, `controllers/profile/*.php` |
| `/admin/beranda`, `/admin/edit-video`, `/admin/edit-music`, `/admin/stats`, `/admin/user-management`, `/admin/meelcoin`, `/admin/activity-log`, `/admin/catur`, `/admin/mfa-reset`, `/admin/chat` | `admin/*.php` (edit-video/edit-music admin-only), `controllers/admin/*.php` |
| `/auth/login`, `/auth/register`, `/auth/logout`, `/auth/mfa-setup`, `/auth/mfa-verify` | `auth/*.php` |
| `/arcade/beranda`, `/arcade/chess`, `/arcade/rhythm`, `/arcade/rhythm/game`, `/arcade/rhythm/editor`, `/arcade/rhythm/manage`, `/arcade/rhythm/edit` | `arcade/*.php` *(extension — requires arcade folder installed)*. All three editor URLs (`/arcade/rhythm/editor`, `/arcade/rhythm/edit`, `/arcade/rhythm/manage/edit`) reach the same file, `arcade/rhythm/manage/edit.php` |
| `/arcade/rhythm/api/songs`, `/arcade/rhythm/api/beatmap`, `/arcade/rhythm/api/upload`, `/arcade/rhythm/api/delete` | `arcade/rhythm/api/*.php` (MEeL!Mania) *(extension)* |
| `/api/like`, `/api/comment`, `/api/delete-comment`, `/api/auto-metadata`, `/api/pdf`, `/api/download-transcode`, `/api/post-encode`, `/api/theme`, `/api/ajax-refresh`, `/api/server-stats`, `/api/server-stats-sse`, `/api/notification`, `/api/chat`, `/api/meelcoin` | `controllers/api/*.php` |
| `/system/mfa` | `controllers/system/mfa.php` |

> **Playlist slug route:** playlists have name-based URLs — `/music/<playlist-name>`
> (e.g. `/music/leo-need`). The slug is derived from the playlist name (`playlistSlug()`),
> guaranteed unique per user (`getUserPlaylistRoutes()`); non-ASCII names fall back to
> `playlist`, and names colliding with module routes or other slugs get a `-<id>` suffix.
> Exact routes (`beranda`, `watch`, etc.) always win; anything else is treated as a
> playlist slug (`resolvePlaylistSlug()`). The legacy URL `music/playlist?id=X` still works.


### 23. `modules/auth/` and the shared config

`auth/config.php` is included by every page: it loads the credentials from
`auth/settings.php`, opens the database connection, starts the session and
sets the security headers.

Its failure paths used to report through `fwrite(STDERR, ...)`. `STDERR` only
exists in the CLI and CGI SAPIs — under Apache it does not exist, so a failed
database connection turned into "Undefined constant STDERR", a fatal that
hid the message it was trying to deliver. The file now uses `error_log()`,
which works in every SAPI and still writes to stderr under the CLI.

`WebSafeErrorOutputTest` keeps that from coming back: a file may only use
`STDERR`, `STDOUT` or `STDIN` if it lives in a CLI tooling directory, if it
guards itself with a `PHP_SAPI` check that stops execution, or if nothing
includes it.

### Admin Media Editor (music + video)

`admin/edit-music.php` and `admin/edit-video.php` used to be copies of each
other: about 50% of their PHP logic was identical, including the thumbnail
upload block with its MIME allowlist, size limit and ffmpeg call. The
`codebase-memory` graph showed the two files changing together 20 times
(coupling 0.87) — the signature of a copy that should have been shared.

The shared parts now live in one place:

| File | Responsibility |
|---|---|
| `admin/includes/media_editor.php` | `meel_editor_media_config()` — per-type labels, default filenames and error wording; `meel_editor_context_redirect()` — the admin/profile redirect; `meel_editor_upload_thumbnail()` — the whole upload path |
| `admin/partials/edit_media_uploader_card.php` | the "uploaded by" card in the sidebar |
| `admin/partials/edit_media_stats.php` | the views/likes/dislikes strip |
| `admin/edit-music.php` | the music-specific parts: artist, album, lyrics section, the database write |
| `admin/edit-video.php` | the video-specific parts: subtitle upload, the database write |

`admin/edit-music.php` went from 427 to 357 lines and `admin/edit-video.php`
from 468 to 398. The shell call to ffmpeg moved out of both pages entirely: the
editor now calls `meel_convert_image_to_webp()` from `helpers/upload.php`, the
same function the upload paths use, so there is a single audited place where
image conversion happens.

One difference is deliberately preserved. When the thumbnail upload fails, the
music page still saves the title and description, while the video page saves
nothing. That asymmetry came from the two copies drifting apart over time; it
was not introduced by the merge, and changing it would be a product decision
rather than a refactor. `AdminEditorSharedTest` pins it so it cannot change
by accident.

### Admin repositories — shared base

`AdminActivityRepository` and `AdminUploadQueueRepository` back the two tabs of
the admin activity log viewer. Their queries used to be copies of each other:
the same time filter, the same search, the same count, the same paging, the
same export and the same purge. Only the table name, its alias and the two
filtered columns actually differed — and a copy that is one query change
behind silently keeps serving stale results.

The shared queries now live in `modules/media/AdminFilteredRepository.php`.
Each subclass supplies what genuinely differs:

| Subclass | Table | Alias | Primary filter | Search columns |
|---|---|---|---|---|
| `AdminActivityRepository` | `activity_log` | `al` | `action` | `u.username`, `al.ip_address` |
| `AdminUploadQueueRepository` | `upload_queue` | `uq` | `status` (limited to `processing`, `completed`, `failed`) | `u.username`, `uq.url` |

The status limit matches the four options the admin UI offers; `pending` is
deliberately not one of them. A status outside that list means "no status
filter", not "no rows" — filtering by an unknown value would otherwise make
the tab look empty for no visible reason.

What stays in each subclass: `getDistinctActions()`, `getWeeklyStats()` and
`clearAll()` for the activity log; `getStats()` for the queue.

`AdminFilteredRepositoryTest` and
`AdminFilteredRepositoryIntegrationTest` pin this: the shared queries must not
be copied back into a subclass, each repository must keep pointing at its own
table, and the filter behaviour of the two must stay different.

### Admin Activity Log Viewer

`admin/activity_log.php` — audit trail viewer with 3 tabs. The entry file holds
the request handling (324 lines); each tab's markup lives in its own partial
under `admin/partials/`:

| File | Content |
|---|---|
| `admin/activity_log.php` | POST handlers, export, tab dispatch — 402 lines |
| `admin/partials/activity_log_log.php` | the activity tab |
| `admin/partials/activity_log_views.php` | the view-stats tab |
| `admin/partials/activity_log_uploads.php` | the upload-queue tab |

The partials sit in a web-reachable directory, so each one returns 403 instead
of running without a database connection. `admin/partials/live-monitor-manage.php`
is the opposite case: it is fetched over AJAX, so it bootstraps itself and
checks the admin role.

**Activity Tab** (blue-600 theme):
- Filter by action type, username/IP, date range
- Pagination (50/page)
- Stats cards (7-day activity, unique users, total entries)
- Color-coded action badges (login=blue, upload=green, ban=red)
- Manual log cleanup (7–365 days) with CSRF

**Admin Actions Tab** (purple-600 theme):
- Filter by admin username, action type, date range
- Stats cards (7-day admin actions, unique admins, total entries)
- Color-coded badges (coin=yellow, reset=red, login=blue, other=gray)
- Maintenance: clear older than 7–365 days

**Upload Queue Tab** (green-600 theme):
- Filter by status (`processing`/`completed`/`failed` — matching the `upload_queue.status` enum), uploader, date range
- Stats cards (total uploads, completed, failed, active)
- Color-coded status badges
- Export CSV/JSON/XLS with preview modal
- Maintenance: clear completed/failed older than 7–365 days

> **Note:** Admin users are excluded from the MEeLCoin manual adjustment dropdown
> (`WHERE role NOT IN ('guest', 'admin')`) — admin balance is managed via auto-refill
> and upload costs only.

### 22. PWA Service Worker (`sw.js.php` + `modules/core/SwPrecache.php`)

The service worker is **generated dynamically by PHP** — see the full guide in
[`pwa.md`](pwa.md).

| Component | Role |
|---|---|
| `modules/core/SwPrecache.php` | `baseAssets()` + `moduleAssets()` (all `assets/css/*/manifest.php`) → `all()`; `version()` = content hash → auto SW update |
| `sw.js.php` | Full SW script, `Content-Type: application/javascript`, deterministic output |
| `.htaccess` | `RewriteRule ^sw\.js$ sw.js.php [L]` — URL `/sw.js` preserved |

Adding a new module folder (`assets/css/<folder>/manifest.php`) automatically
adds its CSS to the precache — **no manual SW changes needed**.

### 23. Theme System (`assets/css/shared/theme-tokens.css` + `light-theme.css` + `assets/js/shared/theme.js`)

Light/dark mode system with CSS variables and JavaScript toggle.

| Component | Role |
|---|---|
| `assets/css/shared/theme-tokens.css` | CSS variables for dark mode (default) — `--meel-bg`, `--meel-surface`, `--meel-text`, etc. |
| `assets/css/shared/light-theme.css` | Override Tailwind utilities when `html[data-theme="light"]` — 500+ lines of overrides |
| `assets/js/shared/theme.js` | `MEELTheme` — toggle manager, localStorage + DB sync, smooth transition |
| `controllers/api/theme.php` | REST API (GET/POST) for theme preference |
| `database/schema.sql` | `custom_theme` column in `users` table |

**Architecture:**
```
theme-tokens.css (variables)
       ↓
light-theme.css (overrides when data-theme="light")
       ↓
theme.js (toggle + persist)
       ↓
localStorage (source of truth, anti-flash, guest-only)
+ DB custom_theme (sync for logged-in users)
```

**Guest behavior:** Theme preference is stored in `localStorage` only (no DB write). `MEELTheme.init({ isLoggedIn: false })` → `toggle()` saves to localStorage without calling the API.

**Logged-in behavior:** Theme is saved to both `localStorage` and `users.custom_theme` (DB). On page load, localStorage is applied first (anti-flash), then synced with DB if different.

### 24. Profile Module (`profile/index.php` + `controllers/profile/`)

User profile page with role-based visibility, theme toggle, and public channel grid.

| Component | Role |
|---|---|
| `profile/index.php` | Profile page — displays avatar, bio, stats, action buttons, content channel grid |
| `profile/channel_more.php` | HTMX fragment for infinite scroll load-more on profile channel (auto-load sentinel) |
| `profile/content_card.php` | Channel content card component, shared by `index.php` and `channel_more.php` |
| `controllers/profile/profile_edit.php` | Profile edit handler |
| `controllers/profile/manage.php` | Content management (video/music) |
| `modules/media/ProfileRepository.php` | Profile data queries (count video, music, paginated feed) |

**Key variables:**
- `$is_logged_in` — whether the visitor has an active session
- `$is_guest_profile` — whether the profile being viewed is the synthetic "Guest" profile
- `$is_owner` — whether the visitor is viewing their own profile
- `$active_tab` — content filter tab (`all`, `video`, `music`)

**Visibility rules:**

| Element | Owner | Visitor (logged-in) | Guest |
|---|:---:|:---:|:---:|
| Edit Profile, Kelola Konten, MFA | ✅ | ❌ | ❌ |
| Theme Toggle | ✅ | ❌ | ✅ (own profile only) |
| Upload Stats | ✅ | ✅ | ❌ |
| Channel Tabs (All/Video/Music) | ✅ | ✅ | ❌ |
| Content Grid + Load More | ✅ | ✅ | ❌ |
| Bio | from DB | from DB | "Akun Guest" |
| Badge | Staff/Member | Staff/Member | Guest |

**Profile as Channel:** The profile page doubles as a public channel. For logged-in users, it renders a content grid with initial batch of 12 items. HTMX-powered infinite scroll loads more via `profile/channel-more` — the `#channel-more-area` sentinel uses `hx-trigger=revealed`, so the next batch loads on its own when it enters the viewport (retry via `assets/js/shared/sentinel-retry.js`, end box once content runs out). Cards render through the `profile/content_card.php` partial. Guest profiles only show the profile card — tabs and content grid are hidden.

**Canonical redirects:**
- `profile/?u=X` → 301 → `profile/X`
- `profile/<user>/<all|video|music>` → 301 → `profile/<user>?tab=<type>`

**Guest profile access & session initialization:** Access rules and why `meel_boot_session()` is used are in [`security.md` › Guest Profile Access](security.md#guest-profile-access).

### 25. Notification Module (`modules/core/Notification.php` + `controllers/api/notification.php`)

Database-backed notification system with user scoping and actor tracking.

**Database:** `user_notifications` table (part of migration **v1** — formerly legacy v15, now consolidated)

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

**Notification types:** `like`, `reply`, `admin_chat`

**Link generation:** The `related_slug` column stores the media type (`video`/`music`) or a compound key (`type:id` for replies). The notification page builds links dynamically using `meel_base_url_path()` prefix.

**API:** `controllers/api/notification.php` — POST-only for state-changing actions (mark_read, delete, delete_all) with CSRF verification. Read-only actions (unread_count, list) accept GET.

---

### 26. MEeLCoin System (`modules/core/MeelCoin.php`)

Internal currency that limits uploads per user. Every balance change uses **a single `UPDATE` with a balance guard** — no read-modify-write — so a deduction can no longer be overwritten by a concurrent request.

**Database:** `users.meelcoin` & `users.meelcoin_last_refill` columns, `site_settings` table (`meelcoin_*` keys), `meelcoin_log` table (credit/debit audit trail).

```php
class MeelCoin {
    public static function spend(mysqli $conn, int $userId, int $amount, string $reason): array; // [ok, error]
    public static function refund(mysqli $conn, int $userId, int $amount, string $reason): bool;
    public static function refill(mysqli $conn, int $userId, string $role): bool;              // catch-up + transaction
    public static function getDueRefillUsers(mysqli $conn, int $limit = 500): array;           // cron helper
    public static function refillDueUsers(mysqli $conn, int $limit = 500): array;               // cron helper
    public static function getRefillStatus(mysqli $conn, int $userId, string $role): array;     // countdown + server time
    public static function getRefillCountdown(mysqli $conn, int $userId, string $role): int;    // 0 = ready to refill
}
```

| Rule | Implementation |
|---|---|
| Spend | `SET meelcoin = meelcoin - ? WHERE id = ? AND meelcoin >= ?` — 0 affected rows = insufficient balance |
| Window reset | When the balance **drops from the maximum to below it**, `meelcoin_last_refill = NOW()` in the same `UPDATE`. Applies to `spend()`, hold capture (`captureHoldInTransaction()`), and admin manual removal — not only spend |
| Refill | Catch up every missed cycle. `cycles = floor(TIMESTAMPDIFF(SECOND, meelcoin_last_refill, NOW()) / cycle)`, grant = `min(cycles * refill, max - balance)`, then advance the anchor by `applied_cycles * cycle` via `DATE_ADD`, **not** a reset to `NOW()`. A `NULL` anchor counts as one cycle. Guests, admins, and inactive accounts are skipped; `meelcoin_refill_hours` is clamped to at least 1 |
| Scheduler | `scripts/meelcoin_refill.php` runs from cron every 5 minutes; a lock file prevents overlapping runs. Supports `--dry-run`, `--limit`, and `--user`. Lazy refill from pages/API remains a fallback when cron is late |
| Countdown | Derived from that user's `meelcoin_last_refill`, measured with `TIMESTAMPDIFF(..., NOW())` — the database clock on both sides. The API returns `server_time`, `next_refill_at`, and `cycle_seconds`; the UI computes the remainder from server time + `performance.now()`, polls every 60 seconds, and refetches when the tab becomes active again. A full balance is displayed as **Maks** |
| Cost | Minimum 1 (enforced in the admin panel). Cost ≤ 0 → the coin flow is skipped at runtime |
| Admin | Excluded from deductions (`$is_admin`) and from the manual adjustment dropdown |
| `upload_advanced.php` refund | Only for explicit failure sentinels (`''`, `DISCONNECTED`, `Download gagal*`, `File audio tidak ditemukan*`); unrecognized results are not refunded and go to `error_log` |
| Failed-queue refund | Runs **at the moment of failure**: `modules/core/helpers/upload.php` (`upload_failed_refund` — download/upload) and `transcode.php` (`transcode_refund` — transcode). Idempotent via a unique `reason` |

Production cron (adjust paths for your installation):

```cron
*/5 * * * * /usr/bin/php /opt/lampp/htdocs/MEeL/scripts/meelcoin_refill.php >> /opt/lampp/htdocs/MEeL/logs/meelcoin_refill.log 2>&1
```

Verify without changing balances:

```bash
php scripts/meelcoin_refill.php --dry-run --limit=20
php scripts/meelcoin_refill.php --user=123
```

**Queue status & PID (`modules/transcoder/DownloadService.php`):**

- Status is written honestly by `releaseQueue()` **after** `finalizeVideo()`/`finalizeMusic()` succeeds (`DONE:…` / `ENCODE_MUSIC:…` → `completed`; anything else → `failed`). The `upload_queue.status` enum only holds `processing/completed/failed` — there is no `orphaned` value.
- The `QueueReconciler` class was **removed**: zero production callers, `checkDownloadedFile()` ignored its arguments (marking a failed queue as `completed` based on anyone's temp file), and it wrote/queried the out-of-enum `orphaned` status. There is no global sweeper for stale `processing` queues — if needed, build a CLI job (planned T16/T17) instead of guessing from temp files.
- PID files use taskType `transcode_dl_{upload_queue_id}` (not `transcode`): `transcode` is used by `TranscodeService` with ids from `transcode_queue` — different tables → different id ranges → key collisions if the name were shared. The real `queue_id` (not `0`) keeps parallel jobs from overwriting each other's PID files.

**UI sync:** `meelRefreshCoinBalance()` (`assets/js/engine/result.js`) refreshes the `#coin-balance` element after the `meelDone`/`meelError` overlay — the page itself is not re-rendered by the overlay.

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

#### Video cards (`video/cards.php`)

One file, two functions, and they **cannot be swapped**:

| Function | Used in |
|---|---|
| `meel_render_video_card()` | the grid card on the video home/library |
| `meel_render_video_rec_card()` | the recommendation sidebar card in `video/watch.php` |

The pattern deliberately mirrors `music/cards.php`. The sidebar markup used to
be copied verbatim in two places (`video/watch.php` and
`video/search_video.php`), and two separate files with an `include` only move
the implicit "fill this variable first before including" contract somewhere
else — the variable still leaks into the caller's scope. A function makes the
contract explicit through its arguments.

Two data sources give the same username different column names:
`MediaViewer::getRecommendations()` selects `u.username AS uploader`, while
`MediaLibrary::searchVideo()` selects `u.username AS uploader_name`. Both are
`users.username`, so both are read here.

##### HLS Video Preview

Grid cards on the Video Collection page whose source is an HLS file (`.m3u8`)
offer an inline preview. The preview loads the stream through
`video/stream.php?preview=<id>` and is played by
`assets/js/shared/media-preview.js`, using native HLS support when available and
`hls.js` otherwise. The **Preview** button is the touch entry point; on desktop
with fine hover it is hidden.

**Desktop (mouse).** Hover over a video card; the preview starts after about
400 ms. Move the pointer over the thumbnail to reveal the controls. The controls
fade about 1.8 seconds after the last pointer movement. While the seek bar or
volume slider is being dragged, the controls stay visible until the drag ends.
The volume slider appears only when the speaker area is hovered or receives
keyboard focus.

**Touch devices.** Tap the **Preview** button on the thumbnail to start. While
the controls are hidden, tap the previewing video area to show them again.

**Controls.** The Play/Pause button pauses or resumes the preview. The speaker
button turns sound on or off, and the volume slider sets the level from 0 to 1.
The seek bar shows the elapsed and total time in `minutes:seconds` format (or
`hours:minutes:seconds` for videos longer than an hour). While the bar is
dragged, the target time is shown first; the video jumps to that position only
when the drag is released.

**Playback and stopping.** The preview always starts muted and can play to the
end while the preview stays active. It stops when the pointer leaves the card,
the card scrolls out of view, the card link opens the Watch page, the **Preview**
button is pressed again, or `Esc` is pressed. It also stops when the tab is
hidden, the page is closed, the card is removed from the page, or the stream
fails. Devices without fine hover or with `prefers-reduced-motion` use the **Preview** button instead of hovering.

**Last position.** Leaving a card and returning to the same video resumes from
the last position as long as the page stays open. Refreshing the page or playing
the preview to the end clears that position, so the next preview starts from the
beginning. Preview positions live in page memory and are separate from the
Resume Modal on the Watch page.

##### Now Playing Card

`video/cards.php` gives every grid card a `data-video-id` and a **Sedang diputar**
badge. `assets/js/shared/video-mini-state.js` stores the active video in
`sessionStorage.meel_video_now_playing` (`MEEL_KEYS.VIDEO_NOW_PLAYING`) and marks
the matching card with `data-now-playing`, which renders a persistent badge and a
red ring around the card.

While the mini-player is active, hover previews are disabled and focus stays on
the mini-player. Clicking another card replaces the video in the mini-player;
clicking the card that is already playing expands back to the full player
(`video/watch.php?v=<id>`), the same result as pressing `i`. Closing the mini
player clears the state and restores hover previews.

The mini-player lives inside `video/watch.php` (`#mini-player-shell`, which
loads the Collection grid into `#temp-index-content`). A hard-load of
`video/index.php` without an active mini-player shell clears stale saved state,
so refreshing the Collection page renders with the mini-player closed.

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

## Authentication Flow

```
Request → auth.php
  ↓
Session exists? → No → Redirect to login.php
  ↓ Yes
Validate last_session_id
  ↓
Different? → Yes → Session Destroy → Redirect to /err/?code=revoked
  ↓ No
Update last_activity
  ↓
Continue to requested page
```

### Login Flow

```
POST login
  ↓
Verify CSRF token
  ↓
Validate username & password
  ↓
Failed 5x? → Lock 5 minutes
  ↓ Success
Check MFA (mfa_enabled)
  ↓
Active? → Save mfa_temp_uid → Redirect to mfa_verify.php
  ↓ No
Set session variables (user_id, username, role)
  ↓
Update last_session_id
  ↓
Redirect to index.php
```

### MFA Verification Flow

The full login → MFA verification flow is in [`api.md` › MFA Verification Flow](api.md#mfa-verification-flow).

---

## 26. JS/CSS Modularization

MEeL uses a modular approach for JavaScript and CSS — each module has separate files that are loaded dynamically.

### Assets Directory Structure

```
assets/
├── css/
│   ├── video/           # Video module CSS (13 files)
│   │   ├── autonext.css   # Auto-next overlay
│   │   ├── base.css     # Base styles
│   │   ├── cards.css    # Video card styles
│   │   ├── fullscreen.css # Fullscreen player
│   │   ├── glow.css     # Procedural edge-flow ambient glow
│   │   ├── layout.css   # Player layout
│   │   ├── mini-player.css # Floating mini player
│   │   ├── navbar.css   # Video navbar
│   │   ├── player.css   # Plyr overrides
│   │   ├── resume-modal.css # Resume playback modal
│   │   ├── seek.css     # Seek indicator
│   │   ├── toast.css    # Toast notifications
│   │   ├── utility.css  # Utility classes
│   │   └── watch/       # Watch page specific
│   ├── profile/         # Profile module CSS (10 files)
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
│   ├── admin/           # Admin module CSS (6 files)
│   │   ├── activity_log.css # Activity log viewer
│   │   ├── chat.css     # Admin chat styles
│   │   ├── catur.css    # Chess admin
│   │   ├── index.css    # Admin dashboard
│   │   ├── mfa_reset.css # MFA reset page
│   │   └── stats.css    # Statistics page
│   ├── music/           # Music module CSS (10 files)
│   │   ├── base.css     # Base music styles
│   │   ├── cards.css    # Music card styles
│   │   ├── layout.css   # Music layout
│   │   ├── mini-player.css # Music mini player
│   │   ├── player.css   # Music player
│   │   ├── playlist.css # Playlist styles
│   │   ├── playlist-modal.css # Playlist modal
│   │   ├── resume-modal.css # Resume playback modal
│   │   ├── utility.css  # Utility classes
│   │   └── visualizer.css # Audio visualizer
│   ├── books/           # Books module CSS (6 files)
│   │   ├── base.css     # Base books styles
│   │   ├── cards.css    # Book card styles
│   │   ├── manga.css    # Manga reader
│   │   ├── pdf.css      # PDF reader
│   │   ├── reader.css   # Book reader base
│   │   └── utility.css  # Utility classes
│   └── shared/          # Shared CSS (10 files)
│       ├── comment.css  # Comment section
│       ├── design-tokens.css # Design tokens
│       ├── htmx-anim.css # htmx transition animations
│       ├── light-theme.css  # Light mode overrides
│       ├── media-preview.css # Video card preview styles
│       ├── nav.css      # Navigation bar
│       ├── notification.css # Notification styles
│       ├── share-modal.css # Share modal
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
│   ├── shared/          # Shared JS (27 files)
│   │   ├── audio-engine.js # Shared audio engine
│   │   ├── comment.js   # Comment section
│   │   ├── download-backup-codes.js # Backup-code download
│   │   ├── format-helpers.js # Shared formatting helpers
│   │   ├── format-time.js # mm:ss time formatting
│   │   ├── head-meta.js # Head/meta tag updates
│   │   ├── health-reminder.js # Health reminder
│   │   ├── htmx-lucide.js # Lucide icons after htmx swaps
│   │   ├── index-hub.js # Homepage hub
│   │   ├── keyboard.js  # Keyboard shortcut guard
│   │   ├── lang-dropdown.js # Language dropdown
│   │   ├── media-preview.js # Video card previews
│   │   ├── video-mini-state.js # Shared now-playing state for video mini-player
│   │   ├── media-session.js # Media Session API: OS media controls artwork/metadata
│   │   ├── mini-player-popstate.js # Mini-player popstate exit
│   │   ├── nav.js       # Navigation behavior
│   │   ├── notification.js # Notification system
│   │   ├── plyr-config.js # Plyr configuration
│   │   ├── recovery-manager.js # Recovery factory: stuck detector, waiting timeout, reconnect overlay
│   │   ├── resume-modal.js # Resume playback modal
│   │   ├── sentinel-retry.js # Sentinel retry helper
│   │   ├── share-modal.js # Share modal
│   │   ├── state-keys.js # Shared state keys
│   │   ├── temp-index.js # Temp index loader for mini-player
│   │   ├── theme.js     # Theme toggle
│   │   ├── upload-heartbeat.js # Upload heartbeat
│   │   ├── upload-progress.js # Upload progress
│   │   └── view-router.js # SPA view router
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
│   │       ├── description-toggle.js # "Selengkapnya" toggle for music description
│   │       └── ...
│       └── read/reader.js # Book reader
```

### CSS Mapping per Module

Each CSS module has a `manifest.php` that registers its CSS files. `SwPrecache` reads these manifests to automatically generate service worker precache lists.

```php
// assets/css/video/manifest.php
return ['base.css', 'cards.css', 'fullscreen.css', 'glow.css', 'layout.css',
        'mini-player.css', 'navbar.css', 'player.css', 'seek.css', 'toast.css'];
```

#### Per-module CSS bundle

`scripts/build-css-bundle.php` merges the files listed in `manifest.php` into
a single `assets/css/<module>/bundle.css`.

- **The manifest stays the source of truth.** One truth; the original files
  are not deleted, so pages that do not use the bundle yet keep working.
- **The file order is preserved exactly** as in the manifest, because CSS
  order decides the cascade — `light-theme.css` has to stay last.
- **The bundle is not committed.** `assets/css/*/bundle.css` is in
  `.gitignore`, so a fresh clone falls back to the individual file list.

```bash
php scripts/build-css-bundle.php --dry-run   # show the result without writing
php scripts/build-css-bundle.php
```

### Dynamic Loader

JavaScript is loaded dynamically by `main.js` on each module page. JS files are loaded sequentially according to dependencies:

```javascript
// Example: video/watch/main.js loads scripts sequentially
const scripts = [
    'state.js', 'recovery.js', 'player-init.js', 'player-events.js',
    'lifecycle.js', 'mini-player.js', 'gestures.js', 'vtt-sprites.js',
    'seek-indicator.js', 'misc.js'
];
```

Music watch pages also use a view-router (`shared/view-router.js`) for SPA navigation. Scripts listed in `DIRECT_SCRIPTS` (e.g., `recovery-manager.js`, `description-toggle.js`) are loaded via `loadScriptOnce()` during SPA transitions — ensuring globals like `meelCreateReconnectOverlay` are available when `player-core.js` executes.

---

## 27. Adaptive Aspect Ratio Player

MEeL's video player supports adaptive aspect ratio for various video formats (4:3, 16:9, 21:9, portrait).

### How It Works

1. **Placeholder:** Server renders wrapper with `style="aspect-ratio: 16/9;"` as default
2. **Runtime:** When video metadata loads, JavaScript `applyMeelVideoAspect()` changes aspect ratio to match actual dimensions
3. **Constraint:** Non-16:9 videos get proportional `max-width` to equalize height with 16:9

### `applyMeelVideoAspect(wrapper, videoW, videoH)` Logic

| Condition | Behavior |
|---|---|
| Portrait (videoW < videoH) | `max-height: 80vh`, width auto, center horizontally |
| Landscape < 16:9 (4:3, 5:4, 1:1) | `max-width: calc(100% × 9 × videoW / (16 × videoH))`, center |
| 16:9 or wider (21:9) | Full width, natural height |

### Calculation Example for 4:3

```
max-width = calc(100% × 9 × 4 / (16 × 3))
         = calc(100% × 36/48)
         = 75% of parent width
```

At 1000px parent width:
- **4:3:** 750px × 562.5px (centered)
- **16:9:** 1000px × 562.5px (full width)

Both have the same height — the 4:3 video is smaller and centered, just like YouTube.

### CSS Support

```css
/* player.css — prevents stretching */
.plyr__video-wrapper video {
    object-fit: contain;
}
```

### Video Player Related Files

| File | Role |
|---|---|
| `assets/js/video/watch/player-events.js` | `applyMeelVideoAspect()` + `meelGlowInlineBox()` + `meelGlowCreate()` |
| `assets/css/video/player.css` | `object-fit: contain` for video |
| `assets/css/video/watch/main.css` | Mobile max-height constraint |

---

## 28. Chat API

The chat system is documented in the **[API Reference](api.md#chat-api)**.

---

## ProgressObserver Architecture

`Transcoder` is a **pure business-layer** class — it never echoes HTML/JS. Progress
is reported as structured events to a `ProgressObserver`, letting the same engine
run cleanly in browsers, CLI scripts, cron jobs, or API endpoints without polluting
output buffers.

### Files

| File | Role |
|---|---|
| `modules/core/ProgressObserver.php` | `ProgressObserver` interface + `CallableProgressObserver` adapter |
| `modules/core/BrowserProgressObserver.php` | Browser presenter: maps events to the MEeL overlay (`partials/ui.php`) + `meel*` JS calls |

### Usage

```php
// CLI / cron / API — no output at all
$tc = new Transcoder($conn, $uid);

// Browser streaming overlay (upload_advanced.php, transcode.php)
require_once 'modules/core/BrowserProgressObserver.php';
$tc = new Transcoder($conn, $uid, new BrowserProgressObserver());

// Custom observer or raw callable
$tc = new Transcoder($conn, $uid, function (string $stage, array $data): void {
    fwrite(STDERR, "[{$stage}] " . json_encode($data) . PHP_EOL);
});
```

### Event contract — `ProgressObserver::onProgress(string $stage, array $data)`

| Stage | Payload | Meaning |
|---|---|---|
| `download_start` | `['url' => string]` | Download begins (overlay injection point) |
| `transcode_start` | `[]` | Transcode begins (overlay injection point) |
| `phase` | `['phase' => string]` | Overlay phase switch (`transcode`, `sprite`, ...) |
| `download_progress` | `['pct' => int]` + optional `eta`, `speed`, `size`, `frag` | yt-dlp progress |
| `transcode_progress` | `['pct' => int, 'label' => ?string]` | FFmpeg progress |
| `sprite_progress` | `['pct' => int, 'label' => ?string]` | Sprite/VTT progress |
| `done` | `['title' => string, 'url' => string]` | Video finalized |
| `done_transcode` | `['title' => string, 'download_link' => string]` | Audio transcode complete |
| `error` | `['message' => string]` | Fatal error shown to the user |

There is no `redirect` stage. An older version of the observer had an empty
`redirect` case for browser navigation, but nothing ever emitted it — music
navigation goes through the `REDIRECT:`-prefixed message string handled in
`upload_advanced.php`, not through a progress event. The case was removed.

Each stage is handled by its own private method, reached through the
`BrowserProgressObserver::STAGE_HANDLERS` map. `onProgress()` only looks the
handler up, so a stage that is emitted but not mapped would be silently
dropped; `BrowserProgressObserverTest` reads the transcoder sources and
asserts that every stage they emit has a handler.

**Guarantees:**
- An observer exception is caught and logged inside `emit()` — it never propagates
  into the media pipeline (no orphaned processes or half-moved files).
- With no observer attached, `emit()` is a no-op — zero output-buffer pollution
- Music downloads return a `REDIRECT:`-prefixed string so the *caller* decides how
  to continue (no `exit` call in the business layer).

---

## Filesystem Safety Convention (no @ suppression)

Following the media-processing engine audit, the codebase **never uses the `@`
error-suppression operator on filesystem operations** (`unlink`, `rmdir`, `mkdir`,
`copy`, `rename`, `fopen`, `scandir`, `file_put_contents`, ...). A blanket `@`
hides real permission/IO failures — e.g. a USB HDD mounted read-only, or a temp
folder owned by another process — and makes debugging impossible.

Every filesystem access follows three rules:

1. **Proactive existence & permission checks** — guard with `is_file()`, `is_dir()`,
   `is_readable()`, `is_writable()` before touching the filesystem. Remember that
   `unlink`/`rmdir` require a writable **parent** directory, not just an existing file.
2. **Return-value checks** — treat `false`/`null` returns as failures and log them
   via `error_log()` (or a dedicated logger) including the path involved.
3. **Shared helpers instead of inline `@`** — reuse the centralized helpers below
   rather than scattering ad-hoc suppression.

### Shared filesystem helpers

| Helper | Location | Purpose |
|---|---|---|
| `ensureDir()` | `FfmpegUtils` trait | `mkdir -p`-style creation with logging |
| `removeFile()` | `FfmpegUtils` trait | Guarded unlink (existence + writable parent) |
| `removeDir()` | `FfmpegUtils` trait | Flat-dir cleanup (glob → removeFile → rmdir) |
| `moveFile()` | `FfmpegUtils` trait | Cross-device move with `stat()` device check |
| `GarbageCollector::removeFile()` | `GarbageCollector.php` | Static guarded unlink |
| `GarbageCollector::removeDirectory()` | `GarbageCollector.php` | Recursive guarded cleanup (skips non-writable subtrees, `rmdir` only when empty) |
| `meel_write_cache_file()` | `helpers/storage.php` | **Atomic** cache write (temp file + `rename()`), not `LOCK_EX` |
| `meel_read_cache_file()` | `helpers/storage.php` | Read JSON cache + check TTL + required keys (the only implementation in the repo) |
| `meel_sweep_stale_cache_tmp()` | `helpers/storage.php` | Drop leftover `.tmp.*` files from processes that died mid-write |

---

<div align="center">
  <sub><a href="index.md">← Back to Documentation Index</a></sub>
</div>
