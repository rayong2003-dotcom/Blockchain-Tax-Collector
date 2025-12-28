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

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {

        http_response_code(405);

        echo json_encode(["error" => "Method not allowed"]);

        exit;

    }

    $data = json_decode(file_get_contents('php://input'), true);

    

    if (!$data) {

        $data = $_POST;

    }

    $message = trim($data['message'] ?? '');

    $chatId = $data['chatId'] ?? null;

    $senderType = $data['senderType'] ?? 'user'; // 'user' or 'staff'

    $senderId = null;

    $senderName = null;

    if (empty($message)) {

        http_response_code(400);

        echo json_encode(["error" => "Message is required"]);

        exit;

    }

    $chatsCollection = $db->chats;

    $messagesCollection = $db->chat_messages;

    // If chatId provided, verify it exists

    if ($chatId) {

        $existingChat = $chatsCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($chatId)]);

        if (!$existingChat) {

            http_response_code(404);

            echo json_encode(["error" => "Chat not found"]);

            exit;

        }

    } else {

        // Create new chat for user

        if (!isset($_SESSION["user_id"])) {

            http_response_code(401);

            echo json_encode(["error" => "Unauthorized"]);

            exit;

        }

        $userId = $_SESSION["user_id"];

        $userName = $_SESSION["user_name"] ?? "User";

        

        // Check if user has an active chat

        $activeChat = $chatsCollection->findOne([

            'userId' => $userId,

            'status' => ['$in' => ['active', 'pending']]

        ], ['sort' => ['createdAt' => -1]]);

        if ($activeChat) {

            $chatId = (string)$activeChat['_id'];

        } else {

            // Create new chat

            $timestamp = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->getTimestamp() * 1000;

            $newChat = [

                'userId' => $userId,

                'userName' => $userName,

                'userEmail' => $_SESSION["user_email"] ?? '',

                'status' => 'pending', // pending, active, closed

                'assignedTo' => null,

                'assignedToName' => null,

                'createdAt' => new MongoDB\BSON\UTCDateTime($timestamp),

                'updatedAt' => new MongoDB\BSON\UTCDateTime($timestamp)

            ];

            $result = $chatsCollection->insertOne($newChat);

            $chatId = (string)$result->getInsertedId();

        }

    }

    // Set sender info

    if ($senderType === 'user') {

        if (!isset($_SESSION["user_id"])) {

            http_response_code(401);

            echo json_encode(["error" => "Unauthorized"]);

            exit;

        }

        $senderId = $_SESSION["user_id"];

        $senderName = $_SESSION["user_name"] ?? "User";

    } else {

        // Staff sender

        if (!isset($_SESSION["user_id"])) {

            http_response_code(401);

            echo json_encode(["error" => "Unauthorized"]);

            exit;

        }

        // Verify user is staff

        $staffCollection = $db->staff;

        $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION["user_id"])]);

        if (!$staff) {

            http_response_code(403);

            echo json_encode(["error" => "Unauthorized - Staff only"]);

            exit;

        }

        $senderId = $_SESSION["user_id"];

        $senderName = $_SESSION["user_name"] ?? $staff['staffName'] ?? "Support";

    }

    // Save message

    $timestamp = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->getTimestamp() * 1000;

    $newMessage = [

        'chatId' => new MongoDB\BSON\ObjectId($chatId),

        'message' => $message,

        'senderType' => $senderType,

        'senderId' => $senderId,

        'senderName' => $senderName,

        'createdAt' => new MongoDB\BSON\UTCDateTime($timestamp)

    ];

    $result = $messagesCollection->insertOne($newMessage);

    // Update chat status and timestamp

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

        "messageId" => (string)$result->getInsertedId(),

        "chatId" => $chatId,

        "message" => [

            "id" => (string)$result->getInsertedId(),

            "message" => $message,

            "senderType" => $senderType,

            "senderName" => $senderName,

            "createdAt" => date('Y-m-d H:i:s', $timestamp / 1000)

        ]

    ]);

} catch (Exception $e) {

    http_response_code(500);

    echo json_encode([

        "error" => "Failed to send message",

        "details" => $e->getMessage()

    ]);

}

?>

