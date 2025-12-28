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
    $roadTaxCollection = $db->roadTax;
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

    if ($capacity["remaining"] <= 0) {
        throw new Exception("Staff has reached full capacity.");
    }

    $record = null;
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $record = $roadTaxCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } catch (Exception $e) {
            $record = $roadTaxCollection->findOne(['_id' => $recordId]);
        }
    } else {
        $record = $roadTaxCollection->findOne(['_id' => $recordId]);
    }

    if (!$record) {
        $record = $roadTaxCollection->findOne(['id' => $recordId]);
    }

    if (!$record) {
        throw new Exception("Road tax record not found.");
    }

    if (!empty($record['assignedStaffId']) || !empty($record['assignee']['id'])) {
        throw new Exception("This record has already been assigned.");
    }

    $status = strtolower($record['status'] ?? 'pending');
    if ($status === 'approved' || $status === 'rejected') {
        throw new Exception("Cannot assign a record that is already " . $status);
    }

    $updateResult = $roadTaxCollection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($recordId)],
        [
            '$set' => [
                'assignedStaffId' => $staffID,
                'assignedStaffName' => $staffName,
                'assignedStaffRole' => $staffRole,
                'assignedAt' => new MongoDB\BSON\UTCDateTime(),
                'assignee' => [
                    'id' => $staffID,
                    'name' => $staffName,
                    'role' => $staffRole
                ],
                'updatedAt' => new MongoDB\BSON\UTCDateTime()
            ]
        ]
    );

    if ($updateResult->getMatchedCount() === 0) {
        if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
            try {
                $updateResult = $roadTaxCollection->updateOne(
                    ['_id' => $recordId],
                    [
                        '$set' => [
                            'assignedStaffId' => $staffID,
                            'assignedStaffName' => $staffName,
                            'assignedStaffRole' => $staffRole,
                            'assignedAt' => new MongoDB\BSON\UTCDateTime(),
                            'assignee' => [
                                'id' => $staffID,
                                'name' => $staffName,
                                'role' => $staffRole
                            ],
                            'updatedAt' => new MongoDB\BSON\UTCDateTime()
                        ]
                    ]
                );
            } catch (Exception $e) {}
        }
        
        if ($updateResult->getMatchedCount() === 0) {
            $updateResult = $roadTaxCollection->updateOne(
                ['id' => $recordId],
                [
                    '$set' => [
                        'assignedStaffId' => $staffID,
                        'assignedStaffName' => $staffName,
                        'assignedAt' => new MongoDB\BSON\UTCDateTime(),
                        'assignee' => [
                            'id' => $staffID,
                            'name' => $staffName,
                            'role' => $staffRole
                        ],
                        'updatedAt' => new MongoDB\BSON\UTCDateTime()
                    ]
                ]
            );
        }
    }

    if ($updateResult->getModifiedCount() > 0) {
        $capacityCollection->updateOne(
            ["staffID" => $staffID],
            [
                '$inc' => [
                    "currentAssigned" => 1,
                    "remaining" => -1
                ]
            ]
        );

        echo json_encode([
            "success" => true,
            "message" => "Road tax record assigned successfully to " . $staffName
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "message" => "Failed to assign road tax record"
        ]);
    }

} catch (Exception $e) {
    error_log("Error assigning road tax staff: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
?>

