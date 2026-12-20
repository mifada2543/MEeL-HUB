<?php
require __DIR__ . '/../../../auth/config.php';
require_once __DIR__ . '/chess_helpers.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die(json_encode([
        "success" => false,
        "login_required" => true,
        "message" => "Anda harus login untuk mengirim langkah."
    ]));
}

$data = json_decode(
    file_get_contents("php://input"),
    true
);
if (!$data || !is_array($data)) {
    die(json_encode([
        "success" => false,
        "message" => "Data JSON tidak diterima"
    ]));
}

if (empty($data['csrf_token']) || !verify_csrf_token($data['csrf_token'])) {
    http_response_code(403);
    die(json_encode([
        "success" => false,
        "message" => "CSRF token tidak valid."
    ]));
}

$user_id = (int)$_SESSION['user_id'];
$roomRaw = $data['room'] ?? '';
$room_code = is_string($roomRaw) || is_int($roomRaw) ? strtoupper(trim((string)$roomRaw)) : '';
if (!preg_match('/^[A-Z0-9]{4,10}$/', $room_code)) {
    http_response_code(400);
    die(json_encode(["success" => false, "message" => "Room tidak ditemukan."]));
}

$roomStmt = $conn->prepare("SELECT white_user_id, black_user_id, black_joined FROM rooms WHERE room_code = ?");
$roomStmt->bind_param("s", $room_code);
$roomStmt->execute();
$roomRow = $roomStmt->get_result()->fetch_assoc();

if (!$roomRow) {
    http_response_code(404);
    die(json_encode(["success" => false, "message" => "Room tidak ditemukan."]));
}

if ((int)$roomRow['white_user_id'] === $user_id) {
    $server_color = 'w';
} elseif ((int)$roomRow['black_user_id'] === $user_id) {
    $server_color = 'b';
} else {
    http_response_code(403);
    die(json_encode([
        "success" => false,
        "message" => "Anda bukan pemain di room ini."
    ]));
}

if ((int)$roomRow['black_joined'] !== 1) {
    http_response_code(409);
    die(json_encode(["success" => false, "message" => "Lawan belum bergabung ke room."]));
}

if (chess_has_terminal_event($conn, $room_code)) {
    http_response_code(409);
    die(json_encode(["success" => false, "message" => "Permainan sudah berakhir."]));
}

$range = ['options' => ['min_range' => 0, 'max_range' => 7]];
$fromR = filter_var($data['fromR'] ?? null, FILTER_VALIDATE_INT, $range);
$fromC = filter_var($data['fromC'] ?? null, FILTER_VALIDATE_INT, $range);
$toR = filter_var($data['toR'] ?? null, FILTER_VALIDATE_INT, $range);
$toC = filter_var($data['toC'] ?? null, FILTER_VALIDATE_INT, $range);
if ($fromR === false || $fromC === false || $toR === false || $toC === false) {
    http_response_code(400);
    die(json_encode(["success" => false, "message" => "Koordinat langkah tidak valid."]));
}

$pieceRaw = $data['piece'] ?? '';
$piece = is_string($pieceRaw) ? strtolower(trim($pieceRaw)) : '';
if (!in_array($piece, ['p', 'n', 'b', 'r', 'q', 'k'], true)) {
    http_response_code(400);
    die(json_encode(["success" => false, "message" => "Jenis bidak tidak valid."]));
}

$capturedRaw = $data['captured'] ?? null;
$captured = null;
if ($capturedRaw !== null && $capturedRaw !== '') {
    $captured = is_string($capturedRaw) ? strtolower(trim($capturedRaw)) : '';
    if (!in_array($captured, ['p', 'n', 'b', 'r', 'q', 'k'], true)) {
        http_response_code(400);
        die(json_encode(["success" => false, "message" => "Data tangkapan tidak valid."]));
    }
}

$promotedRaw = $data['promotedPieceType'] ?? null;
$promoted = null;
if ($promotedRaw !== null && $promotedRaw !== '') {
    $promoted = is_string($promotedRaw) ? strtolower(trim($promotedRaw)) : '';
    if (!in_array($promoted, ['q', 'r', 'b', 'n'], true)) {
        http_response_code(400);
        die(json_encode(["success" => false, "message" => "Promosi bidak tidak valid."]));
    }
}

$lastMoveColor = chess_last_move_color($conn, $room_code);
$expectedColor = $lastMoveColor === null ? 'w' : ($lastMoveColor === 'w' ? 'b' : 'w');
if ($server_color !== $expectedColor) {
    http_response_code(409);
    die(json_encode(["success" => false, "message" => "Bukan giliran anda."]));
}

$movePayload = [
    'fromR' => $fromR,
    'fromC' => $fromC,
    'toR' => $toR,
    'toC' => $toC,
    'piece' => $piece,
    'color' => $server_color,
    'captured' => $captured,
    'promotedPieceType' => $promoted,
];
$json = json_encode($movePayload);

$stmt = $conn->prepare(
    "INSERT INTO moves
(room_code, from_r, from_c, to_r, to_c, piece, color, captured, promoted_piece_type, move_data)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);
if (!$stmt) {
    http_response_code(500);
    die(json_encode([
        "success" => false,
        "message" => $conn->error
    ]));
}

$stmt->bind_param(
    "siiiisssss",
    $room_code,
    $fromR,
    $fromC,
    $toR,
    $toC,
    $piece,
    $server_color,
    $captured,
    $promoted,
    $json
);
if (!$stmt->execute()) {
    http_response_code(500);
    die(json_encode([
        "success" => false,
        "message" => $stmt->error
    ]));
}
echo json_encode([
    "success" => true,
    "id" => $conn->insert_id
]);

/* reference build: MEeL-C5H9NO2 [9107e546faffb355] */
