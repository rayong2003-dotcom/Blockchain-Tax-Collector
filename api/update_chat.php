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

    if (!isset($_SESSION["user_id"])) {
        http_response_code(401);
        echo json_encode(["error" => "Unauthorized"]);
        exit;
    }

    // Validate staff
    $staffId = $_SESSION["user_id"];
    $staffCollection = $db->staff;

    $staff = $staffCollection->findOne([
        '_id' => new MongoDB\BSON\ObjectId($staffId)
    ]);

    if (!$staff) {
        http_response_code(403);
        echo json_encode(["error" => "Unauthorized - Staff only"]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);
    if (!$data) $data = $_POST;

    $chatId = $data['chatId'] ?? null;
    $action = $data['action'] ?? null;
    $transferToId = $data['assignedTo'] ?? null; // For transfer functionality
    $transferToName = $data['assignedToName'] ?? null; // For transfer functionality

    if (!$chatId) {
        http_response_code(400);
        echo json_encode(["error" => "chatId is required"]);
        exit;
    }

    // Validate chatId
    try {
        $chatObjectId = new MongoDB\BSON\ObjectId($chatId);
    } catch (Exception $e) {
        echo json_encode(["error" => "Invalid chatId"]);
        exit;
    }

    $chatsCollection = $db->chats;
    $chat = $chatsCollection->findOne(['_id' => $chatObjectId]);

    if (!$chat) {
        http_response_code(404);
        echo json_encode(["error" => "Chat not found"]);
        exit;
    }

    $timestamp = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))
        ->getTimestamp() * 1000;

    $staffName = $_SESSION["user_name"] ?? $staff['staffName'] ?? "Support";

    // Build correct update object
    $updateFields = [
        'updatedAt' => new MongoDB\BSON\UTCDateTime($timestamp)
    ];

    if ($action === 'assign') {
        // If transferToId is provided, use it (for transfer functionality)
        // Otherwise, assign to current staff (for normal assignment)
        if ($transferToId) {
            // Validate that transferToId is a valid staff member
            $transferToStaff = $staffCollection->findOne([
                '_id' => new MongoDB\BSON\ObjectId($transferToId)
            ]);
            
            if (!$transferToStaff) {
                http_response_code(404);
                echo json_encode(["error" => "Staff member not found"]);
                exit;
            }
            
            // Check if current staff is the assigned agent (for transfer)
            if (isset($chat['assignedTo']) && (string)$chat['assignedTo'] !== $staffId) {
                http_response_code(403);
                echo json_encode(["error" => "Only the assigned agent can transfer this chat"]);
                exit;
            }
            
            // Normal assignment to current staff (for initial assignment, not transfer)
            $updateFields['assignedTo'] = new MongoDB\BSON\ObjectId($staffId);
            $updateFields['assignedToName'] = $staffName;
        } else {
            // Normal assignment to current staff
            $updateFields['assignedTo'] = new MongoDB\BSON\ObjectId($staffId);
            $updateFields['assignedToName'] = $staffName;
        }
        $updateFields['status'] = 'active';
    }

    elseif ($action === 'request_transfer') {
        // Create a transfer request (requires approval)
        if (!isset($chat['assignedTo']) || (string)$chat['assignedTo'] !== $staffId) {
            http_response_code(403);
            echo json_encode(["error" => "Only the assigned agent can request a transfer"]);
            exit;
        }

        if (!$transferToId) {
            http_response_code(400);
            echo json_encode(["error" => "Transfer target is required"]);
            exit;
        }

        // Validate target staff
        $transferToStaff = $staffCollection->findOne([
            '_id' => new MongoDB\BSON\ObjectId($transferToId)
        ]);
        
        if (!$transferToStaff) {
            http_response_code(404);
            echo json_encode(["error" => "Staff member not found"]);
            exit;
        }

        // Create pending transfer request
        $updateFields['pendingTransfer'] = [
            'from' => new MongoDB\BSON\ObjectId($staffId),
            'fromName' => $staffName,
            'to' => new MongoDB\BSON\ObjectId($transferToId),
            'toName' => $transferToName ?: $transferToStaff['staffName'],
            'requestedAt' => new MongoDB\BSON\UTCDateTime($timestamp)
        ];
    }

    elseif ($action === 'accept_transfer') {
        // Accept a transfer request
        if (!isset($chat['pendingTransfer'])) {
            http_response_code(400);
            echo json_encode(["error" => "No pending transfer request"]);
            exit;
        }

        $pendingTransfer = $chat['pendingTransfer'];
        $transferToId = (string)$pendingTransfer['to'];

        // Check if current staff is the target of the transfer
        if ($transferToId !== $staffId) {
            http_response_code(403);
            echo json_encode(["error" => "You are not the target of this transfer request"]);
            exit;
        }

        // Complete the transfer
        $updateFields['assignedTo'] = $pendingTransfer['to'];
        $updateFields['assignedToName'] = $pendingTransfer['toName'];
        $updateFields['pendingTransfer'] = null; // Remove pending transfer
        $updateFields['status'] = 'active';
    }

    elseif ($action === 'reject_transfer') {
        // Reject a transfer request
        if (!isset($chat['pendingTransfer'])) {
            http_response_code(400);
            echo json_encode(["error" => "No pending transfer request"]);
            exit;
        }

        $pendingTransfer = $chat['pendingTransfer'];
        $transferToId = (string)$pendingTransfer['to'];
        $transferFromId = (string)$pendingTransfer['from'];

        // Check if current staff is the target OR the requester (can cancel their own request)
        if ($transferToId !== $staffId && $transferFromId !== $staffId) {
            http_response_code(403);
            echo json_encode(["error" => "You are not authorized to reject this transfer"]);
            exit;
        }

        // Remove pending transfer (chat stays with original assignee)
        $updateFields['pendingTransfer'] = null;
    }

    elseif ($action === 'close') {
        if (!isset($chat['assignedTo']) ||
            (string)$chat['assignedTo'] !== $staffId) {
            http_response_code(403);
            echo json_encode(["error" => "Only the assigned agent can close this chat"]);
            exit;
        }

        $updateFields['status'] = 'closed';
    }

    elseif ($action === 'update_status') {
        $status = $data['status'] ?? null;

        if (!$status || !in_array($status, ['pending','active','closed','solved'])) {
            http_response_code(400);
            echo json_encode(["error" => "Invalid status"]);
            exit;
        }

        $updateFields['status'] = $status;
        
        if ($status === 'solved') {
            if (!isset($chat['assignedTo']) ||
                (string)$chat['assignedTo'] !== $staffId) {
                http_response_code(403);
                echo json_encode(["error" => "Only the assigned agent can mark this chat as solved"]);
                exit;
            }
        }
    }

    else {
        http_response_code(400);
        echo json_encode(["error" => "Invalid action"]);
        exit;
    }

    // FINAL updateOne (correct syntax)
    $result = $chatsCollection->updateOne(
        ['_id' => $chatObjectId],
        ['$set' => $updateFields]
    );

    // If update succeeded
    if ($result->getModifiedCount() > 0) {

        $updatedChat = $chatsCollection->findOne(['_id' => $chatObjectId]);

        echo json_encode([
            "success" => true,
            "chat" => [
                "id" => (string)$updatedChat['_id'],
                "status" => $updatedChat['status'] ?? 'pending',
                "assignedTo" => (string)($updatedChat['assignedTo'] ?? ''),
                "assignedToName" => $updatedChat['assignedToName'] ?? null
            ]
        ]);

    } else {
        echo json_encode(["error" => "Failed to update chat"]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to update chat",
        "details" => $e->getMessage()
    ]);
}
?>
