<?php
session_start();
require 'config/database.php';

$user_collection = $db->users;

$success = "";
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $newPassword = trim($_POST['newPassword'] ?? '');
    $confirmPassword = trim($_POST['confirmPassword'] ?? '');

    if ($identifier === '' || $newPassword === '' || $confirmPassword === '') {
        $error = "All fields are required.";
    } elseif (strlen($newPassword) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($newPassword !== $confirmPassword) {
        $error = "New password and confirm password do not match.";
    } else {
        $user = $user_collection->findOne([
            '$or' => [
                ['userEmail' => $identifier],
                ['userName' => $identifier]
            ]
        ]);

        if (!$user) {
            $error = "No account found with that email/username.";
        } else {
            $hashed = password_hash($newPassword, PASSWORD_BCRYPT);

            $user_collection->updateOne(
                ['userId' => $user['userId']],
                ['$set' => ['userPassword' => $hashed]]
            );

            $success = "Password reset successful. You can now login with your new password.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Reset Password</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Reset your Tax Collector account password.">

    <style>
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            padding: 12px;
            border-radius: 10px;
            font-weight: 600;
            margin: 0 0 14px 0;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 10px;
            font-weight: 600;
            margin: 0 0 14px 0;
        }
    </style>
</head>

<body>
    <main class="container">
        <section class="card">
            <h1 class="app-title">Blockchain-Based Tax Collector Application</h1>
            <h2 class="card-title">Reset Password</h2>

            <?php if (!empty($success)): ?>
                <div class="alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <form id="forgotForm" class="form" method="POST" novalidate>
                <div class="form-row">
                    <label for="fpIdentifier">Email or Username</label>
                    <input type="text" id="fpIdentifier" name="identifier" placeholder="you@example.com or username"
                        required value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <label for="fpNewPassword">New password</label>
                    <div class="input-with-icon">
                        <input type="password" id="fpNewPassword" name="newPassword" placeholder="At least 6 characters"
                            required minlength="6">
                        <button type="button" class="icon-btn" id="toggleFpNewPwd" aria-label="Show password"
                            aria-pressed="false">
                            <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" hidden>
                                <path
                                    d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.76 20.76 0 0 1 5.06-6.94" />
                                <path d="M1 1l22 22" />
                                <path d="M10.58 10.58a3 3 0 1 0 4.24 4.24" />
                                <path d="M9.88 3.48A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a21.34 21.34 0 0 1-2.24 3.34" />
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="form-row">
                    <label for="fpConfirmPassword">Confirm password</label>
                    <div class="input-with-icon">
                        <input type="password" id="fpConfirmPassword" name="confirmPassword"
                            placeholder="Re-enter new password" required minlength="6">
                        <button type="button" class="icon-btn" id="toggleFpConfirmPwd" aria-label="Show password"
                            aria-pressed="false">
                            <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" hidden>
                                <path
                                    d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.76 20.76 0 0 1 5.06-6.94" />
                                <path d="M1 1l22 22" />
                                <path d="M10.58 10.58a3 3 0 1 0 4.24 4.24" />
                                <path d="M9.88 3.48A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a21.34 21.34 0 0 1-2.24 3.34" />
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn primary">Reset password</button>
            </form>

            <div class="divider" role="separator" aria-label="or"></div>
            <a class="btn ghost" href="user-login.php">Back to login</a>
        </section>
    </main>

    <script src="app.js"></script>
</body>

</html>