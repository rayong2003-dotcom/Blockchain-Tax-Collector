<?php
session_start();
require 'config/database.php';

if ($_SERVER["REQUEST_METHOD"] !== "POST" || !isset($_POST['confirm_property'])) {
    header("Location: update_property.php");
    exit;
}

$user_email = $_SESSION['user_email'];
$user_collection = $db->users;
$user = $user_collection->findOne(['userEmail' => $user_email]);

if ($user) {
    $user_id = $user['userId'];
} else {
    die("User not found.");
}

$propertyOwner = $_SESSION["propertyOwner"];
$address = $_SESSION["address"];
$postcode = $_SESSION["postcode"];
$city = $_SESSION["city"];
$state = $_SESSION["state"];
$council = $_SESSION["council"];
$type = $_SESSION["type"];
$rental = $_SESSION["rental"];
$annual_tax = $_SESSION['calculated_tax'];

$collection = $db->assessment_tax;

$propertyId = '';
do {
    $propertyId = 'p' . rand(10000000000, 99999999999);
    $property = $collection->findOne(['propertyId' => $propertyId]);
} while ($property);

$newProperty = [
    'userId' => $user_id,
    'propertyId' => $propertyId,
    'propertyOwner' => $propertyOwner,
    'address' => $address,
    'postcode' => $postcode,
    'city' => $city,
    'state' => $state,
    'council' => $council,
    'type' => $type,
    'rental' => $rental,
    'annual_tax' => $annual_tax,
    'status' => "Pending",
    'createdAt' => new MongoDB\BSON\UTCDateTime((new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))),
];

try {
    $result = $collection->updateOne(['propertyId' => $_SESSION['propertyId']], ['$set' => $newProperty]);
} catch (Exception $e) {
    die("Error updating property: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Update Successful</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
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
            box-shadow:
                0 20px 40px rgba(15, 23, 42, 0.12),
                0 0 0 1px rgba(148, 163, 184, 0.16);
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
            transition: transform 0.08s ease, box-shadow 0.12s ease, background-color 0.12s ease;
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
                <h1>Property Updated!</h1>
                <p>Your property has been successfully updated with
                    <strong><?= htmlspecialchars($council); ?></strong>.
                </p>
                <p class="amount-text">
                    Annual Tax Payable:
                    <strong>RM <?= number_format($annual_tax, 2); ?></strong>
                </p>

                <a href="home.php" class="btn">Back to home page</a>
            </section>
        </main>
    </div>
</body>

</html>