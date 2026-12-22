# ⚙️ Arcade Configuration

Arcade has no configuration file of its own. Its settings are spread across
three places: optional-module metadata (`modules/core/Modules.php`),
`site_settings` in the database, and constants in the arcade code (upload
limits, directories, theme).

## Module Flag

`Modules::enabled('arcade')` returns **true** only when all three pass.
Every failure is fail-closed (unreadable → treated as disabled):

| Layer | Check | Control |
|---|---|---|
| 1. **Physical** | `arcade/index.php` exists on disk | Absent folder = extension not installed |
| 2. **Flag** | `arcade/.disabled` file exists (ignored when `MEEL_ENV=development`) | Deploy-level kill switch |
| 3. **Toggle** | `site_settings.modules_arcade` ≠ `'0'` | Admin panel (runtime, persistent) |

The DB connection for layer 3 reuses the global `$conn` when available or
creates its own from `auth/settings.php` — and **never throws**: without a
DB/table the module counts as enabled (layers 1 & 2 are enough).

The module metadata is defined in `Modules::OPTIONAL`:

| Key | Arcade value |
|---|---|
| `marker` | `arcade/index.php` |
| `flag_file` | `arcade/.disabled` |
| `setting` | `modules_arcade` |
| `home_route` | `arcade/beranda` |

### Admin Toggle

Changes from the admin panel are stored in `site_settings` (key
`modules_arcade`) and recorded in the activity log
(`toggle_module_arcade_1` / `toggle_module_arcade_0`). They take effect for
every user immediately, with no restart.

### `.disabled` Flag File

```bash
touch arcade/.disabled   # disable
rm arcade/.disabled      # re-enable
```

The flag is ignored in `development` environments, so local developers are not
locked out while testing.

## Database

- The connection uses `$conn` (mysqli) from `auth/config.php` — the same
  database as core, but with a **separate arcade schema**: `rooms`, `moves`,
  `arcade_song`, `arcade_score`, and the `arcade_db_version` version table.
- No arcade tables exist in `database/schema.sql` or `database/migrate.php`.
- `arcade_song` and `arcade_score` have foreign keys to `users` (`id`), so
  arcade needs a core database that has already been migrated.
- Migration is run manually: `php arcade/migrate.php` (details in
  [Database Migration](migration.md)).

## Storage

| Location | Contents |
|---|---|
| `arcade/rhythm/uploads/audio/` | Uploaded song audio files |
| `arcade/rhythm/uploads/cover/` | Uploaded song covers |
| `arcade/rhythm/uploads/beatmap/` | Uploaded beatmap JSON (`beatmap_<song_id>.json`) |
| `arcade/rhythm/songs/<id>/` | Built-in songs: `beatmap.json`, cover, audio |
| `arcade/rhythm/songs/_index.json` | Built-in song metadata |

The `uploads/` and `songs/` folders are protected by `.htaccess` (PHP engine
off, MIME restricted, `Options -Indexes`). Upload limits come from
`arcade/rhythm/api/config.php` and are validated in `upload.php`:

| Item | Limit |
|---|---|
| Audio size | 20 MB |
| Audio duration | 300 seconds |
| Audio formats | mp3, ogg, opus, flac, wav (MIME checked via `finfo`) |
| Cover size | 5 MB |
| Cover formats | jpeg, png, gif, webp |
| Beatmap note count | 10–5000 |
| Title length | 120 characters |
| BPM | 60–300 |
| Difficulty | 1–5 |
| Uploads per hour | 10 songs per user (admins exempt) |

FLAC is transcoded to Opus (`.ogg`) via `ffmpeg` when an encoder is available;
jpeg/png/webp covers are optimized to WebP at max 512 px.

## Assets

- `arcade/assets/css/arcade-theme.css` — shared theme for the hub and games.
- `arcade/assets/js/arcade-i18n.js` — translation dictionary for static pages.
- `arcade/assets/img/` — shared images (game thumbnails, banner).
- `<game>/assets/` — each game's own assets (CSS/JS/images).
- Arcade Tailwind is built separately from core: `tailwind.arcade.config.js`
  outputs `arcade/assets/css/tailwind-arcade.min.css` via
  `npm run css:build:arcade`. There is no runtime bundler.

## Theme

The arcade theme uses CSS custom properties defined in
`arcade/assets/css/arcade-theme.css`:

- MEeL's dark identity for the hub and static games (`--bg-deep`,
  `--bg-surface`, `--text-primary`, `--border`, and so on).
- Chess pages use `--chess-*` variables (board, surface, border, shadows)
  with a light scheme so pieces stay clearly readable.
- Each game may add its own CSS under `<game>/assets/css/`; do not duplicate
  variables already defined in the shared theme.
