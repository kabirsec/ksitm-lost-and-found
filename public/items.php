<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Get search filters
$search = trim($_GET['search'] ?? '');
$type = $_GET['type'] ?? '';
$category = $_GET['category'] ?? '';

// Validate type
if (!in_array($type, ['lost', 'found'], true)) {
    $type = '';
}

// Validate category
$categoryId = filter_var($category, FILTER_VALIDATE_INT);

if ($categoryId === false || $categoryId === null || $categoryId < 1) {
    $categoryId = '';
}

// Load categories
$categories = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY name ASC
")->fetchAll();

// Build items query
$sql = "
    SELECT
        items.*,
        categories.name AS category_name,
        users.full_name
    FROM items
    INNER JOIN categories
        ON items.category_id = categories.id
    INNER JOIN users
        ON items.user_id = users.id
    WHERE items.status IN ('open', 'matched')
    AND items.deleted_at IS NULL
    AND items.archived_at IS NULL
";

$params = [];

// Search
if ($search !== '') {
    $sql .= "
        AND (
            items.title LIKE ?
            OR items.description LIKE ?
            OR items.location LIKE ?
        )
    ";

    $keyword = '%' . $search . '%';

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
}

// Filter by type
if ($type !== '') {
    $sql .= " AND items.item_type = ?";
    $params[] = $type;
}

// Filter by category
if ($categoryId !== '') {
    $sql .= " AND items.category_id = ?";
    $params[] = $categoryId;
}

$sql .= "
    ORDER BY
        items.is_pinned DESC,
        items.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$items = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Browse Items | <?= e(APP_NAME) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #F5F7FA;
        }

        .items-container {
            max-width: 1150px;
            margin: 40px auto;
            padding: 20px;
        }

        .items-heading h1 {
            color: #102A72;
        }

        .search-panel {
            background: #FFFFFF;
            padding: 22px;
            border-radius: 10px;
            margin: 25px 0;
            border: 1px solid #E5E7EB;
        }

        .search-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
        }

        .search-form input,
        .search-form select {
            width: 100%;
            padding: 13px;
            border: 1px solid #E5E7EB;
            border-radius: 6px;
            font: inherit;
            background: #FFFFFF;
        }

        .search-form button {
            background: #F58220;
            color: #FFFFFF;
            border: none;
            border-radius: 6px;
            padding: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        .items-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }

        .item-card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 3px 10px rgba(0,0,0,.04);
            overflow: hidden;
        }

        .item-image {
            width: 100%;
            height: 210px;
            object-fit: cover;
            border-radius: 8px;
            margin: 12px 0;
            background: #F5F7FA;
        }

        .no-image {
            width: 100%;
            height: 150px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #F5F7FA;
            border-radius: 8px;
            color: #777777;
            margin: 12px 0;
        }

        .item-card h3 {
            color: #102A72;
            margin: 12px 0;
        }

        .item-type {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            background: #FFF1E5;
            color: #D96F0B;
            font-size: 12px;
            font-weight: bold;
        }

        .pinned-label {
            display: inline-block;
            margin-left: 5px;
            padding: 6px 10px;
            border-radius: 20px;
            background: #E8EDFF;
            color: #102A72;
            font-size: 12px;
            font-weight: bold;
        }

        .item-details {
            line-height: 1.8;
            color: #444444;
            font-size: 14px;
        }

        .item-description {
            margin: 12px 0;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .empty-items {
            background: #FFFFFF;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
            margin-top: 25px;
        }

        .top-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #102A72;
            text-decoration: none;
            font-weight: bold;
        }

        .clear-link {
            display: inline-block;
            margin-top: 15px;
            color: #102A72;
        }

        .details-btn {
            display: inline-block;
            background: #102A72;
            color: #FFFFFF;
            padding: 11px 18px;
            border-radius: 6px;
            text-decoration: none;
            margin-top: 15px;
            font-weight: bold;
        }

        .details-btn:hover {
            background: #F58220;
        }

    </style>

</head>

<body>

<div class="items-container">

    <a href="index.php" class="top-link">
        &larr; Back to Homepage
    </a>

    <div class="items-heading">

        <h1>Search & Browse Items</h1>

        <p>
            Search for lost and found items reported at KSITM.
        </p>

    </div>

    <div class="search-panel">

        <form method="GET"
              action="items.php"
              class="search-form">

            <input
                type="text"
                name="search"
                placeholder="Search item name or location..."
                value="<?= e($search) ?>"
            >

            <select name="type">

                <option value="">All Item Types</option>

                <option value="lost"
                    <?= $type === 'lost' ? 'selected' : '' ?>>
                    Lost Items
                </option>

                <option value="found"
                    <?= $type === 'found' ? 'selected' : '' ?>>
                    Found Items
                </option>

            </select>

            <select name="category">

                <option value="">All Categories</option>

                <?php foreach ($categories as $cat): ?>

                    <option
                        value="<?= (int) $cat['id'] ?>"
                        <?= (string) $categoryId === (string) $cat['id'] ? 'selected' : '' ?>
                    >
                        <?= e($cat['name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">
                Search Items
            </button>

        </form>

        <a href="items.php" class="clear-link">
            Clear Search
        </a>

    </div>

    <h2 style="color:#102A72;">
        Available Reports (<?= count($items) ?>)
    </h2>

    <?php if (empty($items)): ?>

        <div class="empty-items">

            <h3>No Items Found</h3>

            <p>
                No reports match your search.
                Try another keyword or category.
            </p>

        </div>

    <?php else: ?>

        <div class="items-grid">

            <?php foreach ($items as $item): ?>

                <div class="item-card">

                    <span class="item-type">
                        <?= strtoupper(e($item['item_type'])) ?> ITEM
                    </span>

                    <?php if (!empty($item['is_pinned'])): ?>
                        <span class="pinned-label">
                            PINNED
                        </span>
                    <?php endif; ?>

                    <?php if (!empty($item['image'])): ?>

                        <img
                            src="item-image.php?id=<?= (int) $item['id'] ?>"
                            alt="<?= e($item['title']) ?>"
                            class="item-image"
                            loading="lazy"
                        >

                    <?php else: ?>

                        <div class="no-image">
                            No Image Available
                        </div>

                    <?php endif; ?>

                    <h3><?= e($item['title']) ?></h3>

                    <p class="item-description">
                        <?= nl2br(e($item['description'])) ?>
                    </p>

                    <div class="item-details">

                        <strong>Category:</strong>
                        <?= e($item['category_name']) ?>

                        <br>

                        <strong>Location:</strong>
                        <?= e($item['location']) ?>

                        <br>

                        <strong>Date:</strong>
                        <?= e($item['item_date']) ?>

                        <br>

                        <strong>Reported by:</strong>
                        <?= e($item['full_name']) ?>

                        <br>

                        <strong>Status:</strong>
                        <?= ucfirst(e($item['status'])) ?>

                    </div>

                    <a
                        href="item-details.php?id=<?= (int) $item['id'] ?>"
                        class="details-btn"
                    >
                        View Details
                    </a>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
