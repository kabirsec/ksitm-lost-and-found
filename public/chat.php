<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND - LIVE DIRECT CHAT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/database.php';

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

$userId = (int) $_SESSION['user_id'];

$conversationId = filter_input(
    INPUT_GET,
    'conversation_id',
    FILTER_VALIDATE_INT
);

if (!$conversationId || $conversationId < 1) {
    ksitm_render_error_page(404);
    exit;
}

/*
|--------------------------------------------------------------------------
| FETCH CONVERSATION
|--------------------------------------------------------------------------
*/

function fetchConversation(
    PDO $pdo,
    int $conversationId,
    int $userId
) {
    $stmt = $pdo->prepare("
        SELECT
            c.*,
            i.title AS item_title,
            i.item_type,
            i.status AS item_status,
            i.id AS item_id,
            owner.full_name AS owner_name,
            participant.full_name AS participant_name
        FROM conversations c
        INNER JOIN items i ON c.item_id = i.id
        INNER JOIN users owner ON c.owner_id = owner.id
        INNER JOIN users participant ON c.participant_id = participant.id
        WHERE c.id = ?
          AND (
              c.owner_id = ?
              OR c.participant_id = ?
          )
        LIMIT 1
    ");

    $stmt->execute([
        $conversationId,
        $userId,
        $userId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$conversation = fetchConversation(
    $pdo,
    (int) $conversationId,
    $userId
);

if (!$conversation) {
    ksitm_render_error_page(404);
    exit;
}

/*
|--------------------------------------------------------------------------
| IDENTIFY PARTICIPANTS
|--------------------------------------------------------------------------
*/

$isOwner = (
    $userId === (int) $conversation['owner_id']
);

$otherUserName = $isOwner
    ? $conversation['participant_name']
    : $conversation['owner_name'];

$errors = [];

/*
|--------------------------------------------------------------------------
| CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
|--------------------------------------------------------------------------
| HANDLE NORMAL POST REQUESTS
|--------------------------------------------------------------------------
| Message sending remains available as a fallback when JavaScript
| is unavailable. The live chat normally sends messages through AJAX.
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $postedToken)) {

        $errors[] = 'Invalid security token. Please refresh the page.';

    } else {

        $action = (string) ($_POST['action'] ?? '');

        /*
        |--------------------------------------------------------------------------
        | SEND MESSAGE - FALLBACK
        |--------------------------------------------------------------------------
        */

        if ($action === 'send_message') {

            $message = trim((string) ($_POST['message'] ?? ''));

            $messageLength = function_exists('mb_strlen')
                ? mb_strlen($message, 'UTF-8')
                : strlen($message);

            if ($conversation['status'] !== 'active') {

                $errors[] = 'This conversation is closed.';

            } elseif ($message === '') {

                $errors[] = 'Please enter a message.';

            } elseif ($messageLength > 5000) {

                $errors[] = 'Your message is too long. Maximum is 5000 characters.';

            } else {

                try {

                    $pdo->beginTransaction();

                    $lock = $pdo->prepare("
                        SELECT status
                        FROM conversations
                        WHERE id = ?
                          AND (
                              owner_id = ?
                              OR participant_id = ?
                          )
                        FOR UPDATE
                    ");

                    $lock->execute([
                        $conversationId,
                        $userId,
                        $userId
                    ]);

                    $lockedConversation = $lock->fetch(PDO::FETCH_ASSOC);

                    if (
                        !$lockedConversation ||
                        $lockedConversation['status'] !== 'active'
                    ) {
                        throw new RuntimeException(
                            'This conversation is no longer active.'
                        );
                    }

                    $insert = $pdo->prepare("
                        INSERT INTO messages (
                            conversation_id,
                            sender_id,
                            message
                        )
                        VALUES (?, ?, ?)
                    ");

                    $insert->execute([
                        $conversationId,
                        $userId,
                        $message
                    ]);

                    $update = $pdo->prepare("
                        UPDATE conversations
                        SET last_message_at = CURRENT_TIMESTAMP
                        WHERE id = ?
                    ");

                    $update->execute([$conversationId]);

                    $pdo->commit();

                    header(
                        'Location: chat.php?conversation_id=' .
                        $conversationId . '&sent=1'
                    );

                    exit;

                } catch (Throwable $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    ksitm_log_error(
                        'Chat message failed: ' .
                        $exception->getMessage()
                    );

                    $errors[] = 'Unable to send your message. Please try again.';
                }
            }

        /*
        |--------------------------------------------------------------------------
        | CONFIRM ITEM RETURN
        |--------------------------------------------------------------------------
        */

        } elseif ($action === 'confirm_return') {

            try {

                $pdo->beginTransaction();

                $lock = $pdo->prepare("
                    SELECT *
                    FROM conversations
                    WHERE id = ?
                      AND (
                          owner_id = ?
                          OR participant_id = ?
                      )
                    FOR UPDATE
                ");

                $lock->execute([
                    $conversationId,
                    $userId,
                    $userId
                ]);

                $lockedConversation = $lock->fetch(PDO::FETCH_ASSOC);

                if (!$lockedConversation) {
                    throw new RuntimeException(
                        'Conversation not found.'
                    );
                }

                if (
                    $lockedConversation['status'] !== 'active' ||
                    $lockedConversation['returned_at'] !== null
                ) {
                    throw new RuntimeException(
                        'This conversation is already closed or returned.'
                    );
                }

                if ($isOwner) {

                    $confirm = $pdo->prepare("
                        UPDATE conversations
                        SET owner_confirmed_return_at =
                            COALESCE(
                                owner_confirmed_return_at,
                                CURRENT_TIMESTAMP
                            )
                        WHERE id = ?
                    ");

                } else {

                    $confirm = $pdo->prepare("
                        UPDATE conversations
                        SET participant_confirmed_return_at =
                            COALESCE(
                                participant_confirmed_return_at,
                                CURRENT_TIMESTAMP
                            )
                        WHERE id = ?
                    ");
                }

                $confirm->execute([$conversationId]);

                $check = $pdo->prepare("
                    SELECT
                        owner_confirmed_return_at,
                        participant_confirmed_return_at
                    FROM conversations
                    WHERE id = ?
                ");

                $check->execute([$conversationId]);

                $confirmations = $check->fetch(PDO::FETCH_ASSOC);

                if (
                    $confirmations['owner_confirmed_return_at'] !== null &&
                    $confirmations['participant_confirmed_return_at'] !== null
                ) {

                    $complete = $pdo->prepare("
                        UPDATE conversations
                        SET
                            returned_at = CURRENT_TIMESTAMP,
                            status = 'closed'
                        WHERE id = ?
                    ");

                    $complete->execute([$conversationId]);

                    $updateItem = $pdo->prepare("
                        UPDATE items
                        SET status = 'returned'
                        WHERE id = ?
                          AND deleted_at IS NULL
                    ");

                    $updateItem->execute([
                        (int) $conversation['item_id']
                    ]);
                }

                $pdo->commit();

                header(
                    'Location: chat.php?conversation_id=' .
                    $conversationId . '&confirmed=1'
                );

                exit;

            } catch (Throwable $exception) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                ksitm_log_error(
                    'Return confirmation failed: ' .
                    $exception->getMessage()
                );

                $errors[] = 'Unable to confirm the return. Please try again.';
            }

        } else {

            $errors[] = 'Invalid chat action.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| REFRESH CONVERSATION
|--------------------------------------------------------------------------
*/

$conversation = fetchConversation(
    $pdo,
    (int) $conversationId,
    $userId
);

if (!$conversation) {
    ksitm_render_error_page(404);
    exit;
}

$isOwner = (
    $userId === (int) $conversation['owner_id']
);

$otherUserName = $isOwner
    ? $conversation['participant_name']
    : $conversation['owner_name'];

/*
|--------------------------------------------------------------------------
| MARK RECEIVED MESSAGES AS READ
|--------------------------------------------------------------------------
*/

$markRead = $pdo->prepare("
    UPDATE messages
    SET read_at = CURRENT_TIMESTAMP
    WHERE conversation_id = ?
      AND sender_id != ?
      AND read_at IS NULL
");

$markRead->execute([
    $conversationId,
    $userId
]);

/*
|--------------------------------------------------------------------------
| FETCH LATEST 200 MESSAGES
|--------------------------------------------------------------------------
*/

$messageStmt = $pdo->prepare("
    SELECT
        messages.*,
        users.full_name
    FROM messages
    INNER JOIN users
        ON messages.sender_id = users.id
    WHERE messages.conversation_id = ?
    ORDER BY messages.created_at DESC, messages.id DESC
    LIMIT 200
");

$messageStmt->execute([$conversationId]);

$messages = array_reverse(
    $messageStmt->fetchAll(PDO::FETCH_ASSOC)
);

/*
|--------------------------------------------------------------------------
| FIND LATEST MESSAGE ID
|--------------------------------------------------------------------------
*/

$lastMessageId = 0;

foreach ($messages as $message) {
    $lastMessageId = max(
        $lastMessageId,
        (int) $message['id']
    );
}

/*
|--------------------------------------------------------------------------
| RETURN CONFIRMATION STATE
|--------------------------------------------------------------------------
*/

$ownerConfirmed = (
    $conversation['owner_confirmed_return_at'] !== null
);

$participantConfirmed = (
    $conversation['participant_confirmed_return_at'] !== null
);

$currentUserConfirmed = $isOwner
    ? $ownerConfirmed
    : $participantConfirmed;

$isReturned = (
    $conversation['returned_at'] !== null
);

$isActive = (
    $conversation['status'] === 'active'
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Chat with <?= e($otherUserName) ?> | KSITM Lost and Found
    </title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #F5F7FA;
        }

        .chat-container {
            max-width: 850px;
            margin: 35px auto;
            padding: 15px;
        }

        .chat-header {
            background: #102A72;
            color: #FFFFFF;
            padding: 22px;
            border-radius: 12px 12px 0 0;
        }

        .chat-header h1 {
            margin: 0 0 8px;
            font-size: 22px;
            overflow-wrap: anywhere;
        }

        .chat-header p {
            margin: 7px 0;
            color: #E5EAF5;
        }

        .chat-status {
            display: inline-block;
            margin-top: 8px;
            padding: 5px 10px;
            border-radius: 20px;
            background: rgba(255,255,255,0.15);
            color: #FFFFFF;
            font-size: 12px;
        }

        .chat-body {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            padding: 20px;
            min-height: 300px;
            max-height: 600px;
            overflow-y: auto;
        }

        .message-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .chat-message {
            max-width: 78%;
            padding: 12px 15px;
            border-radius: 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
            white-space: normal;
        }

        .message-mine {
            align-self: flex-end;
            background: #FFF1E5;
            color: #333333;
            border: 1px solid #F8D8BA;
        }

        .message-other {
            align-self: flex-start;
            background: #F1F4F9;
            color: #333333;
            border: 1px solid #E5E7EB;
        }

        .message-sender {
            font-size: 12px;
            font-weight: bold;
            color: #102A72;
            margin-bottom: 5px;
        }

        .message-content {
            white-space: pre-wrap;
        }

        .message-time {
            display: block;
            font-size: 11px;
            color: #777777;
            margin-top: 7px;
        }

        .read-status {
            color: #216E39;
            font-weight: bold;
        }

        .chat-form {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-top: none;
            padding: 18px;
            border-radius: 0 0 12px 12px;
        }

        .chat-form textarea {
            width: 100%;
            min-height: 90px;
            padding: 12px;
            border: 1px solid #D1D5DB;
            border-radius: 8px;
            font: inherit;
            resize: vertical;
            box-sizing: border-box;
        }

        .chat-button {
            margin-top: 10px;
            padding: 12px 20px;
            background: #F58220;
            color: #FFFFFF;
            border: none;
            border-radius: 7px;
            font-weight: bold;
            cursor: pointer;
        }

        .chat-button:hover {
            background: #D96F0B;
        }

        .chat-button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .notice {
            padding: 13px;
            margin: 15px 0;
            border-radius: 7px;
            line-height: 1.6;
        }

        .notice-success {
            background: #E8F5E9;
            color: #216E39;
        }

        .notice-error {
            background: #FDECEC;
            color: #B42318;
        }

        .notice-info {
            background: #EEF3FC;
            color: #102A72;
        }

        .return-section {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
        }

        .return-section h2 {
            color: #102A72;
            font-size: 19px;
        }

        .confirmation-list {
            line-height: 2;
            color: #333333;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            color: #102A72;
            font-weight: bold;
            text-decoration: none;
        }

        .empty-chat {
            text-align: center;
            color: #777777;
            padding: 70px 10px;
        }

        .chat-connection {
            font-size: 12px;
            color: #E5EAF5;
            margin-top: 8px;
        }

        @media (max-width: 600px) {

            .chat-message {
                max-width: 90%;
            }

            .chat-container {
                margin: 15px auto;
                padding: 10px;
            }

            .chat-body {
                padding: 14px;
            }

        }

    </style>

</head>

<body>

<div
    class="chat-container"
    id="chatApp"
    data-conversation-id="<?= (int) $conversationId ?>"
    data-user-id="<?= $userId ?>"
    data-last-message-id="<?= $lastMessageId ?>"
    data-api-url="chat-api.php"
>

    <a href="inbox.php" class="back-link">
        &larr; Back to Inbox
    </a>

    <div class="chat-header">

        <h1>
            Conversation with <?= e($otherUserName) ?>
        </h1>

        <p>
            <strong>Item:</strong>
            <?= e($conversation['item_title']) ?>
        </p>

        <p>
            <?= strtoupper(e($conversation['item_type'])) ?> REPORT
        </p>

        <p>
            <strong>Reporter:</strong>
            <?= e($conversation['owner_name']) ?>
        </p>

        <p>
            <strong>Participant:</strong>
            <?= e($conversation['participant_name']) ?>
        </p>

        <span class="chat-status" id="conversationStatus">
            <?= $isActive ? 'Active Conversation' : 'Closed Conversation' ?>
        </span>

        <p class="chat-connection" id="connectionStatus">
            Live chat is connecting...
        </p>

    </div>

    <?php if (isset($_GET['sent'])): ?>

        <div class="notice notice-success">
            Your message has been sent.
        </div>

    <?php endif; ?>

    <?php if (isset($_GET['confirmed'])): ?>

        <div class="notice notice-success">
            Your return confirmation has been recorded.
        </div>

    <?php endif; ?>

    <?php foreach ($errors as $error): ?>

        <div class="notice notice-error">
            <?= e($error) ?>
        </div>

    <?php endforeach; ?>

    <div class="chat-body" id="chatBody">

        <div class="message-list" id="messageList">

            <?php if (!$messages): ?>

                <div class="empty-chat" id="emptyChat">
                    <h3>No messages yet</h3>
                    <p>Start the conversation by sending a message.</p>
                </div>

            <?php else: ?>

                <?php foreach ($messages as $message): ?>

                    <?php
                    $isMine = (
                        (int) $message['sender_id'] === $userId
                    );
                    ?>

                    <div
                        class="chat-message <?= $isMine ? 'message-mine' : 'message-other' ?>"
                        data-message-id="<?= (int) $message['id'] ?>"
                    >

                        <div class="message-sender">
                            <?= $isMine ? 'You' : e($message['full_name']) ?>
                        </div>

                        <div class="message-content">
                            <?= e($message['message']) ?>
                        </div>

                        <span class="message-time">

                            <?= e($message['created_at']) ?>

                            <?php if ($isMine && $message['read_at'] !== null): ?>
                                <span class="read-status"> · Read</span>
                            <?php endif; ?>

                        </span>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

    <?php if ($isActive): ?>

        <div class="chat-form" id="chatFormContainer">

            <form method="POST" id="chatForm">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrfToken) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="send_message"
                >

                <textarea
                    name="message"
                    id="messageInput"
                    maxlength="5000"
                    required
                    placeholder="Write your message..."
                ></textarea>

                <button
                    type="submit"
                    class="chat-button"
                    id="sendButton"
                >
                    Send Message
                </button>

                <div
                    id="sendError"
                    class="notice notice-error"
                    style="display:none;"
                ></div>

            </form>

        </div>

    <?php else: ?>

        <div class="notice notice-info" id="chatClosedNotice">
            This conversation is closed. New messages cannot be sent.
        </div>

    <?php endif; ?>

    <div
        class="return-section"
        id="returnSection"
        data-is-owner="<?= $isOwner ? '1' : '0' ?>"
    >

        <h2>Item Return Confirmation</h2>

        <p>
            When the item has been successfully returned,
            both people should confirm it here.
        </p>

        <div class="confirmation-list">

            <p>
                <strong>Reporter:</strong>
                <span id="ownerConfirmation">
                    <?= $ownerConfirmed ? 'Confirmed' : 'Not confirmed yet' ?>
                </span>
            </p>

            <p>
                <strong>Participant:</strong>
                <span id="participantConfirmation">
                    <?= $participantConfirmed ? 'Confirmed' : 'Not confirmed yet' ?>
                </span>
            </p>

        </div>

        <div id="returnStatus">

            <?php if ($isReturned): ?>

                <div class="notice notice-success">
                    Both people have confirmed the return.
                    This item has been marked as returned.
                </div>

            <?php elseif (!$isActive): ?>

                <div class="notice notice-info">
                    This conversation is closed.
                </div>

            <?php elseif ($currentUserConfirmed): ?>

                <div class="notice notice-info">
                    You have confirmed the return.
                    Waiting for the other person to confirm.
                </div>

            <?php else: ?>

                <form method="POST" id="confirmReturnForm">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="confirm_return"
                    >

                    <button type="submit" class="chat-button">
                        Confirm Item Returned
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </div>

</div>

<script>

(function () {
    'use strict';

    const app = document.getElementById('chatApp');

    if (!app) {
        return;
    }

    const conversationId = app.dataset.conversationId;
    const userId = Number(app.dataset.userId);
    const apiUrl = app.dataset.apiUrl;

    let lastMessageId = Number(app.dataset.lastMessageId || 0);
    let polling = false;
    let sending = false;

    const chatBody = document.getElementById('chatBody');
    const messageList = document.getElementById('messageList');
    const connectionStatus = document.getElementById('connectionStatus');
    const conversationStatus = document.getElementById('conversationStatus');

    const chatForm = document.getElementById('chatForm');
    const messageInput = document.getElementById('messageInput');
    const sendButton = document.getElementById('sendButton');
    const sendError = document.getElementById('sendError');

    const returnSection = document.getElementById('returnSection');
    const returnStatus = document.getElementById('returnStatus');

    const ownerConfirmation = document.getElementById('ownerConfirmation');
    const participantConfirmation = document.getElementById('participantConfirmation');

    const csrfInput = chatForm
        ? chatForm.querySelector('input[name="csrf_token"]')
        : null;

    /*
    |--------------------------------------------------------------------------
    | SCROLL TO LATEST MESSAGE
    |--------------------------------------------------------------------------
    */

    function scrollToBottom() {
        chatBody.scrollTop = chatBody.scrollHeight;
    }

    /*
    |--------------------------------------------------------------------------
    | REMOVE EMPTY MESSAGE NOTICE
    |--------------------------------------------------------------------------
    */

    function removeEmptyMessage() {
        const empty = document.getElementById('emptyChat');

        if (empty) {
            empty.remove();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | APPEND MESSAGE SAFELY
    |--------------------------------------------------------------------------
    */

    function appendMessage(message) {

        const messageId = Number(message.id);

        if (!messageId) {
            return;
        }

        if (
            messageList.querySelector(
                '[data-message-id="' + messageId + '"]'
            )
        ) {
            return;
        }

        removeEmptyMessage();

        const isMine = Number(message.sender_id) === userId;

        const wrapper = document.createElement('div');

        wrapper.className = 'chat-message ' +
            (isMine ? 'message-mine' : 'message-other');

        wrapper.dataset.messageId = messageId;

        const sender = document.createElement('div');

        sender.className = 'message-sender';
        sender.textContent = isMine
            ? 'You'
            : String(message.full_name || 'User');

        const content = document.createElement('div');

        content.className = 'message-content';
        content.textContent = String(message.message || '');

        const time = document.createElement('span');

        time.className = 'message-time';
        time.textContent = String(message.created_at || '');

        wrapper.appendChild(sender);
        wrapper.appendChild(content);
        wrapper.appendChild(time);

        messageList.appendChild(wrapper);

        lastMessageId = Math.max(
            lastMessageId,
            messageId
        );

        scrollToBottom();
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE READ RECEIPTS
    |--------------------------------------------------------------------------
    */

    function updateReadReceipts(readIds) {

        if (!Array.isArray(readIds)) {
            return;
        }

        readIds.forEach(function (id) {

            const message = messageList.querySelector(
                '[data-message-id="' + Number(id) + '"]'
            );

            if (!message || !message.classList.contains('message-mine')) {
                return;
            }

            const time = message.querySelector('.message-time');

            if (!time || time.querySelector('.read-status')) {
                return;
            }

            const read = document.createElement('span');

            read.className = 'read-status';
            read.textContent = ' · Read';

            time.appendChild(read);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE CONVERSATION AND RETURN STATUS
    |--------------------------------------------------------------------------
    */

    function updateConversationState(state) {

        if (!state) {
            return;
        }

        const active = state.status === 'active';
        const returned = state.returned_at !== null;

        conversationStatus.textContent = active
            ? 'Active Conversation'
            : 'Closed Conversation';

        ownerConfirmation.textContent =
            state.owner_confirmed_return_at !== null
                ? 'Confirmed'
                : 'Not confirmed yet';

        participantConfirmation.textContent =
            state.participant_confirmed_return_at !== null
                ? 'Confirmed'
                : 'Not confirmed yet';

        if (!active) {

            const formContainer = document.getElementById(
                'chatFormContainer'
            );

            if (formContainer) {
                formContainer.remove();
            }

            let closedNotice = document.getElementById(
                'chatClosedNotice'
            );

            if (!closedNotice) {

                closedNotice = document.createElement('div');

                closedNotice.id = 'chatClosedNotice';
                closedNotice.className = 'notice notice-info';

                closedNotice.textContent =
                    'This conversation is closed. New messages cannot be sent.';

                returnSection.parentNode.insertBefore(
                    closedNotice,
                    returnSection
                );
            }

            if (returned) {

                returnStatus.innerHTML = '';

                const notice = document.createElement('div');

                notice.className = 'notice notice-success';

                notice.textContent =
                    'Both people have confirmed the return. This item has been marked as returned.';

                returnStatus.appendChild(notice);

            } else {

                returnStatus.innerHTML = '';

                const notice = document.createElement('div');

                notice.className = 'notice notice-info';
                notice.textContent = 'This conversation is closed.';

                returnStatus.appendChild(notice);
            }

            return;
        }

        const isOwner = returnSection.dataset.isOwner === '1';

        const currentUserConfirmed = isOwner
            ? state.owner_confirmed_return_at !== null
            : state.participant_confirmed_return_at !== null;

        if (currentUserConfirmed) {

            const existingForm = document.getElementById(
                'confirmReturnForm'
            );

            if (existingForm) {
                existingForm.remove();
            }

            if (!returnStatus.querySelector('.notice')) {

                const notice = document.createElement('div');

                notice.className = 'notice notice-info';

                notice.textContent =
                    'You have confirmed the return. Waiting for the other person to confirm.';

                returnStatus.appendChild(notice);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | POLL FOR NEW MESSAGES
    |--------------------------------------------------------------------------
    */

    async function pollMessages() {

        if (polling || document.hidden) {
            return;
        }

        polling = true;

        try {

            const url = apiUrl +
                '?action=poll' +
                '&conversation_id=' + encodeURIComponent(conversationId) +
                '&after=' + encodeURIComponent(lastMessageId);

            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json'
                }
            });

            if (!response.ok) {
                throw new Error('Unable to update chat.');
            }

            const data = await response.json();

            if (!data.success) {
                throw new Error(data.message || 'Chat update failed.');
            }

            if (Array.isArray(data.messages)) {

                data.messages.forEach(function (message) {
                    appendMessage(message);
                });
            }

            updateReadReceipts(data.read_ids);
            updateConversationState(data.conversation);

            connectionStatus.textContent = 'Live chat connected';

        } catch (error) {

            connectionStatus.textContent =
                'Connection interrupted. Reconnecting...';

        } finally {

            polling = false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SEND MESSAGE USING AJAX
    |--------------------------------------------------------------------------
    */

    if (chatForm) {

        chatForm.addEventListener('submit', async function (event) {

            event.preventDefault();

            if (sending) {
                return;
            }

            const message = messageInput.value.trim();

            if (!message) {
                return;
            }

            if (message.length > 5000) {

                sendError.textContent =
                    'Maximum message length is 5000 characters.';

                sendError.style.display = 'block';

                return;
            }

            sending = true;
            sendButton.disabled = true;
            sendButton.textContent = 'Sending...';

            sendError.style.display = 'none';

            try {

                const formData = new FormData();

                formData.append('action', 'send_message');
                formData.append('csrf_token', csrfInput.value);
                formData.append('message', message);

                const response = await fetch(
                    apiUrl + '?conversation_id=' +
                    encodeURIComponent(conversationId),
                    {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json'
                        }
                    }
                );

                const data = await response.json();

                if (!response.ok || !data.success) {
                    throw new Error(
                        data.message || 'Unable to send message.'
                    );
                }

                messageInput.value = '';

                await pollMessages();

            } catch (error) {

                sendError.textContent =
                    error.message || 'Unable to send message.';

                sendError.style.display = 'block';

            } finally {

                sending = false;
                sendButton.disabled = false;
                sendButton.textContent = 'Send Message';
                messageInput.focus();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | INITIALIZE LIVE CHAT
    |--------------------------------------------------------------------------
    */

    scrollToBottom();

    pollMessages();

    setInterval(function () {
        pollMessages();
    }, 3000);

    document.addEventListener('visibilitychange', function () {

        if (!document.hidden) {
            pollMessages();
        }
    });

})();

</script>

</body>
</html>
