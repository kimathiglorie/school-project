<?php
/**
 * KINORU DIMIS — Database Configuration
 * Establishes a singleton PDO connection using environment variables.
 */

declare(strict_types=1);

// Load environment variables from .env if not already set
function loadEnv(string $path): void {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }
    }
}

// Resolve .env location (two levels up from config/)
$envPath = dirname(__DIR__) . '/.env';
loadEnv($envPath);

/**
 * Returns a singleton PDO database connection.
 */
function getDB(): PDO {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $host    = $_ENV['DB_HOST']    ?? '127.0.0.1';
    $port    = $_ENV['DB_PORT']    ?? '3306';
    $dbname  = $_ENV['DB_NAME']    ?? 'kinoru_dimis';
    $user    = $_ENV['DB_USER']    ?? 'root';
    $pass    = $_ENV['DB_PASS']    ?? '';
    $charset = 'utf8mb4';

    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_FOUND_ROWS   => true,
        PDO::ATTR_PERSISTENT         => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
        // Set timezone to Nairobi
        $pdo->exec("SET time_zone = '+03:00'");
        return $pdo;
    } catch (PDOException $e) {
        // In production, log error — do NOT expose credentials
        $debug = ($_ENV['APP_DEBUG'] ?? 'false') === 'true';
        if ($debug) {
            die('<pre style="color:red;padding:20px;">Database Connection Error: ' .
                htmlspecialchars($e->getMessage()) . '</pre>');
        }
        die('<div style="font-family:sans-serif;padding:40px;text-align:center;">' .
            '<h2>Service Temporarily Unavailable</h2>' .
            '<p>Please contact the system administrator.</p></div>');
    }
}
