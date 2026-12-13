<?php
declare(strict_types=1);

/**
 * Database configuration (XAMPP defaults). Change DB_PASS if your MySQL root user has a password.
 * Uses the existing database "settleje_db" exactly as provided.
 */
define('DB_HOST', 'localhost');
define('DB_NAME', 'settleje_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

/** Returns one shared PDO connection. Throws PDOException if the connection fails. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
