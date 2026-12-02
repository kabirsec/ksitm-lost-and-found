<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND
| LIVE USER INBOX
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/database.php';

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
| CURRENT USER
|--------------------------------------------------------------------------
*/

$userId = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| FETCH USER CONVERSATIONS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        conversations.id,
        conversations.status,
        conversations.last_message_at,
        conversations.created_at,
        conversations.owner_id,
        conversations.participant_id,

        items.id AS item_id,
        items.title AS item_title,
        items.item_type,
        items.status AS item_status,

        CASE
            WHEN conversations.owner_id = ?
            THEN participant.full_name
            ELSE owner.full_name
        END AS other_user_name,

        (
            SELECT messages.message
            FROM messages
            WHERE messages.conversation_id = conversations.id
            ORDER BY messages.id DESC
            LIMIT 1
        ) AS last_message,

        (
            SELECT messages.sender_id
            FROM messages
            WHERE messages.conversation_id = conversations.id
            ORDER BY messages.id DESC
            LIMIT 1
        ) AS last_sender_id,

        (
            SELECT COUNT(*)
            FROM messages
            WHERE messages.conversation_id = conversations.id
              AND messages.sender_id != ?
              AND messages.read_at IS NULL
        ) AS unread_count

    FROM conversations

    INNER JOIN items
        ON conversations.item_id = items.id

    INNER JOIN users AS owner
        ON conversations.owner_id = owner.id

    INNER JOIN users AS participant
        ON conversations.participant_id = participant.id

    WHERE (
        conversations.owner_id = ?
        OR conversations.participant_id = ?
    )

    ORDER BY
        COALESCE(
            conversations.last_message_at,
            conversations.created_at
        ) DESC
");

$stmt->execute([
    $userId,
    $userId,
    $userId,
    $userId
]);

$conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| COUNT UNREAD MESSAGES
|--------------------------------------------------------------------------
*/

$totalUnread = 0;

foreach ($conversations as $conversation) {
    $totalUnread += (int) $conversation['unread_count'];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inbox | KSITM Lost and Found</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #F5F7FA;
        }

        .inbox-container {
            max-width: 900px;
            margin: 35px auto;
            padding: 15px;
        }

        .inbox-header {
            background: #102A72;
            color: #FFFFFF;
            padding: 25px;
            border-radius: 12px 12px 0 0;
        }

        .inbox-header h1 {
            margin: 0 0 8px;
        }

        .inbox-header p {
            margin: 0;
            color: #E5EAF5;
        }

        .inbox-list {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-top: none;
            border-radius: 0 0 12px 12px;
        }

        .conversation-card {
            display: block;
            padding: 20px;
            border-bottom: 1px solid #E5E7EB;
            text-decoration: none;
            color: #333333;
            transition: background 0.2s;
        }

        .conversation-card:last-child {
            border-bottom: none;
        }

        .conversation-card:hover {
            background: #F8FAFC;
        }

        .conversation-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .conversation-top h3 {
            margin: 0;
            color: #102A72;
            font-size: 17px;
        }

        .item-title {
            margin: 9px 0;
            font-weight: bold;
            color: #444444;
        }

        .last-message {
            color: #777777;
            font-size: 14px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .conversation-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-top: 12px;
            flex-wrap: wrap;
            font-size: 12px;
            color: #777777;
        }

        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }

        .badge-lost {
            background: #FFF1E5;
            color: #C45B00;
        }

        .badge-found {
            background: #E8F5E9;
            color: #216E39;
        }

        .badge-unread {
            background: #F58220;
            color: #FFFFFF;
        }

        .badge-closed {
            background: #EEEEEE;
            color: #555555;
        }

        .empty-inbox {
            padding: 70px 20px;
            text-align: center;
            color: #777777;
        }

        .empty-inbox h2 {
            color: #102A72;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            color: #102A72;
            text-decoration: none;
            font-weight: bold;
        }

        .inbox-count {
            margin-top: 10px !important;
        }

        .inbox-count strong {
            color: #FFFFFF;
        }

        @media (max-width: 600px) {

            .inbox-container {
                margin: 15px auto;
                padding: 10px;
            }

            .conversation-card {
                padding: 16px;
            }

        }

    </style>

</head>

<body>

<div class="inbox-container">

    <a href="dashboard.php" class="back-link">
        &larr; Back to Dashboard
    </a>

    <div class="inbox-header">

        <h1>My Inbox</h1>

        <p>
            Your direct conversations with other users.
        </p>

        <p class="inbox-count">

            <?= count($conversations) ?> Conversations

            <span id="unreadSummary">
                <?php if ($totalUnread > 0): ?>
                    · <strong><?= $totalUnread ?> Unread Messages</strong>
                <?php endif; ?>
            </span>

        </p>

    </div>

    <div class="inbox-list">

        <?php if (!$conversations): ?>

            <div class="empty-inbox">

                <h2>No Conversations Yet</h2>

                <p>
                    When you start a conversation about a lost
                    or found item, it will appear here.
                </p>

                <a href="items.php">
                    Browse Lost and Found Reports
                </a>

            </div>

        <?php else: ?>

            <?php foreach ($conversations as $conversation): ?>

                <a
                    href="chat.php?conversation_id=<?= (int) $conversation['id'] ?>"
                    class="conversation-card"
                >

                    <div class="conversation-top">

                        <h3>
                            <?= e($conversation['other_user_name']) ?>
                        </h3>

                        <div>

                            <?php if ((int) $conversation['unread_count'] > 0): ?>

                                <span class="badge badge-unread">
                                    <?= (int) $conversation['unread_count'] ?> New
                                </span>

                            <?php endif; ?>

                            <?php if ($conversation['status'] === 'closed'): ?>

                                <span class="badge badge-closed">
                                    Closed
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                    <div class="item-title">

                        <?= e($conversation['item_title']) ?>

                    </div>

                    <span class="badge <?= $conversation['item_type'] === 'lost' ? 'badge-lost' : 'badge-found' ?>">

                        <?= strtoupper(e($conversation['item_type'])) ?>

                    </span>

                    <p class="last-message">

                        <?php if ($conversation['last_message'] !== null): ?>

                            <?php if ((int) $conversation['last_sender_id'] === $userId): ?>

                                You:

                            <?php endif; ?>

                            <?= e($conversation['last_message']) ?>

                        <?php else: ?>

                            No messages yet. Start the conversation.

                        <?php endif; ?>

                    </p>

                    <div class="conversation-meta">

                        <span>
                            <?= e(
                                $conversation['last_message_at']
                                ?? $conversation['created_at']
                            ) ?>
                        </span>

                        <span>
                            Open Conversation &rarr;
                        </span>

                    </div>

                </a>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>

<script>

(function () {
    'use strict';

    const unreadSummary = document.getElementById('unreadSummary');

    let checking = false;

    async function updateUnreadCount() {

        if (checking || document.hidden) {
            return;
        }

        checking = true;

        try {

            const response = await fetch(
                'chat-api.php?action=inbox',
                {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Accept': 'application/json'
                    }
                }
            );

            if (!response.ok) {
                throw new Error('Unable to update inbox.');
            }

            const data = await response.json();

            if (!data.success) {
                throw new Error('Inbox update failed.');
            }

            const count = Number(data.unread_count);

            unreadSummary.textContent = count > 0
                ? ' · ' + count + ' Unread Messages'
                : '';

        } catch (error) {

            // Keep the existing inbox display if the request fails.

        } finally {

            checking = false;
        }
    }

    updateUnreadCount();

    setInterval(updateUnreadCount, 5000);

    document.addEventListener('visibilitychange', function () {

        if (!document.hidden) {
            updateUnreadCount();
        }
    });

})();

</script>

</body>
</html>
