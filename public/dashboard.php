<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND - STUDENT DASHBOARD
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/database.php';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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

// Format status labels
if (!function_exists('statusLabel')) {
    function statusLabel($status): string
    {
        return ucfirst(
            str_replace('_', ' ', (string) $status)
        );
    }
}

$userId = (int) $_SESSION['user_id'];
$name = $_SESSION['user_name'] ?? 'Student';
$role = $_SESSION['user_role'] ?? 'student';

$totalReports = 0;
$openReports = 0;
$matchedReports = 0;
$returnedReports = 0;
$unreadMessages = 0;

$recentReports = [];
$dashboardError = '';

try {

    /*
    |--------------------------------------------------------------------------
    | USER REPORT STATISTICS
    |--------------------------------------------------------------------------
    */

    $statsStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_reports,

            SUM(
                CASE
                    WHEN status = 'open'
                    THEN 1 ELSE 0
                END
            ) AS open_reports,

            SUM(
                CASE
                    WHEN status = 'matched'
                    THEN 1 ELSE 0
                END
            ) AS matched_reports,

            SUM(
                CASE
                    WHEN status = 'returned'
                    THEN 1 ELSE 0
                END
            ) AS returned_reports

        FROM items

        WHERE user_id = ?
        AND deleted_at IS NULL
    ");

    $statsStmt->execute([$userId]);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $totalReports = (int) ($stats['total_reports'] ?? 0);
    $openReports = (int) ($stats['open_reports'] ?? 0);
    $matchedReports = (int) ($stats['matched_reports'] ?? 0);
    $returnedReports = (int) ($stats['returned_reports'] ?? 0);


    /*
    |--------------------------------------------------------------------------
    | UNREAD MESSAGE COUNT
    |--------------------------------------------------------------------------
    */

    $unreadStmt = $pdo->prepare("
        SELECT COUNT(*)

        FROM messages

        INNER JOIN conversations
            ON messages.conversation_id = conversations.id

        WHERE (
            conversations.owner_id = ?
            OR conversations.participant_id = ?
        )

        AND messages.sender_id != ?
        AND messages.read_at IS NULL
        AND conversations.status = 'active'
    ");

    $unreadStmt->execute([
        $userId,
        $userId,
        $userId
    ]);

    $unreadMessages = (int) $unreadStmt->fetchColumn();


    /*
    |--------------------------------------------------------------------------
    | RECENT REPORTS
    |--------------------------------------------------------------------------
    */

    $recentStmt = $pdo->prepare("
        SELECT
            items.id,
            items.title,
            items.item_type,
            items.location,
            items.item_date,
            items.status,
            categories.name AS category_name

        FROM items

        LEFT JOIN categories
            ON items.category_id = categories.id

        WHERE items.user_id = ?
        AND items.deleted_at IS NULL
        AND items.archived_at IS NULL

        ORDER BY items.created_at DESC

        LIMIT 5
    ");

    $recentStmt->execute([$userId]);

    $recentReports = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {

    ksitm_log_error(
        'Student dashboard database error: ' .
        $exception->getMessage()
    );

    $dashboardError = 'Unable to load your dashboard information. Please try again later.';

} catch (Throwable $exception) {

    ksitm_log_error(
        'Student dashboard error: ' .
        $exception->getMessage()
    );

    $dashboardError = 'An unexpected error occurred. Please try again later.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#102A72">

    <title>Dashboard | <?= e(APP_NAME) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">

    <script src="https://unpkg.com/lucide@latest"></script>

    <style>

        :root {
            --orange: #F58220;
            --orange-dark: #D96F0B;
            --navy: #102A72;
            --navy-light: #1D438F;
            --white: #FFFFFF;
            --black: #111111;
            --background: #F5F7FA;
            --border: #E5E7EB;
            --muted: #6B7280;
            --green: #15803D;
            --red: #DC2626;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--black);
            font-family: Arial, Helvetica, sans-serif;
        }

        a {
            text-decoration: none;
        }

        button,
        input {
            font: inherit;
        }

        .icon {
            width: 21px;
            height: 21px;
            stroke-width: 2;
            flex-shrink: 0;
        }

        .icon-small {
            width: 16px;
            height: 16px;
        }

        .icon-large {
            width: 25px;
            height: 25px;
        }

        /* NAVIGATION */

        .dashboard-navbar {
            background: var(--white);
            min-height: 76px;
            padding: 12px 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            border-bottom: 1px solid var(--border);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--navy);
            font-size: 17px;
            font-weight: bold;
        }

        .brand img {
            width: 45px;
            height: 45px;
            object-fit: contain;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-link {
            color: var(--navy);
            font-weight: bold;
            padding: 10px 12px;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            position: relative;
        }

        .nav-link:hover {
            background: #F1F4FA;
        }

        .nav-count {
            background: var(--orange);
            color: white;
            border-radius: 20px;
            padding: 3px 7px;
            font-size: 10px;
            min-width: 19px;
            text-align: center;
        }

        .logout-form {
            margin: 0;
        }

        .logout-btn {
            background: var(--navy);
            color: var(--white);
            border: none;
            padding: 11px 17px;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn:hover {
            background: var(--orange);
        }

        /* MAIN CONTAINER */

        .dashboard-container {
            max-width: 1250px;
            width: 92%;
            margin: 35px auto;
        }

        /* WELCOME */

        .welcome-section {
            background: linear-gradient(
                120deg,
                var(--navy),
                var(--navy-light)
            );
            color: var(--white);
            padding: 35px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            overflow: hidden;
        }

        .welcome-text .eyebrow {
            color: #FFD2A8;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 1.5px;
        }

        .welcome-text h1 {
            font-size: clamp(25px, 4vw, 36px);
            margin: 12px 0;
        }

        .welcome-text p {
            color: #E5EAF5;
            line-height: 1.7;
            max-width: 600px;
            margin: 0;
        }

        .welcome-badge {
            background: rgba(255,255,255,.12);
            border: 1px solid rgba(255,255,255,.25);
            padding: 17px 22px;
            border-radius: 12px;
            text-align: center;
            min-width: 130px;
        }

        .welcome-badge strong {
            display: block;
            font-size: 18px;
            margin-bottom: 5px;
            text-transform: capitalize;
        }

        .welcome-badge span {
            font-size: 12px;
            color: #E5EAF5;
            text-transform: uppercase;
        }

        /* ERROR */

        .dashboard-alert {
            background: #FEE2E2;
            color: #991B1B;
            border: 1px solid #FECACA;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            line-height: 1.5;
        }

        /* SECTION HEADINGS */

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin: 35px 0 18px;
        }

        .section-heading h2 {
            color: var(--navy);
            font-size: 21px;
            margin: 0;
        }

        .section-heading p {
            color: var(--muted);
            margin: 7px 0 0;
            font-size: 14px;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }

        .stat-card {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,.03);
        }

        .stat-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }

        .stat-label {
            color: var(--muted);
            font-size: 13px;
            font-weight: bold;
        }

        .stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #FFF1E5;
            color: var(--orange-dark);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stat-number {
            color: var(--navy);
            font-size: 30px;
            font-weight: bold;
            margin-top: 17px;
        }

        .stat-description {
            color: var(--muted);
            font-size: 12px;
            margin-top: 5px;
        }

        /* QUICK ACTIONS */

        .actions-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }

        .action-card {
            background: var(--white);
            padding: 23px;
            border: 1px solid var(--border);
            border-radius: 12px;
            transition: .2s ease;
            display: block;
            position: relative;
        }

        .action-card:hover {
            transform: translateY(-4px);
            border-color: var(--orange);
            box-shadow: 0 7px 20px rgba(0,0,0,.06);
        }

        .action-icon {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #FFF1E5;
            color: var(--orange-dark);
            margin-bottom: 15px;
        }

        .action-card h3 {
            color: var(--navy);
            margin: 0 0 8px;
            font-size: 17px;
        }

        .action-card p {
            color: var(--muted);
            line-height: 1.6;
            font-size: 13px;
            margin: 0;
        }

        .action-arrow {
            color: var(--orange-dark);
            font-weight: bold;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 15px;
            font-size: 13px;
        }

        .action-count {
            position: absolute;
            top: 15px;
            right: 15px;
            background: var(--orange);
            color: white;
            border-radius: 20px;
            padding: 4px 8px;
            font-size: 11px;
            font-weight: bold;
        }

        /* RECENT REPORTS */

        .reports-panel {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .reports-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .reports-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }

        .reports-table th,
        .reports-table td {
            padding: 16px;
            text-align: left;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
        }

        .reports-table th {
            background: #F8FAFC;
            color: var(--navy);
            font-weight: bold;
        }

        .reports-table td {
            color: #444;
        }

        .reports-table tr:last-child td {
            border-bottom: none;
        }

        .type-badge,
        .status-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .type-lost {
            background: #FEE2E2;
            color: #B91C1C;
        }

        .type-found {
            background: #DCFCE7;
            color: #15803D;
        }

        .status-open {
            background: #FEF3C7;
            color: #92400E;
        }

        .status-matched {
            background: #E0E7FF;
            color: #3730A3;
        }

        .status-returned {
            background: #DCFCE7;
            color: #15803D;
        }

        .status-closed {
            background: #E5E7EB;
            color: #374151;
        }

        .view-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: var(--navy);
            font-weight: bold;
        }

        .view-btn:hover {
            color: var(--orange-dark);
        }

        /* EMPTY REPORTS */

        .empty-reports {
            padding: 40px 20px;
            text-align: center;
        }

        .empty-icon {
            width: 55px;
            height: 55px;
            border-radius: 14px;
            background: #FFF1E5;
            color: var(--orange-dark);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
        }

        .empty-reports h3 {
            color: var(--navy);
            margin-bottom: 8px;
        }

        .empty-reports p {
            color: var(--muted);
            font-size: 14px;
        }

        .empty-reports a {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
            padding: 11px 18px;
            background: var(--orange);
            color: white;
            border-radius: 7px;
            font-weight: bold;
        }

        /* FOOTER */

        .dashboard-footer {
            text-align: center;
            color: var(--muted);
            font-size: 12px;
            padding: 30px 15px;
            margin-top: 40px;
        }

        .dashboard-footer p {
            margin: 6px 0;
        }

        /* TABLET */

        @media (max-width: 1000px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .actions-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        /* MOBILE */

        @media (max-width: 600px) {

            .dashboard-navbar {
                padding: 12px 4%;
                min-height: 65px;
                flex-wrap: wrap;
            }

            .brand {
                font-size: 14px;
            }

            .brand img {
                width: 36px;
                height: 36px;
            }

            .nav-right {
                gap: 3px;
                flex-wrap: wrap;
            }

            .nav-link {
                font-size: 11px;
                padding: 7px;
                gap: 4px;
            }

            .nav-link .icon {
                width: 15px;
                height: 15px;
            }

            .logout-btn {
                padding: 8px;
                font-size: 11px;
                gap: 4px;
            }

            .logout-btn .icon {
                width: 15px;
                height: 15px;
            }

            .dashboard-container {
                width: 92%;
                margin: 22px auto;
            }

            .welcome-section {
                padding: 23px 19px;
                flex-direction: column;
                align-items: flex-start;
            }

            .welcome-text h1 {
                font-size: 26px;
            }

            .welcome-badge {
                min-width: 0;
                width: 100%;
                text-align: left;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 11px;
            }

            .stat-card {
                padding: 15px;
            }

            .stat-label {
                font-size: 11px;
            }

            .stat-icon {
                width: 34px;
                height: 34px;
            }

            .stat-icon .icon {
                width: 19px;
                height: 19px;
            }

            .stat-number {
                font-size: 25px;
            }

            .actions-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .action-card {
                padding: 18px;
            }

            .section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .section-heading h2 {
                font-size: 19px;
            }
        }

        @media (max-width: 360px) {

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .brand {
                font-size: 12px;
            }
        }

    </style>

</head>

<body>

<!-- NAVIGATION -->

<header class="dashboard-navbar">

    <a href="index.php" class="brand">

        <img
            src="assets/images/ksitm-logo.svg"
            alt="KSITM Logo"
        >

        <span>
            KSITM <strong>Lost &amp; Found</strong>
        </span>

    </a>

    <nav class="nav-right">

        <?php if ($role === 'admin'): ?>

            <a href="admin/index.php" class="nav-link">
                <i data-lucide="shield-check" class="icon"></i>
                Admin Panel
            </a>

        <?php endif; ?>

        <a href="inbox.php" class="nav-link">

            <i data-lucide="message-circle" class="icon"></i>

            Inbox

            <?php if ($unreadMessages > 0): ?>
                <span class="nav-count">
                    <?= $unreadMessages > 99 ? '99+' : $unreadMessages ?>
                </span>
            <?php endif; ?>

        </a>

        <a href="index.php" class="nav-link">

            <i data-lucide="house" class="icon"></i>

            Home

        </a>

        <form
            action="logout.php"
            method="POST"
            class="logout-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <button type="submit" class="logout-btn">

                <i data-lucide="log-out" class="icon"></i>

                Logout

            </button>

        </form>

    </nav>

</header>


<main class="dashboard-container">

    <?php if ($dashboardError !== ''): ?>

        <div class="dashboard-alert">

            <i data-lucide="alert-circle" class="icon"></i>

            <?= e($dashboardError) ?>

        </div>

    <?php endif; ?>


    <!-- WELCOME -->

    <section class="welcome-section">

        <div class="welcome-text">

            <span class="eyebrow">
                KSITM STUDENT COMMUNITY
            </span>

            <h1>
                Welcome back, <?= e($name) ?>!
            </h1>

            <p>
                Manage your lost and found reports from one place.
                Track your submissions and communicate directly
                with people who may have information about your items.
            </p>

        </div>

        <div class="welcome-badge">

            <strong><?= e($role) ?></strong>

            <span>Account Type</span>

        </div>

    </section>


    <!-- STATISTICS -->

    <section>

        <div class="section-heading">

            <div>

                <h2>Dashboard Overview</h2>

                <p>Summary of your submitted reports.</p>

            </div>

        </div>

        <div class="stats-grid">

            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label">
                        Total Reports
                    </span>

                    <span class="stat-icon">
                        <i data-lucide="clipboard-list" class="icon"></i>
                    </span>

                </div>

                <div class="stat-number">
                    <?= $totalReports ?>
                </div>

                <div class="stat-description">
                    All your non-deleted reports
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label">
                        Open
                    </span>

                    <span class="stat-icon">
                        <i data-lucide="folder-open" class="icon"></i>
                    </span>

                </div>

                <div class="stat-number">
                    <?= $openReports ?>
                </div>

                <div class="stat-description">
                    Reports available for communication
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label">
                        Matched
                    </span>

                    <span class="stat-icon">
                        <i data-lucide="git-merge" class="icon"></i>
                    </span>

                </div>

                <div class="stat-number">
                    <?= $matchedReports ?>
                </div>

                <div class="stat-description">
                    Reports with a possible match
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-top">

                    <span class="stat-label">
                        Returned
                    </span>

                    <span class="stat-icon">
                        <i data-lucide="package-check" class="icon"></i>
                    </span>

                </div>

                <div class="stat-number">
                    <?= $returnedReports ?>
                </div>

                <div class="stat-description">
                    Items confirmed as returned
                </div>

            </div>

        </div>

    </section>


    <!-- QUICK ACTIONS -->

    <section>

        <div class="section-heading">

            <div>

                <h2>Quick Actions</h2>

                <p>What would you like to do today?</p>

            </div>

        </div>

        <div class="actions-grid">

            <a
                href="report-item.php?type=lost"
                class="action-card"
            >

                <div class="action-icon">
                    <i data-lucide="search" class="icon-large"></i>
                </div>

                <h3>Report Lost Item</h3>

                <p>
                    Report something you have lost on campus
                    so others can help you find it.
                </p>

                <span class="action-arrow">

                    Report Now

                    <i data-lucide="arrow-right" class="icon icon-small"></i>

                </span>

            </a>


            <a
                href="report-item.php?type=found"
                class="action-card"
            >

                <div class="action-icon">
                    <i data-lucide="package-search" class="icon-large"></i>
                </div>

                <h3>Report Found Item</h3>

                <p>
                    Help someone recover their belongings
                    by reporting an item you found.
                </p>

                <span class="action-arrow">

                    Report Now

                    <i data-lucide="arrow-right" class="icon icon-small"></i>

                </span>

            </a>


            <a href="my-reports.php" class="action-card">

                <div class="action-icon">
                    <i data-lucide="clipboard-list" class="icon-large"></i>
                </div>

                <h3>My Reports</h3>

                <p>
                    View and track the status of all
                    your submitted lost and found reports.
                </p>

                <span class="action-arrow">

                    View Reports

                    <i data-lucide="arrow-right" class="icon icon-small"></i>

                </span>

            </a>


            <a href="inbox.php" class="action-card">

                <?php if ($unreadMessages > 0): ?>

                    <span class="action-count">
                        <?= $unreadMessages > 99 ? '99+' : $unreadMessages ?> unread
                    </span>

                <?php endif; ?>

                <div class="action-icon">
                    <i data-lucide="messages-square" class="icon-large"></i>
                </div>

                <h3>Inbox</h3>

                <p>
                    Chat directly with people who lost or found
                    items and coordinate their return.
                </p>

                <span class="action-arrow">

                    Open Messages

                    <i data-lucide="arrow-right" class="icon icon-small"></i>

                </span>

            </a>

        </div>

    </section>


    <!-- RECENT REPORTS -->

    <section>

        <div class="section-heading">

            <div>

                <h2>Recent Reports</h2>

                <p>Your five most recent active submissions.</p>

            </div>

            <a href="my-reports.php" class="view-btn">

                View All

                <i data-lucide="arrow-right" class="icon icon-small"></i>

            </a>

        </div>

        <div class="reports-panel">

            <?php if (empty($recentReports)): ?>

                <div class="empty-reports">

                    <div class="empty-icon">

                        <i data-lucide="inbox" class="icon-large"></i>

                    </div>

                    <h3>No Reports Yet</h3>

                    <p>
                        You have not submitted any active lost or found reports.
                    </p>

                    <a href="report-item.php">

                        <i data-lucide="plus-circle" class="icon icon-small"></i>

                        Create Your First Report

                    </a>

                </div>

            <?php else: ?>

                <div class="reports-table-wrapper">

                    <table class="reports-table">

                        <thead>

                            <tr>

                                <th>Item</th>

                                <th>Type</th>

                                <th>Category</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($recentReports as $report): ?>

                                <tr>

                                    <td>

                                        <strong>
                                            <?= e($report['title']) ?>
                                        </strong>

                                    </td>

                                    <td>

                                        <span class="type-badge type-<?= e($report['item_type']) ?>">

                                            <?= e($report['item_type']) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= e($report['category_name'] ?? 'Uncategorized') ?>

                                    </td>

                                    <td>

                                        <span class="status-badge status-<?= e($report['status']) ?>">

                                            <?= e(statusLabel($report['status'])) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <a
                                            href="item-details.php?id=<?= (int) $report['id'] ?>"
                                            class="view-btn"
                                        >

                                            View

                                            <i data-lucide="external-link" class="icon icon-small"></i>

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </section>

</main>


<!-- FOOTER -->

<footer class="dashboard-footer">

    <p>

        &copy; <?= date('Y') ?> KSITM Lost and Found.

        All rights reserved.

    </p>

    <p>
        Lost Today, Found Tomorrow.
    </p>

</footer>


<!-- INITIALIZE LUCIDE ICONS -->

<script>

    document.addEventListener('DOMContentLoaded', function () {

        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

    });

</script>

</body>
</html>
