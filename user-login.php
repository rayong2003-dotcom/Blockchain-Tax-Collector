<?php
if (isset($_SESSION['user_id'])) {
    session_destroy();
}
session_start();
require 'config/database.php';

$error_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["identifier"]);
    $password = trim($_POST["password"]);
    try {
        $collection = $db->users;
        $user = $collection->findOne([
            '$or' => [
                ['userEmail' => strtolower($email)],
                ['userName' => $email]
            ]
        ]);
        if ($user) {
            if (password_verify($password, $user['userPassword'])) {
                $_SESSION["user_id"] = $user['userId'];
                $_SESSION["user_email"] = $user['userEmail'];
                $_SESSION["user_name"] = $user['userName'];

                header("Location: home.php");
                echo "success";
                exit;
            } else {
                $error_message = "❌ Incorrect password. Please try again.";
                echo $error_message;
            }
        } else {
            $error_message = "⚠️ No user found with this email.";
            echo $error_message;
        }
    } catch (Exception $e) {
        $error_message = "⚠️ Database connection error: " . $e->getMessage();
        echo $error_message;
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Login</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Login to your Tax Collector account or register a new account.">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: "Inter", sans-serif;
        }

        body {
            background: #f4f4f4;
            color: #111;
        }

        .container {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .card {
            background: #fff;
            width: 100%;
            max-width: 480px;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 0 25px rgba(0, 0, 0, 0.08);
        }

        .card-title {
            font-size: 28px;
            font-weight: 700;
            margin-top: 20px;
            margin-bottom: 20px;
            text-align: center;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 10px;
        }

        .brand-logo {
            width: 60px;
            height: 60px;
        }

        .brand-text .app-title {
            font-size: 18px;
            font-weight: 700;
            line-height: 1.3;
        }

        .brand-subtitle {
            color: #666;
            font-size: 14px;
        }

        .form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .form-row label {
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 6px;
            display: block;
        }

        .form-row input {
            width: 100%;
            padding: 12px 14px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 15px;
            transition: 0.2s;
        }

        .form-row input:focus {
            border-color: #000;
            outline: none;
        }

        .field-hint {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .input-with-icon {
            position: relative;
        }

        .icon-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
        }

        .icon-btn svg {
            width: 20px;
            height: 20px;
            color: #555;
        }

        .btn {
            display: inline-block;
            width: 100%;
            padding: 12px;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            transition: 0.2s;
        }

        .btn.primary {
            background: #000;
            color: #fff;
        }

        .btn.primary:hover {
            background: #222;
        }

        .btn.ghost {
            background: #ffffff;
            border: 1px solid #ccc;
            color: #111;
        }

        .btn.ghost:hover {
            border-color: #111;
        }

        .divider {
            width: 100%;
            height: 1px;
            background: #ddd;
            margin: 25px 0;
        }

        .actions-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
        }

        .actions-row .btn {
            flex: 1;
        }

        @media (max-width: 480px) {
            .card {
                padding: 25px;
            }

            .brand {
                flex-direction: column;
                text-align: center;
            }
        }

        .admin-login-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 10px 18px;
            border-radius: 999px;
            background: #111;
            color: #fff;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.25);
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
            z-index: 1000;
        }

        .admin-login-btn:hover {
            background: #000;
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(0, 0, 0, 0.35);
        }
    </style>
</head>

<body>
    <a href="component/login.php" class="admin-login-btn">Admin Login</a>

    <main class="container">
        <section class="card">
            <div class="brand">
                <img src="image/logo.png" alt="Tax Collector logo" class="brand-logo">
                <div class="brand-text">
                    <h1 class="app-title">Blockchain-Based Tax Collector Application</h1>
                    <p class="brand-subtitle">Welcome back. Please sign in to continue.</p>
                </div>
            </div>
            <h2 class="card-title">Login</h2>

            <form class="form" method="post" action="user-login.php" novalidate>
                <div class="form-row">
                    <label for="loginIdentifier">Email or Username</label>
                    <input type="text" id="loginIdentifier" name="identifier" placeholder="you@example.com or username"
                        required>
                    <p class="field-hint">Enter your registered email address or username.</p>
                </div>

                <div class="form-row">
                    <label for="loginPassword">Password</label>
                    <div class="input-with-icon">
                        <input type="password" id="loginPassword" name="password" placeholder="Your password" required
                            minlength="6">
                        <button type="button" class="icon-btn" id="togglePwd" aria-label="Show password"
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

                <button type="submit" class="btn primary">Login</button>
            </form>

            <div class="divider" role="separator" aria-label="or"></div>

            <div class="actions-row">
                <a class="btn ghost" href="register.php" id="goRegister">Create account</a>
                <a class="btn ghost" href="forgot-password.php" id="goForgot">Forgot password?</a>
            </div>
        </section>
    </main>

    <script src="app.js"></script>
</body>

</html>