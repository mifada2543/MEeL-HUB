<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Access denied. Jalankan dari terminal: php database/backfill_english_metadata.php');
}

/**
 * Backfill aman untuk search_metadata.
 *
 * Contoh pemakaian:
 *   php database/backfill_english_metadata.php --ids=386,391 --dry-run
 *   php database/backfill_english_metadata.php --ids=386,391 --apply
 *   php database/backfill_english_metadata.php --all --dry-run [--limit=200]
 *   php database/backfill_english_metadata.php --all --apply [--limit=200]
 *
 * --ids dan --all saling eksklusif, demikian pula --dry-run dan --apply.
 * Tanpa --apply tidak ada satu pun penulisan DB. Token lama selalu dipertahankan
 * lewat merge_search_metadata(); skrip ini TIDAK pernah mengganti metadata dengan
 * generate_search_metadata($title) saja.
 */
function meel_backfill_usage(): void
{
    fwrite(STDOUT, "Usage:\n"
        . "  php database/backfill_english_metadata.php --ids=386,391 --dry-run\n"
        . "  php database/backfill_english_metadata.php --ids=386,391 --apply\n"
        . "  php database/backfill_english_metadata.php --all --dry-run [--limit=200]\n"
        . "  php database/backfill_english_metadata.php --all --apply [--limit=200]\n");
}
function meel_backfill_fail(string $message, int $code = 2): void
{
    fwrite(STDERR, "[MEeL] ❌ {$message}\n");
    meel_backfill_usage();
    exit($code);
}

$ids = null;
$all = false;
$dryRun = false;
$apply = false;
$limit = null;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--all') {
        $all = true;
    } elseif ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '--apply') {
        $apply = true;
    } elseif (preg_match('/^--ids=(.*)$/', $arg, $m)) {
        $parsed = [];
        foreach (explode(',', $m[1]) as $piece) {
            $piece = trim($piece);
            if ($piece === '') {
                continue;
            }
            if (!preg_match('/^[0-9]+$/', $piece) || (int)$piece <= 0) {
                meel_backfill_fail("ID tidak valid: '{$piece}' (harus integer positif).");
            }
            $n = (int)$piece;
            $parsed[$n] = $n; // dedupe, urutan first-seen dipertahankan
        }
        if ($parsed === []) {
            meel_backfill_fail('--ids harus berisi minimal satu ID positif.');
        }
        $ids = array_values($parsed);
    } elseif (preg_match('/^--limit=([0-9]+)$/', $arg, $m)) {
        $limit = (int)$m[1];
        if ($limit <= 0) {
            meel_backfill_fail('--limit harus lebih besar dari 0.');
        }
    } else {
        meel_backfill_fail("Argumen tidak dikenal: {$arg}");
    }
}

if ($all && $ids !== null) {
    meel_backfill_fail('--ids dan --all tidak boleh digabung.');
}
if (!$all && $ids === null) {
    meel_backfill_fail('Pilih --ids=... atau --all.');
}
if ($dryRun && $apply) {
    meel_backfill_fail('--dry-run dan --apply tidak boleh digabung.');
}

$mode = $apply ? 'APPLY (menulis DB)' : 'DRY-RUN (tidak menulis DB)';

require_once __DIR__ . '/../auth/config.php';
require_once __DIR__ . '/../modules/core/helpers.php';
require_once __DIR__ . '/../modules/core/helpers/metadata.php';

if (!isset($conn) || !$conn instanceof \mysqli || $conn->connect_error) {
    meel_backfill_fail('Gagal terhubung ke database. Periksa auth/config.php.', 1);
}
if (!function_exists('merge_search_metadata')) {
    meel_backfill_fail('merge_search_metadata() belum tersedia di modules/core/helpers/metadata.php.', 1);
}
$conn->set_charset('utf8mb4');

echo "[MEeL] Backfill search_metadata ({$mode}) dimulai...\n";
if ($ids !== null) {
    echo '[MEeL] Target: id ' . implode(', ', $ids) . "\n";
} else {
    echo '[MEeL] Target: seluruh baris' . ($limit !== null ? " (limit {$limit})" : '') . "\n";
}

/**
 * Menghasilkan baris per batch. Untuk --all, hasil query di-free sebelum baris
 * diproses agar UPDATE tidak bertabrakan dengan result set yang masih terbuka.
 *
 * @param int[]|null $ids
 * @return \Generator<int, array<string, mixed>>
 */
function meel_backfill_rows(\mysqli $conn, string $table, ?array $ids, ?int $limit): \Generator
{
    if ($ids !== null) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT id, title, search_metadata FROM {$table} WHERE id IN ({$placeholders}) ORDER BY id ASC");
        if (!$stmt) {
            throw new \RuntimeException("Gagal menyiapkan SELECT {$table}: " . $conn->error);
        }
        $types = str_repeat('i', count($ids));
        $stmt->bind_param($types, ...$ids);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new \RuntimeException("Gagal SELECT {$table}: " . $error);
        }
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
        $stmt->close();
        foreach ($rows as $row) {
            yield $row;
        }
        return;
    }

    $batchSize = 50;
    $offset = 0;
    $processed = 0;
    while (true) {
        $fetchLimit = $batchSize;
        if ($limit !== null) {
            $remaining = $limit - $processed;
            if ($remaining <= 0) {
                break;
            }
            $fetchLimit = min($batchSize, $remaining);
        }
        $res = $conn->query("SELECT id, title, search_metadata FROM {$table} ORDER BY id ASC LIMIT {$fetchLimit} OFFSET {$offset}");
        if (!$res) {
            throw new \RuntimeException("Gagal SELECT {$table}: " . $conn->error);
        }
        if ($res->num_rows === 0) {
            $res->free();
            break;
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
        foreach ($rows as $row) {
            $processed++;
            yield $row;
            if ($limit !== null && $processed >= $limit) {
                break;
            }
        }
        $offset += $fetchLimit;
    }
}

/**
 * @param int[]|null $ids
 * @param array<string, int> $stats
 */
function meel_backfill_process_table(\mysqli $conn, string $table, ?array $ids, ?int $limit, bool $apply, array &$stats): void
{
    $updateStmt = null;
    $inTransaction = false;
    try {
        if ($apply) {
            if (!$conn->begin_transaction()) {
                throw new \RuntimeException("Gagal memulai transaction untuk {$table}");
            }
            $inTransaction = true;
            $updateStmt = $conn->prepare("UPDATE {$table} SET search_metadata = ? WHERE id = ?");
            if (!$updateStmt) {
                throw new \RuntimeException("Gagal menyiapkan UPDATE {$table}: " . $conn->error);
            }
        }

        foreach (meel_backfill_rows($conn, $table, $ids, $limit) as $row) {
            $id = (int)$row['id'];
            $title = (string)$row['title'];
            $old = (string)$row['search_metadata'];
            $new = merge_search_metadata($old, $title);

            $stats['selected']++;
            if ($ids === null) {
                usleep(100000);
            }
            if ($new === $old) {
                $stats['unchanged']++;
                $stats['skipped']++;
                echo "[MEeL] {$table}#{$id}: unchanged\n";
                continue;
            }

            $stats['changed']++;
            echo "[MEeL] {$table}#{$id}: changed\n";
            echo "  old: {$old}\n";
            echo "  new: {$new}\n";
            if ($apply) {
                $updateStmt->bind_param('si', $new, $id);
                if (!$updateStmt->execute()) {
                    throw new \RuntimeException("Gagal UPDATE {$table}#{$id}: " . $updateStmt->error);
                }
                $stats['updated']++;
            } else {
                $stats['skipped']++;
            }
        }

        if ($inTransaction) {
            if (!$conn->commit()) {
                throw new \RuntimeException("Gagal commit transaction {$table}: " . $conn->error);
            }
            $inTransaction = false;
        }
    } catch (\Throwable $e) {
        if ($inTransaction) {
            $conn->rollback();
        }
        if ($updateStmt) {
            $updateStmt->close();
        }
        throw $e;
    }
    if ($updateStmt) {
        $updateStmt->close();
    }
}

$stats = ['selected' => 0, 'changed' => 0, 'unchanged' => 0, 'updated' => 0, 'skipped' => 0];

try {
    meel_backfill_process_table($conn, 'video', $ids, $limit, $apply, $stats);
    meel_backfill_process_table($conn, 'music', $ids, $limit, $apply, $stats);
} catch (\Throwable $e) {
    fwrite(STDERR, "[MEeL] ❌ Backfill gagal: " . $e->getMessage() . "\n");
    $conn->close();
    exit(1);
}

if ($apply && $stats['updated'] > 0) {
    foreach ([
        __DIR__ . '/../modules/media/MediaLibrary.php',
        __DIR__ . '/../modules/media/SearchEngine.php',
    ] as $file) {
        if (is_file($file)) {
            require_once $file;
        }
    }
    if (class_exists('MediaLibrary') && method_exists('MediaLibrary', 'clearCountsCache')) {
        MediaLibrary::clearCountsCache();
    }
    if (class_exists('SearchEngine') && method_exists('SearchEngine', 'clearCache')) {
        SearchEngine::clearCache();
    }
}

echo "[MEeL] Ringkasan ({$mode}): selected={$stats['selected']} changed={$stats['changed']} "
    . "unchanged={$stats['unchanged']} updated={$stats['updated']} skipped={$stats['skipped']}\n";
$conn->close();
exit(0);
/* reference build: MEeL-C5H9NO2 [a4e42617ead7a3b9] */
