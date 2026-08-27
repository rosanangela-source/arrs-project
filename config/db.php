<?php
declare(strict_types=1);

/**
 * MODULE: Config (Cross-Cutting)
 * -----------------------------------------------------------------------
 * PDO Database Connection (Singleton Pattern)
 *
 * Every module (Identity, Requisition, Scheduling, Clearance) pulls its
 * connection from here. They still do NOT share query logic or reach into
 * each other's tables directly - each module's Controller/Model owns its
 * own SQL against its own tables, per the Modular Monolith rule.
 * -----------------------------------------------------------------------
 */
final class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            // TODO (production): move these into environment variables
            // (e.g. via a .env loader) instead of hardcoding.
            $host     = '127.0.0.1';
            $port     = '3306';
            $dbname   = 'arrs_db';
            $charset  = 'utf8mb4';
            $username = 'root';
            $password = ''; // XAMPP default local dev credentials

            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false, // force real prepared statements
            ];

            try {
                self::$instance = new PDO($dsn, $username, $password, $options);
            } catch (PDOException $e) {
                error_log('Database Connection Error: ' . $e->getMessage());
                http_response_code(500);
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => false,
                    'message' => 'Internal server error. Could not connect to database.',
                ]);
                exit;
            }
        }

        return self::$instance;
    }

    private function __clone()
    {
    }

    public function __wakeup()
    {
        throw new \RuntimeException('Cannot unserialize a singleton.');
    }
}