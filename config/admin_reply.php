<?php
/**
 * Simple Admin Reply Script
 * Admins can use this to reply to user chats
 * Usage: POST to this file with chatId and message
 */
session_start();
require '../config/database.php';

header('Content-Type: application/json');

// Simple authentication - you can enhance this
// For now, allow if staff_id is set in session, or add your own auth
$isAdmin = isset($_SESSION["staff_id"]) || isset($_GET['admin_key']); // Simple key check

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(["error" => "Unauthorized - Admin access required"]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit;
}

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $data = json_decode(file_get_contents('php://input'), true);
    
    if (!$data) {
        $data = $_POST;
    }

    $chatId = $data['chatId'] ?? null;
    $message = trim($data['message'] ?? '');
    $staffId = $_SESSION["staff_id"] ?? 'admin';
    $staffName = $_SESSION["staff_name"] ?? 'Support Staff';

    if (!$chatId) {
        http_response_code(400);
        echo json_encode(["error" => "chatId is required"]);
        exit;
    }

    if (empty($message)) {
        http_response_code(400);
        echo json_encode(["error" => "Message is required"]);
        exit;
    }

    $chatsCollection = $db->chats;
    $messagesCollection = $db->chat_messages;

    // Verify chat exists
    $chat = $chatsCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($chatId)]);
    if (!$chat) {
        http_response_code(404);
        echo json_encode(["error" => "Chat not found"]);
        exit;
    }

    // Save admin reply
    $timestamp = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->getTimestamp() * 1000;
    $newMessage = [
        'chatId' => new MongoDB\BSON\ObjectId($chatId),
        'message' => $message,
        'senderType' => 'staff',
        'senderId' => $staffId,
        'senderName' => $staffName,
        'createdAt' => new MongoDB\BSON\UTCDateTime($timestamp)
    ];

    $result = $messagesCollection->insertOne($newMessage);

    // Update chat status
    $chatsCollection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($chatId)],
        [
            '$set' => [
                'status' => 'active',
                'updatedAt' => new MongoDB\BSON\UTCDateTime($timestamp)
            ]
        ]
    );

    echo json_encode([
        "success" => true,
        "message" => "Reply sent successfully",
        "messageId" => (string)$result->getInsertedId()
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to send reply",
        "details" => $e->getMessage()
    ]);
}
?>


