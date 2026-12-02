<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSTIM LOST AND FOUND - ADMIN USER MANAGEMENT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/config/database.php';

// Start session safely
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Authentication check
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

// Admin authorization check
if (($_SESSION['user_role'] ?? '') !== 'admin') {
    ksitm_render_error_page(403);
    exit;
}

// Escape output
if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';
$users = [];

$totalUsers = 0;
$activeUsers = 0;
$inactiveUsers = 0;

// Search
$search = trim($_GET['search'] ?? '');

try {

    /*
    |--------------------------------------------------------------------------
    | ACTIVATE / DEACTIVATE STUDENT
    |--------------------------------------------------------------------------
    */

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_token'], $token)
        ) {
            $error = 'Invalid security token. Please try again.';

        } else {

            $userId = filter_var(
                $_POST['user_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $action = $_POST['action'] ?? '';

            if ($userId === false || $userId === null || $userId <= 0) {

                $error = 'Invalid user selected.';

            } elseif ($userId === (int) $_SESSION['user_id']) {

                $error = 'You cannot deactivate your own account.';

            } elseif (!in_array($action, ['activate', 'deactivate'], true)) {

                $error = 'Invalid action.';

            } else {

                $newStatus = $action === 'activate'
                    ? 'active'
                    : 'inactive';

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET status = ?
                    WHERE id = ?
                    AND role = 'student'
                ");

                $stmt->execute([
                    $newStatus,
                    $userId
                ]);

                if ($stmt->rowCount() > 0) {

                    $message = $action === 'activate'
                        ? 'Student account activated successfully.'
                        : 'Student account deactivated successfully.';

                } else {

                    // Check whether the account already has this status
                    $check = $pdo->prepare("
                        SELECT id, status
                        FROM users
                        WHERE id = ?
                        AND role = 'student'
                        LIMIT 1
                    ");

                    $check->execute([$userId]);
                    $student = $check->fetch();

                    if ($student && $student['status'] === $newStatus) {

                        $message = $action === 'activate'
                            ? 'Student account is already active.'
                            : 'Student account is already inactive.';

                    } else {

                        $error = 'User not found, or this account is not a student.';

                    }
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FETCH USERS
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            id,
            full_name,
            email,
            phone,
            role,
            status,
            created_at
        FROM users
    ";

    $params = [];

    if ($search !== '') {

        $sql .= "
            WHERE full_name LIKE ?
            OR email LIKE ?
        ";

        $params[] = "%{$search}%";
        $params[] = "%{$search}%";
    }

    $sql .= " ORDER BY created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $users = $stmt->fetchAll();

    /*
    |--------------------------------------------------------------------------
    | USER STATISTICS
    |--------------------------------------------------------------------------
    */

    $totalUsers = (int) $pdo
        ->query("SELECT COUNT(*) FROM users")
        ->fetchColumn();

    $activeUsers = (int) $pdo
        ->query("
            SELECT COUNT(*)
            FROM users
            WHERE status = 'active'
        ")
        ->fetchColumn();

    $inactiveUsers = (int) $pdo
        ->query("
            SELECT COUNT(*)
            FROM users
            WHERE status = 'inactive'
        ")
        ->fetchColumn();

} catch (PDOException $exception) {

    ksitm_log_error(
        'Admin user management database error: ' .
        $exception->getMessage()
    );

    $error = 'A database error occurred. Please try again later.';

} catch (Throwable $exception) {

    ksitm_log_error(
        'Admin user management error: ' .
        $exception->getMessage()
    );

    $error = 'An unexpected error occurred. Please try again later.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>User Management | KSTIM Lost and Found</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #F5F7FA;
    color: #111;
}

header {
    background: #102A72;
    color: white;
    padding: 20px;
}

.header-inner {
    max-width: 1100px;
    margin: auto;
}

header h2 {
    margin-bottom: 6px;
}

header p {
    font-size: 14px;
    opacity: .9;
}

.container {
    max-width: 1100px;
    margin: 25px auto;
    padding: 0 15px;
}

.back-link {
    display: inline-block;
    margin-bottom: 20px;
    color: #102A72;
    text-decoration: none;
    font-weight: bold;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    border-left: 5px solid #F58220;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.stat-card h3 {
    font-size: 25px;
    color: #102A72;
    margin-bottom: 5px;
}

.stat-card p {
    color: #555;
    font-size: 14px;
}

.panel {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.panel h3 {
    color: #102A72;
    margin-bottom: 15px;
}

.search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.search-form input {
    flex: 1;
    min-width: 0;
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 6px;
    font-size: 15px;
}

button {
    border: none;
    cursor: pointer;
    border-radius: 5px;
    padding: 10px 14px;
    font-weight: bold;
}

.search-btn {
    background: #102A72;
    color: white;
}

.clear-btn {
    background: #eee;
    color: #111;
    text-decoration: none;
    padding: 10px 14px;
    border-radius: 5px;
}

.alert {
    padding: 13px;
    border-radius: 6px;
    margin-bottom: 15px;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th, td {
    padding: 13px 10px;
    text-align: left;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

th {
    background: #102A72;
    color: white;
}

.role, .status {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.role-admin {
    background: #dbeafe;
    color: #1e40af;
}

.role-student {
    background: #fef3c7;
    color: #92400e;
}

.status-active {
    background: #dcfce7;
    color: #166534;
}

.status-inactive {
    background: #fee2e2;
    color: #991b1b;
}

.activate {
    background: #15803d;
    color: white;
}

.deactivate {
    background: #dc2626;
    color: white;
}

.protected {
    color: #777;
    font-size: 12px;
}

.empty {
    text-align: center;
    padding: 25px;
    color: #666;
}

footer {
    text-align: center;
    padding: 25px;
    color: #666;
    font-size: 13px;
}

@media(max-width: 600px) {

    .stats {
        grid-template-columns: 1fr;
    }

    .search-form {
        flex-wrap: wrap;
    }

    .search-form input {
        flex-basis: 100%;
    }
}

</style>

</head>

<body>

<header>

    <div class="header-inner">

        <h2>KSTIM Lost and Found</h2>

        <p>Admin User Management</p>

    </div>

</header>

<div class="container">

    <a href="index.php" class="back-link">
        ← Back to Admin Dashboard
    </a>

    <div class="stats">

        <div class="stat-card">

            <h3><?= $totalUsers ?></h3>

            <p>Total Users</p>

        </div>

        <div class="stat-card">

            <h3><?= $activeUsers ?></h3>

            <p>Active Users</p>

        </div>

        <div class="stat-card">

            <h3><?= $inactiveUsers ?></h3>

            <p>Inactive Users</p>

        </div>

    </div>

    <div class="panel">

        <h3>Manage Registered Users</h3>

        <?php if ($message): ?>

            <div class="alert success">
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="alert error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <form method="GET" class="search-form">

            <input
                type="search"
                name="search"
                placeholder="Search by name or email..."
                value="<?= e($search) ?>"
            >

            <button type="submit" class="search-btn">
                Search
            </button>

            <a href="users.php" class="clear-btn">
                Clear
            </a>

        </form>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($users) > 0): ?>

                    <?php foreach ($users as $user): ?>

                        <tr>

                            <td>
                                <?= (int) $user['id'] ?>
                            </td>

                            <td>
                                <?= e($user['full_name']) ?>
                            </td>

                            <td>
                                <?= e($user['email']) ?>
                            </td>

                            <td>
                                <?= e($user['phone']) ?>
                            </td>

                            <td>

                                <span class="role role-<?= e($user['role']) ?>">
                                    <?= e(ucfirst($user['role'])) ?>
                                </span>

                            </td>

                            <td>

                                <span class="status status-<?= e($user['status']) ?>">
                                    <?= e(ucfirst($user['status'])) ?>
                                </span>

                            </td>

                            <td>

                                <?php if ($user['role'] === 'admin'): ?>

                                    <span class="protected">
                                        Protected Admin
                                    </span>

                                <?php elseif ((int) $user['id'] === (int) $_SESSION['user_id']): ?>

                                    <span class="protected">
                                        Your Account
                                    </span>

                                <?php elseif ($user['status'] === 'active'): ?>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Are you sure you want to deactivate this student?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int) $user['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="deactivate"
                                        >

                                        <button
                                            type="submit"
                                            class="deactivate"
                                        >
                                            Deactivate
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Activate this student account?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="user_id"
                                            value="<?= (int) $user['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="activate"
                                        >

                                        <button
                                            type="submit"
                                            class="activate"
                                        >
                                            Activate
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="7" class="empty">
                            No users found.
                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<footer>
    KSTIM Lost and Found — Lost Today, Found Tomorrow.
</footer>

</body>

</html>
