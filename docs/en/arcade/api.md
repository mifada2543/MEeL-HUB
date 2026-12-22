# 🔌 Rhythm API

This API serves MEeL!Mania (`arcade/rhythm/`) with song listing, beatmaps, song
upload, and song deletion. All files live in `arcade/rhythm/api/` and are
registered as optional routes in `Modules::OPTIONAL_ROUTES`.

## Overview

| Item | Description |
|---|---|
| Base path | `/arcade/rhythm/api/` |
| Format | JSON (`Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`) |
| Errors | `{"error": "<message>"}` with the relevant HTTP status |
| Module gate | While arcade is disabled, the router answers `404` `{"error": "Module not available"}` for this API prefix |
| Auth | Only `upload` and `delete`; `songs` and `beatmap` are public |
| CSRF | Required for `upload` and `delete` (standard MEeL token) |

## `config.php` (Shared Bootstrap)

Not an endpoint and has no response of its own — every other endpoint includes
it. It provides:

- `define('MEEL_API_CONTEXT', true)` then loads `auth/config.php` (`$conn`,
  session, MEeL helpers);
- the `$FFMPEG_BIN`/`$FFPROBE_BIN` binary paths;
- upload directories `$UPLOAD_DIR` (`arcade/rhythm/uploads/`) plus
  `$AUDIO_DIR`, `$COVER_DIR`;
- `$MAX_DURATION` (300 seconds) and `$MAX_AUDIO_SIZE` (20 MB) limits, and the
  allowed audio MIME/extensions lists;
- the `api_respond()`, `api_error()`, `require_auth()`, `get_auth_user()`,
  `probe_duration()`, `probe_audio_info()`, `transcode_flac_to_opus()`,
  `validate_audio_mime()`, `unique_filename()`, `sanitize_filename()` helpers.

## `songs.php` (GET)

Returns the built-in songs plus active uploaded songs.

| Parameter | Default | Description |
|---|---|---|
| `sort` | `default` | `default` (newest), `bpm`, `difficulty`, `newest`, `plays` |
| `user_id` | — | Filter uploaded songs by a specific user |
| `search` | — | Search title/artist (LIKE) |

Response:

```json
{
  "songs": [
    {
      "id": "starlight", "title": "Starlight Serenade", "artist": "Synth Wave",
      "bpm": 128, "difficulty": 2, "difficulty_label": "Normal",
      "duration": 60, "note_count": 198, "color": ["#ec4899", "#a855f7"],
      "emoji": "✨", "type": "builtin", "cover_url": "songs/starlight/cover.svg",
      "user_id": null, "username": null, "play_count": 0, "created_at": null
    }
  ],
  "total": 12,
  "builtin_count": 10,
  "custom_count": 2
}
```

(The `total`/`builtin_count`/`custom_count` numbers are illustrative only.)

Built-in songs are read from `arcade/rhythm/songs/_index.json`; uploaded songs
come from the `arcade_song` table (`is_active = 1`, at most 100 rows).

## `beatmap.php` (GET)

Returns the details and beatmap of a single song.

| Parameter | Required | Description |
|---|---|---|
| `id` | Yes | Built-in song ID (string, e.g. `starlight`) or numeric `arcade_song` ID |

Behavior:

- Non-numeric ID with a `songs/<id>/beatmap.json` file → built-in song, metadata
  from `_index.json`.
- Numeric ID → active uploaded song (`is_active = 1`); `play_count` is
  incremented by 1.
- The response contains `id`, `type` (`builtin`/`custom`), `title`, `artist`,
  `bpm`, `difficulty`, `difficulty_label`, `duration`, `note_count`, `beatmap`,
  `audio_url`, `cover_url`, `color`, `emoji`, `user_id`, `username`.
- Errors: `400` when `id` is invalid, `404` when the song/beatmap is not found.

## `upload.php` (POST)

Uploads a new song or edits an existing one. Requires login + CSRF.

| Field | Required | Rules |
|---|---|---|
| `title` | Yes | At most 120 characters |
| `artist` | No | Defaults to "Unknown Artist" |
| `bpm` | Yes | 60–300 |
| `difficulty` | No | 1–5 (default 2); label Easy/Normal/Hard/Expert/Insane |
| `beatmap_json` | Yes | JSON `{"notes": [...]}`; 10–5000 notes |
| `audio` | Yes | mp3/ogg/opus/flac/wav file, max 20 MB, max 300 seconds |
| `cover` | No | jpeg/png/gif/webp, max 5 MB |
| `color_primary` | No | Hex `#rrggbb` (default `#ec4899`) |
| `color_secondary` | No | Hex `#rrggbb` (default `#a855f7`) |
| `song_id` | No | When set → edit your own song (or any song as admin) |

Each note has `t` (time in ms, ≥ 0), `l` (lane 0–3), and an optional `e`
(hold end, must be > `t` and ≤ 300000). Notes are sorted by `t`.
Upload limit: 10 songs per hour per user (admins exempt).

Success response:

```json
{ "success": true, "song_id": 7, "message": "Beatmap uploaded successfully!" }
```

Side effects: files are stored in `uploads/audio/` and `uploads/cover/`, the
beatmap in `uploads/beatmap/beatmap_<song_id>.json`, and the activity log
records `upload_arcade_beatmap`.

## `delete.php` (POST)

Deletes an uploaded song. Requires login + CSRF.

| Field | Required | Description |
|---|---|---|
| `song_id` | Yes | `arcade_song` ID |

Only the song owner or an admin may delete. The DB row, audio file, cover, and
beatmap are removed in one transaction (files are cleaned up after commit).

Success response:

```json
{ "success": true, "message": "Beatmap deleted successfully." }
```

## Error Codes

| Status | When |
|---|---|
| `400` | Validation failed (title, BPM, difficulty, JSON/notes, audio format/size/duration, cover, upload limit, CSRF) |
| `401` | Not logged in (`upload`, `delete`) |
| `403` | Not the song owner and not an admin (`delete`) |
| `404` | Song/beatmap not found, or the arcade module is disabled |
| `405` | Method is not POST (`upload`, `delete`) |
| `500` | Database/storage failure during a transaction |

Error messages come from the `arcade.rhythm.api.*` i18n catalog
(`arcade/lang/<locale>/arcade.php`), so the text follows the active language.
