<?php
require '../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$errorMessage = '';
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    try {
        if (!isset($db)) {
            throw new Exception("Database connection not found.");
        }

        $email = trim($_POST['email']);

        if (empty($email)) {
            $errorMessage = "Email is required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = "Invalid email format.";
        } else {
            $staffCollection = $db->staff;
            $user = $staffCollection->findOne([
                'staffEmail' => strtolower($email)
            ]);

            if (!$user) {
                $successMessage = "If your email is registered, a reset link has been sent.";
            } else {
                $token = bin2hex(random_bytes(32));
                $expiresAt = time() + (15 * 60);

                $passwordResetsCollection = $db->password_resets;
                $passwordResetsCollection->deleteMany(['staffEmail' => strtolower($email)]);
                $passwordResetsCollection->insertOne([
                    'staffEmail' => strtolower($email),
                    'token' => $token,
                    'expiresAt' => $expiresAt,
                    'used' => false,
                    'createdAt' => time()
                ]);

                $resetLink = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
                    . '://' . $_SERVER['HTTP_HOST']
                    . dirname($_SERVER['SCRIPT_NAME'])
                    . '/reset_password.php?token=' . $token;

                sendResetEmail($email, $resetLink);
                $successMessage = "A password reset link has been sent to your email.";
            }
        }
    } catch (Exception $e) {
        $errorMessage = "An error occurred: " . $e->getMessage();
    }
}

function sendResetEmail($email, $resetLink)
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'dkknight2900@gmail.com';
        $mail->Password = 'bzdvtuaiqdauuusz';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        $mail->setFrom('noreply@taxcollector.com', 'Tax Collector System');
        $mail->addAddress($email);
        $mail->addReplyTo('support@taxcollector.com');

        $mail->isHTML(true);
        $mail->Subject = "Password Reset Request";
        $mail->Body = "
            <p>Hello,</p>
            <p>Click the link below to reset your password:</p>
            <p><a href='$resetLink' style='color:#3451D1; font-weight:bold;'>Reset Password</a></p>
            <p>This link will expire in 15 minutes.</p>
            <p>If you did not request this, you may ignore this email.</p>
            <p>Regards,<br>Tax Collector System</p>
        ";

        return $mail->send();
    } catch (Exception $e) {
        error_log("Email sending failed: " . $mail->ErrorInfo);
        return false;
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
        <!-- Left Section - Reset Form -->
        <div class="reset-form-section">
            <div class="reset-form-container">
                <!-- Logo -->
                <div class="reset-logo">
                    <div class="logo-icon">BTC</div>
                    <div class="logo-text">Blockchain Based Tax Collector Application</div>
                </div>
                
                <!-- Back to Login -->
                <div class="back-to-login">
                    <a href="login.php" class="back-link">
                        <i class="fas fa-arrow-left"></i>
                        Back to Login
                    </a>
                </div>
                
                <!-- Reset Password Title -->
                <div class="reset-title-section">
                    <h1 class="reset-title">Reset password</h1>
                    <p class="reset-subtitle">Enter the email associated with your account and we'll send an email with instructions to reset your password.</p>
                </div>
                
                <!-- Error Banner -->
                <?php if (!empty($errorMessage)): ?>
                    <div id="errorBanner" class="error-banner" style="display: block;">
                        <?php echo htmlspecialchars($errorMessage); ?>
                    </div>
                <?php else: ?>
                    <div id="errorBanner" class="error-banner"></div>
                <?php endif; ?>
                
                <!-- Success Banner -->
                <?php if (!empty($successMessage)): ?>
                    <div id="successBanner" class="success-banner" style="display: block;">
                        <?php echo htmlspecialchars($successMessage); ?>
                    </div>
                <?php else: ?>
                    <div id="successBanner" class="success-banner"></div>
                <?php endif; ?>
                
                <!-- Email Request Form -->
                <?php if (empty($successMessage)): ?>
                <form class="reset-form" id="resetForm" method="POST" action="">
                    <!-- Email Field -->
                    <div class="form-group">
                        <label for="email" class="form-label">Email address</label>
                        <div class="input-container">
                            <i class="fas fa-envelope input-icon"></i>
                            <input type="email" id="email" name="email" class="form-input" placeholder="mcraigw@outlook.com" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" required>
                        </div>
                        <div class="input-error" id="emailError"></div>
                    </div>
                    
                    <!-- Send Instructions Button -->
                    <button type="submit" class="send-button" id="sendButton">
                        <i class="fas fa-paper-plane"></i>
                        Send Instructions
                    </button>
                </form>
                <?php endif; ?>
                
                <!-- Additional Help -->
                <div class="help-section">
                    <p class="help-text">
                        <i class="fas fa-info-circle"></i>
                        If you don't receive an email within 5 minutes, check your spam folder or contact support.
                    </p>
                </div>
                
                <!-- Support Contact -->
                <div class="support-section">
                    <div class="support-card">
                        <div class="support-icon">
                            <i class="fas fa-headset"></i>
                        </div>
                        <div class="support-content">
                            <h3>Need Help?</h3>
                            <p>Contact our support team for immediate assistance</p>
                            <div class="support-contacts">
                                <div class="contact-item">
                                    <i class="fas fa-envelope"></i>
                                    <span>support@taxcollector.com</span>
                                </div>
                                <div class="contact-item">
                                    <i class="fas fa-phone"></i>
                                    <span>+1 (555) 123-4567</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Right Section - 3D Illustration -->
        <div class="illustration-section">
            <div class="illustration-container">
                <!-- Central Device -->
                <div class="central-device">
                    <div class="device-screen">
                        <div class="email-card">
                            <div class="email-icon">
                                <i class="fas fa-envelope"></i>
                            </div>
                            <div class="email-lines">
                                <div class="email-line"></div>
                                <div class="email-line"></div>
                                <div class="email-line"></div>
                            </div>
                            <div class="email-check">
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
                <div class="paper-plane paper-plane-3">
                    <i class="fas fa-envelope"></i>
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
                
                <!-- Floating Email Icons -->
                <div class="floating-email email-1">
                    <i class="fas fa-envelope"></i>
                </div>
                <div class="floating-email email-2">
                    <i class="fas fa-envelope"></i>
                </div>
            </div>
        </div>
    </div>
    
    <script src="forgot_password.js"></script>
</body>
</html>
