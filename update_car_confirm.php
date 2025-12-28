<?php
session_start();

if (!isset($_SESSION['make']) || !isset($_SESSION['cc'])) {
    header("Location: update_car.php");
    exit;
}

$plateNumber = $_SESSION['plateNumber'];
$make = $_SESSION['make'];
$model = $_SESSION['model'];
$manufacture = $_SESSION['manufacture'];
$cc = intval($_SESSION['cc']);
$transmission = $_SESSION['transmission'];
$variant = $_SESSION['variant'];
$region = $_SESSION['region'];
$ownership = $_SESSION['ownership'];
$geran = $_SESSION['geran'];

function calculateRoadTax($cc, $region, $ownership)
{
    $rate = 0;
    $region = strtolower($region);
    $ownership = strtolower($ownership);
    $isCompany = ($ownership === 'company');

    $zone = 'peninsular';
    if (in_array($region, ['sabah', 'sarawak'])) {
        $zone = 'east';
    } elseif (in_array($region, ['labuan', 'langkawi', 'pulau pangkor', 'pangkor'])) {
        $zone = 'dutyfree';
    }

    if ($zone === 'east') {
        if ($cc <= 1000)
            $rate = 20;
        elseif ($cc <= 1200)
            $rate = 44;
        elseif ($cc <= 1400)
            $rate = 56;
        elseif ($cc <= 1600)
            $rate = 72;
        elseif ($cc <= 1800)
            $rate = 160 + (($cc - 1600) * 0.32);
        elseif ($cc <= 2000)
            $rate = 224 + (($cc - 1800) * 0.25);
        elseif ($cc <= 2500)
            $rate = 274 + (($cc - 2000) * 0.50);
        elseif ($cc <= 3000)
            $rate = 524 + (($cc - 2500) * 1.00);
        else
            $rate = 1024 + (($cc - 3000) * 1.35);
    } else {
        if ($isCompany) {
            if ($cc <= 1000)
                $rate = 20;
            elseif ($cc <= 1200)
                $rate = 110;
            elseif ($cc <= 1400)
                $rate = 140;
            elseif ($cc <= 1600)
                $rate = 180;
            elseif ($cc <= 1800)
                $rate = 400 + (($cc - 1600) * 0.80);
            elseif ($cc <= 2000)
                $rate = 560 + (($cc - 1800) * 1.00);
            elseif ($cc <= 2500)
                $rate = 760 + (($cc - 2000) * 3.00);
            elseif ($cc <= 3000)
                $rate = 2260 + (($cc - 2500) * 7.50);
            else
                $rate = 6010 + (($cc - 3000) * 13.50);
        } else {
            if ($cc <= 1000)
                $rate = 20;
            elseif ($cc <= 1200)
                $rate = 55;
            elseif ($cc <= 1400)
                $rate = 70;
            elseif ($cc <= 1600)
                $rate = 90;
            elseif ($cc <= 1800)
                $rate = 200 + (($cc - 1600) * 0.40);
            elseif ($cc <= 2000)
                $rate = 280 + (($cc - 1800) * 0.50);
            elseif ($cc <= 2500)
                $rate = 380 + (($cc - 2000) * 1.00);
            elseif ($cc <= 3000)
                $rate = 880 + (($cc - 2500) * 2.50);
            else
                $rate = 2130 + (($cc - 3000) * 4.50);
        }
    }

    if ($zone === 'dutyfree') {
        if ($cc <= 1000) {
            $rate = 20;
        } else {
            $rate = $rate * 0.50;
        }
    }

    return number_format($rate, 2);
}

$roadTaxAmount = calculateRoadTax($cc, $region, $ownership);
$_SESSION['calculated_roadtax'] = $roadTaxAmount;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Confirm Registration</title>
    <link
        href="[https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap](https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap)"
        rel="stylesheet">
    <style>
        /* Reusing your assumed CSS structure */
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f4f4f9;
            color: #333;
        }

        .layout {
            display: flex;
        }

        .container {
            flex: 1;
            padding: 2rem;
        }

        .card {
            background: white;
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            max-width: 600px;
            margin: 0 auto;
        }

        .card-title {
            font-size: 1.5rem;
            margin-bottom: 1.5rem;
            border-bottom: 1px solid #eee;
            padding-bottom: 0.5rem;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid #f0f0f0;
        }

        .detail-label {
            font-weight: 600;
            color: #666;
        }

        .detail-value {
            font-weight: 700;
            color: #333;
        }

        .highlight {
            color: #2563eb;
            font-size: 1.25rem;
        }

        .btn-group {
            margin-top: 2rem;
            display: flex;
            gap: 1rem;
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 600;
            flex: 1;
        }

        .btn.primary {
            background-color: #2563eb;
            color: white;
        }

        .btn.secondary {
            background-color: #e5e7eb;
            color: #374151;
            text-align: center;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="card-title">Confirm Vehicle Details</h1>

                <div class="detail-row">
                    <span class="detail-label">Car Plate Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($plateNumber); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Make & Model</span>
                    <span class="detail-value"><?php echo htmlspecialchars($make . ' ' . $model); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Variant</span>
                    <span class="detail-value"><?php echo htmlspecialchars($variant); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Year</span>
                    <span class="detail-value"><?php echo htmlspecialchars($manufacture); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Engine Capacity</span>
                    <span class="detail-value"><?php echo htmlspecialchars($cc); ?> cc</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Region</span>
                    <span class="detail-value"><?php echo htmlspecialchars($region); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Ownership</span>
                    <span class="detail-value"><?php echo htmlspecialchars($ownership); ?></span>
                </div>
                <div class="detail-row"
                    style="background-color: #f8fafc; margin-top: 1rem; border: none; padding: 1rem;">
                    <span class="detail-label" style="align-self: center;">Estimated Road Tax</span>
                    <span class="detail-value highlight">RM <?php echo $roadTaxAmount; ?></span>
                </div>

                <form action="update_car_success.php" method="POST">
                    <div class="btn-group">
                        <a href="update_car.php" class="btn secondary">Back</a>
                        <button type="submit" class="btn primary">Confirm & Register</button>
                    </div>
                </form>
            </section>
        </main>
    </div>
</body>

</html>