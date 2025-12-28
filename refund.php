<?php
session_start();
require 'config/database.php';

use MongoDB\BSON\UTCDateTime;

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$billCollection = $db->bill;

/**
 * Fetch only REFUNDED bills for the logged-in user
 */
$billsCursor = $billCollection->find(
    [
        'userId' => $user_id,
        'bill_status' => 'Refunded'
    ],
    [
        'sort' => ['updated_at' => -1]
    ]
);

$refundedBills = iterator_to_array($billsCursor);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Tax Collector - Refunded Bills History</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="View refunded tax bills history.">
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="container">
            <section class="card">
                <h1 class="app-title">Tax Collector</h1>
                <h2 class="card-title">Refunded Bills History</h2>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Bill ID</th>
                                <th>Bill Type</th>
                                <th>Amount (RM)</th>
                                <th>Status</th>
                                <th>Refund Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($refundedBills)): ?>
                                <tr>
                                    <td colspan="5" style="text-align:center; padding:14px; color:#6b7280;">
                                        No refunded bills found.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($refundedBills as $bill): ?>
                                    <?php
                                    // Format refund date
                                    $refundDate = '';
                                    if (
                                        isset($bill['updated_at']) &&
                                        $bill['updated_at'] instanceof UTCDateTime
                                    ) {
                                        $dt = $bill['updated_at']->toDateTime();
                                        $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
                                        $refundDate = $dt->format('Y-m-d H:i');
                                    }

                                    // Bill type formatting
                                    $billType = ucfirst($bill['bill_type'] ?? '');
                                    if ($billType === 'Income')
                                        $billType = 'Income Tax';
                                    if ($billType === 'Road')
                                        $billType = 'Road Tax';
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($bill['bill_id'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($billType) ?></td>
                                        <td><?= number_format((float) ($bill['bill_amount'] ?? 0), 2) ?></td>
                                        <td>
                                            <span style="color:#16a34a; font-weight:600;">
                                                Refunded
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars($refundDate) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:16px; display:flex; gap:10px;">
                    <a class="btn primary" href="request-refund.php">Request Refund</a>
                    <a class="btn ghost" href="profile.php">Back to Profile</a>
                </div>
            </section>
        </main>
    </div>

    <script src="app.js"></script>
</body>

</html>