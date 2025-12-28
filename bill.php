<?php
session_start();
require 'config/database.php';
use MongoDB\BSON\UTCDateTime;

if (!isset($_SESSION['user_email'])) {
    header('Location: login.php');
    exit;
}

$user_email = $_SESSION['user_email'];

$user_collection = $db->users;
$property_collection = $db->assessment_tax;
$car_collection = $db->roadTax;
$efiling_collection = $db->efilings;
$bill_collection = $db->bill;

$user = $user_collection->findOne(['userEmail' => $user_email]);
if (!$user) {
    header('Location: login.php');
    exit;
}

$property = $property_collection->findOne(['userId' => $user['userId']], ['sort' => ['createdAt' => -1]]);
$car = $car_collection->findOne(['userId' => $user['userId']], ['sort' => ['createdAt' => -1]]);
$efiling = $efiling_collection->findOne(['userId' => $user['userId']], ['sort' => ['createdAt' => -1]]);

$tax_id = '';
function generateUniqueBillId($bill_collection)
{
    do {
        $bill_id = 'b' . rand(10000000000, 99999999999);
        $exists = $bill_collection->findOne(['bill_id' => $bill_id]);
    } while ($exists !== null);

    return $bill_id;
}

function maybeCreateBillForUser(
    $bill_collection,
    $taxId,
    $userId,
    string $bill_type,
    ?float $amount,
    string $intervalSpec,
    UTCDateTime $nowUtc
) {
    if ($amount === null) {
        return;
    }

    $now = $nowUtc->toDateTime();
    $now->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));

    $lastBill = $bill_collection->findOne(
        ['userId' => $userId, 'bill_type' => $bill_type],
        ['sort' => ['bill_createdAt' => -1]]
    );

    $shouldCreate = false;

    if ($lastBill === null) {
        $shouldCreate = true;
    } else {
        if ($lastBill['bill_createdAt'] instanceof UTCDateTime) {
            $lastDate = $lastBill['bill_createdAt']->toDateTime();
            $lastDate->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
        } else {
            $lastDate = clone $now;
        }

        $nextDue = clone $lastDate;
        $nextDue->modify($intervalSpec);
        if ($now >= $nextDue) {
            $shouldCreate = true;
        }
    }

    if ($shouldCreate) {
        $newBill = [
            'bill_id' => generateUniqueBillId($bill_collection),
            'bill_type' => $bill_type,
            'bill_taxId' => $taxId,
            'bill_amount' => (float) $amount,
            'bill_status' => 'Pending',
            'userId' => $userId,
            'bill_createdAt' => $nowUtc,
        ];

        $bill_collection->insertOne($newBill);
    }
}

$now = new MongoDB\BSON\UTCDateTime((new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur'))));

if ($property && (strtolower($property['status']) == 'approved')) {
    $amount = isset($property['annual_tax']) ? (float) $property['annual_tax'] : null;
    $tax_id = $property['propertyId'];
    maybeCreateBillForUser($bill_collection, $tax_id, $user['userId'], 'assessment', $amount, '+6 months', $now);
}

if ($car && (strtolower($car['status']) == 'approved')) {
    $amount = isset($car['roadTax']) ? (float) $car['roadTax'] : null;
    $tax_id = $car['carId'];
    maybeCreateBillForUser($bill_collection, $tax_id, $user['userId'], 'road', $amount, '+6 months', $now);
}

if ($efiling && (strtolower($efiling['status']) == 'approved')) {
    $amount = isset($efiling['totalTaxCharged']) ? (float) $efiling['totalTaxCharged'] : null;
    $tax_id = $efiling['efilingId'];
    if ($efiling['totalTaxCharged'] >= 1) {
        maybeCreateBillForUser($bill_collection, $tax_id, $user['userId'], 'income', $amount, '+1 month', $now);
    }
}


$pendingBillsCursor = $bill_collection->find(
    [
        'userId' => $user['userId'],
        'bill_status' => 'Pending'
    ],
    ['sort' => ['bill_createdAt' => -1]]
);

$pendingBills = iterator_to_array($pendingBillsCursor);

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Billing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="View your Malaysia tax bill details.">
    <style>
        body {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, sans-serif;
            margin: 0;
            background: #f3f4f6;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        .container {
            flex: 1;
            padding: 24px;
        }

        .card {
            background: #ffffff;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
        }

        .app-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 16px;
            color: #111827;
        }

        .bill-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .bill-table th,
        .bill-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            font-size: 14px;
        }

        .bill-table th {
            background: #f9fafb;
            font-weight: 600;
        }

        .form-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 12px;
        }

        .form-row label {
            font-weight: 600;
        }

        .form-row input[type="number"] {
            max-width: 200px;
            padding: 8px 10px;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            font-size: 14px;
        }

        .btn {
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-primary {
            background: #2563eb;
            color: #ffffff;
            margin-top: 16px;
        }

        .empty-text {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 8px;
        }

        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            background: #dbeafe;
            color: #1d4ed8;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="app-title">Tax Collector</h1>
                <h2 class="card-title">Malaysia Tax Bills</h2>

                <?php if (!empty($pendingBills)): ?>
                    <form id="e-Form" class="form" action="payment.php" method="post" novalidate>
                        <table class="bill-table">
                            <thead>
                                <tr>
                                    <th>Bill ID</th>
                                    <th>Bill Type</th>
                                    <th>Amount (RM)</th>
                                    <th>Created At</th>
                                    <th>Select</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pendingBills as $bill): ?>
                                    <?php
                                    $createdAtFormatted = '';
                                    if (isset($bill['bill_createdAt']) && $bill['bill_createdAt'] instanceof MongoDB\BSON\UTCDateTime) {
                                        $dt = $bill['bill_createdAt']->toDateTime();
                                        $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
                                        $createdAtFormatted = $dt->format('Y-m-d H:i');
                                    }

                                    $typeLabel = '';
                                    switch ($bill['bill_type']) {
                                        case 'income':
                                            $typeLabel = 'Income Tax';
                                            break;
                                        case 'road':
                                            $typeLabel = 'Road Tax';
                                            break;
                                        case 'assessment':
                                            $typeLabel = 'Assessment Tax';
                                            break;
                                        default:
                                            $typeLabel = ucfirst($bill['bill_type']);
                                    }
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($bill['bill_id']) ?></td>
                                        <td>
                                            <?= htmlspecialchars($typeLabel) ?>
                                            <span class="badge"><?= htmlspecialchars($bill['bill_status']) ?></span>
                                        </td>
                                        <td><?= number_format((float) $bill['bill_amount'], 2) ?></td>
                                        <td><?= htmlspecialchars($createdAtFormatted) ?></td>
                                        <td>
                                            <input type="checkbox" class="bill-checkbox" name="bill_ids[]"
                                                value="<?= htmlspecialchars($bill['bill_id']) ?>"
                                                data-amount="<?= htmlspecialchars((float) $bill['bill_amount']) ?>">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <div class="form-row">
                            <label for="total">Total Tax Amount (RM)</label>
                            <input type="number" id="total" name="total" value="0.00" step="0.01" readonly>
                        </div>
                        <button type="submit" class="btn btn-primary">Pay Now</button>
                    </form>
                <?php else: ?>
                    <p class="empty-text">You currently have no pending bills to pay.</p>
                <?php endif; ?>
            </section>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const totalInput = document.getElementById('total');
            const checkboxes = document.querySelectorAll('.bill-checkbox');

            function updateTotal() {
                let total = 0;

                document.querySelectorAll('.bill-checkbox:checked').forEach(cb => {
                    const amt = parseFloat(cb.dataset.amount || '0');
                    if (!isNaN(amt)) {
                        total += amt;
                    }
                });

                totalInput.value = total.toFixed(2);
            }

            checkboxes.forEach(cb => {
                cb.addEventListener('change', updateTotal);
            });

            updateTotal();
        });
    </script>
</body>

</html>