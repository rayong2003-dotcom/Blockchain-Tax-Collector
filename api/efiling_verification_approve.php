<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require '../config/database.php';

// Clear any output that might have been generated
ob_clean();

// Set JSON header
header('Content-Type: application/json');

if (!isset($_SESSION["user_id"])) {
    ob_clean();
    http_response_code(401);
    echo json_encode(["success" => false, "error" => "Unauthorized"]);
    exit;
}

if (!empty($_POST)) {
    $filingId = $_POST['filingId'] ?? null;
    $decision = $_POST['decision'] ?? null;
    $remarks = $_POST['remarks'] ?? '';
    $filesData = null; // Files will come through $_FILES
} else {
$data = json_decode(file_get_contents("php://input"), true);
$filingId = $data['filingId'] ?? null;
$decision = $data['decision'] ?? null; 
$remarks = $data['remarks'] ?? '';
$filesData = $data['filesData'] ?? null; 
}

if (!$filingId || !$decision) {
    ob_clean();
    echo json_encode(["success" => false, "error" => "Missing filingId or decision"]);
    exit;
}

// Validate decision
$validDecisions = ['APPROVE', 'REJECT', 'NEEDS_INFO', 'INITIAL_REFUND'];
if (!in_array($decision, $validDecisions)) {
    ob_clean();
    echo json_encode(["success" => false, "error" => "Invalid decision"]);
    exit;
}

// Map decision to status
$statusMap = [
    'APPROVE' => 'approved',
    'REJECT' => 'rejected',
    'NEEDS_INFO' => 'needs-info',
    'INITIAL_REFUND' => 'initial-refund'
];
$newStatus = $statusMap[$decision];

try {
    $efilingCollection = $db->efilings;
    $staffCollection = $db->staff;
    $capacityCollection = $db->staff_capacity;
    
    if (!$efilingCollection) {
        throw new Exception("Database collection not found.");
    }
    
    $userId = $_SESSION["user_id"];
    $staff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);
    
    if (!$staff) {
        throw new Exception("Staff not found.");
    }
    
    $staffID = $staff['staffID'] ?? '';
    $staffName = $staff['staffName'] ?? 'Unknown';
    $staffRole = $staff['staffRole'] ?? '';
    $staffDepartment = $staff['staffDepartment'] ?? '';
    
    $efiling = $efilingCollection->findOne([
        '$or' => [
            ['filingId' => $filingId],
            ['efilingId' => $filingId]
        ]
    ]);
    
    if (!$efiling) {
        throw new Exception("E-filing not found.");
    }
    
    $assignedStaffId = $efiling['assignedStaffId'] ?? 
                      ($efiling['assignee'] && is_array($efiling['assignee']) ? $efiling['assignee']['id'] : null) ??
                      $efiling['acceptedById'] ?? null;
    
    $isAssignedToMe = false;
    if ($assignedStaffId) {
        $isAssignedToMe = (
            $assignedStaffId === $staffID ||
            $assignedStaffId === (string)$userId ||
            (string)$assignedStaffId === (string)$staffID ||
            (string)$assignedStaffId === (string)$userId
        );
    }
    
    // Only assigned staff can make decisions (not Director/Admin)
    if (!$isAssignedToMe) {
        $assignedName = $efiling['assignedStaffName'] ?? 
                       ($efiling['assignee'] && is_array($efiling['assignee']) ? $efiling['assignee']['name'] : null) ??
                       $efiling['acceptedByName'] ?? 
                       'another staff member';
        throw new Exception("This e-filing is assigned to {$assignedName}. Only the assigned staff can make decisions.");
    }
    
    $audit = $efiling['audit'] ?? [];
    
    $audit[] = [
        'at' => new MongoDB\BSON\UTCDateTime(),
        'by' => $staffID,
        'byName' => $staffName,
        'event' => $decision,
        'note' => $remarks ?: ($decision . ' decision made')
    ];
    
    // Update e-filing status and audit
    $updateFields = [
        'status' => $newStatus,
        'audit' => $audit,
        'updatedAt' => new MongoDB\BSON\UTCDateTime(),
        'lastDecisionById' => $staffID,
        'lastDecisionByName' => $staffName,
        'lastDecisionAt' => new MongoDB\BSON\UTCDateTime()
    ];

    $unsetFields = [];
    
    // If approved, also set approvedAt and approvedBy
    if ($decision === 'APPROVE') {
        $updateFields['approvedAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['approvedBy'] = $staffID;
        $updateFields['approvedById'] = $staffID;
        $updateFields['approvedByName'] = $staffName;
        // Approved filings no longer need assignment
        $unsetFields['assignedStaffId'] = true;
        $unsetFields['assignedStaffName'] = true;
        $unsetFields['assignedAt'] = true;
    }
    
    // If rejected, also set rejectedAt and rejectedBy
    if ($decision === 'REJECT') {
        $updateFields['rejectedAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['rejectedBy'] = $staffID;
        $updateFields['rejectedById'] = $staffID;
        $updateFields['rejectedByName'] = $staffName;
        $updateFields['rejectionReason'] = $remarks;
    }
    
    // If needs-info, also set needsInfoAt, needsInfoBy, and files if provided
    if ($decision === 'NEEDS_INFO') {
        $updateFields['needsInfoAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['needsInfoBy'] = $staffID;
        $updateFields['needsInfoById'] = $staffID;
        $updateFields['needsInfoByName'] = $staffName;
        $updateFields['needsInfoDescription'] = $remarks;
        
            $savedFiles = [];
        $hasUploadedFiles = !empty($_FILES['files']) && isset($_FILES['files']['tmp_name']) && is_array($_FILES['files']['tmp_name']);
        $hasBase64Files = $filesData && is_array($filesData) && count($filesData) > 0;
        
        if ($hasUploadedFiles || $hasBase64Files) {
            $uploadDir = __DIR__ . '/../uploads/efiling_needs_info/';
            if (!is_dir($uploadDir)) {
                if (!mkdir($uploadDir, 0755, true)) {
                    throw new Exception("Failed to create upload directory.");
                }
            }
        }
        
        if ($hasUploadedFiles) {
            foreach ($_FILES['files']['tmp_name'] as $i => $tmp) {
                if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) continue;
                
                $originalName = $_FILES['files']['name'][$i];
                if ($_FILES['files']['size'][$i] > 5 * 1024 * 1024) continue;
                
                $fileExtension = pathinfo($originalName, PATHINFO_EXTENSION);
                $fileName = 'needs_info_' . $filingId . '_' . time() . '_' . uniqid() . '.' . $fileExtension;
                $filePath = $uploadDir . $fileName;
                $relativePath = 'uploads/efiling_needs_info/' . $fileName;
                
                if (move_uploaded_file($tmp, $filePath)) {
                    $savedFiles[] = [
                        'name' => $originalName,
                        'type' => $_FILES['files']['type'][$i],
                        'size' => $_FILES['files']['size'][$i],
                        'path' => $relativePath,
                        'uploadedAt' => new MongoDB\BSON\UTCDateTime()
                    ];
            }
            }
        } elseif ($hasBase64Files) {
            foreach ($filesData as $fileObj) {
                if (!isset($fileObj['data']) || !isset($fileObj['name'])) {
                    continue;
                }
                
                $base64Data = $fileObj['data'];
                if (preg_match('/^data:([^;]+);base64,(.+)$/', $base64Data, $matches)) {
                    $mimeType = $matches[1];
                    $fileData = base64_decode($matches[2]);
                } else {
                    $fileData = base64_decode($base64Data);
                    $mimeType = $fileObj['type'] ?? 'application/octet-stream';
                }
                
                $fileExtension = pathinfo($fileObj['name'], PATHINFO_EXTENSION);
                if (empty($fileExtension)) {
                    $extensions = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/gif' => 'gif',
                        'image/webp' => 'webp',
                        'application/pdf' => 'pdf',
                        'application/msword' => 'doc',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx'
                    ];
                    $fileExtension = $extensions[$mimeType] ?? 'bin';
                }
                
                $fileName = 'needs_info_' . $filingId . '_' . time() . '_' . uniqid() . '.' . $fileExtension;
                $filePath = $uploadDir . $fileName;
                $relativePath = 'uploads/efiling_needs_info/' . $fileName;
                
                if (file_put_contents($filePath, $fileData) !== false) {
                    $savedFiles[] = [
                        'name' => $fileObj['name'],
                        'type' => $mimeType,
                        'size' => $fileObj['size'] ?? strlen($fileData),
                        'path' => $relativePath,
                        'uploadedAt' => new MongoDB\BSON\UTCDateTime()
                    ];
                }
                }
            }
            
            if (count($savedFiles) > 0) {
            $updateFields['needsInfoAttachments'] = $savedFiles;
                $updateFields['needsInfoFiles'] = $savedFiles;
        }
    }

    if ($decision === 'INITIAL_REFUND') {
        $updateFields['initialRefundAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['initialRefundBy'] = $staffID;
        $updateFields['initialRefundById'] = $staffID;
        $updateFields['initialRefundByName'] = $staffName;
        $updateFields['initialRefundRemarks'] = $remarks;
    }
    
    $updateOps = [
        '$set' => $updateFields
    ];

    if (!empty($unsetFields)) {
        $updateOps['$unset'] = $unsetFields;
    }

    $result = $efilingCollection->updateOne([
        '$or' => [
            ['filingId' => $filingId],
            ['efilingId' => $filingId]
        ]
    ], $updateOps);
    
    if ($result->getModifiedCount() > 0 || $result->getMatchedCount() > 0) {
        // Decrease capacity when task is completed (approved or rejected)
        $assignedStaffID = $efiling['assignedStaffId'] ?? ($efiling['assignee']['id'] ?? null);
        if (($decision === 'APPROVE' || $decision === 'REJECT') && !empty($assignedStaffID)) {
            $capacity = $capacityCollection->findOne(['staffID' => $assignedStaffID]);
            
            if ($capacity) {
                // Handle MongoDB BSON number types
                $currentAssigned = $capacity['currentAssigned'] ?? 0;
                if (is_object($currentAssigned)) {
                    $currentAssigned = (int)(string)$currentAssigned;
                } else {
                    $currentAssigned = (int)$currentAssigned;
                }
                
                $totalCapacity = $capacity['totalCapacity'] ?? 10;
                if (is_object($totalCapacity)) {
                    $totalCapacity = (int)(string)$totalCapacity;
                } else {
                    $totalCapacity = (int)$totalCapacity;
                }
                
                // Decrease capacity (currentAssigned -1, remaining +1)
                $newAssigned = max(0, $currentAssigned - 1);
                $newRemaining = min($totalCapacity, $totalCapacity - $newAssigned);
                
                $capacityCollection->updateOne(
                    ['staffID' => $assignedStaffID],
                    [
                        '$set' => [
                            'currentAssigned' => $newAssigned,
                            'remaining' => $newRemaining
                        ]
                    ]
                );
            }
        }
        
        ob_clean();
        echo json_encode([
            "success" => true,
            "message" => "E-filing status updated successfully",
            "status" => $newStatus
        ]);
    } else {
        ob_clean();
        echo json_encode(["success" => false, "error" => "Failed to update e-filing status"]);
    }
    
} catch (Exception $e) {
    // Clear any output before sending error
    ob_clean();
    http_response_code(500);
    echo json_encode(["success" => false, "error" => $e->getMessage()]);
    exit;
}

// End output buffering
ob_end_flush();
?>

