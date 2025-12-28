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

    // Check if file was uploaded
    if (!isset($_FILES['profileImage']) || $_FILES['profileImage']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("No file uploaded or upload error occurred.");
    }

    $file = $_FILES['profileImage'];
    $userId = $_SESSION["user_id"];

    // Validate file type
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $fileType = mime_content_type($file['tmp_name']);
    
    if (!in_array($fileType, $allowedTypes)) {
        throw new Exception("Invalid file type. Only JPEG, PNG, GIF, and WebP images are allowed.");
    }

    // Validate file size (max 5MB)
    $maxSize = 5 * 1024 * 1024; // 5MB
    if ($file['size'] > $maxSize) {
        throw new Exception("File size exceeds 5MB limit.");
    }

    // Create uploads directory if it doesn't exist
    $uploadDir = __DIR__ . '/../uploads/profile/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    // Generate unique filename
    $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileName = 'profile_' . $userId . '_' . time() . '.' . $fileExtension;
    $filePath = $uploadDir . $fileName;
    $relativePath = 'uploads/profile/' . $fileName;

    // Delete old profile image if exists
    $collection = $db->staff;
    $user = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);
    
    if ($user && isset($user['profileImage'])) {
        $oldImagePath = __DIR__ . '/../' . $user['profileImage'];
        if (file_exists($oldImagePath)) {
            @unlink($oldImagePath);
        }
    }

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $filePath)) {
        throw new Exception("Failed to save uploaded file.");
    }

    // Update database with new image path
    $result = $collection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($userId)],
        ['$set' => [
            'profileImage' => $relativePath,
            'updatedAt' => date('Y-m-d H:i:s')
        ]]
    );

    if ($result->getMatchedCount() === 0) {
        throw new Exception("User not found.");
    }

    echo json_encode([
        "success" => true,
        "message" => "Profile image uploaded successfully",
        "imagePath" => $relativePath
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => "Failed to upload profile image",
        "details" => $e->getMessage()
    ]);
}
?>

