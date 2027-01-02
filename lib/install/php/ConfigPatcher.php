<?php
/* reference build: MEeL-C₉H₁₁NO₂ [7bde6a19933a6cec] */
/**
 * ConfigPatcher - OOP patcher for auth/settings.php
 * Replaces inline Python patching in install.sh
 *
 * Usage:
 *   $patcher = new ConfigPatcher('auth/settings.php', dryRun: false);
 *   $patcher->patchDatabase([...])
 *          ->patchHddBase('/path/to/media')
 *          ->patchEnvironment('production', false)
 *          ->apply();
 *   $patcher->verify();
 */
namespace MEeL\Install;
class ConfigPatcher
{
    private string $settingsPath;
    private bool $dryRun;
    private string $content;
    private bool $loaded = false;
    private array $changes = [];
    public function __construct(string $settingsPath, bool $dryRun = false)
    {
        $this->settingsPath = $settingsPath;
        $this->dryRun = $dryRun;
    }
    private function load(): self
    {
        if ($this->loaded) {
            return $this;
        }

        if (!is_file($this->settingsPath)) {
            throw new \RuntimeException("Settings file not found: {$this->settingsPath}");
        }

        $this->content = file_get_contents($this->settingsPath);
        if ($this->content === false) {
            throw new \RuntimeException("Cannot read settings file: {$this->settingsPath}");
        }

        $this->loaded = true;
        return $this;
    }
    private function recordChange(string $key, string $oldValue, string $newValue): self
    {
        $this->changes[] = [
            'key' => $key,
            'old' => $oldValue,
            'new' => $newValue,
        ];
        return $this;
    }
    private function phpStr(string $value): string
    {
        return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], $value) . "'";
    }
    private function applyPatch(string $pattern, string $replacement, string $changeKey, string $oldValue, string $newValue, ?string $notFoundMessage = null): bool
    {
        $this->load();
        if (preg_match($pattern, $this->content)) {
            $replaced = preg_replace_callback(
                $pattern,
                static fn(array $m): string => preg_replace_callback(
                    '/\$\{(\d+)\}/',
                    static fn(array $g): string => $m[(int) $g[1]] ?? '',
                    $replacement
                ),
                $this->content,
                1
            );
            if ($replaced === null) {
                throw new \RuntimeException("Regex error while patching {$this->settingsPath}");
            }
            $this->content = $replaced;
            $this->recordChange($changeKey, $oldValue, $newValue);
            return true;
        }
        if ($notFoundMessage !== null) {
            throw new \RuntimeException($notFoundMessage);
        }
        return false;
    }
    private function patchDefine(string $name, string $value, bool $quote = true): self
    {
        $escapedValue = $quote ? $this->phpStr($value) : $value;
        $pattern = "/define\(\s*'" . preg_quote($name, '/') . "'\s*,\s*(?:'[^']*'|\"[^\"]*\"|true|false|null|[0-9]+(?:\.[0-9]+)?)\s*\)/";
        $replacement = "define('{$name}', {$escapedValue})";
        if (!$this->applyPatch($pattern, $replacement, "define('{$name}')", 'placeholder', $escapedValue)) {
            $commentedPattern = "/\/\/\s*define\(\s*'" . preg_quote($name, '/') . "'\s*,\s*(?:'[^']*'|\"[^\"]*\"|true|false|null|[0-9]+(?:\.[0-9]+)?)\s*\)/";
            $this->applyPatch($commentedPattern, $replacement, "define('{$name}') [uncommented]", 'commented', $escapedValue, "define('{$name}', ...) not found in {$this->settingsPath}");
        }
        return $this;
    }
    private function patchDefineExpression(string $name, string $value): self
    {
        $escapedValue = $this->phpStr($value);
        $pattern = "/^([ \t]*)define\(\s*'" . preg_quote($name, '/') . "'\s*,\s*[^;]+?\)\s*;/m";
        $this->applyPatch($pattern, '${1}' . "define('{$name}', {$escapedValue});", "define('{$name}')", 'expression', $escapedValue, "define('{$name}', ...) not found in {$this->settingsPath}");
        return $this;
    }
    private function patchVariable(string $name, string $value): self
    {
        $escapedValue = $this->phpStr($value);
        $pattern = "/^\\$" . preg_quote($name, '/') . "\\s*=\\s*(?:\"(?:[^\"\\\\]|\\\\.)*\"|'(?:[^'\\\\]|\\\\.)*')\\s*;/m";
        $this->applyPatch($pattern, "\${$name} = {$escapedValue};", "\${$name}", 'placeholder', $escapedValue, "\${$name} = '...'; not found in {$this->settingsPath}");
        return $this;
    }
    private function patchDefineUncomment(string $name, string $value, bool $quote = true): self
    {
        $escapedValue = $quote ? $this->phpStr($value) : $value;
        $pattern = "/^\/\/\s*define\(\s*'" . preg_quote($name, '/') . "'\s*,\s*(?:'[^']*'|\"[^\"]*\"|true|false|null|[0-9]+(?:\.[0-9]+)?)\s*\)\s*;/m";
        if ($this->applyPatch($pattern, "define('{$name}', {$escapedValue});", "define('{$name}') [uncommented]", 'commented', $escapedValue)) {
            return $this;
        }
        try {
            return $this->patchDefine($name, $value, $quote);
        } catch (\RuntimeException) {
            $insertPattern = "/\/\/\s*───\s*End of settings\s*───/";
            $defineLine = "define('{$name}', {$escapedValue});";
            if (preg_match($insertPattern, $this->content)) {
                $this->content = preg_replace($insertPattern, $defineLine . "\n\$0", $this->content, 1);
            } else {
                $this->content = rtrim($this->content) . "\n" . $defineLine . "\n";
            }
            $this->recordChange("define('{$name}') [inserted]", "absent", $escapedValue);
        }
        return $this;
    }
    private function patchVariableUncomment(string $name, string $value): self
    {
        $escapedValue = $this->phpStr($value);
        $pattern = "/^\/\/\s*\\$" . preg_quote($name, '/') . "\\s*=\\s*(?:\"(?:[^\"\\\\]|\\\\.)*\"|'(?:[^'\\\\]|\\\\.)*')\\s*;/m";
        if ($this->applyPatch($pattern, "\${$name} = {$escapedValue};", "\${$name} [uncommented]", 'commented', $escapedValue)) {
            return $this;
        }
        return $this->patchVariable($name, $value);
    }
    private function patchOverrideBlock(array $variables): self
    {
        $this->load();

        $lines = explode("\n", $this->content);
        $newLines = [];
        $inOverrideBlock = false;
        foreach ($lines as $line) {
            if (str_contains($line, '// Written by install.sh') || str_contains($line, '// Ditulis install.sh')) {
                $inOverrideBlock = true;
                continue;
            }
            if ($inOverrideBlock && (str_starts_with(trim($line), '$') || trim($line) === '}')) {
                if (!str_starts_with(trim($line), '$')) {
                    $inOverrideBlock = false;
                } else {
                    continue;
                }
            }
            if (!$inOverrideBlock) {
                $newLines[] = $line;
            }
        }
        $this->content = implode("\n", $newLines);
        $this->content = rtrim($this->content) . "\n";
        $this->content .= "\n// Written by install.sh — do not edit manually.\n";
        foreach ($variables as $name => $value) {
            $this->content .= "\${$name} = {$this->phpStr($value)};\n";
            $this->recordChange("\${$name} [override]", "new", $this->phpStr($value));
        }
        $this->content .= "\n";

        return $this;
    }
    public function patchDatabase(array $db): self
    {
        $this->patchVariable('server', $db['host'] ?? 'localhost')
             ->patchVariable('username', $db['user'] ?? 'root')
             ->patchVariable('password', $db['pass'] ?? '')
             ->patchVariable('db', $db['name'] ?? 'MEeL');
        return $this;
    }
    public function patchHddBase(string $hddBase): self
    {
        $hddBase = rtrim($hddBase, '/');
        $this->patchDefine('MEEL_HDD_BASE', $hddBase);

        $derived = [
            'MEEL_HDD_VIDEO_UPLOAD' => $hddBase . '/video/upload/',
            'MEEL_HDD_VIDEO_DIR'    => $hddBase . '/video/upload/video/',
            'MEEL_HDD_THUMB_DIR'    => $hddBase . '/video/upload/thumbnail/',
            'MEEL_HDD_MUSIC_UPLOAD' => $hddBase . '/music/upload/',
            'MEEL_HDD_BOOKS_UPLOAD' => $hddBase . '/books/upload/',
            'MEEL_HDD_DRIVE'        => $hddBase . '/drive/',
        ];

        foreach ($derived as $const => $value) {
            try {
                $this->patchSimpleDefine($const, $value);
            } catch (\RuntimeException) {
            }
        }
        return $this;
    }
    private function patchSimpleDefine(string $name, string $value): self
    {
        $escapedValue = $this->phpStr($value);
        $pattern = "/define\(\s*'" . preg_quote($name, '/') . "'\s*,\s*'(?:[^'\\\\]|\\\\.)*'\s*\)/";
        $this->applyPatch($pattern, "define('{$name}', {$escapedValue})", "define('{$name}')", 'placeholder', $escapedValue, "Simple define('{$name}', '...') not found");
        return $this;
    }
    public function patchEnvironment(string $env, bool $debug): self
    {
        $this->patchDefineUncomment('MEEL_ENV', $env);
        $this->patchDefineUncomment('APP_DEBUG', $debug ? 'true' : 'false', quote: false);
        return $this;
    }
    public function patchFfmpegPolicy(bool $allowSystem): self
    {
        $this->patchDefineUncomment('MEEL_FFMPEG_ALLOW_SYSTEM', $allowSystem ? 'true' : 'false', quote: false);
        return $this;
    }
    public function patchBinaries(array $binaries): self
    {
        $map = [
            'MEEL_FFMPEG_PATH' => $binaries['ffmpeg'] ?? '',
            'MEEL_FFPROBE_PATH' => $binaries['ffprobe'] ?? '',
            'MEEL_NODE_PATH' => $binaries['node'] ?? '',
            'MEEL_YTDLP_PATH' => $binaries['ytdlp'] ?? '',
        ];
        foreach ($map as $const => $value) {
            if ($value !== '') {
                $this->patchDefine($const, $value);
            }
        }
        return $this;
    }
    public function patchProxy(bool $trust, array $trustedProxies = []): self
    {
        $this->patchDefineUncomment('MEEL_TRUST_PROXY_HEADERS', $trust ? 'true' : 'false', quote: false);
        if ($trust && !empty($trustedProxies)) {
            $this->patchDefine('MEEL_TRUSTED_PROXIES', implode(',', $trustedProxies));
        }
        return $this;
    }
    public function patchXSendfile(bool $enable): self
    {
        $this->patchDefine('MEEL_USE_XSENDFILE', $enable ? 'true' : 'false', quote: false);
        return $this;
    }
    public function patchCanonicalHost(string $host, string $trustedHosts): self
    {
        if ($host !== '') {
            $this->patchDefine('MEEL_CANONICAL_HOST', $host);
        }
        if ($trustedHosts !== '') {
            $this->patchDefine('MEEL_TRUSTED_HOSTS', $trustedHosts);
        }
        return $this;
    }
    public function patchRateLimits(array $limits): self
    {
        $map = [
            'MEEL_MAX_DOWNLOAD_BYTES' => $limits['max_download_bytes'] ?? '',
            'MEEL_MAX_DOWNLOAD_SECONDS' => $limits['max_download_seconds'] ?? '',
            'MEEL_MAX_CONCURRENT_QUEUES' => $limits['max_concurrent_queues'] ?? '',
        ];
        foreach ($map as $const => $value) {
            if ($value !== '') {
                $this->patchDefineExpression($const, (string)$value);
            }
        }
        return $this;
    }
    public function patchAi(string $mode, string $device = ''): self
    {
        $enabled = $mode !== 'none';
        $this->patchDefineUncomment('MEEL_AI_MODE', $mode);
        $this->patchDefineUncomment('MEEL_AI_DEVICE', $mode === 'vulkan' ? $device : '');
        if ($enabled) {
            $this->patchDefineUncomment('MEEL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
            $this->patchDefineUncomment('MEEL_EMBEDDING_MODEL', 'embeddinggemma-2');
            $this->patchDefineUncomment('MEEL_THUMBNAIL_EMBEDDING_URL', 'http://127.0.0.1:8081/v1/embeddings');
            $this->patchDefineUncomment('MEEL_THUMBNAIL_EMBEDDING_MODEL', 'embeddinggemma-2');
            $this->patchDefineUncomment('MEEL_THUMBNAIL_EMBEDDING_API_KEY', '');
            $this->patchDefineUncomment('MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE', '0.70', quote: false);
        } else {
            $this->commentDefine('MEEL_EMBEDDING_URL');
            $this->commentDefine('MEEL_EMBEDDING_MODEL');
            $this->commentDefine('MEEL_THUMBNAIL_EMBEDDING_URL');
            $this->commentDefine('MEEL_THUMBNAIL_EMBEDDING_MODEL');
            $this->commentDefine('MEEL_THUMBNAIL_EMBEDDING_API_KEY');
            $this->commentDefine('MEEL_THUMBNAIL_EMBEDDING_MIN_SCORE');
        }
        return $this;
    }
    private function commentDefine(string $name): self
    {
        $pattern = "/^([ \t]*)define\(\s*'" . preg_quote($name, '/') . "'\s*,\s*(?:'[^']*'|\"[^\"]*\"|true|false|null|[0-9]+(?:\.[0-9]+)?)\s*\)\s*;/m";
        $this->applyPatch($pattern, '${1}// define(\'' . $name . '\', ...);', "define('{$name}') [commented]", 'defined', 'commented');
        return $this;
    }
    public function apply(): bool
    {
        if ($this->dryRun) {
            echo "[DRY-RUN] Would write to {$this->settingsPath}\n";
            echo "Changes:\n";
            foreach ($this->changes as $change) {
                echo "  {$change['key']}: {$change['old']} → {$change['new']}\n";
            }
            return true;
        }

        if (is_file($this->settingsPath)) {
            $backupPath = $this->settingsPath . '.bak';
            $tmpBackup = $backupPath . '.tmp';
            $previousUmask = umask(0077);
            $copied = @copy($this->settingsPath, $tmpBackup);
            umask($previousUmask);
            if (!$copied || !@chmod($tmpBackup, 0600) || !@rename($tmpBackup, $backupPath)) {
                @unlink($tmpBackup);
                throw new \RuntimeException("Failed to back up {$this->settingsPath}");
            }
        }

        $result = file_put_contents($this->settingsPath, $this->content);
        if ($result === false) {
            throw new \RuntimeException("Failed to write {$this->settingsPath}");
        }
        return true;
    }
    public function verify(array $expected = []): bool
    {
        if ($this->dryRun) {
            echo "[DRY-RUN] Would verify {$this->settingsPath}\n";
            return true;
        }
        $result = @include $this->settingsPath;
        if ($result === false) {
            throw new \RuntimeException("Settings file has syntax errors or cannot be loaded");
        }
        foreach ($expected as $key => $value) {
            $actual = null;
            if (defined($key)) {
                $actual = constant($key);
            } elseif (isset($GLOBALS[$key])) {
                $actual = $GLOBALS[$key];
            } elseif (isset($$key)) {
                $actual = $$key;
            }

            if ($actual !== $value && $actual !== null) {
                throw new \RuntimeException("Verification failed: {$key} expected '{$value}', got '{$actual}'");
            }
        }
        return true;
    }
    public function getChanges(): array
    {
        return $this->changes;
    }
    public static function fromTemplate(string $templatePath, string $targetPath, bool $dryRun = false): self
    {
        if (!is_file($templatePath)) {
            throw new \RuntimeException("Template not found: {$templatePath}");
        }
        if (!is_file($targetPath) || $dryRun) {
            if (!$dryRun) {
                copy($templatePath, $targetPath);
            }
        }
        return new self($targetPath, $dryRun);
    }
}
function patch_settings_cli(array $args): int
{
    $settingsPath = $args['settings'] ?? 'auth/settings.php';
    $dryRun = $args['dry-run'] ?? false;
    try {
        $patcher = new ConfigPatcher($settingsPath, $dryRun);
        if (!empty($args['db'])) {
            $patcher->patchDatabase($args['db']);
        }
        if (!empty($args['hdd'])) {
            $patcher->patchHddBase($args['hdd']);
        }
        if (!empty($args['env'])) {
            $patcher->patchEnvironment($args['env'], $args['debug'] ?? false);
        }
        if (!empty($args['binaries'])) {
            $patcher->patchBinaries($args['binaries']);
        }
        if (isset($args['ffmpeg_allow_system'])) {
            $patcher->patchFfmpegPolicy((bool) $args['ffmpeg_allow_system']);
        }
        if (isset($args['trust_proxy'])) {
            $patcher->patchProxy($args['trust_proxy'], $args['trusted_proxies'] ?? []);
        }
        if (isset($args['xsendfile'])) {
            $patcher->patchXSendfile($args['xsendfile']);
        }
        if (!empty($args['canonical_host'])) {
            $patcher->patchCanonicalHost($args['canonical_host'], $args['trusted_hosts'] ?? '');
        }
        $patcher->apply();
        $patcher->verify();
        if (!$dryRun) {
            echo "✅ Settings patched and verified: {$settingsPath}\n";
        }
        return 0;
    } catch (\Throwable $e) {
        fwrite(STDERR, "❌ ConfigPatcher error: " . $e->getMessage() . "\n");
        return 1;
    }
}
if (php_sapi_name() === 'cli' && isset($argv[0]) && basename($argv[0]) === 'ConfigPatcher.php') {
    if (count($argv) === 1 || in_array($argv[1], ['--help', '-h'])) {
        echo "Usage: php ConfigPatcher.php [options]\n\n";
        echo "Options:\n";
        echo "  --db-host=HOST        Database host (default: localhost)\n";
        echo "  --db-user=USER        Database user (default: root)\n";
        echo "  --db-pass=PASS        Database password (default: empty)\n";
        echo "  --db-name=NAME        Database name (default: MEeL)\n";
        echo "  --hdd=PATH            MEEL_HDD_BASE path (required)\n";
        echo "  --env=production|development  Environment (default: production)\n";
        echo "  --debug=true|false    Enable debug mode (default: false)\n";
        echo "  --trust-proxy         Enable MEEL_TRUST_PROXY_HEADERS\n";
        echo "  --no-trust-proxy      Disable MEEL_TRUST_PROXY_HEADERS\n";
        echo "  --trusted-proxies=IPs Comma-separated trusted proxy IPs\n";
        echo "  --xsendfile           Enable MEEL_USE_XSENDFILE\n";
        echo "  --no-xsendfile        Disable MEEL_USE_XSENDFILE\n";
        echo "  --canonical-host=HOST Production domain\n";
        echo "  --trusted-hosts=HOSTS Comma-separated trusted hosts\n";
        echo "  --rate-limits=K=V,..  Rate limits (max_download_bytes, max_download_seconds, max_concurrent_queues)\n";
        echo "  --ffmpeg=PATH         FFmpeg binary path\n";
        echo "  --ffprobe=PATH        FFprobe binary path\n";
        echo "  --ffmpeg-allow-system=true|false  Allow system FFmpeg fallback\n";
        echo "  --node=PATH           Node binary path\n";
        echo "  --ytdlp=PATH          yt-dlp binary path\n";
        echo "  --ai=cpu|vulkan|none  AI semantic search mode (default: none)\n";
        echo "  --ai-device=DEVICE    Vulkan device from llama-server --list-devices\n";
        echo "  --settings=PATH       Settings file path (default: auth/settings.php)\n";
        echo "  --dry-run             Preview changes without writing\n";
        echo "  --help, -h            Show this help\n";
        exit(0);
    }
    /** @var array<string, string|bool> $args */
    $args = [];
    for ($i = 1; $i < count($argv); $i++) {
        $arg = $argv[$i];
        if (str_starts_with($arg, '--')) {
            $key = substr($arg, 2);
            if (str_contains($key, '=')) {
                [$key, $value] = explode('=', $key, 2);
                if (in_array($key, ['debug', 'trust-proxy', 'xsendfile', 'ffmpeg-allow-system'], true)) {
                    $value = (bool) filter_var($value, FILTER_VALIDATE_BOOL);
                }
                $args[$key] = $value;
            } else {
                if ($key === 'trust-proxy' || $key === 'xsendfile') {
                    $args[$key] = true;
                } elseif ($key === 'no-trust-proxy') {
                    $args['trust-proxy'] = false;
                } elseif ($key === 'no-xsendfile') {
                    $args['xsendfile'] = false;
                } else {
                    $args[$key] = true;
                }
            }
        }
    }
    $envPass = getenv('MEEL_CONFIG_DB_PASS');
    if (!isset($args['db-pass']) && $envPass !== false) {
        $args['db-pass'] = $envPass;
    }
    $db = [];
    foreach (['host' => 'db-host', 'user' => 'db-user', 'pass' => 'db-pass', 'name' => 'db-name'] as $field => $option) {
        if (isset($args[$option])) {
            $db[$field] = (string) $args[$option];
        }
    }
    $binaries = [];
    foreach (['ffmpeg', 'ffprobe', 'node', 'ytdlp'] as $binary) {
        if (isset($args[$binary])) {
            $binaries[$binary] = (string) $args[$binary];
        }
    }
    $rateLimits = [];
    if (isset($args['rate-limits'])) {
        foreach (explode(',', (string) $args['rate-limits']) as $pair) {
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if (trim($name) !== '' && trim($value) !== '') {
                $rateLimits[trim($name)] = trim($value);
            }
        }
    }
    $settingsPath = isset($args['settings']) ? (string) $args['settings'] : 'auth/settings.php';
    $dryRun = isset($args['dry-run']);

    $trustedProxies = [];
    if (isset($args['trusted-proxies'])) {
        $trustedProxies = array_map('trim', explode(',', (string) $args['trusted-proxies']));
    }
    $patcher = new ConfigPatcher($settingsPath, $dryRun);
    try {
        if ($db !== []) {
            $patcher->patchDatabase($db);
        }
        if (!empty($args['hdd'])) {
            $patcher->patchHddBase((string) $args['hdd']);
        }
        if (!empty($args['env'])) {
            $patcher->patchEnvironment((string) $args['env'], (bool) ($args['debug'] ?? false));
        }
        if ($binaries !== []) {
            $patcher->patchBinaries($binaries);
        }
        if (isset($args['ffmpeg-allow-system'])) {
            $patcher->patchFfmpegPolicy((bool) $args['ffmpeg-allow-system']);
        }
        if (isset($args['trust-proxy'])) {
            $patcher->patchProxy((bool) $args['trust-proxy'], $trustedProxies);
        }
        if (isset($args['xsendfile'])) {
            $patcher->patchXSendfile((bool) $args['xsendfile']);
        }
        if (!empty($args['canonical-host'])) {
            $patcher->patchCanonicalHost(
                (string) $args['canonical-host'],
                (string) ($args['trusted-hosts'] ?? '')
            );
        }
        if ($rateLimits !== []) {
            $patcher->patchRateLimits($rateLimits);
        }
        if (isset($args['ai'])) {
            $patcher->patchAi((string) $args['ai'], (string) ($args['ai-device'] ?? ''));
        }
        $patcher->apply();
        $patcher->verify();
        if (!$dryRun) {
            echo "✅ Settings patched and verified: {$settingsPath}\n";
        }
        exit(0);
    } catch (\Throwable $e) {
        fwrite(STDERR, "❌ ConfigPatcher error: " . $e->getMessage() . "\n");
        exit(1);
    }
}