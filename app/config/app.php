<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND
| APPLICATION CONFIGURATION
|--------------------------------------------------------------------------
*/

define('APP_ROOT', dirname(__DIR__, 2));

/*
|--------------------------------------------------------------------------
| LOAD ENVIRONMENT FILE
|--------------------------------------------------------------------------
*/

$envFile = APP_ROOT . '/.env';

if (is_file($envFile) && is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);

        $key = trim($key);
        $value = trim($value);

        if (!preg_match('/^[A-Z_][A-Z0-9_]*$/i', $key)) {
            continue;
        }

        // Remove surrounding quotes.
        if (
            strlen($value) >= 2 &&
            (
                ($value[0] === '"' && str_ends_with($value, '"')) ||
                ($value[0] === "'" && str_ends_with($value, "'"))
            )
        ) {
            $value = substr($value, 1, -1);
        }

        // Do not overwrite variables already provided by the server.
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

/*
|--------------------------------------------------------------------------
| APPLICATION SETTINGS
|--------------------------------------------------------------------------
*/

define('APP_NAME', 'KSITM Lost and Found');

$appEnv = getenv('APP_ENV') ?: 'development';

define('APP_ENV', $appEnv);

$appUrl = getenv('APP_URL') ?: 'http://127.0.0.1:8000';

define('APP_URL', rtrim($appUrl, '/'));

/*
|--------------------------------------------------------------------------
| DEBUG MODE
|--------------------------------------------------------------------------
*/

$appDebug = getenv('APP_DEBUG');

define(
    'APP_DEBUG',
    $appDebug !== false
        ? filter_var($appDebug, FILTER_VALIDATE_BOOLEAN)
        : APP_ENV !== 'production'
);

/*
|--------------------------------------------------------------------------
| TIMEZONE
|--------------------------------------------------------------------------
*/

date_default_timezone_set('Africa/Lagos');

/*
|--------------------------------------------------------------------------
| GLOBAL ERROR HANDLER
|--------------------------------------------------------------------------
*/

require_once APP_ROOT . '/app/helpers/error_handler.php';
