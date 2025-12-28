<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require 'config/database.php';

$user_collection = $db->users;
$user_email = $_SESSION['user_email'] ?? null;
$user = null;

if ($user_email) {
    $user = $user_collection->findOne(['userEmail' => $user_email]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $user_id = $_SESSION['user_id'] ?? null;

    if ($user_id) {
        $titleNumber = trim($_POST["titleNumber"]);
        $lotNumber = trim($_POST["lotNumber"]);
        $district = trim($_POST["district"]);
        $state = trim($_POST["state"]);
        $landCategory = trim($_POST["landCategory"]);
        $landArea = trim($_POST["landArea"]);
        $landUse = trim($_POST["landUse"]);
        $tenure = trim($_POST["tenure"]);
        $leaseExpiryDate = trim($_POST["leaseExpiryDate"]);
        $landSize = trim($_POST["landSize"]);
        $buildingArea = trim($_POST["buildingArea"]);
        $annualValue = trim($_POST["annualValue"]);
        $council = trim($_POST["council"]);

        try {
            $_SESSION["titleNumber"] = $titleNumber;
            $_SESSION["lotNumber"] = $lotNumber;
            $_SESSION["district"] = $district;
            $_SESSION["state"] = $state;
            $_SESSION["landCategory"] = $landCategory;
            $_SESSION["landArea"] = $landArea;
            $_SESSION["landUse"] = $landUse;
            $_SESSION["tenure"] = $tenure;
            $_SESSION["leaseExpiryDate"] = $leaseExpiryDate;
            $_SESSION["landSize"] = $landSize;
            $_SESSION["buildingArea"] = $buildingArea;
            $_SESSION["annualValue"] = $annualValue;
            $_SESSION["council"] = $council;
            $_SESSION["status"] = "Pending";

            header("Location: land-confirm.php");
            exit;
        } catch (Exception $e) {
            $error_message = "⚠️ Session error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Register Land</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Register land for assessment tax calculation.">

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

        .tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 8px;
            border-radius: 999px;
            background: #ecfdf3;
            color: #166534;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .tag-dot {
            width: 6px;
            height: 6px;
            border-radius: 999px;
            background: #16a34a;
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
            margin-bottom: 20px;
        }

        .form {
            margin-top: 8px;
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
        .form-field textarea,
        .form-field select {
            border-radius: 10px;
            border: 1px solid #d1d5db;
            padding: 10px 11px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
            background: #f9fafb;
            resize: vertical;
        }

        .form-field textarea {
            min-height: 70px;
        }

        .form-field input:focus,
        .form-field textarea:focus,
        .form-field select:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 1px rgba(37, 99, 235, 0.3), 0 0 0 4px rgba(191, 219, 254, 0.7);
            background: #ffffff;
        }

        .form-field input::placeholder {
            color: #9ca3af;
        }

        .field-full {
            grid-column: 1 / -1;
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
            background: linear-gradient(135deg, #16a34a, #15803d);
            color: #ffffff;
            box-shadow: 0 12px 24px rgba(22, 163, 74, 0.35);
        }

        .btn.primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 16px 32px rgba(22, 163, 74, 0.45);
            background: linear-gradient(135deg, #15803d, #166534);
        }

        .btn.primary:active {
            transform: translateY(0px);
            box-shadow: 0 8px 18px rgba(22, 163, 74, 0.32);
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
                    Land Registration
                </div>
                <h1 class="app-title">Land Register</h1>
                <h2 class="card-title">Land Details</h2>
                <p class="card-subtitle">
                    Register your land details so we can estimate the assessment tax based on council, type, and
                    annual value.
                </p>

                <?php if (!empty($error_message)): ?>
                    <div class="error-message"><?= htmlspecialchars($error_message) ?></div>
                <?php endif; ?>

                <form id="land-form" class="form" action="land-register.php" method="post" novalidate>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="title-number">Title Number</label>
                            <input type="text" id="title-number" name="titleNumber" placeholder="e.g. ABC 123456"
                                required>
                            <span class="hint">Title number as shown in land documents</span>
                        </div>
                        <div class="form-field">
                            <label for="lot-number">Lot Number</label>
                            <input type="text" id="lot-number" name="lotNumber" placeholder="e.g. No.12" required>
                            <span class="hint">Lot number as shown in land documents</span>
                        </div>
                        <div class="form-field">
                            <label for="district">District</label>
                            <input type="text" id="district" name="district" placeholder="e.g. Petaling" required>
                            <span class="hint">District as shown in land documents</span>
                        </div>
                        <div class="form-field">
                            <label for="state">State</label>
                            <select id="state" name="state" required>
                                <option value="Johor">Johor</option>
                                <option value="Kedah">Kedah</option>
                                <option value="Kelantan">Kelantan</option>
                                <option value="Melaka">Melaka</option>
                                <option value="Negeri Sembilan">Negeri Sembilan</option>
                                <option value="Pahang">Pahang</option>
                                <option value="Perak">Perak</option>
                                <option value="Perlis">Perlis</option>
                                <option value="Sabah">Sabah</option>
                                <option value="Sarawak">Sarawak</option>
                                <option value="Selangor">Selangor</option>
                                <option value="Terengganu">Terengganu</option>
                                <option value="W.P. Kuala Lumpur">W.P. Kuala Lumpur</option>
                                <option value="W.P. Labuan">W.P. Labuan</option>
                                <option value="W.P. Putrajaya">W.P. Putrajaya</option>
                            </select>
                            <span class="hint">State of the land</span>
                        </div>
                        <div class="form-field">
                            <label for="land-category">Land Category</label>
                            <select id="land-category" name="landCategory" required>
                                <option value="Bangunan">Bangunan</option>
                                <option value="Tanah">Tanah</option>
                            </select>
                            <span class="hint">Category of the land</span>
                        </div>
                        <div class="form-field">
                            <label for="land-area">Land Area</label>
                            <input type="number" id="land-area" name="landArea" placeholder="e.g. 1000" required>
                            <span class="hint">Area of the land in square meters</span>
                        </div>
                        <div class="form-field">
                            <label for="land-use">Land Use</label>
                            <input type="text" id="land-use" name="landUse" placeholder="e.g. Commercial" required>
                            <span class="hint">Use of the land</span>
                        </div>
                        <div class="form-field">
                            <label for="tenure">Tenure</label>
                            <input type="text" id="tenure" name="tenure" placeholder="e.g. Leasehold, Freehold"
                                required>
                            <span class="hint">Tenure of the land</span>
                        </div>
                        <div class="form-field">
                            <label for="lease-expiry-date">Lease Expiry Date</label>
                            <input type="date" id="lease-expiry-date" name="leaseExpiryDate" required>
                            <span class="hint">Expiry date of the lease</span>
                        </div>
                        <div class="form-field">
                            <label for="land-size">Land Size</label>
                            <input type="number" id="land-size" name="landSize" placeholder="e.g. 1000" required>
                            <span class="hint">Size of the land in square meters</span>
                        </div>
                        <div class="form-field">
                            <label for="building-area">Building Area</label>
                            <input type="number" id="building-area" name="buildingArea" placeholder="e.g. 1000"
                                required>
                            <span class="hint">Size of the building in square meters</span>
                        </div>
                        <div class="form-field">
                            <label for="annual-value">Annual Value</label>
                            <input type="number" id="annual-value" name="annualValue" placeholder="e.g. 10000" required>
                            <span class="hint">Annual value of the property</span>
                        </div>
                        <div class="form-field">
                            <label for="Council">Council</label>
                            <select id="council" name="council" required>
                                <option value="DBKL">Dewan Bandaraya Kuala Lumpur (DBKL)</option>
                                <option value="MBSA">Majlis Bandaraya Shah Alam (MBSA)</option>
                                <option value="MBPP">Majlis Bandaraya Pulau Pinang (MBPP)</option>
                                <option value="MBPJ">Majlis Bandaraya Petaling Jaya (MBPJ)</option>
                                <option value="MPK">Majlis Perbandaran Kemaman (MPK)</option>
                            </select>
                            <span class="hint">Council of the land</span>
                        </div>
                    </div>

                    <div class="form-footer">
                        <button type="button" class="btn secondary-text" onclick="history.back()">
                            Cancel
                        </button>
                        <button type="submit" class="btn primary">
                            Submit
                        </button>
                    </div>
                </form>
            </section>
        </main>
    </div>

    <script src="app.js"></script>
</body>

</html>