<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
	session_start();
}
require 'config/database.php';
$user_id = $_SESSION['user_id'] ?? null;
$user = null;
if ($user_id) {
	$collection = $db->users;
	$user = $collection->findOne(['userId' => $user_id]);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f4f6f9;
            color: #333;
        }

        .sidebar-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .avatar {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            border: 1px solid rgba(15, 23, 42, 0.12);
            object-fit: cover;
            background: #f3f6ff;
        }

        .sidebar-title {
            margin: 0;
            font-size: 16px;
            color: #f4f6f9;
            
        }

        .sidebar {
            background: #1a1f36;
            color: #fff;
            padding: 1rem;
            width: 220px;
        }

        .sidebar a {
            display: block;
            color: #cbd5e1;
            text-decoration: none;
            margin: 8px 0;
            padding: 6px;
            border-radius: 6px;
        }

        .sidebar a.primary,
        .sidebar a:hover {
            background: #3b82f6;
            color: #fff;
        }
    </style>
</head>

<body>
    <aside class="sidebar">
        <div class="sidebar-header">
            <a href="home.php"><img src="image/logo.png" alt="Tax Collector logo" class="avatar"></a>
            <div>
                <a class="sidebar-title" href="profile.php">My Account</a>
                <div class="field-hint" id="sideUsername"><?php echo htmlspecialchars($user['userName'] ?? 'Guest'); ?></div>
            </div>
        </div>
        <nav>
            <a href="home.php">Home</a>
            <a href="efiling.php">E-Filing</a>
            <a href="car-register.php">Register Car</a>
            <a href="property-register.php">Register Property</a>
            <a href="land-register.php">Register Land</a>
            <a href="bill.php">Bill</a>
            <a href="refund.php">Refund</a>
            <a href="customer-support.php">Customer Support</a>
        </nav>
    </aside>
</body>
</html>
