<?php
declare(strict_types=1);

http_response_code(500);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>500 - Server Error | KSTIM Lost and Found</title>

    <style>
        * {
            box-sizing: border-box;
        }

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
            max-width: 480px;
            width: 100%;
            box-shadow: 0 5px 20px rgba(0,0,0,.07);
        }

        .error-code {
            font-size: 85px;
            font-weight: bold;
            color: #F58220;
            margin: 0;
        }

        h1 {
            color: #102A72;
        }

        p {
            color: #555;
            line-height: 1.7;
        }

        .error-icon {
            font-size: 45px;
        }

        a {
            display: inline-block;
            background: #F58220;
            color: #FFFFFF;
            padding: 13px 25px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
        }

        a:hover {
            background: #D96F0B;
        }

        .footer {
            margin-top: 25px;
            font-size: 12px;
            color: #888;
        }
    </style>
</head>

<body>

    <main class="error-container">

        <div class="error-icon">⚠️</div>

        <p class="error-code">500</p>

        <h1>Internal Server Error</h1>

        <p>
            Sorry! Something went wrong on our server.
            Our technical team has been notified.
            Please try again later.
        </p>

        <a href="../index.php">Back to Home</a>

        <div class="footer">
            &copy; <?= date('Y') ?> KSTIM Lost and Found
        </div>

    </main>

</body>
</html>
