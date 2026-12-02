<?php
declare(strict_types=1);

http_response_code(404);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page Not Found | KSTIM</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #F5F7FA;
            font-family: Arial, sans-serif;
            text-align: center;
        }
        .error-container {
            background: #FFFFFF;
            padding: 40px 25px;
            margin: 20px;
            border-radius: 14px;
            max-width: 450px;
            box-shadow: 0 5px 20px rgba(0,0,0,.07);
        }
        .error-code {
            font-size: 85px;
            font-weight: bold;
            color: #F58220;
            margin: 0;
        }
        h1 { color: #102A72; }
        p { color: #555; line-height: 1.7; }
        a {
            display: inline-block;
            background: #F58220;
            color: white;
            padding: 13px 25px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <main class="error-container">
        <p class="error-code">404</p>
        <h1>Page Not Found</h1>
        <p>
            Sorry! The page you are looking for
            does not exist or may have been moved.
        </p>
        <a href="../index.php">Back to Home</a>
    </main>
</body>
</html>
