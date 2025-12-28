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
$filingId = $data['filingId'] ?? null;

if (!$filingId) {
    echo json_encode(["success" => false, "message" => "Missing filingId"]);
    exit;
}

try {
    $efilingCollection = $db->efilings;
    $staffCollection = $db->staff;
    
    // Get current user info
    $userId = $_SESSION["user_id"];
    $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);
    
    if (!$staff) {
        echo json_encode(["success" => false, "message" => "Staff not found"]);
        exit;
    }
    
    $staffId = $staff['staffID'] ?? null;
    $staffName = $staff['staffName'] ?? $staff['name'] ?? 'Unknown';
    $staffDepartment = $staff['staffDepartment'] ?? $staff['department'] ?? null;
    
    $allowedDepartments = ['Income Tax Department', 'System Administration Department'];
    if (!in_array($staffDepartment, $allowedDepartments, true)) {
        echo json_encode(["success" => false, "message" => "Only Income Tax or System Administration staff can accept jobs"]);
        exit;
    }
    
    $efiling = $efilingCollection->findOne([
        '$or' => [
            ['filingId' => $filingId],
            ['efilingId' => $filingId]
        ]
    ]);
    
    if (!$efiling) {
        echo json_encode(["success" => false, "message" => "E-filing not found"]);
        exit;
    }
    
    // Check if already accepted
    if (!empty($efiling['acceptedAt']) || !empty($efiling['acceptedById'])) {
        echo json_encode(["success" => false, "message" => "This job has already been accepted"]);
        exit;
    }
    
    $assignedStaffId = $efiling['assignedStaffId'] ?? $efiling['assignee']['id'] ?? null;
    if (empty($assignedStaffId)) {
        $assignedStaffId = $staffId;
    }
    
    $updateData = [
        '$set' => [
            'acceptedAt' => new MongoDB\BSON\UTCDateTime(),
            'acceptedById' => $staffId,
            'acceptedByName' => $staffName
        ]
    ];

    // If status is still pending when the job is accepted, mark it as assigned
    $currentStatus = strtolower($efiling['status'] ?? 'pending');
    if ($currentStatus === 'pending') {
        $updateData['$set']['status'] = 'assigned';
    }
    
    if (empty($assignedStaffId)) {
        $updateData['$set']['assignedStaffId'] = $staffId;
        $updateData['$set']['assignedStaffName'] = $staffName;
        $updateData['$set']['assignedAt'] = new MongoDB\BSON\UTCDateTime();
    }
    
    $result = $efilingCollection->updateOne(
        [
            '$or' => [
                ['filingId' => $filingId],
                ['efilingId' => $filingId]
            ]
        ],
        $updateData
    );
    
    if ($result->getModifiedCount() > 0) {
        echo json_encode([
            "success" => true,
            "message" => "Job accepted successfully"
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "message" => "Failed to accept job"
        ]);
    }
    
} catch (Exception $e) {
    error_log("Error accepting job: " . $e->getMessage());
    echo json_encode([
        "success" => false,
        "message" => "An error occurred: " . $e->getMessage()
    ]);
}

