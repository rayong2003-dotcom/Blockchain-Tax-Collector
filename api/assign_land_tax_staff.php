<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Unauthorized"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
$recordId = $data['recordId'] ?? null;
$staffID = $data['staffId'] ?? null;

if (!$recordId || !$staffID) {
    echo json_encode(["success" => false, "message" => "Missing recordId or staffId"]);
    exit;
}

try {
    $landTaxCollection = $db->landTax;
    $staffCollection = $db->staff;
    $capacityCollection = $db->staff_capacity;

    $staff = $staffCollection->findOne(["staffID" => $staffID]);

    if (!$staff) {
        throw new Exception("Staff not found.");
    }

    $staffName = $staff["staffName"] ?? $staff["name"] ?? "Unknown";
    $staffRole = $staff["staffRole"] ?? $staff["role"] ?? null;

    $capacity = $capacityCollection->findOne(["staffID" => $staffID]);

    if (!$capacity) {
        $capacityCollection->insertOne([
            "staffID" => $staffID,
            "staffName" => $staffName,
            "totalCapacity" => 10,
            "currentAssigned" => 0,
            "remaining" => 10
        ]);
        $capacity = $capacityCollection->findOne(["staffID" => $staffID]);
    }

    $currentAssigned = $capacity["currentAssigned"] ?? 0;
    $totalCapacity = $capacity["totalCapacity"] ?? 10;

    if ($currentAssigned >= $totalCapacity) {
        throw new Exception("Staff member is at full capacity.");
    }

    $record = null;
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        $record = $landTaxCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
    } else {
        $record = $landTaxCollection->findOne(['_id' => $recordId]);
    }

    if (!$record) {
        $record = $landTaxCollection->findOne(['id' => $recordId]);
    }

    if (!$record) {
        throw new Exception("Land tax record not found.");
    }

    if (isset($record['assignedStaffId']) && !empty($record['assignedStaffId'])) {
        throw new Exception("This record is already assigned to another staff member.");
    }

    if (isset($record['acceptedAt']) && !empty($record['acceptedAt'])) {
        throw new Exception("This record has already been accepted.");
    }

    $updateResult = $landTaxCollection->updateOne(
        ['_id' => $record['_id']],
        [
            '$set' => [
                'status' => 'assigned',
                'assignedStaffId' => $staffID,
                'assignedStaffName' => $staffName,
                'assignedAt' => new MongoDB\BSON\UTCDateTime(),
                'assignee' => [
                    'id' => $staffID,
                    'name' => $staffName,
                    'role' => $staffRole
                ]
            ]
        ]
    );

    if ($updateResult->getModifiedCount() === 0) {
        throw new Exception("Failed to update record.");
    }

    $capacityCollection->updateOne(
        ["staffID" => $staffID],
        [
            '$set' => [
                "currentAssigned" => $currentAssigned + 1,
                "remaining" => $totalCapacity - ($currentAssigned + 1)
            ]
        ]
    );

    echo json_encode([
        "success" => true,
        "message" => "Land tax record assigned successfully to {$staffName}."
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
?>

