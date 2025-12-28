<?php
session_start();
require '../config/database.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION["user_id"])) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "error" => "Unauthorized",
            "details" => "User not logged in"
        ]);
        exit;
    }

    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "error" => "Method not allowed"
        ]);
        exit;
    }

    $userId = $_SESSION["user_id"];
    $collection = $db->staff;

    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception("Invalid JSON input.");
    }

    // Get form data
    $oldPassword = trim($input['oldPassword'] ?? '');
    $newPassword = trim($input['newPassword'] ?? '');
    $confirmPassword = trim($input['confirmPassword'] ?? '');

    // Validation
    if (empty($oldPassword)) {
        throw new Exception("Current password is required.");
    }

    if (empty($newPassword)) {
        throw new Exception("New password is required.");
    }

    if (strlen($newPassword) < 8) {
        throw new Exception("New password must be at least 8 characters long.");
    }

    if ($newPassword !== $confirmPassword) {
        throw new Exception("New password and confirm password do not match.");
    }

    // Get current user from database
    $user = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);

    if (!$user) {
        throw new Exception("User not found.");
    }

    // Verify old password
    $storedPassword = $user['staffPassword'] ?? '';
    
    if (empty($storedPassword)) {
        throw new Exception("Password verification failed. Please contact administrator.");
    }

    if (!password_verify($oldPassword, $storedPassword)) {
        throw new Exception("Current password is incorrect.");
    }

    // Check if new password is same as old password
    if (password_verify($newPassword, $storedPassword)) {
        throw new Exception("New password must be different from current password.");
    }

    // Hash new password
    $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);

    // Update password in database
    $result = $collection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($userId)],
        [
            '$set' => [
                'staffPassword' => $hashedPassword,
                'updatedAt' => date('Y-m-d H:i:s')
            ]
        ]
    );

    if ($result->getMatchedCount() === 0) {
        throw new Exception("User not found.");
    }

    echo json_encode([
        "success" => true,
        "message" => "Password changed successfully"
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => "Failed to change password",
        "details" => $e->getMessage()
    ]);
}
?>

