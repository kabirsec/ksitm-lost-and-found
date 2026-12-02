<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

// Validate item ID
$itemId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($itemId === false || $itemId === null || $itemId < 1) {
    http_response_code(404);
    exit;
}

// Fetch item image
$stmt = $pdo->prepare("
    SELECT image
    FROM items
    WHERE id = ?
    AND status IN ('open', 'matched')
    AND deleted_at IS NULL
    AND archived_at IS NULL
    LIMIT 1
");

$stmt->execute([$itemId]);

$item = $stmt->fetch();

if (!$item || empty($item['image'])) {
    http_response_code(404);
    exit;
}

// Validate filename
$filename = basename($item['image']);

if ($filename !== $item['image']) {
    http_response_code(404);
    exit;
}

// Build image path
$uploadDirectory = APP_ROOT . '/storage/uploads/items/';
$filePath = $uploadDirectory . $filename;

// Check file existence
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit;
}

// Detect actual MIME type
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($filePath);

// Allowed image types
$allowedTypes = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp'
];

$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

// Validate extension and MIME type
if (
    !isset($allowedTypes[$extension]) ||
    $mime !== $allowedTypes[$extension]
) {
    http_response_code(415);
    exit;
}

// Send image response
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');

readfile($filePath);
exit;
