<?php
session_start();
require '../config/database.php';

$data = json_decode(file_get_contents("php://input"), true);

$filingId = $data['filingId'] ?? null;
$staffID  = $data['staffId'] ?? null;

if (!$filingId || !$staffID) {
    echo json_encode(["success" => false, "error" => "Missing filingId or staffId"]);
    exit;
}

try {
    $efilingCollection  = $db->efilings;
    $staffCollection    = $db->staff;
    $capacityCollection = $db->staff_capacity;

    // 1. Get staff info
    $staff = $staffCollection->findOne(["staffID" => $staffID]);

    if (!$staff) {
        throw new Exception("Staff not found.");
    }

    $staffName = $staff["staffName"];
    $staffRole = $staff["staffRole"];

    $capacity = $capacityCollection->findOne(["staffID" => $staffID]);

    if (!$capacity) {
        // Auto-create default capacity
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

    $efiling = $efilingCollection->findOne([
        '$or' => [
            ['filingId' => $filingId],
            ['efilingId' => $filingId]
        ]
    ]);

    if (!$efiling) {
        throw new Exception("E-filing not found with ID: " . $filingId);
    }

    $updateResult = $efilingCollection->updateOne(
        [
            '$or' => [
                ['filingId' => $filingId],
                ['efilingId' => $filingId]
            ]
        ],
        [
            '$set' => [
                "assignedStaffId"   => $staffID,
                "assignedStaffName" => $staffName,
                "assignedAt"        => new MongoDB\BSON\UTCDateTime(),
                "status"            => "assigned"
            ]
        ]
    );

    if ($updateResult->getMatchedCount() === 0) {
        throw new Exception("E-filing not found. Update failed.");
    }

    if ($updateResult->getModifiedCount() === 0) {
        throw new Exception("E-filing found but update failed. The record may already have the same values.");
    }

    // 5. Update staff capacity
    $capacityCollection->updateOne(
        ["staffID" => $staffID],
        [
            '$inc' => [
                "currentAssigned" => 1,
                "remaining"       => -1
            ]
        ]
    );

    echo json_encode(["success" => true]);

} catch (Exception $e) {
    echo json_encode(["success" => false, "error" => $e->getMessage()]);
}
?>
