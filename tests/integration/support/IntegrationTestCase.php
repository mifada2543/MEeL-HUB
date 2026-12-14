<?php
/* reference build: MEeL-C₉H₁₁NO₂ [e5c72eaa07d44a4b] */

use PHPUnit\Framework\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected static ?array $creds = null;
    protected ?mysqli $admin = null;
    protected ?mysqli $conn = null;
    protected $stubProc = null;
    protected array $stubPipes = [];
    protected string $tmpRoot = '';
    protected string $stubScript = '';
    protected string $stubLog = '';

    protected static function creds(): array
    {
        return self::$creds ??= [
            'host' => getenv('MEEL_TEST_DB_HOST') ?: 'localhost',
            'user' => getenv('MEEL_TEST_DB_USER') ?: 'root',
            'pass' => getenv('MEEL_TEST_DB_PASS') ?: '',
        ];
    }

    protected function dropDatabase(): void
    {
        if ($this->admin !== null) {
            $this->admin->query('DROP DATABASE IF EXISTS `' . static::DB_NAME . '`');
        }
    }

    protected function stubCount(): int
    {
        return (int) ($this->stubGet('/__count')['count'] ?? 0);
    }
}
