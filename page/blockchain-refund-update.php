<?php
require '../config/database.php';
$data = json_decode(file_get_contents('php://input'), true);

$id = $data['id'] ?? null;
$amount = $data['refundAmount'] ?? 0;
$txHash = $data['txHash'] ?? '';

if (!$id || !$txHash) {
    echo json_encode(['success' => false]);
    exit;
}

$collection = $db->incomeTax ?? $db->roadTax ?? $db->assessmentTax;

$collection->updateOne(
    ['_id' => new MongoDB\BSON\ObjectId($id)],
    [
        '$set' => [
            'refundAmount' => $amount,
            'refundInitiatedAt' => new MongoDB\BSON\UTCDateTime(),
            'refundRemarks' => 'Blockchain refund completed',
            'updatedAt' => new MongoDB\BSON\UTCDateTime()
        ],
        '$push' => [
            'audit' => [
                'status' => 'refunded',
                'event' => 'BLOCKCHAIN_REFUND',
                'amount' => $amount,
                'txHash' => $txHash,
                'at' => new MongoDB\BSON\UTCDateTime()
            ]
        ]
    ]
);

echo json_encode(['success' => true]);
