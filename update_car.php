<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require 'config/database.php';

$user_collection = $db->users;
$car_collection = $db->roadTax;
$carId = $_GET['carId'] ?? null;
$user_email = $_SESSION['user_email'] ?? null;
$user = null;

if ($user_email) {
    $user = $user_collection->findOne(['userEmail' => $user_email]);
}
$car = $car_collection->findOne(['carId' => $carId]);

$error_message = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $user_id = $_SESSION['user_id'] ?? null;
    if ($user_id) {
        $plateNumber = trim($_POST["plateNumber"]);
        $make = trim($_POST["make"]);
        $model = trim($_POST["model"]);
        $manufacture = trim($_POST["manufacture"]);
        $cc = trim($_POST["cc"]);
        $transmission = trim($_POST["transmission"]);
        $variant = trim($_POST["variant"]);
        $region = trim($_POST["region"]);
        $ownership = trim($_POST["ownership"]);

        if (!isset($_FILES['c-image']) || $_FILES['c-image']['error'] !== UPLOAD_ERR_OK) {
            $error_message = "⚠️ Failed to upload file. Please try again.";
        } else {
            $extension = pathinfo($_FILES['c-image']['name'], PATHINFO_EXTENSION);
            $tempName = $_FILES["c-image"]["tmp_name"];

            $uniqueName = uniqid('', true) . '.' . $extension;

            $uploadDir = __DIR__ . "/uploaded_geran/";
            $relativePathForSession = "uploaded_geran/" . $uniqueName;

            if (!is_dir($uploadDir)) {
                if (!mkdir($uploadDir, 0777, true)) {
                    $error_message = "⚠️ Failed to create upload folder.";
                }
            }

            if (empty($error_message)) {
                $targetPath = $uploadDir . $uniqueName;

                if (move_uploaded_file($tempName, $targetPath)) {
                    try {
                        $_SESSION["plateNumber"] = $plateNumber;
                        $_SESSION["make"] = $make;
                        $_SESSION["model"] = $model;
                        $_SESSION["manufacture"] = $manufacture;
                        $_SESSION["cc"] = $cc;
                        $_SESSION["transmission"] = $transmission;
                        $_SESSION["variant"] = $variant;
                        $_SESSION["region"] = $region;
                        $_SESSION["ownership"] = $ownership;
                        $_SESSION["geran"] = $uniqueName;
                        $_SESSION["status"] = "Pending";

                        header("Location: update_car_confirm.php");
                        exit;
                    } catch (Exception $e) {
                        $error_message = "⚠️ Session error: " . $e->getMessage();
                    }
                } else {
                    $error_message = "⚠️ Could not move uploaded file to destination folder.";
                }
            }
        }
    } else {
        $error_message = "⚠️ User not logged in.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Register Car</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Car registration for Malaysia road tax calculation.">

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
            background: radial-gradient(circle at top left, #e5f0ff 0, transparent 45%),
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
                0 0 0 1px rgba(148, 163, 184, 0.18);
        }

        .app-title {
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 4px;
            color: #111827;
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            margin: 0 0 4px;
            color: #1f2933;
        }

        .card-subtitle {
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 20px;
        }

        .tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 8px;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .tag-dot {
            width: 6px;
            height: 6px;
            border-radius: 999px;
            background: #2563eb;
        }

        .form {
            margin-top: 10px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px 20px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 16px;
            }

            .card {
                padding: 20px 16px 24px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        .form-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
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
        .form-field input[type="number"],
        .form-field select {
            border-radius: 10px;
            border: 1px solid #d1d5db;
            padding: 10px 11px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
            background: #f9fafb;
        }

        .form-field input[type="text"]:focus,
        .form-field input[type="number"]:focus,
        .form-field select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.3), 0 0 0 4px rgba(191, 219, 254, 0.6);
            background: #ffffff;
        }

        .form-field input::placeholder {
            color: #9ca3af;
        }

        .file-field {
            grid-column: 1 / -1;
            margin-top: 4px;
        }

        .file-upload-wrapper {
            position: relative;
            border-radius: 12px;
            border: 1px dashed #cbd5e1;
            padding: 14px 14px;
            background: linear-gradient(135deg, #f9fafb, #eff6ff);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .file-upload-icon {
            width: 36px;
            height: 36px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            color: #2563eb;
        }

        .file-upload-text {
            flex: 1;
        }

        .file-upload-text strong {
            display: block;
            font-size: 13px;
            color: #111827;
        }

        .file-upload-text span {
            font-size: 11px;
            color: #6b7280;
        }

        .file-upload-btn {
            position: relative;
            overflow: hidden;
            border-radius: 999px;
            padding: 7px 14px;
            font-size: 12px;
            font-weight: 600;
            border: none;
            background: #2563eb;
            color: #ffffff;
            cursor: pointer;
            white-space: nowrap;
        }

        .file-upload-btn input[type="file"] {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
        }

        .form-footer {
            margin-top: 22px;
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            align-items: center;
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
        }

        .btn.primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(37, 99, 235, 0.45);
            background: linear-gradient(135deg, #1d4ed8, #1e40af);
        }

        .btn.primary:active {
            transform: translateY(0px);
            box-shadow: 0 8px 18px rgba(37, 99, 235, 0.32);
        }

        .btn.secondary-text {
            background: transparent;
            color: #6b7280;
            padding-inline: 0;
            box-shadow: none;
        }

        .btn.secondary-text:hover {
            color: #111827;
        }

        .error-message {
            margin-top: 10px;
            font-size: 13px;
            color: #b91c1c;
            background: #fef2f2;
            border-radius: 8px;
            padding: 8px 10px;
            border: 1px solid #fecaca;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>

        <main class="container">
            <section class="card">
                <div class="tag">
                    <span class="tag-dot"></span>
                    Vehicle Registration
                </div>
                <h1 class="app-title">Car Register</h1>
                <h2 class="card-title">Vehicle Details</h2>
                <p class="card-subtitle">
                    Fill in your car details to calculate the correct Malaysia road tax for your region and ownership
                    type.
                </p>

                <?php if (!empty($error_message)): ?>
                    <div class="error-message"><?= htmlspecialchars($error_message) ?></div>
                <?php endif; ?>

                <form id="e-Form" class="form" action="update_car.php" method="post" enctype="multipart/form-data"
                    novalidate>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="c-plateNumber">Car Plate Number</label>
                            <input type="text" id="c-plateNumber" name="plateNumber" placeholder="e.g. WKH 1234" <?php if (isset($car['plateNumber'])): ?> value="<?php echo $car['plateNumber']; ?>" <?php endif; ?>
                                required>
                            <span class="hint">Car plate number (e.g. WKH 1234)</span>
                        </div>

                        <div class="form-field">
                            <label for="c-make">Make</label>
                            <input type="text" id="c-make" name="make" placeholder="e.g. Perodua" <?php if (isset($car['make'])): ?> value="<?php echo $car['make']; ?>" <?php endif; ?> required>
                            <span class="hint">Brand of the car (Perodua, Proton, Honda...)</span>
                        </div>

                        <div class="form-field">
                            <label for="c-model">Model</label>
                            <input type="text" id="c-model" name="model" placeholder="e.g. Myvi" <?php if (isset($car['model'])): ?> value="<?php echo $car['model']; ?>" <?php endif; ?> required>
                            <span class="hint">Specific model of your vehicle</span>
                        </div>

                        <div class="form-field">
                            <label for="c-manufacture">Year of Manufacture</label>
                            <input type="text" id="c-manufacture" name="manufacture" placeholder="e.g. 2020" <?php if (isset($car['manufacture'])): ?> value="<?php echo $car['manufacture']; ?>" <?php endif; ?> required>
                            <span class="hint">Year shown in your geran (registration card)</span>
                        </div>

                        <div class="form-field">
                            <label for="c-cc">Engine CC</label>
                            <input type="text" id="c-cc" name="cc" placeholder="e.g. 1300" <?php if (isset($car['cc'])): ?> value="<?php echo $car['cc']; ?>" <?php endif; ?> required>
                            <span class="hint">Engine capacity (CC) used for road tax calculation</span>
                        </div>

                        <div class="form-field">
                            <label for="c-transmission">Transmission</label>
                            <select id="c-transmission" name="transmission" required>
                                <option value="Automatic" <?php if (isset($car['transmission']) && $car['transmission'] === 'Automatic'): ?> selected <?php endif; ?>>Automatic</option>
                                <option value="Manual" <?php if (isset($car['transmission']) && $car['transmission'] === 'Manual'): ?> selected <?php endif; ?>>Manual</option>
                                <option value="CVT" <?php if (isset($car['transmission']) && $car['transmission'] === 'CVT'): ?> selected <?php endif; ?>>CVT</option>
                            </select>
                            <span class="hint">Type of transmission (Automatic, Manual, CVT)</span>
                        </div>

                        <div class="form-field">
                            <label for="c-variant">Variant Series</label>
                            <input type="text" id="c-variant" name="variant" placeholder="e.g. AV" <?php if (isset($car['variant'])): ?> value="<?php echo $car['variant']; ?>" <?php endif; ?> required>
                            <span class="hint">Variant / trim (X, SE, AV, Premium...)</span>
                        </div>

                        <div class="form-field">
                            <label for="c-region">Region</label>
                            <select id="c-region" name="region" required>
                                <option value="Peninsular" <?php if (isset($car['region']) && $car['region'] === 'Peninsular'): ?> selected <?php endif; ?>>Peninsular</option>
                                <option value="Sabah" <?php if (isset($car['region']) && $car['region'] === 'Sabah'): ?> selected <?php endif; ?>>Sabah</option>
                                <option value="Sarawak" <?php if (isset($car['region']) && $car['region'] === 'Sarawak'): ?> selected <?php endif; ?>>Sarawak</option>
                                <option value="Labuan" <?php if (isset($car['region']) && $car['region'] === 'Labuan'): ?> selected <?php endif; ?>>Labuan</option>
                                <option value="Putrajaya" <?php if (isset($car['region']) && $car['region'] === 'Putrajaya'): ?> selected <?php endif; ?>>Putrajaya</option>
                                <option value="Langkawi" <?php if (isset($car['region']) && $car['region'] === 'Langkawi'): ?> selected <?php endif; ?>>Langkawi</option>
                            </select>
                            <span class="hint">Where the vehicle is registered</span>
                        </div>

                        <div class="form-field">
                            <label for="c-ownership">Ownership</label>
                            <select id="c-ownership" name="ownership" required>
                                <option value="private" <?php if (isset($car['ownership']) && $car['ownership'] === 'private'): ?> selected <?php endif; ?>>Private</option>
                                <option value="company" <?php if (isset($car['ownership']) && $car['ownership'] === 'company'): ?> selected <?php endif; ?>>Company</option>
                            </select>
                            <span class="hint">Whether the car is personally or company owned (Private, Company)</span>
                        </div>

                        <div class="form-field file-field">
                            <label for="c-image">Vehicle Ownership Certificate (Geran)</label>
                            <div class="file-upload-wrapper">
                                <div class="file-upload-icon">📄</div>
                                <div class="file-upload-text">
                                    <strong>Upload your geran</strong>
                                    <span>Supported formats: JPG, PNG, PDF. Max a few MB is recommended.</span>
                                </div>
                                <label class="file-upload-btn">
                                    Choose file
                                    <input type="file" name="c-image" id="c-image" required>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-footer">
                        <button type="button" class="btn secondary-text" onclick="history.back()">
                            Cancel
                        </button>
                        <button type="submit" class="btn primary">
                            Update Car
                        </button>
                    </div>
                </form>
            </section>
        </main>
    </div>

    <script src="app.js"></script>
</body>

</html>