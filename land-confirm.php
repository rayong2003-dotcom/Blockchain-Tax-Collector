<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require 'config/database.php';

if (!isset($_SESSION['titleNumber'])) {
    header('Location: land-register.php');
    exit;
}

$titleNumber = $_SESSION['titleNumber'] ?? '';
$lotNumber = $_SESSION['lotNumber'] ?? '';
$district = $_SESSION['district'] ?? '';
$state = $_SESSION['state'] ?? '';
$landCategory = $_SESSION['landCategory'] ?? '';
$landArea = $_SESSION['landArea'] ?? '';
$landUse = $_SESSION['landUse'] ?? '';
$tenure = $_SESSION['tenure'] ?? '';
$leaseExpiryDate = $_SESSION['leaseExpiryDate'] ?? '';
$landSize = $_SESSION['landSize'] ?? '';
$buildingArea = $_SESSION['buildingArea'] ?? '';
$annualValue = $_SESSION['annualValue'] ?? '';
$council = $_SESSION['council'] ?? '';
$status = $_SESSION['status'] ?? 'Pending';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Confirm Land Details</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet" />
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background-color: #f4f6f9;
            color: #111827;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        .main {
            flex: 1;
            padding: 40px 32px;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }

        .card {
            width: 100%;
            max-width: 900px;
            background: #ffffff;
            border-radius: 16px;
            padding: 28px 32px 32px;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.12), 0 0 0 1px rgba(148, 163, 184, 0.16);
        }

        .header {
            border-bottom: 1px solid #e5e7eb;
            margin-bottom: 20px;
            padding-bottom: 10px;
        }

        .header h1 {
            margin: 0 0 4px;
            font-size: 22px;
            font-weight: 700;
        }

        .header p {
            margin: 0;
            font-size: 13px;
            color: #6b7280;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }

        .summary-table th,
        .summary-table td {
            padding: 10px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .summary-table th {
            width: 32%;
            font-size: 13px;
            font-weight: 600;
            color: #6b7280;
            text-align: left;
        }

        .summary-table td {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
        }

        .highlight {
            font-size: 1.1rem;
            color: #e67e22;
        }

        .btn-group {
            margin-top: 24px;
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }

        .btn {
            padding: 10px 20px;
            border-radius: 999px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            text-decoration: none;
            text-align: center;
            transition: transform .08s ease, box-shadow .12s ease, background-color .12s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, #16a34a, #15803d);
            color: #ffffff;
            box-shadow: 0 12px 24px rgba(22, 163, 74, .35);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(22, 163, 74, .45);
            background: linear-gradient(135deg, #15803d, #166534);
        }

        .btn-secondary {
            background: transparent;
            color: #6b7280;
            box-shadow: none;
            border: 1px solid #d1d5db;
        }

        .btn-secondary:hover {
            color: #111827;
            background-color: #f9fafb;
        }

        @media (max-width: 768px) {
            .main {
                padding: 24px 16px;
            }

            .card {
                padding: 20px 18px 24px;
            }
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="main">
            <section class="card">
                <div class="header">
                    <h1>Review &amp; Confirm Land</h1>
                    <p>Please verify the land details below before submitting.</p>
                </div>

                <table class="summary-table">
                    <tr>
                        <th>Title Number</th>
                        <td><?= htmlspecialchars($titleNumber); ?></td>
                    </tr>
                    <tr>
                        <th>Lot Number</th>
                        <td><?= htmlspecialchars($lotNumber); ?></td>
                    </tr>
                    <tr>
                        <th>District</th>
                        <td><?= htmlspecialchars($district); ?></td>
                    </tr>
                    <tr>
                        <th>State</th>
                        <td><?= htmlspecialchars($state); ?></td>
                    </tr>
                    <tr>
                        <th>Land Category</th>
                        <td><?= htmlspecialchars($landCategory); ?></td>
                    </tr>
                    <tr>
                        <th>Land Area (sqm)</th>
                        <td><?= htmlspecialchars($landArea); ?></td>
                    </tr>
                    <tr>
                        <th>Land Use</th>
                        <td><?= htmlspecialchars($landUse); ?></td>
                    </tr>
                    <tr>
                        <th>Tenure</th>
                        <td><?= htmlspecialchars($tenure); ?></td>
                    </tr>
                    <tr>
                        <th>Lease Expiry Date</th>
                        <td><?= htmlspecialchars($leaseExpiryDate); ?></td>
                    </tr>
                    <tr>
                        <th>Land Size (sqm)</th>
                        <td><?= htmlspecialchars($landSize); ?></td>
                    </tr>
                    <tr>
                        <th>Building Area (sqm)</th>
                        <td><?= htmlspecialchars($buildingArea); ?></td>
                    </tr>
                    <tr>
                        <th>Annual Value</th>
                        <td class="highlight">RM <?= number_format((float) $annualValue, 2); ?></td>
                    </tr>
                    <tr>
                        <th>Council</th>
                        <td><?= htmlspecialchars($council); ?></td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td><?= htmlspecialchars($status); ?></td>
                    </tr>
                </table>

                <form action="land-success.php" method="POST">
                    <div class="btn-group">
                        <a href="land-register.php" class="btn btn-secondary">Back</a>
                        <button type="submit" name="confirm_land" class="btn btn-primary">Confirm &amp;
                            Register</button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>

</html>