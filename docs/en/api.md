# 🔌 API & Controller Documentation

Documentation of API endpoints, controllers, and AJAX/HTMX handlers in MEeL-HUB.

---

## Table of Contents

- [Controllers Overview](#controllers-overview)
- [WatchController](#watchcontroller)
- [Authentication Flow](#authentication-flow)
- [MFA Endpoints](#mfa-endpoints)
- [Media Interaction Endpoints](#media-interaction-endpoints)
- [Upload Endpoints](#upload-endpoints)
- [Media Streaming Endpoints](#media-streaming-endpoints)
- [Profile Endpoints](#profile-endpoints)
- [Admin Endpoints](#admin-endpoints)

---

## Controllers Overview

All API endpoints are located in the `controllers/` directory and accessed via HTTP POST/GET using AJAX or HTMX.

```
controllers/
├── api/
│   ├── WatchController.php   # Watch page controller (Video + Music)
│   ├── like.php              # Like/dislike toggle
│   ├── comment.php           # Add comment (HTMX/AJAX)
│   ├── delete_comment.php    # Delete comment
│   ├── auto_metadata.php     # Auto-fill metadata from the uploaded file
│   ├── pdf.php               # PDF viewer proxy
│   ├── download_transcode.php# Download transcoded file
│   ├── post_encode.php       # Post-encode music (after yt-dlp)
│   ├── theme.php             # Theme preference (GET/POST) — light/dark
│   ├── ajax_refresh.php      # AJAX fragment refresh (search, etc.)
│   ├── health.php            # Public health check (JSON, DB/storage/ffmpeg)
│   ├── server_stats.php      # Server statistics (JSON)
│   ├── server_stats_sse.php  # Server statistics via Server-Sent Events
│   ├── notification.php      # User notifications (mark read, get count)
│   ├── chat.php              # Real-time chat between users
│   └── meelcoin.php          # MEeLCoin balance & operations
├── profile/
│   ├── fun-manage.php        # Delete media, pending deletions, cleanup
│   └── profile_edit.php      # Update user profile
├── admin/
│   ├── admin_actions.php     # Admin actions (process POST)
│   └── admin_data.php        # Admin data queries
└── system/
    ├── UpdateManager.php     # Update changelog management (OOP)
    └── mfa.php               # MFA backend controller (TOTP verify, backup codes, email)
```

### MFA Pages (in `auth/` & `admin/`)

| File | Function |
|---|---|
| `auth/mfa_setup.php` | MFA Setup — generate secret, verify TOTP, backup codes |
| `auth/mfa_verify.php` | TOTP verification after login |
| `admin/mfa_reset.php` | Admin reset MFA for users who lost Authenticator access |

---

## WatchController

**File:** `controllers/api/WatchController.php`
**Method:** Constructor-based (not a direct HTTP endpoint)

Controller for video & music watch pages. Data fetched via `getViewData()` and `extract()`ed into the view.

### AbstractWatchController (Base Class)

`VideoWatchController` & `MusicWatchController` extend `AbstractWatchController` — a base class holding shared state & behavior:

```php
abstract class AbstractWatchController
{
    protected \mysqli $conn;
    protected ?int $user_id;
    protected int $id;
    protected MediaViewer $viewer;

    public function __construct(\mysqli $conn, ?int $user_id, int $id, string $media_type);
    public function handleRequest(): void;            // recordView + comment POST (CSRF + rate limit)
    public function isLoggedIn(): bool;
    protected function commentRedirectUrl(): string;  // comment redirect URL hook
    protected function baseViewData(array $v, $rekom = null): array; // shared view-data keys
}
```

- `handleRequest()` — records the view and processes comment POSTs with CSRF verification & rate limit (10/min). Redirects via the `commentRedirectUrl()` hook
- `baseViewData()` — returns the keys shared by every watch page: `id`, `user_id`, `is_logged_in`, `v`, `user_interaction`, `comments_grouped`, `user_map`, `rekom`
- `commentRedirectUrl()` — defaults to `music/watch?v=...#comment-section`; `MusicWatchController` overrides it to append `&playlist_id=...`

### VideoWatchController

```php
$ctrl = new VideoWatchController($conn, $user_id, $id);
$ctrl->handleRequest();  // Handle POST (comments)
extract($ctrl->getViewData());  // → $v, $video_src, $is_hls, $subtitles, etc.
```

**Returned view data:**
| Variable | Type | Description |
|---|---|---|
| `$v` | array | Video data + uploader info |
| `$video_src` | string | Path to video file / playlist.m3u8 |
| `$is_hls` | bool | Whether video is HLS |
| `$vtt_src` | string | Path to VTT thumbnail (preview) |
| `$subtitles` | array | Detected `.vtt` subtitle tracks (src, lang, label) |
| `$comments_grouped` | array | Comments grouped by parent |
| `$user_map` | array | Comment id → username map |
| `$rekom` | mysqli_result | Other video recommendations |
| `$is_logged_in` | bool | Login status |
| `$user_interaction` | ?string | User like/dislike status |

### MusicWatchController

```php
$ctrl = new MusicWatchController($conn, $user_id, $id, $playlist_id);
$ctrl->handleRequest();
extract($ctrl->getViewData());  // getViewData() calls requireMedia() internally (redirects to index.php if not found)
```

**Returned view data:**
| Variable | Type | Description |
|---|---|---|
| `$v` | array | Audio data + uploader info |
| `$playlist_id` | int | Active playlist ID |
| `$playlist_context` | int | Playlist ID for navigation links |
| `$queue_query` | mysqli_result\|null | Playlist queue (if any) |
| `$next_song_url` | string | Next song URL |
| `$file_size_bytes` | int | Audio file size (bytes) |
| `$fmt_label` | string | Audio format label |
| `$deskripsi` | string | Audio format description |
| `$mimeType` | string | File MIME type |
| `$preloadVal` | string | Player preload value (`none`/`metadata`) |
| `$comments_grouped` | array | Comments grouped by parent |
| `$rekom` | mysqli_result | Other music recommendations |
| `$is_logged_in` | bool | Login status |
| `$user_interaction` | ?string | User like/dislike status |

### Comment Rendering Helpers (`modules/core/CommentRenderer.php`)

Comment helpers shared by the watch pages & AJAX endpoints:

| Function | Description |
|---|---|
| `render_comments($parent_id, $grouped, $level, $theme, $playlist_context)` | Nested comment rendering with 2 themes (video/music) |
| `comment_preview($grouped, $limit = 4): array` | Latest comment preview → `['text' => ..., 'latest_comment' => ?array, 'items' => array]` (up to `$limit` latest comments) |
| `render_comment_empty_state($theme): void` | "Jadilah komentar pertama" empty state, theme-aware (video=gray-300, music=gray-700) |

---

## Authentication Flow

### Login

**Endpoint:** `auth/login` (handler: `auth/login.php`)
**Method:** POST
**Auth:** None (public)

**Request:**
```html
<form method="POST" action="auth/login">
  <input type="hidden" name="csrf_token" value="...">
  <input type="text" name="username" required>
  <input type="password" name="password" required>
  <button name="login">Login</button>
</form>
```

**Response:**
- Success: Redirect to `index.php`
- Error: Render error message on login page
- Locked: Show countdown (5 minutes after 5 failed attempts)

### Logout

**Endpoint:** `auth/logout` (handler: `auth/logout.php`)
**Method:** GET
**Auth:** Required

### MFA Verification Flow

```
POST login (password correct)
  ↓
Check users.mfa_enabled == 1 && users.mfa_secret IS NOT NULL?
  ↓ Yes                           ↓ No
Save mfa_temp_uid to session      Set session directly
  ↓                                ↓
Redirect to auth/mfa-verify       Redirect to index.php
  ↓
User inputs TOTP 6-digit code
  ↓
Verify via TOTP (HMAC-SHA1, 30s step, window ±1)
  ↓ Failed
Try backup code (password_hash/bcrypt, single-use)
  ↓ Failed completely
Increment fail count → max 10 → Lock 5 minutes
  ↓ Valid
Set full session (user_id, username, role) + mfa_verified
  ↓
Remove mfa_temp_uid → Redirect to index.php
```

### Registration

**Endpoint:** `auth/register` (handler: `auth/register.php`)
**Method:** POST
**Auth:** None (public)

**Validation:**
- Username min 8 characters, alphanumeric + underscore
- Password min 8 characters
- Username must not contain "guest"
- Max 3 registrations per hour per session

**Flow:**
```
Register → CSRF Check → Validation → Insert DB (is_active=2) 
  → Wait for admin approval
```

---

## MFA Endpoints

### MFA Setup (`auth/mfa-setup`)

**Method:** POST
**Auth:** User (login required)
**Rate Limit:** None (user's own account only)

Multi-step page for enabling, managing, or disabling MFA.

#### Step 1: Generate Secret

```html
<form method="POST" action="auth/mfa-setup">
  <input type="hidden" name="csrf_token" value="...">
  <button name="generate_secret" value="1">Start MFA Setup</button>
</form>
```

**Process:**
1. Generate random 20-byte secret → Base32 encoding → `VARCHAR(64)`
2. Generate `otpauth://` URL → QR Code (local via qrcode.min.js, 100% offline)
3. Temporarily store secret in `$_SESSION['mfa_pending_secret']`
4. Show QR Code + manual entry (secret key, TOTP type, account)

#### Step 2: Verify Code

```html
<form method="POST" action="auth/mfa-setup">
  <input type="hidden" name="csrf_token" value="...">
  <input type="hidden" name="verify_code" value="1">
  <input type="text" name="code" maxlength="6" inputmode="numeric" placeholder="000000" required>
  <button type="submit">Verify & Activate</button>
</form>
```

**Response:**
- Success: Generate 8 backup codes, save to DB, redirect to backup step
- Error: "Invalid code" — stay on verify page

**Validation:**
- `preg_match('/^[0-9]{6}$/', $code)` — only 6 digits
- `verify_totp($secret, $code)` — TOTP with window ±1 (90 seconds)

| Error | Cause |
|---|---|
| `Security session expired` | Invalid CSRF token |
| `MFA setup session not found` | Session expired, restart |
| `Code must be 6 digits` | Input format invalid |
| `Invalid code` | TOTP wrong (time not synced?) |

#### Step 3: Backup Codes

After verification succeeds, 8 backup codes (each 6 numeric digits) are displayed **once**:

```html
<div class="backup-code">483920</div>
<div class="backup-code">710265</div>
<!-- ... 8 codes total -->

<button onclick="downloadBackupCodes()">Download Backup Codes (.txt)</button>
<form method="POST">
  <input type="hidden" name="csrf_token" value="...">
  <button name="backup_done" value="1">I've Saved Them</button>
</form>
```

**Backup codes stored as:**
- Database: `JSON array` of `password_hash()` (bcrypt) hashes
- Cannot be reversed (one-way hash)
- After use, hash removed from array

#### Disable MFA

If MFA is already active, the page shows an option to disable:

```html
<form method="POST" action="auth/mfa-setup">
  <input type="hidden" name="csrf_token" value="...">
  <button name="disable_mfa" value="1">Disable MFA</button>
</form>
```

**Process:** `UPDATE users SET mfa_enabled = 0, mfa_secret = NULL, mfa_backup_codes = NULL`

---

### MFA Verify (`auth/mfa-verify`)

**Method:** POST
**Auth:** Session temp (`mfa_temp_uid`)
**Rate Limit:** 10 failed attempts → lock 5 minutes

TOTP verification page shown after login if user has MFA enabled.

**Request:**
```html
<form method="POST" action="auth/mfa-verify">
  <input type="hidden" name="csrf_token" value="...">
  <input type="hidden" name="verify" value="1">
  <input type="text" name="code" maxlength="6" inputmode="numeric"
         autocomplete="one-time-code" placeholder="000000" required>
  <button type="submit">Verify</button>
</form>
```

**Process:**
1. Check `$_SESSION['mfa_temp_uid']` — if missing, redirect to login
2. Fetch `mfa_secret` + `mfa_backup_codes` from database
3. Try TOTP first (`verify_totp()`)
4. If failed, try backup code (`verify_backup_code()`)
5. If backup code valid, update DB (remove used code)
6. If valid → set full session (`user_id`, `username`, `role`, `mfa_verified=true`)
7. If failed → increment fail count, max 10 → lock 5 minutes

**Response:**
- Success: Redirect to `index.php`
- Error: Show error message on page
- Locked: Show countdown + auto-refresh when lock expires

**Error Responses:**
| Condition | Response |
|---|---|
| `mfa_temp_uid` missing + not fully logged in | Redirect to `login.php` |
| `mfa_temp_uid` missing + already logged in | Redirect to `index.php` |
| Max 10 failed attempts | Lock 5 minutes — render page with countdown + auto-refresh |
| MFA disabled in DB | Redirect to `login.php` (re-login) |
| Invalid CSRF token | Render error message on page |

**Activity Logging:**
- `mfa_verify` — MFA successful (TOTP)
- `mfa_verify_failed` — MFA failed

---

### MFA Backend Controller (`controllers/system/mfa.php`)

**Method:** POST
**Auth:** User (login required)
**Rate Limit:** Password verify: 5 attempts → lock 5 minutes (session-based)

AJAX endpoint for MFA backend operations. All requests via `fetch()` + JSON.

#### Generate Backup Codes

**Request:**
```javascript
fetch('../controllers/system/mfa.php', {
  method: 'POST',
  headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
  body: new URLSearchParams({
    action: 'generate_backup',
    csrf_token: '...',
    password: '********'  // Re-verify password
  })
});
```

**Success Response (JSON):**
```json
{
  "status": "success",
  "message": "New backup codes successfully created.",
  "codes": ["483920", "710265", ...]  // 8 codes (6 digits)
}
```

**Error Response (JSON):**
```json
{
  "status": "error",
  "message": "Wrong password."
}
```

#### Download Backup Codes as TXT

**Request:**
```javascript
const form = new FormData();
form.append('action', 'download_backup');
form.append('csrf_token', '...');
form.append('password', '********');

fetch('../controllers/system/mfa.php', { method: 'POST', body: form });
```

**Response:** File download `MEeL-backup-codes-{username}.txt` with headers:
```
Content-Type: text/plain; charset=utf-8
Content-Disposition: attachment; filename="MEeL-backup-codes-{username}.txt"
Cache-Control: no-store, private
```

**File content:**
```
MEeL — MFA Backup Codes
User: {username}
Generated: 2026-01-15 14:30:00

Each code can only be used ONCE.
Store in a safe place!

  483920
  710265
  ...
```

**Error Responses (JSON):**
| Status | Cause |
|---|---|
| `401` | User not logged in |
| `Please log in first.` | Session expired |
| `Security session expired.` | Invalid CSRF token |
| `User not found.` | User ID not in DB |
| `MFA not enabled.` | User hasn't set up MFA |
| `Wrong password.` | Password verification failed |
| `Too many attempts...` | Rate limit (5 failures → 5 min) |
| `Unknown action.` | Invalid `action` parameter |

---

### Admin MFA Reset (`admin/mfa-reset` + `controllers/admin/admin_actions.php`)

**Method:** POST (form submission, not GET link)
**Auth:** Admin only
**Rate Limit:** None

Admins can reset MFA for users who lost access to their Authenticator app.

#### View Users with MFA

Page `admin/mfa-reset` shows a list of users with MFA enabled:

| Column | Description |
|---|---|
| Username | User name + ID |
| Role | Admin/Member/User (color badge) |
| Status | Active/Pending |
| Last Activity | Last active time |
| Action | "Reset MFA" button (not for other admins) |

**Stats header:** `{total_mfa} / {total_all} users have MFA enabled`

#### Reset MFA Action

**Trigger:** Click "Reset MFA" → SweetAlert2 confirmation → POST form submission

```
POST admin/mfa-reset (form: reset_mfa=1, user_id=123, csrf_token=...)
  ↓
die(include admin_actions.php)
  ↓
Check admin role → Check target user → Check target is not admin
  ↓
UPDATE users SET mfa_enabled=0, mfa_secret=NULL, mfa_backup_codes=NULL WHERE id=?
  ↓
log_activity(admin_id, 'reset_mfa', 'user', target_id)
  ↓
Redirect to admin/mfa-reset?msg=reset_ok&user={username}
```

**Response Messages:**
| Message | Description |
|---|---|
| `reset_ok` | ✅ MFA successfully reset |
| `csrf_invalid` | ❌ Invalid CSRF token |
| `user_not_found` | ❌ User ID not found |
| `cannot_reset_admin` | ❌ Cannot reset another admin's MFA |
| `reset_failed` | ❌ Query failed |

**Security:**
- Admins **cannot** reset another admin's MFA
- Admins can only reset users with role `member`, `user`, or `guest`
- Action logged in `activity_log` with action `reset_mfa`
- No special rate limit for admin

---

## Media Interaction Endpoints

### Like/Dislike

**Endpoint:** `api/like` (handler: `controllers/api/like.php`)
**Method:** POST (via HTMX)
**Auth:** User (non-guest, active)
**Rate Limit:** 30 requests per minute per user

**Request (via HTMX hx-vals):**
```json
{
  "id": 123,
  "media_type": "video",
  "type": "like"
}
```

| Parameter | Type | Description |
|---|---|---|
| `id` | int | Media ID (video/music) |
| `media_type` | string | `video` or `music` |
| `type` | string | `like` or `dislike` |

**Response:** HTML fragment (button container with updated counts):
```html
<div id="like-dislike-container" class="flex items-center gap-2">
  <button class="...">Like <span>42</span></button>
  <button class="...">Dislike <span>3</span></button>
</div>
```

**Error Responses:**
- `401 Unauthorized` — User not logged in
- `403 Forbidden` — User inactive/guest
- `429 Too Many Requests` — Rate limit exceeded (HTMX HTML snippet with "⏱️ Wait Xs" badge)

### Delete Comment

**Endpoint:** `api/delete-comment` (handler: `controllers/api/delete_comment.php`)
**Method:** POST only (GET returns 405)
**Auth:** User (comment owner, media uploader, or admin)
**Rate Limit:** 10 requests per minute per user

**Request (HTMX):**
```html
<form method="POST" hx-post="api/delete-comment" hx-target="#comment-section">
  <input type="hidden" name="csrf_token" value="...">
  <input type="hidden" name="id" value="123">
  <input type="hidden" name="media_type" value="video">
  <input type="hidden" name="media_id" value="456">
  <button type="submit">Delete</button>
</form>
```

**Response:**
- Success (AJAX): Re-rendered comment section HTML
- Success (non-AJAX): Redirect to referrer with flash message
- Error: Error message in HTML or redirect
- `405 Method Not Allowed` — non-POST request
- `429 Too Many Requests` — Rate limit exceeded

### Auto Metadata

**Endpoint:** `api/auto-metadata` (handler: `controllers/api/auto_metadata.php`)
**Method:** POST
**Auth:** User (login required)
**Rate Limit:** 5 requests per hour per user (CPU-intensive: runs ffprobe + ffmpeg)

The music/video upload pages use this endpoint to fill metadata automatically. The endpoint reads metadata from an uploaded file (`audio` for music, `video` for video) via ffprobe, plus embedded XMP packets. Generated covers are always JPEG (`cover_mime: image/jpeg`). Format-level and stream-level tags are merged, tag names are matched case-insensitively, and noisy comments (`iTunNORM`, `iTunSMPB`, `ID3v1 Comment`) are skipped. Line breaks and blank lines in the description are preserved, while title/artist are collapsed to a single line. Recognized sources include ID3 (`COMM`, `TIT3`, `USLT`, `TXXX`), Vorbis comments (`DESCRIPTION`, `COMMENT`), QuickTime ItemList (`desc`, `ldes`), Matroska `DESCRIPTION`, and XMP `dc:description`/`dc:title`/`dc:creator`. Size limits: music 50 MB (user) / 200 MB (admin), video up to `MEEL_MAX_DOWNLOAD_BYTES` (2 GB).
```json
// Response
{
  "status": "success",
  "title": "Title",
  "artist": "Artist",
  "album": "Album",
  "description": "Description...",
  "cover": "<base64 JPEG or empty string>",
  "cover_mime": "image/jpeg",
  "duration": 360,
  "is_video": false
}
```
Errors are returned as JSON `{ "status": "error", "message": "..." }` with HTTP status 400 (file/format/upload error), 401, 403, 413 (size limit or `post_max_size`), 429 (rate limit), or 500 (ffprobe/temp file failure). Temporary files and folders are always cleaned up after the request finishes.

### PDF Proxy

**Endpoint:** `api/pdf?id=123` (handler: `controllers/api/pdf.php`)
**Method:** GET
**Auth:** User/Admin

Streams PDF for book viewer with access protection:
```php
// PDF file access protection — cannot be accessed directly from URL
header("Content-Type: application/pdf");

// X-Sendfile acceleration: Apache sends file directly from disk
// (Range/206 handled by Apache), PHP doesn't read file contents
if (meel_xsendfile_ready($file_path)) {
    header('X-Sendfile: ' . meel_xsendfile_header($file_path));
    exit;
}
readfile($file_path);
```

### Download Transcode

**Endpoint:** `api/download-transcode` (handler: `controllers/api/download_transcode.php`)
**Method:** GET
**Auth:** User (login required)

Downloads transcoded video→audio files with proper Content-Disposition headers.

**Parameters:**
| Parameter | Type | Description |
|---|---|---|
| `file` | string | Transcoded filename (e.g. `song-title.mp3`) |
| `title` | string | Original media title (used for download filename) |

**File validation:**
- Extension whitelist: `mp3`, `ogg`, `m4a`, `opus`
- Minimum file size: 10KB (rejects corrupt/stub files)
- `basename()` path traversal protection

**Response headers:**
- `Content-Type`: correct MIME type for the format
- `Content-Disposition`: `attachment` with UTF-8 filename (RFC 5987)
- `X-Accel-Buffering: no` (disable proxy buffering)
- `Accept-Ranges: bytes` + `X-Sendfile` (if acceleration active — Apache
  sends file from `/dev/shm/meel/transcode`; without acceleration: `Accept-Ranges: none`)

**Error codes:**
| Code | Meaning |
|---|---|
| `400` | Missing/invalid parameters |
| `401` | Not logged in |
| `404` | File not found or expired |
| `410` | File invalid/too small (corrupt cache — re-transcode) |
| `500` | Database error |

---

## Upload Endpoints

### Upload Video (Local)

**Endpoint:** `video/upload` (handler: `video/upload.php`)
**Method:** POST
**Auth:** User/Admin

**Form Data:**
```html
<form enctype="multipart/form-data">
  <input type="file" name="video" accept=".mp4,.webm,.mkv">
  <input type="text" name="title">
  <input type="text" name="description">
  <input type="file" name="thumbnail" accept="image/*">
</form>
```

### Upload Music (Local)

**Endpoint:** `music/upload` (handler: `music/upload.php`)
**Method:** POST
**Auth:** User/Admin

**Form Data:**
```html
<form enctype="multipart/form-data">
  <input type="file" name="media" accept=".mp3,.ogg,.flac,.wav,.m4a">
  <input type="text" name="title">
  <input type="text" name="artist">
  <input type="text" name="album">
  <input type="file" name="thumbnail" accept="image/*">
</form>
```

### Upload Book

**Endpoint:** `books/upload` (handler: `books/upload.php`)
**Method:** POST
**Auth:** User/Admin

**Form Data:**
```html
<form enctype="multipart/form-data">
  <input type="file" name="book_file" accept=".pdf,.zip,.cbz">
  <input type="text" name="title">
  <input type="text" name="author">
  <select name="type">
    <option value="manga">Manga</option>
    <option value="pdf">PDF</option>
  </select>
  <input type="file" name="thumbnail">
</form>
```

### Advanced Upload (yt-dlp URL)

**Endpoint:** `upload` (handler: `upload_advanced.php`)
**Method:** POST
**Auth:** Admin

**Form Data:**
```html
<form method="POST">
  <input type="hidden" name="csrf_token" value="...">
  <input type="url" name="url" placeholder="https://youtube.com/watch?v=...">
  <input type="radio" name="type" value="video"> Video
  <input type="radio" name="type" value="music"> Music
  <button name="start_upload">Start Upload</button>
</form>
```

**Response:** Real-time streaming via overlay (`partials/ui.php`):
```
Phase 1: Download (progress bar, speed, ETA)
Phase 2: Transcode (HLS segments visualization)
Phase 3: Sprite (VTT generation)
Phase 4: Done (links to media)
```

### Transcode Video → Audio

**Endpoint:** `transcode.php`
**Method:** POST
**Auth:** User/Admin

**Form Data:**
```html
<form method="POST">
  <input type="number" name="video_id" placeholder="Video ID">
  <select name="format">
    <option value="mp3">MP3 (128kbps)</option>
    <option value="ogg">OGG (Opus)</option>
    <option value="m4a">M4A (AAC)</option>
  </select>
  <button name="start_transcode">Start Transcode</button>
</form>
```

**Response:** Download link to converted file

---

## Media Streaming Endpoints

All media bytes are served through PHP endpoints that delegate to one shared function, `meel_serve_media_file()` (`modules/core/helpers/storage.php`). Raw paths like `/video/upload/...` are internal rewrites from the root `.htaccess` — there is no direct file access.

| Endpoint | Serves | Auth / Gate |
|---|---|---|
| `video/stream.php` | HLS playlists (`.m3u8`), segments (`.ts`), subtitles (`.vtt`), thumbnails | Public + HLS referer gate (`hls_gate => true`) |
| `video/stream.php?preview=<id>` | HLS playlist URL for card previews (JSON `{"url": ...}`) | Card session token (`video_previews`, 12 hours) + `authorize_stream()` |
| `music/file.php` | Audio files, thumbnails (raw `upload/...` paths) | Public |
| `music/stream.php` | Audio by media ID (`?id=`) with referer gate + `is_stream_authorized()` | Public (referer-gated) |
| `books/file.php` | Manga images, PDFs | **Login required** (`auth/auth.php`) |

### Common Behavior (`meel_serve_media_file()`)

- **Path validation:** traversal (`..`) and null bytes → `403`; resolved path must stay inside the module upload root via `realpath()` containment, otherwise `404`.
- **Extension whitelist:** `m3u8, ts, vtt, mp4, webm, mkv, jpg, jpeg, png, webp, gif, pdf, mp3, ogg, m4a, flac, wav, opus` — anything else → `403`.
- **MIME mapping:** automatic per extension (e.g., `m3u8` → `application/vnd.apple.mpegurl`, `ts` → `video/mp2t`).
- **Range requests:** `Range: bytes=...` → `206 Partial Content` with `Accept-Ranges`/`Content-Range` — enables HLS segment seeking and audio scrubbing.
- **Output buffer cleanup:** `ob_end_clean` + `ob_implicit_flush` before streaming to prevent binary corruption.

### Video Thumbnail Sizes

Video uploads produce **two** thumbnail sizes at once (via `meel_ffmpeg_thumbnail_webp()` in `modules/core/Uploader.php`):

| File | Width | Used by |
|---|---|---|
| `<name>_thumb.webp` | 1280px | player poster (`data-poster`) and the OG image |
| `<name>_thumb_sm.webp` | 256px | watch sidebar (128px slot) and library grid cards |

There is **no cache and no on-demand variant layer** — both files are written once during upload, so storage does not grow on its own. `video_thumbnail_sm($thumbnail)` returns the small filename when it exists, otherwise the original name, so thumbnails uploaded before this change keep rendering correctly (just without the byte saving). Naming inserts `_sm` before the extension regardless of the source naming, because existing thumbnails in storage are not consistently named (`*_thumb.webp`, `*_vthumb.jpg`, `*.png`, …).

One-off backfill for pre-existing media:

### HLS Referer Gate (video)

`video/stream.php?f=...` passes `hls_gate => true`. Requests for paths under `video/` must carry a same-host `Referer` from a video page (`/video`, `/video/watch`, `/video/index`, `/video/beranda`); otherwise the request is redirected to `err/?code=denied`. This prevents third-party sites from hotlinking HLS segments.

### Video Preview by ID

`video/stream.php?preview=<id>` is called by video cards (`video/cards.php`) through the `data-video-preview` attribute. It requires the session token `$_SESSION['video_previews'][$id]`, created when the card is rendered and expiring after 43200 seconds (12 hours); without it the request returns `403`. Only videos whose filename matches the HLS pattern `^video/[^/]+/[^/]+\.m3u8$` are accepted (otherwise `404`). After `authorize_stream($id)` and `meel_register_stream_path()`, the preview token is extended (sliding refresh) and the response is JSON `{ "url": "<HLS path>" }` with `Content-Type: application/json` and `Cache-Control: private, no-store` — not the media file itself.

### Music Stream by ID

`music/stream.php?id=<music_id>` — referer must be same-host and from `/music`, `/admin`, or `/profile`; then `is_stream_authorized($id)` runs before the file is resolved via `MediaViewer` and served as `file/<filename>`. Both `video/stream.php` and `music/stream.php` call `session_write_close()` before streaming so parallel segment/audio requests don't block each other on the PHP session file lock.

### Error Responses

| Status | Condition |
|---|---|
| `400` | Missing `f` / invalid `id` parameter |
| `403` | Path traversal, disallowed extension, failed referer gate (redirect) |
| `404` | File not found (or escaped the upload root) |
| `503` | Storage base path unavailable |

---

## Profile Endpoints

### Edit Profile

**Endpoint:** `profile/edit` (handler: `controllers/profile/profile_edit.php`)
**Method:** POST
**Auth:** User

**Form Data:**
```html
<form enctype="multipart/form-data" method="POST">
  <textarea name="bio" placeholder="Bio..."></textarea>
  <input type="file" name="avatar" accept="image/*">
  <button name="update_profile">Save</button>
</form>
```

**Process:**
1. Update bio in database
2. Upload & compress avatar (400px max, JPEG quality 80)
3. Save as `user_[id].jpg`

### View Profile

**Endpoint:** `profile/{username}` (handler: `profile/index.php`; legacy `profile/?u=username` 301-redirects to it)
**Method:** GET
**Auth:** Public

**Query Parameters:**
| Parameter | Values | Default | Description |
|---|---|---|---|
| `tab` | `all`, `video`, `music` | `all` | Content filter tab |

**Profile as Channel:** Profile page doubles as a public channel. For logged-in users, it renders a content grid (initial batch: 12 items) with HTMX-powered infinite scroll. Guest profiles see only the profile card without content tabs or grid.

**Canonical Redirects:**
- `profile/?u=X` → 301 → `profile/X`
- `profile/<user>/<all|video|music>` → 301 → `profile/<user>?tab=<type>`

### Profile Channel (HTMX Load More)

**Endpoint:** `profile/channel-more` (handler: `profile/channel_more.php`)
**Method:** GET
**Auth:** Public

| Parameter | Required | Description |
|---|---|---|
| `u` | Yes | Target username |
| `tab` | No | `all` (default), `video`, `music` |
| `offset` | Yes | Pagination offset (starts at 12, +12 per batch) |

Returns an HTML fragment with content cards (from the `profile/content_card.php` partial) **plus a replacement sentinel** `#channel-more-area` carrying `hx-trigger='revealed'`, or the end box **Konten Habis · Semua konten sudah ditampilkan** on the final batch. Used by `profile/index.php` via `hx-get` for infinite scroll — no click button.

> Each batch loads automatically once the sentinel enters the viewport (`revealed` pattern, same as `video/load-more` and `music/load-more`). On a failed request, `assets/js/shared/sentinel-retry.js` drops `data-hx-revealed` so the next scroll retries. An empty batch also renders the end box, so the chain never loops.

### Media Deletion & Cleanup

**File:** `controllers/profile/fun-manage.php` (function-based)

| Function | Description |
|---|---|
| `handleDeleteVideo(int $id, int $user_id, mysqli $conn): array` | Delete video + HLS segments + DB record |
| `handleDeleteMusic(int $id, int $user_id, mysqli $conn): array` | Delete audio file + thumbnail + DB record |
| `savePendingDeletions(array $pending): void` | Save pending deletion queue (batch) |
| `cleanupPendingDeletions(): int` | Execute pending deletion queue |
| `removeDirectoryRecursive(string $dir): void` | Delete directory recursively (HLS segments) |
| `logActivity(mysqli $conn, int $user_id, string $action, string $media_type, int $media_id): void` | Log deletion activity |

**Flow delete video:**
```
handleDeleteVideo()
  → Delete HLS files (.m3u8, .ts) in storage
  → Delete thumbnail
  → DELETE FROM video WHERE id = ?
  → logActivity()
```

---

## Admin Endpoints

### User Management

> ⚠️ All actions below are **POST forms with CSRF token** (they were migrated
> from GET links — a GET link can be triggered by an `<img>` tag).

| Action | Parameter | Method | Description |
|---|---|---|---|
| Approve User | `approve_id` | POST | Set `is_active=1` |
| Reject User | `reject_id` | POST | Delete user (pending) |
| Delete User | `delete_user_id` | POST | Delete user (non-admin) |
| Kick User | `kick_user` | POST | Force user offline |

### IP Ban Management

| Action | Parameter | Method | Description |
|---|---|---|---|
| Ban IP | `ban_ip=1` + `ip_target` + `ban_reason` | POST | Insert into ip_ban |
| Unban IP | `unban_ip` | POST | Delete from ip_ban |

Every POST must carry `csrf_token`.

### Queue Management

| Action | Parameter | Method | Description |
|---|---|---|---|
| Clean Stuck | `clean_stuck_queues=1` | POST | Delete all stuck queues |
| Force Stop | `force_stop_queue=1` + `queue_id` + `task_type` | POST | Stop specific queue |

### Orphan File Cleanup

| Action | Parameter | Method | Description |
|---|---|---|---|
| Clean Orphans | `clean_orphans=1` + `files_to_delete` (JSON) | POST | Delete files not in DB |
| Recheck | `recheck_orphans=1` | POST | Drop the scan cache and show fresh results |

Scan results are cached in `temp/cache/admin_orphans.json` for **120 seconds** (`checked_at`, `orphans`, `variant_count`, `variant_bytes`) — scanning 13,686 files only takes ~40 ms, so a short TTL prevents repeated scans without holding stale data. The cache is also dropped automatically by `meel_invalidate_media_stats_cache()` whenever media changes (upload/delete), so the panel is accurate immediately without waiting out the TTL or clicking "Cek Ulang".

> **Thumbnail variants are not orphans.** Every video has two thumbnail files in `video/upload/thumbnail/`: `<stem>.<ext>` (the original, registered in `video.thumbnail`) and `<stem>_sm.webp` (a derived 256px variant). The variant is written once during upload (`Uploader.php`) and used at render time by `video_thumbnail_sm()`, which matches on stem — so it is deliberately **not** registered in the DB. The scanner excludes the `_sm.<ext>` pattern in all three thumbnail directories (video, music, books) and reports the count as an info line rather than as orphans.
>
> **Double guard before deleting.** Because the list comes from a cache, `clean_orphans` re-queries the DB before `unlink`: `_sm` variants, files that turn out to be registered (`video.thumbnail`, `music.filename`, `books.thumbnail`), and files inside still-live folders (`video.filename`, `books.path_folder`) are counted as *skipped*, never deleted.

### Guest Cleanup

| Action | Parameter | Method | Description |
|---|---|---|---|
| Clear Guests | `clear_all_guests=1` | POST | Delete inactive guests |

### Content Management

| Action | Endpoint | Description |
|---|---|---|
| Edit Video | `admin/edit-video?id=123` (admin) / `profile/edit-video?id=123` (owner non-admin) | Edit title, description, delete |
| Edit Music | `admin/edit-music?id=123` (admin) / `profile/edit-music?id=123` (owner non-admin) | Edit title, artist, album, delete |
| Update Log | `controllers/UpdateManager.php` | CRUD changelog entries |

---

## HTMX Endpoints

### Video Search

**Trigger:** Enter key on search input
**Request:** `video/search?q=keyword` (handler: `video/search_video.php`)
**Target:** `#video-container`
**Swap:** `innerHTML`

Search results embed the same `#load-more-area` sentinel — infinite scroll continues with the current query (`search?search=…&exclude=…&offset=+15`).

### Video Load More (Infinite Scroll)

**Trigger:** Auto-scroll — sentinel `#load-more-area` with `hx-trigger="revealed"` (fires when the sentinel enters the viewport; the "Load More" button was removed)
**Request:** `video/load-more?offset=15&page=N` (handler: `video/load_more.php`)
**Target:** `#load-more-area` (itself)
**Swap:** `outerHTML`
**Response:** 15 cards + a replacement sentinel (the chain continues automatically), or the end box **"Out Of Content · Konten sudah tidak ada lagi"** when `offset + limit ≥ total`. An empty response also renders the end box.

Watch sidebar recommendations use the same auto-load pattern: a `.rec-sentinel` with `hx-trigger="revealed"` appends to `#recommendation-column` (`search?exclude=<id>`, swap `beforeend`).

### Music Search

**Trigger:** Enter key on search input
**Request:** `music/search?q=keyword` (handler: `music/search_music.php`)
**Target:** `#music-list`
**Swap:** `innerHTML`

Search results embed their own sentinel `#load-more-music-search` (separate id, so the post-search cleanup of `#load-more-music` doesn't disable it) — infinite scroll continues with the current query (`search?search=…&exclude=…&offset=+10`).

### Music Load More (Infinite Scroll)

**Trigger:** Auto-scroll — sentinel `#load-more-music` (inside `#music-list`) with `hx-trigger="revealed"`
**Request:** `music/load-more?offset=10&page=N&format=all&artist=all` (handler: `music/load_more_music.php`)
**Target:** `#load-more-music` (itself)
**Swap:** `outerHTML`
**Response:** 10 cards + a replacement sentinel (the chain continues automatically), or the end box **"Out Of Content · Konten sudah tidak ada lagi"** at the end of results.
**Note:** The sentinel id must be kept — CSS `overflow-anchor: none` on `#load-more-music` and the `isFromLoadMore` check in `assets/js/music/index/index.js` depend on it.

Watch sidebar recommendations use the same auto-load pattern: a `.rec-sentinel` with `hx-trigger="revealed"` appends to `#music-recommendation-column` (`search?exclude=<id>`, swap `beforeend`).

### Unified Search

**Trigger:** HUB homepage search form
**Request:** `search?q=keyword&semantic=1` (handler: `search.php`)
**Target:** `#search-results`; the sentinel swaps itself with `outerHTML`

Video and music share **one relevance order** with no 5-result cap — 30 cards per page. Cards are uniform: a `VIDEO`/`MUSIK` badge, the artist for music and the uploader for video. Keyword matches come first; the model runs only when keyword search is empty for both kinds and `semantic=1` is present.

| Request | Response |
|---|---|
| `search?q=keyword&semantic=1` | Full `/search` page. Cards render into `#search-results`, and the last batch embeds the `#search-more` sentinel. |
| `search?q=…&offset=30&partial=1` | Card fragment only, no page layout. The `#search-more` sentinel uses `hx-trigger="revealed"`, targets itself, and swaps `outerHTML`. Results are cached in the session, so paging never re-calls the model. |
| `api/unified-search?q=…&semantic=1` | Handler `controllers/api/unified_search.php` — parser-friendly HTML for API/QA consumers, returning the combined results with no 5-result cap. |

**Parameters:**

| Parameter | Required | Description |
|---|---|---|
| `q` | Yes | Keyword (minimum 2 characters) |
| `semantic` | No | `1` enables the embedding fallback when keyword results are empty |
| `offset` | No | Pagination offset (starts at 30, +30 per batch) |
| `partial` | No | `1` returns only the card fragment |

### Books Search

**Trigger:** Search input
**Request:** `books/search?q=keyword&type=all&offset=0` (handler: `books/search_books.php`)
**Target:** `#book-grid`
**Swap:** `innerHTML`
**Server-side pagination** via `BookRepository::searchBooks()` (24 per page).

### Like/Dislike (HTMX swap)

**Trigger:** Click like/dislike button
**Request:** `api/like` (handler: `controllers/api/like.php`) with `hx-vals`
**Target:** `#like-dislike-container`
**Swap:** `outerHTML`

---

## Chess Multiplayer Endpoints (`arcade/chess/controller/`)

Real-time LAN chess polling API. **All endpoints require login** (JSON `401` +
`login_required: true`) and **CSRF** on state-changing calls.

| Endpoint | Method | Auth | Description |
|---|---|---|---|
| `create_room.php` | POST | login + CSRF | Create room, return 6-char room code + color `white` |
| `join_room.php` | POST | login + CSRF | Join room with code (`room` + `csrf_token` in FormData) |
| `save_move.php` | POST | login + CSRF (JSON body) | Save move with legal move validation; token never stored in `move_data` |
| `get_move.php?room=X&last=N` | GET | login | Poll moves + opponent connectivity: `{moves, opponent_online}` |
| `check_room_status.php?room=X` | GET | login | Room status: waiting/playing/ended |
| `game_action.php` | POST | login + CSRF | `resign`, `draw_offer`, `draw_accept`, `draw_decline`, `disconnect_win` (claim win — server verifies opponent offline via `users.last_activity`), `game_over` (client records checkmate/stalemate so finished games are kept) |

Client helpers live in `arcade/chess/assets/js/api.js` — on `401` it redirects to login.

---

## Health Check

**Endpoint:** `GET api/health` (handler: `controllers/api/health.php`)

Public, unauthenticated endpoint for external monitoring. Returns JSON `{ "status": "ok" | "degraded", "checks": { "database", "storage", "ffmpeg", "ffprobe" }, "timestamp" }` with `Cache-Control: no-store`. HTTP `200` when all dependencies are ready, `503` when any fails (including unavailable database). Never returns credentials or server paths.

## Rhythm Game Endpoints (MEeL!Mania, `arcade/rhythm/api/`)

4-lane rhythm game API (osu!mania-inspired). All endpoints return JSON;
upload/delete require **login + CSRF** (`config.php` calls `meel_boot_session()`
and the same auth helpers as the other modules).

| Endpoint | Method | Auth | Description |
|---|---|---|---|
| `arcade/rhythm/api/songs` | GET | public | Song list (builtin + custom) — `sort` (`bpm`/`difficulty`/`newest`/`plays`/`default`), `user_id`, `search`; limit 100; response `{songs, total, builtin_count, custom_count}` |
| `arcade/rhythm/api/beatmap?id=X` | GET | public | Fetch beatmap — builtin slug (`songs/<id>/beatmap.json`) or custom numeric ID (increments `play_count`); response `{id, type, title, artist, bpm, difficulty, duration, note_count, beatmap, audio_url, cover_url}` |
| `arcade/rhythm/api/upload` | POST | login + CSRF | Upload custom song — non-admin max **10/hour**; MP3/OGG/OPUS/FLAC/WAV ≤ 20MB & ≤ 5 min; beatmap 10–5000 notes (validates `t`/`l`/`e`, sorted by time); FLAC auto-transcoded to Opus; cover (JPG/PNG/GIF/WebP ≤ 5MB) → WebP 512px; supports edit (`song_id`) |
| `arcade/rhythm/api/delete` | POST | login + CSRF | Delete custom song — owner or admin; removes audio + cover + beatmap.json + DB record (transactional) |

> ⚠️ The `arcade_song` & `arcade_score` tables come from `arcade/rhythm/migration.sql`
> (separate from `database/schema.sql` / `database/migrate.php`).

---

## Notification API

### Notification Endpoints (`api/notification.php`)

**Auth:** User (login required)

| Action | Method | CSRF | Description |
|---|---|---|---|
| `unread_count` | GET | No | Returns `{count: int}` — number of unread notifications |
| `list` | GET | No | Returns `{ok, list, count}` — notification list (limit 1–50) |
| `mark_read` | POST | Yes | Mark single notification as read (`id` param) |
| `mark_all_read` | POST | Yes | Mark all user notifications as read |
| `delete` | POST | Yes | Delete single notification (`id` param) |
| `delete_all` | POST | Yes | Delete all user notifications |

State-changing actions (mark_read, mark_all_read, delete, delete_all) enforce POST method and CSRF token verification. GET requests return HTTP 405.

**Notification types:**
| Type | Trigger | Link Target |
|---|---|---|
| `like` | User liked your video/music | `/video/watch?v=ID` or `/music/watch?v=ID` |
| `reply` | User replied to your comment | `/video/watch?v=ID` or `/music/watch?v=ID` |
| `admin_chat` | Admin sent a chat message | — |

---

## Chat API

### Chat Endpoints (`api/chat.php`)

#### User Chat (Real-time)

**Auth:** User (login required)

| Action | Method | CSRF | Description |
|---|---|---|---|
| `list` | GET | No | Get chat messages (params: `after_id`, `limit`) |
| `send` | POST | Yes | Send chat message (params: `message`, `csrf_token`) |
| `delete` | POST | Yes | Delete own message (params: `id`) — ownership validation |

**Database Schema:**
```sql
CREATE TABLE chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

**HTMX Polling:** Client polls every 3 seconds for new messages using `HX-Get` with `after_id` parameter.

#### Admin Chat

**Auth:** Admin only (`is_admin()` check)

| Action | Method | CSRF | Description |
|---|---|---|---|
| `recent` | GET | No | List of users with recent chat messages |
| `get` | GET | No | Get chat messages for a specific user (`user_id` param) |
| `users` | GET | No | Search users for chat (`q` param, excludes admin/guest/pending) |
| `send` | POST | Yes | Send message to user (`user_id`, `message`) |
| `delete` | POST | Yes | Delete admin message (`user_id`, `index`) |

Admin chat storage: JSON files in `storage/chats/{user_id}/isipesan.json`

**Rate Limiting:** 30 messages per minute per user.

---

## Drive API

### Upload File

**Endpoint:** `drive/upload` (handler: `drive/upload.php`)
**Method:** POST
**Auth:** Member/Admin

**Form Data:**
```html
<form method="POST" enctype="multipart/form-data">
  <input type="hidden" name="csrf_token" value="...">
  <input type="hidden" name="scope" value="public|private">
  <input type="file" name="file_drive">
  <button name="submit_upload">Upload</button>
</form>
```

### Download File

**Endpoint:** `drive/download?file=xxx&type=video&scope=public&csrf_token=...` (handler: `drive/download.php`)
**Method:** GET
**Auth:** Member/Admin

### Delete File

**Endpoint:** `drive/delete` (handler: `drive/delete.php`)
**Method:** POST
**Auth:** Member/Admin

**Form Data:**
```html
<form method="POST">
  <input type="hidden" name="csrf_token" value="...">
  <input type="hidden" name="file" value="filename.mp4">
  <input type="hidden" name="type" value="video">
  <input type="hidden" name="scope" value="public">
  <button type="submit">Delete</button>
</form>
```

---

## Theme Endpoints

### Theme Preference

**Endpoint:** `api/theme.php`
**Method:** GET / POST
**Auth:** User (login required)

#### GET — Read Preference

**Response:**
```json
{
  "theme": "dark"
}
```

#### POST — Update Preference

**Request Body:**
```json
{
  "theme": "light",
  "csrf_token": "..."
}
```

**Response:**
```json
{
  "ok": true,
  "theme": "light"
}
```

**Storage:**
- Client: `localStorage` (source of truth, anti-flash)
- Server: `users.custom_theme` column (sync for logged-in users)

---

## Error Response Codes

| Code | Description | Cause |
|---|---|---|
| 401 | Unauthorized | User not logged in |
| 403 | Forbidden | Inactive/guest user, IP banned |
| 404 | Not Found | Media/comment not found |
| 405 | Method Not Allowed | HTTP method not supported |
| 429 | Too Many Requests | Rate limit exceeded (like: 30/min, comment: 10/min) |
| 500 | Server Error | Database error, FFmpeg failure |
| 503 | Service Unavailable | HDD offline, server busy |

---

<div align="center">
  <sub><a href="index.md">← Back to Documentation Index</a></sub>
</div>
