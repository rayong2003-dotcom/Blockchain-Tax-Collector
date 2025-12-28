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
$bankName = $data['bank_name'] ?? '';
$accountNo = $data['account_no'] ?? '';
$referenceId = $data['reference_id'] ?? '';
$amount = floatval($data['amount'] ?? 0);
$adminId = $_SESSION['user_id'] ?? 'SYSTEM';
$adminName = $_SESSION['user_name'] ?? 'SYSTEM';

if (empty($bankName) || empty($accountNo) || empty($referenceId)) {
    echo json_encode(['success' => false, 'message' => 'Bank details are required']);
    exit;
}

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
    
    $updateFields = [
        'status' => 'refunded',
        'refundCompletedAt' => new MongoDB\BSON\UTCDateTime(),
        'refundCompletedBy' => $adminId,
        'refundCompletedByName' => $adminName,
        'refundBankName' => $bankName,
        'refundAccountNo' => $accountNo,
        'refundReferenceId' => $referenceId,
        'updatedAt' => new MongoDB\BSON\UTCDateTime()
    ];
    
    $audit[] = [
        'event' => 'REFUND_COMPLETED',
        'amount' => $amount,
        'bankName' => $bankName,
        'accountNo' => $accountNo,
        'referenceId' => $referenceId,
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
        // Save refund details to payment collection
        try {
            $paymentCollection = $db->payment;
            
            // Determine the correct tax ID based on collection type
            $taxId = '';
            if ($collectionName === 'efilings') {
                // Income Tax: use efilingId
                $taxId = $record['efilingId'] ?? $record['filingId'] ?? (string)$actualId;
            } elseif ($collectionName === 'assessment_tax') {
                // Assessment Tax: use propertyId
                $taxId = $record['propertyId'] ?? $record['accountNo'] ?? $record['property_id'] ?? (string)$actualId;
            } elseif ($collectionName === 'roadTax') {
                // Road Tax: use carId
                $taxId = $record['carId'] ?? $record['vehicleId'] ?? (string)$actualId;
            } elseif ($collectionName === 'landTax') {
                // Land Tax: use title_number
                $taxId = $record['title_number'] ?? $record['titleNumber'] ?? (string)$actualId;
            } else {
                // Fallback to MongoDB _id if collection type is unknown
                $taxId = (string)$actualId;
            }
            
            // Convert to string if it's an object
            if (is_object($taxId)) {
                $taxId = (string)$taxId;
            }
            
            $paymentRecord = [
                'refundAmount' => $amount,
                'refund_tax_id' => $taxId,
                'refundBy' => $adminId,
                'refundUserName' => $adminName,
                'refundBankName' => $bankName,
                'refundAccountNo' => $accountNo,
                'refundReferenceId' => $referenceId,
                'taxCollection' => $collectionName,
                'refundCompletedAt' => new MongoDB\BSON\UTCDateTime(),
                'createdAt' => new MongoDB\BSON\UTCDateTime(),
                'updatedAt' => new MongoDB\BSON\UTCDateTime()
            ];
            
            $paymentCollection->insertOne($paymentRecord);
        } catch (Exception $e) {
            error_log("Error saving to payment collection: " . $e->getMessage());
            // Continue even if payment collection save fails
        }
        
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
            'success' => true, 
            'message' => 'Refund completed successfully',
            'bankName' => $bankName
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Record not updated']);
    }
    
} catch (Exception $e) {
    error_log("Complete Refund API Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>

