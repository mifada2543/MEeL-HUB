# 🚀 MEeL Installation Guide

Steps to set up MEeL on your local server.

---

## Table of Contents

- [⚡ Automatic Installer (install.sh)](#-automatic-installer-installsh)
- [Database Backup and Restore](#database-backup-and-restore)
- [System Requirements](#system-requirements)
- [Minimum vs Optional Path](#minimum-vs-optional-path)
- [Step-by-Step Installation](#step-by-step-installation)
- [Installation Verification](#installation-verification)
- [Installation Troubleshooting](#installation-troubleshooting)

---

## ⚡ Automatic Installer (install.sh)

An automatic installer that runs most steps of this guide in a single command (tested on Ubuntu/Debian):

```bash
./install.sh                 # interactive mode (asks for configuration)
./install.sh --yes           # non-interactive, uses all defaults
./install.sh --hdd=/path     # set MEEL_HDD_BASE directly
./install.sh --skip-apt      # skip system package installation (already present)
./install.sh --skip-ytdlp    # skip yt-dlp download (install manually)
./install.sh --with-ai=auto  # optional: Vulkan when validation passes, otherwise CPU
./install.sh --with-ai=cpu   # force CPU without downloading Vulkan components
./install.sh --with-ai=vulkan # force Vulkan; fails when no GPU is available
./install.sh --xsendfile     # enable MEEL_USE_XSENDFILE (requires Apache mod_xsendfile)
```

The AI add-on is available for Linux `x86_64` only. `auto` checks for the Vulkan
loader, ICDs, and a render node before downloading, then validates the package
with `llama-server --list-devices`. Software GPUs such as lavapipe do not count.
If Vulkan validation fails, `auto` installs CPU and records the reason; explicit
`vulkan` never switches silently. The validated backend and device are stored
in `auth/settings.php` (`MEEL_AI_MODE`, `MEEL_AI_DEVICE`). Without `--with-ai`,
the add-on and existing AI settings remain unchanged.

The installer is self-contained and runs three phases before the database steps:

- **Phase 0 — Preflight:** detects the OS, PHP, Apache/XAMPP, MariaDB, the
  service manager (systemd/sysv/openrc/XAMPP), and the database mode
  (local/remote).
- **Phase 1 — Dependency validation:** confirms PHP 8.2+, required extensions,
  Apache, the MariaDB client, and a service manager. `--skip-apt` only skips
  package installation, not validation; `--dry-run` changes nothing.
- **Phase 2 — Service bootstrap:** starts Apache (and local MariaDB when the DB
  is not remote), waits for the DB to be ready, verifies the connection and the
  HTTP probe, then enables services at boot when supported. A failure stops the
  installer before database setup.

### Two install modes

| Mode | Command | For |
|---|---|---|
| **Quick** (default) | `./install.sh` | New users. Everything detectable is filled in automatically |
| **Advanced** | `./install.sh --advanced` | Users who want to choose DB, storage, vhost, and modules |

Quick uses safe defaults for routine questions and only stops for questions that truly need input (plan approval and the admin account). Advanced exposes the existing technical flags; if `--db-host`, `--db-name`, `--db-user`, and `--db-pass` are not supplied, the installer asks for database credentials before building the plan. `--yes` remains non-interactive and requires `--admin-user` and `--admin-pass` to create the admin account.

### Plan before any change

After environment inspection, the installer shows an **Installation Plan**: the real list of changes (packages, database, storage, configuration, verification). Review it again with `[D]`, continue with `[Y]`, or cancel with `[N]`. Nothing changes on the system before the plan is approved. Risky actions (for example overwriting an existing VirtualHost or an `auth/settings.php` that differs from the template) ask for a separate typed `yes`; non-interactive mode requires `MEEL_NONINTERACTIVE_RISK_OK=true`.

### Logs, summary, and resume

- Logs and reports live in `logs/installation/` (`install-*.log`, `environment-report.txt`, `installation-plan.txt`) with `750`/`640` permissions, not reachable from the web.
- Every stage ends with a `DONE`/`FAILED` state and its duration.
- On failure the installer shows the failed stage and the reason. Continue with `./install.sh --resume`.
- The final screen shows status, runtime, database, storage, the real access URL, and the log path. `SUCCESS` appears only when deployment verification passes.

### Try MEeL for the First Time

1. Prepare Linux with PHP 8.2+ and MariaDB/MySQL (or XAMPP).
2. Clone the repo and run `./install.sh`.
3. Read **Environment Inspection** and **Installation Plan**, then press `Y`.
4. Enter the admin account when asked. Passwords are not echoed and not logged.
5. Wait for the **MEeL INSTALLATION COMPLETE** screen, then open the printed URL.
6. If it fails, read the stage and reason, fix it, then run `./install.sh --resume`.

Steps it runs (idempotent for most of them):

1. **Check dependencies** — PHP 8.2+ with the `mysqli`, `pdo_mysql`,
   `fileinfo`, `mbstring`, `intl`, `gd`, `zip`, `xml`, `curl` extensions, plus
   MariaDB/MySQL; installed via apt when needed (`--skip-apt` to skip).
2. **Database setup** — schema has no CREATE DATABASE/USE; installer creates DB if missing and imports schema.sql with explicit DB name. Original schema unchanged. If schema contains USE/CREATE DATABASE, installer warns. If DB already exists with tables, import is skipped (reimport only on explicit confirmation; `--yes` mode forces reimport).
3. **Create admin account** — You **must** create your own username and password
   (no default credentials exist). The script prompts for input and stores it
   in the database with a bcrypt hash.
4. **Application configuration** — create `auth/settings.php` &
   `auth/config.php` from the templates, patch the DB credentials +
   `MEEL_HDD_BASE`, and (optionally) enable `MEEL_USE_XSENDFILE` via
   `--xsendfile`.
5. **Storage directories** — create the full tree under `MEEL_HDD_BASE`
   (including `music/upload/{file,thumbnail}` and
   `books/upload/{manga,pdf,thumbnail}`), keep
   `{video,music,books}/upload` and `data_drive/public` as real folders (no
   symlinks), and **copy the `.htaccess` hardening to the target**. Drive
   public previews are served by `drive/public.php` through a `.htaccess`
   rewrite.
6. **Apache** — enable `mod_rewrite` (best-effort).
7. **Migration** — `php database/migrate.php`.
8. **Final verification** — `php tools/check_deploy.php`; **exit code `1` on
   any FAIL** and a final banner that distinguishes "deployment healthy" from
   "server not ready".

> 💡 Step 8 validates the real `MEEL_HDD_BASE` from `auth/settings.php` (no `--hdd` override) — the configuration tested is what the app actually uses.

---

## Database Backup and Restore

`scripts/backup.sh` backs up **the database only** (media lives on a separate drive) using credentials from `auth/settings.php`. Without `--to`, the default destination is `$MEEL_HDD_BASE/backup`; the script refuses to run when the `MEEL_HDD_BASE` drive is absent from the mount table or the `$MEEL_HDD_BASE/.meel_mount` sentinel is missing, so a dump never silently lands on the system disk while the media drive is detached.

```bash
./scripts/backup.sh --help
./scripts/backup.sh                                  # backup + restore verification
./scripts/backup.sh --to /mnt/backup --keep 14
./scripts/backup.sh --list --to /mnt/backup
./scripts/backup.sh --verify-only --to /mnt/backup
./scripts/backup.sh --no-verify --to /mnt/backup
```

- Backup files are named `MEeL-YYYY-MM-DD_HHMMSS.sql` with `0600` permissions; `--keep DAYS` removes backups older than N days (`0` disables rotation).
- Dumps use `--single-transaction --quick --routines --triggers --events`; the password is passed through `MYSQL_PWD`, never a `-p` argument. `MEEL_DB_HOST`, `MEEL_DB_USER`, `MEEL_DB_PASS`, and `MEEL_DB_NAME` override values in `auth/settings.php`; `MEEL_PHP`, `MEEL_MYSQL_BIN`, and `MEEL_MYSQLDUMP_BIN` can override the default binaries.
- Without `--no-verify`, the script creates a unique temporary database `meel_backup_verify_*`, restores the dump into it, requires at least 20 tables, then drops it — including when the restore fails (cleanup trap). Verification needs `CREATE`/`DROP DATABASE` privileges; an application account without them can use `--no-verify` or run verification with admin credentials.
- Manual restore: create an empty database, then run `mysql -h HOST -u USER -p DB_NAME < MEeL-YYYY-MM-DD_HHMMSS.sql`. The script never restores automatically into the live application database.
- If the database already contains tables before installation, the installer backs it up to `logs/installation/pre-migrate-*.sql` (`0600`) before migrations; a failed backup aborts migration. A fresh database created by the installer needs no pre-migration backup.
- Before `auth/settings.php` is overwritten, the installer copies the previous file to `auth/settings.php.bak` (`0600`). An existing VirtualHost is likewise backed up to `meel.conf.bak` in the vhost directory before being overwritten.

---

## System Requirements

### Minimum Requirements

| Component | Version | Notes |
|---|---|---|
| **PHP** | **8.2+** | — |
| **MySQL** | 5.7+ / MariaDB 10.2+ | Encoding `utf8mb4` |
| **Apache** | 2.4+ | Requires `mod_rewrite` |
| **FFmpeg** | 6.1.1 (ffmpeg-lite bundled) | For HLS & transcoding — includes AAC encoder, HLS demuxer, pad/crop filters |
| **FFprobe** | (bundled with ffmpeg-lite) | For media probing |
| **yt-dlp** | Latest version | For URL downloads |
| **RAM** | 2 GB (4 GB+) | 4 GB+ for transcoding |
| **Storage** | 10 GB+ | Depends on media size |

### mecab Translator (optional)

```bash
sudo apt install mecab mecab-ipadic-utf8 libmecab-dev
```

### Required PHP Extensions

```bash
# On Ubuntu/Debian
sudo apt install php8.2-mysqli php8.2-pdo-mysql php8.2-gd php8.2-fileinfo \
                 php8.2-mbstring php8.2-intl php8.2-zip php8.2-xml php8.2-curl

# FFmpeg is NOT required via apt — ffmpeg-lite is bundled in tools/ffmpeg-lite
```

Or enable in `php.ini`:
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

> ⚠️ **`intl` extension** is required for filename transliteration (Japanese/Kana → Romaji).
> ⚠️ **`zip` extension** is required for manga uploads (ZIP/CBZ).
> ⚠️ **mecab extension** is optional — it improves translation output.

> 💡 `install.sh` installs and verifies all of the extensions above automatically (including `pdo_mysql` and `fileinfo`) — see [Automatic Installer](#-automatic-installer-installsh).

### Recommended OS

**Linux (Ubuntu Server / Debian)** is highly recommended. Windows has limitations:
- Different FFmpeg process signal management
- Different file permission systems
- Case-sensitive PHP file paths

---

## Minimum vs Optional Path

Follow the required steps first. The rest only add features and can be skipped.

- **Required:** 1 Web server · 2 Clone · 3 Database · 4 Configuration · 5 Runtime directories · 6 Media storage · 7 Apache · 10 Migration · 12 Verification
- **Verify only:** 8 FFmpeg (`ffmpeg-lite` is bundled)
- **Optional:** 9 yt-dlp (URL downloads) · 9b AI (semantic search) · 11 cookies.txt (downloads that need a login) · mod_xsendfile (streaming acceleration) · mecab (better transliteration)
- **Recommended for production:** 13 MEeLCoin cron

## Step-by-Step Installation

### 1. Install Web Server (XAMPP/LAMPP or Manual)

**Option A — LAMPP (Linux):**
```bash
# Download XAMPP for Linux
wget https://www.apachefriends.org/xampp-files/8.2.12/xampp-linux-x64-8.2.12-0-installer.run
chmod +x xampp-linux-*.run
sudo ./xampp-linux-*.run
```

**Option B — Manual (Ubuntu/Debian):**
```bash
sudo apt update
sudo apt install apache2 mysql-server php8.2 php8.2-mysqli php8.2-gd \
                 php8.2-mbstring php8.2-intl php8.2-zip php8.2-fileinfo
```

### 2. Clone Repository

```bash
cd /opt/lampp/htdocs  # For XAMPP/LAMPP
# or
cd /var/www/html      # For manual Apache

git clone https://github.com/mifada2543/MEeL-HUB.git MEeL
cd MEeL
```

### 3. Database Setup

> **📁 The database schema file is available at [`database/schema.sql`](../../database/schema.sql).**
> After importing, run the migration to complete the setup.

> ⚠️ `schema.sql` does **not** contain `CREATE DATABASE` / `USE`. The database name must be given on the command line — that is what stops an import from silently landing in the wrong database. For any name other than `MEeL`, pass it directly in the command; `install.sh` does the same thing.

#### Option A — Via MySQL CLI (fast):

```bash
mysql -u root -p MEeL < database/schema.sql
```

#### Option B — Via MySQL prompt:

```bash
mysql -u root -p
```
```sql
CREATE DATABASE IF NOT EXISTS `MEeL` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `MEeL`;
SOURCE /path/to/MEeL/database/schema.sql;
```

#### Option C — Via phpMyAdmin / other GUI:

1. Open phpMyAdmin → **select or create the target database first**
2. Go to the **Import** tab
3. Select the `database/schema.sql` file
4. Click **Go**

### 4. Application Configuration

```bash
PROJECT_ROOT=/opt/lampp/htdocs/MEeL   # change to /var/www/html/MEeL for manual Apache
cd "$PROJECT_ROOT/auth"
cp settings.example.php settings.php
cp config.example.php config.php
```

> 💡 `install.sh` applies `chmod 640` + `chgrp` to the web group on `auth/settings.php` **when `$CAN_ELEVATE` is set** (privilege elevation detected). On a fresh install without elevation the file stays at its default (typically 644) — the DB config is **not** "never world-readable" by default. For production, explicitly run:
> ```bash
> sudo chgrp "$WEB_GROUP" auth/settings.php auth/config.php
> sudo chmod 640 auth/settings.php auth/config.php
> ```

Edit `auth/settings.php`:
```php
$server   = "localhost";
$username = "root";       // Your database user
$password = "";           // Your database password
$db       = "MEeL";       // Database name
```

> `auth/config.php` is the entry point that requires `auth/settings.php`.

> 💡 The full list of `define(...)` values the app reads, with their defaults, is in [Define & Feature-Flag Reference](configuration.md#define--feature-flag-reference).

After configuring `auth/config.php`, run the database migration:
```bash
php database/migrate.php
```

> 💡 The migration will automatically add FULLTEXT indexes, foreign keys, and other optimizations.

### 5. Create Runtime Directories

```bash
PROJECT_ROOT=/opt/lampp/htdocs/MEeL   # change to /var/www/html/MEeL for manual Apache
cd "$PROJECT_ROOT"
mkdir -p data_drive/public data_drive/private_admins temp profile/upload music/upload/file music/upload/thumbnail books/upload/manga books/upload/pdf books/upload/thumbnail

# Detect web server user (Apache: www-data on Debian/Ubuntu, apache on RHEL/CentOS, _www on macOS)
WEB_USER="${WEB_USER:-$(ps aux | grep -E '(apache|httpd)' | grep -v grep | head -1 | awk '{print $1}')}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-$(id -gn "$WEB_USER" 2>/dev/null || echo "$WEB_USER")}"

# Baseline: dirs 750, files 640 (no world access, no executable files)
sudo find data_drive temp profile/upload music/upload books/upload -type d -exec chmod 750 {} \;
sudo find data_drive temp profile/upload music/upload books/upload -type f -exec chmod 640 {} \;

# Writable dirs: 770 (group write) — only where the app writes at runtime
sudo chmod 770 data_drive/public data_drive/private_admins temp profile/upload music/upload/file music/upload/thumbnail books/upload/manga books/upload/pdf books/upload/thumbnail

# Ownership: only the runtime dirs, not the entire repo
sudo chown -R "$WEB_USER:$WEB_GROUP" data_drive temp profile/upload music/upload books/upload
```

> 💡 Override with `WEB_USER=apache WEB_GROUP=apache` if auto-detection picks the wrong user. Do **not** `chown` the entire repo or `MEEL_HDD_BASE` — only the runtime directories listed above.
> ⚠️ `books/upload`, `music/upload`, `video/upload` are real directories tracked in the repo (placeholder `.gitkeep` + hardened `.htaccess`) — **not symlinks**. Their contents (uploaded files) are gitignored; media files live under `MEEL_HDD_BASE` and are served through PHP endpoints (see [6. Media Storage](#6-media-storage-meel_hdd_base--php-endpoint--rewrite-no-symlinks)).
> ℹ️ `data_drive/public` and `data_drive/private_admins` are real directories tracked in the repo (not symlinks) — they are the built-in fallback storage for the Drive module and are created/used automatically. For Drive storage on an external HDD, set `MEEL_HDD_DRIVE` in `auth/settings.php` (see below). **Never commit symlinks inside `data_drive/`** — `.gitignore` blocks them.

### 6. Media Storage (MEEL_HDD_BASE) — PHP Endpoint + Rewrite (no symlinks)

All media paths are centralized in `auth/settings.php` — change one line and the whole system follows:

```php
// auth/settings.php
// MUST CHANGE before production — default value is a placeholder!
define('MEEL_HDD_BASE', '/media/CHANGE_ME/MEeL/media');
```

> All derived paths (`MEEL_HDD_VIDEO_UPLOAD`, `MEEL_HDD_MUSIC_UPLOAD`, `MEEL_HDD_BOOKS_UPLOAD`, `MEEL_HDD_DRIVE`, etc.) follow `MEEL_HDD_BASE` automatically and are listed in [Configuration › Media Storage Paths](configuration.md#media-storage-paths-terpusat).

#### How media files are served (no symlinks needed)

The repository tracks `books/upload`, `music/upload`, and `video/upload` as real directories (placeholder `.gitkeep` + hardened `.htaccess`) — the built-in fallback storage. **No symlinks are committed or required.** Uploaded media is stored under `MEEL_HDD_BASE` (via the derived `MEEL_HDD_*_UPLOAD` constants) and served through **PHP endpoints** mapped by an **internal rewrite** in the root `.htaccess`:

```apache
<IfModule mod_rewrite.c>
    RewriteRule ^video/upload/(.+)$ video/stream.php?f=$1 [END,QSA,B]
    RewriteRule ^music/upload/(.+)$ music/file.php?f=$1 [END,QSA,B]
    RewriteRule ^books/upload/(.+)$ books/file.php?f=$1 [END,QSA,B]
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^data_drive/public/(.+)$ drive/public.php?f=$1 [END,QSA,B]
</IfModule>
```

> ℹ️ `data_drive/.htaccess` defines `RewriteEngine On`, so Apache uses the rules from that file for the `data_drive/` subtree. The `public/(.+)` → `../drive/public.php` rewrite is therefore also present in `data_drive/.htaccess`; the same rule stays in the root `.htaccess` for deployments that do not use a subtree `.htaccess`.

The browser URL stays `.../upload/...` (so relative HLS segments like `.ts` resolve correctly), but Apache internally hands the request to the endpoint, which resolves the real file via `meel_media_base_path()`. The rules are wrapped in `<IfModule mod_rewrite.c>` and sit **before** the front controller routing (`router.php`) — an explicit exception so streaming/range requests hit the endpoints directly without going through the router. The `END` flag stops all rewrite processing (not just the current round, unlike `L`), and the `B` flag escapes backreferences so filenames containing spaces or special characters survive the rewrite without breaking the query string:

- `MEEL_HDD_*_UPLOAD` defined → file read from the HDD path;
- not defined → file read from the repo fallback folder `<root>/{module}/upload`

Endpoints enforce path-traversal protection, an extension whitelist, Range support (206 — needed for HLS `.ts` and large video), and a referer gate for HLS video (anti-hotlink). All modules (video, music, books, drive) also support optional X-Sendfile acceleration with automatic fallback — see [mod_xsendfile](#-enable-mod_xsendfile-optional--advanced--for-streaming-acceleration). Audio playback uses `music/stream?id=...` (session authorization + strict referer gate).

`.gitignore` explicitly blocks committing symlinks named after these folders (they were previously committed as absolute `/media/<user>/...` symlinks that leaked the OS username and broke on other machines).

#### Cloud Drive storage — `MEEL_HDD_DRIVE`

The **Drive module uses the same constant-based pattern**: it reads its base path directly from `MEEL_HDD_DRIVE` (derived from `MEEL_HDD_BASE` in `auth/settings.php`), exactly like Video/Music/Books read their `MEEL_HDD_*_UPLOAD` constants — no symlinks anywhere:

```php
// auth/settings.php
define('MEEL_HDD_DRIVE', MEEL_HDD_BASE . '/drive/'); // base = public/ + private_admins/
```

- **HDD mode (`MEEL_HDD_DRIVE` defined):** Drive reads/writes files directly under `<MEEL_HDD_DRIVE>/public/<type>` and `<MEEL_HDD_DRIVE>/private_admins/<username>/<type>`; both sub-trees are created automatically. Private files are served only through the authorized `drive/stream.php` / `drive/download.php` endpoints (which read `MEEL_HDD_DRIVE` directly). Public previews are served by `drive/public.php`; legacy `data_drive/public/...` URLs are rewritten to this endpoint by the root `.htaccess`, so **no symlink** is needed.
- **Fallback mode (`MEEL_HDD_DRIVE` not defined):** Drive uses the repo-tracked folders `data_drive/public` & `data_drive/private_admins` (real directories, auto-created by `DriveStorage::ensureDirectoryExists()`). This is the out-of-the-box behavior on a fresh clone
- **v2.6.1 policy: no symlinks.** `install.sh` does not create symlinks for `data_drive/public` or `data_drive/private_admins`. `.gitignore` blocks both as symlinks. A committed absolute symlink leaks your OS username through the public repo and crashes the Drive module on other machines (`RuntimeException: Folder penyimpanan gagal dibuat`). `tools/check_deploy.php` rates real folders **PASS** and leftover symlinks **WARN** (broken = **FAIL**)
- The private subtree stays hard-denied by the tracked `data_drive/.htaccess` (`RewriteRule ^private_admins/ - [F,L]`) plus `data_drive/private_admins/.htaccess` (`Require all denied` — tracked in the fallback folder and recreated at deploy time on the external storage target)

#### Mount / Create the Storage

```bash
df -h   # check available mount points

# Example /etc/fstab for permanent mount (optional):
# /dev/sdb1  /media/<user>/MEeL/media  ext4  defaults,nofail  0 2
sudo mount -a
```

#### Create the Storage Tree

```bash
BASE=/media/<user>/MEeL/media   # replace with YOUR path
mkdir -p "$BASE"/video/upload/video "$BASE"/video/upload/thumbnail
mkdir -p "$BASE"/music/upload/file   "$BASE"/music/upload/thumbnail
mkdir -p "$BASE"/books/upload/manga  "$BASE"/books/upload/pdf "$BASE"/books/upload/thumbnail
mkdir -p "$BASE"/drive/public "$BASE"/drive/private_admins
touch "$BASE"/.meel_mount
```

`.meel_mount` is the **mounted-volume marker**: `install.sh` creates it, `.gitignore` blocks it, and `meel_storage_ready()` uses it to tell a mounted volume apart from a leftover empty folder on the mountpoint. Without it, an empty storage folder is treated as *not mounted* and every Drive/media page falls back to the safe `err/?code=storage` screen (HTTP 503) instead of crashing.

#### No Symlinks for Any Directory

The books/music/video upload folders, `data_drive/public`, and `data_drive/private_admins` are real folders. Media is served through PHP endpoints that read the `MEEL_HDD_*` / `MEEL_HDD_DRIVE` constants, so `tools/check_deploy.php` rates a real folder as **PASS** as long as the centralized storage target exists and is writable. The `.htaccess` hardening is still verified on the tracked repo folder.

`install.sh` **never** creates symlinks and never replaces a symlink that already exists. Leftover symlinks from older versions are reported as **WARN** by `tools/check_deploy.php`. Remove them by hand for a pure real-folder layout:

```bash
cd /opt/lampp/htdocs/MEeL
for d in books music video; do [ -L "$d/upload" ] && rm "$d/upload" && mkdir -p "$d/upload"; done
[ -L data_drive/public ] && rm data_drive/public && mkdir -p data_drive/public
```

> ⚠️ Keep the `.htaccess` hardening (pattern of `data_drive/.htaccess`: `php_flag engine off` + `ForceType` + `Options -Indexes`) in the repo upload folders and on the storage target.

#### Permissions

```bash
# Detect web server user (same as step 5)
WEB_USER="${WEB_USER:-$(ps aux | grep -E '(apache|httpd)' | grep -v grep | head -1 | awk '{print $1}')}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-$(id -gn "$WEB_USER" 2>/dev/null || echo "$WEB_USER")}"

# Only chown the created storage tree, not the entire mount point
sudo chown -R "$WEB_USER:$WEB_GROUP" "$BASE"

# Baseline: dirs 750, files 640
sudo find "$BASE" -type d -exec chmod 750 {} \;
sudo find "$BASE" -type f -exec chmod 640 {} \;

# Writable subdirs: 770
sudo chmod 770 "$BASE"/video/upload/video "$BASE"/video/upload/thumbnail \
    "$BASE"/music/upload/file "$BASE"/music/upload/thumbnail \
    "$BASE"/books/upload/manga "$BASE"/books/upload/pdf "$BASE"/books/upload/thumbnail \
    "$BASE"/drive/public "$BASE"/drive/private_admins
```

> ⚠️ Do **not** run `chmod -R 775` or `chown -R` on the entire mount point — it makes files executable and can affect unrelated files on shared mounts. Only the MEeL storage subdirectories need adjusted permissions.

#### Security .htaccess in Upload Dirs (Required)

Every upload directory must contain a `.htaccess` that disables PHP execution (`php_flag engine off`), a `ForceType` MIME guard, and `Options -Indexes` — the same pattern as `data_drive/.htaccess`. `tests/security_test.php` verifies these:

```bash
php tests/security_test.php
```

> The security test now reports **0 failures in all environments** — the upload-dir `.htaccess` deny rules are tracked in the repo and verified statically. It may emit **5 non-critical warnings** (MediaViewer raw-query review, profile_edit MIME check, session parameter detection) — those are review items, not deployment issues. For storage-level verification use `tools/check_deploy.php` (see [6. Media Storage](#6-media-storage-meel_hdd_base--php-endpoint--rewrite-no-symlinks)).

#### Verify Storage

```bash
df -h "$BASE"
test -d "$BASE/video/upload/video" && echo "storage OK"
php -r "require 'auth/settings.php'; echo defined('MEEL_HDD_BASE') ? MEEL_HDD_BASE : 'NOT SET';"
```

#### Automated Deployment Check (One Command)

The project ships a CLI health-check (`tools/check_deploy.php`) that verifies deployment-critical areas. Full documentation is in the **[Testing Guide](testing.md#deployment-check-check_deployphp)**.

```bash
php tools/check_deploy.php                           # local check + auto HTTP probe
php tools/check_deploy.php --url=http://localhost/MEeL   # explicit HTTP probe
php tools/check_deploy.php --hdd=/tmp/meel-storage/media  # override MEEL_HDD_BASE (testing/CI)
php tools/check_deploy.php --no-color                # no ANSI colors (for CI/logs)
```

> 💡 `install.sh` runs this health-check as its final verification step **without `--hdd`** (the real `auth/settings.php` config is tested) and **exits with code `1`** on any FAIL — the final banner distinguishes "deployment healthy" from "server not ready".

### 7. Apache Configuration

#### Enable mod_rewrite and mod_headers:

```bash
sudo a2enmod rewrite headers
sudo systemctl restart apache2
```

> 💡 The root `.htaccess` uses `Header` (nosniff, Referrer-Policy, thumbnail caching). Without `mod_headers` that block is silently skipped. `install.sh` enables both.

> ⚠️ **Place the project physically inside DocumentRoot** (e.g. `/var/www/html/MEeL`), as in [2. Clone Repository](#2-clone-repository). The base URL is derived from the project's physical path minus `DOCUMENT_ROOT`; a project that is merely *symlinked* into the docroot causes a redirect loop (`…/MEeL-HUB-main/err/MEeL-HUB-main/err/…`). Use a VirtualHost (`--vhost=DOMAIN`) if the project must live outside the docroot.

#### Configure AllowOverride for MEeL (development only — production should use a VirtualHost with `AllowOverride None`):

Edit `/etc/apache2/apache2.conf` or a site-specific config in `/etc/apache2/sites-available/`:
```apache
# Scoped to MEeL only (adjust the path if the project lives at /var/www/html/MEeL)
<Directory /opt/lampp/htdocs/MEeL>
    Options -Indexes +FollowSymLinks
    # Minimal set for .htaccess to work (dev only):
    #   Options — for Options -Indexes in .htaccess
    #   FileInfo — for mod_rewrite, AddType, etc.
    #   AuthConfig — for Require directives
    #   Limit — for Order/Allow/Deny (legacy)
    #   Indexes — for DirectoryIndex (used by the root .htaccess; without it → 500)
    AllowOverride Options FileInfo AuthConfig Limit Indexes
    Require all granted
</Directory>
```

> ⚠️ **Development only.** The broad `<Directory /var/www/html>` with `AllowOverride All` and `Options Indexes` is insecure — it enables directory listing and allows `.htaccess` everywhere. Production deployments should use a dedicated VirtualHost with `AllowOverride None` and place all rewrite/access rules directly in the VirtualHost config.

#### 📱 mod_rewrite & PWA (required)

The **PWA depends on mod_rewrite + .htaccess processing**: the service worker is generated by `sw.js.php` and served as `/sw.js` via the root `.htaccess` rewrite. Verify it works:

```bash
curl -sI http://localhost/MEeL/sw.js | grep -i content-type
# Content-Type: application/javascript; charset=utf-8   ← benar
```

If `.htaccess` is not processed (`AllowOverride` disabled), `/sw.js` returns 404 and the PWA silently degrades — the site still works, but **offline mode and "Add to Home Screen" stop working**.

#### ⚡ Enable mod_xsendfile (Optional / Advanced — for streaming acceleration)

mod_xsendfile speeds up streaming large files (FLAC 33MB+, MKV 4K) by letting Apache send files directly from disk without going through PHP. This is **optional** — the app automatically falls back to PHP streaming if the module is absent or paths aren't whitelisted.

**Installation differs by Apache flavor:**

---

**A. Standard Apache (Ubuntu/Debian — installed via `apt`)**

Use the distro package — no manual compilation needed:

```bash
sudo apt update
sudo apt install libapache2-mod-xsendfile
sudo a2enmod xsendfile
sudo systemctl restart apache2
```

**B. XAMPP / LAMPP (Apache from Apache Friends)**

No distro package exists — compile manually against XAMPP's `apxs`:

```bash
git clone --depth 1 https://github.com/nmaier/mod_xsendfile.git /tmp/mod_xsendfile
cd /tmp/mod_xsendfile

# Compile with XAMPP's apxs
/opt/lampp/bin/apxs -c mod_xsendfile.c

# If apxs fails with libtool error, compile manually:
# gcc -c -I/opt/lampp/include -I/opt/lampp/include/apr-1 -fPIC -DPIC mod_xsendfile.c -o mod_xsendfile.o
# gcc -shared -o mod_xsendfile.so mod_xsendfile.o -L/opt/lampp/lib -lapr-1

sudo cp mod_xsendfile.so /opt/lampp/modules/
sudo chmod 755 /opt/lampp/modules/mod_xsendfile.so
```

**Configuration (both flavors)**

Add to your Apache config (e.g., `/etc/apache2/conf-available/meel-xsendfile.conf` for standard Apache, or `httpd.conf` for XAMPP):

```apache
LoadModule xsendfile_module modules/mod_xsendfile.so

# Kernel sendfile: optional, makes Apache deliver static files even faster
EnableSendfile on

<IfModule xsendfile_module>
    XSendFile on
    # Whitelist ONLY the actual media/storage directories that need acceleration:
    # 1. Centralized media storage (MEEL_HDD_BASE from auth/settings.php)
    XSendFilePath "/media/<user>/MEeL/media"
    # 2. Profile uploads (if MEEL_HDD_BASE is not used for profile)
    XSendFilePath "/path/to/MEeL/profile/upload"
    # 3. Temporary transcode output (HLS segments, etc.)
    XSendFilePath "/dev/shm/meel"
    # 4. Drive public storage (if using external MEEL_HDD_DRIVE)
    # XSendFilePath "/media/<user>/MEeL/media/drive/public"
</IfModule>
```

> ⚠️ **Do NOT use** `XSendFilePath "/opt/lampp/htdocs/MEeL"` — it whitelists the entire webroot. Only whitelist the specific subdirectories where media files actually reside.
>
> ✅ If `XSendFilePath` doesn't cover a storage path, **streaming does not break**: the app reads `XSendFilePath` from Apache's configuration and only sends the `X-Sendfile` header for whitelisted paths — everything else automatically falls back to PHP streaming (you only lose the acceleration).

**Restart Apache:**

```bash
# Standard Apache:
sudo systemctl restart apache2

# XAMPP/LAMPP:
sudo /opt/lampp/lampp restart
```

**Verify the module is loaded:**

```bash
# Standard Apache:
apache2ctl -M | grep xsendfile
# Output: xsendfile_module (shared)

# XAMPP/LAMPP:
/opt/lampp/bin/httpd -M | grep xsendfile
# Output: xsendfile_module (shared)
```

**Enable in app** — edit `auth/settings.php`:

```php
define('MEEL_USE_XSENDFILE', true);
```

**Test acceleration works:**

1. Play a large FLAC or 4K MKV file
2. Check Apache access log: `X-Sendfile` header should appear in the response (use `curl -I` or browser devtools)
3. CPU usage during playback should be significantly lower than PHP streaming

---

### 8. FFmpeg Setup (ffmpeg-lite — bundled)

MEeL includes `ffmpeg-lite` pre-compiled with required components (H.264, HEVC, AAC, HLS, pad/crop filters, AV1 decoder) and **bundled runtime libraries** in `tools/ffmpeg-lite/lib/`. No apt installation needed.

```bash
# Verify ffmpeg-lite is installed
./tools/ffmpeg-lite/ffmpeg -version
./tools/ffmpeg-lite/ffprobe -version

# Run test suite
./tools/ffmpeg-lite/test-ffmpeg-lite.sh
```

System binary (`/usr/bin/ffmpeg`) is **not used as a fallback** by default. To explicitly opt in to system FFmpeg, set `MEEL_FFMPEG_ALLOW_SYSTEM=true` in `auth/settings.php` or run `./install.sh --use-system-ffmpeg`. Default configuration in `auth/settings.php` points to `tools/ffmpeg-lite`.

> 💡 `install.sh` automatically configures `auth/settings.php` to use ffmpeg-lite. To rebuild with additional components, see `tools/ffmpeg-lite/build-ffmpeg-lite.sh`.

### 9. yt-dlp Setup

> 📦 Release packages do not bundle yt-dlp. `install.sh` downloads the latest binary to `tools/yt-dlp/yt-dlp` (or uses system yt-dlp if present) and aborts installation when `SHA2-256SUMS` is unavailable or the checksum does not match. The manual steps below are only needed if automatic download fails.
>
> **Offline mode:** download the binary on another machine, place it at `tools/yt-dlp/yt-dlp` (or set `MEEL_YTDLP_PATH`), then run `./install.sh --skip-ytdlp`.

```bash
# Install via pip
sudo apt install python3-pip
pip3 install yt-dlp

# Or download directly
sudo wget https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp -O /usr/local/bin/yt-dlp
sudo chmod +x /usr/local/bin/yt-dlp

# Verify
yt-dlp --version
```

### 9b. AI Semantic Search (optional)

> 🧠 Semantic search needs `llama-server` from [llama.cpp](https://github.com/ggml-org/llama.cpp). Its binaries are **not bundled** in the ZIP; the installer downloads them on demand and verifies the checksum from `tools/llama/manifest.json` (pinned to build `b12774`).

```bash
./install.sh --with-ai=auto      # Vulkan when validation passes, otherwise CPU
./install.sh --with-ai=cpu       # CPU only, without downloading Vulkan
./install.sh --with-ai=vulkan    # force Vulkan; fails when no GPU is available
./install.sh --with-ai=none      # disable the add-on
./install.sh --with-ai=cpu --ai-base=https://mirror.example/llama  # custom mirror
```

The installer stores only the runtime files (`llama-server`, its shared libraries, `LICENSE`) in `tools/llama/llama-b12774/` or `tools/llama-vulkan/llama-b12774/`. Packages are validated in a temporary directory before moving; existing installs are rechecked, including Vulkan GPU availability. The validated backend is stored in `auth/settings.php`, and `auto` falls back to CPU only after Vulkan validation fails. Models are **not** downloaded: place the GGUF and MMProj files yourself as described in [Semantic Media Search](configuration.md#semantic-media-search).

### 10. Migration System

After all setup is complete, run the database migration to optimize the schema:
```bash
# From project root (XAMPP/LAMPP: /opt/lampp/bin/php)
php database/migrate.php
```

The migration is **idempotent** — safe to run multiple times. It syncs the database to the latest schema (FULLTEXT, FK, UNIQUE KEY, MFA, MEeLCoin, comments indexes, interactions, user_notifications):

`php database/migrate.php` now also applies two steps for the video-repair feature:

- **v13 — "Video encode status & manual repair queue"** — adds the encode-status column, diagnostic note, and the `video_encode_jobs` queue table.
- **v14 — "Video repair requests from uploaders + admin verification history"** — adds the repair-request columns (requester, time, admin comment, completion time) and the admin verification history.

For fresh installs, `database/schema.sql` is already updated: the columns `encode_status`, `repair_note`, `repair_request_status`, `repair_requested_by`, `repair_requested_at`, `repair_admin_comment`, `repair_completed_at`, the `video_encode_jobs` table, and the indexes `idx_video_encode_status` / `idx_video_repair_request_status`. Run the migration **before** using the video verification/repair page — without those columns the panel is hidden and publishing redirects to `?msg=Invalid_Video`.

#### Video repair prerequisites

- **A system FFmpeg with the `libx264` encoder is only needed** for re-encoding / repair. HLS and ordinary transcoding still use the bundled `ffmpeg-lite`; the video-encode path deliberately does not use it (see [Video Repair Configuration](configuration.md#video-repair-configuration)).
- **`encgpu-qsv` is optional** — used for the GPU (QSV) engine when available; otherwise the engine falls back to VAAPI → CPU.
- **The repair worker requires PHP CLI** and an enabled `shell_exec` for auto-dispatch. When `shell_exec` is disabled, the job is still queued with status `queued_cli` and must be run manually: `php scripts/video_repair_worker.php [job-id]`.

> ✅ This schema contract is pinned by `tests/unit/data-db/EncodeStatusVisibilityTest.php` — run it after migrating to confirm the columns, table, and indexes used by the repair panel actually exist.

> 💡 **Arcade extension (MEeL!Mania, Chess, etc.) has its own DB migration** — the `rooms`, `moves`, `arcade_song` & `arcade_score` tables come from `arcade/migrate.php`, **not** part of `database/migrate.php`. Optional install:
> ```bash
> php arcade/migrate.php
> ```
> See [Arcade Guide](arcade/index.md) for details.

### 11. Setup cookies.txt (for yt-dlp)

Cookies are only needed for downloads that require a login. Follow [Configuration › How to Get cookies.txt](configuration.md#how-to-get-cookiestxt), then save the file in `temp/` (an `.htaccess`-protected folder; legacy files in the root are auto-migrated):

```bash
cp /path/to/cookies.txt /opt/lampp/htdocs/MEeL/temp/cookies.txt
```

> The `MEEL_YTDLP_COOKIES` policy (`auto`/`always`/`never`), the temporary copy, and rotation are explained in [Configuration › Cookies & yt-dlp Authentication](configuration.md#cookies--yt-dlp-authentication).

#### ⚠️ Security Warnings

- **NEVER commit `cookies.txt`** to version control
- **NEVER share** cookies in chat, issues, logs, or screenshots
- Set strict permissions:
  ```bash
  chmod 600 /opt/lampp/htdocs/MEeL/temp/cookies.txt
  chown www-data:www-data /opt/lampp/htdocs/MEeL/temp/cookies.txt
  ```
- Use a **dedicated YouTube account**, not your main account
- **Rotate cookies immediately** if ever exposed
- Verify protection: check `.gitignore` includes `temp/cookies.txt` and `temp/.htaccess` blocks web access

> See [Configuration](configuration.md#cookies--yt-dlp-authentication) for more details on cookie handling and rotation.

---

### 12. Installation Verification

1. Start Apache & MySQL:
   ```bash
   # LAMPP
   sudo /opt/lampp/lampp start
   
   # Manual
   sudo systemctl start apache2 mysql
   ```

2. Open browser: `http://localhost/MEeL/`

3. Login with the credentials you created during installation (`install.sh` prompts you to create an admin account)

4. Check Admin page: `http://localhost/MEeL/admin/`

### 13. MEeLCoin Refill Cron

MEeLCoin refill must not depend on an online user. Install a cron job every 5 minutes so every due user is topped up automatically:

```bash
crontab -e
```

```cron
*/5 * * * * /usr/bin/php /opt/lampp/htdocs/MEeL/scripts/meelcoin_refill.php >> /opt/lampp/htdocs/MEeL/logs/meelcoin_refill.log 2>&1
```

Adjust the PHP path and project directory. Use the same PHP CLI as the web server (at least PHP 8.2). Verify without changing balances:

```bash
php scripts/meelcoin_refill.php --dry-run --limit=20
```

The script uses a lock file under `temp/`, so two cron runs cannot overlap. Lazy refill from pages/API remains the fallback when cron is late.

### Installation Security Checks

| Rule | Why |
|---|---|
| The installer never overwrites the database credentials | The patcher verifies its own result with `re.search`, stops with `die` on failure, then checks `php -r 'require auth/settings.php'`. A silent failure here means the install reports success while the operator's credentials were discarded and the defaults were used instead. |
| A failed migration stops instead of continuing | `database/migrate.php` collects the failures together with their step numbers, writes them to STDERR, does **not** record the version, and exits with code 1. If the version still rose while a step failed, the schema could stay half-migrated for good — `SELECT MAX(version)` would skip that migration forever. |
| `UseCanonicalName On` in the VirtualHost | `install.sh` writes it into the generated VirtualHost. Without it `SERVER_NAME` is copied from the client-sent `Host:` header, and `MEEL_ENV` can be influenced by an outside requester. |

---

## Installation Troubleshooting

### ❌ "Database connection failed"

> Symptoms, causes, and full solutions are in [Troubleshooting › Database Issues](troubleshooting.md#database-issues). During installation, make sure the DB service is up and the `auth/settings.php` credentials match.

### ❌ "Storage Offline" / Redirected to maintenance

- Check HDD path in `auth/settings.php`:
  ```php
  define('MEEL_HDD_BASE', '/media/[user]/MEeL/media');
  ```
- Adjust to your mount point: `df -h` to check mounts
- Make sure the storage is mounted and the media endpoints resolve it:
  ```bash
  php -r "require 'auth/settings.php'; require 'modules/core/helpers.php'; echo meel_media_base_path('video');"
  # Output should be your storage path, e.g. /media/<user>/MEeL/media/video/upload
  ```
- The upload folders (`books/upload`, `music/upload`, `video/upload`) are real directories tracked in the repo (no symlinks needed). Media is served through the PHP endpoints (`video/stream.php`, `music/file.php`, `books/file.php`) mapped by the `.htaccess` rewrite — see [6. Media Storage](#6-media-storage-meel_hdd_base--php-endpoint--rewrite-no-symlinks)
- Or disable temporarily for development

### ❌ Deployment Check reports FAIL on upload folders

- **Symptom:** `php tools/check_deploy.php` → `FAIL` on upload dirs / `.htaccess` upload dirs (storage not mounted or `MEEL_HDD_BASE` wrong)
- **Cause:** storage HDD (`MEEL_HDD_BASE`) not mounted / misconfigured in `auth/settings.php`. Upload folders are real directories in the repo — no symlinks to fix. A leftover symlink with a missing target is reported as **FAIL**
- **Fix:** mount the storage, set `MEEL_HDD_BASE` correctly, and ensure each upload dir has its `.htaccess` (see [6. Media Storage](#6-media-storage-meel_hdd_base--php-endpoint--rewrite-no-symlinks)). Re-run `php tools/check_deploy.php` until it reports `✅ Deployment sehat.`

### ❌ Redirect loop `…/MEeL-HUB-main/err/MEeL-HUB-main/err/…`

- Cause: the project is only *symlinked* into the DocumentRoot, so the base URL (physical path − `DOCUMENT_ROOT`) is wrong
- Fix: move/clone the project physically inside the DocumentRoot (e.g. `/var/www/html/MEeL`) or use a VirtualHost. After moving, update the absolute `MEEL_FFMPEG_PATH` / `MEEL_FFPROBE_PATH` in `auth/settings.php`

### ❌ "403 Forbidden" on pages

- Check `.htaccess` in the relevant directory
- Make sure `AllowOverride All` is set in Apache config

### ❌ "500 Internal Server Error"

- Check error log: `sudo tail -f /var/log/apache2/error.log`
- `.htaccess: DirectoryIndex not allowed here` → add `Indexes` to `AllowOverride` (see [7. Apache Configuration](#7-apache-configuration))
- Enable error reporting in PHP: `ini_set('display_errors', 1);`

### ❌ FFmpeg/yt-dlp not found

- Verify binary is installed: `which ffmpeg && which yt-dlp`
- Transcoder and Uploader auto-detect via `resolveBinary()`

---

<div align="center">
  <sub><a href="index.md">← Back to Documentation Index</a></sub>
</div>
