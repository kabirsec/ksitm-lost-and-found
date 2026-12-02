<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| KSITM LOST AND FOUND - CHAT API
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$userId = (int) $_SESSION['user_id'];

function chatApiResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function chatApiError(string $message, int $status = 400): void
{
    chatApiResponse([
        'success' => false,
        'message' => $message
    ], $status);
}

/*
|--------------------------------------------------------------------------
| INBOX SUMMARY
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'GET' &&
    ($_GET['action'] ?? '') === 'inbox'
) {
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS unread_count
        FROM messages m
        INNER JOIN conversations c
            ON c.id = m.conversation_id
        WHERE (
            c.owner_id = ?
            OR c.participant_id = ?
        )
        AND m.sender_id != ?
        AND m.read_at IS NULL
    ");

    $stmt->execute([
        $userId,
        $userId,
        $userId
    ]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    chatApiResponse([
        'success' => true,
        'unread_count' => (int) $result['unread_count']
    ]);
}

/*
|--------------------------------------------------------------------------
| VALIDATE CONVERSATION
|--------------------------------------------------------------------------
*/

$conversationId = filter_input(
    INPUT_GET,
    'conversation_id',
    FILTER_VALIDATE_INT
);

if (!$conversationId || $conversationId < 1) {
    chatApiError('Invalid conversation.', 404);
}

$stmt = $pdo->prepare("
    SELECT *
    FROM conversations
    WHERE id = ?
      AND (
          owner_id = ?
          OR participant_id = ?
      )
    LIMIT 1
");

$stmt->execute([
    $conversationId,
    $userId,
    $userId
]);

$conversation = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$conversation) {
    chatApiError('Conversation not found.', 404);
}

/*
|--------------------------------------------------------------------------
| SEND MESSAGE
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'send_message'
) {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    if (
        $sessionToken === '' ||
        !hash_equals($sessionToken, $postedToken)
    ) {
        chatApiError('Invalid security token.', 403);
    }

    $message = trim((string) ($_POST['message'] ?? ''));

    $messageLength = function_exists('mb_strlen')
        ? mb_strlen($message, 'UTF-8')
        : strlen($message);

    if ($conversation['status'] !== 'active') {
        chatApiError('This conversation is closed.', 409);
    }

    if ($message === '') {
        chatApiError('Please enter a message.');
    }

    if ($messageLength > 5000) {
        chatApiError('Maximum message length is 5000 characters.');
    }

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

        $locked = $lock->fetch(PDO::FETCH_ASSOC);

        if (!$locked || $locked['status'] !== 'active') {
            throw new RuntimeException('Conversation is closed.');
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

        $messageId = (int) $pdo->lastInsertId();

        $update = $pdo->prepare("
            UPDATE conversations
            SET last_message_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");

        $update->execute([$conversationId]);

        $pdo->commit();

        chatApiResponse([
            'success' => true,
            'message_id' => $messageId
        ]);

    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        ksitm_log_error(
            'Chat API send failed: ' . $exception->getMessage()
        );

        chatApiError('Unable to send message. Please try again.', 500);
    }
}

/*
|--------------------------------------------------------------------------
| FETCH NEW MESSAGES AND READ RECEIPTS
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'GET' &&
    ($_GET['action'] ?? '') === 'poll'
) {
    $afterId = filter_input(
        INPUT_GET,
        'after',
        FILTER_VALIDATE_INT
    );

    $afterId = max(0, (int) $afterId);

    /*
    | Mark incoming messages as read.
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
    | Fetch new messages.
    */

    $messagesStmt = $pdo->prepare("
        SELECT
            m.id,
            m.sender_id,
            m.message,
            m.created_at,
            m.read_at,
            u.full_name
        FROM messages m
        INNER JOIN users u
            ON u.id = m.sender_id
        WHERE m.conversation_id = ?
          AND m.id > ?
        ORDER BY m.id ASC
        LIMIT 100
    ");

    $messagesStmt->execute([
        $conversationId,
        $afterId
    ]);

    $messages = $messagesStmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    | Fetch read receipts for the current user's messages.
    */

    $readStmt = $pdo->prepare("
        SELECT id
        FROM messages
        WHERE conversation_id = ?
          AND sender_id = ?
          AND read_at IS NOT NULL
        ORDER BY id DESC
        LIMIT 200
    ");

    $readStmt->execute([
        $conversationId,
        $userId
    ]);

    $readIds = array_map(
        'intval',
        $readStmt->fetchAll(PDO::FETCH_COLUMN)
    );

    /*
    | Get updated return confirmation status.
    */

    $stateStmt = $pdo->prepare("
        SELECT
            status,
            owner_confirmed_return_at,
            participant_confirmed_return_at,
            returned_at
        FROM conversations
        WHERE id = ?
    ");

    $stateStmt->execute([$conversationId]);

    $state = $stateStmt->fetch(PDO::FETCH_ASSOC);

    chatApiResponse([
        'success' => true,
        'messages' => $messages,
        'read_ids' => $readIds,
        'conversation' => $state
    ]);
}

chatApiError('Invalid API request.', 400);
