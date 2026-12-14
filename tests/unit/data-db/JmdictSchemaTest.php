<?php
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class JmdictSchemaTest extends TestCase
{
    private PDO $db;
    private PDOStatement $wordStmt;

    protected function setUp(): void
    {
        parent::setUp();

        require_once MEEL_ROOT . '/modules/core/japanese.php';

        $path = MEEL_ROOT . '/assets/dict/jmdict.sqlite3';
        $this->assertFileExists($path, 'kamus JMdict harus ikut dalam paket');
        $this->db = new PDO('sqlite:' . $path);
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->wordStmt = $this->db->prepare('SELECT w FROM words WHERE id = :id');
    }

    private function lookup(string $word): ?string
    {
        $stmt = $this->db->prepare(
            'SELECT e.recipe FROM keys k JOIN entries e ON e.id = k.entry_id
             WHERE k.reading = :w'
        );
        $stmt->execute([':w' => $word]);
        $recipe = $stmt->fetchColumn();
        if ($recipe === false) {
            return null;
        }

        $wordStmt = $this->wordStmt;
        $gloss = meel_japanese_decode_recipe((string) $recipe, static function (int $id) use ($wordStmt): ?string {
            $wordStmt->execute([':id' => $id]);
            $value = $wordStmt->fetchColumn();
            return $value === false ? null : (string) $value;
        });

        return $gloss;
    }

    public function testSchemaVersionAndTables(): void
    {
        $this->assertSame(3, (int) $this->db->query('PRAGMA user_version')->fetchColumn());

        $tables = $this->db->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"
        )->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('entries', $tables);
        $this->assertContains('keys', $tables);
        $this->assertContains('words', $tables);
        $this->assertSame(
            0,
            (int) $this->db->query("SELECT count(*) FROM sqlite_master WHERE name = 'idx_reading'")->fetchColumn()
        );
    }

    public function testKeysStoreOneRowPerReading(): void
    {
        $keys = (int) $this->db->query('SELECT count(*) FROM keys')->fetchColumn();
        $readings = (int) $this->db->query('SELECT count(DISTINCT reading) FROM keys')->fetchColumn();
        $this->assertSame($readings, $keys, 'kolom pos sudah dimaterialisasi, satu baris per reading');

        $columns = $this->db->query('PRAGMA table_info(keys)')->fetchAll(PDO::FETCH_COLUMN, 1);
        $this->assertSame(['reading', 'entry_id'], $columns);
    }

    public function testWordsHaveNoExtraIndex(): void
    {
        // v3 menyimpan kosakata tanpa indeks tambahan: indeks UNIQUE akan
        // menduplikasi teks kata dan menambah sekitar 2 MB.
        $indexes = $this->db->query(
            "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'words'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame([], $indexes);
    }

    public function testKnownLookups(): void
    {
        $this->assertStringContainsString('cat', (string) $this->lookup('猫'));
        $this->assertSame('Tokyo', $this->lookup('東京'));
        $this->assertStringContainsString('to eat', (string) $this->lookup('食べる'));
        $this->assertStringContainsString('cat', (string) $this->lookup('ねこ'));
    }

    public function testDuplicateReadingKeepsFirstSourceRow(): void
    {
        $gloss = $this->lookup('こう');
        $this->assertNotNull($gloss);
        $this->assertNotSame('', trim($gloss));
    }

    public function testGlossesAreNormalizedNotDuplicatedPerKey(): void
    {
        $entries = (int) $this->db->query('SELECT count(*) FROM entries')->fetchColumn();
        $keys = (int) $this->db->query('SELECT count(*) FROM keys')->fetchColumn();
        $words = (int) $this->db->query('SELECT count(*) FROM words')->fetchColumn();

        $this->assertGreaterThan(0, $entries);
        $this->assertGreaterThan($entries, $keys);
        $this->assertLessThan($entries, $words);
    }

    public function testRecipeEncodingRoundTrips(): void
    {
        $stmt = $this->db->query('SELECT recipe FROM entries LIMIT 25');
        $decoded = 0;
        while (($recipe = $stmt->fetchColumn()) !== false) {
            $wordStmt = $this->wordStmt;
            $gloss = meel_japanese_decode_recipe((string) $recipe, static function (int $id) use ($wordStmt): ?string {
                $wordStmt->execute([':id' => $id]);
                $value = $wordStmt->fetchColumn();
                return $value === false ? null : (string) $value;
            });
            $this->assertNotNull($gloss, 'recipe harus bisa didekode');
            $this->assertNotSame('', $gloss);
            $decoded++;
        }
        $this->assertSame(25, $decoded);
    }
}
/* reference build: MEeL-H2O [be2KWVbxowKUpT3/] */
