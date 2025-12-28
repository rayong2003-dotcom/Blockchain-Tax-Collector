<?php
if (!isset($_SESSION['user_id'])) {
    session_start();
}

$efiling_id = $_SESSION['final_efiling_id'] ?? 'N/A';
$tax_charged = $_SESSION['final_tax_charged'] ?? '0.00';
$user_id = $_SESSION['user_id'] ?? 'Unknown User';

unset($_SESSION['efiling_id']);
unset($_SESSION['name']);
unset($_SESSION['tin']);
unset($_SESSION['ic']);
unset($_SESSION['birthDate']);
unset($_SESSION['gender']);
unset($_SESSION['maritalStatus']);
unset($_SESSION['marriedDate']);
unset($_SESSION['address']);
unset($_SESSION['postcode']);
unset($_SESSION['city']);
unset($_SESSION['state']);
unset($_SESSION['incomeEmployment']);
unset($_SESSION['incomeRents']);
unset($_SESSION['incomeOther']);
unset($_SESSION['reliefMedical']);
unset($_SESSION['reliefBasic']);
unset($_SESSION['reliefDisabled']);
unset($_SESSION['reliefEducation']);
unset($_SESSION['reliefInsurance']);
unset($_SESSION['reliefEpf']);
unset($_SESSION['totalIncome']);
unset($_SESSION['totalRelief']);
unset($_SESSION['chargeableIncome']);
unset($_SESSION['totalIncomeTax']);
unset($_SESSION['totalRebate']);
unset($_SESSION['totalTaxCharged']);
unset($_SESSION['status']);
unset($_SESSION['createdAt']);
unset($_SESSION['final_tax_charged']);
unset($_SESSION['final_efiling_id']);
unset($_SESSION['error_ic']);
unset($_SESSION['error_password']);

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Submission Successful</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="E-Filing submission successful confirmation.">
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
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 2rem 2.5rem;
            max-width: 500px;
            text-align: center;
        }

        .success-icon {
            font-size: 4rem;
            color: #047857;
            margin-bottom: 1rem;
        }

        .app-title {
            font-size: 28px;
            font-weight: 700;
            color: #111827;
            margin-bottom: 0.5rem;
        }

        .message {
            font-size: 16px;
            color: #6b7280;
            margin-bottom: 2rem;
        }

        .detail-box {
            background-color: #f9fafb;
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
        }

        .detail-label {
            font-size: 14px;
            color: #6b7280;
            font-weight: 500;
            display: block;
        }

        .detail-value {
            font-size: 20px;
            font-weight: 700;
            color: #111827;
        }

        .tax-amount {
            font-size: 32px;
            font-weight: 800;
            color: #b91c1c;
            margin-top: 0.5rem;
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
            text-decoration: none;
            display: inline-block;
        }

        .btn.primary:hover {
            background-color: #2563eb;
            transform: translateY(-1px);
        }

        @media (max-width: 768px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                text-align: center;
            }
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <div class="success-icon">🎉</div>
                <h1 class="app-title">E-Filing Updated!</h1>
                <p class="message">Your tax submission (ID: <?php echo htmlspecialchars($efiling_id); ?>) has been
                    successfully updated in the system.</p>

                <div class="detail-box">
                    <span class="detail-label">Your Total Tax Charged (LHDN/IRB) is:</span>
                    <div class="tax-amount">RM <?php echo htmlspecialchars($tax_charged); ?></div>
                </div>

                <a href="home.php" class="btn primary">Back to home page</a>
            </section>
        </main>
    </div>
</body>

</html>