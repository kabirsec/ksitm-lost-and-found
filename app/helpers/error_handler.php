<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSTIM GLOBAL ERROR HANDLER
|--------------------------------------------------------------------------
| Handles PHP errors, uncaught exceptions and fatal errors.
| Logs errors privately and displays a friendly 500 page.
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| LOG DIRECTORY AND ERROR LOGGER
|--------------------------------------------------------------------------
*/

if (!function_exists('ksitm_log_error')) {
    function ksitm_log_error(string $message): void
    {
        $logDirectory = APP_ROOT . '/storage/logs';

        if (!is_dir($logDirectory)) {
            @mkdir($logDirectory, 0750, true);
        }

        $logFile = $logDirectory . '/app.log';

        $entry = sprintf(
            "[%s] %s%s",
            date('Y-m-d H:i:s'),
            $message,
            PHP_EOL
        );

        @file_put_contents(
            $logFile,
            $entry,
            FILE_APPEND | LOCK_EX
        );
    }
}

/*
|--------------------------------------------------------------------------
| RENDER ERROR PAGE
|--------------------------------------------------------------------------
*/

if (!function_exists('ksitm_render_error_page')) {
    function ksitm_render_error_page(int $status): void
    {
        $allowedStatuses = [403, 404, 500];

        if (!in_array($status, $allowedStatuses, true)) {
            $status = 500;
        }

        if (!headers_sent()) {
            http_response_code($status);
        }

        if (PHP_SAPI === 'cli') {
            echo "Application error: HTTP {$status}" . PHP_EOL;
            return;
        }

        $errorPage = APP_ROOT . "/public/errors/{$status}.php";

        if (is_file($errorPage)) {
            require $errorPage;
        } else {
            echo 'An unexpected application error occurred.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| PHP ERROR HANDLER
|--------------------------------------------------------------------------
*/

if (!function_exists('ksitm_error_handler')) {
    function ksitm_error_handler(
        int $severity,
        string $message,
        string $file,
        int $line
    ): bool {

        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new ErrorException(
            $message,
            0,
            $severity,
            $file,
            $line
        );
    }
}

/*
|--------------------------------------------------------------------------
| UNCAUGHT EXCEPTION HANDLER
|--------------------------------------------------------------------------
*/

if (!function_exists('ksitm_exception_handler')) {
    function ksitm_exception_handler(Throwable $exception): void
    {
        $errorMessage = sprintf(
            "Uncaught %s: %s in %s on line %d\nStack trace:\n%s",
            get_class($exception),
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine(),
            $exception->getTraceAsString()
        );

        ksitm_log_error($errorMessage);

        if (PHP_SAPI === 'cli') {
            echo "An unexpected application error occurred." . PHP_EOL;
            return;
        }

        ksitm_render_error_page(500);
    }
}

/*
|--------------------------------------------------------------------------
| FATAL ERROR HANDLER
|--------------------------------------------------------------------------
*/

if (!function_exists('ksitm_shutdown_handler')) {
    function ksitm_shutdown_handler(): void
    {
        $error = error_get_last();

        if (!$error) {
            return;
        }

        $fatalErrors = [
            E_ERROR,
            E_PARSE,
            E_CORE_ERROR,
            E_COMPILE_ERROR,
            E_USER_ERROR
        ];

        if (!in_array($error['type'], $fatalErrors, true)) {
            return;
        }

        ksitm_log_error(sprintf(
            "Fatal error: %s in %s on line %d",
            $error['message'],
            $error['file'],
            $error['line']
        ));

        if (PHP_SAPI !== 'cli') {
            ksitm_render_error_page(500);
        }
    }
}

/*
|--------------------------------------------------------------------------
| REGISTER GLOBAL ERROR HANDLERS
|--------------------------------------------------------------------------
*/

error_reporting(E_ALL);

ini_set('display_errors', '0');

set_error_handler('ksitm_error_handler');

set_exception_handler('ksitm_exception_handler');

register_shutdown_function('ksitm_shutdown_handler');
