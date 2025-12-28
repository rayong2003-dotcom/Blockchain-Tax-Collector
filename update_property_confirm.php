<?php
session_start();
require 'config/database.php';

if (!isset($_SESSION['propertyOwner'])) {
    header("Location: update_property.php");
    exit;
}

$user_email = $_SESSION['user_email'];
$owner = $_SESSION["propertyOwner"];
$address = $_SESSION["address"];
$postcode = $_SESSION["postcode"];
$city = $_SESSION["city"];
$state = $_SESSION["state"];
$council = $_SESSION["council"];
$type = $_SESSION["type"];
$rental = floatval($_SESSION["rental"]);

$annual_value = $rental * 12;
$rate = 0;

$residentialTypes = [
    'Landed',
    'Semi-Detached',
    'Terrace',
    'Condominium',
    'Apartment',
    'Service Apartments',
    'SOHO'
];

$commercialTypes = [
    'Commercial',
    'Hotel',
    'Industrial',
    'Factory',
    'Warehouse',
    'Golf'
];

switch ($council) {
    case 'DBKL':
        if (in_array($type, $commercialTypes)) {
            $rate = 10.0;
        } else {
            $rate = 4.0;
        }
        break;

    case 'MBPJ':
    case 'MBSA':
        if (in_array($type, $commercialTypes)) {
            $rate = 5.5;
        } elseif (in_array($type, $residentialTypes)) {
            $rate = 3.5;
        } else {
            $rate = 4.0;
        }
        break;

    case 'MBPP':
        if (in_array($type, ['Commercial', 'Hotel', 'Factory', 'Industrial'])) {
            $rate = 10.0;
        } elseif (in_array($type, $residentialTypes)) {
            $rate = 6.0;
        } else {
            $rate = 8.0;
        }
        break;

    case 'MPK':
        if (in_array($type, ['Commercial', 'Hotel', 'Factory', 'Industrial'])) {
            $rate = 10.0;
        } else {
            $rate = 5.0;
        }
        break;

    default:
        $rate = 4.0;
}

$annual_tax = $annual_value * ($rate / 100);

$_SESSION['calculated_tax'] = $annual_tax;
$_SESSION['calculated_rate'] = $rate;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Confirm Property Details</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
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
            box-shadow:
                0 20px 40px rgba(15, 23, 42, 0.12),
                0 0 0 1px rgba(148, 163, 184, 0.16);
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
            transition: transform 0.08s ease, box-shadow 0.12s ease, background-color 0.12s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, #16a34a, #15803d);
            color: #ffffff;
            box-shadow: 0 12px 24px rgba(22, 163, 74, 0.35);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(22, 163, 74, 0.45);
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
                    <h1>Review &amp; Confirm</h1>
                    <p>Please verify the details below before submitting.</p>
                </div>

                <table class="summary-table">
                    <tr>
                        <th>Property Owner</th>
                        <td><?= htmlspecialchars($owner); ?></td>
                    </tr>
                    <tr>
                        <th>Local Council</th>
                        <td><?= htmlspecialchars($council); ?></td>
                    </tr>
                    <tr>
                        <th>Property Address</th>
                        <td>
                            <?= nl2br(htmlspecialchars($address . ", " . $postcode . " " . $city . ", " . $state)); ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Property Type</th>
                        <td><?= htmlspecialchars($type); ?></td>
                    </tr>
                    <tr>
                        <th>Monthly Rental Value</th>
                        <td>RM <?= number_format($rental, 2); ?></td>
                    </tr>
                    <tr>
                        <th>Annual Value (Nilai Tahunan)</th>
                        <td>RM <?= number_format($annual_value, 2); ?></td>
                    </tr>
                    <tr>
                        <th>Tax Rate Applied</th>
                        <td><?= $rate; ?>%</td>
                    </tr>
                    <tr>
                        <th>Est. Annual Assessment Tax</th>
                        <td class="highlight">RM <?= number_format($annual_tax, 2); ?></td>
                    </tr>
                </table>

                <form action="update_property_success.php" method="POST">
                    <div class="btn-group">
                        <a href="update_property.php" class="btn btn-secondary">Back</a>
                        <button type="submit" name="confirm_property" class="btn btn-primary">
                            Confirm &amp; Register
                        </button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>

</html>