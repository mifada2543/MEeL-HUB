<?php

final class EmbeddingGemmaClient
{
    public const DIMENSIONS = 256;
    private const MODEL_DIMENSIONS = 768;
    private const MAX_DOCUMENT_BYTES = 2048;
    private const MAX_RESPONSE_BYTES = 65536;
    private const REQUEST_TIMEOUT_MS = 15000;
    private const CONNECT_TIMEOUT_MS = 300;

    private function __construct(
        private string $url,
        private string $model,
        private string $apiKey,
        private int $outputDimensions
    ) {
    }

    public static function configured(string $prefix = 'MEEL_EMBEDDING'): ?self
    {
        $url = defined($prefix . '_URL') ? trim(constant($prefix . '_URL')) : '';
        $model = defined($prefix . '_MODEL') ? trim(constant($prefix . '_MODEL')) : '';
        $apiKey = defined($prefix . '_API_KEY') ? constant($prefix . '_API_KEY') : '';
        $outputDimensions = defined($prefix . '_OUTPUT_DIMENSIONS')
            ? constant($prefix . '_OUTPUT_DIMENSIONS') : self::MODEL_DIMENSIONS;
        if ($model === '' || !function_exists('curl_init') || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array($outputDimensions, [512, self::MODEL_DIMENSIONS], true)) {
            return null;
        }
        $parts = parse_url($url);
        if (!in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        return new self($url, $model, $apiKey, $outputDimensions);
    }

    public function indexVersion(): string
    {
        $version = 'embeddinggemma-2:video-metadata-v1:' . self::DIMENSIONS . ':' . $this->model;
        if ($this->outputDimensions !== self::MODEL_DIMENSIONS) {
            $version .= ':output-' . $this->outputDimensions;
        }
        return hash('sha256', $version);
    }

    public function embedQuery(string $query): ?array
    {
        return $this->embed('task: search result | query: ' . $query, 900);
    }

    public function embedVideo(string $title, string $description): ?array
    {
        return $this->embed($this->buildDocument($title, $description), self::REQUEST_TIMEOUT_MS);
    }

    /**
     * Teks dokumen yang sama dengan embedVideo(), tanpa melakukan request.
     * Dipakai indexing batch agar inputnya identik dengan jalur single.
     */
    public function buildDocument(string $title, string $description): string
    {
        $title = mb_strcut(trim($title), 0, 512, 'UTF-8');
        $description = mb_strcut(trim($description), 0, self::MAX_DOCUMENT_BYTES, 'UTF-8');
        return 'title: ' . ($title === '' ? 'none' : $title) . ' | text: ' . $description;
    }

    /**
     * @param array<array-key, string> $documents id => teks dokumen
     * @return array<array-key, array<int, float>> id => vektor, urutan kunci dipertahankan
     */
    public function embedMany(array $documents): array
    {
        if ($documents === []) {
            return [];
        }
        $ids = array_keys($documents);
        $multi = curl_multi_init();
        if ($multi === false) {
            throw new RuntimeException('Gagal membuat curl_multi untuk embedding.');
        }
        $bodies = [];
        $active = [];
        $vectors = [];
        try {
            $configured = getenv('MEEL_EMBEDDING_CONCURRENCY');
            $concurrency = $configured === false || trim((string)$configured) === ''
                ? 4 : (int)$configured;
            $concurrency = max(1, min(16, $concurrency));

            $next = 0;
            $total = count($ids);
            while ($next < $total || $active !== []) {
                while ($next < $total && count($active) < $concurrency) {
                    $index = $next++;
                    $id = $ids[$index];
                    $document = $documents[$id];
                    $input = is_string($document) ? $document : (string)$document;
                    $bodies[$index] = '';
                    $handle = $this->newRequest($input, self::REQUEST_TIMEOUT_MS, $bodies[$index]);
                    if ($handle === false) {
                        throw new RuntimeException("Embedding gagal untuk dokumen \"{$id}\".");
                    }
                    curl_multi_add_handle($multi, $handle);
                    $active[$index] = $handle;
                }

                $running = 0;
                do {
                    $status = curl_multi_exec($multi, $running);
                    if ($status !== CURLM_OK) {
                        throw new RuntimeException('Embedding batch gagal dijalankan.');
                    }
                    if (curl_multi_select($multi, 1.0) === -1) {
                        usleep(1000);
                    }
                } while ($running > 0);

                foreach ($active as $index => $handle) {
                    $id = $ids[$index];
                    $vector = null;
                    if (curl_errno($handle) === 0
                        && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200) {
                        $vector = $this->decodeEmbedding($bodies[$index]);
                    }
                    curl_multi_remove_handle($multi, $handle);
                    curl_close($handle);
                    unset($active[$index]);
                    if ($vector === null) {
                        throw new RuntimeException("Embedding gagal untuk dokumen \"{$id}\".");
                    }
                    $vectors[$index] = $vector;
                }
            }

            $result = [];
            foreach ($ids as $index => $id) {
                $result[$id] = $vectors[$index];
            }
            return $result;
        } finally {
            foreach ($active as $handle) {
                curl_multi_remove_handle($multi, $handle);
                curl_close($handle);
            }
            curl_multi_close($multi);
        }
    }

    public function embedImage(string $jpeg): ?array
    {
        return $this->embed([['content' => [[
            'type' => 'image_url',
            'image_url' => ['url' => 'data:image/jpeg;base64,' . base64_encode($jpeg)],
        ]]]], self::REQUEST_TIMEOUT_MS);
    }

    private function embed(string|array $input, int $timeoutMs): ?array
    {
        $body = '';
        $curl = $this->newRequest($input, $timeoutMs, $body);
        if ($curl === false) {
            return null;
        }
        if (curl_exec($curl) === false || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
            curl_close($curl);
            return null;
        }
        curl_close($curl);
        return $this->decodeEmbedding($body);
    }

    /** @return resource|CurlHandle|false */
    private function newRequest(string|array $input, int $timeoutMs, string &$body)
    {
        $request = json_encode(['model' => $this->model, 'input' => $input]);
        if ($request === false) {
            return false;
        }
        $headers = ['Content-Type: application/json'];
        if ($this->apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }
        $curl = curl_init($this->url);
        if ($curl === false) {
            return false;
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $request,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
            CURLOPT_CONNECTTIMEOUT_MS => self::CONNECT_TIMEOUT_MS,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
        ]);
        // Bound the response even if the server omits Content-Length.
        curl_setopt($curl, CURLOPT_WRITEFUNCTION, static function ($curl, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        });
        return $curl;
    }

    private function decodeEmbedding(string $body): ?array
    {
        $response = json_decode($body, true);
        $vector = $response['data'][0]['embedding'] ?? null;
        if (($response['model'] ?? null) !== $this->model
            || !is_array($vector) || !array_is_list($vector) || count($vector) !== $this->outputDimensions) {
            return null;
        }

        $vector = array_slice($vector, 0, self::DIMENSIONS);
        $sum = 0.0;
        foreach ($vector as $value) {
            if ((!is_float($value) && !is_int($value)) || !is_finite($value)) {
                return null;
            }
            $sum += $value * $value;
        }
        if ($sum <= 0 || !is_finite($sum)) {
            return null;
        }
        $norm = sqrt($sum);
        return array_map(static fn ($value): float => $value / $norm, $vector);
    }
}
/* reference build: MEeL-C8H11NO2 [qU2k2S2Kff9w5ASp] */
