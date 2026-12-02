<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/database.php';

$userId = (int) $_SESSION['user_id'];

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Handle report actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    $itemId = filter_var(
        $_POST['item_id'] ?? null,
        FILTER_VALIDATE_INT
    );
    $action = $_POST['action'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $_SESSION['report_message'] = 'Invalid security token. Please try again.';
        $_SESSION['report_message_type'] = 'error';

    } elseif (!$itemId || $itemId < 1) {
        $_SESSION['report_message'] = 'Invalid report selected.';
        $_SESSION['report_message_type'] = 'error';

    } else {
        try {
            // Confirm that this report belongs to the logged-in user.
            $stmt = $pdo->prepare("
                SELECT id, is_pinned, archived_at
                FROM items
                WHERE id = ?
                  AND user_id = ?
                  AND deleted_at IS NULL
                LIMIT 1
            ");

            $stmt->execute([$itemId, $userId]);
            $report = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$report) {
                throw new RuntimeException(
                    'Report not found or you do not have permission to manage it.'
                );
            }

            switch ($action) {
                case 'pin':
                    $newPinStatus = (int) $report['is_pinned'] === 1 ? 0 : 1;

                    $stmt = $pdo->prepare("
                        UPDATE items
                        SET is_pinned = ?
                        WHERE id = ?
                          AND user_id = ?
                          AND deleted_at IS NULL
                    ");

                    $stmt->execute([$newPinStatus, $itemId, $userId]);

                    $_SESSION['report_message'] = $newPinStatus
                        ? 'Report pinned successfully.'
                        : 'Report unpinned successfully.';

                    $_SESSION['report_message_type'] = 'success';
                    break;

                case 'archive':
                    $stmt = $pdo->prepare("
                        UPDATE items
                        SET archived_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                          AND user_id = ?
                          AND archived_at IS NULL
                          AND deleted_at IS NULL
                    ");

                    $stmt->execute([$itemId, $userId]);

                    $_SESSION['report_message'] = 'Report archived successfully.';
                    $_SESSION['report_message_type'] = 'success';
                    break;

                case 'restore':
                    $stmt = $pdo->prepare("
                        UPDATE items
                        SET archived_at = NULL
                        WHERE id = ?
                          AND user_id = ?
                          AND archived_at IS NOT NULL
                          AND deleted_at IS NULL
                    ");

                    $stmt->execute([$itemId, $userId]);

                    $_SESSION['report_message'] = 'Report restored successfully.';
                    $_SESSION['report_message_type'] = 'success';
                    break;

                case 'delete':
                    $stmt = $pdo->prepare("
                        UPDATE items
                        SET deleted_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                          AND user_id = ?
                          AND deleted_at IS NULL
                    ");

                    $stmt->execute([$itemId, $userId]);

                    $_SESSION['report_message'] = 'Report deleted successfully.';
                    $_SESSION['report_message_type'] = 'success';
                    break;

                default:
                    throw new RuntimeException('Invalid report action.');
            }

        } catch (Throwable $e) {
            error_log('My Reports Action Error: ' . $e->getMessage());

            $_SESSION['report_message'] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Something went wrong. Please try again.';

            $_SESSION['report_message_type'] = 'error';
        }
    }

    header('Location: my-reports.php');
    exit;
}

// Get notification
$message = $_SESSION['report_message'] ?? '';
$messageType = $_SESSION['report_message_type'] ?? '';

unset(
    $_SESSION['report_message'],
    $_SESSION['report_message_type']
);

// Get all reports belonging to the current user.
// Archived reports remain visible here so they can be restored.
$stmt = $pdo->prepare("
    SELECT
        items.*,
        categories.name AS category_name
    FROM items
    INNER JOIN categories
        ON items.category_id = categories.id
    WHERE items.user_id = ?
      AND items.deleted_at IS NULL
    ORDER BY
        items.is_pinned DESC,
        items.created_at DESC
");

$stmt->execute([$userId]);
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Reports - <?= h(APP_NAME) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            background: #F5F7FA;
        }

        .reports-container {
            max-width: 1000px;
            margin: 35px auto;
            padding: 20px;
        }

        .page-heading {
            color: #102A72;
            margin-bottom: 8px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #102A72;
            text-decoration: none;
            font-weight: bold;
        }

        .report-card {
            position: relative;
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 20px;
            box-shadow: 0 3px 10px rgba(0, 0, 0, .04);
        }

        .report-card.pinned {
            border-left: 5px solid #F58220;
        }

        .report-card.archived {
            opacity: .75;
            border-style: dashed;
        }

        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
        }

        .report-card h3 {
            color: #102A72;
            margin: 0 0 12px;
            overflow-wrap: anywhere;
        }

        .report-info {
            color: #444;
            line-height: 1.9;
        }

        .report-type {
            color: #F58220;
            font-weight: bold;
        }

        .report-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            background: #F5F7FA;
            color: #102A72;
        }

        .status-open {
            background: #DBEAFE;
            color: #1D4ED8;
        }

        .status-matched {
            background: #FEF3C7;
            color: #92400E;
        }

        .status-returned {
            background: #DCFCE7;
            color: #166534;
        }

        .status-closed {
            background: #E5E7EB;
            color: #374151;
        }

        .pinned-label {
            display: inline-block;
            color: #C45D08;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .archived-label {
            display: inline-block;
            color: #6B7280;
            font-size: 12px;
            font-weight: bold;
            margin-bottom: 10px;
        }

        .report-description {
            color: #444;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        /* Three-dot menu */
        .report-menu {
            position: relative;
            flex-shrink: 0;
        }

        .menu-button {
            width: 38px;
            height: 38px;
            border: 1px solid #E5E7EB;
            border-radius: 8px;
            background: #FFFFFF;
            color: #102A72;
            font-size: 23px;
            cursor: pointer;
        }

        .menu-button:hover {
            background: #F5F7FA;
        }

        .menu-content {
            position: absolute;
            top: 43px;
            right: 0;
            z-index: 10;
            width: 175px;
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 9px;
            box-shadow: 0 5px 18px rgba(0, 0, 0, .12);
            padding: 6px;
        }

        .menu-content form {
            margin: 0;
        }

        .menu-item {
            display: block;
            width: 100%;
            padding: 11px 10px;
            border: none;
            border-radius: 6px;
            background: transparent;
            color: #333;
            text-align: left;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
        }

        .menu-item:hover {
            background: #F5F7FA;
        }

        .menu-item.danger {
            color: #DC2626;
        }

        .menu-divider {
            height: 1px;
            background: #E5E7EB;
            margin: 5px 0;
        }

        .notice {
            padding: 14px;
            border-radius: 8px;
            margin: 20px 0;
            font-weight: 500;
        }

        .notice-success {
            background: #DCFCE7;
            color: #166534;
        }

        .notice-error {
            background: #FEE2E2;
            color: #991B1B;
        }

        .empty-reports {
            background: #FFFFFF;
            padding: 35px;
            text-align: center;
            border-radius: 12px;
        }

        .primary-btn {
            display: inline-block;
            background: #F58220;
            color: #FFFFFF;
            padding: 12px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        .primary-btn:hover {
            background: #DB6D10;
        }

        .report-count {
            margin: 20px 0;
            color: #374151;
        }

        @media (max-width: 600px) {
            .reports-container {
                margin: 15px auto;
                padding: 14px;
            }

            .report-card {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="reports-container">

    <a href="dashboard.php" class="back-link">
        &larr; Back to Dashboard
    </a>

    <h1 class="page-heading">My Reports</h1>

    <p>View and manage all your lost and found item reports.</p>

    <?php if ($message): ?>
        <div class="notice <?= $messageType === 'success'
            ? 'notice-success'
            : 'notice-error' ?>">
            <?= h($message) ?>
        </div>
    <?php endif; ?>

    <hr style="margin:20px 0;">

    <?php if (empty($reports)): ?>

        <div class="empty-reports">
            <h3>No Reports Yet</h3>

            <p>You have not reported any lost or found items.</p>

            <a href="report-item.php" class="primary-btn">
                Create Your First Report
            </a>
        </div>

    <?php else: ?>

        <p class="report-count">
            <strong>Total Reports:</strong>
            <?= count($reports) ?>
        </p>

        <?php foreach ($reports as $report): ?>

            <?php
                $isArchived = !empty($report['archived_at']);
                $isPinned = (int) $report['is_pinned'] === 1;
            ?>

            <div class="report-card <?= $isPinned ? 'pinned' : '' ?> <?= $isArchived ? 'archived' : '' ?>">

                <div class="report-header">

                    <div>
                        <?php if ($isPinned): ?>
                            <span class="pinned-label">
                                &#9733; PINNED REPORT
                            </span>
                        <?php endif; ?>

                        <?php if ($isArchived): ?>
                            <span class="archived-label">
                                ARCHIVED
                            </span>
                        <?php endif; ?>

                        <h3><?= h($report['title']) ?></h3>
                    </div>

                    <div class="report-menu">

                        <button
                            type="button"
                            class="menu-button"
                            aria-label="Report options"
                            aria-expanded="false"
                            onclick="toggleReportMenu(this)"
                        >
                            &#8942;
                        </button>

                        <div class="menu-content" hidden>

                            <?php if (!$isArchived): ?>

                                <form method="POST">
                                    <input type="hidden" name="csrf_token"
                                           value="<?= h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="item_id"
                                           value="<?= (int) $report['id'] ?>">
                                    <input type="hidden" name="action" value="pin">

                                    <button type="submit" class="menu-item">
                                        <?= $isPinned ? 'Unpin Report' : 'Pin Report' ?>
                                    </button>
                                </form>

                                <a
                                    href="edit-report.php?id=<?= (int) $report['id'] ?>"
                                    class="menu-item"
                                >
                                    Edit Report
                                </a>

                                <div class="menu-divider"></div>

                                <form method="POST"
                                      onsubmit="return confirm('Are you sure you want to archive this report?');">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="item_id"
                                           value="<?= (int) $report['id'] ?>">
                                    <input type="hidden" name="action" value="archive">

                                    <button type="submit" class="menu-item">
                                        Archive Report
                                    </button>
                                </form>

                            <?php else: ?>

                                <form method="POST">
                                    <input type="hidden" name="csrf_token"
                                           value="<?= h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="item_id"
                                           value="<?= (int) $report['id'] ?>">
                                    <input type="hidden" name="action" value="restore">

                                    <button type="submit" class="menu-item">
                                        Restore Report
                                    </button>
                                </form>

                            <?php endif; ?>

                            <div class="menu-divider"></div>

                            <form method="POST"
                                  onsubmit="return confirm('Delete this report? This action will remove it from your reports and public listings.');">

                                <input type="hidden" name="csrf_token"
                                       value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="item_id"
                                       value="<?= (int) $report['id'] ?>">
                                <input type="hidden" name="action" value="delete">

                                <button type="submit" class="menu-item danger">
                                    Delete Report
                                </button>
                            </form>

                        </div>
                    </div>

                </div>

                <p class="report-info">

                    <span class="report-type">
                        <?= strtoupper(h($report['item_type'])) ?> ITEM
                    </span>

                    <br>

                    <strong>Category:</strong>
                    <?= h($report['category_name']) ?>

                    <br>

                    <strong>Location:</strong>
                    <?= h($report['location']) ?>

                    <br>

                    <strong>Item Date:</strong>
                    <?= h($report['item_date']) ?>

                    <br>

                    <strong>Reported:</strong>
                    <?= h($report['created_at']) ?>

                    <br>

                    <strong>Item Status:</strong>

                    <span class="report-badge status-<?= h($report['status']) ?>">
                        <?= ucfirst(h($report['status'])) ?>
                    </span>

                </p>

                <p class="report-description">
                    <?= nl2br(h($report['description'])) ?>
                </p>

                <?php if ($report['status'] === 'returned'): ?>
                    <p style="color:#166534;font-weight:bold;">
                        &#10003; Both parties have confirmed that this item has been returned.
                    </p>
                <?php elseif ($report['status'] === 'matched'): ?>
                    <p>
                        <small>
                            This report has a conversation in progress. Open your Inbox to continue.
                        </small>
                    </p>
                <?php endif; ?>

                <p>
                    <a href="item-details.php?id=<?= (int) $report['id'] ?>">
                        View Report Details
                    </a>
                </p>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<script>
function toggleReportMenu(button) {
    const currentMenu = button.nextElementSibling;
    const isCurrentlyOpen = !currentMenu.hidden;

    document.querySelectorAll('.menu-content').forEach(function(menu) {
        menu.hidden = true;
    });

    document.querySelectorAll('.menu-button').forEach(function(menuButton) {
        menuButton.setAttribute('aria-expanded', 'false');
    });

    if (!isCurrentlyOpen) {
        currentMenu.hidden = false;
        button.setAttribute('aria-expanded', 'true');
    }
}

document.addEventListener('click', function(event) {
    if (!event.target.closest('.report-menu')) {
        document.querySelectorAll('.menu-content').forEach(function(menu) {
            menu.hidden = true;
        });

        document.querySelectorAll('.menu-button').forEach(function(button) {
            button.setAttribute('aria-expanded', 'false');
        });
    }
});
</script>

</body>
</html>
