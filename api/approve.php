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
    $assessmentCollection = $db->assessment_tax;
    $staffCollection      = $db->staff;

    $userId = $_SESSION["user_id"];
    $staff  = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);

    if (!$staff) throw new Exception("Staff not found.");

    $staffID   = $staff['staffID'] ?? '';
    $staffName = $staff['staffName'] ?? 'Unknown';

    $record = null;

    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $record = $assessmentCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } catch (Exception $e) {}
    }

    if (!$record) $record = $assessmentCollection->findOne(['_id' => $recordId]);
    if (!$record) $record = $assessmentCollection->findOne(['id' => $recordId]);
    if (!$record) $record = $assessmentCollection->findOne(['taxpayerId' => $recordId]);
    if (!$record) $record = $assessmentCollection->findOne(['userId' => $recordId]);

    if (!$record) throw new Exception("Assessment tax record not found.");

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

    if ($decision === 'APPROVE') {
        $updateFields['approvedAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['approvedBy'] = $staffID;
        $updateFields['approvedByName'] = $staffName;
    }

    if ($decision === 'REJECT') {
        $updateFields['rejectedAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['rejectedBy'] = $staffID;
        $updateFields['rejectionReason'] = $remarks;
    }

    if ($decision === 'INITIAL_REFUND') {
        $updateFields['initialRefundAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['initialRefundBy'] = $staffID;
        $updateFields['initialRefundById'] = $staffID;
        $updateFields['initialRefundByName'] = $staffName;
        $updateFields['initialRefundRemarks'] = $remarks;
    }

    if ($decision === 'NEEDS_INFO') {
        $updateFields['needsInfoAt'] = new MongoDB\BSON\UTCDateTime();
        $updateFields['needsInfoBy'] = $staffID;
        $updateFields['needsInfoByName'] = $staffName;
        $updateFields['needsInfoDescription'] = $remarks;

        $savedFiles = [];

        if (!empty($_FILES['files']) && is_array($_FILES['files']['tmp_name'])) {
            $uploadDir = __DIR__ . '/../uploads/assessment_tax_needs_info/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            foreach ($_FILES['files']['tmp_name'] as $i => $tmp) {
                if ($_FILES['files']['error'][$i] !== UPLOAD_ERR_OK) continue;
                if ($_FILES['files']['size'][$i] > 5 * 1024 * 1024) continue;

                $originalName = $_FILES['files']['name'][$i];
                $ext = pathinfo($originalName, PATHINFO_EXTENSION);

                $fileName = "needsinfo_{$recordId}_" . time() . "_" . uniqid() . "." . $ext;
                $absolute = $uploadDir . $fileName;
                $relative = 'uploads/assessment_tax_needs_info/' . $fileName;

                if (move_uploaded_file($tmp, $absolute)) {
                    $savedFiles[] = [
                        'name' => $originalName,
                        'type' => $_FILES['files']['type'][$i],
                        'size' => $_FILES['files']['size'][$i],
                        'path' => $relative,
                        'uploadedAt' => new MongoDB\BSON\UTCDateTime()
                    ];
                }
            }
        }

        $updateFields['needsInfoAttachments'] = $savedFiles;
        $updateFields['needsInfoFiles'] = $savedFiles;
    }

    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        $query = ['_id' => new MongoDB\BSON\ObjectId($recordId)];
    } else {
        $query = ['_id' => $recordId];
    }

    $result = $assessmentCollection->updateOne($query, ['$set' => $updateFields]);

    if ($result->getMatchedCount() === 0)
        $result = $assessmentCollection->updateOne(['id' => $recordId], ['$set'=>$updateFields]);

    if ($result->getMatchedCount() > 0) {
        echo json_encode([
            "success"=>true,
            "status"=>$newStatus,
            "message"=>"Assessment tax record updated"
        ]);
        exit;
    }

    echo json_encode(["success"=>false,"error"=>"Failed to update assessment tax record"]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success"=>false,"error"=>$e->getMessage()]);
}
?>
