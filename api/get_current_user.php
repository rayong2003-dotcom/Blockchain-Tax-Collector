<?php
session_start();
require '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_SESSION["user_id"])) {
        http_response_code(401);
        echo json_encode([
            "error" => "Unauthorized",
            "details" => "User not logged in"
        ]);
        exit;
    }

    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $userId = $_SESSION["user_id"];
    $collection = $db->staff;

    // Find the current logged-in user
    $user = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);

    if (!$user) {
        http_response_code(404);
        echo json_encode([
            "error" => "User not found",
            "details" => "Staff member not found in database"
        ]);
        exit;
    }

    // Return user data
    $userData = [
        "_id"             => (string)($user['_id'] ?? ''),
        "staffID"         => $user['staffID'] ?? '',
        "staffName"       => $user['staffName'] ?? '',
        "staffIC"         => $user['staffIC'] ?? '',
        "staffEmail"      => $user['staffEmail'] ?? '',
        "staffPhone"      => $user['staffPhone'] ?? '',
        "staffRole"       => $user['staffRole'] ?? '',
        "staffDepartment" => $user['staffDepartment'] ?? '',
        "staffAddress"    => $user['staffAddress'] ?? '',
        "staffStatus"     => $user['staffStatus'] ?? '',
        "staffJoinDate"   => $user['staffJoinDate'] ?? '',
        "profileImage"    => $user['profileImage'] ?? '',
        "updatedAt"       => isset($user['updatedAt']) ? (string)$user['updatedAt'] : '',
    ];

    echo json_encode($userData, JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to fetch user data",
        "details" => $e->getMessage()
    ]);
}
?>

