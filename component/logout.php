<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clear all session variables
$_SESSION = array();

// Delete the session cookie if it exists
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// Destroy the session
session_unset();
session_destroy();

// Clear any client-side storage (via JavaScript if needed)
// Redirect to login page
header("Location: login.php");
exit;
?>
