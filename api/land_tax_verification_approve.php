<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "error" => "Unauthorized"]);
    exit;
}

if (!empty($_POST)) {
    $recordId = $_POST['recordId'] ?? null;
    $decision = $_POST['decision'] ?? null;
    $remarks  = $_POST['remarks'] ?? '';
} else {
    $data = json_decode(file_get_contents("php://input"), true);
    $recordId = $data['recordId'] ?? null;
    $decision = $data['decision'] ?? null;
    $remarks  = $data['remarks'] ?? '';
}

if (!$recordId || !$decision) {
    echo json_encode(["success"=>false,"error"=>"Missing recordId or decision"]);
    exit;
}

$validDecisions = ['APPROVE','REJECT','NEEDS_INFO','INITIAL_REFUND'];
if (!in_array($decision, $validDecisions)) {
    echo json_encode(["success"=>false,"error"=>"Invalid decision"]);
    exit;
}

$statusMap = [
    'APPROVE'    => 'approved',
    'REJECT'     => 'rejected',
    'NEEDS_INFO' => 'needs-info',
    'INITIAL_REFUND' => 'initial-refund'
];
$newStatus = $statusMap[$decision];

try {
    $landTaxCollection = $db->landTax;
    $staffCollection   = $db->staff;
    $capacityCollection = $db->staff_capacity;

    $userId = $_SESSION["user_id"];
    $staff  = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);

    if (!$staff) {
        throw new Exception("Staff not found.");
    }

    $staffID   = $staff['staffID'] ?? '';
    $staffName = $staff['staffName'] ?? 'Unknown';

    $record = null;
    
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $record = $landTaxCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } catch (Exception $e) {
            error_log("Error finding record with ObjectId: " . $e->getMessage());
        }
    }

    if (!$record) {
        try {
            $record = $landTaxCollection->findOne(['_id' => $recordId]);
        } catch (Exception $e) {
            error_log("Error finding record with string _id: " . $e->getMessage());
        }
    }

    if (!$record) {
        try {
            $record = $landTaxCollection->findOne(['id' => $recordId]);
        } catch (Exception $e) {
            error_log("Error finding record with id field: " . $e->getMessage());
        }
    }
    
    if (!$record) {
        error_log("Land tax record not found. ID searched: " . $recordId);
        error_log("Collection name: landTax");
        throw new Exception("Land tax record not found. ID: " . $recordId);
    }

    /* -------------------------------------------------------
       Audit log
    ------------------------------------------------------- */
    $audit = $record['audit'] ?? [];
    $audit[] = [
        'at'   => new MongoDB\BSON\UTCDateTime(),
        'by'   => $staffID,
        'byName' => $staffName,
        'event' => $decision,
        'note'  => $remarks ?: ($decision . " decision made")
    ];

    $updateFields = [
        'status'            => $newStatus,
        'audit'             => $audit,
        'updatedAt'         => new MongoDB\BSON\UTCDateTime(),
        'lastDecisionById'  => $staffID,
        'lastDecisionByName'=> $staffName,
        'lastDecisionAt'    => new MongoDB\BSON\UTCDateTime()
    ];

    /* -------------------------------------------------------
       APPROVE
    ------------------------------------------------------- */
    if ($decision === 'APPROVE') {
        $updateFields['approvedAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['approvedBy'] = $staffID;
        $updateFields['approvedByName'] = $staffName;
    }

    /* -------------------------------------------------------
       REJECT
    ------------------------------------------------------- */
    if ($decision === 'REJECT') {
        $updateFields['rejectedAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['rejectedBy'] = $staffID;
        $updateFields['rejectionReason'] = $remarks;
    }

    /* -------------------------------------------------------
       INITIAL REFUND
    ------------------------------------------------------- */
    if ($decision === 'INITIAL_REFUND') {
        $updateFields['initialRefundAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['initialRefundBy'] = $staffID;
        $updateFields['initialRefundById'] = $staffID;
        $updateFields['initialRefundByName'] = $staffName;
        $updateFields['initialRefundRemarks'] = $remarks;
    }

    /* -------------------------------------------------------
       NEEDS INFO — HANDLE FILE UPLOADS
    ------------------------------------------------------- */
    if ($decision === 'NEEDS_INFO') {

        $updateFields['needsInfoAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['needsInfoBy'] = $staffID;
        $updateFields['needsInfoByName'] = $staffName;
        $updateFields['needsInfoDescription'] = $remarks;

        $savedFiles = [];

        if (!empty($_FILES['files']) && isset($_FILES['files']['tmp_name']) && is_array($_FILES['files']['tmp_name'])) {

            /* CHANGE FOLDER NAME */
            $uploadDir = __DIR__ . '/../uploads/land_tax_needs_info/';
            if (!is_dir($uploadDir)) {
                if (!mkdir($uploadDir, 0755, true)) {
                    throw new Exception("Failed to create upload directory.");
                }
            }

            foreach ($_FILES['files']['tmp_name'] as $i => $tmp) {
                if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) continue;

                $originalName = $_FILES['files']['name'][$i];

                if ($_FILES['files']['size'][$i] > 5 * 1024 * 1024) continue;

                $fileExtension = pathinfo($originalName, PATHINFO_EXTENSION);
                $fileName = 'needsinfo_' . $recordId . '_' . time() . '_' . uniqid() . '.' . $fileExtension;
                $filePath = $uploadDir . $fileName;

                /* CHANGE RELATIVE PATH */
                $relativePath = 'uploads/land_tax_needs_info/' . $fileName;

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
        }

        $updateFields['needsInfoAttachments'] = $savedFiles;
        $updateFields['needsInfoFiles'] = $savedFiles; 
    }

    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        $updateQuery = ['_id' => new MongoDB\BSON\ObjectId($recordId)];
    } else {
        $updateQuery = ['_id' => $recordId];
    }

    /* USE landTaxCollection */
    $result = $landTaxCollection->updateOne($updateQuery, ['$set' => $updateFields]);

    if ($result->getMatchedCount() === 0) {
        $result = $landTaxCollection->updateOne(['id' => $recordId], ['$set' => $updateFields]);
    }

    if ($result->getMatchedCount() > 0) {
        // Decrease capacity when task is completed (approved or rejected)
        $assignedStaffID = $record['assignedStaffId'] ?? ($record['assignee']['id'] ?? null);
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
        
        echo json_encode([
            "success"=>true,
            "status"=>$newStatus,
            "message"=>"Land tax record updated"
        ]);
    } else {
        echo json_encode(["success"=>false,"error"=>"Failed to update land tax record"]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success"=>false,"error"=>$e->getMessage()]);
}
?>
