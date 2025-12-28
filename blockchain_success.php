<?php
session_start();
require 'config/database.php';

use MongoDB\BSON\UTCDateTime;

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$userId = $_SESSION['user_id'];

$billIds       = $_POST['bill_ids'] ?? [];
$txHash        = $_POST['txHash'] ?? '';
$payerAddress  = $_POST['payerAddress'] ?? '';

if (empty($billIds) || $txHash === '' || $payerAddress === '') {
    header("Location: bill.php");
    exit;
}

$billCollection    = $db->bill;
$paymentCollection = $db->payment;

$nowKL = new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur'));

$billCollection->updateMany(
    [
        'bill_id' => ['$in' => $billIds],
        'userId' => $userId,
        'bill_status' => 'Pending'
    ],
    [
        '$set' => [
            'bill_status' => 'Paid',
            'paid_via' => 'blockchain',
            'paid_at' => new UTCDateTime($nowKL)
        ]
    ]
);

$paymentCollection->insertOne([
    'userId'        => $userId,
    'bill_ids'      => $billIds,
    'payment_type'  => 'blockchain',
    'txHash'        => $txHash,
    'payerAddress'  => $payerAddress,
    'network'       => 'Ethereum',
    'status'        => 'Success',
    'created_at'    => new UTCDateTime($nowKL)
]);

header("Location: bill.php?blockchain=success");
exit;
