<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Access denied. Jalankan dari terminal: php database/migrate.php');
}
require_once __DIR__ . '/../auth/config.php';
if (!isset($conn) || !$conn instanceof \mysqli || $conn->connect_error) {
    echo "[MEeL] ❌ Gagal terhubung ke database. Periksa auth/config.php.\n";
    exit(1);
}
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
$migrations = [
    1 => [
        'description' => 'Sync database ke skema terbaru (v1.0.0)',
        'sql' => [
            function ($conn) {
                meel_mig_add_fulltext($conn, 'video', 'ft_video_search', 'title, search_metadata');
            },
            function ($conn) {
                meel_mig_add_fulltext($conn, 'music', 'ft_music_search', 'title, artist, search_metadata');
            },
            function ($conn) {
                meel_mig_add_fulltext($conn, 'books', 'ft_books_search', 'title, author');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'video', 'idx_video_upload_date', 'upload_date');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'music', 'idx_music_upload_date', 'upload_date');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'books', 'idx_books_upload_date', 'upload_date');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'drive_files', 'idx_drive_upload_date', 'upload_date');
            },
            function ($conn) {
                $conn->query("DELETE FROM upload_queue WHERE user_id NOT IN (SELECT id FROM users)");
                meel_mig_add_fk(
                    $conn,
                    'upload_queue',
                    'fk_upload_queue_user',
                    'FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'
                );
            },
            function ($conn) {
                $conn->query("DELETE FROM transcode_queue WHERE user_id NOT IN (SELECT id FROM users)");
                meel_mig_add_fk(
                    $conn,
                    'transcode_queue',
                    'fk_transcode_queue_user',
                    'FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'
                );
            },
            function ($conn) {
                $conn->query("DELETE FROM drive_files WHERE user_id NOT IN (SELECT id FROM users)");
                meel_mig_add_fk(
                    $conn,
                    'drive_files',
                    'fk_drive_files_user',
                    'FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'
                );
            },
            function ($conn) {
                $result = $conn->query("ALTER TABLE video MODIFY COLUMN title TEXT NOT NULL");
                if (!$result) {
                    $err = $conn->error;
                    if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                        echo "[MEeL] ⚠ Warning (video.title): {$err}\n";
                    }
                }
            },
            function ($conn) {
                $result = $conn->query("ALTER TABLE music MODIFY COLUMN title TEXT NOT NULL");
                if (!$result) {
                    $err = $conn->error;
                    if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                        echo "[MEeL] ⚠ Warning (music.title): {$err}\n";
                    }
                }
            },
            function ($conn) {
                $result = $conn->query("ALTER TABLE books MODIFY COLUMN title TEXT NOT NULL");
                if (!$result) {
                    $err = $conn->error;
                    if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                        echo "[MEeL] ⚠ Warning (books.title): {$err}\n";
                    }
                }
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS activity_log (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT DEFAULT NULL,
                    action VARCHAR(50) NOT NULL,
                    media_type VARCHAR(20) DEFAULT NULL,
                    media_id INT DEFAULT NULL,
                    ip_address VARCHAR(45) DEFAULT 'Unknown',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
            function ($conn) {
                $conn->query("DELETE g1 FROM users g1
                    INNER JOIN users g2
                    WHERE g1.id < g2.id
                    AND g1.role = 'guest'
                    AND g2.role = 'guest'
                    AND g1.username = g2.username");
            },
            function ($conn) {
                meel_mig_add_unique($conn, 'users', 'idx_username_unique', 'username');
            },
            function ($conn) {
                $result = $conn->query("ALTER TABLE users MODIFY COLUMN role varchar(20) DEFAULT 'user'");
                if (!$result) {
                    $err = $conn->error;
                    if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                        echo "[MEeL] ⚠ Warning (users.role): {$err}\n";
                    }
                }
            },
            function ($conn) {
                $check = $conn->query("SHOW INDEX FROM users WHERE Key_name = 'username'");
                if ($check && $check->num_rows > 0) {
                    $conn->query("ALTER TABLE users DROP INDEX username");
                }
            },
            function ($conn) {
                $conn->query("ALTER TABLE users ALTER COLUMN is_active SET DEFAULT 0");
            },
            function ($conn) {
                $conn->query("ALTER TABLE users ALTER COLUMN ip_address SET DEFAULT 'Unknown'");
            },
            function ($conn) {
                $conn->query("ALTER TABLE users ALTER COLUMN last_page SET DEFAULT 'Index'");
            },
            function ($conn) {
                $conn->query("ALTER TABLE activity_log ALTER COLUMN ip_address SET DEFAULT 'Unknown'");
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'mfa_secret')) {
                    $conn->query("ALTER TABLE users ADD COLUMN mfa_secret VARCHAR(64) DEFAULT NULL AFTER last_session_id");
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'mfa_backup_codes')) {
                    $conn->query("ALTER TABLE users ADD COLUMN mfa_backup_codes TEXT DEFAULT NULL AFTER mfa_secret");
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'mfa_enabled')) {
                    $conn->query("ALTER TABLE users ADD COLUMN mfa_enabled TINYINT(1) DEFAULT 0 AFTER mfa_backup_codes");
                }
            },
            function ($conn) {
                meel_mig_add_index($conn, 'comments', 'idx_comments_video_created', 'video_id, created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'comments', 'idx_comments_music_created', 'music_id, created_at');
            },
            function ($conn) {
                $conn->query("DELETE i1 FROM interactions i1
                    INNER JOIN interactions i2
                    WHERE i1.id < i2.id
                    AND i1.user_id = i2.user_id
                    AND i1.video_id = i2.video_id
                    AND i1.video_id IS NOT NULL
                    AND i2.video_id IS NOT NULL");
            },
            function ($conn) {
                $conn->query("DELETE i1 FROM interactions i1
                    INNER JOIN interactions i2
                    WHERE i1.id < i2.id
                    AND i1.user_id = i2.user_id
                    AND i1.music_id = i2.music_id
                    AND i1.music_id IS NOT NULL
                    AND i2.music_id IS NOT NULL");
            },
            function ($conn) {
                if (meel_mig_has_index($conn, 'interactions', 'unique_interaction')) {
                    $conn->query("ALTER TABLE interactions DROP INDEX unique_interaction");
                }
            },
            function ($conn) {
                meel_mig_add_unique($conn, 'interactions', 'unique_interaction_video', 'user_id, video_id');
            },
            function ($conn) {
                meel_mig_add_unique($conn, 'interactions', 'unique_interaction_music', 'user_id, music_id');
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'meelcoin')) {
                    $result = $conn->query("ALTER TABLE users ADD COLUMN meelcoin INT(11) NOT NULL DEFAULT 0 AFTER mfa_enabled");
                    if (!$result) {
                        $err = $conn->error;
                        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                            echo "[MEeL] ⚠ Warning (users.meelcoin): {$err}\n";
                        }
                    }
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'meelcoin_last_refill')) {
                    $result = $conn->query("ALTER TABLE users ADD COLUMN meelcoin_last_refill TIMESTAMP NULL DEFAULT NULL AFTER meelcoin");
                    if (!$result) {
                        $err = $conn->error;
                        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                            echo "[MEeL] ⚠ Warning (users.meelcoin_last_refill): {$err}\n";
                        }
                    }
                }
            },
            function ($conn) {
                meel_mig_add_index($conn, 'users', 'idx_meelcoin', 'meelcoin');
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS site_settings (
                    setting_key VARCHAR(50) NOT NULL,
                    setting_value TEXT NOT NULL,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (setting_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
            function ($conn) {
                $defaults = [
                    'meelcoin_enabled' => '1',
                    'meelcoin_upload_cost' => '5',
                    'meelcoin_advanced_cost' => '10',
                    'meelcoin_user_max' => '25',
                    'meelcoin_user_refill' => '15',
                    'meelcoin_member_max' => '50',
                    'meelcoin_member_refill' => '25',
                    'meelcoin_refill_hours' => '5',
                ];
                $stmt = $conn->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
                foreach ($defaults as $key => $value) {
                    $stmt->bind_param("ss", $key, $value);
                    $stmt->execute();
                }
                $stmt->close();
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS meelcoin_log (
                    id INT(11) NOT NULL AUTO_INCREMENT,
                    user_id INT(11) NOT NULL,
                    amount INT(11) NOT NULL COMMENT 'Positive=credit, Negative=debit',
                    balance_after INT(11) NOT NULL,
                    reason VARCHAR(50) NOT NULL COMMENT 'refill, upload, upload_advanced, admin_adjust, init',
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    KEY idx_mcl_user (user_id),
                    KEY idx_mcl_created (created_at),
                    CONSTRAINT meelcoin_log_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
            function ($conn) {
                meel_mig_add_index($conn, 'view_logs', 'idx_vl_video_id', 'video_id');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'view_logs', 'idx_vl_music_id', 'music_id');
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS user_notifications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    type VARCHAR(30) NOT NULL COMMENT 'like, reply, meelcoin, admin_chat, system',
                    title VARCHAR(100) NOT NULL,
                    message TEXT NOT NULL,
                    is_read TINYINT(1) DEFAULT 0,
                    related_id INT DEFAULT NULL,
                    related_slug VARCHAR(255) DEFAULT NULL,
                    actor_user_id INT DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                    KEY idx_un_user (user_id),
                    KEY idx_un_read (user_id, is_read),
                    KEY idx_un_created (created_at),
                    KEY idx_un_user_type_created (user_id, type, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
        ],
    ],
    2 => [
        'description' => 'Normalisasi state MEeLCoin (biaya upload minimum 1)',
        'sql' => [
            function ($conn) {
                $stmt = $conn->prepare(
                    "UPDATE site_settings
                        SET setting_value = '1'
                      WHERE setting_key = ?
                        AND (setting_value = '' OR CAST(setting_value AS SIGNED) < 1)"
                );
                if (!$stmt) {
                    return;
                }
                foreach (['meelcoin_upload_cost', 'meelcoin_advanced_cost'] as $key) {
                    $stmt->bind_param('s', $key);
                    $stmt->execute();
                }
                $stmt->close();
            },
        ],
    ],
    3 => [
        'description' => 'Indeks hot query (activity_log, queue, interactions, users) + FK comments.video_id + drop indeks redundan (T9)',
        'sql' => [
            function ($conn) {
                meel_mig_add_index($conn, 'activity_log', 'idx_al_created', 'created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'activity_log', 'idx_al_user_created', 'user_id, created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'activity_log', 'idx_al_action_created', 'action, created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'upload_queue', 'idx_uq_status_created', 'status, created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'upload_queue', 'idx_uq_user_media', 'user_id, media_type, id');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'transcode_queue', 'idx_tq_status', 'status');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'transcode_queue', 'idx_tq_created', 'created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'interactions', 'idx_int_video_type', 'video_id, type');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'interactions', 'idx_int_music_type', 'music_id, type');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'users', 'idx_users_role_active', 'role, is_active, last_activity');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'users', 'idx_users_last_activity', 'last_activity');
            },
            function ($conn) {
                $conn->query("DELETE FROM comments
                    WHERE video_id IS NOT NULL
                      AND video_id NOT IN (SELECT id FROM video)");
                meel_mig_add_fk(
                    $conn,
                    'comments',
                    'fk_comments_video',
                    'FOREIGN KEY (video_id) REFERENCES video(id) ON DELETE CASCADE'
                );
            },
            function ($conn) {
                meel_mig_drop_index($conn, 'view_logs', 'idx_vl_user_video');
            },
            function ($conn) {
                meel_mig_drop_index($conn, 'site_settings', 'idx_setting_key');
            },
        ],
    ],
    4 => [
        'description' => 'Indeks (user_id, type, created_at) untuk user_notifications — menopang coalescing notifikasi `like` dan pruning retensi',
        'sql' => [
            function ($conn) {
                meel_mig_add_index($conn, 'user_notifications', 'idx_un_user_type_created', 'user_id, type, created_at');
            },
        ],
    ],
    5 => [
        'description' => 'FK interactions (user_id, video_id, music_id) ON DELETE CASCADE + bersihkan baris yatim',
        'sql' => [

            function ($conn) {
                $conn->query("DELETE FROM interactions WHERE user_id NOT IN (SELECT id FROM users)");
            },
            function ($conn) {
                $conn->query("DELETE FROM interactions WHERE video_id IS NOT NULL AND video_id NOT IN (SELECT id FROM video)");
            },
            function ($conn) {
                $conn->query("DELETE FROM interactions WHERE music_id IS NOT NULL AND music_id NOT IN (SELECT id FROM music)");
            },

            function ($conn) {
                meel_mig_add_fk(
                    $conn,
                    'interactions',
                    'fk_interactions_user',
                    'FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE'
                );
            },
            function ($conn) {
                meel_mig_add_fk(
                    $conn,
                    'interactions',
                    'fk_interactions_video',
                    'FOREIGN KEY (video_id) REFERENCES video(id) ON DELETE CASCADE'
                );
            },
            function ($conn) {
                meel_mig_add_fk(
                    $conn,
                    'interactions',
                    'fk_interactions_music',
                    'FOREIGN KEY (music_id) REFERENCES music(id) ON DELETE CASCADE'
                );
            },
        ],
    ],
    6 => [
        'description' => 'Rekam biaya MEeLCoin di antrean + refund pengembalian (T17a) — kolom coin_cost & coin_refunded di upload_queue/transcode_queue, indeks sweeper',
        'sql' => [
            function ($conn) {
                if (!meel_mig_has_column($conn, 'upload_queue', 'coin_cost')) {
                    $conn->query("ALTER TABLE upload_queue
                        ADD COLUMN coin_cost INT(11) NOT NULL DEFAULT 0
                        COMMENT 'MEeLCoin yang dipotong saat INSERT, 0 = tidak dipotong'");
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'upload_queue', 'coin_refunded')) {
                    $conn->query("ALTER TABLE upload_queue
                        ADD COLUMN coin_refunded TINYINT(1) NOT NULL DEFAULT 0
                        COMMENT '1 = biaya sudah dikembalikan oleh sweeper'");
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'transcode_queue', 'coin_cost')) {
                    $conn->query("ALTER TABLE transcode_queue
                        ADD COLUMN coin_cost INT(11) NOT NULL DEFAULT 0
                        COMMENT 'MEeLCoin yang dipotong saat INSERT, 0 = tidak dipotong'");
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'transcode_queue', 'coin_refunded')) {
                    $conn->query("ALTER TABLE transcode_queue
                        ADD COLUMN coin_refunded TINYINT(1) NOT NULL DEFAULT 0
                        COMMENT '1 = biaya sudah dikembalikan oleh sweeper'");
                }
            },

            function ($conn) {
                meel_mig_add_index($conn, 'upload_queue', 'idx_uq_status_created', 'status, created_at');
            },
            function ($conn) {
                meel_mig_add_index($conn, 'transcode_queue', 'idx_tq_status_created', 'status, created_at');
            },
        ],
    ],
    7 => [
        'description' => 'Anti-replay TOTP (mfa_last_step) + perbaikan unique view_logs (P0)',
        'sql' => [
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'mfa_last_step')) {
                    $conn->query("ALTER TABLE users
                        ADD COLUMN mfa_last_step BIGINT NULL DEFAULT NULL
                        COMMENT 'Time-step TOTP terakhir yang dipakai; kode dengan step <= ini ditolak'");
                }
            },
            function ($conn) {
                $conn->query("DELETE FROM view_logs WHERE video_id IS NOT NULL AND video_id <> 0 AND id NOT IN (
                    SELECT keep_id FROM (
                        SELECT MIN(id) AS keep_id FROM view_logs
                         WHERE video_id IS NOT NULL AND video_id <> 0
                         GROUP BY user_id, video_id
                    ) AS keep_rows
                )");
            },
            function ($conn) {
                $conn->query("DELETE FROM view_logs WHERE music_id IS NOT NULL AND music_id <> 0 AND id NOT IN (
                    SELECT keep_id FROM (
                        SELECT MIN(id) AS keep_id FROM view_logs
                         WHERE music_id IS NOT NULL AND music_id <> 0
                         GROUP BY user_id, music_id
                    ) AS keep_rows
                )");
            },
            function ($conn) {
                $conn->query("ALTER TABLE view_logs
                    MODIFY COLUMN video_id INT(11) DEFAULT NULL,
                    MODIFY COLUMN music_id INT(11) DEFAULT NULL");
            },
            function ($conn) {
                $conn->query("UPDATE view_logs SET music_id = NULL WHERE video_id IS NOT NULL AND video_id <> 0");
                $conn->query("UPDATE view_logs SET video_id = NULL WHERE music_id IS NOT NULL AND music_id <> 0");
            },
            function ($conn) {
                if (meel_mig_has_index($conn, 'view_logs', 'unique_view')) {
                    $conn->query("ALTER TABLE view_logs DROP INDEX unique_view");
                }
            },
            function ($conn) {
                meel_mig_add_unique_index($conn, 'view_logs', 'uq_view_video', 'user_id, video_id');
            },
            function ($conn) {
                meel_mig_add_unique_index($conn, 'view_logs', 'uq_view_music', 'user_id, music_id');
            },
        ],
    ],
    8 => [
        'description' => 'MEeLCoin hold/capture + heartbeat upload attempts (anti debit palsu)',
        'sql' => [
            function ($conn) {
                if (!meel_mig_has_column($conn, 'users', 'meelcoin_held')) {
                    $conn->query("ALTER TABLE users
                        ADD COLUMN meelcoin_held INT(11) NOT NULL DEFAULT 0
                        COMMENT 'MEeLCoin yang direservasi untuk upload yang belum terverifikasi'");
                }
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS coin_holds (
                    id BIGINT(20) NOT NULL AUTO_INCREMENT,
                    user_id INT(11) NOT NULL,
                    amount INT(11) NOT NULL,
                    status ENUM('held','captured','released','expired') NOT NULL DEFAULT 'held',
                    reason VARCHAR(50) NOT NULL DEFAULT 'upload',
                    media_type VARCHAR(20) NOT NULL DEFAULT '',
                    upload_attempt_id BIGINT(20) DEFAULT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    last_heartbeat TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    expires_at TIMESTAMP NOT NULL,
                    captured_at TIMESTAMP NULL DEFAULT NULL,
                    released_at TIMESTAMP NULL DEFAULT NULL,
                    release_reason VARCHAR(50) DEFAULT NULL,
                    PRIMARY KEY (id),
                    KEY idx_coin_holds_user_status (user_id, status),
                    KEY idx_coin_holds_status_heartbeat (status, last_heartbeat),
                    KEY idx_coin_holds_expires (status, expires_at),
                    CONSTRAINT coin_holds_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS upload_attempts (
                    id BIGINT(20) NOT NULL AUTO_INCREMENT,
                    token VARCHAR(64) NOT NULL,
                    user_id INT(11) NOT NULL,
                    media_type VARCHAR(20) NOT NULL DEFAULT '',
                    hold_id BIGINT(20) DEFAULT NULL,
                    status ENUM('active','completed','failed','expired') NOT NULL DEFAULT 'active',
                    stage VARCHAR(50) NOT NULL DEFAULT 'created',
                    cleanup_json TEXT DEFAULT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    last_heartbeat TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    client_heartbeat_at TIMESTAMP NULL DEFAULT NULL COMMENT 'Heartbeat terakhir dari browser; dipakai sebelum capture',
                    expires_at TIMESTAMP NOT NULL,
                    finished_at TIMESTAMP NULL DEFAULT NULL,
                    PRIMARY KEY (id),
                    UNIQUE KEY idx_upload_attempt_token (token),
                    KEY idx_upload_attempt_user_status (user_id, status),
                    KEY idx_upload_attempt_status_heartbeat (status, last_heartbeat),
                    KEY idx_upload_attempt_expires (status, expires_at),
                    KEY idx_upload_attempt_hold (hold_id),
                    CONSTRAINT upload_attempts_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
                    CONSTRAINT upload_attempts_ibfk_2 FOREIGN KEY (hold_id) REFERENCES coin_holds (id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'upload_queue', 'hold_id')) {
                    $conn->query("ALTER TABLE upload_queue
                        ADD COLUMN hold_id BIGINT(20) DEFAULT NULL
                        COMMENT 'Reservasi MEeLCoin untuk upload ini'");
                }
            },
            function ($conn) {
                meel_mig_add_index($conn, 'upload_queue', 'idx_uq_hold', '`hold_id`');
            },
            function ($conn) {
                meel_mig_add_fk(
                    $conn,
                    'upload_queue',
                    'upload_queue_ibfk_2',
                    'FOREIGN KEY (`hold_id`) REFERENCES `coin_holds` (`id`) ON DELETE SET NULL'
                );
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'meelcoin_log', 'hold_id')) {
                    $conn->query("ALTER TABLE meelcoin_log
                        ADD COLUMN hold_id BIGINT(20) DEFAULT NULL
                        COMMENT 'Reservasi coin yang di-capture untuk transaksi ini'");
                }
            },
            function ($conn) {
                meel_mig_add_index($conn, 'meelcoin_log', 'idx_mcl_hold', '`hold_id`');
            },
            function ($conn) {
                meel_mig_add_fk(
                    $conn,
                    'meelcoin_log',
                    'meelcoin_log_ibfk_2',
                    'FOREIGN KEY (`hold_id`) REFERENCES `coin_holds` (`id`) ON DELETE SET NULL'
                );
            },
        ],
    ],
    9 => [
        'description' => 'Music: artist NULL/kosong jadi By Uploader',
        'sql' => [
            function ($conn) {
                $conn->query("UPDATE music SET artist = 'By Uploader'
                    WHERE artist IS NULL OR TRIM(artist) = ''");
            },
        ],
    ],
    10 => [
        'description' => 'Indeks opsional untuk pencarian semantik video',
        'sql' => [
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS video_embeddings (
                    video_id INT(11) NOT NULL,
                    index_version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                    content_hash BINARY(32) NOT NULL,
                    embedding BLOB NOT NULL,
                    PRIMARY KEY (video_id),
                    KEY idx_video_embeddings_version (index_version),
                    CONSTRAINT video_embeddings_ibfk_1 FOREIGN KEY (video_id) REFERENCES video (id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
        ],
    ],
    11 => [
        'description' => 'Satu tabel embedding untuk video dan musik; tabel lama dibuang dan diindeks ulang',
        'sql' => [
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS media_embeddings (
                    id INT(11) NOT NULL AUTO_INCREMENT,
                    index_version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                    content_hash BINARY(32) NOT NULL,
                    embedding BLOB NOT NULL,
                    video_id INT(11) DEFAULT NULL,
                    music_id INT(11) DEFAULT NULL,
                    PRIMARY KEY (id),
                    UNIQUE KEY uq_media_embeddings_video (video_id),
                    UNIQUE KEY uq_media_embeddings_music (music_id),
                    KEY idx_media_embeddings_version (index_version),
                    CONSTRAINT media_embeddings_video_fk FOREIGN KEY (video_id) REFERENCES video (id) ON DELETE CASCADE,
                    CONSTRAINT media_embeddings_music_fk FOREIGN KEY (music_id) REFERENCES music (id) ON DELETE CASCADE,
                    CONSTRAINT chk_media_embeddings_target CHECK ((video_id IS NOT NULL) <> (music_id IS NOT NULL))
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
            function ($conn) {
                $conn->query("DROP TABLE IF EXISTS video_embeddings");
            },
        ],
    ],
    12 => [
        'description' => 'Indeks visual untuk thumbnail video',
        'sql' => [
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS video_thumbnail_embeddings (
                    video_id INT(11) NOT NULL,
                    index_version CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
                    thumbnail_name VARBINARY(1024) NOT NULL,
                    content_hash BINARY(32) NOT NULL,
                    embedding BLOB NOT NULL,
                    PRIMARY KEY (video_id),
                    KEY idx_video_thumbnail_embeddings_version (index_version),
                    CONSTRAINT video_thumbnail_embeddings_fk FOREIGN KEY (video_id) REFERENCES video (id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
        ],
    ],

    13 => [
        'description' => 'Status encode video & antrean perbaikan manual',
        'sql' => [
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'encode_status')) {
                    $result = $conn->query("ALTER TABLE video
                        ADD COLUMN encode_status ENUM('ok','needs_repair','repairing','failed') NOT NULL DEFAULT 'ok'");
                    if (!$result) {
                        $err = $conn->error;
                        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                            echo "[MEeL] ⚠ Warning (video.encode_status): {$err}\n";
                        }
                    }
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'repair_note')) {
                    $result = $conn->query("ALTER TABLE video ADD COLUMN repair_note TEXT NULL AFTER encode_status");
                    if (!$result) {
                        $err = $conn->error;
                        if (!str_contains($err, 'Duplicate') && !str_contains($err, 'already exists')) {
                            echo "[MEeL] ⚠ Warning (video.repair_note): {$err}\n";
                        }
                    }
                }
            },
            function ($conn) {
                meel_mig_add_index($conn, 'video', 'idx_video_encode_status', 'encode_status');
            },
            function ($conn) {
                $conn->query("CREATE TABLE IF NOT EXISTS video_encode_jobs (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    video_id INT NOT NULL,
                    engine_requested VARCHAR(32) NOT NULL DEFAULT 'gpu',
                    engine_used VARCHAR(32) NULL,
                    status ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
                    progress INT NOT NULL DEFAULT 0,
                    log_path VARCHAR(512) NULL,
                    created_by INT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_repair_jobs_video (video_id),
                    INDEX idx_repair_jobs_status (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            },
        ],
    ],

    14 => [
        'description' => 'Permintaan perbaikan video dari uploader + riwayat verifikasi admin',
        'sql' => [
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'repair_request_status')) {
                    $result = $conn->query("ALTER TABLE video
                        ADD COLUMN repair_request_status ENUM('idle','pending','processing','completed','cancelled') NOT NULL DEFAULT 'idle'
                        AFTER repair_note");
                    if (!$result) { throw new RuntimeException($conn->error); }
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'repair_requested_by')) {
                    $result = $conn->query("ALTER TABLE video ADD COLUMN repair_requested_by INT NULL AFTER repair_request_status");
                    if (!$result) { throw new RuntimeException($conn->error); }
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'repair_requested_at')) {
                    $result = $conn->query("ALTER TABLE video ADD COLUMN repair_requested_at TIMESTAMP NULL AFTER repair_requested_by");
                    if (!$result) { throw new RuntimeException($conn->error); }
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'repair_admin_comment')) {
                    $result = $conn->query("ALTER TABLE video ADD COLUMN repair_admin_comment TEXT NULL AFTER repair_requested_at");
                    if (!$result) { throw new RuntimeException($conn->error); }
                }
            },
            function ($conn) {
                if (!meel_mig_has_column($conn, 'video', 'repair_completed_at')) {
                    $result = $conn->query("ALTER TABLE video ADD COLUMN repair_completed_at TIMESTAMP NULL AFTER repair_admin_comment");
                    if (!$result) { throw new RuntimeException($conn->error); }
                }
            },
            function ($conn) {
                meel_mig_add_index($conn, 'video', 'idx_video_repair_request_status', 'repair_request_status');
            },
        ],
    ],
];
if ($conn->query("CREATE TABLE IF NOT EXISTS db_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version INT NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci") === false) {
    fwrite(STDERR, "[MEeL] GAGAL menyiapkan tabel db_version: {$conn->error}\n");
    exit(1);
}

$result = $conn->query("SELECT MAX(version) AS current_version FROM db_version");
if ($result === false) {
    fwrite(STDERR, "[MEeL] GAGAL membaca versi migrasi: {$conn->error}\n");
    exit(1);
}
$row = $result->fetch_assoc();
$current_version = (int)($row['current_version'] ?? 0);
$new_migrations = 0;
$latest_applied = $current_version;

foreach ($migrations as $version => $migration) {
    if ($version > $current_version) {
        echo "[MEeL] Menjalankan migrasi v{$version}: {$migration['description']}...\n";
        $failures = [];
        foreach ($migration['sql'] as $step_index => $migration_step) {
            if (!is_callable($migration_step)) {
                continue;
            }
            try {
                $migration_step($conn);
                $err = $conn->error;
                if ($err && !str_contains($err, 'Duplicate key name') && !str_contains($err, 'already exists')) {
                    $failures[] = "langkah {$step_index}: {$err}";
                }
            } catch (\Throwable $e) {
                $failures[] = "langkah {$step_index}: " . $e->getMessage();
            }
        }

        if (!empty($failures)) {
            foreach ($failures as $failure) {
                fwrite(STDERR, "[MEeL] GAGAL v{$version} {$failure}\n");
            }
            fwrite(
                STDERR,
                "[MEeL] Versi v{$version} TIDAK dicatat. Perbaiki masalah di atas lalu jalankan ulang;\n"
                . "       langkah yang gagal akan dicoba lagi karena versi masih tertinggal.\n"
            );
            exit(1);
        }

        $stmt = $conn->prepare("INSERT INTO db_version (version) VALUES (?)");
        if ($stmt === false) {
            fwrite(STDERR, "[MEeL] GAGAL v{$version} prepare db_version: {$conn->error}\n");
            exit(1);
        }
        if (!$stmt->bind_param("i", $version) || !$stmt->execute()) {
            fwrite(STDERR, "[MEeL] GAGAL v{$version} menulis db_version: {$stmt->error}\n");
            $stmt->close();
            exit(1);
        }
        $stmt->close();
        $latest_applied = $version;
        $new_migrations++;
        echo "[MEeL] ✓ Migrasi v{$version} selesai.\n";
    }
}

if ($new_migrations === 0) {
    echo "[MEeL] Database sudah up-to-date (versi {$current_version}). Tidak ada migrasi baru.\n";
} else {
    echo "[MEeL] ✓ {$new_migrations} migrasi berhasil dijalankan. Versi sekarang: {$latest_applied}\n";
}

$conn->close();
/* reference build: MEeL-C6H9N3O3 [4c4bfb10e259d5f4] */
