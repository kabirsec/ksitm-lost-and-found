<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/database.php';

$userId = (int) $_SESSION['user_id'];

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function edit_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$errors = [];
$reportId = filter_var(
    $_GET['id'] ?? $_POST['item_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$reportId || $reportId < 1) {
    http_response_code(404);
    exit('Invalid report ID.');
}

// Fetch report belonging to the logged-in user
$stmt = $pdo->prepare("
    SELECT *
    FROM items
    WHERE id = ?
      AND user_id = ?
      AND deleted_at IS NULL
      AND archived_at IS NULL
    LIMIT 1
");

$stmt->execute([$reportId, $userId]);
$report = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$report) {
    http_response_code(404);
    exit('Report not found or you do not have permission to edit it.');
}

// Existing report values
$title = $report['title'];
$description = $report['description'];
$location = $report['location'];
$itemDate = $report['item_date'];
$itemType = $report['item_type'];
$categoryId = (string) $report['category_id'];

// Fetch categories
$categories = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $itemDate = $_POST['item_date'] ?? '';
    $itemType = $_POST['item_type'] ?? '';
    $categoryId = $_POST['category_id'] ?? '';

    // CSRF validation
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Invalid security token. Please refresh the page.';
    }

    // Validate item type
    if (!in_array($itemType, ['lost', 'found'], true)) {
        $errors[] = 'Please select a valid report type.';
    }

    // Validate title
    if (strlen($title) < 3 || strlen($title) > 150) {
        $errors[] = 'Title must be between 3 and 150 characters.';
    }

    // Validate description
    if (strlen($description) < 10) {
        $errors[] = 'Description must contain at least 10 characters.';
    }

    // Validate location
    if (strlen($location) < 3 || strlen($location) > 150) {
        $errors[] = 'Location must be between 3 and 150 characters.';
    }

    // Validate date
    $dateObject = DateTime::createFromFormat('!Y-m-d', $itemDate);

    if (
        !$dateObject ||
        $dateObject->format('Y-m-d') !== $itemDate ||
        $itemDate > date('Y-m-d')
    ) {
        $errors[] = 'Please enter a valid date that is not in the future.';
    }

    // Validate category
    $categoryNumber = filter_var(
        $categoryId,
        FILTER_VALIDATE_INT
    );

    if (!$categoryNumber || $categoryNumber < 1) {
        $errors[] = 'Please select a valid category.';
    } else {
        $checkCategory = $pdo->prepare("
            SELECT id
            FROM categories
            WHERE id = ?
            LIMIT 1
        ");

        $checkCategory->execute([$categoryNumber]);

        if (!$checkCategory->fetch()) {
            $errors[] = 'Selected category does not exist.';
        }
    }

    // Keep the existing image unless a new one is uploaded.
    $newImageName = null;
    $temporaryImage = null;

    if (
        isset($_FILES['image']) &&
        $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Image upload failed. Please try again.';

        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Image must not be larger than 5MB.';

        } else {

            $tmpFile = $_FILES['image']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpFile);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (
                !is_uploaded_file($tmpFile) ||
                !isset($allowedTypes[$mime]) ||
                getimagesize($tmpFile) === false
            ) {
                $errors[] = 'Only valid JPG, PNG and WEBP images are allowed.';

            } else {

                $newImageName = bin2hex(random_bytes(20))
                    . '.' . $allowedTypes[$mime];

                $temporaryImage = $tmpFile;
            }
        }
    }

    // Save changes
    if (empty($errors)) {

        $uploadDirectory = APP_ROOT . '/storage/uploads/items';

        if (
            !is_dir($uploadDirectory) ||
            !is_writable($uploadDirectory)
        ) {
            $errors[] = 'Image storage folder is not available.';

        } else {

            $savedImage = null;

            try {

                // Save new image if uploaded
                if ($newImageName !== null) {

                    $destination = $uploadDirectory . '/' . $newImageName;

                    if (!move_uploaded_file($temporaryImage, $destination)) {
                        throw new RuntimeException(
                            'New image could not be saved.'
                        );
                    }

                    $savedImage = $newImageName;
                }

                // Update only editable fields.
                // Ownership and deletion checks are repeated in SQL.
                $stmt = $pdo->prepare("
                    UPDATE items
                    SET
                        category_id = ?,
                        title = ?,
                        description = ?,
                        item_type = ?,
                        location = ?,
                        item_date = ?,
                        image = COALESCE(?, image)
                    WHERE id = ?
                      AND user_id = ?
                      AND deleted_at IS NULL
                      AND archived_at IS NULL
                ");

                $stmt->execute([
                    $categoryNumber,
                    $title,
                    $description,
                    $itemType,
                    $location,
                    $itemDate,
                    $savedImage,
                    $reportId,
                    $userId
                ]);

                if ($stmt->rowCount() === 0) {

                    // Confirm that the report still exists and is editable.
                    $verify = $pdo->prepare("
                        SELECT id
                        FROM items
                        WHERE id = ?
                          AND user_id = ?
                          AND deleted_at IS NULL
                          AND archived_at IS NULL
                        LIMIT 1
                    ");

                    $verify->execute([$reportId, $userId]);

                    if (!$verify->fetch()) {
                        throw new RuntimeException(
                            'This report can no longer be edited.'
                        );
                    }
                }

                // Remove previous image only after successful database update.
                if ($savedImage !== null && !empty($report['image'])) {

                    $oldImagePath = $uploadDirectory . '/'
                        . basename($report['image']);

                    if (
                        is_file($oldImagePath) &&
                        $report['image'] !== $savedImage
                    ) {
                        unlink($oldImagePath);
                    }
                }

                $_SESSION['report_message'] =
                    'Your report has been updated successfully.';

                $_SESSION['report_message_type'] = 'success';

                header('Location: my-reports.php');
                exit;

            } catch (Throwable $exception) {

                // Remove newly uploaded image if the update fails.
                if ($savedImage !== null) {

                    $newImagePath = $uploadDirectory . '/' . $savedImage;

                    if (is_file($newImagePath)) {
                        unlink($newImagePath);
                    }
                }

                error_log(
                    'Edit Report Error: ' . $exception->getMessage()
                );

                $errors[] = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Unable to update your report. Please try again.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Edit Report | KSITM Lost and Found</title>

    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/auth.css">

    <style>

        .auth-card input[type="file"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #E5E7EB;
            border-radius: 6px;
            background: #FFFFFF;
        }

        .upload-note {
            color: #666;
            font-size: 13px;
            margin-top: 7px;
        }

        .current-image {
            margin: 12px 0 18px;
        }

        .current-image img {
            display: block;
            max-width: 100%;
            width: 220px;
            max-height: 220px;
            object-fit: contain;
            border: 1px solid #E5E7EB;
            border-radius: 8px;
            background: #F5F7FA;
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 20px;
        }

        .cancel-btn {
            display: inline-block;
            padding: 12px 18px;
            border: 1px solid #D1D5DB;
            border-radius: 7px;
            color: #102A72;
            text-decoration: none;
            text-align: center;
            font-weight: bold;
        }

        .form-actions button {
            flex: 1;
        }

        @media (max-width: 500px) {
            .form-actions {
                flex-direction: column;
            }
        }

    </style>

</head>

<body>

<main class="auth-container">

    <div class="auth-card">

        <span class="eyebrow">KSITM LOST AND FOUND</span>

        <h1>Edit Report</h1>

        <p class="auth-subtitle">
            Update the information about your lost or found item.
        </p>

        <?php foreach ($errors as $error): ?>

            <div class="error-message">
                <?= edit_h($error) ?>
            </div>

        <?php endforeach; ?>

        <form method="POST" enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= edit_h($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="item_id"
                value="<?= (int) $reportId ?>"
            >

            <label>Report Type</label>

            <select name="item_type" required>

                <option value="lost"
                    <?= $itemType === 'lost' ? 'selected' : '' ?>>
                    Lost Item
                </option>

                <option value="found"
                    <?= $itemType === 'found' ? 'selected' : '' ?>>
                    Found Item
                </option>

            </select>

            <label>Item Title</label>

            <input
                type="text"
                name="title"
                maxlength="150"
                required
                value="<?= edit_h($title) ?>"
            >

            <label>Category</label>

            <select name="category_id" required>

                <option value="">Select Category</option>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?= (int) $category['id'] ?>"
                        <?= $categoryId === (string) $category['id']
                            ? 'selected'
                            : '' ?>
                    >
                        <?= edit_h($category['name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <label>Description</label>

            <textarea
                name="description"
                rows="5"
                required
            ><?= edit_h($description) ?></textarea>

            <label>Location</label>

            <input
                type="text"
                name="location"
                maxlength="150"
                required
                value="<?= edit_h($location) ?>"
            >

            <label>Date Lost or Found</label>

            <input
                type="date"
                name="item_date"
                max="<?= date('Y-m-d') ?>"
                required
                value="<?= edit_h($itemDate) ?>"
            >

            <label>Current Item Image</label>

            <?php if (!empty($report['image'])): ?>

                <div class="current-image">

                    <img
                        src="item-image.php?id=<?= (int) $reportId ?>"
                        alt="Current item image"
                    >

                </div>

            <?php else: ?>

                <p class="upload-note">
                    No image has been uploaded for this report.
                </p>

            <?php endif; ?>

            <label>Upload New Image (Optional)</label>

            <input
                type="file"
                name="image"
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            >

            <p class="upload-note">
                JPG, PNG or WEBP only. Maximum image size: 5MB.
                Leave this empty to keep your current image.
            </p>

            <div class="form-actions">

                <button
                    type="submit"
                    class="primary-btn"
                    style="margin:0;"
                >
                    Save Changes
                </button>

                <a href="my-reports.php" class="cancel-btn">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</main>

</body>
</html>
