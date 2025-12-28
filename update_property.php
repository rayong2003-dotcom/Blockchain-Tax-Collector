<?php
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require 'config/database.php';

$user_collection = $db->users;
$property_collection = $db->property;
$user_email = $_SESSION['user_email'] ?? null;
$user = null;

if ($user_email) {
    $user = $user_collection->findOne(['userEmail' => $user_email]);
}
$property = $property_collection->findOne(['propertyId' => $_GET['propertyId']]);
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $user_id = $_SESSION['user_id'] ?? null;

    if ($user_id) {
        $propertyOwner = trim($_POST["propertyOwner"]);
        $address = trim($_POST["address"]);
        $postcode = trim($_POST["postcode"]);
        $city = trim($_POST["city"]);
        $state = trim($_POST["state"]);
        $council = trim($_POST["council"]);
        $type = trim($_POST["type"]);
        $rental = trim($_POST["rental"]);

        try {
            $_SESSION["propertyOwner"] = $propertyOwner;
            $_SESSION["address"] = $address;
            $_SESSION["postcode"] = $postcode;
            $_SESSION["city"] = $city;
            $_SESSION["state"] = $state;
            $_SESSION["council"] = $council;
            $_SESSION["type"] = $type;
            $_SESSION["rental"] = $rental;
            $_SESSION["status"] = "Pending";

            header("Location: update_property_confirm.php");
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
    <title>Tax Collector - Register Property</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Register property for assessment tax calculation.">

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
                    Assessment Tax Registration
                </div>
                <h1 class="app-title">Property Register</h1>
                <h2 class="card-title">Property Details</h2>
                <p class="card-subtitle">
                    Register your property details so we can estimate the assessment tax based on council, type, and
                    rental value.
                </p>

                <?php if (!empty($error_message)): ?>
                    <div class="error-message"><?= htmlspecialchars($error_message) ?></div>
                <?php endif; ?>

                <form id="property-form" class="form" action="update_property.php" method="post" novalidate>
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="p-owner">Property Owner</label>
                            <input type="text" id="p-owner" name="propertyOwner" placeholder="e.g. John Doe"
                                value="
                            <?php if (isset($property['propertyOwner'])): ?> <?php echo $property['propertyOwner']; ?> <?php elseif (isset($_SESSION["propertyOwner"])): ?> <?php echo htmlspecialchars($_SESSION["propertyOwner"]); ?> <?php else: ?> <?php echo ''; ?> <?php endif; ?>"
                                required>
                            <span class="hint">Main owner name as shown in property documents</span>
                        </div>

                        <div class="form-field">
                            <label for="p-type">Property Type</label>
                            <select id="p-type" name="type" required>
                                <option value="" disabled selected hidden>Select property type</option>
                                <option value="Landed" <?php if (isset($property['type']) && $property['type'] === 'Landed'): ?> selected <?php endif; ?>>Landed Residential
                                </option>
                                <option value="Semi-Detached" <?php if (isset($property['type']) && $property['type'] === 'Semi-Detached'): ?> selected <?php endif; ?>>Semi-Detached
                                    Residential
                                </option>
                                <option value="Terrace" <?php if (isset($property['type']) && $property['type'] === 'Terrace'): ?> selected <?php endif; ?>>Terrace Residential
                                </option>
                                <option value="Condominium" <?php if (isset($property['type']) && $property['type'] === 'Condominium'): ?> selected <?php endif; ?>>Condominium</option>
                                <option value="Apartment" <?php if (isset($property['type']) && $property['type'] === 'Apartment'): ?> selected <?php endif; ?>>Apartment</option>
                                <option value="Commercial" <?php if (isset($property['type']) && $property['type'] === 'Commercial'): ?> selected <?php endif; ?>>Commercial
                                    shops/offices
                                </option>
                                <option value="Service Apartments" <?php if (isset($property['type']) && $property['type'] === 'Service Apartments'): ?> selected <?php endif; ?>>Service
                                    apartments
                                </option>
                                <option value="Hotel" <?php if (isset($property['type']) && $property['type'] === 'Hotel'): ?> selected <?php endif; ?>>Hotels / special uses
                                </option>
                                <option value="SOHO" <?php if (isset($property['type']) && $property['type'] === 'SOHO'): ?> selected <?php endif; ?>>Small Office, Home Office (SOHO)</option>
                                <option value="Industrial" <?php if (isset($property['type']) && $property['type'] === 'Industrial'): ?> selected <?php endif; ?>>Industrial</option>
                                <option value="Factory" <?php if (isset($property['type']) && $property['type'] === 'Factory'): ?> selected <?php endif; ?>>Factory</option>
                                <option value="Warehouse" <?php if (isset($property['type']) && $property['type'] === 'Warehouse'): ?> selected <?php endif; ?>>Warehouse</option>
                                <option value="Agricultural" <?php if (isset($property['type']) && $property['type'] === 'Agricultural'): ?> selected <?php endif; ?>>Agricultural land
                                </option>
                                <option value="Golf" <?php if (isset($property['type']) && $property['type'] === 'Golf'): ?> selected <?php endif; ?>>Golf club / racecourse</option>
                                <option value="Land" <?php if (isset($property['type']) && $property['type'] === 'Land'): ?> selected <?php endif; ?>>Sports / recreation land</option>
                                <option value="Other" <?php if (isset($property['type']) && $property['type'] === 'Other'): ?> selected <?php endif; ?>>Other</option>
                            </select>
                            <span class="hint">Used to determine different council tax rates</span>
                        </div>

                        <div class="form-field field-full">
                            <label for="e-Address">Address</label>
                            <textarea id="e-Address" name="address" rows="2" required><?php if (isset($property['address'])): ?> <?php echo $property['address']; ?> <?php elseif (isset($_SESSION["address"])): ?> <?php echo htmlspecialchars($_SESSION["address"]); ?> <?php else: ?> <?php echo ''; ?> <?php endif; ?>" required>
                                </textarea>
                            <span class="hint">Full property address as used in assessment bill</span>
                        </div>

                        <div class="form-field">
                            <label for="e-Postcode">Postcode</label>
                            <input type="text" id="e-Postcode" name="postcode" value="<?php if (isset($property['postcode'])): ?> <?php echo $property['postcode']; ?> <?php elseif (isset($_SESSION["postcode"])): ?> <?php echo htmlspecialchars($_SESSION["postcode"]); ?> <?php else: ?> <?php echo ''; ?> <?php endif; ?>" required>
                            <span class="hint">5-digit postcode</span>
                        </div>

                        <div class="form-field">
                            <label for="e-City">City</label>
                            <input type="text" id="e-City" name="city" value="<?php if (isset($property['city'])): ?> <?php echo $property['city']; ?> <?php elseif (isset($_SESSION["city"])): ?> <?php echo htmlspecialchars($_SESSION["city"]); ?> <?php else: ?> <?php echo ''; ?> <?php endif; ?>" required>
                            <span class="hint">Town / city where property is located</span>
                        </div>

                        <div class="form-field">
                            <label for="e-State">State</label>
                            <select id="e-State" name="state" required>
                                <?php
                                $stateValue = '';
                                if (isset($property['state'])) {
                                    $stateValue = $property['state'];
                                } elseif (isset($_SESSION["state"])) {
                                    $stateValue = $_SESSION["state"];
                                }
                                $states = [
                                    "Johor",
                                    "Kedah",
                                    "Kelantan",
                                    "Melaka",
                                    "Negeri Sembilan",
                                    "Pahang",
                                    "Perak",
                                    "Perlis",
                                    "Sabah",
                                    "Sarawak",
                                    "Selangor",
                                    "Terengganu",
                                    "W.P. Kuala Lumpur",
                                    "W.P. Labuan",
                                    "W.P. Putrajaya"
                                ];
                                foreach ($states as $s) {
                                    $selected = ($stateValue === $s) ? "selected" : "";
                                    echo "<option value=\"" . htmlspecialchars($s) . "\" $selected>" . htmlspecialchars($s) . "</option>";
                                }
                                ?>
                            </select>
                            <span class="hint">State / Federal Territory of the property</span>
                        </div>

                        <div class="form-field">
                            <label for="p-council">Local Council</label>
                            <select id="p-council" name="council" required>
                                <?php
                                $councilValue = '';
                                if (isset($property['council'])) {
                                    $councilValue = $property['council'];
                                } elseif (isset($_SESSION["council"])) {
                                    $councilValue = $_SESSION["council"];
                                }
                                $councils = [
                                    "DBKL" => "Dewan Bandaraya Kuala Lumpur (DBKL)",
                                    "MBSA" => "Majlis Bandaraya Shah Alam (MBSA)",
                                    "MBPP" => "Majlis Bandaraya Pulau Pinang (MBPP)",
                                    "MBPJ" => "Majlis Bandaraya Petaling Jaya (MBPJ)",
                                    "MPK" => "Majlis Perbandaran Kemaman (MPK)"
                                ];
                                foreach ($councils as $code => $label) {
                                    $selected = ($councilValue === $code) ? "selected" : "";
                                    echo "<option value=\"" . htmlspecialchars($code) . "\" $selected>" . htmlspecialchars($label) . "</option>";
                                }
                                ?>
                            </select>
                            <span class="hint">Choose the local authority that issues your assessment bill</span>
                        </div>

                        <div class="form-field">
                            <label for="p-rental">Estimated Monthly Rental Value (RM)</label>
                            <input type="text" id="p-rental" name="rental" placeholder="e.g. 1200" value="<?php
                                if (isset($_SESSION["rental"])) {
                                    echo htmlspecialchars($_SESSION["rental"]);
                                } else if (isset($property['rental'])) {
                                    echo htmlspecialchars($property['rental']);
                                } else {
                                    echo '';
                                }
                                ?>" required>
                            <span class="hint">Used as the annual value base for assessment tax calculation</span>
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