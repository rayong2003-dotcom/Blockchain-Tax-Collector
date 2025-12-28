<?php
session_start();
require '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $chatId = $_GET['chatId'] ?? null;
    $userId = $_GET['userId'] ?? null;

    $chatsCollection = $db->chats;
    $messagesCollection = $db->chat_messages;

    // If chatId provided, get messages for that chat
    if ($chatId) {
        // Verify user has access to this chat
        $chat = $chatsCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($chatId)]);
        
        if (!$chat) {
            http_response_code(404);
            echo json_encode(["error" => "Chat not found"]);
            exit;
        }

        // Check authorization
        $isAuthorized = false;
        if (isset($_SESSION["user_id"]) && $chat['userId'] === $_SESSION["user_id"]) {
            $isAuthorized = true;
        } elseif (isset($_SESSION["staff_id"])) {
            $isAuthorized = true; // Staff can view any chat
        }

        if (!$isAuthorized) {
            http_response_code(403);
            echo json_encode(["error" => "Unauthorized access"]);
            exit;
        }

        // Get messages
        $cursor = $messagesCollection->find(
            ['chatId' => new MongoDB\BSON\ObjectId($chatId)],
            ['sort' => ['createdAt' => 1]]
        );

        $messages = [];
        foreach ($cursor as $doc) {
            $timestamp = $doc['createdAt']->toDateTime()->getTimestamp();
            $messages[] = [
                "id" => (string)$doc['_id'],
                "message" => $doc['message'] ?? '',
                "senderType" => $doc['senderType'] ?? 'user',
                "senderName" => $doc['senderName'] ?? 'Unknown',
                "createdAt" => date('Y-m-d H:i:s', $timestamp),
                "time" => date('H:i', $timestamp)
            ];
        }

        echo json_encode([
            "success" => true,
            "chatId" => $chatId,
            "chat" => [
                "id" => $chatId,
                "status" => $chat['status'] ?? 'pending',
                "assignedTo" => $chat['assignedTo'] ?? null,
                "assignedToName" => $chat['assignedToName'] ?? null
            ],
            "messages" => $messages
        ]);

    } elseif ($userId || isset($_SESSION["user_id"])) {
        // Get user's active chat
        $targetUserId = $userId ?? $_SESSION["user_id"];
        
        if (!isset($_SESSION["user_id"]) && !isset($_SESSION["staff_id"])) {
            http_response_code(401);
            echo json_encode(["error" => "Unauthorized"]);
            exit;
        }

        // Check if requesting own chat or is staff
        if (isset($_SESSION["user_id"]) && $_SESSION["user_id"] !== $targetUserId && !isset($_SESSION["staff_id"])) {
            http_response_code(403);
            echo json_encode(["error" => "Unauthorized access"]);
            exit;
        }

        $chat = $chatsCollection->findOne(
            [
                'userId' => $targetUserId,
                'status' => ['$in' => ['active', 'pending']]
            ],
            ['sort' => ['createdAt' => -1]]
        );

        if (!$chat) {
            echo json_encode([
                "success" => true,
                "chatId" => null,
                "messages" => []
            ]);
            exit;
        }

        $chatId = (string)$chat['_id'];
        
        // Get messages
        $cursor = $messagesCollection->find(
            ['chatId' => new MongoDB\BSON\ObjectId($chatId)],
            ['sort' => ['createdAt' => 1]]
        );

        $messages = [];
        foreach ($cursor as $doc) {
            $timestamp = $doc['createdAt']->toDateTime()->getTimestamp();
            $messages[] = [
                "id" => (string)$doc['_id'],
                "message" => $doc['message'] ?? '',
                "senderType" => $doc['senderType'] ?? 'user',
                "senderName" => $doc['senderName'] ?? 'Unknown',
                "createdAt" => date('Y-m-d H:i:s', $timestamp),
                "time" => date('H:i', $timestamp)
            ];
        }

        echo json_encode([
            "success" => true,
            "chatId" => $chatId,
            "chat" => [
                "id" => $chatId,
                "status" => $chat['status'] ?? 'pending',
                "assignedTo" => $chat['assignedTo'] ?? null,
                "assignedToName" => $chat['assignedToName'] ?? null
            ],
            "messages" => $messages
        ]);

    } else {
        http_response_code(400);
        echo json_encode(["error" => "chatId or userId required"]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to get messages",
        "details" => $e->getMessage()
    ]);
}
?>


