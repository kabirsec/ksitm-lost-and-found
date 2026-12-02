<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../app/config/app.php';
require_once __DIR__ . '/../app/config/database.php';

$pageTitle = APP_NAME;

$isLoggedIn = isset($_SESSION['user_id']);
$userName = $_SESSION['user_name'] ?? 'Student';

// Escape output
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Load categories
$categories = $pdo->query("
    SELECT id, name
    FROM categories
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Load recently lost items
$lostStmt = $pdo->prepare("
    SELECT id, title, location, item_date, image
    FROM items
    WHERE item_type = 'lost'
      AND status IN ('open', 'matched')
      AND deleted_at IS NULL
      AND archived_at IS NULL
    ORDER BY created_at DESC
    LIMIT 4
");

$lostStmt->execute();
$lostItems = $lostStmt->fetchAll(PDO::FETCH_ASSOC);

// Load recently found items
$foundStmt = $pdo->prepare("
    SELECT id, title, location, item_date, image
    FROM items
    WHERE item_type = 'found'
      AND status IN ('open', 'matched')
      AND deleted_at IS NULL
      AND archived_at IS NULL
    ORDER BY created_at DESC
    LIMIT 4
");

$foundStmt->execute();
$foundItems = $foundStmt->fetchAll(PDO::FETCH_ASSOC);

// Report links
$reportLostLink = $isLoggedIn
    ? 'report-item.php?type=lost'
    : 'login.php';

$reportFoundLink = $isLoggedIn
    ? 'report-item.php?type=found'
    : 'login.php';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle) ?></title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        body {
            background: #F5F7FA;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .welcome-user {
            color: #102A72;
            font-weight: bold;
        }

        .logout-form {
            display: inline;
        }

        .logout-btn {
            background: #102A72;
            color: white;
            border: none;
            padding: 11px 18px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .item-preview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }

        .preview-card {
            background: white;
            padding: 18px;
            border: 1px solid #E5E7EB;
            border-radius: 10px;
        }

        .preview-card img {
            width: 100%;
            height: 180px;
            object-fit: cover;
            border-radius: 8px;
        }

        .preview-card h3 {
            color: #102A72;
        }

        .preview-card a {
            display: inline-block;
            margin-top: 10px;
            background: #102A72;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 6px;
        }

        .preview-card a:hover {
            background: #F58220;
        }

        .empty-state {
            background: white;
            padding: 25px;
            border-radius: 10px;
            text-align: center;
        }

        .search-form select,
        .search-form input {
            padding: 12px;
            border: 1px solid #E5E7EB;
            border-radius: 6px;
        }

        .search-form button {
            background: #F58220;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

    </style>

</head>

<body>

<header class="navbar">

    <a href="index.php" class="brand">

        <img
            src="assets/images/ksitm-logo.svg"
            alt="KSITM Logo"
        >

        <span>
            KSITM <strong>Lost &amp; Found</strong>
        </span>

    </a>

    <nav class="nav-links">

        <a href="index.php">Home</a>

        <a href="#lost-items">Lost Items</a>

        <a href="#found-items">Found Items</a>

        <a href="#about">About</a>

        <a href="items.php">Browse Items</a>

    </nav>

    <div class="nav-actions">

        <?php if ($isLoggedIn): ?>

            <span class="welcome-user">
                Hi, <?= e($userName) ?>
            </span>

            <a href="dashboard.php" class="login-btn">
                Dashboard
            </a>

            <form
                method="POST"
                action="logout.php"
                class="logout-form"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token'] ?? '') ?>"
                >

                <button type="submit" class="logout-btn">
                    Logout
                </button>

            </form>

        <?php else: ?>

            <a href="login.php" class="login-btn">
                Login
            </a>

            <a href="register.php" class="register-btn">
                Register
            </a>

        <?php endif; ?>

    </div>

</header>

<main>

    <!-- HERO SECTION -->

    <section class="hero">

        <div class="hero-content">

            <span class="eyebrow">
                KSITM STUDENT COMMUNITY
            </span>

            <h1>
                Lost Today,<br>
                <span>Found Tomorrow.</span>
            </h1>

            <p>
                Lost something on campus? Found an item?
                Help reunite lost belongings with their rightful owners
                through KSITM Lost and Found.
            </p>

            <div class="hero-actions">

                <a href="<?= e($reportLostLink) ?>" class="primary-btn">
                    Report Lost Item
                </a>

                <a href="<?= e($reportFoundLink) ?>" class="outline-btn">
                    Report Found Item
                </a>

            </div>

            <?php if (!$isLoggedIn): ?>

                <p>
                    New here?

                    <a href="register.php">
                        Create an account
                    </a>

                    to report an item.
                </p>

            <?php endif; ?>

        </div>

        <div class="hero-image">

            <img
                src="assets/images/ksitm-building.jpg"
                alt="KSITM campus building"
            >

        </div>

    </section>

    <!-- SEARCH SECTION -->

    <section class="search-section">

        <h2>Find Your Missing Item</h2>

        <p>
            Search for lost or found belongings on campus.
        </p>

        <form
            class="search-form"
            action="items.php"
            method="GET"
        >

            <input
                type="search"
                name="search"
                placeholder="Search item name..."
            >

            <select name="category">

                <option value="">
                    All Categories
                </option>

                <?php foreach ($categories as $category): ?>

                    <option value="<?= (int) $category['id'] ?>">
                        <?= e($category['name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">
                Search
            </button>

        </form>

    </section>

    <!-- RECENTLY LOST ITEMS -->

    <section class="items-section" id="lost-items">

        <div class="section-heading">

            <div>

                <span class="eyebrow">
                    MISSING BELONGINGS
                </span>

                <h2>Recently Lost Items</h2>

            </div>

            <a href="items.php?type=lost">
                View All
            </a>

        </div>

        <?php if (empty($lostItems)): ?>

            <div class="empty-state">

                <h3>No lost items to display yet</h3>

                <p>
                    Recently submitted lost-item reports will appear here.
                </p>

            </div>

        <?php else: ?>

            <div class="item-preview-grid">

                <?php foreach ($lostItems as $item): ?>

                    <div class="preview-card">

                        <?php if (!empty($item['image'])): ?>

                            <img
                                src="item-image.php?id=<?= (int) $item['id'] ?>"
                                alt="<?= e($item['title']) ?>"
                                loading="lazy"
                            >

                        <?php endif; ?>

                        <h3>
                            <?= e($item['title']) ?>
                        </h3>

                        <p>
                            <strong>Location:</strong>
                            <?= e($item['location']) ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?= e($item['item_date']) ?>
                        </p>

                        <a href="item-details.php?id=<?= (int) $item['id'] ?>">
                            View Details
                        </a>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <!-- RECENTLY FOUND ITEMS -->

    <section class="items-section" id="found-items">

        <div class="section-heading">

            <div>

                <span class="eyebrow">
                    HELP SOMEONE RECONNECT
                </span>

                <h2>Recently Found Items</h2>

            </div>

            <a href="items.php?type=found">
                View All
            </a>

        </div>

        <?php if (empty($foundItems)): ?>

            <div class="empty-state">

                <h3>No found items to display yet</h3>

                <p>
                    Recently submitted found-item reports will appear here.
                </p>

            </div>

        <?php else: ?>

            <div class="item-preview-grid">

                <?php foreach ($foundItems as $item): ?>

                    <div class="preview-card">

                        <?php if (!empty($item['image'])): ?>

                            <img
                                src="item-image.php?id=<?= (int) $item['id'] ?>"
                                alt="<?= e($item['title']) ?>"
                                loading="lazy"
                            >

                        <?php endif; ?>

                        <h3>
                            <?= e($item['title']) ?>
                        </h3>

                        <p>
                            <strong>Location:</strong>
                            <?= e($item['location']) ?>
                        </p>

                        <p>
                            <strong>Date:</strong>
                            <?= e($item['item_date']) ?>
                        </p>

                        <a href="item-details.php?id=<?= (int) $item['id'] ?>">
                            View Details
                        </a>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <!-- ABOUT SECTION -->

    <section class="about-section" id="about">

        <div>

            <span class="eyebrow">
                OUR COMMUNITY
            </span>

            <h2>
                Making KSITM Campus a Better Place
            </h2>

            <p>
                KSITM Lost and Found is a digital platform designed
                to help students, lecturers and staff report,
                find and recover misplaced belongings.
            </p>

        </div>

        <img
            src="assets/images/ksitm-gate.jpg"
            alt="KSITM entrance gate"
        >

    </section>

</main>

<!-- FOOTER -->

<footer class="footer">

    <img
        src="assets/images/ksitm-logo.svg"
        alt="KSITM Logo"
    >

    <p>KSITM Lost and Found</p>

    <p>Lost Today, Found Tomorrow.</p>

    <small>
        &copy; <?= date('Y') ?> KSITM Lost and Found.
        All rights reserved.
    </small>

</footer>

</body>
</html>
