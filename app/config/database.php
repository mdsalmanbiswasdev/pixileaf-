<?php

declare(strict_types=1);

/**
 * =========================================================
 * PixiLeaf - Database Configuration
 * =========================================================
 *
 * Database: MySQL
 * Connection: PDO
 * PHP: 8+
 *
 * Database credentials are loaded from the .env file
 * through app/config/bootstrap.php.
 *
 * =========================================================
 */

function db(): PDO
{
    /**
     * Reuse existing database connection.
     */
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    /**
     * Database configuration.
     */
    $host = getenv('DB_HOST') ?: '127.0.0.1';

    $port = getenv('DB_PORT') ?: '3306';

    $database = getenv('DB_DATABASE') ?: 'pixileaf';

    $username = getenv('DB_USERNAME') ?: 'root';

    $password = getenv('DB_PASSWORD') ?: '';

    /**
     * Validate database port.
     */
    if (
        !ctype_digit($port) ||
        (int) $port < 1 ||
        (int) $port > 65535
    ) {
        throw new RuntimeException(
            'Invalid database port configuration.'
        );
    }

    /**
     * Validate database name.
     */
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $database)) {
        throw new RuntimeException(
            'Invalid database name configuration.'
        );
    }

    /**
     * Create PDO connection string.
     */
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    /**
     * PDO connection options.
     */
    $options = [

        PDO::ATTR_ERRMODE =>
            PDO::ERRMODE_EXCEPTION,

        PDO::ATTR_DEFAULT_FETCH_MODE =>
            PDO::FETCH_ASSOC,

        PDO::ATTR_EMULATE_PREPARES =>
            false,

        PDO::ATTR_PERSISTENT =>
            false,

        PDO::ATTR_TIMEOUT =>
            5,

    ];

    /**
     * Establish database connection.
     */
    try {

        $pdo = new PDO(
            $dsn,
            $username,
            $password,
            $options
        );

        return $pdo;

    } catch (PDOException $exception) {

        /**
         * Log technical error privately.
         */
        error_log(
            '[PixiLeaf Database Error] ' .
            $exception->getMessage()
        );

        /**
         * Return a safe error message.
         */
        throw new RuntimeException(
            'Unable to connect to the PixiLeaf database. Check MySQL and database credentials.',
            0,
            $exception
        );
    }
}