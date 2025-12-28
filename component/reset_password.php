<?php
require '../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

$errorMessage = '';
$successMessage = '';
$token = $_GET['token'] ?? '';
$tokenValid = false;
$staffEmail = '';

if (!empty($token)) {
    try {
        $passwordResetsCollection = $db->password_resets;
        $record = $passwordResetsCollection->findOne([
            'token' => $token,
            'used' => false
        ]);

        if (!$record) {
            $errorMessage = "Invalid or expired reset link.";
        } elseif (time() > $record['expiresAt']) {
            $errorMessage = "This reset link has expired.";
        } else {
            $tokenValid = true;
            $staffEmail = $record['staffEmail'];
        }
    } catch (Exception $e) {
        $errorMessage = $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'])) {
    $newPassword = trim($_POST['new_password']);
    $confirmPassword = trim($_POST['confirm_password']);

    try {
        $passwordResetsCollection = $db->password_resets;
        $record = $passwordResetsCollection->findOne([
            'token' => $_POST['token'],
            'used' => false
        ]);

        if (!$record) {
            $errorMessage = "Invalid or expired token.";
        } elseif (time() > $record['expiresAt']) {
            $errorMessage = "Token expired.";
        } elseif ($newPassword !== $confirmPassword) {
            $errorMessage = "Passwords do not match.";
        } elseif (strlen($newPassword) < 8) {
            $errorMessage = "Password must be at least 8 characters.";
        } else {
            $staffCollection = $db->staff;

            $staffCollection->updateOne(
                ['staffEmail' => $record['staffEmail']],
                ['$set' => ['staffPassword' => password_hash($newPassword, PASSWORD_BCRYPT)]]
            );

            $passwordResetsCollection->updateOne(
                ['token' => $_POST['token']],
                ['$set' => ['used' => true]]
            );

            $successMessage = "Password reset successful! Redirecting...";
            header("refresh:2;url=login.php");
        }
    } catch (Exception $e) {
        $errorMessage = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Blockchain Based Tax Collector Application</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="forgot_password.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>

<body>
<div class="forgot-password-container">
    
    <div class="reset-form-section">
        <div class="reset-form-container">

            <div class="reset-logo">
                <div class="logo-icon">BTC</div>
                <div class="logo-text">Blockchain Based Tax Collector Application</div>
            </div>

            <div class="back-to-login">
                <a href="login.php" class="back-link">
                    <i class="fas fa-arrow-left"></i>
                    Back to Login
                </a>
            </div>

            <div class="reset-title-section">
                <h1 class="reset-title">Set New Password</h1>
                <p class="reset-subtitle">
                    <?php 
                        if ($tokenValid) echo "Enter your new password below.";
                        else echo "Your password reset link is invalid.";
                    ?>
                </p>
            </div>

            <?php if (!empty($errorMessage)): ?>
                <div class="error-banner" style="display:block;">
                    <?php echo htmlspecialchars($errorMessage); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMessage)): ?>
                <div class="success-banner" style="display:block;">
                    <?php echo htmlspecialchars($successMessage); ?>
                </div>
            <?php endif; ?>

            <?php if ($tokenValid && empty($successMessage)): ?>
            <form class="reset-form" method="POST" action="">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

                <div class="form-group">
                    <label for="newPassword" class="form-label">New Password</label>
                    <div class="input-container">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" id="newPassword" name="new_password" class="form-input"
                            placeholder="Enter new password" required minlength="8">
                        <i class="fa-solid fa-eye toggle-password" data-target="newPassword"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirmPassword" class="form-label">Confirm Password</label>
                    <div class="input-container">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" id="confirmPassword" name="confirm_password" class="form-input"
                            placeholder="Confirm new password" required minlength="8">
                        <i class="fa-solid fa-eye toggle-password" data-target="confirmPassword"></i>
                    </div>
                </div>

                <button type="submit" class="send-button">
                    <i class="fas fa-key"></i> Reset Password
                </button>
            </form>
            <?php endif; ?>

        </div>
    </div>

    <div class="illustration-section">
        <div class="illustration-container">
            <div class="central-device">
                <div class="device-screen">
                    <div class="email-card">
                        <div class="email-icon"><i class="fas fa-lock"></i></div>
                        <div class="email-lines">
                            <div class="email-line"></div>
                            <div class="email-line"></div>
                            <div class="email-line"></div>
                        </div>
                        <div class="email-check"><i class="fas fa-check"></i></div>
                    </div>
                </div>
            </div>

            <div class="security-shield"><i class="fas fa-shield-alt"></i></div>
            <div class="gear-icon"><i class="fas fa-cog"></i></div>

            <div class="paper-plane paper-plane-1"><i class="fas fa-paper-plane"></i></div>
            <div class="paper-plane paper-plane-2"><i class="fas fa-paper-plane"></i></div>
            <div class="paper-plane paper-plane-3"><i class="fas fa-lock"></i></div>
        </div>
    </div>

</div>

<script src="../js/profile.js"></script>
</body>
</html>
