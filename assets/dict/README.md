# JMdict SQLite (skema v3)

Kamus ini dipakai `modules/core/japanese.php` untuk memberi gloss bahasa
Inggris pada metadata Jepang. MeCab hanya menyediakan segmentasi, bacaan, dan
part of speech; arti kata berasal dari JMdict.

## Sumber dan lisensi

Data berasal dari **JMdict**, milik Electronic Dictionary Research and
Development Group (EDRDG), dan didistribusikan di bawah
[Creative Commons Attribution-ShareAlike 4.0 International (CC BY-SA 4.0)](https://www.edrdg.org/edrdg/licence.html).

- Proyek: https://www.edrdg.org/wiki/index.php/JMdict-EDICT_Dictionary_Project
- Lisensi: https://www.edrdg.org/edrdg/licence.html

Jika kamus ini didistribusikan ulang (termasuk di dalam paket MEeL), atribusi
di atas dan lisensi CC BY-SA 4.0 harus tetap disertakan.

## Skema

```sql
CREATE TABLE entries (
    id      INTEGER PRIMARY KEY,
    recipe  BLOB NOT NULL     -- token gloss (lihat "Encoding recipe")
);

CREATE TABLE words (
    id INTEGER PRIMARY KEY,   -- mulai dari 3; 0-2 dipakai sebagai kode pemisah
    w  TEXT NOT NULL
);

CREATE TABLE keys (
    reading  TEXT NOT NULL PRIMARY KEY,  -- bentuk kanji atau kana
    entry_id INTEGER NOT NULL
) WITHOUT ROWID;

PRAGMA user_version = 3;
```

Riwayat skema dan ukuran berkas:

| Versi | Isi | Ukuran |
|---|---|---|
| v1 | satu baris per bentuk kata, gloss diduplikasi (496.262 baris) | 41 MB |
| v2 | gloss dipisah dari kunci pencarian (196.327 gloss unik) | 22,2 MB |
| v3 | gloss di-tokenisasi + `keys` satu baris per reading | 17,9 MB |

Pada v3, `keys` menyimpan **satu baris per reading** karena query runtime lama
(`ORDER BY pos LIMIT 1`) selalu memilih baris sumber paling awal; pemenang itu
dimaterialisasi saat build sehingga kolom `pos` tidak perlu disimpan.

## Encoding recipe

`entries.recipe` adalah deretan **varint LEB128** (little-endian, 7 bit per
byte). Nilai yang dipakai:

| Nilai | Arti |
|---|---|
| `0` | baris baru (`"\n"`) |
| `1` | titik koma (`";"`) |
| `2` | spasi (`" "`) |
| `>= 3` | id pada tabel `words` |

Gloss utuh direkonstruksi dengan menggabungkan token sesuai urutan, sehingga
teks yang disimpan tetap identik dengan sumber JMdict. Tiga pemisah itulah
satu-satunya titik potong; sisa teks (tanda baca, angka, karakter non-ASCII)
menjadi satu token utuh.

## Query runtime

```sql
-- ambil recipe
SELECT e.recipe
FROM keys k
JOIN entries e ON e.id = k.entry_id
WHERE k.reading = :w;

-- decode di PHP
SELECT w FROM words WHERE id = :id
```

`meel_japanese_decode_recipe()` di `modules/core/japanese.php` melakukan decode
dengan cache id kata per proses. Untuk homofon seperti `こう`, hasilnya sama
dengan skema lama karena pemenangnya sudah dipilih saat build.

## Mengapa di-tokenisasi

Gloss Inggris sangat berulang di level kata: 196.327 gloss unik memakai
116.132 kata unik. Menyimpan id kata (varint) jauh lebih murah daripada teks
berulang, tetapi perlu diingat bahwa kompresi deflate pada ZIP sudah
menangani sebagian besar pengulangan teks itu:

| Berkas | mentah | deflate |
|---|---|---|
| v2 | 22,2 MB | 10,5 MB |
| v3 | 17,9 MB | 9,0 MB |

Tokenisasi tanpa pemadatan `keys` justru memperburuk hasil deflate
(10,8 MB), karena tabel `keys` (13,9 MB) adalah bagian terbesar berkas.
Karena itu v3 selalu memakai keduanya.

## Membangun ulang

Dari database skema v1 maupun v2:

```bash
php scripts/build-jmdict-sqlite.php \
  --source=/path/ke/jmdict-v2.sqlite3 \
  --out=/tmp/jmdict-v3.sqlite3 --force

mv /tmp/jmdict-v3.sqlite3 assets/dict/jmdict.sqlite3
```

Skrip memverifikasi jumlah baris, `PRAGMA integrity_check`, round-trip seluruh
gloss, dan kesamaan hasil lookup untuk **semua** reading sebelum menulis
output. Bila sumber sudah v3, skrip tidak melakukan apa pun.
