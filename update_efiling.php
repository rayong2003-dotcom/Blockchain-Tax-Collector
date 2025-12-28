<?php
if (!isset($_SESSION['user_id'])) {
    session_start();
}
if (!isset($_GET['efilingId'])) {
    die("Invalid reference.");
}
$efiling_id = $_GET['efilingId'];
require 'config/database.php';
$user_collection = $db->users;
$efiling_collection = $db->efilings;
$user_id = $_SESSION['user_id'];
$user = $user_collection->findOne(['userId' => $user_id]);
$efiling = $efiling_collection->findOne(['userId' => $user_id], ['sort' => ['efilingId' => $efiling_id]]);
$_SESSION["maritalStatus"] = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $user_id = $_SESSION['user_id'];
    $name = trim($_POST["name"]);
    $tin = trim($_POST["tin"]);
    $ic = trim($_POST["ic"]);
    $birthDate = trim($_POST["birthDate"]);
    $gender = trim($_POST["gender"]);
    $maritalStatus = trim($_POST["maritalStatus"]);
    $marriedDate = trim($_POST["marriedDate"] ?? "");
    $address = trim($_POST["address"]);
    $postcode = trim($_POST["postcode"]);
    $city = trim($_POST["city"]);
    $state = trim($_POST["state"]);
    $incomeEmployment = trim($_POST["incomeEmployment"] ?? "0.00");
    $incomeRents = trim($_POST["incomeRents"] ?? "0.00");
    $incomeOther = trim($_POST["incomeOther"] ?? "0.00");
    $reliefMedical = trim($_POST["reliefMedical"] ?? "0.00");
    $reliefBasic = trim($_POST["reliefBasic"] ?? "0.00");
    $reliefDisabled = trim($_POST["reliefDisabled"] ?? "0.00");
    $reliefEducation = trim($_POST["reliefEducation"] ?? "0.00");
    $reliefInsurance = trim($_POST["reliefInsurance"] ?? "0.00");
    $reliefEpf = trim($_POST["reliefEpf"] ?? "0.00");
    $reliefLimit = trim($_POST["reliefLimit"]);
    $totalIncome = trim($_POST["totalIncome"] ?? "0.00");
    $totalRelief = trim($_POST["totalRelief"] ?? "0.00");

    if (strtolower($maritalStatus) === 'single' && $marriedDate === '') {
        $marriedDate = null;
    }
    try {
        $_SESSION["efiling_id"] = $efiling_id;
        $_SESSION["name"] = $name;
        $_SESSION["tin"] = $tin;
        $_SESSION["ic"] = $ic;
        $_SESSION["birthDate"] = $birthDate;
        $_SESSION["gender"] = $gender;
        $_SESSION["maritalStatus"] = $maritalStatus;
        $_SESSION["marriedDate"] = $marriedDate;
        $_SESSION["address"] = $address;
        $_SESSION["postcode"] = $postcode;
        $_SESSION["city"] = $city;
        $_SESSION["state"] = $state;
        $_SESSION["incomeEmployment"] = $incomeEmployment;
        $_SESSION["incomeRents"] = $incomeRents;
        $_SESSION["incomeOther"] = $incomeOther;
        $_SESSION["reliefMedical"] = $reliefMedical;
        $_SESSION["reliefBasic"] = $reliefBasic;
        $_SESSION["reliefDisabled"] = $reliefDisabled;
        $_SESSION["reliefEducation"] = $reliefEducation;
        $_SESSION["reliefInsurance"] = $reliefInsurance;
        $_SESSION["reliefEpf"] = $reliefEpf;
        $_SESSION["totalIncome"] = $totalIncome;
        $_SESSION["totalRelief"] = $totalRelief;
        $_SESSION["status"] = "Pending";
        header("Location: update_efiling_confirm.php");
        exit;
    } catch (Exception $e) {
        $error_message = "⚠️ Session error: " . $e->getMessage();
        echo $error_message;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - EPF / E-Filing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="EPF and E-Filing details form.">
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

        .form {
            display: flex;
            flex-direction: column;
            gap: 1.75rem;
        }

        .form-group {
            background: #f9fafb;
            padding: 1rem 1.25rem;
            border-radius: 12px;
            border: 1px solid #e5e7eb;
        }

        .form-row {
            display: flex;
            flex-direction: column;
            margin-bottom: 12px;
        }

        .form-row label {
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
        }

        .form-row input,
        .form-row select,
        .form-row textarea {
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid #d1d5db;
            font-size: 15px;
            background: #fff;
            transition: border 0.3s ease;
        }

        .form-row input:focus,
        .form-row select:focus,
        .form-row textarea:focus {
            border-color: #3b82f6;
            outline: none;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
        }

        .form-row textarea {
            resize: vertical;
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

        .form-group:first-child {
            margin-top: 0;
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
        }

        input[disabled],
        select[disabled] {
            background-color: #f3f4f6;
            color: #6b7280;
            cursor: not-allowed;
        }
    </style>
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="app-title">EPF / E-Filing</h1>
                <h2 class="card-title">Provide your details</h2>

                <form id="e-Form" class="form" action="update_efiling.php" method="post" novalidate>
                    <div class="form-group">
                        <div class="form-row">
                            <label for="e-Name">Name</label>
                            <input type="text" id="e-Name" name="name" value="<?php echo $efiling['userName']; ?>"
                                required>
                        </div>

                        <div class="form-row">
                            <label for="e-Tin">Tax Identification Number</label>
                            <input type="text" id="e-Tin" name="tin" value="<?php echo $efiling['userTaxId']; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="e-IC">Identity Card Number</label>
                            <input type="text" id="e-IC" name="ic" value="<?php echo $efiling['userIC']; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="e-BirthDate">Birth Date</label>
                            <input type="date" id="e-BirthDate" name="birthDate"
                                value="<?php echo $efiling['userBirthDate']; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="e-Gender">Gender</label>
                            <select id="e-Gender" name="gender" required>
                                <option value="male" <?php if ($efiling['userGender'] == "male")
                                    echo "selected"; ?>>Male
                                </option>
                                <option value="female" <?php if ($efiling['userGender'] == "female")
                                    echo "selected"; ?>>
                                    Female
                                </option>
                            </select>
                        </div>

                        <div class="form-row">
                            <label for="e-MaritalStatus">Marital Status</label>
                            <select id="e-MaritalStatus" name="maritalStatus" required>
                                <option value="single" <?php if ($efiling['maritalStatus'] == "single")
                                    echo "selected"; ?>>Single</option>
                                <option value="married" <?php if ($efiling['maritalStatus'] == "married")
                                    echo "selected"; ?>>Married</option>
                                <option value="divorce" <?php if ($efiling['maritalStatus'] == "divorce")
                                    echo "selected"; ?>>Divorce</option>
                                <option value="widow" <?php if ($efiling['maritalStatus'] == "widow")
                                    echo "selected"; ?>>Widower/Widow</option>
                            </select>
                        </div>

                        <div class="form-row">
                            <label for="e-MarriedDate">Date of Married/Divorce/Widow</label>
                            <input type="date" id="e-MarriedDate" name="marriedDate" value="<?php if (isset($efiling['marriedDate']))
                                echo $efiling['marriedDate'];
                            else
                                echo ""; ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <div class="form-row">
                            <label for="e-Address">Address</label>
                            <textarea id="e-Address" name="address"
                                rows="2"><?php echo $efiling['userAddress']; ?></textarea>
                        </div>

                        <div class="form-row">
                            <label for="e-Postcode">Postcode</label>
                            <input type="text" id="e-Postcode" name="postcode"
                                value="<?php echo $efiling['userPostcode']; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="e-City">City</label>
                            <input type="text" id="e-City" name="city" value="<?php echo $efiling['userCity']; ?>"
                                required>
                        </div>

                        <div class="form-row">
                            <label for="e-State">State</label>
                            <select id="e-State" name="state" required>
                                <option value="Johor" <?php if ($efiling['userState'] == "Johor")
                                    echo "selected"; ?>>Johor
                                </option>
                                <option value="Kedah" <?php if ($efiling['userState'] == "Kedah")
                                    echo "selected"; ?>>Kedah
                                </option>
                                <option value="Kelantan" <?php if ($efiling['userState'] == "Kelantan")
                                    echo "selected"; ?>>
                                    Kelantan</option>
                                <option value="Melaka" <?php if ($efiling['userState'] == "Melaka")
                                    echo "selected"; ?>>Melaka
                                </option>
                                <option value="Negeri Sembilan" <?php if ($efiling['userState'] == "Negeri Sembilan")
                                    echo "selected"; ?>>Negeri Sembilan</option>
                                <option value="Pahang" <?php if ($efiling['userState'] == "Pahang")
                                    echo "selected"; ?>>Pahang
                                </option>
                                <option value="Perak" <?php if ($efiling['userState'] == "Perak")
                                    echo "selected"; ?>>Perak
                                </option>
                                <option value="Perlis" <?php if ($efiling['userState'] == "Perlis")
                                    echo "selected"; ?>>Perlis
                                </option>
                                <option value="Sabah" <?php if ($efiling['userState'] == "Sabah")
                                    echo "selected"; ?>>Sabah
                                </option>
                                <option value="Sarawak" <?php if ($efiling['userState'] == "Sarawak")
                                    echo "selected"; ?>>Sarawak
                                </option>
                                <option value="Selangor" <?php if ($efiling['userState'] == "Selangor")
                                    echo "selected"; ?>>
                                    Selangor</option>
                                <option value="Terengganu" <?php if ($efiling['userState'] == "Terengganu")
                                    echo "selected"; ?>>
                                    Terengganu</option>
                                <option value="W.P. Kuala Lumpur" <?php if ($efiling['userState'] == "W.P. Kuala Lumpur")
                                    echo "selected"; ?>>W.P. Kuala Lumpur</option>
                                <option value="W.P. Labuan" <?php if ($efiling['userState'] == "W.P. Labuan")
                                    echo "selected"; ?>>W.P. Labuan</option>
                                <option value="W.P. Putrajaya" <?php if ($efiling['userState'] == "W.P. Putrajaya")
                                    echo "selected"; ?>>W.P. Putrajaya</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="form-row">
                            <label for="income-Employment">Statutory income from sources of employment in
                                Malaysia</label>
                            <input type="number" step="1" min="0" id="income-Employment" name="incomeEmployment" value="<?php if (isset($_SESSION["incomeEmployment"]))
                                echo $_SESSION["incomeEmployment"];
                            else
                                echo "0.00"; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="income-rents">Statutory income from sources of rents in Malaysia</label>
                            <input type="number" step="1" min="0" id="income-rents" name="incomeRents" value="<?php if (isset($_SESSION["incomeRents"]))
                                echo $_SESSION["incomeRents"];
                            else
                                echo $efiling['incomeRents'] ?? "0.00"; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="income-other">Statutory income from sources of interest, discounts, royalties,
                                premiums, pensions, annuities, other periodical payments and other gains or profit
                                pursuant to paragraph 43(1)(c) in Malaysia</label>
                            <input type="number" step="1" min="0" id="income-other" name="incomeOther" value="<?php if (isset($_SESSION["incomeOther"]))
                                echo $_SESSION["incomeOther"];
                            else
                                echo $efiling['incomeOther'] ?? "0.00"; ?>" required>
                        </div>

                        <div class="form-row">
                            <label for="income-total">Total income</label>
                            <input type="number" id="income-total" name="totalIncome" value="<?php if (isset($_SESSION["totalIncome"]))
                                echo $_SESSION["totalIncome"];
                            else
                                echo $efiling['totalIncome'] ?? "0.00"; ?>" readonly>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="form-row">
                            <label for="relief-limit">Individual and dependent relief</label>
                            <input type="number" id="relief-limit" name="reliefLimit" value="<?php echo $efiling['reliefLimit'] ?? "9000"; ?>" readonly>
                        </div>

                        <div class="form-row">
                            <label for="relief-medical">Medical treatment, special needs and carer expenses for
                                parents</label>
                            <input type="number" step="1" min="0" id="relief-medical" name="reliefMedical" value="<?php if (isset($_SESSION["reliefMedical"]))
                                echo $_SESSION["reliefMedical"];
                            else
                                echo $efiling['reliefMedical'] ?? "0.00"; ?>">
                        </div>

                        <div class="form-row">
                            <label for="relief-basic">Basic support equipment for disabled self, spouse, child or
                                parent</label>
                            <input type="number" step="1" min="0" id="relief-basic" name="reliefBasic" value="<?php if (isset($_SESSION["reliefBasic"]))
                                echo $_SESSION["reliefBasic"];
                            else
                                echo $efiling['reliefBasic'] ?? "0.00"; ?>">
                        </div>

                        <div class="form-row">
                            <label for="relief-disabled">Disabled individual</label>
                            <input type="number" step="1" min="0" id="relief-disabled" name="reliefDisabled" value="<?php if (isset($_SESSION["reliefDisabled"]))
                                echo $_SESSION["reliefDisabled"];
                            else
                                echo $efiling['reliefDisabled'] ?? "0.00"; ?>">
                        </div>

                        <div class="form-row">
                            <label for="relief-education">Education fees (Self)</label>
                            <input type="number" step="1" min="0" id="relief-education" name="reliefEducation" value="<?php if (isset($_SESSION["reliefEducation"]))
                                echo $_SESSION["reliefEducation"];
                            else
                                echo $efiling['reliefEducation'] ?? "0.00"; ?>">
                        </div>

                        <div class="form-row">
                            <label for="relief-insurance">Life insurance premium</label>
                            <input type="number" step="1" min="0" id="relief-insurance" name="reliefInsurance" value="<?php if (isset($_SESSION["reliefInsurance"]))
                                echo $_SESSION["reliefInsurance"];
                            else
                                echo $efiling['reliefInsurance'] ?? "0.00"; ?>">
                        </div>

                        <div class="form-row">
                            <label for="relief-epf">Contribution to EPF/approved scheme</label>
                            <input type="number" step="1" min="0" id="relief-epf" name="reliefEpf" value="<?php if (isset($_SESSION["reliefEpf"]))
                                echo $_SESSION["reliefEpf"];
                            else
                                echo $efiling['reliefEpf'] ?? "0.00"; ?>">
                        </div>

                        <div class="form-row">
                            <label for="relief-total">Total relief</label>
                            <input type="number" id="relief-total" name="totalRelief" value="<?php if (isset($_SESSION["totalRelief"]))
                                echo $_SESSION["totalRelief"];
                            else
                                echo $efiling['totalRelief'] ?? "0.00"; ?>" readonly>
                        </div>
                    </div>
                    <button type="submit" class="btn primary">Submit</button>
                </form>
            </section>
        </main>
    </div>

    <script src="app.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            // Marital status toggle
            const maritalStatusEl = document.getElementById("e-MaritalStatus");
            const marriedDateEl = document.getElementById("e-MarriedDate");

            function toggleMarriedDate() {
                if (!maritalStatusEl || !marriedDateEl) return;
                if (maritalStatusEl.value === "single") {
                    marriedDateEl.disabled = true;
                    marriedDateEl.value = "";
                } else {
                    marriedDateEl.disabled = false;
                }
            }
            toggleMarriedDate();
            if (maritalStatusEl) maritalStatusEl.addEventListener("change", toggleMarriedDate);

            // Income totals
            const incomeEmploymentEl = document.getElementById("income-Employment");
            const incomeRentsEl = document.getElementById("income-rents");
            const incomeOtherEl = document.getElementById("income-other");
            const incomeTotalEl = document.getElementById("income-total");

            function calculateTotalIncome() {
                if (!incomeEmploymentEl || !incomeRentsEl || !incomeOtherEl || !incomeTotalEl) return;
                const a = parseFloat(incomeEmploymentEl.value || "0") || 0;
                const b = parseFloat(incomeRentsEl.value || "0") || 0;
                const c = parseFloat(incomeOtherEl.value || "0") || 0;
                incomeTotalEl.value = (a + b + c).toFixed(2);
            }

            if (incomeEmploymentEl) incomeEmploymentEl.addEventListener("input", calculateTotalIncome);
            if (incomeRentsEl) incomeRentsEl.addEventListener("input", calculateTotalIncome);
            if (incomeOtherEl) incomeOtherEl.addEventListener("input", calculateTotalIncome);
            calculateTotalIncome();

            // Relief totals
            const reliefMedicalEl = document.getElementById("relief-medical");
            const reliefBasicEl = document.getElementById("relief-basic");
            const reliefDisabledEl = document.getElementById("relief-disabled");
            const reliefEducationEl = document.getElementById("relief-education");
            const reliefInsuranceEl = document.getElementById("relief-insurance");
            const reliefEpfEl = document.getElementById("relief-epf");
            const reliefTotalEl = document.getElementById("relief-total");

            function calculateTotalRelief() {
                if (!reliefTotalEl) return;
                const m = parseFloat(reliefMedicalEl?.value || "0") || 0;
                const b = parseFloat(reliefBasicEl?.value || "0") || 0;
                const d = parseFloat(reliefDisabledEl?.value || "0") || 0;
                const e = parseFloat(reliefEducationEl?.value || "0") || 0;
                const i = parseFloat(reliefInsuranceEl?.value || "0") || 0;
                const epf = parseFloat(reliefEpfEl?.value || "0") || 0;
                reliefTotalEl.value = (m + b + d + e + i + epf).toFixed(2);
            }

            if (reliefMedicalEl) reliefMedicalEl.addEventListener("input", calculateTotalRelief);
            if (reliefBasicEl) reliefBasicEl.addEventListener("input", calculateTotalRelief);
            if (reliefDisabledEl) reliefDisabledEl.addEventListener("input", calculateTotalRelief);
            if (reliefEducationEl) reliefEducationEl.addEventListener("input", calculateTotalRelief);
            if (reliefInsuranceEl) reliefInsuranceEl.addEventListener("input", calculateTotalRelief);
            if (reliefEpfEl) reliefEpfEl.addEventListener("input", calculateTotalRelief);
            calculateTotalRelief();
        });
    </script>
</body>

</html>