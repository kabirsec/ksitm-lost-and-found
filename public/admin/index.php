<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND
| ADMIN DASHBOARD
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../../app/config/app.php';
require_once __DIR__ . '/../../app/config/database.php';

/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| AUTHENTICATION
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| ADMIN AUTHORIZATION
|--------------------------------------------------------------------------
*/

if (($_SESSION['user_role'] ?? '') !== 'admin') {
    ksitm_render_error_page(403);
    exit;
}

/*
|--------------------------------------------------------------------------
| ESCAPE OUTPUT
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| DASHBOARD STATISTICS
|--------------------------------------------------------------------------
*/

$stats = [];

// Total users
$stats['users'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
")->fetchColumn();

// Total reports excluding deleted reports
$stats['items'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE deleted_at IS NULL
")->fetchColumn();

// Lost reports
$stats['lost'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE item_type = 'lost'
    AND deleted_at IS NULL
")->fetchColumn();

// Found reports
$stats['found'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE item_type = 'found'
    AND deleted_at IS NULL
")->fetchColumn();

// Open reports
$stats['open'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE status = 'open'
    AND deleted_at IS NULL
")->fetchColumn();

// Matched reports
$stats['matched'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE status = 'matched'
    AND deleted_at IS NULL
")->fetchColumn();

// Returned reports
$stats['returned'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE status = 'returned'
    AND deleted_at IS NULL
")->fetchColumn();

// Active conversations
$stats['conversations'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM conversations
    WHERE status = 'active'
")->fetchColumn();

// Closed conversations
$stats['closed_conversations'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM conversations
    WHERE status = 'closed'
")->fetchColumn();

// Total messages
$stats['messages'] = (int) $pdo->query("
    SELECT COUNT(*)
    FROM messages
")->fetchColumn();

/*
|--------------------------------------------------------------------------
| RECENT REPORTS
|--------------------------------------------------------------------------
*/

$reportsStmt = $pdo->query("
    SELECT
        items.id,
        items.title,
        items.item_type,
        items.location,
        items.item_date,
        items.status,
        items.is_pinned,
        items.created_at,
        categories.name AS category_name,
        users.full_name
    FROM items
    INNER JOIN categories
        ON items.category_id = categories.id
    INNER JOIN users
        ON items.user_id = users.id
    WHERE items.deleted_at IS NULL
    ORDER BY items.created_at DESC
    LIMIT 10
");

$reports = $reportsStmt->fetchAll();

/*
|--------------------------------------------------------------------------
| RECENT CONVERSATIONS
|--------------------------------------------------------------------------
*/

$conversationsStmt = $pdo->query("
    SELECT
        conversations.id,
        conversations.item_id,
        conversations.status,
        conversations.last_message_at,
        items.title AS item_title,
        owner.full_name AS owner_name,
        participant.full_name AS participant_name,
        (
            SELECT messages.message
            FROM messages
            WHERE messages.conversation_id = conversations.id
            ORDER BY messages.created_at DESC, messages.id DESC
            LIMIT 1
        ) AS last_message
    FROM conversations
    INNER JOIN items
        ON conversations.item_id = items.id
    INNER JOIN users AS owner
        ON conversations.owner_id = owner.id
    INNER JOIN users AS participant
        ON conversations.participant_id = participant.id
    ORDER BY
        COALESCE(
            conversations.last_message_at,
            conversations.created_at
        ) DESC
    LIMIT 10
");

$conversations = $conversationsStmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | KSITM Lost and Found</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        body {
            background: #F5F7FA;
        }

        .admin-container {
            max-width: 1250px;
            margin: 35px auto;
            padding: 20px;
        }

        .admin-header {
            background: #102A72;
            color: #FFFFFF;
            padding: 28px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .admin-header h1 {
            margin-bottom: 8px;
        }

        .admin-header p {
            line-height: 1.7;
        }

        .admin-nav {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 18px;
            margin-top: 20px;
        }

        .admin-nav a {
            color: #FFFFFF;
            text-decoration: none;
            font-weight: bold;
        }

        .admin-nav a:hover {
            color: #F58220;
        }

        .logout-btn {
            background: #F58220;
            color: #FFFFFF;
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
        }

        .section-title {
            color: #102A72;
            margin: 30px 0 15px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #FFFFFF;
            padding: 22px;
            border-radius: 10px;
            border: 1px solid #E5E7EB;
        }

        .stat-card p {
            color: #555555;
            font-size: 14px;
        }

        .stat-card h2 {
            color: #F58220;
            font-size: 30px;
            margin: 9px 0 0;
        }

        .admin-section {
            background: #FFFFFF;
            padding: 22px;
            border-radius: 10px;
            border: 1px solid #E5E7EB;
            margin-bottom: 25px;
        }

        .admin-section h2 {
            color: #102A72;
            margin-bottom: 18px;
        }

        .admin-card {
            border: 1px solid #E5E7EB;
            border-radius: 8px;
            padding: 18px;
            margin-bottom: 15px;
        }

        .admin-card:last-child {
            margin-bottom: 0;
        }

        .admin-card h3 {
            color: #102A72;
            margin-bottom: 10px;
        }

        .admin-card p {
            line-height: 1.8;
            overflow-wrap: anywhere;
            color: #444444;
        }

        .report-badge {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            background: #FFF1E5;
            color: #D96F0B;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            background: #E8EDFF;
            color: #102A72;
            font-size: 12px;
            font-weight: bold;
        }

        .pinned-badge {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            background: #FFF1E5;
            color: #D96F0B;
            font-size: 12px;
            font-weight: bold;
        }

        .details-btn {
            display: inline-block;
            margin-top: 12px;
            background: #102A72;
            color: #FFFFFF;
            padding: 10px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
        }

        .details-btn:hover {
            background: #F58220;
        }

        .empty-message {
            background: #F5F7FA;
            padding: 22px;
            text-align: center;
            border-radius: 8px;
            color: #555555;
        }

        .admin-note {
            background: #FFF1E5;
            border-left: 4px solid #F58220;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 22px;
            line-height: 1.7;
        }

        .quick-links {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .quick-link {
            display: block;
            background: #F5F7FA;
            padding: 18px;
            border-radius: 8px;
            color: #102A72;
            text-decoration: none;
            font-weight: bold;
            border: 1px solid #E5E7EB;
        }

        .quick-link:hover {
            border-color: #F58220;
            color: #D96F0B;
        }

        .quick-link span {
            display: block;
            font-size: 13px;
            font-weight: normal;
            color: #666666;
            margin-top: 7px;
        }

        .admin-footer {
            text-align: center;
            color: #777777;
            font-size: 13px;
            padding: 20px 0;
        }

        @media (max-width: 600px) {

            .admin-container {
                margin: 15px auto;
                padding: 12px;
            }

            .admin-header {
                padding: 20px;
            }

            .admin-section {
                padding: 16px;
            }

            .admin-nav {
                gap: 12px;
            }

        }

    </style>

</head>

<body>

<div class="admin-container">

    <!-- ADMIN HEADER -->

    <header class="admin-header">

        <h1>KSITM Admin Dashboard</h1>

        <p>
            Welcome,
            <?= e($_SESSION['user_name'] ?? 'Administrator') ?>.
        </p>

        <p>
            Monitor platform activities, reports, users and conversations.
        </p>

        <nav class="admin-nav">

            <a href="../index.php">Homepage</a>

            <a href="../dashboard.php">Student Dashboard</a>

            <a href="../items.php">Browse Reports</a>

            <a href="users.php">User Management</a>

            <form action="../logout.php" method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <button type="submit" class="logout-btn">
                    Logout
                </button>

            </form>

        </nav>

    </header>

    <!-- ADMIN NOTICE -->

    <div class="admin-note">

        <strong>Platform workflow:</strong>

        Reports are published directly by users.
        Lost and found reporters communicate with each other
        through the platform's private messaging system.
        Admin approval is not required for reports or item returns.

    </div>

    <!-- USER AND REPORT STATISTICS -->

    <h2 class="section-title">Platform Overview</h2>

    <div class="stats-grid">

        <div class="stat-card">
            <p>Total Users</p>
            <h2><?= $stats['users'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Reports</p>
            <h2><?= $stats['items'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Lost Reports</p>
            <h2><?= $stats['lost'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Found Reports</p>
            <h2><?= $stats['found'] ?></h2>
        </div>

    </div>

    <!-- REPORT STATUS STATISTICS -->

    <h2 class="section-title">Report Status</h2>

    <div class="stats-grid">

        <div class="stat-card">
            <p>Open Reports</p>
            <h2><?= $stats['open'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Matched Reports</p>
            <h2><?= $stats['matched'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Returned Items</p>
            <h2><?= $stats['returned'] ?></h2>
        </div>

    </div>

    <!-- COMMUNICATION STATISTICS -->

    <h2 class="section-title">Communication Overview</h2>

    <div class="stats-grid">

        <div class="stat-card">
            <p>Active Conversations</p>
            <h2><?= $stats['conversations'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Closed Conversations</p>
            <h2><?= $stats['closed_conversations'] ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Messages</p>
            <h2><?= $stats['messages'] ?></h2>
        </div>

    </div>

    <!-- QUICK LINKS -->

    <section class="admin-section">

        <h2>Quick Actions</h2>

        <div class="quick-links">

            <a href="users.php" class="quick-link">
                User Management
                <span>View and manage registered accounts</span>
            </a>

            <a href="../items.php" class="quick-link">
                Browse Reports
                <span>View all public lost and found reports</span>
            </a>

            <a href="../dashboard.php" class="quick-link">
                Student Dashboard
                <span>Open the main application dashboard</span>
            </a>

            <a href="../inbox.php" class="quick-link">
                Inbox
                <span>Open your own platform messages</span>
            </a>

        </div>

    </section>

    <!-- RECENT REPORTS -->

    <section class="admin-section">

        <h2>Recent Reports</h2>

        <?php if (empty($reports)): ?>

            <div class="empty-message">
                No reports have been submitted yet.
            </div>

        <?php else: ?>

            <?php foreach ($reports as $report): ?>

                <article class="admin-card">

                    <span class="report-badge">
                        <?= strtoupper(e($report['item_type'])) ?> ITEM
                    </span>

                    <?php if (!empty($report['is_pinned'])): ?>
                        <span class="pinned-badge">
                            PINNED
                        </span>
                    <?php endif; ?>

                    <h3><?= e($report['title']) ?></h3>

                    <p>
                        <strong>Category:</strong>
                        <?= e($report['category_name']) ?>
                    </p>

                    <p>
                        <strong>Reported by:</strong>
                        <?= e($report['full_name']) ?>
                    </p>

                    <p>
                        <strong>Location:</strong>
                        <?= e($report['location']) ?>
                    </p>

                    <p>
                        <strong>Item date:</strong>
                        <?= e($report['item_date']) ?>
                    </p>

                    <p>
                        <strong>Status:</strong>

                        <span class="status-badge">
                            <?= ucfirst(e($report['status'])) ?>
                        </span>
                    </p>

                    <p>
                        <strong>Submitted:</strong>
                        <?= e($report['created_at']) ?>
                    </p>

                    <a
                        href="../item-details.php?id=<?= (int) $report['id'] ?>"
                        class="details-btn"
                    >
                        View Report
                    </a>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <!-- RECENT CONVERSATIONS -->

    <section class="admin-section">

        <h2>Recent Conversations</h2>

        <?php if (empty($conversations)): ?>

            <div class="empty-message">
                No conversations have been started yet.
            </div>

        <?php else: ?>

            <?php foreach ($conversations as $conversation): ?>

                <article class="admin-card">

                    <h3><?= e($conversation['item_title']) ?></h3>

                    <p>
                        <strong>Report owner:</strong>
                        <?= e($conversation['owner_name']) ?>
                    </p>

                    <p>
                        <strong>Participant:</strong>
                        <?= e($conversation['participant_name']) ?>
                    </p>

                    <p>
                        <strong>Conversation status:</strong>

                        <span class="status-badge">
                            <?= ucfirst(e($conversation['status'])) ?>
                        </span>
                    </p>

                    <p>
                        <strong>Last message:</strong><br>

                        <?= $conversation['last_message'] !== null
                            ? nl2br(e($conversation['last_message']))
                            : 'No messages yet.' ?>
                    </p>

                    <p>
                        <strong>Last activity:</strong>
                        <?= e(
                            $conversation['last_message_at']
                            ?? 'Not available'
                        ) ?>
                    </p>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <!-- FOOTER -->

    <footer class="admin-footer">

        <p>
            KSITM Lost and Found Administration
        </p>

        <p>
            Katsina State Institute of Technology and Management
        </p>

    </footer>

</div>

</body>
</html>
