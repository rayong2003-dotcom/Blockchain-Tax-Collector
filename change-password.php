<?php
session_start();
require 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];
$userEmail = $_SESSION['user_email'];

$user_collection = $db->users;

$user = $user_collection->findOne(['userId' => $userId]);

$success = "";
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $currentPassword = trim($_POST['currentPassword'] ?? '');
    $newPassword = trim($_POST['newPassword'] ?? '');
    $confirmPassword = trim($_POST['confirmPassword'] ?? '');

    if (!$currentPassword || !$newPassword || !$confirmPassword) {
        $error = "All fields are required.";
    } else if (!password_verify($currentPassword, $user['userPassword'])) {
        $error = "Current password is incorrect.";
    } else if ($newPassword !== $confirmPassword) {
        $error = "New passwords do not match.";
    } else if (strlen($newPassword) < 6) {
        $error = "New password must be at least 6 characters.";
    } else {
        $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
        $user_collection->updateOne(
            ['userId' => $userId],
            ['$set' => ['userPassword' => $hashed]]
        );
        $success = "Password updated successfully!";
        header("Location: profile.php");
        exit;

    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password</title>

    <link rel="stylesheet" href="styles.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        .form-group {
            margin-bottom: 1rem;
        }

        label {
            font-weight: 600;
            display: block;
            margin-bottom: 0.3rem;
        }

        input[type="password"] {
            width: 100%;
            padding: 10px;
            border-radius: 6px;
            border: 1px solid #d1d5db;
            font-size: 1rem;
        }

        .alert-success {
            background: #d1fae5;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 1rem;
            color: #065f46;
            font-weight: 600;
        }

        .alert-error {
            background: #fee2e2;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 1rem;
            color: #991b1b;
            font-weight: 600;
        }

        .btn {
            padding: 10px 18px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            background: #3b82f6;
            color: #fff;
            text-decoration: none;
            display: inline-block;
        }

        .btn.back {
            background: #6b7280;
        }

        .card {
            max-width: 600px;
            margin: auto;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="container">
            <section class="card">
                <h1 class="app-title">Tax Collector</h1>
                <h2 class="card-title">Change Password</h2>

                <?php if (!empty($success)): ?>
                    <div class="alert-success"><?= $success ?></div>
                <?php endif; ?>

                <?php if (!empty($error)): ?>
                    <div class="alert-error"><?= $error ?></div>
                <?php endif; ?>

                <form method="POST" autocomplete="off">

                    <div class="form-group">
                        <label for="currentPassword">Current Password</label>
                        <input type="password" id="currentPassword" name="currentPassword" required>
                    </div>

                    <div class="form-group">
                        <label for="newPassword">New Password</label>
                        <input type="password" id="newPassword" name="newPassword" required>
                    </div>

                    <div class="form-group">
                        <label for="confirmPassword">Confirm New Password</label>
                        <input type="password" id="confirmPassword" name="confirmPassword" required>
                    </div>

                    <div class="actions-stack">
                        <button class="btn primary" type="submit">Update Password</button>
                        <a href="profile.php" class="btn back">Back to Profile</a>
                    </div>

                </form>
            </section>
        </main>
    </div>
</body>

</html>