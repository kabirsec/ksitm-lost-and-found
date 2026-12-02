<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSTIM LOST AND FOUND
| DATABASE CONFIGURATION
|--------------------------------------------------------------------------
|
| Database credentials are loaded from environment variables.
| Never commit production credentials to GitHub.
|
*/

// Application environment
$appEnv = getenv('APP_ENV') ?: 'development';

// Database configuration
$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$dbname = getenv('DB_NAME') ?: 'ksitm_lost_found';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';

/*
|--------------------------------------------------------------------------
| PRODUCTION CONFIGURATION CHECK
|--------------------------------------------------------------------------
*/

if ($appEnv === 'production') {
    $requiredVariables = [
        'DB_HOST' => getenv('DB_HOST'),
        'DB_NAME' => getenv('DB_NAME'),
        'DB_USER' => getenv('DB_USER'),
        'DB_PASSWORD' => getenv('DB_PASSWORD'),
    ];

    foreach ($requiredVariables as $key => $value) {
        if ($value === false || $value === '') {
            throw new RuntimeException(
                "Missing required environment variable: {$key}"
            );
        }
    }
}

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $host,
    $port,
    $dbname
);

$pdo = new PDO(
    $dsn,
    $username,
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5
    ]
);
