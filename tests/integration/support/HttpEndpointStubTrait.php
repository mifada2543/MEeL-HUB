<?php
/* reference build: MEeL-C₈H₁₁NO₂ [aeeeb2d75a3ce039] */

trait HttpEndpointStubTrait
{
    protected $webProc = null;
    protected array $webPipes = [];
    protected string $routerScript = '';

    protected function tearDown(): void
    {
        $this->stopWebServer();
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
        $this->clearRateLimits();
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
        foreach ([MEEL_ROOT . '/database/schema.sql', MEEL_ROOT . '/arcade/schema.sql'] as $schemaPath) {
            $schema = (string) file_get_contents($schemaPath);
            if (!$this->admin->multi_query($schema)) {
                $this->fail('Gagal impor ' . basename($schemaPath) . ': ' . $this->admin->error);
            }
            do {
                if ($this->admin->error) {
                    $this->fail('Gagal impor ' . basename($schemaPath) . ': ' . $this->admin->error);
                }
                if (!$this->admin->more_results()) {
                    break;
                }
                $this->admin->next_result();
            } while (true);
            if ($this->admin->error) {
                $this->fail('Gagal impor ' . basename($schemaPath) . ': ' . $this->admin->error);
            }
        }
    }

    protected function startStub(bool $badAlias = false): void
    {
        $env = getenv();
        $env['MEEL_STUB_LOG'] = $this->stubLog;
        $env['MEEL_STUB_OUTPUT_DIMENSIONS'] = '512';
        if ($badAlias) {
            $env['MEEL_STUB_BAD_ALIAS'] = '1';
        } else {
            unset($env['MEEL_STUB_BAD_ALIAS']);
        }
        $command = ['/usr/bin/php', '-S', '127.0.0.1:' . self::STUB_PORT, $this->stubScript];
        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', $this->tmpRoot . '/stub.err', 'a'],
        ];
        $this->stubProc = proc_open($command, $descriptors, $this->stubPipes, MEEL_ROOT, $env);
        if (!is_resource($this->stubProc)) {
            $this->fail('Gagal menjalankan stub embedding.');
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

    protected function stopProcess(&$process, array &$pipes, int $port): void
    {
        if (is_resource($process)) {
            proc_terminate($process, 15);
            for ($i = 0; $i < 100; $i++) {
                if (!proc_get_status($process)['running']) {
                    break;
                }
                usleep(20000);
            }
            if (proc_get_status($process)['running']) {
                proc_terminate($process, 9);
            }
            proc_close($process);
            $process = null;
        }
        $pipes = [];
        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.05);
            if ($socket === false) {
                return;
            }
            fclose($socket);
            usleep(20000);
        }
    }

    protected function stopStub(): void
    {
        $this->stopProcess($this->stubProc, $this->stubPipes, self::STUB_PORT);
    }

    protected function stopWebServer(): void
    {
        $this->stopProcess($this->webProc, $this->webPipes, self::SERVER_PORT);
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
            CURLOPT_PROXY => '',
            CURLOPT_NOSIGNAL => true,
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
            512,
        ]);
        return $client;
    }
}
