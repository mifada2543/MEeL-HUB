<?php
/* reference build: MEeL-C₅H₉NO₂ [25d9504adf92c049] */

trait EmbeddingStubTrait
{
    protected function tearDown(): void
    {
        $this->stopStub();
        if ($this->conn !== null) {
            $this->conn->close();
            $this->conn = null;
        }
        $this->dropDatabase();
        if ($this->admin !== null) {
            $this->admin->close();
            $this->admin = null;
        }
        if ($this->tmpRoot !== '' && is_dir($this->tmpRoot)) {
            foreach (glob($this->tmpRoot . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpRoot);
        }
        parent::tearDown();
    }

    protected function importSchema(): void
    {
        $this->admin->query(
            'CREATE DATABASE `' . self::DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci'
        );
        if ($this->admin->error) {
            $this->fail('Gagal membuat database uji: ' . $this->admin->error);
        }
        if (!$this->admin->select_db(self::DB_NAME)) {
            $this->fail('Gagal memilih database uji: ' . $this->admin->error);
        }
        $schema = (string) file_get_contents(MEEL_ROOT . '/database/schema.sql');
        if (!$this->admin->multi_query($schema)) {
            $this->fail('Gagal impor schema: ' . $this->admin->error);
        }
        do {
            if ($this->admin->error) {
                $this->fail('Gagal impor schema: ' . $this->admin->error);
            }
            if (!$this->admin->more_results()) {
                break;
            }
            $this->admin->next_result();
        } while (true);
        if ($this->admin->error) {
            $this->fail('Gagal impor schema: ' . $this->admin->error);
        }
    }

    protected function startStub(bool $badAlias = false, int $outputDimensions = 768): void
    {
        $env = getenv();
        $env['MEEL_STUB_LOG'] = $this->stubLog;
        if ($badAlias) {
            $env['MEEL_STUB_BAD_ALIAS'] = '1';
        } else {
            unset($env['MEEL_STUB_BAD_ALIAS']);
        }
        if ($outputDimensions === 512 || $outputDimensions === 768) {
            $env['MEEL_STUB_OUTPUT_DIMENSIONS'] = (string) $outputDimensions;
        } else {
            unset($env['MEEL_STUB_OUTPUT_DIMENSIONS']);
        }
        $command = ['/usr/bin/php', '-S', '127.0.0.1:' . self::STUB_PORT, $this->stubScript];
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', $this->tmpRoot . '/stub.err', 'a'],
        ];
        $this->stubProc = proc_open($command, $descriptors, $this->stubPipes, MEEL_ROOT, $env);
        if (!is_resource($this->stubProc)) {
            $this->fail('Gagal menjalankan server stub embedding.');
        }
        $ready = false;
        for ($i = 0; $i < 100; $i++) {
            $status = proc_get_status($this->stubProc);
            if (!$status['running']) {
                break;
            }
            $socket = @fsockopen('127.0.0.1', self::STUB_PORT, $errno, $errstr, 0.1);
            if ($socket !== false) {
                fclose($socket);
                $ready = true;
                break;
            }
            usleep(50000);
        }
        if (!$ready || $this->stubGet('/__count') === null) {
            $stderr = is_file($this->tmpRoot . '/stub.err')
                ? (string) file_get_contents($this->tmpRoot . '/stub.err') : '';
            $this->stopStub();
            $this->fail('Stub embedding tidak siap di port ' . self::STUB_PORT . ': ' . $stderr);
        }
    }

    protected function stopStub(): void
    {
        if (is_resource($this->stubProc)) {
            proc_terminate($this->stubProc, 15);
            for ($i = 0; $i < 100; $i++) {
                $status = proc_get_status($this->stubProc);
                if (!$status['running']) {
                    break;
                }
                usleep(20000);
            }
            $status = proc_get_status($this->stubProc);
            if ($status['running']) {
                proc_terminate($this->stubProc, 9);
            }
            proc_close($this->stubProc);
            $this->stubProc = null;
        }
        $this->stubPipes = [];
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', self::STUB_PORT, $errno, $errstr, 0.05);
            if ($socket === false) {
                return;
            }
            fclose($socket);
            usleep(20000);
        }
    }

    protected function stubGet(string $path): ?array
    {
        $curl = curl_init('http://127.0.0.1:' . self::STUB_PORT . $path);
        if ($curl === false) {
            return null;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => 2000,
            CURLOPT_CONNECTTIMEOUT_MS => 500,
        ]);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if ($body === false || $status !== 200) {
            return null;
        }
        $decoded = json_decode((string) $body, true);
        return is_array($decoded) ? $decoded : null;
    }

    protected function model(): EmbeddingGemmaClient
    {
        return $this->clientForDimensions(768);
    }

    protected function clientForDimensions(int $outputDimensions): EmbeddingGemmaClient
    {
        $reflection = new ReflectionClass(EmbeddingGemmaClient::class);
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            $this->fail('EmbeddingGemmaClient harus memiliki constructor.');
        }
        $constructor->setAccessible(true);
        /** @var EmbeddingGemmaClient $client */
        $client = $reflection->newInstanceWithoutConstructor();
        $constructor->invokeArgs($client, [
            'http://127.0.0.1:' . self::STUB_PORT . '/v1/embeddings',
            self::MODEL,
            '',
            $outputDimensions,
        ]);
        return $client;
    }
}
