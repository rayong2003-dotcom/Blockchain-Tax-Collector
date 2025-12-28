<?php
header('Content-Type: application/json');
require '../component/require.php';
require '../config/database.php';

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['id']) || !isset($data['action']) || !isset($data['collection'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit;
}

$recordId = $data['id'];
$action = $data['action'];
$collectionName = $data['collection'];
$amount = floatval($data['amount'] ?? 0);
$adminId = $_SESSION['user_id'] ?? 'SYSTEM';
$adminName = $_SESSION['user_name'] ?? 'SYSTEM';

try {
    $collection = $db->{$collectionName};
    
    if (!$collection) {
        echo json_encode(['success' => false, 'message' => 'Invalid collection name']);
        exit;
    }
    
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
        echo json_encode(['success' => false, 'message' => 'Record not found']);
        exit;
    }
    
    $actualId = $record['_id'];
    $audit = $record['audit'] ?? [];
    
    if ($action === 'complete') {
        $updateFields = [
            'status' => 'refunded',
            'refundCompletedAt' => new MongoDB\BSON\UTCDateTime(),
            'refundCompletedBy' => $adminId,
            'refundCompletedByName' => $adminName,
            'updatedAt' => new MongoDB\BSON\UTCDateTime()
        ];
        
        $audit[] = [
            'event' => 'REFUND_COMPLETED',
            'amount' => $amount,
            'by' => $adminId,
            'byName' => $adminName,
            'at' => new MongoDB\BSON\UTCDateTime()
        ];
        
        $updateResult = $collection->updateOne(
            ['_id' => $actualId],
            [
                '$set' => array_merge($updateFields, ['audit' => $audit])
            ]
        );
        
        if ($updateResult->getModifiedCount() > 0 || $updateResult->getMatchedCount() > 0) {
            // Restore capacity when refund is completed
            $assignedStaffID = $record['assignedStaffId'] ?? ($record['assignee']['id'] ?? null);
            if (!empty($assignedStaffID)) {
                $capacityCollection = $db->staff_capacity;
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
                    
                    // Restore capacity (currentAssigned -1, remaining +1)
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
            
            echo json_encode(['success' => true, 'message' => 'Refund completed successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Record not updated']);
        }
        
    } elseif ($action === 'cancel') {
     
        $newStatus = 'approved';
        if ($collectionName === 'assessment_tax' || $collectionName === 'assessmentTax') {
            $newStatus = 'needs_info';
        }
        
        $updateFields = [
            'status' => $newStatus,
            'refundCancelledAt' => new MongoDB\BSON\UTCDateTime(),
            'refundCancelledBy' => $adminId,
            'refundCancelledByName' => $adminName,
            'updatedAt' => new MongoDB\BSON\UTCDateTime()
        ];
        
        $audit[] = [
            'event' => 'REFUND_CANCELLED',
            'amount' => $amount,
            'by' => $adminId,
            'byName' => $adminName,
            'at' => new MongoDB\BSON\UTCDateTime()
        ];
        
        $updateResult = $collection->updateOne(
            ['_id' => $actualId],
            [
                '$set' => array_merge($updateFields, ['audit' => $audit]),
                '$unset' => ['refundAmount' => '']
            ]
        );
        
        if ($updateResult->getModifiedCount() > 0 || $updateResult->getMatchedCount() > 0) {
            echo json_encode(['success' => true, 'message' => 'Refund cancelled successfully']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Record not updated']);
        }
        
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
    
} catch (Exception $e) {
    error_log("Process Refund API Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

