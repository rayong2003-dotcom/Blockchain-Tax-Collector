<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION["user_email"])) {
    $_SESSION['error_message'] = "⚠️ You must log in before accessing the dashboard.";
    header("Location: ../component/login.php");
    exit;
}
?>