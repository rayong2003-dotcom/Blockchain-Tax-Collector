<?php
header('Content-Type: application/json');
require '../component/require.php'; 
require '../config/database.php'; 

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['id']) || !isset($data['action'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit;
}

$recordId = $data['id'];
$amount = floatval($data['amount']);
$remarks = $data['remarks'] ?? '';
$adminId = $_SESSION['user_id'] ?? 'SYSTEM'; 

try {
    $collection = $db->assessment_tax; 
    
    $query = null;
    $record = null;
    
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $query = ['_id' => new MongoDB\BSON\ObjectId($recordId)];
            $record = $collection->findOne($query);
        } catch (Exception $e) {
        }
    }
    
    if (!$record) {
        $record = $collection->findOne(['_id' => $recordId]);
    }
    
    if (!$record) {
        $record = $collection->findOne(['id' => $recordId]);
    }
    
    if (!$record) {
        error_log("Refund API: Record not found. ID searched: " . $recordId);
        echo json_encode([
            'success' => false, 
            'message' => 'Record not found. Please check the record ID.'
        ]);
        exit;
    }
    
    // Get the actual _id from the found record
    $actualId = $record['_id'];
    
    // Now update using the actual _id
    $updateResult = $collection->updateOne(
        ['_id' => $actualId],
        [
            '$set' => [
                'status' => 'refund_processing', 
                'refundAmount' => $amount,
                'refundInitiatedAt' => new MongoDB\BSON\UTCDateTime(),
                'refundInitiatedBy' => $adminId,
                'refundRemarks' => $remarks
            ],
            '$push' => [
                'audit' => [
                    'event' => 'REFUND_INITIATED',
                    'amount' => $amount,
                    'by' => $adminId,
                    'at' => new MongoDB\BSON\UTCDateTime(),
                    'remarks' => $remarks
                ]
            ]
        ]
    );

    if ($updateResult->getModifiedCount() > 0) {
        echo json_encode(['success' => true, 'message' => 'Refund initiated']);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'Record found but not updated. Matched: ' . $updateResult->getMatchedCount()
        ]);
    }
    
} catch (Exception $e) {
    error_log("Refund API Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

