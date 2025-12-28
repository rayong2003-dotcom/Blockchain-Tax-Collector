<?php
if (!isset($_SESSION['user_id'])) {
    session_start();
}

require 'config/database.php';

use MongoDB\BSON\UTCDateTime;

$user_id = $_SESSION['user_id'] ?? null;
$user_email = $_SESSION['user_email'] ?? null;

if (!$user_id || !$user_email) {
    header('Location: login.php');
    exit;
}

$userCollection = $db->users;
$billCollection = $db->bill;
$paymentCollection = $db->payment;

$user = $userCollection->findOne(['userId' => $user_id]);
if (!$user) {
    header('Location: login.php');
    exit;
}

$errors = [];
$success = false;
$stage = 'select_method';
$bills = [];
$total = 0.00;
$method = $_POST['method'] ?? null;

$billIds = isset($_POST['bill_ids']) ? (array) $_POST['bill_ids'] : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($billIds)) {
        $errors[] = 'No bills were selected. Please go back and select at least one bill.';
    } else {
        $billsCursor = $billCollection->find([
            'bill_id' => ['$in' => $billIds],
            'userId' => $user_id,
            'bill_status' => 'Pending'
        ]);

        $bills = iterator_to_array($billsCursor);

        if (empty($bills)) {
            $errors[] = 'The selected bills could not be found or are no longer pending.';
        } else {
            $total = 0.00;
            foreach ($bills as $bill) {
                $total += (float) ($bill['bill_amount'] ?? 0);
            }

            if (isset($_POST['stage']) && $_POST['stage'] === 'pay') {
                if (!$method) {
                    $errors[] = 'Please choose a payment method.';
                }

                $cardNumber = $cardName = $cardExpiry = $cardCvv = '';
                $bankName = $walletProvider = '';

                if ($method === 'card') {
                    $cardNumber = trim($_POST['cardNumber'] ?? '');
                    $cardName = trim($_POST['cardName'] ?? '');
                    $cardExpiry = trim($_POST['cardExpiry'] ?? '');
                    $cardCvv = trim($_POST['cardCvv'] ?? '');

                    if ($cardNumber === '' || $cardName === '' || $cardExpiry === '' || $cardCvv === '') {
                        $errors[] = 'Please fill in all card details.';
                    }
                } elseif ($method === 'bank') {
                    $bankName = trim($_POST['bankName'] ?? '');
                    if ($bankName === '') {
                        $errors[] = 'Please select a bank for FPX.';
                    }
                } elseif ($method === 'ewallet') {
                    $walletProvider = trim($_POST['walletProvider'] ?? '');
                    if ($walletProvider === '') {
                        $errors[] = 'Please select an E-Wallet provider.';
                    }
                } else {
                    $errors[] = 'Invalid payment method.';
                }

                if (empty($errors)) {
                    $billCollection->updateMany(
                        [
                            'bill_id' => ['$in' => $billIds],
                            'userId' => $user_id,
                            'bill_status' => 'Pending'
                        ],
                        [
                            '$set' => [
                                'bill_status' => 'Paid'
                            ]
                        ]
                    );

                    $paymentDoc = [
                        'userId' => $user_id,
                        'bill_ids' => $billIds,
                        'total_amount' => (float) $total,
                        'payment_method' => $method,
                        'payment_status' => 'Success',
                        'bank_card_number' => '',
                        'bank_card_name' => '',
                        'bank_card_expiry' => '',
                        'bank_card_cvv' => '',
                        'bank_name' => '',
                        'ewallet_provider' => '',
                        'created_at' => new MongoDB\BSON\UTCDateTime((new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur'))))
                    ];

                    if ($method === 'card') {
                        $paymentDoc['bank_card_number'] = $cardNumber;
                        $paymentDoc['bank_card_name'] = $cardName;
                        $paymentDoc['bank_card_expiry'] = $cardExpiry;
                        $paymentDoc['bank_card_cvv'] = $cardCvv;
                    } elseif ($method === 'bank') {
                        $paymentDoc['bank_name'] = $bankName;
                    } elseif ($method === 'ewallet') {
                        $paymentDoc['ewallet_provider'] = $walletProvider;
                    }

                    $paymentCollection->insertOne($paymentDoc);

                    $success = true;
                    $stage = 'success';
                }
            }
        }
    }
} else {
    header('Location: bill.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Payment</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Simulated payment page for Malaysia tax bills.">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f3f4f6;
            color: #111827;
        }

        .layout {
            display: flex;
            min-height: 100vh;
            background:
                radial-gradient(circle at top left, #e5f0ff 0, transparent 45%),
                radial-gradient(circle at bottom right, #fee2e2 0, transparent 50%),
                #f3f4f6;
        }

        .container {
            flex: 1;
            padding: 24px;
        }

        .card {
            max-width: 960px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 16px;
            padding: 24px 24px 28px;
            box-shadow:
                0 20px 45px rgba(15, 23, 42, 0.12),
                0 0 0 1px rgba(148, 163, 184, 0.16);
        }

        .app-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            margin: 0 0 4px;
        }

        .card-subtitle {
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 8px;
        }

        /* NEW: Top connect button */
        .top-actions {
            display: flex;
            justify-content: flex-end;
            margin: 10px 0 18px;
        }

        .btn {
            border-radius: 999px;
            border: none;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            padding: 10px 20px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.08s ease, box-shadow 0.12s ease, background-color 0.12s ease;
        }

        .btn.primary {
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            box-shadow: 0 12px 24px rgba(37, 99, 235, 0.35);
            text-decoration: none;
        }

        .btn.primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(37, 99, 235, 0.45);
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
        }

        .btn.secondary {
            background: transparent;
            color: #6b7280;
            box-shadow: none;
            text-decoration: none;
        }

        .btn.secondary:hover {
            color: #111827;
        }

        /* NEW: Connect style */
        .btn.connect {
            background: linear-gradient(135deg, #10b981, #059669);
            color: #fff;
            box-shadow: 0 12px 24px rgba(16, 185, 129, 0.28);
            text-decoration: none;
        }

        .btn.connect:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(16, 185, 129, 0.38);
            background: linear-gradient(135deg, #059669, #047857);
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .summary-table th,
        .summary-table td {
            padding: 8px 10px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 13px;
            text-align: left;
        }

        .summary-table th {
            background: #f9fafb;
            font-weight: 600;
        }

        .summary-footer {
            display: flex;
            justify-content: flex-end;
            margin-top: 4px;
            font-size: 14px;
        }

        .summary-footer span {
            font-weight: 600;
        }

        .two-column {
            margin-top: 16px;
        }

        .panel {
            border-radius: 12px;
            border: 1px solid #e5e7eb;
            padding: 16px 16px 18px;
            background: #f9fafb;
        }

        .panel-title {
            font-size: 14px;
            font-weight: 600;
            margin: 0 0 8px;
        }

        .form-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
            margin-bottom: 10px;
        }

        .form-field label {
            font-size: 13px;
            font-weight: 600;
            color: #374151;
        }

        .form-field span.hint {
            font-size: 11px;
            color: #9ca3af;
        }

        .form-field input[type="text"],
        .form-field select {
            border-radius: 10px;
            border: 1px solid #d1d5db;
            padding: 9px 11px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
            background: #ffffff;
        }

        .form-field input[type="text"]:focus,
        .form-field select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.3), 0 0 0 4px rgba(191, 219, 254, 0.7);
            background: #ffffff;
        }

        .total-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-radius: 12px;
            padding: 12px 14px;
            background: linear-gradient(135deg, #eff6ff, #e0f2fe);
            margin-top: 8px;
        }

        .total-box-label {
            font-size: 13px;
            color: #1e3a8a;
        }

        .total-box-amount {
            font-size: 18px;
            font-weight: 700;
            color: #1d4ed8;
        }

        .btn-row {
            margin-top: 18px;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .error-message {
            margin-bottom: 10px;
            font-size: 13px;
            color: #b91c1c;
            background: #fef2f2;
            border-radius: 8px;
            padding: 8px 10px;
            border: 1px solid #fecaca;
        }

        .success-box {
            padding: 14px 14px;
            border-radius: 12px;
            background: #ecfdf3;
            border: 1px solid #bbf7d0;
            color: #166534;
            font-size: 14px;
            margin-top: 12px;
        }

        .success-box strong {
            display: block;
            margin-bottom: 4px;
        }

        .method-fields {
            margin-top: 8px;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="app-title">Payment</h1>
                <h2 class="card-title">Settle Your Tax Bills</h2>
                <p class="card-subtitle">
                    This is a <strong>simulated</strong> payment page. No real money will be charged.
                    We only save basic payment details into the <code>payment</code> table for record.
                </p>

                <div class="top-actions">
                    <form method="post" action="blockchain.php">
                        <?php foreach ($billIds as $id): ?>
                            <input type="hidden" name="bill_ids[]" value="<?= htmlspecialchars($id) ?>">
                        <?php endforeach; ?>
                        <button type="submit" class="btn connect">Pay with Blockchain</button>
                    </form>
                </div>

                <?php if (!empty($errors)): ?>
                    <?php foreach ($errors as $err): ?>
                        <div class="error-message"><?= htmlspecialchars($err) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if ($stage === 'success' && $success): ?>
                    <div class="success-box">
                        <strong>Payment Successful (Simulated)</strong>
                        Your selected bills have been marked as <b>Paid</b> in the system, and a record was saved in
                        the <code>payment</code> collection.
                        <br>
                        Total amount: <b>RM <?= number_format($total, 2) ?></b>
                        <br>
                        Payment method:
                        <?php
                        if ($method === 'card')
                            echo 'Credit/Debit Card';
                        elseif ($method === 'bank')
                            echo 'FPX Bank Transfer';
                        elseif ($method === 'ewallet')
                            echo 'E-Wallet';
                        else
                            echo 'N/A';
                        ?>
                    </div>

                    <div class="btn-row">
                        <a href="bill.php" class="btn secondary">Back to Bills</a>
                        <a href="home.php" class="btn primary">Go to Dashboard</a>
                    </div>

                <?php else: ?>

                    <?php if (!empty($bills)): ?>
                        <table class="summary-table">
                            <thead>
                                <tr>
                                    <th>Bill ID</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th>Amount (RM)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bills as $bill): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($bill['bill_id']) ?></td>
                                        <td><?= htmlspecialchars(ucfirst($bill['bill_type'])) ?></td>
                                        <td><?= htmlspecialchars($bill['bill_status']) ?></td>
                                        <td><?= number_format((float) $bill['bill_amount'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="summary-footer">
                            <span>Total: RM <?= number_format($total, 2) ?></span>
                        </div>

                        <div class="two-column">
                            <form method="post" id="payment-form">
                                <div class="panel">
                                    <h3 class="panel-title">Payment Method</h3>

                                    <?php foreach ($billIds as $id): ?>
                                        <input type="hidden" name="bill_ids[]" value="<?= htmlspecialchars($id) ?>">
                                    <?php endforeach; ?>
                                    <input type="hidden" name="stage" value="pay">

                                    <div class="form-field">
                                        <label for="payMethod">Payment method</label>
                                        <select id="payMethod" name="method" required>
                                            <option value="card" <?= ($method === 'card') ? 'selected' : '' ?>>Credit/Debit Card
                                            </option>
                                            <option value="bank" <?= ($method === 'bank') ? 'selected' : '' ?>>FPX Bank Transfer
                                            </option>
                                            <option value="ewallet" <?= ($method === 'ewallet') ? 'selected' : '' ?>>E-Wallet
                                            </option>
                                        </select>
                                        <span class="hint">Simulator only – choose any option, no real charge.</span>
                                    </div>

                                    <div id="cardFields" class="method-fields">
                                        <div class="form-field">
                                            <label for="cardNumber">Card Number</label>
                                            <input type="text" id="cardNumber" name="cardNumber"
                                                placeholder="4242 4242 4242 4242">
                                        </div>
                                        <div class="form-field">
                                            <label for="cardName">Name on Card</label>
                                            <input type="text" id="cardName" name="cardName" placeholder="e.g. JOHN TAN">
                                        </div>
                                        <div class="form-field" style="display:flex; gap:8px;">
                                            <div style="flex:1;">
                                                <label for="cardExpiry">Expiry (MM/YY)</label>
                                                <input type="text" id="cardExpiry" name="cardExpiry" placeholder="12/29">
                                            </div>
                                            <div style="flex:1;">
                                                <label for="cardCvv">CVV</label>
                                                <input type="text" id="cardCvv" name="cardCvv" placeholder="123">
                                            </div>
                                        </div>
                                    </div>

                                    <div id="bankFields" class="method-fields" style="display:none;">
                                        <div class="form-field">
                                            <label for="bankName">Select Bank</label>
                                            <select id="bankName" name="bankName">
                                                <option value="">-- Choose Bank --</option>
                                                <option value="Maybank">Maybank</option>
                                                <option value="CIMB">CIMB</option>
                                                <option value="Public Bank">Public Bank</option>
                                                <option value="RHB">RHB</option>
                                                <option value="Hong Leong">Hong Leong</option>
                                            </select>
                                            <span class="hint">Simulator only – no actual bank login.</span>
                                        </div>
                                    </div>

                                    <div id="ewalletFields" class="method-fields" style="display:none;">
                                        <div class="form-field">
                                            <label for="walletProvider">E-Wallet Provider</label>
                                            <select id="walletProvider" name="walletProvider">
                                                <option value="">-- Choose E-Wallet --</option>
                                                <option value="Touch n Go">Touch 'n Go eWallet</option>
                                                <option value="GrabPay">GrabPay</option>
                                                <option value="Boost">Boost</option>
                                                <option value="ShopeePay">ShopeePay</option>
                                            </select>
                                            <span class="hint">In real system this might show a QR code.</span>
                                        </div>
                                    </div>

                                    <div class="total-box">
                                        <div class="total-box-label">Total payable</div>
                                        <div class="total-box-amount">RM <?= number_format($total, 2) ?></div>
                                    </div>

                                    <div class="btn-row">
                                        <a href="bill.php" class="btn secondary">Cancel</a>
                                        <button type="submit" class="btn primary">Pay Now (Simulated)</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </section>
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const methodSelect = document.getElementById('payMethod');
            const cardFields = document.getElementById('cardFields');
            const bankFields = document.getElementById('bankFields');
            const ewalletFields = document.getElementById('ewalletFields');

            function updateMethodFields() {
                const value = methodSelect.value;
                cardFields.style.display = (value === 'card') ? 'block' : 'none';
                bankFields.style.display = (value === 'bank') ? 'block' : 'none';
                ewalletFields.style.display = (value === 'ewallet') ? 'block' : 'none';
            }

            methodSelect.addEventListener('change', updateMethodFields);
            updateMethodFields();
        });
    </script>
</body>

</html>