<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSTIM LOST AND FOUND
| AUTHENTICATION MIDDLEWARE
|--------------------------------------------------------------------------
|
| Protects pages that require an authenticated user.
|
*/

require_once __DIR__ . '/../config/app.php';

/*
|--------------------------------------------------------------------------
| START SESSION
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| CHECK USER AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['user_id'])) {

    $currentPage = basename(
        $_SERVER['PHP_SELF'] ?? 'dashboard.php'
    );

    $allowedReturnPages = [
        'dashboard.php',
        'my-reports.php',
        'report-item.php'
    ];

    $redirectUrl = 'login.php';

    if (in_array($currentPage, $allowedReturnPages, true)) {
        $redirectUrl .= '?redirect=' . urlencode($currentPage);
    }

    header('Location: ' . $redirectUrl);
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDATE USER ID
|--------------------------------------------------------------------------
*/

if (
    !filter_var(
        $_SESSION['user_id'],
        FILTER_VALIDATE_INT
    ) ||
    (int) $_SESSION['user_id'] < 1
) {

    // Clear invalid authentication session data
    unset(
        $_SESSION['user_id'],
        $_SESSION['user_role'],
        $_SESSION['user_name'],
        $_SESSION['user_email'],
        $_SESSION['csrf_token']
    );

    // Regenerate session ID
    session_regenerate_id(true);

    // Display forbidden error page
    ksitm_render_error_page(403);
    exit;
}
