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

    // Only staff can view all chats

    if (!isset($_SESSION["user_id"])) {

        http_response_code(401);

        echo json_encode(["error" => "Unauthorized"]);

        exit;

    }

    // Verify user is staff by checking database

    $staffCollection = $db->staff;

    $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION["user_id"])]);

    if (!$staff) {

        http_response_code(403);

        echo json_encode(["error" => "Unauthorized - Staff only"]);

        exit;

    }

    $chatsCollection = $db->chats;

    $messagesCollection = $db->chat_messages;

    $status = $_GET['status'] ?? null; // Filter by status: pending, active, closed, solved
    $dateFilter = $_GET['dateFilter'] ?? null; // Filter by date: today, history

    // Build query

    $query = [];

    if ($status) {

        $query['status'] = $status;

    }

    // Date filtering
    if ($dateFilter === 'today') {
        // Only chats from today
        $todayStart = new DateTime('today', new DateTimeZone('Asia/Kuala_Lumpur'));
        $todayEnd = new DateTime('tomorrow', new DateTimeZone('Asia/Kuala_Lumpur'));
        $query['createdAt'] = [
            '$gte' => new MongoDB\BSON\UTCDateTime($todayStart->getTimestamp() * 1000),
            '$lt' => new MongoDB\BSON\UTCDateTime($todayEnd->getTimestamp() * 1000)
        ];
    } elseif ($dateFilter === 'history') {
        // History tab: ONLY show solved chats
        // Remove date restriction - show all solved chats regardless of date
        $staffRole = $staff['staffRole'] ?? '';
        $staffId = $_SESSION["user_id"];
        $fullAccessRoles = ['Director', 'System Administrator'];
        
        // CRITICAL: Only include solved chats for history
        $query['status'] = ['$in' => ['solved']];
        
        // Log for debugging
        error_log("History filter - Staff ID: $staffId, Role: $staffRole");
        
        if (!in_array($staffRole, $fullAccessRoles)) {
            // Regular staff: ONLY show chats they solved themselves (strict filter)
            // Ensure assignedTo matches current staff ID exactly
            $query['assignedTo'] = new MongoDB\BSON\ObjectId($staffId);
            error_log("History filter - Regular staff, filtering by assignedTo: $staffId");
        } else {
            // Directors and System Administrators see all solved chats
            error_log("History filter - Full access role, showing all solved chats");
        }
    }

    $results = $chatsCollection->find(

        $query,

        ['sort' => ['updatedAt' => -1]]

    );

    $chats = [];

    foreach ($results as $doc) {

        $chatId = (string)$doc['_id'];

        // Get chat creation and update dates
        $createdAt = isset($doc['createdAt']) ? $doc['createdAt']->toDateTime() : null;
        $updatedAt = isset($doc['updatedAt']) ? $doc['updatedAt']->toDateTime() : null;
        $createdAtTimestamp = $createdAt ? $createdAt->getTimestamp() : null;
        $updatedAtTimestamp = $updatedAt ? $updatedAt->getTimestamp() : null;
        $createdAtDate = $createdAt ? $createdAt->format('Y-m-d') : null;
        $updatedAtDate = $updatedAt ? $updatedAt->format('Y-m-d') : null;

        // Get last message

        $lastMessageDoc = $messagesCollection->findOne(

            ['chatId' => new MongoDB\BSON\ObjectId($chatId)],

            ['sort' => ['createdAt' => -1]]

        );

        $lastMessage = '';

        $lastMessageTime = null;

        if ($lastMessageDoc) {

            $lastMessage = $lastMessageDoc['message'] ?? '';

            $timestamp = $lastMessageDoc['createdAt']->toDateTime()->getTimestamp();

            $lastMessageTime = date('H:i', $timestamp);

        }

        // Count unread messages (messages sent by user after last staff message)

        $unreadCount = 0;

        if ($lastMessageDoc && $lastMessageDoc['senderType'] === 'user') {

            // Count user messages after the last staff message

            $lastStaffMessage = $messagesCollection->findOne(

                [

                    'chatId' => new MongoDB\BSON\ObjectId($chatId),

                    'senderType' => 'staff'

                ],

                ['sort' => ['createdAt' => -1]]

            );

            if ($lastStaffMessage) {

                $lastStaffTime = $lastStaffMessage['createdAt']->toDateTime();

                $unreadCount = $messagesCollection->countDocuments([

                    'chatId' => new MongoDB\BSON\ObjectId($chatId),

                    'senderType' => 'user',

                    'createdAt' => ['$gt' => $lastStaffMessage['createdAt']]

                ]);

            } else {

                // No staff messages yet, count all user messages

                $unreadCount = $messagesCollection->countDocuments([

                    'chatId' => new MongoDB\BSON\ObjectId($chatId),

                    'senderType' => 'user'

                ]);

            }

        }

        // Get user status (online/offline) - simplified for now

        $status = 'offline'; // TODO: Implement real-time presence tracking

        // Generate avatar initials

        $userName = $doc['userName'] ?? 'User';

        $nameParts = explode(' ', $userName);

        $avatar = '';

        if (count($nameParts) >= 2) {

            $avatar = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1));

        } else {

            $avatar = strtoupper(substr($userName, 0, 2));

        }

        $dbStatus = $doc['status'] ?? 'pending';

        $sessionState = 'pending';

        if ($dbStatus === 'active' || $dbStatus === 'in_progress') {

            $sessionState = 'active';

        } elseif ($dbStatus === 'solved') {

            $sessionState = 'solved';

        } elseif ($dbStatus === 'closed') {

            $sessionState = 'closed';

        }

        // Check for pending transfer requests
        $pendingTransfer = null;
        if (isset($doc['pendingTransfer'])) {
            $pendingTransferData = $doc['pendingTransfer'];
            $pendingTransfer = [
                'from' => (string)$pendingTransferData['from'],
                'fromName' => $pendingTransferData['fromName'] ?? '',
                'to' => (string)$pendingTransferData['to'],
                'toName' => $pendingTransferData['toName'] ?? '',
                'requestedAt' => isset($pendingTransferData['requestedAt']) ? $pendingTransferData['requestedAt']->toDateTime()->getTimestamp() : null
            ];
        }

        $chats[] = [

            "id" => $chatId,

            "name" => $userName,

            "avatar" => $avatar,

            "status" => $dbStatus, // Use actual status from database

            "sessionState" => $sessionState,

            "assignedTo" => isset($doc['assignedTo']) ? (string)$doc['assignedTo'] : null,

            "assignedToName" => $doc['assignedToName'] ?? null,

            "pendingTransfer" => $pendingTransfer,

            "lastMessage" => $lastMessage,

            "time" => $lastMessageTime ?? date('H:i'),

            "unread" => $unreadCount,

            "createdAt" => $createdAtTimestamp,

            "createdAtDate" => $createdAtDate,

            "updatedAt" => $updatedAtTimestamp,

            "updatedAtDate" => $updatedAtDate

        ];

    }

    echo json_encode([

        "success" => true,

        "chats" => $chats

    ]);

} catch (Exception $e) {

    http_response_code(500);

    echo json_encode([

        "error" => "Failed to get chats",

        "details" => $e->getMessage()

    ]);

}

?>

