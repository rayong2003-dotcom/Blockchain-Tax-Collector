<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require '../config/database.php';

$error_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"]);
    $password = trim($_POST["password"]);

    try {
        $collection = $db->staff;

        $staff = $collection->findOne(['staffEmail' => strtolower($email)]);

        if ($staff) {
            $storedPass = $staff['staffPassword'] ?? '';

            if (password_verify($password, $storedPass)) {
                $_SESSION["user_id"] = (string) $staff['_id'];
                $_SESSION["user_email"] = $staff['staffEmail'];
                $_SESSION["user_name"] = $staff['staffName'];
                $_SESSION["user_role"] = $staff['staffRole'];

                header("Location: ../index.php");
                exit;
            } else {
                $error_message = "❌ Incorrect password. Please try again.";
            }
        } else {
            $error_message = "⚠️ No staff found with this email.";
        }
    } catch (Exception $e) {
        $error_message = "⚠️ Database connection error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Blockchain Based Tax Collector Application</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="login.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .user-login-button {
            display: block;
            width: 100%;
            margin-top: 12px;
            padding: 12px;
            text-align: center;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            color: #111;
            background: #ffffff;
            border: 1px solid #d1d5db;
            transition: all 0.2s ease;
        }

        .user-login-button:hover {
            background: #f9fafb;
            border-color: #111;
        }
    </style>
</head>

<body>
    <div class="login-container">
        <div class="login-form-section">
            <div class="login-form-container">
                <div class="login-logo">
                    <div class="logo-icon">BTC</div>
                    <div class="logo-text">Blockchain Based Tax Collector Application</div>
                </div>

                <div class="welcome-section">
                    <h1 class="welcome-title">Welcome Back!</h1>
                    <p class="welcome-subtitle">Please Sign In to continue</p>
                </div>

                <?php if (!empty($error_message)): ?>
                    <div style="color:red; margin-bottom:10px; text-align:center;">
                        <?= htmlspecialchars($error_message) ?>
                    </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form class="login-form" id="loginForm" method="POST" action="">
                    <!-- Email Field -->
                    <div class="form-group">
                        <label for="email" class="form-label">Email</label>
                        <div class="input-container">
                            <i class="fas fa-envelope input-icon"></i>
                            <input type="email" id="email" name="email" class="form-input"
                                placeholder="example@mail.com" required>
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div class="form-group">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-container">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" id="password" name="password" class="form-input"
                                placeholder="Password" required>
                            <button type="button" class="password-toggle" id="passwordToggle">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Remember Me & Forgot Password -->
                    <div class="form-options">
                        <label class="checkbox-container">
                            <input type="checkbox" id="rememberMe" name="rememberMe">
                            <span class="checkmark"></span>
                            Remember me
                        </label>
                        <a href="forgot_password.php" class="forgot-password">Forgot Password</a>
                    </div>

                    <!-- Login Button -->
                    <button type="submit" class="login-button">Login</button>

                    <!-- User Login Button -->
                    <a href="../user-login.php" class="user-login-button">User Login</a>
                </form>
            </div>
        </div>

        <!-- Right Section - 3D Illustration -->
        <div class="illustration-section">
            <div class="illustration-container">
                <!-- Central Device -->
                <div class="central-device">
                    <div class="device-screen">
                        <div class="profile-card">
                            <div class="profile-avatar">
                                <div class="avatar-circle">
                                    <i class="fas fa-user"></i>
                                </div>
                            </div>
                            <div class="password-bars">
                                <div class="password-bar"></div>
                                <div class="password-bar"></div>
                            </div>
                            <div class="verification-check">
                                <i class="fas fa-check"></i>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Security Elements -->
                <div class="security-shield">
                    <div class="shield-icon">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                </div>

                <div class="gear-icon">
                    <i class="fas fa-cog"></i>
                </div>

                <!-- Floating Elements -->
                <div class="paper-plane paper-plane-1">
                    <i class="fas fa-paper-plane"></i>
                </div>
                <div class="paper-plane paper-plane-2">
                    <i class="fas fa-paper-plane"></i>
                </div>

                <!-- Plant Element -->
                <div class="plant-container">
                    <div class="plant-pot">
                        <div class="plant-leaves">
                            <div class="leaf leaf-1"></div>
                            <div class="leaf leaf-2"></div>
                            <div class="leaf leaf-3"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="login.js"></script>
</body>

</html>