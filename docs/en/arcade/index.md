# 🕹️ MEeL Arcade

> **Principle:** MEeL-HUB must keep working 100% without Arcade — no errors,
> no broken links, no leftovers. Arcade is a *separate extension*, not a
> core dependency.

Arcade is a collection of **10 mini-games** (Miku & Teto Run, Chess, Snake,
2048, Tetris, Breakout, Simon Says, Ludo, MEeL!Mania, Tangkap Pukul). The
`arcade/` folder is not required — it can be installed at any time or removed
entirely without affecting the HUB.

## Page Index

- [🎮 Games & Controls](games.md)
- [⚙️ Configuration](configuration.md)
- [👨‍💻 Development](development.md)
- [🗄️ Database Migration](migration.md)
- [🧪 Testing](testing.md)
- [♟️ MEeL-Chess Model](chess-ai.md)
- [📊 AI Elo Benchmark](benchmark.md)
- [🔌 Rhythm API](api.md)

## Overview

The arcade extension manages its **own database schema** (`arcade/schema.sql` +
`arcade/migrate.php`) — the `rooms`, `moves`, `arcade_song`, and `arcade_score`
tables are not part of the core HUB schema. Its migration has its own runner,
separate from `database/migrate.php`:

```bash
php arcade/migrate.php
```

## Extension, Not a Core Dependency

### What Changed

| Aspect | Previously (built-in) | Now (extension) |
|---|---|---|
| `arcade/` folder | Part of HUB repo | Separate extension, can be absent |
| DB `rooms`, `moves` | In `database/schema.sql` | In `arcade/schema.sql` |
| DB `arcade_song`, `arcade_score` | In `arcade/rhythm/migration.sql` | In `arcade/schema.sql` |
| Migration | `php database/migrate.php` (core) | `php arcade/migrate.php` (separate) |
| install.sh | Core migration only | Core only — arcade is installed manually |

## Version & Core Compatibility

Arcade and the HUB core are released **separately**, each on its own version
track. The extension manifest lives in `arcade/module.php`:

```php
return [
    'name' => 'MEeL Arcade',
    'slug' => 'arcade',
    'version' => '1.2.2',
    'core' => '2.7.0',
    'home_route' => 'arcade/beranda',
    'docs' => 'docs/{locale}/arcade/index.md',
    'tests' => 'tests/arcade',
    'migration' => 'arcade/migrate.php',
    'schema' => 'arcade/schema.sql',
];
```

| Item | Description |
|---|---|
| Arcade version | `version` in `arcade/module.php` (currently `1.2.2`), matching the `arcade-vX.Y.Z` release tag |
| Core compatibility | `core` in `arcade/module.php` (currently `2.7.0`) = minimum core version; per-release notes are also in [CHANGELOG-arcade.md](../../../CHANGELOG-arcade.md) |
| Release tag | `core-vX.Y.Z` for the HUB, `arcade-vX.Y.Z` for Arcade |
| Package | An `arcade-v*` tag builds only the Arcade addon package (`MEeL-Arcade-vX.Y.Z.zip`) |
| Installation | The Arcade package is copied into the Core installation root, then the migration is run |
| DB schema version | Tracked in the `arcade_db_version` table (see [Database Migration](migration.md)) |

Because releases are separate, updating core does not automatically update
Arcade, and vice versa. Check the manifest's `core` field and the Arcade
changelog entries before installing a new Arcade package. The upgrade checklist
and disable/enable notes are in `arcade/README.md`.

## Installation

### Installing Arcade

1. Copy the `arcade/` folder to the HUB project root.
2. Run the arcade migration:
   ```bash
   php arcade/migrate.php
   ```
3. Log in as admin, then enable the module from **☰ Modules** (see below).

`install.sh` only handles the core installation; arcade is installed separately
as shown above.

### Removing Arcade Completely

```bash
rm -rf arcade/
```

No further steps required:

- Router moves all arcade routes to the optional route map — missing
  routes are automatically served with a 302 redirect to the HUB.
- All links/menus/sitemap depend on `Modules::enabled()` → automatically
  not rendered.
- `GarbageCollector::cleanChessRooms()` becomes a no-op.

Data in the arcade tables is **not** deleted (see [FAQ](#faq)).

## Enabling & Disabling

### Admin Panel (recommended)

1. Log in as admin → menu **☰ Modules** (or open `/admin/modules`).
2. **MEeL Arcade** card → flip the toggle.
3. Done. Takes effect for every user immediately — no restart, no deploy.

Stored in `site_settings` (key `modules_arcade`) and recorded in the activity
log (`toggle_module_arcade_1` / `toggle_module_arcade_0`).

### `.disabled` Flag File

For the deploy/CLI level:

```bash
# disable
touch arcade/.disabled

# re-enable
rm arcade/.disabled
```

The flag is ignored automatically in `development` environments so local
developers are not locked out. Decision layer details are in
[Configuration](configuration.md#module-flag).

## Behavior When Not Installed

| Surface | Behavior |
|---|---|
| `/arcade/*` (pages: home, chess, rhythm, editor, manage, edit) | **302 → HUB** (`/`) — 302, not 301, so arcade can be re-enabled anytime |
| `/arcade/rhythm/api/*` + all `arcade/chess/controller/*.php` endpoints | **JSON 404** `{"error": "Module not available"}` |
| Physical files under `arcade/` (static game html/js/css, rhythm songs) | Gated by `arcade/.htaccess` when the `.disabled` flag exists or the folder is absent |
| MEeL logo on the HUB home | Rendered as a plain image (no arcade link) |
| Admin menu "Chess Room" | Not rendered |
| `sitemap.xml` | `/arcade/beranda` + 9 game pages excluded |
| Garbage Collector | `cleanChessRooms()` returns 0 without querying |
| PHPUnit | Chess & chess-GC suites auto-**skipped** |
| Database | **No changes** — no arcade tables in core schema |

## FAQ

**Does removing arcade delete data?**
No. Arcade data is stored in extension DB tables (`rooms`, `moves`,
`arcade_song`, `arcade_score`). Removing the `arcade/` folder only removes
the PHP/JS code — data stays safe in the DB.

**How do I install arcade after HUB is running?**
1. Copy the `arcade/` folder to the project root
2. Run `php arcade/migrate.php`
3. Enable from Admin → Modules (toggle)

**Why is the redirect 302 and not 301?**
301 is cached permanently by browsers; 302 allows arcade to be re-enabled without cache issues.

**What happens if the DB goes down?**
The gate still works from physical detection + flag. DB toggle read failure → module treated as enabled (fail-open only on the toggle layer; never blocks the HUB).
