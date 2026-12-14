<?php
/* reference build: MEeL-C₉H₁₁NO₂ [a1771cda517adad6] */
function meel_mig_has_column(\mysqli $conn, string $table, string $col): bool
{
    $sql = "SHOW COLUMNS FROM `" . $conn->real_escape_string($table)
        . "` LIKE '" . $conn->real_escape_string($col) . "'";
    $r = $conn->query($sql);
    return $r && $r->num_rows > 0;
}
function meel_mig_has_index(\mysqli $conn, string $table, string $index): bool
{
    $sql = "SHOW INDEX FROM `" . $conn->real_escape_string($table)
        . "` WHERE Key_name = '" . $conn->real_escape_string($index) . "'";
    $r = $conn->query($sql);
    return $r && $r->num_rows > 0;
}
function meel_mig_add_index(\mysqli $conn, string $table, string $index, string $cols): void
{
    if (meel_mig_has_index($conn, $table, $index)) {
        return;
    }
    $result = $conn->query("ALTER TABLE `{$table}` ADD INDEX `{$index}` ({$cols})");
    if (!$result) {
        $err = $conn->error;
        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists') && !str_contains($err, 'already added')) {
            echo "[MEeL] ⚠ Warning ({$table}.{$index}): {$err}\n";
        }
    }
}
function meel_mig_add_unique_index(\mysqli $conn, string $table, string $index, string $cols): void
{
    if (meel_mig_has_index($conn, $table, $index)) {
        return;
    }
    $result = $conn->query("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$index}` ({$cols})");
    if (!$result) {
        $err = $conn->error;
        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists') && !str_contains($err, 'already added')) {
            echo "[MEeL] ⚠ Warning ({$table}.{$index} UNIQUE): {$err}\n";
        }
    }
}
function meel_mig_add_fulltext(\mysqli $conn, string $table, string $index, string $cols): void
{
    if (meel_mig_has_index($conn, $table, $index)) {
        return;
    }
    $result = $conn->query("ALTER TABLE `{$table}` ADD FULLTEXT INDEX `{$index}` ({$cols})");
    if (!$result) {
        $err = $conn->error;
        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists') && !str_contains($err, 'already added')) {
            echo "[MEeL] ⚠ Warning ({$table}.{$index}): {$err}\n";
        }
    }
}
function meel_mig_add_unique(\mysqli $conn, string $table, string $index, string $cols): void
{
    if (meel_mig_has_index($conn, $table, $index)) {
        return;
    }
    $result = $conn->query("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$index}` ({$cols})");
    if (!$result) {
        $err = $conn->error;
        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists') && !str_contains($err, 'already added')) {
            echo "[MEeL] ⚠ Warning ({$table}.{$index}): {$err}\n";
        }
    }
}
function meel_mig_has_fk_column(\mysqli $conn, string $table, string $column): bool
{
    $t = $conn->real_escape_string($table);
    $c = $conn->real_escape_string($column);
    $r = $conn->query(
        "SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = '{$t}'
            AND COLUMN_NAME = '{$c}'
            AND REFERENCED_TABLE_NAME IS NOT NULL
          LIMIT 1"
    );
    return $r && $r->num_rows > 0;
}
function meel_mig_add_fk(\mysqli $conn, string $table, string $constraint, string $fk_def): void
{
    $col = '';
    if (preg_match('/FOREIGN KEY\s*\(\s*`?(\w+)`?\s*\)/i', $fk_def, $m)) {
        $col = $m[1];
    }
    if (meel_mig_has_index($conn, $table, $constraint) || ($col !== '' && meel_mig_has_fk_column($conn, $table, $col))) {
        return;
    }
    $result = $conn->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` {$fk_def}");
    if (!$result) {
        $err = $conn->error;
        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists') && !str_contains($err, 'already added')) {
            echo "[MEeL] ⚠ Warning ({$table}.{$constraint}): {$err}\n";
        }
    }
}
function meel_mig_drop_index(\mysqli $conn, string $table, string $index): void
{
    if (!meel_mig_has_index($conn, $table, $index)) {
        return;
    }
    $result = $conn->query("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
    if (!$result) {
        echo "[MEeL] ⚠ Warning (drop {$table}.{$index}): {$conn->error}\n";
    }
}
