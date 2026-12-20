<?php
require __DIR__ . '/../../../auth/config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    die(json_encode([
        "success" => false,
        "login_required" => true,
        "message" => "Anda harus login untuk mengecek status room."
    ]));
}

$roomRaw = $_GET['room'] ?? '';
$room = is_string($roomRaw) || is_int($roomRaw) ? strtoupper(trim((string)$roomRaw)) : '';
if ($room === '') {
    die(json_encode(["success" => false, "message" => "Room code diperlukan"]));
}
if (!preg_match('/^[A-Z0-9]{4,10}$/', $room)) {
    die(json_encode(["success" => false, "message" => "Room tidak ditemukan"]));
}
$user_id = (int)$_SESSION['user_id'];
$stmt = $conn->prepare("SELECT white_user_id, black_user_id, black_joined FROM rooms WHERE room_code = ?");
$stmt->bind_param("s", $room);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
if (!$result) {
    die(json_encode(["success" => false, "message" => "Room tidak ditemukan"]));
}
$is_white = (int)$result['white_user_id'] === $user_id;
$is_black = (int)$result['black_user_id'] === $user_id;
if (!$is_white && !$is_black) {
    http_response_code(403);
    die(json_encode(["success" => false, "message" => "Anda bukan pemain di room ini."]));
}
echo json_encode([
    "success" => true,
    "room" => $room,
    "color" => $is_white ? "white" : "black",
    "joined" => (int)$result['black_joined'] === 1
]);

/* reference build: MEeL-C5H5N5O [1349a771927cf298] */