<?php
session_start();
require 'config/database.php';

use MongoDB\BSON\UTCDateTime;

if (!isset($_GET['ref'])) {
    die("Invalid reference.");
}

$ref = $_GET['ref'];

/* Determine collection based on prefix */
if (str_starts_with($ref, 'p')) {
    $collection = $db->assessment_tax;
} elseif (str_starts_with($ref, 'c')) {
    $collection = $db->roadTax;
} elseif (str_starts_with($ref, 'ef')) {
    $collection = $db->efilings;
} else {
    die("Unknown reference type.");
}

/* Fetch record */
$data = $collection->findOne([
    '$or' => [
        ['propertyId' => $ref],
        ['carId' => $ref],
        ['efilingId' => $ref],
        ['refundReferenceId' => $ref],
    ]
]);

if (!$data) {
    die("No record found for reference: $ref");
}

/* Helper to format dates */
function fmt($value)
{
    if ($value instanceof UTCDateTime) {
        $dt = $value->toDateTime();
        $dt->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
        return $dt->format("Y-m-d H:i:s");
    }
    return $value;
}

$excludeFields = ['_id', 'audit', 'assignee'];
$hideRefund = empty($data['refundAmount']);

$rejectionReason = null;

if (!empty($data['status']) && strtolower($data['status']) === "rejected") {

    if (!empty($data['rejectionReason'])) {
        $rejectionReason = $data['rejectionReason'];
    }

    if (!$rejectionReason && !empty($data['audit'])) {
        foreach (array_reverse($data['audit']) as $entry) {
            if (isset($entry['event']) && strtoupper($entry['event']) === "REJECT") {
                $rejectionReason = $entry['note'] ?? $entry['remarks'] ?? null;
                break;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Reference Details - <?= htmlspecialchars($ref) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f4f6f9;
            color: #1a1f36;
            display: flex;
        }

        .layout {
            display: flex;
            width: 100%;
        }

        .content {
            padding: 2rem;
            flex: 1;
        }

        .card {
            background: #ffffff;
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 3px 8px rgba(0, 0, 0, 0.08);
            margin-bottom: 2rem;
        }

        h1 {
            margin: 0;
            font-size: 1.8rem;
            font-weight: 700;
        }

        .section-title {
            margin-top: 1rem;
            font-size: 1.2rem;
            font-weight: 600;
            color: #3b82f6;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1.2rem;
            font-size: 0.95rem;
        }

        th {
            background: #e9eef7;
            padding: 12px;
            text-align: left;
            border-bottom: 2px solid #d0d7e1;
        }

        td {
            padding: 10px;
            border-bottom: 1px solid #e5e7eb;
        }

        .btn {
            display: inline-block;
            padding: 10px 16px;
            background: #3b82f6;
            color: #fff;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            margin-top: 16px;
        }

        .rejection-box {
            background: #fee2e2;
            border-left: 6px solid #dc2626;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
        }

        .rejection-box h3 {
            margin: 0;
            color: #b91c1c;
            font-size: 1.2rem;
            font-weight: 700;
        }

        .rejection-box p {
            margin: 0.5rem 0 0;
            font-size: 1rem;
        }
    </style>
</head>

<body>
    <div class="layout">

        <?php include 'sidebar.php'; ?>
        <main class="content">

            <section class="card">
                <h1>Reference Details</h1>

                <div class="section-title">Reference: <?= htmlspecialchars($ref) ?></div>

                <?php if ($rejectionReason): ?>
                    <div class="rejection-box">
                        <h3>Status: Rejected</h3>
                        <p><strong>Reason:</strong> <?= htmlspecialchars($rejectionReason) ?></p>
                    </div>
                <?php endif; ?>

                <table>
                    <thead>
                        <tr>
                            <th>Field</th>
                            <th>Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data as $key => $value): ?>
                            <?php if (in_array($key, $excludeFields))
                                continue; ?>
                            <?php if ($hideRefund && str_starts_with($key, "refund"))
                                continue; ?>

                            <tr>
                                <td><?= htmlspecialchars($key) ?></td>
                                <td>
                                    <?php
                                    if ($value instanceof UTCDateTime) {
                                        echo fmt($value);
                                    } elseif ($value instanceof \MongoDB\Model\BSONDocument || is_array($value)) {
                                        echo "<pre style='margin:0; white-space:pre-wrap; background:#f8fafc; padding:10px; border-radius:6px;'>";
                                        echo htmlspecialchars(json_encode($value, JSON_PRETTY_PRINT));
                                        echo "</pre>";
                                    } else {
                                        echo htmlspecialchars((string) $value);
                                    }
                                    ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>
                    </tbody>
                </table>

                <a class="btn" href="home.php">Back</a>
            </section>

            <?php if (!empty($data['audit'])): ?>
                <section class="card">
                    <div class="section-title">Audit Trail</div>
                    <table>
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Amount</th>
                                <th>By</th>
                                <th>Remarks</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['audit'] as $entry): ?>
                                <tr>
                                    <td><?= htmlspecialchars($entry['event'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($entry['amount'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars(($entry['byName'] ?? '') . " (" . ($entry['by'] ?? '') . ")") ?>
                                    </td>
                                    <td><?= htmlspecialchars($entry['note'] ?? $entry['remarks'] ?? '-') ?></td>
                                    <td><?= isset($entry['at']) ? fmt($entry['at']) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endif; ?>
        </main>
    </div>
</body>

</html>