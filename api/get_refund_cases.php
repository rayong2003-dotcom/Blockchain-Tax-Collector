<?php
header('Content-Type: application/json');
require '../component/require.php';
require '../config/database.php';

try {
    $refundCases = [];
    
    $collections = [
        ['name' => 'efilings', 'taxCategory' => 'income', 'amountField' => 'refundAmount'],
        ['name' => 'landTax', 'taxCategory' => 'land', 'amountField' => 'refundAmount'],
        ['name' => 'assessment_tax', 'taxCategory' => 'assessment', 'amountField' => 'refundAmount'],
        ['name' => 'roadTax', 'taxCategory' => 'road', 'amountField' => 'refundAmount']
    ];
    
    foreach ($collections as $collectionInfo) {
        try {
            $collection = $db->{$collectionInfo['name']};
            $cursor = $collection->find([
                '$or' => [
                    ['status' => 'refund_processing'],
                    ['status' => 'refund'],
                    ['status' => 'refunded'],
                    ['refundAmount' => ['$exists' => true, '$gt' => 0]]
                ]
            ], ['sort' => ['_id' => -1]]);
            
            foreach ($cursor as $doc) {
                $status = strtolower($doc['status'] ?? 'pending');
                
                if (strpos($status, 'refund') === false && !isset($doc['refundAmount'])) {
                    continue;
                }
                
                $id = (string)$doc['_id'];
                $name = $doc['name'] ?? $doc['propertyOwner'] ?? $doc['owner_name'] ?? 'Unknown';
                
                $refundAmount = 0;
                if (isset($doc['refundAmount'])) {
                    $rawAmount = $doc['refundAmount'];
                    if (is_array($rawAmount)) {
                        $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                    }
                    $refundAmount = floatval($rawAmount);
                }
                
                if ($refundAmount <= 0) {
                    continue;
                }
                
                $createdDate = date('Y-m-d');
                if (isset($doc['createdAt'])) {
                    if ($doc['createdAt'] instanceof MongoDB\BSON\UTCDateTime) {
                        $createdDate = $doc['createdAt']->toDateTime()->format('Y-m-d');
                    } else {
                        $createdDate = date('Y-m-d', strtotime($doc['createdAt']));
                    }
                } elseif (isset($doc['refundInitiatedAt'])) {
                    if ($doc['refundInitiatedAt'] instanceof MongoDB\BSON\UTCDateTime) {
                        $createdDate = $doc['refundInitiatedAt']->toDateTime()->format('Y-m-d');
                    }
                }
                
                $reason = 'overpayment';
                if (isset($doc['refundReason'])) {
                    $reason = $doc['refundReason'];
                }
                
                $normalizedStatus = 'refund_processing';
                if ($status === 'refund' || $status === 'refunded') {
                    $normalizedStatus = 'refunded';
                } elseif ($status === 'refund_processing') {
                    $normalizedStatus = 'refund_processing';
                }
                
                $refundCases[] = [
                    'id' => $id,
                    'taxpayerId' => $doc['taxpayerId'] ?? $doc['userId'] ?? '',
                    'taxpayerName' => $name,
                    'taxCategory' => $collectionInfo['taxCategory'],
                    'refundAmount' => $refundAmount,
                    'reason' => $reason,
                    'status' => $normalizedStatus,
                    'createdDate' => $createdDate,
                    'collection' => $collectionInfo['name']
                ];
            }
        } catch (Exception $e) {
            error_log("Error processing collection {$collectionInfo['name']}: " . $e->getMessage());
        }
    }
    
    echo json_encode([
        'success' => true,
        'cases' => $refundCases
    ]);
    
} catch (Exception $e) {
    error_log("Error fetching refund cases: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'cases' => []
    ]);
}
?>

