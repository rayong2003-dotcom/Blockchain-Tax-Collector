<?php
if (!isset($_SESSION['user_id'])) {
    session_start();
}

if (!isset($_SESSION['user_id']) || !isset($_SESSION['efiling_id'])) {
    header("Location: update_efiling.php");
    exit;
}

require 'config/database.php';

function calculateIncomeTax(float $chargeableIncome): float
{
    $ci = floor($chargeableIncome);

    if ($ci <= 0)
        return 0.00;

    $brackets = [
        [5000, 0, 0],
        [20000, 1, 0],
        [35000, 3, 150],
        [50000, 6, 600],
        [70000, 11, 1500],
        [100000, 19, 3700],
        [250000, 24, 9400],
        [400000, 25, 45400],
        [600000, 26, 82900],
        [1000000, 28, 134900],
        [2000000, 30, 246900],
    ];

    $totalTax = 0.00;
    $previousMaxCI = 0;
    $taxOnPreviousMax = 0;

    foreach ($brackets as $bracket) {
        list($maxCI, $rate, $taxUpToPreviousMax) = $bracket;
        $rate /= 100;

        if ($ci > $maxCI) {
            $previousMaxCI = $maxCI;
            $taxOnPreviousMax = $taxUpToPreviousMax;
            continue;
        } else {
            $taxableInBand = $ci - $previousMaxCI;
            $taxInBand = $taxableInBand * $rate;
            $totalTax = $taxOnPreviousMax + $taxInBand;
            break;
        }
    }

    if ($ci > 2000000) {
        $taxOnFirst2Mil = 546900;
        $excessIncome = $ci - 2000000;
        $taxOnExcess = $excessIncome * 0.30;
        $totalTax = $taxOnFirst2Mil + $taxOnExcess;
    }

    return round($totalTax, 2);
}

$efilingData = $_SESSION;

$totalIncome = floatval($efilingData['totalIncome'] ?? 0);
$specificReliefs = floatval(($efilingData['reliefMedical'] + $efilingData['reliefBasic'] + $efilingData['reliefDisabled'] + $efilingData['reliefEducation']) ?? 0);
$individualRelief = floatval(($efilingData['reliefInsurance'] + $efilingData['reliefEpf']) ?? 0);

$totalTaxRelief = $individualRelief + $specificReliefs;
$chargeableIncome = max(0, $totalIncome - $totalTaxRelief);

$totalIncomeTax = calculateIncomeTax($chargeableIncome);

$totalRebate = 0.00;
if ($chargeableIncome <= 5000) {
    $totalRebate = 300.00;
}

$totalTaxCharged = max(0, $totalIncomeTax - $totalRebate);

$error_ic = $_SESSION['error_ic'] ?? "";
$error_password = $_SESSION['error_password'] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'confirm') {
    $efiling_collection = $db->efilings;
    $confirmIc = trim($_POST['confirmIc']);
    $confirmPassword = trim($_POST['confirmPassword']);

    $user_collection = $db->users;
    $user = $user_collection->findOne(['userId' => $efilingData['user_id']]);
    if ($user['userIC'] !== $confirmIc) {
        $error_ic = "❌ IC number does not match. Please try again.";
        $_SESSION['error_ic'] = $error_ic;
        header("Location: update_efiling_confirm.php");
        exit;
    }
    if (!(password_verify($confirmPassword, $user['userPassword']))) {
        $error_password = "❌ Password does not match. Please try again.";
        $_SESSION['error_password'] = $error_password;
        header("Location: update_efiling_confirm.php");
        exit;
    }

    $newEFiling = [
        'efilingId' => $efilingData['efiling_id'],
        'userId' => $efilingData['user_id'],
        'name' => $efilingData['name'],
        'tin' => $efilingData['tin'],
        'ic' => $efilingData['ic'],
        'birthDate' => $efilingData['birthDate'],
        'gender' => $efilingData['gender'],
        'maritalStatus' => $efilingData['maritalStatus'],
        'marriedDate' => $efilingData['marriedDate'],
        'address' => $efilingData['address'],
        'postcode' => $efilingData['postcode'],
        'city' => $efilingData['city'],
        'state' => $efilingData['state'],
        'incomeEmployment' => floatval($efilingData['incomeEmployment']),
        'incomeRents' => floatval($efilingData['incomeRents']),
        'incomeOther' => floatval($efilingData['incomeOther']),
        'reliefMedical' => floatval($efilingData['reliefMedical']),
        'reliefBasic' => floatval($efilingData['reliefBasic']),
        'reliefDisabled' => floatval($efilingData['reliefDisabled']),
        'reliefEducation' => floatval($efilingData['reliefEducation']),
        'reliefInsurance' => floatval($efilingData['reliefInsurance']),
        'reliefEpf' => floatval($efilingData['reliefEpf']),
        'totalIncome' => $totalIncome,
        'totalRelief' => $totalTaxRelief,
        'chargeableIncome' => round($chargeableIncome, 2),
        'totalIncomeTax' => $totalIncomeTax,
        'totalRebate' => $totalRebate,
        'totalTaxCharged' => $totalTaxCharged,
        'status' => "Pending",
        'createdAt' => new MongoDB\BSON\UTCDateTime((new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))),
    ];

    try {
        $result = $efiling_collection->updateOne(['efilingId' => $efilingData['efiling_id']], ['$set' => $newEFiling]);

        $_SESSION['final_tax_charged'] = number_format($totalTaxCharged, 2);
        $_SESSION['final_efiling_id'] = $efilingData['efiling_id'];

        header("Location: update_efiling_success.php");
        exit;
    } catch (Exception $e) {
        $error_message = "⚠️ Database error: " . $e->getMessage();
    }
}
unset($_SESSION['error_ic']);
unset($_SESSION['error_password']);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - E-Filing Confirmation</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Confirm your EPF and E-Filing calculation results.">
    <style>
        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f4f6f9;
            color: #1f2937;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            flex-shrink: 0;
            background-color: #1a1f36;
            width: 230px;
            padding: 1rem;
            color: #fff;
        }

        .container {
            flex: 1;
            padding: 2rem;
        }

        .card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 2rem 2.5rem;
            max-width: 900px;
            margin: 0 auto;
        }

        .app-title {
            font-size: 28px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 8px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 24px;
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 6px;
        }

        .confirmation-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem 2rem;
            margin-bottom: 2rem;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
            padding: 8px 0;
            border-bottom: 1px dashed #e5e7eb;
        }

        .detail-label {
            font-size: 14px;
            color: #6b7280;
            font-weight: 500;
        }

        .detail-value {
            font-size: 16px;
            font-weight: 600;
            color: #1f2937;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 2rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            overflow: hidden;
        }

        .summary-table th,
        .summary-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        .summary-table th {
            background-color: #f9fafb;
            font-weight: 600;
            color: #374151;
        }

        .summary-table tr:last-child td {
            border-bottom: none;
        }

        .summary-table tr.total-row td {
            background-color: #e0f2f1;
            font-weight: 700;
            color: #047857;
            font-size: 1.125rem;
            border-top: 2px solid #047857;
        }

        .summary-table .amount {
            text-align: right;
            font-family: monospace;
            font-size: 1rem;
        }

        .summary-table tr.tax-charged-row td {
            background-color: #fee2e2;
            font-weight: 700;
            color: #b91c1c;
            font-size: 1.25rem;
            border-top: 3px solid #b91c1c;
        }

        .btn-container {
            margin-top: 2rem;
            display: flex;
            justify-content: flex-end;
        }

        .btn.primary {
            background-color: #3b82f6;
            border: none;
            color: #fff;
            font-size: 16px;
            font-weight: 600;
            padding: 10px 18px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.25s ease;
        }

        .btn.primary:hover {
            background-color: #2563eb;
            transform: translateY(-1px);
        }

        .btn.primary:active {
            transform: translateY(0);
        }

        .error-message {
            background-color: #fee2e2;
            color: #991b1b;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            font-weight: 500;
        }

        .confirm-section {
            margin-top: 2.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e5e7eb;
        }

        .confirm-title {
            font-size: 16px;
            font-weight: 600;
            color: #374151;
            margin: 0 0 0.25rem;
        }

        .confirm-subtitle {
            font-size: 13px;
            color: #6b7280;
            margin: 0 0 1rem;
        }

        .confirm-form {
            margin-top: 0.5rem;
            max-width: 420px;
            margin-left: auto;
            /* align to the right side of the card */
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .confirm-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .confirm-field label {
            font-size: 14px;
            font-weight: 500;
            color: #4b5563;
        }

        .confirm-field input[type="text"],
        .confirm-field input[type="password"] {
            border-radius: 10px;
            border: 1px solid #d1d5db;
            padding: 9px 11px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
            background: #f9fafb;
        }

        .confirm-field input[type="text"]:focus,
        .confirm-field input[type="password"]:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.3), 0 0 0 4px rgba(191, 219, 254, 0.7);
            background: #ffffff;
        }

        .confirm-note {
            font-size: 12px;
            color: #9ca3af;
            text-align: right;
        }

        .confirm-btn-row {
            margin-top: 0.75rem;
            display: flex;
            justify-content: flex-end;
        }

        @media (max-width: 768px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                text-align: center;
            }

            .container {
                padding: 1.5rem;
            }

            .card {
                padding: 1.5rem;
            }

            .confirmation-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="app-title">E-Filing Confirmation</h1>
                <h2 class="card-title">Review and Submit</h2>

                <?php if (isset($error_message)): ?>
                    <div class="error-message"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <h3 class="card-title" style="margin-bottom: 0;">Personal Details</h3>
                <div class="confirmation-grid">
                    <div class="detail-item">
                        <span class="detail-label">E-Filing ID</span>
                        <span class="detail-value"><?php echo htmlspecialchars($efilingData['efiling_id']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Name</span>
                        <span class="detail-value"><?php echo htmlspecialchars($efilingData['name']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Tax Identification Number (TIN)</span>
                        <span class="detail-value"><?php echo htmlspecialchars($efilingData['tin']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Identity Card Number (IC)</span>
                        <span class="detail-value"><?php echo htmlspecialchars($efilingData['ic']); ?></span>
                    </div>
                    <div class="detail-item">
                        <span class="detail-label">Marital Status</span>
                        <span
                            class="detail-value"><?php echo htmlspecialchars(ucfirst($efilingData['maritalStatus'])); ?></span>
                    </div>
                    <?php if ($efilingData['marriedDate']): ?>
                        <div class="detail-item">
                            <span class="detail-label">Date of Marriage/Divorce/Widow</span>
                            <span class="detail-value"><?php echo htmlspecialchars($efilingData['marriedDate']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <h3 class="card-title">Income and Relief Summary (RM)</h3>

                <table class="summary-table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th class="amount">Amount (RM)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Total Statutory Income</td>
                            <td class="amount"><?php echo number_format($totalIncome, 2); ?></td>
                        </tr>
                        <tr>
                            <td>&nbsp;&nbsp;&nbsp; - Individual and Dependent Relief</td>
                            <td class="amount"><?php echo number_format($individualRelief, 2); ?></td>
                        </tr>
                        <tr>
                            <td>&nbsp;&nbsp;&nbsp; - Total Specific Claimable Reliefs (Medical, Education, EPF, etc.)
                            </td>
                            <td class="amount"><?php echo number_format($specificReliefs, 2); ?></td>
                        </tr>
                        <tr class="total-row">
                            <td>TOTAL TAX RELIEF</td>
                            <td class="amount"><?php echo number_format($totalTaxRelief, 2); ?></td>
                        </tr>

                        <tr>
                            <td>CHARGEABLE INCOME (Taxable Income)</td>
                            <td class="amount"><?php echo number_format(round($chargeableIncome, 2), 2); ?></td>
                        </tr>

                        <tr>
                            <td>Total Income Tax (Based on Tax Brackets)</td>
                            <td class="amount"><?php echo number_format($totalIncomeTax, 2); ?></td>
                        </tr>
                        <tr>
                            <td>&nbsp;&nbsp;&nbsp; - Total Rebate (RM 300 for CHARGEABLE INCOME &le; RM 5,000)</td>
                            <td class="amount">(<?php echo number_format($totalRebate, 2); ?>)</td>
                        </tr>

                        <tr class="tax-charged-row">
                            <td>TOTAL TAX CHARGED</td>
                            <td class="amount"><?php echo number_format($totalTaxCharged, 2); ?></td>
                        </tr>
                    </tbody>
                </table>
                <p style="margin-top: 1rem; font-size: 0.85rem; color: #6b7280;">*All figures are in Ringgit Malaysia
                    (RM). Tax rates are based on the simplified 2024 Assessment Year schedule.</p>


                <div class="confirm-section">
                    <p class="confirm-title">E-Filing Signature</p>
                    <p class="confirm-subtitle">
                        Please confirm your identity to sign and submit this e-filing.
                    </p>

                    <form action="update_efiling_confirm.php" method="post" class="confirm-form">
                        <div class="confirm-field">
                            <label for="confirmIc">IC Number</label>
                            <input type="text" id="confirmIc" name="confirmIc" placeholder="Enter your IC number"
                                required>
                            <?php if ($error_ic != ""): ?>
                                <p class="error-message"><?php echo $error_ic; ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="confirm-field">
                            <label for="confirmPassword">Password</label>
                            <input type="password" id="confirmPassword" name="confirmPassword"
                                placeholder="Enter your password" required>
                            <?php if ($error_password != ""): ?>
                                <p class="error-message"><?php echo $error_password; ?></p>
                            <?php endif; ?>
                        </div>

                        <p class="confirm-note">
                            Your IC and password will be used to verify that you are the person submitting this
                            e-filing.
                        </p>

                        <input type="hidden" name="action" value="confirm">

                        <div class="confirm-btn-row">
                            <button type="submit" class="btn primary">
                                Confirm and Update E-Filing
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </main>
    </div>
</body>

</html>