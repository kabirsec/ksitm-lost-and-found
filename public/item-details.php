<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND - ITEM DETAILS
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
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
| VALIDATE ITEM ID
|--------------------------------------------------------------------------
*/

$itemId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$itemId || $itemId < 1) {
    ksitm_render_error_page(404);
    exit;
}

/*
|--------------------------------------------------------------------------
| USER SESSION
|--------------------------------------------------------------------------
*/

$sessionUserId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT
);

$isLoggedIn = (
    $sessionUserId !== false &&
    $sessionUserId !== null &&
    $sessionUserId > 0
);

$userId = $isLoggedIn ? (int) $sessionUserId : 0;

/*
|--------------------------------------------------------------------------
| FETCH ITEM DETAILS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        items.*,
        categories.name AS category_name,
        users.full_name
    FROM items
    INNER JOIN categories
        ON items.category_id = categories.id
    INNER JOIN users
        ON items.user_id = users.id
    WHERE items.id = ?
      AND items.deleted_at IS NULL
      AND items.archived_at IS NULL
    LIMIT 1
");

$stmt->execute([$itemId]);

$item = $stmt->fetch();

if (!$item) {
    ksitm_render_error_page(404);
    exit;
}

/*
|--------------------------------------------------------------------------
| INITIALIZE PAGE VARIABLES
|--------------------------------------------------------------------------
*/

$errors = [];
$csrfToken = '';

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if ($isLoggedIn) {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(
            random_bytes(32)
        );
    }

    $csrfToken = $_SESSION['csrf_token'];
}

/*
|--------------------------------------------------------------------------
| HANDLE START CHAT REQUEST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$isLoggedIn) {

        $errors[] = 'Please log in before starting a conversation.';

    } elseif (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $csrfToken,
            (string) ($_POST['csrf_token'] ?? '')
        )
    ) {

        $errors[] = 'Invalid security token. Please refresh the page.';

    } elseif ($userId === (int) $item['user_id']) {

        $errors[] = 'You cannot start a conversation with yourself about your own report.';

    } elseif ($item['status'] !== 'open') {

        $errors[] = 'This report is not currently open for new conversations.';

    } else {

        try {

            /*
            |--------------------------------------------------------------------------
            | CHECK EXISTING CONVERSATION
            |--------------------------------------------------------------------------
            */

            $check = $pdo->prepare("
                SELECT id
                FROM conversations
                WHERE item_id = ?
                  AND participant_id = ?
                LIMIT 1
            ");

            $check->execute([
                $itemId,
                $userId
            ]);

            $conversation = $check->fetch();

            /*
            |--------------------------------------------------------------------------
            | CREATE CONVERSATION IF IT DOES NOT EXIST
            |--------------------------------------------------------------------------
            */

            if (!$conversation) {

                try {

                    $insert = $pdo->prepare("
                        INSERT INTO conversations (
                            item_id,
                            owner_id,
                            participant_id
                        )
                        VALUES (?, ?, ?)
                    ");

                    $insert->execute([
                        $itemId,
                        (int) $item['user_id'],
                        $userId
                    ]);

                    $conversationId = (int) $pdo->lastInsertId();

                } catch (PDOException $exception) {

                    /*
                    |--------------------------------------------------------------------------
                    | HANDLE DUPLICATE CONVERSATION
                    |--------------------------------------------------------------------------
                    */

                    if ((string) $exception->getCode() === '23000') {

                        $check->execute([
                            $itemId,
                            $userId
                        ]);

                        $conversation = $check->fetch();

                        if ($conversation) {
                            $conversationId = (int) $conversation['id'];
                        } else {
                            throw $exception;
                        }

                    } else {
                        throw $exception;
                    }
                }

            } else {

                $conversationId = (int) $conversation['id'];
            }

            /*
            |--------------------------------------------------------------------------
            | REDIRECT TO CHAT PAGE
            |--------------------------------------------------------------------------
            */

            header(
                'Location: chat.php?conversation_id=' . $conversationId
            );

            exit;

        } catch (PDOException $exception) {

            ksitm_log_error(
                'Conversation creation failed: ' .
                $exception->getMessage()
            );

            $errors[] = 'Unable to start a conversation. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| CHECK EXISTING CONVERSATION FOR CURRENT USER
|--------------------------------------------------------------------------
*/

$existingConversation = false;

if (
    $isLoggedIn &&
    $userId !== (int) $item['user_id']
) {

    $conversationCheck = $pdo->prepare("
        SELECT id, status
        FROM conversations
        WHERE item_id = ?
          AND participant_id = ?
        LIMIT 1
    ");

    $conversationCheck->execute([
        $itemId,
        $userId
    ]);

    $existingConversation = $conversationCheck->fetch();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($item['title']) ?> | KSITM Lost and Found
    </title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #F5F7FA;
        }

        .details-container {
            max-width: 850px;
            margin: 40px auto;
            padding: 20px;
        }

        .details-card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            padding: 25px;
        }

        .details-card h1 {
            color: #102A72;
            margin: 15px 0;
        }

        .item-badge {
            display: inline-block;
            background: #FFF1E5;
            color: #D96F0B;
            padding: 7px 14px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 12px;
        }

        .details-info {
            line-height: 2;
            margin: 20px 0;
            color: #333;
        }

        .chat-section {
            background: #F5F7FA;
            padding: 20px;
            border-radius: 10px;
            margin-top: 25px;
            border: 1px solid #E5E7EB;
        }

        .chat-section h2 {
            color: #102A72;
            margin-top: 0;
        }

        .chat-section p {
            line-height: 1.7;
            color: #444;
        }

        .chat-button {
            display: inline-block;
            margin-top: 12px;
            background: #F58220;
            color: #FFFFFF;
            border: none;
            border-radius: 6px;
            padding: 13px 20px;
            font-weight: bold;
            text-decoration: none;
            cursor: pointer;
            font-size: 15px;
        }

        .chat-button:hover {
            background: #D96F0B;
        }

        .message {
            padding: 12px;
            border-radius: 6px;
            margin: 15px 0;
        }

        .error {
            background: #FDECEC;
            color: #B42318;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #102A72;
            text-decoration: none;
            font-weight: bold;
        }

        .status-note {
            background: #FFF1E5;
            color: #8A4B08;
            padding: 12px;
            border-radius: 6px;
            margin-top: 12px;
        }

    </style>

</head>

<body>

<div class="details-container">

    <a href="items.php" class="back-link">
        &larr; Back to Items
    </a>

    <div class="details-card">

        <span class="item-badge">
            <?= strtoupper(e($item['item_type'])) ?> ITEM
        </span>

        <h1><?= e($item['title']) ?></h1>

        <div class="details-info">

            <p>
                <strong>Category:</strong>
                <?= e($item['category_name']) ?>
            </p>

            <p>
                <strong>Description:</strong><br>
                <?= nl2br(e($item['description'])) ?>
            </p>

            <p>
                <strong>Location:</strong>
                <?= e($item['location']) ?>
            </p>

            <p>
                <strong>Date:</strong>
                <?= e($item['item_date']) ?>
            </p>

            <p>
                <strong>Reported by:</strong>
                <?= e($item['full_name']) ?>
            </p>

            <p>
                <strong>Status:</strong>
                <?= ucfirst(e($item['status'])) ?>
            </p>

        </div>

        <?php foreach ($errors as $error): ?>

            <div class="message error">
                <?= e($error) ?>
            </div>

        <?php endforeach; ?>

        <div class="chat-section">

            <h2>Contact the Reporter</h2>

            <?php if (!$isLoggedIn): ?>

                <p>
                    Log in to your account to communicate directly
                    with the person who reported this item.
                </p>

                <a href="login.php" class="chat-button">
                    Login to Continue
                </a>

            <?php elseif ($userId === (int) $item['user_id']): ?>

                <p>
                    You are the person who reported this item.
                    Other users can contact you through this report.
                </p>

            <?php elseif ($existingConversation): ?>

                <?php if ($existingConversation['status'] === 'active'): ?>

                    <p>
                        You already have a conversation about this item.
                        Continue chatting with the reporter.
                    </p>

                    <a
                        href="chat.php?conversation_id=<?= (int) $existingConversation['id'] ?>"
                        class="chat-button"
                    >
                        Continue Chat
                    </a>

                <?php else: ?>

                    <p>
                        Your conversation about this item has been closed.
                    </p>

                <?php endif; ?>

            <?php elseif ($item['status'] !== 'open'): ?>

                <div class="status-note">
                    This report is not currently open for new conversations.
                </div>

            <?php else: ?>

                <p>
                    Found this item or lost an item matching this report?
                    Start a direct conversation with the reporter to discuss
                    the item and arrange its return.
                </p>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <button
                        type="submit"
                        class="chat-button"
                    >
                        Start Conversation
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

</div>

</body>
</html>
