<?php
require 'config/database.php';
session_start();

if (!isset($_SESSION['make']) || !isset($_SESSION['user_id'])) {
    header("Location: update_car.php");
    exit;
}

try {
    $collection = $db->roadTax;
    $uniqueName = isset($_SESSION['geran']) ? $_SESSION['geran'] : '';
    $carId = '';
    do {
        $carId = 'c' . rand(10000000000, 99999999999);
        $exists = $collection->findOne(['carId' => $carId]);
    } while ($exists);

    $newCar = [
        'userId' => $_SESSION['user_id'],
        'carId' => $carId,
        'geran' => $uniqueName,
        'plateNumber' => $_SESSION['plateNumber'],
        'make' => $_SESSION['make'],
        'model' => $_SESSION['model'],
        'manufacture' => $_SESSION['manufacture'],
        'cc' => intval($_SESSION['cc']),
        'transmission' => $_SESSION['transmission'],
        'variant' => $_SESSION['variant'],
        'region' => $_SESSION['region'],
        'ownership' => $_SESSION['ownership'],
        'roadTax' => floatval($_SESSION['calculated_roadtax']),
        'status' => "Pending",
        'createdAt' => new MongoDB\BSON\UTCDateTime(
            (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))
        ),
    ];

    $result = $collection->updateOne(['carId' => $_SESSION['carId']], ['$set' => $newCar]);

    if ($result->getModifiedCount() > 0) {
        unset(
            $_SESSION['plateNumber'],
            $_SESSION['make'],
            $_SESSION['model'],
            $_SESSION['manufacture'],
            $_SESSION['cc'],
            $_SESSION['transmission'],
            $_SESSION['variant'],
            $_SESSION['region'],
            $_SESSION['ownership'],
            $_SESSION['geran'],
            $_SESSION['calculated_roadtax']
        );
    } else {
        throw new Exception("Failed to insert document.");
    }
} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Registration Successful</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 32px;
        }

        .success-card {
            width: 100%;
            max-width: 640px;
            background: #ffffff;
            border-radius: 16px;
            padding: 32px 40px;
            text-align: center;
            box-shadow:
                0 20px 40px rgba(15, 23, 42, 0.12),
                0 0 0 1px rgba(148, 163, 184, 0.18);
        }

        .success-icon {
            font-size: 3rem;
            color: #16a34a;
            margin-bottom: 12px;
        }

        .success-title {
            font-size: 24px;
            font-weight: 700;
            margin: 0 0 8px;
            color: #111827;
        }

        .success-text {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 24px;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 999px;
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            color: #ffffff;
            font-weight: 600;
            font-size: 14px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            box-shadow: 0 12px 24px rgba(37, 99, 235, 0.35);
            transition: transform 0.08s ease, box-shadow 0.12s ease, background-color 0.12s ease;
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(37, 99, 235, 0.45);
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
        }

        .btn-primary:active {
            transform: translateY(0);
            box-shadow: 0 8px 18px rgba(37, 99, 235, 0.32);
        }

        @media (max-width: 768px) {
            .main {
                padding: 24px 16px;
            }

            .success-card {
                padding: 24px 20px;
            }

            .success-title {
                font-size: 20px;
            }
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="main">
            <div class="success-card">
                <div class="success-icon">✓</div>
                <h1 class="success-title">Registration Successful!</h1>
                <p class="success-text">
                    Your vehicle has been registered and the road tax calculated.
                </p>
                <a href="home.php" class="btn-primary">Back to home page</a>
            </div>
        </main>
    </div>
</body>

</html>