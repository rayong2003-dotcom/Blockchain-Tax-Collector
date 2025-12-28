<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require 'config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['confirm_land'])) {
    header('Location: home.php');
    exit;
}

$user_email = $_SESSION['user_email'] ?? null;
$user_collection = $db->users;
$user = $user_email ? $user_collection->findOne(['userEmail' => $user_email]) : null;

if ($user) {
    $user_id = $user['userId'];
} else {
    die("User not found.");
}

$titleNumber     = $_SESSION['titleNumber'] ?? '';
$lotNumber       = $_SESSION['lotNumber'] ?? '';
$mukim           = 'Mukim ' . $_SESSION['district'];
$district        = $_SESSION['district'] ?? '';
$state           = $_SESSION['state'] ?? '';
$land_category   = $_SESSION['landCategory'] ?? '';
$land_use        = $_SESSION['landUse'] ?? '';
$tenure          = $_SESSION['tenure'] ?? '';
$lease_expiry    = $_SESSION['leaseExpiryDate'] ?? '';
$land_size        = $_SESSION['landSize'] ?? '';
$building_area    = $_SESSION['buildingArea'] ?? '';
$annual_value     = isset($_SESSION['annualValue']) ? (float) $_SESSION['annualValue'] : 0.0;
$assessment_rate = 0.06;
$tax_year        = date('Y');
$council         = $_SESSION['council'] ?? '';
$amount_due      = $annual_value * $assessment_rate;
$status          = 'Pending';
$landArea        = $_SESSION['landArea'] ?? '';

$collection = $db->landTax;

$landId = '';
do {
    $landId = 'l' . rand(10000000000, 99999999999);
    $existing = $collection->findOne(['landId' => $landId]);
} while ($existing);

$newLand = [
    'userId' => $user_id,
    'landId' => $landId,
    'titleNumber' => $titleNumber,
    'lotNumber' => $lotNumber,
    'mukim' => $mukim,
    'district' => $district,
    'state' => $state,
    'landCategory' => $land_category,
    'landUse' => $land_use,
    'tenure' => $tenure,
    'leaseExpiry' => $lease_expiry,
    'landSize' => $land_size,
    'buildingArea' => $building_area,
    'annualValue' => $annual_value,
    'assessmentRate' => $assessment_rate,
    'taxYear' => $tax_year,
    'council' => $council,
    'amountDue' => $amount_due,
    'status' => $status,
    'landArea' => $landArea,
    'createdAt' => new MongoDB\BSON\UTCDateTime((new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))),
];

try {
    $collection->insertOne($newLand);
} catch (Exception $e) {
    die("Error inserting land: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Land Registration Successful</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet" />
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #f4f6f9;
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
            align-items: center;
        }

        .card {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border-radius: 16px;
            padding: 32px 32px 28px;
            text-align: center;
            box-shadow: 0 20px 40px rgba(15, 23, 42, 0.12), 0 0 0 1px rgba(148, 163, 184, 0.16);
        }

        .icon {
            font-size: 46px;
            color: #10b981;
            margin-bottom: 16px;
        }

        h1 {
            margin: 0 0 8px;
            font-size: 22px;
            font-weight: 700;
            color: #111827;
        }

        p {
            margin: 0 0 10px;
            font-size: 14px;
            color: #4b5563;
        }

        .amount-text {
            margin-top: 6px;
            margin-bottom: 22px;
            font-size: 14px;
        }

        .amount-text strong {
            font-size: 15px;
            color: #111827;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 999px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            text-decoration: none;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            box-shadow: 0 12px 24px rgba(37, 99, 235, 0.35);
            transition: transform .08s ease, box-shadow .12s ease, background-color .12s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(37, 99, 235, 0.45);
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
        }

        .btn:active {
            transform: translateY(0);
            box-shadow: 0 8px 18px rgba(37, 99, 235, 0.32);
        }

        @media (max-width: 768px) {
            .main {
                padding: 24px 16px;
            }

            .card {
                padding: 24px 18px 22px;
            }
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="main">
            <section class="card">
                <div class="icon">✓</div>
                <h1>Land Registered!</h1>
                <?php if (!empty($council)): ?>
                    <p>Your land has been registered with <strong><?= htmlspecialchars($council); ?></strong>.</p>
                <?php endif; ?>
                <p class="amount-text">
                    Annual Value: <strong>RM <?= number_format($annualValue, 2); ?></strong>
                </p>
                <a href="home.php" class="btn">Back to home page</a>
            </section>
        </main>
    </div>
</body>

</html>