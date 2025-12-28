<?php

session_start();

require '../config/database.php';

// Set timezone to Malaysia
date_default_timezone_set('Asia/Kuala_Lumpur');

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

        } elseif (isset($_SESSION["user_id"])) {

            // Verify user is staff

            $staffCollection = $db->staff;

            $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION["user_id"])]);

            if ($staff) {

                $isAuthorized = true; // Staff can view any chat

            }

        }

        if (!$isAuthorized) {

            http_response_code(403);

            echo json_encode(["error" => "Unauthorized access"]);

            exit;

        }

        $results = $messagesCollection->find(

            ['chatId' => new MongoDB\BSON\ObjectId($chatId)],

            ['sort' => ['createdAt' => 1]]

        );

        $messages = [];

        foreach ($results as $doc) {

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

        // Get pending transfer info if exists
        $pendingTransfer = null;
        if (isset($chat['pendingTransfer'])) {
            $pendingTransferData = $chat['pendingTransfer'];
            $pendingTransfer = [
                'from' => (string)$pendingTransferData['from'],
                'fromName' => $pendingTransferData['fromName'] ?? '',
                'to' => (string)$pendingTransferData['to'],
                'toName' => $pendingTransferData['toName'] ?? '',
                'requestedAt' => isset($pendingTransferData['requestedAt']) ? $pendingTransferData['requestedAt']->toDateTime()->getTimestamp() : null
            ];
        }

        echo json_encode([

            "success" => true,

            "chatId" => $chatId,

            "chat" => [

                "id" => $chatId,

                "status" => $chat['status'] ?? 'pending',

                "assignedTo" => $chat['assignedTo'] ?? null,

                "assignedToName" => $chat['assignedToName'] ?? null,

                "pendingTransfer" => $pendingTransfer

            ],

            "messages" => $messages

        ]);

    } elseif ($userId || isset($_SESSION["user_id"])) {

        // Get user's active chat

        $targetUserId = $userId ?? $_SESSION["user_id"];

        

        if (!isset($_SESSION["user_id"])) {

            http_response_code(401);

            echo json_encode(["error" => "Unauthorized"]);

            exit;

        }

        // Check if requesting own chat or is staff

        $staffCollection = $db->staff;

        $isStaff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION["user_id"])]);

        if ($_SESSION["user_id"] !== $targetUserId && !$isStaff) {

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

        

        $results = $messagesCollection->find(

            ['chatId' => new MongoDB\BSON\ObjectId($chatId)],

            ['sort' => ['createdAt' => 1]]

        );

        $messages = [];

        foreach ($results as $doc) {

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

        // Get pending transfer info if exists
        $pendingTransfer = null;
        if (isset($chat['pendingTransfer'])) {
            $pendingTransferData = $chat['pendingTransfer'];
            $pendingTransfer = [
                'from' => (string)$pendingTransferData['from'],
                'fromName' => $pendingTransferData['fromName'] ?? '',
                'to' => (string)$pendingTransferData['to'],
                'toName' => $pendingTransferData['toName'] ?? '',
                'requestedAt' => isset($pendingTransferData['requestedAt']) ? $pendingTransferData['requestedAt']->toDateTime()->getTimestamp() : null
            ];
        }

        echo json_encode([

            "success" => true,

            "chatId" => $chatId,

            "chat" => [

                "id" => $chatId,

                "status" => $chat['status'] ?? 'pending',

                "assignedTo" => $chat['assignedTo'] ?? null,

                "assignedToName" => $chat['assignedToName'] ?? null,

                "pendingTransfer" => $pendingTransfer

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

