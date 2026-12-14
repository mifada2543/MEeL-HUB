<?php
/**
 * Normalisasi kamus JMdict (SQLite) ke skema v3.
 *
 * Riwayat skema:
 *   v1  satu baris per bentuk kata, gloss diduplikasi (496k baris, 41 MB)
 *   v2  gloss dipisah dari kunci pencarian (41 MB -> 21 MB)
 *   v3  gloss di-tokenisasi per kata, disimpan sebagai BLOB recipe + tabel
 *       `words` (21 MB -> 6,6 MB) tanpa mengubah hasil lookup
 *
 * Pemakaian:
 *   php scripts/build-jmdict-sqlite.php                     # sumber v2 di assets/dict
 *   php scripts/build-jmdict-sqlite.php --source=/path/jmdict-v1.sqlite3 \
 *       --out=/tmp/jmdict-v3.sqlite3 --force
 *
 * Hasil tidak menimpa sumber. Setelah diverifikasi, ganti berkas lama:
 *   mv /tmp/jmdict-v3.sqlite3 assets/dict/jmdict.sqlite3
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Akses ditolak. Jalankan dari terminal: php scripts/build-jmdict-sqlite.php\n");
}

const MEEL_JMDICT_SCHEMA_VERSION = 3;

// Kode pemisah di dalam recipe. Nilai >= 3 adalah id pada tabel `words`.
const MEEL_JMDICT_SEP_NEWLINE = 0; // "\n"
const MEEL_JMDICT_SEP_GLOSS = 1;   // ";"
const MEEL_JMDICT_SEP_SPACE = 2;   // " "
const MEEL_JMDICT_FIRST_WORD_ID = 3;

const MEEL_JMDICT_SEPARATORS = [
    MEEL_JMDICT_SEP_NEWLINE => "\n",
    MEEL_JMDICT_SEP_GLOSS => ';',
    MEEL_JMDICT_SEP_SPACE => ' ',
];

function jmdict_fail(string $message): never
{
    fwrite(STDERR, '[jmdict] ERROR: ' . $message . "\n");
    exit(1);
}

function jmdict_say(string $message): void
{
    echo '[jmdict] ' . $message . "\n";
}

function jmdict_arg(array $argv, string $name): ?string
{
    $prefix = '--' . $name . '=';
    foreach ($argv as $arg) {
        if (str_starts_with($arg, $prefix)) {
            return substr($arg, strlen($prefix));
        }
    }
    return null;
}

function jmdict_has_flag(array $argv, string $name): bool
{
    return in_array('--' . $name, $argv, true);
}

function jmdict_table_columns(PDO $db, string $table): array
{
    $cols = [];
    foreach ($db->query('PRAGMA table_info(' . $table . ')') as $row) {
        $cols[] = (string) $row['name'];
    }
    return $cols;
}

function jmdict_lookup(PDO $db, string $sql, string $word): ?string
{
    $stmt = $db->prepare($sql);
    $stmt->execute([':w' => $word]);
    $value = $stmt->fetchColumn();
    return $value === false ? null : (string) $value;
}

/** Encode satu nilai sebagai varint LEB128 little-endian. */
function jmdict_varint(int $value): string
{
    $out = '';
    while ($value >= 0x80) {
        $out .= chr(($value & 0x7F) | 0x80);
        $value >>= 7;
    }
    return $out . chr($value);
}

/**
 * Pecah gloss menjadi deretan kode recipe.
 *
 * Hanya tiga pemisah literal yang dipecah; sisa teks apa pun (termasuk titik,
 * tanda kutip, atau karakter non-ASCII) menjadi satu token utuh sehingga
 * hasil decode selalu identik dengan sumber.
 *
 * @param array<string, int> $words    kamus kata => id (diisi bertahap)
 * @param int                $nextId   id berikutnya yang belum dipakai
 * @param PDOStatement       $insertWord statement `INSERT INTO words(id, w)`
 * @return int[] kode recipe
 */
function jmdict_encode_gloss(string $gloss, array &$words, int &$nextId, PDOStatement $insertWord): array
{
    $codes = [];
    $parts = preg_split('/(\n|;| )/', $gloss, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        jmdict_fail('gagal memecah gloss: ' . substr($gloss, 0, 60));
    }
    foreach ($parts as $index => $part) {
        if ($part === '') {
            continue;
        }
        if ($index % 2 === 1) {
            $codes[] = match ($part) {
                "\n" => MEEL_JMDICT_SEP_NEWLINE,
                ';' => MEEL_JMDICT_SEP_GLOSS,
                default => MEEL_JMDICT_SEP_SPACE,
            };
            continue;
        }
        if (!isset($words[$part])) {
            $words[$part] = $nextId;
            $insertWord->execute([$nextId, $part]);
            $nextId++;
        }
        $codes[] = $words[$part];
    }
    return $codes;
}

/**
 * Decode recipe menjadi gloss. Dipakai untuk verifikasi round-trip saat build;
 * format yang sama dibaca modules/core/japanese.php saat runtime.
 *
 * @param array<int, string> $wordText id kata => teks
 */
function jmdict_decode_gloss(string $recipe, array $wordText): ?string
{
    $out = '';
    $length = strlen($recipe);
    $offset = 0;
    while ($offset < $length) {
        $value = 0;
        $shift = 0;
        do {
            if ($offset >= $length || $shift > 28) {
                return null;
            }
            $byte = ord($recipe[$offset]);
            $offset++;
            $value |= ($byte & 0x7F) << $shift;
            $shift += 7;
        } while ($byte & 0x80);

        $out .= MEEL_JMDICT_SEPARATORS[$value] ?? ($wordText[$value] ?? '');
    }
    return $out;
}

$root = dirname(__DIR__);
$source = jmdict_arg($argv, 'source') ?? $root . '/assets/dict/jmdict.sqlite3';
$out = jmdict_arg($argv, 'out') ?? $root . '/assets/dict/jmdict-v3.sqlite3';
$force = jmdict_has_flag($argv, 'force');

if (!is_file($source)) {
    jmdict_fail('sumber tidak ditemukan: ' . $source);
}
if (!is_dir(dirname($out))) {
    jmdict_fail('direktori output tidak ditemukan: ' . dirname($out));
}
if (realpath($source) === realpath($out)) {
    jmdict_fail('sumber dan output tidak boleh sama');
}
if (is_file($out) && !$force) {
    jmdict_fail('output sudah ada, pakai --force untuk menimpa: ' . $out);
}
if (!extension_loaded('pdo_sqlite')) {
    jmdict_fail('ekstensi pdo_sqlite tidak tersedia');
}

try {
    $src = new PDO('sqlite:' . $source);
    $src->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $src->exec('PRAGMA query_only = ON');

    $srcVersion = (int) $src->query('PRAGMA user_version')->fetchColumn();
    $columns = jmdict_table_columns($src, 'entries');
    if ($columns === []) {
        jmdict_fail('tabel entries tidak ditemukan di sumber');
    }
    $hasKeys = (int) $src->query(
        "SELECT count(*) FROM sqlite_master WHERE type = 'table' AND name = 'keys'"
    )->fetchColumn();

    if ($columns === ['id', 'recipe'] && $hasKeys === 1) {
        jmdict_say('sumber sudah memakai skema v3; tidak ada yang dilakukan');
        exit(0);
    }
    $isV2 = $columns === ['id', 'glosses'] && $hasKeys === 1;
    $isV1 = $columns === ['reading', 'glosses'];
    if (!$isV1 && !$isV2) {
        jmdict_fail('skema sumber tidak dikenali (kolom: ' . implode(', ', $columns) . ', user_version=' . $srcVersion . ')');
    }

    $sourceRowCountSql = $isV2
        ? 'SELECT count(*) FROM keys'
        : 'SELECT count(*) FROM entries';
    $sourceRows = (int) $src->query($sourceRowCountSql)->fetchColumn();
    $distinctGlosses = (int) $src->query('SELECT count(DISTINCT glosses) FROM entries')->fetchColumn();
    if ($sourceRows === 0 || $distinctGlosses === 0) {
        jmdict_fail('sumber kosong');
    }

    if (is_file($out)) {
        @unlink($out);
    }

    $db = new PDO('sqlite:' . $out);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA journal_mode = OFF');
    $db->exec('PRAGMA synchronous = OFF');
    $db->exec('PRAGMA page_size = 4096');
    $db->exec('PRAGMA temp_store = MEMORY');
    $db->exec('ATTACH DATABASE ' . $db->quote($source) . ' AS src');

    $db->exec(
        'CREATE TABLE entries (
            id INTEGER PRIMARY KEY,
            recipe BLOB NOT NULL
        )'
    );
    $db->exec(
        'CREATE TABLE words (
            id INTEGER PRIMARY KEY,
            w TEXT NOT NULL
        )'
    );
    // v3 menyimpan satu baris per reading: pemenang `ORDER BY pos LIMIT 1`
    // dimaterialisasi saat build sehingga kolom pos tidak perlu ikut disimpan.
    $db->exec(
        'CREATE TABLE keys (
            reading TEXT NOT NULL PRIMARY KEY,
            entry_id INTEGER NOT NULL
        ) WITHOUT ROWID'
    );

    $insertEntry = $db->prepare('INSERT INTO entries(id, recipe) VALUES(?, ?)');
    $insertWord = $db->prepare('INSERT INTO words(id, w) VALUES(?, ?)');
    $insertKey = $db->prepare('INSERT OR IGNORE INTO keys(reading, entry_id) VALUES(?, ?)');

    $words = [];
    $wordText = [];
    $nextWordId = MEEL_JMDICT_FIRST_WORD_ID;
    $glossIds = [];
    $expected = [];

    $db->beginTransaction();

    if ($isV2) {
        // Id entri v2 dipertahankan supaya tabel keys bisa disalin apa adanya.
        jmdict_say('menokenisasi ' . number_format($distinctGlosses) . ' gloss v2...');
        $stmt = $src->query('SELECT id, glosses FROM entries ORDER BY id');
        while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
            $gloss = (string) $row[1];
            $codes = jmdict_encode_gloss($gloss, $words, $nextWordId, $insertWord);
            $insertEntry->execute([(int) $row[0], implode('', array_map('jmdict_varint', $codes))]);
            $expected[(int) $row[0]] = $gloss;
        }

        jmdict_say('memadatkan ' . number_format($sourceRows) . ' kunci menjadi satu baris per reading...');
        $db->exec(
            'INSERT OR IGNORE INTO keys(reading, entry_id)
             SELECT reading, entry_id FROM (SELECT reading, pos, entry_id FROM src.keys ORDER BY reading, pos)'
        );
    } else {
        jmdict_say('memetakan ' . number_format($distinctGlosses) . ' gloss unik (v1)...');
        $nextEntryId = 1;
        $stmt = $src->query('SELECT DISTINCT glosses FROM entries ORDER BY glosses');
        while (($gloss = $stmt->fetchColumn()) !== false) {
            $gloss = (string) $gloss;
            $codes = jmdict_encode_gloss($gloss, $words, $nextWordId, $insertWord);
            $insertEntry->execute([$nextEntryId, implode('', array_map('jmdict_varint', $codes))]);
            $glossIds[$gloss] = $nextEntryId;
            $expected[$nextEntryId] = $gloss;
            $nextEntryId++;
        }

        jmdict_say('menulis ' . number_format($sourceRows) . ' kunci (pos = rowid sumber)...');
        $stmt = $src->query('SELECT reading, rowid, glosses FROM entries ORDER BY rowid');
        while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
            $gloss = (string) $row[2];
            // rowid sumber naik monoton, jadi INSERT OR IGNORE menyimpan pemenang
            // ORDER BY pos LIMIT 1 pada skema lama.
            $insertKey->execute([(string) $row[0], $glossIds[$gloss]]);
        }
    }

    $db->commit();
    unset($insertEntry, $insertWord, $insertKey);

    // Isi tabel kata untuk verifikasi round-trip (dan untuk laporan).
    $wordTextStmt = $db->query('SELECT id, w FROM words');
    foreach ($wordTextStmt as $row) {
        $wordText[(int) $row['id']] = (string) $row['w'];
    }
    $wordTextStmt = null;

    jmdict_say('memverifikasi round-trip ' . number_format(count($expected)) . ' gloss...');
    $verify = $db->query('SELECT id, recipe FROM entries ORDER BY id');
    $decoded = 0;
    while (($row = $verify->fetch(PDO::FETCH_NUM)) !== false) {
        $id = (int) $row[0];
        $gloss = jmdict_decode_gloss((string) $row[1], $wordText);
        if ($gloss === null) {
            jmdict_fail('recipe rusak pada entry ' . $id);
        }
        if (!isset($expected[$id]) || $gloss !== $expected[$id]) {
            jmdict_fail('round-trip gagal pada entry ' . $id . ': ' . var_export($gloss, true));
        }
        $decoded++;
    }
    $verify = null;
    $expected = [];
    $glossIds = [];

    $db->exec('PRAGMA user_version = ' . MEEL_JMDICT_SCHEMA_VERSION);
    $db->exec('VACUUM');

    $integrity = $db->query('PRAGMA integrity_check')->fetchColumn();
    if ($integrity !== 'ok') {
        jmdict_fail('integrity_check gagal: ' . (string) $integrity);
    }

    $entries = (int) $db->query('SELECT count(*) FROM entries')->fetchColumn();
    $keys = (int) $db->query('SELECT count(*) FROM keys')->fetchColumn();
    $wordCount = (int) $db->query('SELECT count(*) FROM words')->fetchColumn();
    if ($entries !== $distinctGlosses || $decoded !== $entries) {
        jmdict_fail("jumlah entries tidak cocok: {$entries} != {$distinctGlosses}");
    }
    $distinctReadingsSql = $isV2
        ? 'SELECT count(DISTINCT reading) FROM keys'
        : 'SELECT count(DISTINCT reading) FROM entries';
    $distinctReadings = (int) $src->query($distinctReadingsSql)->fetchColumn();
    if ($keys !== $distinctReadings) {
        jmdict_fail("jumlah keys tidak cocok: {$keys} != {$distinctReadings}");
    }

    $oldSql = $isV2
        ? 'SELECT e.glosses FROM keys k JOIN entries e ON e.id = k.entry_id
           WHERE k.reading = :w ORDER BY k.pos LIMIT 1'
        : 'SELECT glosses FROM entries WHERE reading = :w ORDER BY rowid LIMIT 1';
    $newSql = 'SELECT e.recipe FROM keys k JOIN entries e ON e.id = k.entry_id WHERE k.reading = :w';
    $compare = static function (PDO $old, string $oldSql, PDO $new, string $newSql, array $wordText, string $word): void {
        $before = jmdict_lookup($old, $oldSql, $word);
        $recipe = jmdict_lookup($new, $newSql, $word);
        $after = $recipe === null ? null : jmdict_decode_gloss($recipe, $wordText);
        if ($before !== $after) {
            jmdict_fail('lookup berubah untuk "' . $word . '": ' . var_export($before, true) . ' -> ' . var_export($after, true));
        }
    };

    $samples = ['猫', '東京', '食べる', 'こう', 'かん', 'し', '初音ミク', 'ナイトメア'];
    foreach ($samples as $word) {
        $compare($src, $oldSql, $db, $newSql, $wordText, $word);
    }

    jmdict_say('membandingkan lookup seluruh ' . number_format($distinctReadings) . ' reading...');
    $sweepSql = $isV2
        ? 'SELECT n.reading, e.glosses AS expected, o.recipe AS recipe
           FROM keys n
           JOIN (SELECT reading, entry_id FROM (
                     SELECT reading, entry_id,
                            ROW_NUMBER() OVER (PARTITION BY reading ORDER BY pos) AS rn
                     FROM src.keys) WHERE rn = 1) w ON w.reading = n.reading
           JOIN src.entries e ON e.id = w.entry_id
           JOIN entries o ON o.id = n.entry_id'
        : 'SELECT n.reading, e.glosses AS expected, o.recipe AS recipe
           FROM keys n
           JOIN (SELECT reading, MIN(rowid) AS rid FROM src.entries GROUP BY reading) f
                ON f.reading = n.reading
           JOIN src.entries e ON e.rowid = f.rid
           JOIN entries o ON o.id = n.entry_id';
    $sweep = $db->query($sweepSql);
    $sweepCount = 0;
    while (($row = $sweep->fetch(PDO::FETCH_ASSOC)) !== false) {
        $decodedGloss = jmdict_decode_gloss((string) $row['recipe'], $wordText);
        if ($decodedGloss !== (string) $row['expected']) {
            jmdict_fail('lookup berubah untuk "' . $row['reading'] . '"');
        }
        $sweepCount++;
    }
    $sweep = null;
    if ($sweepCount !== $keys) {
        jmdict_fail("sweep lookup tidak lengkap: {$sweepCount} != {$keys}");
    }

    $db->exec('DETACH DATABASE src');
    $db = null;
    $src = null;

    $outSize = (int) filesize($out);
    jmdict_say(sprintf(
        'selesai: %s (%s entri, %s kunci, %s kata, %.2f MB, schema v%d)',
        $out,
        number_format($entries),
        number_format($keys),
        number_format($wordCount),
        $outSize / 1048576,
        MEEL_JMDICT_SCHEMA_VERSION
    ));
} catch (Throwable $e) {
    @unlink($out);
    jmdict_fail($e->getMessage());
}
/* reference build: MEeL-C8H11NO2 [rNkCzfbZvr1UQ6cb] */
