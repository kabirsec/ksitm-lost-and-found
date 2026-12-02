<?php

require_once __DIR__ . '/../app/middleware/auth.php';
require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$errors = [];

$title = '';
$description = '';
$location = '';
$itemDate = date('Y-m-d');

$itemType = $_GET['type'] ?? 'lost';

if (!in_array($itemType, ['lost', 'found'], true)) {
    $itemType = 'lost';
}

$categoryId = '';

$categories = $pdo->query("
    SELECT id, name FROM categories ORDER BY name ASC
")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $itemDate = $_POST['item_date'] ?? '';
    $itemType = $_POST['item_type'] ?? '';
    $categoryId = $_POST['category_id'] ?? '';

    // CSRF validation
    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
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
    $categoryNumber = filter_var($categoryId, FILTER_VALIDATE_INT);

    if (!$categoryNumber || $categoryNumber < 1) {
        $errors[] = 'Please select a valid category.';
    } else {
        $checkCategory = $pdo->prepare("
            SELECT id FROM categories WHERE id = ?
        ");
        $checkCategory->execute([$categoryNumber]);

        if (!$checkCategory->fetch()) {
            $errors[] = 'Selected category does not exist.';
        }
    }

    // Validate optional image
    $imageName = null;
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

                $imageName = bin2hex(random_bytes(20))
                    . '.' . $allowedTypes[$mime];

                $temporaryImage = $tmpFile;
            }
        }
    }

    // Save report
    if (empty($errors)) {

        $uploadDirectory = APP_ROOT . '/storage/uploads/items';

        if (!is_dir($uploadDirectory) ||
            !is_writable($uploadDirectory)) {

            $errors[] = 'Image storage folder is not available.';

        } else {

            $savedImage = null;

            try {

                if ($imageName !== null) {

                    $destination = $uploadDirectory . '/' . $imageName;

                    if (!move_uploaded_file($temporaryImage, $destination)) {
                        throw new RuntimeException('Image could not be saved.');
                    }

                    $savedImage = $imageName;
                }

                $stmt = $pdo->prepare("
                    INSERT INTO items (
                        user_id,
                        category_id,
                        title,
                        description,
                        item_type,
                        location,
                        item_date,
                        image
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $_SESSION['user_id'],
                    $categoryNumber,
                    $title,
                    $description,
                    $itemType,
                    $location,
                    $itemDate,
                    $savedImage
                ]);

                header('Location: my-reports.php?success=1');
                exit;

            } catch (Throwable $exception) {

                if ($savedImage !== null) {
                    $savedPath = $uploadDirectory . '/' . $savedImage;

                    if (is_file($savedPath)) {
                        unlink($savedPath);
                    }
                }

                error_log($exception->getMessage());
                $errors[] = 'Unable to save your report. Please try again.';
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

    <title>Report Item | KSITM Lost and Found</title>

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
    </style>

</head>

<body>

<main class="auth-container">

    <div class="auth-card">

        <span class="eyebrow">KSITM LOST AND FOUND</span>

        <h1>Report an Item</h1>

        <p class="auth-subtitle">
            Provide details about the item you lost or found.
        </p>

        <?php foreach ($errors as $error): ?>

            <div class="error-message">
                <?= e($error) ?>
            </div>

        <?php endforeach; ?>


        <form method="POST"
              enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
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
                placeholder="Example: Black School Bag"
                value="<?= e($title) ?>"
            >


            <label>Category</label>

            <select name="category_id" required>

                <option value="">Select Category</option>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?= e($category['id']) ?>"
                        <?= (string)$categoryId === (string)$category['id'] ? 'selected' : '' ?>
                    >
                        <?= e($category['name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>


            <label>Description</label>

            <textarea
                name="description"
                rows="5"
                required
                placeholder="Describe the item and its identifying features..."
            ><?= e($description) ?></textarea>


            <label>Location</label>

            <input
                type="text"
                name="location"
                maxlength="150"
                required
                placeholder="Where was it lost or found?"
                value="<?= e($location) ?>"
            >


            <label>Date Lost or Found</label>

            <input
                type="date"
                name="item_date"
                max="<?= date('Y-m-d') ?>"
                required
                value="<?= e($itemDate) ?>"
            >


            <label>Upload Item Image (Optional)</label>

            <input
                type="file"
                name="image"
                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
            >

            <p class="upload-note">
                JPG, PNG or WEBP only. Maximum image size: 5MB.
            </p>


            <button type="submit"
                    class="primary-btn"
                    style="width:100%;margin-top:20px;">

                Submit Report

            </button>

        </form>


        <p class="auth-switch">
            <a href="dashboard.php">Back to Dashboard</a>
        </p>

    </div>

</main>

</body>
</html>
