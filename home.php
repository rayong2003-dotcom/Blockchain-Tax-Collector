<?php
session_start();
require 'config/database.php';

use MongoDB\BSON\UTCDateTime;

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

$billCollection = $db->bill;
$paymentCollection = $db->payment;
$efilingCollection = $db->efilings;
$assessmentCollection = $db->assessment_tax;
$roadTaxCollection = $db->roadTax;

$paymentsCursor = $paymentCollection->find(
    [
        'userId' => $userId,
        'payment_status' => 'Success'
    ],
    ['sort' => ['created_at' => -1]]
);

$rows = [];

$typeLabels = [
    'income' => 'Income Tax',
    'road' => 'Road Tax',
    'assessment' => 'Assessment Tax',
    'land' => 'Land Tax',
];

$methodLabels = [
    'card' => 'Credit/Debit Card',
    'bank' => 'FPX Bank Transfer',
    'ewallet' => 'E-Wallet',
];

$monthlyTotals = array_fill(1, 12, 0);

foreach ($paymentsCursor as $payment) {
    $methodKey = $payment['payment_method'] ?? '';
    $methodText = $methodLabels[$methodKey] ?? ucfirst($methodKey);

    if (isset($payment['created_at'])) {
        if ($payment['created_at'] instanceof UTCDateTime) {
            $dt = $payment['created_at']->toDateTime();
            $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
        } else {
            $dt = new DateTime($payment['created_at']);
        }
        $dateText = $dt->format('Y-m-d');
        $month = (int) $dt->format("n");
    } else {
        $dateText = "-";
        $month = 0;
    }

    $billIds = $payment['bill_ids'] ?? [];

    foreach ($billIds as $billId) {
        $bill = $billCollection->findOne(['bill_id' => $billId]);
        if (!$bill)
            continue;

        $typeKey = $bill['bill_type'] ?? '';
        $typeText = $typeLabels[$typeKey] ?? ucfirst($typeKey);

        $amount = (float) ($bill['bill_amount'] ?? 0);
        $taxRef = $bill['bill_taxId'] ?? '';

        $rows[] = [
            'type' => $typeText,
            'billId' => $billId,
            'method' => $methodText,
            'amount' => $amount,
            'date' => $dateText,
            'desc' => $taxRef,
        ];

        if ($month >= 1 && $month <= 12) {
            $monthlyTotals[$month] += $amount;
        }
    }
}

/* ------------------------------
   Helpers for submitted forms
------------------------------ */
function fmtDateYmd($value): string
{
    if ($value instanceof UTCDateTime) {
        $dt = $value->toDateTime();
        $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
        return $dt->format('Y-m-d');
    }
    if (is_string($value) && $value !== '') {
        $ts = strtotime($value);
        if ($ts !== false)
            return date('Y-m-d', $ts);
    }
    return '-';
}

function isNeedsInfo($status): bool
{
    return strtolower(trim((string) $status)) === 'needs-info';
}

/* ------------------------------
   Fetch submitted forms
------------------------------ */
$efilingDocs = iterator_to_array($efilingCollection->find(
    ['userId' => $userId],
    ['sort' => ['createdAt' => -1]]
));

$assessmentDocs = iterator_to_array($assessmentCollection->find(
    ['userId' => $userId],
    ['sort' => ['createdAt' => -1]]
));

$roadDocs = iterator_to_array($roadTaxCollection->find(
    ['userId' => $userId],
    ['sort' => ['createdAt' => -1]]
));

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Dashboard</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f4f6f9;
            color: #1a1f36;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        .container {
            flex: 1;
            padding: 2rem;
        }

        .card {
            background: #fff;
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.08);
            margin-bottom: 1.5rem;
        }

        .card-title {
            font-size: 1.4rem;
            font-weight: 700;
            margin: 0 0 0.75rem 0;
        }

        #collectionsChart {
            max-height: 350px;
            margin-top: 20px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
            font-size: 0.9rem;
        }

        th,
        td {
            padding: 10px;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }

        th {
            background: #f1f5f9;
            font-weight: 600;
        }

        .btn {
            display: inline-block;
            padding: 8px 12px;
            background: #3b82f6;
            color: #fff;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.85rem;
            white-space: nowrap;
        }

        .btn.ghost {
            background: #e2e8f0;
            color: #1a1f36;
        }

        .status-pill {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
            background: #eef2ff;
            color: #3730a3;
            text-transform: uppercase;
        }

        .status-needs {
            background: #fef3c7;
            color: #92400e;
        }

        .empty-text {
            margin-top: 0.5rem;
            color: #6b7280;
            font-size: 0.95rem;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="container">

            <!-- Collections Trend -->
            <section class="card">
                <h2 class="card-title">Collections Trend</h2>
                <canvas id="collectionsChart"></canvas>
            </section>

            <!-- Tax Payment History -->
            <section class="card">
                <h2 class="card-title">Tax Payment History</h2>

                <?php if (empty($rows)): ?>
                    <p class="empty-text">You have not made any successful tax payments yet.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Tax Type</th>
                                <th>Bill ID</th>
                                <th>Amount (RM)</th>
                                <th>Method</th>
                                <th>Date</th>
                                <th>Reference</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['type']) ?></td>
                                    <td><?= htmlspecialchars($row['billId']) ?></td>
                                    <td>RM <?= number_format((float) $row['amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($row['method']) ?></td>
                                    <td><?= htmlspecialchars($row['date']) ?></td>
                                    <td>
                                        <a href="displayReference.php?ref=<?= urlencode($row['desc']) ?>"
                                            style="color:#3b82f6; text-decoration:underline;">
                                            <?= htmlspecialchars($row['desc']) ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <!-- E-Filing Submissions -->
            <section class="card">
                <h2 class="card-title">E-Filing Submissions</h2>

                <?php if (empty($efilingDocs)): ?>
                    <p class="empty-text">No e-filing submissions found.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>E-Filing ID</th>
                                <th>Total Tax Charged (RM)</th>
                                <th>Created At</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($efilingDocs as $doc):
                                $efilingId = (string) ($doc['efilingId'] ?? '');
                                $totalTaxCharged = (float) ($doc['totalTaxCharged'] ?? 0);
                                $createdAt = fmtDateYmd($doc['createdAt'] ?? null);
                                $statusRaw = (string) ($doc['status'] ?? '-');
                                $needs = isNeedsInfo($statusRaw);

                                $actionUrl = $needs
                                    ? "update_efiling.php?efilingId=" . urlencode($efilingId)
                                    : "displayReference.php?ref=" . urlencode($efilingId);

                                $actionText = $needs ? "Update" : "View";
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($efilingId) ?></td>
                                    <td>RM <?= number_format($totalTaxCharged, 2) ?></td>
                                    <td><?= htmlspecialchars($createdAt) ?></td>
                                    <td>
                                        <span class="status-pill <?= $needs ? 'status-needs' : '' ?>">
                                            <?= htmlspecialchars($statusRaw) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="btn" href="<?= $actionUrl ?>"><?= $actionText ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <!-- Assessment Tax Submissions -->
            <section class="card">
                <h2 class="card-title">Assessment Tax Submissions</h2>

                <?php if (empty($assessmentDocs)): ?>
                    <p class="empty-text">No assessment tax submissions found.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Property ID</th>
                                <th>Annual Tax (RM)</th>
                                <th>Created At</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($assessmentDocs as $doc):
                                $propertyId = (string) ($doc['propertyId'] ?? '');
                                $annualTax = (float) ($doc['annual_tax'] ?? 0);
                                $createdAt = fmtDateYmd($doc['createdAt'] ?? null);
                                $statusRaw = (string) ($doc['status'] ?? '-');
                                $needs = isNeedsInfo($statusRaw);

                                $actionUrl = $needs
                                    ? "update_property.php?propertyId=" . urlencode($propertyId)
                                    : "displayReference.php?ref=" . urlencode($propertyId);

                                $actionText = $needs ? "Update" : "View";
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($propertyId) ?></td>
                                    <td>RM <?= number_format($annualTax, 2) ?></td>
                                    <td><?= htmlspecialchars($createdAt) ?></td>
                                    <td>
                                        <span class="status-pill <?= $needs ? 'status-needs' : '' ?>">
                                            <?= htmlspecialchars($statusRaw) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="btn" href="<?= $actionUrl ?>"><?= $actionText ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

            <!-- Road Tax Submissions -->
            <section class="card">
                <h2 class="card-title">Road Tax Submissions</h2>

                <?php if (empty($roadDocs)): ?>
                    <p class="empty-text">No road tax submissions found.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Car ID</th>
                                <th>Plate Number</th>
                                <th>Road Tax (RM)</th>
                                <th>Created At</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($roadDocs as $doc):
                                $carId = (string) ($doc['carId'] ?? '');
                                $plateNumber = (string) ($doc['plateNumber'] ?? '-');
                                $roadTax = (float) ($doc['roadTax'] ?? 0);
                                $createdAt = fmtDateYmd($doc['createdAt'] ?? null);
                                $statusRaw = (string) ($doc['status'] ?? '-');
                                $needs = isNeedsInfo($statusRaw);

                                $actionUrl = $needs
                                    ? "update_car.php?carId=" . urlencode($carId)
                                    : "displayReference.php?ref=" . urlencode($carId);

                                $actionText = $needs ? "Update" : "View";
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($carId) ?></td>
                                    <td><?= htmlspecialchars($plateNumber) ?></td>
                                    <td>RM <?= number_format($roadTax, 2) ?></td>
                                    <td><?= htmlspecialchars($createdAt) ?></td>
                                    <td>
                                        <span class="status-pill <?= $needs ? 'status-needs' : '' ?>">
                                            <?= htmlspecialchars($statusRaw) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="btn" href="<?= $actionUrl ?>"><?= $actionText ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>

        </main>
    </div>

    <script>
        const monthlyTotals = <?= json_encode(array_values($monthlyTotals)); ?>;

        new Chart(document.getElementById("collectionsChart"), {
            type: "line",
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: "Total Collections (RM)",
                    data: monthlyTotals,
                    borderColor: "#3b82f6",
                    backgroundColor: "rgba(59,130,246,0.25)",
                    borderWidth: 3,
                    tension: 0.35,
                    pointRadius: 5,
                    pointBackgroundColor: "#3b82f6",
                    fill: true
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
    </script>

</body>

</html>