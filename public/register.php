<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$full_name = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    // CSRF validation
    if (
        empty($csrf) ||
        !hash_equals($_SESSION['csrf_token'], $csrf)
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    // Full name validation
    if (strlen($full_name) < 3) {
        $errors[] = 'Full name must contain at least 3 characters.';
    }

    // Email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    // Password validation
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }

    // Phone validation
    if (strlen($phone) > 20) {
        $errors[] = 'Phone number is too long.';
    }

    // Create account
    if (empty($errors)) {

        $check = $pdo->prepare(
            'SELECT id FROM users WHERE email = ? LIMIT 1'
        );

        $check->execute([$email]);

        if ($check->fetch()) {

            $errors[] = 'This email is already registered.';

        } else {

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $insert = $pdo->prepare(
                'INSERT INTO users
                (full_name, email, phone, password)
                VALUES (?, ?, ?, ?)'
            );

            $insert->execute([
                $full_name,
                $email,
                $phone ?: null,
                $hashedPassword
            ]);

            // Save success message for login page
            $_SESSION['registration_success'] =
                'Account created successfully! Please log in.';

            // Regenerate CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            // Redirect to login
            header('Location: login.php');
            exit;
        }
    }
}

function e($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Create Account | <?= e(APP_NAME) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">

</head>

<body>

<header class="navbar">

    <a href="index.php" class="brand">

        <img src="assets/images/ksitm-logo.svg"
             alt="KSTIM Logo">

        <span>
            KSITM <strong>Lost &amp; Found</strong>
        </span>

    </a>

    <a href="index.php" class="login-btn">
        Home
    </a>

</header>


<main class="auth-container">

    <div class="auth-card">

        <div class="auth-logo">

            <img src="assets/images/ksitm-logo.svg"
                 alt="KSTIM Logo">

        </div>

        <h1>Create Your Account</h1>

        <p class="auth-subtitle">
            Join the KSITM Lost and Found community.
        </p>


        <?php if (!empty($errors)): ?>

            <div class="error-message">

                <?php foreach ($errors as $error): ?>

                    <p><?= e($error) ?></p>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>


        <form method="POST" action="register.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <label>Full Name</label>

            <input
                type="text"
                name="full_name"
                value="<?= e($full_name) ?>"
                placeholder="Enter your full name"
                maxlength="100"
                required
            >


            <label>Email Address</label>

            <input
                type="email"
                name="email"
                value="<?= e($email) ?>"
                placeholder="Enter your email"
                maxlength="150"
                required
            >


            <label>Phone Number</label>

            <input
                type="tel"
                name="phone"
                value="<?= e($phone) ?>"
                placeholder="Enter your phone number"
                maxlength="20"
            >


            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Minimum 8 characters"
                required
            >


            <label>Confirm Password</label>

            <input
                type="password"
                name="confirm_password"
                placeholder="Enter password again"
                required
            >


            <button type="submit" class="auth-button">
                Create Account
            </button>

        </form>


        <p class="auth-switch">

            Already have an account?

            <a href="login.php">Login</a>

        </p>

    </div>

</main>

</body>
</html>
