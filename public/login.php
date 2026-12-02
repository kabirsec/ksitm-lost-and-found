<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

// Redirect logged-in users
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$email = '';

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        empty($csrf) ||
        !hash_equals($_SESSION['csrf_token'], $csrf)
    ) {

        $error = 'Invalid form submission. Please try again.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    } elseif ($password === '') {

        $error = 'Please enter your password.';

    } else {

        $stmt = $pdo->prepare(
            "SELECT id, full_name, email, password, role, status
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {

            if ($user['status'] !== 'active') {

                $error = 'Your account has been deactivated. Please contact the administrator.';

            } else {

                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: dashboard.php');
                exit;
            }

        } else {

            $error = 'Incorrect email or password.';
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | <?= e(APP_NAME) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">

</head>

<body>

<header class="navbar">

    <a href="index.php" class="brand">

        <img src="assets/images/ksitm-logo.svg" alt="KSITM Logo">

        <span>KSITM <strong>Lost &amp; Found</strong></span>

    </a>

    <a href="index.php" class="login-btn">Home</a>

</header>

<main class="auth-container">

    <div class="auth-card">

        <div class="auth-logo">

            <img src="assets/images/ksitm-logo.svg" alt="KSITM Logo">

        </div>

        <h1>Welcome Back</h1>

        <p class="auth-subtitle">
            Login to your KSITM Lost and Found account.
        </p>

        <?php if ($error): ?>

            <div class="error-message">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <label>Email Address</label>

            <input
                type="email"
                name="email"
                value="<?= e($email) ?>"
                placeholder="Enter your email"
                required
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Enter your password"
                required
            >

            <p style="text-align:right; margin: -5px 0 18px;">
                <a href="forgot-password.php"
                   style="color:#f97316; font-size:14px; font-weight:600; text-decoration:none;">
                    Forgot Password?
                </a>
            </p>

            <button type="submit" class="auth-button">
                Login
            </button>

        </form>

        <p class="auth-switch">
            Don't have an account?
            <a href="register.php">Create Account</a>
        </p>

    </div>

</main>

</body>
</html>
