<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND
| RESET PASSWORD
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

/*
|--------------------------------------------------------------------------
| SECURITY HEADERS
|--------------------------------------------------------------------------
*/

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function rp_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

$error = '';
$success = '';

$validToken = false;
$resetId = null;
$userId = null;
$tokenHash = '';

if (preg_match('/^[a-f0-9]{64}$/', $token)) {

    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare(
        "SELECT id, user_id
         FROM password_resets
         WHERE token_hash = ?
         AND used_at IS NULL
         AND expires_at > NOW()
         LIMIT 1"
    );

    $stmt->execute([$tokenHash]);

    $reset = $stmt->fetch();

    if ($reset) {
        $validToken = true;
        $resetId = (int) $reset['id'];
        $userId = (int) $reset['user_id'];
    }
}

/*
|--------------------------------------------------------------------------
| PROCESS PASSWORD RESET
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf = $_POST['csrf_token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (
        empty($csrf) ||
        !hash_equals($_SESSION['csrf_token'], $csrf)
    ) {
        $error = 'Invalid form submission. Please try again.';

    } elseif (!$validToken) {

        $error = 'This password reset link is invalid or has expired.';

    } elseif (strlen($password) < 8) {

        $error = 'Password must contain at least 8 characters.';

    } elseif ($password !== $confirmPassword) {

        $error = 'Passwords do not match.';

    } else {

        try {

            $pdo->beginTransaction();

            // Lock and verify token again.
            $lock = $pdo->prepare(
                "SELECT id, user_id
                 FROM password_resets
                 WHERE id = ?
                 AND token_hash = ?
                 AND used_at IS NULL
                 AND expires_at > NOW()
                 FOR UPDATE"
            );

            $lock->execute([
                $resetId,
                $tokenHash
            ]);

            $currentReset = $lock->fetch();

            if (!$currentReset) {

                $pdo->rollBack();

                $error =
                    'This password reset link is invalid or has expired.';

            } else {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                if ($hashedPassword === false) {
                    throw new RuntimeException(
                        'Password hashing failed.'
                    );
                }

                $update = $pdo->prepare(
                    'UPDATE users
                     SET password = ?
                     WHERE id = ?'
                );

                $update->execute([
                    $hashedPassword,
                    (int) $currentReset['user_id']
                ]);

                if ($update->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Password update failed.'
                    );
                }

                // Invalidate every unused reset token for this account.
                $invalidate = $pdo->prepare(
                    'UPDATE password_resets
                     SET used_at = NOW()
                     WHERE user_id = ?
                     AND used_at IS NULL'
                );

                $invalidate->execute([
                    (int) $currentReset['user_id']
                ]);

                $pdo->commit();

                // Regenerate the current browser session ID.
                session_regenerate_id(true);

                $success =
                    'Your password has been reset successfully. ' .
                    'You can now log in with your new password.';

                $validToken = false;

                // Rotate CSRF token.
                $_SESSION['csrf_token'] =
                    bin2hex(random_bytes(32));
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Reset password error: ' . $e->getMessage()
            );

            $error =
                'Something went wrong. Please try again.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reset Password | <?= rp_e(APP_NAME) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">

</head>

<body>

<header class="navbar">

    <a href="index.php" class="brand">

        <img src="assets/images/ksitm-logo.svg"
             alt="KSITM Logo">

        <span>
            KSITM <strong>Lost &amp; Found</strong>
        </span>

    </a>

    <a href="login.php" class="login-btn">
        Login
    </a>

</header>

<main class="auth-container">

    <div class="auth-card">

        <div class="auth-logo">

            <img src="assets/images/ksitm-logo.svg"
                 alt="KSITM Logo">

        </div>

        <h1>Reset Password</h1>

        <p class="auth-subtitle">
            Create a new password for your account.
        </p>

        <?php if ($error): ?>

            <div class="error-message">
                <?= rp_e($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($success): ?>

            <div class="success-message">
                <?= rp_e($success) ?>
            </div>

            <p class="auth-switch">
                <a href="login.php">Login to your account</a>
            </p>

        <?php elseif ($validToken): ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= rp_e($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="token"
                    value="<?= rp_e($token) ?>"
                >

                <label>New Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Minimum 8 characters"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <label>Confirm New Password</label>

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Enter password again"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button type="submit" class="auth-button">
                    Reset Password
                </button>

            </form>

        <?php else: ?>

            <div class="error-message">
                This password reset link is invalid or has expired.
            </div>

            <p class="auth-switch">
                <a href="forgot-password.php">
                    Request a new reset link
                </a>
            </p>

        <?php endif; ?>

    </div>

</main>

</body>
</html>
