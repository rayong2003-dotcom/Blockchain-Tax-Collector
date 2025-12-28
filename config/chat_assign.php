<?php
session_start();
require '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    // Check if user is staff/admin
    if (!isset($_SESSION["staff_id"])) {
        http_response_code(403);
        echo json_encode(["error" => "Unauthorized - Staff only"]);
        exit;
    }

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(405);
        echo json_encode(["error" => "Method not allowed"]);
        exit;
    }

    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data) {
        $data = $_POST;
    }

    $chatId = $data['chatId'] ?? null;
    $staffId = $data['staffId'] ?? null;
    $staffName = $data['staffName'] ?? null;

    if (!$chatId) {
        http_response_code(400);
        echo json_encode(["error" => "chatId is required"]);
        exit;
    }

    $chatsCollection = $db->chats;
    $staffCollection = $db->staff;

    // Verify chat exists
    $chat = $chatsCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($chatId)]);
    if (!$chat) {
        http_response_code(404);
        echo json_encode(["error" => "Chat not found"]);
        exit;
    }

    // If staffId provided, verify staff exists and get name
    if ($staffId) {
        $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($staffId)]);
        if (!$staff) {
            http_response_code(404);
            echo json_encode(["error" => "Staff not found"]);
            exit;
        }
        $staffName = $staff['staffName'] ?? 'Unknown';
    } else {
        // Assign to current staff member
        $staffId = $_SESSION["staff_id"];
        $staffName = $_SESSION["staff_name"] ?? 'Support';
    }

    $timestamp = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->getTimestamp() * 1000;

    // Update chat assignment
    $result = $chatsCollection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($chatId)],
        [
            '$set' => [
                'assignedTo' => $staffId,
                'assignedToName' => $staffName,
                'status' => 'active',
                'updatedAt' => new MongoDB\BSON\UTCDateTime($timestamp)
            ]
        ]
    );

    if ($result->getModifiedCount() > 0) {
        echo json_encode([
            "success" => true,
            "message" => "Chat assigned successfully",
            "chatId" => $chatId,
            "assignedTo" => $staffId,
            "assignedToName" => $staffName
        ]);
    } else {
        http_response_code(400);
        echo json_encode(["error" => "Failed to assign chat"]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to assign chat",
        "details" => $e->getMessage()
    ]);
}
?>


