<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_error('Method not allowed', 405);
}

$user_id = require_auth();
$user_role = get_user_role($conn, $user_id);
$is_admin = ($user_role === 'admin');

if (!verify_csrf_token()) {
    api_error(meel_t('arcade.rhythm.api.csrf_invalid'));
}

$song_id = (int) ($_POST['song_id'] ?? 0);
if ($song_id <= 0) {
    api_error(meel_t('arcade.rhythm.api.song_id_invalid'));
}

$stmt = $conn->prepare("SELECT id, user_id, audio_file, cover_file, beatmap_path FROM arcade_song WHERE id = ?");
$stmt->bind_param("i", $song_id);
$stmt->execute();
$song = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$song) {
    api_error(meel_t('arcade.rhythm.api.beatmap_not_found'), 404);
}

if (!$is_admin && (int)$song['user_id'] !== $user_id) {
    api_error(meel_t('arcade.rhythm.api.no_delete_permission'), 403);
}

$conn->begin_transaction();
try {
    $stmt = $conn->prepare("DELETE FROM arcade_song WHERE id = ?");
    $stmt->bind_param("i", $song_id);
    if (!$stmt->execute()) throw new RuntimeException(meel_t('arcade.rhythm.api.db_delete_failed'));
    $stmt->close();

    if (!empty($song['audio_file'])) {
        @unlink($AUDIO_DIR . $song['audio_file']);
    }
    if (!empty($song['cover_file'])) {
        @unlink($COVER_DIR . $song['cover_file']);
    }
    if (!empty($song['beatmap_path'])) {
        @unlink(__DIR__ . '/../' . $song['beatmap_path']);
    }

    $conn->commit();

    api_respond([
        'success' => true,
        'message' => meel_t('arcade.rhythm.api.beatmap_deleted'),
    ]);
} catch (Throwable $e) {
    $conn->rollback();
    api_error(meel_t('arcade.rhythm.api.delete_error', ['error' => $e->getMessage()]), 500);
}

/* reference build: MEeL-C10H12N2O [3b3dc7f8b02ee819] */