<?php

declare(strict_types=1);

/**
 * =========================================================
 * PixiLeaf - Application Bootstrap
 * =========================================================
 *
 * Project: PixiLeaf
 * Website: pixileaf.in
 * PHP Version: 8.2+
 * Timezone: Asia/Kolkata
 *
 * Responsibilities:
 * 1. Define application paths.
 * 2. Load environment variables.
 * 3. Configure timezone.
 * 4. Configure secure sessions.
 * 5. Load global helper functions.
 *
 * =========================================================
 */


/**
 * =========================================================
 * 1. APPLICATION PATHS
 * =========================================================
 */

if (!defined('BASE_PATH')) {
    define(
        'BASE_PATH',
        dirname(__DIR__, 2)
    );
}

if (!defined('APP_PATH')) {
    define(
        'APP_PATH',
        BASE_PATH . '/app'
    );
}


/**
 * =========================================================
 * 2. ENVIRONMENT VARIABLE LOADER
 * =========================================================
 */

function load_environment(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }

    $lines = file(
        $file,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    );

    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {

        $line = trim($line);

        // Remove UTF-8 BOM if present.
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);

        if ($line === '') {
            continue;
        }

        // Ignore comments.
        if (str_starts_with($line, '#')) {
            continue;
        }

        // Ignore invalid environment lines.
        if (!str_contains($line, '=')) {
            continue;
        }

        // Separate variable name and value.
        [$name, $value] = explode('=', $line, 2);

        $name = trim($name);

        $value = trim($value);

        // Validate environment variable name.
        if (
            $name === '' ||
            !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)
        ) {
            continue;
        }

        // Remove surrounding quotes.
        $value = trim($value, "\"'");

        // Do not overwrite existing server environment values.
        if (getenv($name) !== false) {
            continue;
        }

        // Register environment variable.
        putenv($name . '=' . $value);

        $_ENV[$name] = $value;
    }
}


/**
 * =========================================================
 * 3. LOAD ENVIRONMENT CONFIGURATION
 * =========================================================
 */

load_environment(
    BASE_PATH . '/.env'
);


/**
 * =========================================================
 * 4. APPLICATION TIMEZONE
 * =========================================================
 */

date_default_timezone_set(
    'Asia/Kolkata'
);


/**
 * =========================================================
 * 5. SESSION SECURITY CONFIGURATION
 * =========================================================
 */

if (session_status() !== PHP_SESSION_ACTIVE) {

    // Prevent session fixation through uninitialized IDs.
    ini_set(
        'session.use_strict_mode',
        '1'
    );

    // Only allow cookie-based sessions.
    ini_set(
        'session.use_only_cookies',
        '1'
    );

    // Disable session IDs in URLs.
    ini_set(
        'session.use_trans_sid',
        '0'
    );

    // Determine whether the request uses HTTPS.
    $isHttps = (
        !empty($_SERVER['HTTPS']) &&
        strtolower((string) $_SERVER['HTTPS']) !== 'off'
    );

    // Support HTTPS behind a configured reverse proxy.
    $trustProxy = filter_var(
        getenv('TRUST_PROXY_HEADERS') ?: 'false',
        FILTER_VALIDATE_BOOLEAN
    );

    if (
        $trustProxy &&
        strtolower((string) (
            $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''
        )) === 'https'
    ) {
        $isHttps = true;
    }

    // Set application session name.
    session_name(
        'pixileaf_session'
    );

    // Configure session cookies.
    session_set_cookie_params([

        'lifetime' => 0,

        'path' => '/',

        'secure' => $isHttps,

        'httponly' => true,

        'samesite' => 'Lax',

    ]);

    // Start PHP session.
    session_start();
}


/**
 * =========================================================
 * 6. LOAD GLOBAL HELPER FUNCTIONS
 * =========================================================
 */

$helpersFile = APP_PATH . '/helpers.php';

if (!is_file($helpersFile)) {

    throw new RuntimeException(
        'PixiLeaf helper file is missing: ' . $helpersFile
    );
}

require_once $helpersFile;
/**
 * =========================================================
 * 7. Load Database Configuration
 * =========================================================
 */

$databaseConfigFile = APP_PATH . '/config/database.php';

if (!is_file($databaseConfigFile)) {
    throw new RuntimeException(
        'PixiLeaf database configuration file is missing.'
    );
}

require_once $databaseConfigFile;


/**
 * =========================================================
 * END OF PIXILEAF BOOTSTRAP
 * =========================================================
 */