# 👨‍💻 Arcade Development

Arcade is a procedural PHP/JS extension with no runtime build step. Follow the
patterns already used in core: no framework, no bundler, and architecture
explanations live in the docs (not in code comments).

## Folder Structure

```text
arcade/
├── index.php                 # Hub: game list, filters, favorites, detail modal
├── _gate.php                 # Guard: 302 pages / JSON 404 API when the module is off
├── migrate.php               # Arcade database migration runner
├── schema.sql                # Full schema reference for arcade tables
├── module.php                # Extension manifest: version, minimum core, paths
├── README.md                 # Compatibility, upgrade steps, disable/enable
├── assets/
│   ├── css/arcade-theme.css   # Shared theme
│   ├── js/arcade-i18n.js      # i18n dictionary for static pages
│   └── img/                  # Game thumbnails & banner
├── lang/
│   ├── id/arcade.php         # Indonesian strings
│   └── en/arcade.php         # English strings
├── 2048/ breakout/ dino/ ludo/ simon-says/ snake/ tangkap-pukul/ tetris/
│   └── index.html + assets/  # 8 static games (dino = Miku & Teto Run)
├── chess/
│   ├── index.php
│   ├── controller/           # PHP endpoints + chess_helpers.php
│   └── assets/
└── rhythm/
    ├── index.php             # MEeL!Mania lobby
    ├── game.php              # Play screen
    ├── manage/               # index.php (song list), edit.php (beatmap editor)
    ├── api/                  # config, songs, beatmap, upload, delete
    ├── songs/                # Built-in songs + _index.json
    ├── uploads/              # Uploaded audio, covers, beatmaps
    └── assets/
```

The ten games are 8 static games (pure HTML/JS/CSS) plus Chess and MEeL!Mania,
which use PHP + a database. Every subfolder that serves pages or an API has its
own `_gate.php` that includes `arcade/_gate.php`.

## Core Integration Points

| File | Role |
|---|---|
| `modules/core/Modules.php` | Central gate: `exists()`, `enabled()`, `guardRedirect()`, `guardJson()`, `guardJson404()` |
| `modules/core/Router.php` | `OPTIONAL_ROUTES` (separate from core `ROUTES`) + the optional-route guard (`guardOptionalRoute()`), which redirects a disabled page module and answers JSON 404 for a disabled API module |
| `arcade/.htaccess` | Static gate for physical files while `.disabled` exists |
| `arcade/_gate.php` | PHP guard — optional module, page path → 302, API path → JSON 404 |
| `arcade/chess/controller/chess_helpers.php` | JSON 404 guard for all chess endpoints (skipped for CLI/PHPUnit) |
| `index.php` | Conditional HUB logo |
| `admin/header-admin.php` | Conditional "Chess Room" menu + "Modules" menu |
| `admin/modules.php` + `controllers/admin/admin_actions.php` | Admin toggle page & handler |
| `modules/core/GarbageCollector.php` | `cleanChessRooms()` no-op when disabled |
| `sitemap.php` | Conditional arcade entries |
| `tests/integration/Chess*Test.php`, `GarbageCollectorChessRoomsIntegrationTest.php` | Skip guards |

Arcade page/API routes are registered in `Modules::OPTIONAL_ROUTES`
(`modules/core/Router.php`), not in the core `ROUTES`.

## Adding a New Game

1. Create an `arcade/<slug>/` folder with `index.html` (static game) or
   `index.php` (needs the server). Keep assets in `<slug>/assets/`.
2. Register an entry in `$games` in `arcade/index.php`: `id`, `title`,
   `developer`, `year`, `category`, `controls`, `maxPlayers`, `rating`,
   `description`, `image`, and `play_url`.
3. Add the description key `arcade.hub.game_<N>` to
   `arcade/lang/id/arcade.php` **and** `arcade/lang/en/arcade.php`.
4. Add the game slug to `$arcade_games` in `sitemap.php` so the page is included
   while arcade is enabled (the source file is resolved as `index.html`, or
   `index.php` for chess).
5. For a static game, add UI strings to the `arcade/assets/js/arcade-i18n.js`
   dictionary (see [i18n](#i18n)).
6. Add tests under `tests/arcade/` and paired documentation in
   `docs/id/arcade/` + `docs/en/arcade/`.

## i18n

Arcade uses two translation mechanisms.

### PHP Pages: `arcade/lang`

PHP pages call `meel_t('arcade...')`. The `arcade` catalog is loaded by
`meel_lang_catalog()` (`modules/core/helpers/i18n.php`):

1. `lang/<locale>/arcade.php` in core, when present;
2. otherwise, fall back to a module's `*/lang/<locale>/arcade.php` →
   `arcade/lang/<locale>/arcade.php`.

Keys are namespaced by domain, for example `arcade.hub.*` for the hub and
`arcade.rhythm.api.*` for Rhythm API error messages. The server locale comes
from the `meel_lang` cookie (`meel_locale()`, default `id`, supported `id` and
`en`).

### Static Pages: `arcade-i18n.js`

Static games are plain HTML without PHP, so translation happens in the browser
via `arcade/assets/js/arcade-i18n.js`:

- The `DICT.en` dictionary uses the **Indonesian source text as the key** and
  the English translation as the value.
- The language is read from the `meel_lang` `localStorage` key (the same source
  as the main app).
- A `MutationObserver` translates text nodes and attributes added after load,
  so dynamic elements are translated too.
- Strings without a dictionary entry stay in Indonesian (safe fallback).

### Adding Strings

- PHP: add the same key to `arcade/lang/id/arcade.php` and
  `arcade/lang/en/arcade.php`.
- Static: write the Indonesian text in the HTML, then add a
  `"Indonesian text": "English text"` pair to `DICT.en`.

## Adding a New Optional Module

Add a new entry in `Modules::OPTIONAL` (marker, flag_file, setting,
home_route), move its routes to `OPTIONAL_ROUTES` if using the router, then
add its module card in `admin/modules.php`.
