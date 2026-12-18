<?php
/**
 * BankSphere — PDO Database Connection
 *
 * Provides a single shared PDO connection configured for:
 *  - Exception-based error handling (required for clean transaction rollbacks)
 *  - Native MySQL prepared statements (ATTR_EMULATE_PREPARES => false)
 *  - Associative array fetches by default
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Returns a shared PDO instance connected to the BankSphere MySQL 8.0 database.
 *
 * @throws RuntimeException When credentials are missing or connection fails.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $credFile = __DIR__ . '/db_credentials.php';
    if (!is_file($credFile)) {
        throw new RuntimeException(
            'Missing config/db_credentials.php. Copy config/db_credentials.example.php and enter your MySQL 8.0 settings.'
        );
    }

    $db = require $credFile;

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['database'],
        $db['charset']
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $db['username'], $db['password'], $options);
        return $pdo;
    } catch (PDOException $e) {
        error_log('BankSphere DB connection failed: ' . $e->getMessage());
        throw new RuntimeException('Unable to connect to the BankSphere database. Please check MySQL configuration.');
    }
}

/**
 * Diagnostic helper used during setup to verify MySQL version and schema tables.
 *
 * @return array{ok: bool, version: ?string, table_count: int, error: ?string}
 */
function test_db_connection(): array
{
    try {
        $pdo = get_db();
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        return [
            'ok'          => true,
            'version'     => $version,
            'table_count' => count($tables),
            'error'       => null,
        ];
    } catch (Throwable $e) {
        return [
            'ok'          => false,
            'version'     => null,
            'table_count' => 0,
            'error'       => $e->getMessage(),
        ];
    }
}
