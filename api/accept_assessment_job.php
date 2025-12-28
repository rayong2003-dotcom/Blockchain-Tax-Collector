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

if (!$recordId) {
    echo json_encode(["success" => false, "message" => "Missing recordId"]);
    exit;
}

try {
    $assessmentTaxCollection = $db->assessment_tax;
    $staffCollection = $db->staff;
    
    $userId = $_SESSION["user_id"];
    $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);
    
    if (!$staff) {
        echo json_encode(["success" => false, "message" => "Staff not found"]);
        exit;
    }
    
    $staffId = $staff['staffID'] ?? null;
    $staffName = $staff['staffName'] ?? $staff['name'] ?? 'Unknown';
    $staffDepartment = $staff['staffDepartment'] ?? $staff['department'] ?? null;
    
    $allowedDepartments = ['Assessment Tax Department', 'System Administration Department'];
    if (!in_array($staffDepartment, $allowedDepartments, true)) {
        echo json_encode(["success" => false, "message" => "Only Assessment Tax or System Administration staff can accept jobs"]);
        exit;
    }
    
    $record = null;
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $record = $assessmentTaxCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } catch (Exception $e) {
            $record = $assessmentTaxCollection->findOne(['_id' => $recordId]);
        }
    } else {
        $record = $assessmentTaxCollection->findOne(['_id' => $recordId]);
    }
    
    if (!$record) {
        echo json_encode(["success" => false, "message" => "Assessment tax record not found"]);
        exit;
    }
    
    if (!empty($record['acceptedAt']) || !empty($record['acceptedById'])) {
        echo json_encode(["success" => false, "message" => "This job has already been accepted"]);
        exit;
    }
    
    $assignedStaffId = $record['assignedStaffId'] ?? $record['assignee']['id'] ?? null;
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
    
    if (empty($assignedStaffId)) {
        $updateData['$set']['assignedStaffId'] = $staffId;
        $updateData['$set']['assignedStaffName'] = $staffName;
        $updateData['$set']['assignedAt'] = new MongoDB\BSON\UTCDateTime();
    }
    
    $query = [];
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $query = ['_id' => new MongoDB\BSON\ObjectId($recordId)];
        } catch (Exception $e) {
            $query = ['_id' => $recordId];
        }
    } else {
        $query = ['_id' => $recordId];
    }
    
    $result = $assessmentTaxCollection->updateOne($query, $updateData);
    
    if ($result->getMatchedCount() === 0) {
        $result = $assessmentTaxCollection->updateOne(['id' => $recordId], $updateData);
    }
    
    if ($result->getModifiedCount() > 0) {
        echo json_encode([
            "success" => true,
            "message" => "Assessment tax job accepted successfully"
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "message" => "Failed to accept assessment tax job"
        ]);
    }
    
} catch (Exception $e) {
    error_log("Error accepting assessment tax job: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "An error occurred while accepting the job"
    ]);
}
?>

