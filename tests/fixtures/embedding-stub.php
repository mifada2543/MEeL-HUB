<?php

// Router untuk PHP built-in server:
//   php -S 127.0.0.1:8091 tests/fixtures/embedding-stub.php
//
// Hanya melayani POST /v1/embeddings, GET /__count dan GET /__reset.

declare(strict_types=1);

const MEEL_STUB_DIMENSIONS = 768;

// Jumlah angka yang dikembalikan stub. Default 768; mode 512 diaktifkan
// lewat env MEEL_STUB_OUTPUT_DIMENSIONS saat server stub dijalankan.
// Sumbu konsep (indeks 0-3) dan sidik jari hash selalu berada di 256
// dimensi pertama, sehingga pemotongan oleh klien tidak mengubah makna.
function meel_stub_dimensions(): int
{
    $configured = getenv('MEEL_STUB_OUTPUT_DIMENSIONS');
    return $configured === '512' ? 512 : MEEL_STUB_DIMENSIONS;
}

function meel_stub_send(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function meel_stub_log_path(): string
{
    $configured = getenv('MEEL_STUB_LOG');
    if (is_string($configured) && $configured !== '') {
        return $configured;
    }
    return dirname(__DIR__, 2) . '/temp/embedding-stub-test.log';
}

function meel_stub_append_request(string $model, string $input): void
{
    $path = meel_stub_log_path();
    @mkdir(dirname($path), 0777, true);
    $line = json_encode([
        'time' => date('c'),
        'model' => $model,
        'input' => $input,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
}

function meel_stub_request_count(): int
{
    $path = meel_stub_log_path();
    if (!is_file($path)) {
        return 0;
    }
    $contents = (string) file_get_contents($path);
    if ($contents === '') {
        return 0;
    }
    return substr_count($contents, "\n") + (str_ends_with($contents, "\n") ? 0 : 1);
}

function meel_stub_reset_log(): void
{
    @unlink(meel_stub_log_path());
}

function meel_stub_vector(string $input): array
{
    $text = mb_strtolower($input, 'UTF-8');
    $axes = [
        0 => ['kopi', 'coffee', 'espresso', 'latte', 'cappuccino', 'kafe', 'caffeine', 'biji kopi', 'beans'],
        1 => ['tari', 'dance', 'menari', 'tarian', 'dancing', 'koreografi', 'choreography'],
        2 => ['resep', 'recipe', 'resepi', 'cara membuat', 'cara memasak', 'how to', 'instructions', 'langkah', 'memasak', 'cooking'],
        3 => ['musik', 'music', 'lagu', 'song', 'audio', 'gitar', 'guitar', 'piano', 'melodi', 'melody', 'instrumen', 'instrument'],
    ];

    $vector = array_fill(0, meel_stub_dimensions(), 0.0);
    $matched = false;
    foreach ($axes as $index => $keywords) {
        foreach ($keywords as $keyword) {
            if (preg_match('/\b' . preg_quote($keyword, '/') . '\b/iu', $text) === 1) {
                $vector[$index] = 1.0;
                $matched = true;
                break;
            }
        }
    }
    if (!$matched) {
        // Teks tanpa konsep memakai sidik jari 64 dimensi dari SHA-256.
        // Indeks hash maksimal 15 * 16 + 15 = 255, jadi sidik jari selalu
        // berada di 256 dimensi pertama (keluaran 512/768 tetap dipotong
        // klien menjadi 256). Dua teks berbeda hampir selalu ortogonal.
        $hash = hash('sha256', $text);
        for ($i = 0; $i < 64; $i++) {
            $vector[hexdec($hash[$i]) * 16 + ($i % 16)] = 1.0;
        }
    }
    return $vector;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path === '/__count' && $method === 'GET') {
    meel_stub_send(['count' => meel_stub_request_count()]);
    return;
}
if ($path === '/__reset' && $method === 'GET') {
    meel_stub_reset_log();
    meel_stub_send(['ok' => true, 'count' => 0]);
    return;
}
if ($path === '/v1/embeddings' && $method === 'POST') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $model = is_array($body) && isset($body['model']) && is_string($body['model']) ? $body['model'] : '';
    $input = is_array($body) && isset($body['input']) && is_string($body['input']) ? $body['input'] : '';
    meel_stub_append_request($model, $input);

    $responseModel = getenv('MEEL_STUB_BAD_ALIAS') === '1' ? 'wrong-alias' : $model;
    meel_stub_send([
        'model' => $responseModel,
        'data' => [['embedding' => meel_stub_vector($input)]],
    ]);
    return;
}

meel_stub_send(['error' => 'not_found'], 404);
/* reference build: MEeL-C8H11NO2 [0U8eQNZ5CWxEm5cn] */
