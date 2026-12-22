# 🔌 API Rhythm

API ini melayani MEeL!Mania (`arcade/rhythm/`) untuk daftar lagu, beatmap,
unggah, dan hapus lagu. Semua file berada di `arcade/rhythm/api/` dan
didaftarkan sebagai rute opsional di `Modules::OPTIONAL_ROUTES`.

## Ikhtisar

| Hal | Keterangan |
|---|---|
| Base path | `/arcade/rhythm/api/` |
| Format | JSON (`Content-Type: application/json; charset=utf-8`, `Cache-Control: no-store`) |
| Error | `{"error": "<pesan>"}` dengan status HTTP terkait |
| Gate modul | Saat arcade nonaktif, router menjawab `404` `{"error": "Module not available"}` untuk prefix API ini |
| Auth | Hanya `upload` dan `delete`; `songs` dan `beatmap` publik |
| CSRF | Wajib untuk `upload` dan `delete` (token MEeL standar) |

## `config.php` (Bootstrap Bersama)

Bukan endpoint dan tidak punya respons sendiri — file ini di-include semua
endpoint lain. Isinya:

- `define('MEEL_API_CONTEXT', true)` lalu memuat `auth/config.php` (`$conn`,
  sesi, helper MEeL);
- path binary `$FFMPEG_BIN`/`$FFPROBE_BIN`;
- direktori unggah `$UPLOAD_DIR` (`arcade/rhythm/uploads/`) beserta
  `$AUDIO_DIR`, `$COVER_DIR`;
- batas `$MAX_DURATION` (300 detik) dan `$MAX_AUDIO_SIZE` (20 MB), daftar MIME
  dan ekstensi audio yang diizinkan;
- helper `api_respond()`, `api_error()`, `require_auth()`, `get_auth_user()`,
  `probe_duration()`, `probe_audio_info()`, `transcode_flac_to_opus()`,
  `validate_audio_mime()`, `unique_filename()`, `sanitize_filename()`.

## `songs.php` (GET)

Mengembalikan daftar lagu bawaan + lagu unggahan yang aktif.

| Parameter | Default | Keterangan |
|---|---|---|
| `sort` | `default` | `default` (terbaru), `bpm`, `difficulty`, `newest`, `plays` |
| `user_id` | — | Filter lagu unggahan milik user tertentu |
| `search` | — | Cari pada judul/artis (LIKE) |

Respons:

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

(Angka pada `total`/`builtin_count`/`custom_count` hanya ilustrasi.)

Lagu bawaan dibaca dari `arcade/rhythm/songs/_index.json`; lagu unggahan dari
tabel `arcade_song` (`is_active = 1`, maksimal 100 baris).

## `beatmap.php` (GET)

Mengembalikan detail satu lagu beserta beatmap-nya.

| Parameter | Wajib | Keterangan |
|---|---|---|
| `id` | Ya | ID lagu bawaan (string, mis. `starlight`) atau ID numerik `arcade_song` |

Perilaku:

- ID non-numerik dengan file `songs/<id>/beatmap.json` → lagu bawaan, metadata
  dari `_index.json`.
- ID numerik → lagu unggahan aktif (`is_active = 1`); `play_count` ditambah 1.
- Respons berisi `id`, `type` (`builtin`/`custom`), `title`, `artist`, `bpm`,
  `difficulty`, `difficulty_label`, `duration`, `note_count`, `beatmap`,
  `audio_url`, `cover_url`, `color`, `emoji`, `user_id`, `username`.
- Error: `400` bila `id` tidak valid, `404` bila lagu/beatmap tidak ditemukan.

## `upload.php` (POST)

Mengunggah lagu baru atau mengedit lagu yang ada. Wajib login + CSRF.

| Field | Wajib | Aturan |
|---|---|---|
| `title` | Ya | Maksimal 120 karakter |
| `artist` | Tidak | Default "Unknown Artist" |
| `bpm` | Ya | 60–300 |
| `difficulty` | Tidak | 1–5 (default 2); label Easy/Normal/Hard/Expert/Insane |
| `beatmap_json` | Ya | JSON `{"notes": [...]}`; 10–5000 note |
| `audio` | Ya | File mp3/ogg/opus/flac/wav, maks. 20 MB, durasi maks. 300 detik |
| `cover` | Tidak | jpeg/png/gif/webp, maks. 5 MB |
| `color_primary` | Tidak | Hex `#rrggbb` (default `#ec4899`) |
| `color_secondary` | Tidak | Hex `#rrggbb` (default `#a855f7`) |
| `song_id` | Tidak | Bila diisi → edit lagu milik sendiri (atau admin) |

Setiap note berisi `t` (waktu ms, ≥ 0), `l` (lane 0–3), dan `e` opsional
(akhir hold, harus > `t` dan ≤ 300000). Note diurutkan berdasarkan `t`.
Batas unggah: 10 lagu per jam per user (admin dikecualikan).

Respons sukses:

```json
{ "success": true, "song_id": 7, "message": "Beatmap berhasil diupload!" }
```

Efek samping: file disimpan di `uploads/audio/` dan `uploads/cover/`, beatmap di
`uploads/beatmap/beatmap_<song_id>.json`, lalu activity log mencatat
`upload_arcade_beatmap`.

## `delete.php` (POST)

Menghapus lagu unggahan. Wajib login + CSRF.

| Field | Wajib | Keterangan |
|---|---|---|
| `song_id` | Ya | ID lagu di `arcade_song` |

Hanya pemilik lagu atau admin yang boleh menghapus. Baris DB, file audio,
cover, dan beatmap dihapus dalam satu transaksi (file dibersihkan setelah
commit).

Respons sukses:

```json
{ "success": true, "message": "Beatmap berhasil dihapus." }
```

## Kode Error

| Status | Kapan |
|---|---|
| `400` | Validasi gagal (judul, BPM, difficulty, JSON/note, format/ukuran/durasi audio, cover, limit unggah, CSRF) |
| `401` | Belum login (`upload`, `delete`) |
| `403` | Bukan pemilik lagu dan bukan admin (`delete`) |
| `404` | Lagu/beatmap tidak ditemukan, atau modul arcade nonaktif |
| `405` | Method bukan POST (`upload`, `delete`) |
| `500` | Kegagalan database/penyimpanan saat transaksi |

Pesan error diambil dari katalog i18n `arcade.rhythm.api.*`
(`arcade/lang/<locale>/arcade.php`), jadi teksnya mengikuti bahasa aktif.
