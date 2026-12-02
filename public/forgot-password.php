<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND
| FORGOT PASSWORD
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';
require_once APP_ROOT . '/app/helpers/mailer.php';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$success = '';
$email = '';

function fp_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = strtolower(trim($_POST['email'] ?? ''));
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        empty($csrf) ||
        !hash_equals($_SESSION['csrf_token'], $csrf)
    ) {
        $error = 'Invalid form submission. Please try again.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    } else {

        // Same response whether the email exists or not.
        $success =
            'If an account exists with this email, ' .
            'a password reset link will be sent shortly.';

        try {

            $stmt = $pdo->prepare(
                'SELECT id, full_name, email
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );

            $stmt->execute([$email]);

            $user = $stmt->fetch();

            if ($user) {

                // Limit reset requests to 3 within 15 minutes.
                $limit = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM password_resets
                     WHERE user_id = ?
                     AND created_at >= NOW() - INTERVAL 15 MINUTE"
                );

                $limit->execute([$user['id']]);

                $requestCount = (int) $limit->fetchColumn();

                if ($requestCount < 3) {

                    // Generate a secure random token.
                    $token = bin2hex(random_bytes(32));

                    // Store only the token hash.
                    $tokenHash = hash('sha256', $token);

                    // Invalidate previous unused tokens.
                    $invalidate = $pdo->prepare(
                        'UPDATE password_resets
                         SET used_at = NOW()
                         WHERE user_id = ?
                         AND used_at IS NULL'
                    );

                    $invalidate->execute([$user['id']]);

                    // Save new token with 30-minute expiry.
                    $insert = $pdo->prepare(
                        'INSERT INTO password_resets
                         (user_id, token_hash, expires_at)
                         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
                    );

                    $insert->execute([
                        $user['id'],
                        $tokenHash
                    ]);

                    $resetLink =
                        APP_URL .
                        '/reset-password.php?token=' .
                        urlencode($token);

                    // Send reset email.
                    $sent = send_password_reset_email(
                        $user['email'],
                        $user['full_name'],
                        $resetLink
                    );

                    // Remove token if email delivery fails.
                    if (!$sent) {

                        $delete = $pdo->prepare(
                            'DELETE FROM password_resets
                             WHERE token_hash = ?'
                        );

                        $delete->execute([$tokenHash]);
                    }
                }
            }

        } catch (Throwable $e) {

            error_log(
                'Forgot password error: ' . $e->getMessage()
            );
        }

        // Clear email field after submission.
        $email = '';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | <?= fp_e(APP_NAME) ?></title>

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

        <h1>Forgot Password?</h1>

        <p class="auth-subtitle">
            Enter the email address linked to your account.
            We will send you a password reset link.
        </p>


        <?php if ($error): ?>

            <div class="error-message">
                <?= fp_e($error) ?>
            </div>

        <?php endif; ?>


        <?php if ($success): ?>

            <div class="success-message">
                <?= fp_e($success) ?>
            </div>

        <?php endif; ?>


        <?php if (!$success): ?>

            <form method="POST" action="forgot-password.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= fp_e($_SESSION['csrf_token']) ?>"
                >

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    value="<?= fp_e($email) ?>"
                    placeholder="Enter your registered email"
                    maxlength="150"
                    required
                >

                <button type="submit" class="auth-button">
                    Send Reset Link
                </button>

            </form>

        <?php endif; ?>


        <p class="auth-switch">

            Remember your password?

            <a href="login.php">Back to Login</a>

        </p>

    </div>

</main>

</body>
</html>
