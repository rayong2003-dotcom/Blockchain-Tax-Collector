<?php
require 'config/database.php';
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"]);
    $idcard = trim($_POST["idcard"]);
    $phone = trim($_POST["phone"]);
	$email = strtolower(trim($_POST["email"]));
    $password = trim($_POST["password"]);
    $address = trim($_POST["address"]);
    $postcode = trim($_POST["postcode"]);
    $city = trim($_POST["city"]);
    $state = trim($_POST["state"]);
    $birthDate = trim($_POST["birthDate"]);
    $gender = trim($_POST["gender"]);

    try {
        $collection = $db->users;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("❌ Invalid email format. Please follow the format like name@example.com");
        }

        $phonePattern = '/^(?:\+?60|0)[1-9]\d{7,9}$/';
        if (!preg_match($phonePattern, $phone)) {
            throw new Exception("❌ Invalid phone format. Please follow the format like 0123456789");
        }

		$existingEmail = $collection->findOne(['userEmail' => $email]);

        if ($existingEmail) {
            throw new Exception("⚠️ Email already registered. Please use a different one.");
        }

        $existingPhone = $collection->findOne(['userPhone' => $phone]);
        if ($existingPhone) {
            throw new Exception("⚠️ Phone number already registered. Please use a different one.");
        }

        $taxId = "";
        do {
            $taxId = "IG" . rand(10000000000, 99999999999);
            $exists = $collection->findOne(['userTaxId' => $taxId]);
        } while ($exists);

        $userId = "";
        do {
            $userId = "U" . rand(10000000000, 99999999999);
            $exists = $collection->findOne(['userId' => $userId]);
        } while ($exists);

		$hashedPassword = password_hash($password, PASSWORD_BCRYPT);
		$createdAt = new MongoDB\BSON\UTCDateTime((string) round(microtime(true) * 1000));
        $newUser = [
            'userName' => $username,
            'userId' => $userId,
            'userIC' => $idcard,
            'userPhone' => $phone,
            'userEmail' => $email,
            'userPassword' => $hashedPassword,
            'userAddress' => $address,
            'userPostcode' => $postcode,
            'userCity' => $city,
            'userState' => $state,
            'userTaxId' => $taxId,
            'userBirthDate' => $birthDate,
            'userGender' => $gender,
			'createdAt' => $createdAt,
            'status' => "Active"
        ];

        $result = $collection->insertOne($newUser);
        if ($result->getInsertedCount() > 0) {
            header("Location: user-login.php");
            exit;
        } else {
            throw new Exception("❌ Failed to register. Insert count = 0");
        }
    } catch (Exception $e) {
        $error_message = "⚠️ Database connection error: " . $e->getMessage();
        echo $error_message;
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Register</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Create a new Tax Collector account.">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: "Inter", sans-serif;
        }

        body {
            background: #f4f4f4;
            color: #111;
        }

        .container {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .card {
            background: #fff;
            width: 100%;
            max-width: 550px;
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 0 25px rgba(0, 0, 0, 0.08);
        }

        .app-title {
            text-align: center;
            font-size: 20px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .card-title {
            font-size: 26px;
            font-weight: 700;
            margin-top: 10px;
            margin-bottom: 25px;
            text-align: center;
        }

        .form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .form-row label {
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 6px;
            display: block;
        }

        .form-row input,
        .form-row select,
        .form-row textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 8px;
            border: 1px solid #ccc;
            font-size: 15px;
            transition: 0.2s;
        }

        .form-row textarea {
            resize: none;
        }

        .form-row input:focus,
        .form-row select:focus,
        .form-row textarea:focus {
            border-color: #000;
            outline: none;
        }

        .field-hint {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }

        .input-with-icon {
            position: relative;
        }

        .icon-btn {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: none;
            cursor: pointer;
            padding: 4px;
        }

        .icon-btn svg {
            width: 20px;
            height: 20px;
            color: #555;
        }

        .btn {
            display: inline-block;
            width: 100%;
            padding: 12px;
            border-radius: 8px;
            text-align: center;
            text-decoration: none;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .btn.primary {
            background: #000;
            color: #fff;
        }

        .btn.primary:hover {
            background: #222;
        }

        .btn.ghost {
            background: #ffffff;
            border: 1px solid #ccc;
            color: #111;
        }

        .btn.ghost:hover {
            border-color: #000;
        }

        .divider {
            width: 100%;
            height: 1px;
            background: #ddd;
            margin: 25px 0;
        }

        @media (max-width: 480px) {
            .card {
                padding: 25px;
            }

            .app-title {
                font-size: 18px;
            }

            .card-title {
                font-size: 22px;
            }
        }
    </style>
</head>

<body>
    <main class="container">
        <section class="card">
            <h1 class="app-title">Blockchain-Based Tax Collector Application</h1>
            <h2 class="card-title">Register</h2>

            <form id="registerForm" class="form" method="post" action="register.php" novalidate>
                <div class="form-row">
                    <label for="regUsername">Username</label>
                    <input type="text" id="regUsername" name="username" placeholder="Choose a username" required
                        minlength="3">
                </div>

                <div class="form-row">
                    <label for="regIdCard">Identity card number</label>
                    <input type="text" id="regIdCard" name="idcard" placeholder="Enter your identity card number"
                        required>
                </div>

                <div class="form-row">
                    <label for="regBirthDate">Birth Date</label>
                    <input type="date" id="regBirthDate" name="birthDate" placeholder="Enter your birth date" required>
                </div>

                <div class="form-row">
                    <label for="regGender">Gender</label>
                    <select id="regGender" name="gender" required>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                    </select>
                </div>

                <div class="form-row">
                    <label for="regPhone">Phone number</label>
                    <input type="tel" id="regPhone" name="phone" placeholder="e.g. 60123456789" required>
                </div>

                <div class="form-row">
                    <label for="regEmail">Email</label>
                    <input type="email" id="regEmail" name="email" placeholder="e.g. you@example.com" required>
                </div>

                <div class="form-row">
                    <label for="regAddress">Address</label>
                    <textarea id="regAddress" name="address" placeholder="Enter address line 1" rows="2"
                        required></textarea>
                </div>

                <div class="form-row">
                    <label for="regPostcode">Postcode</label>
                    <input type="text" id="regPostcode" name="postcode" placeholder="Enter postcode" required>
                </div>

                <div class="form-row">
                    <label for="regCity">City</label>
                    <input type="text" id="regCity" name="city" placeholder="Enter city" required>
                </div>

                <div class="form-row">
                    <label for="regState">State</label>
                    <select id="regState" name="state" required>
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
                </div>

                <div class="form-row">
                    <label for="regPassword">Password</label>
                    <div class="input-with-icon">
                        <input type="password" id="regPassword" name="password" placeholder="Create a strong password"
                            required minlength="6">
                        <button type="button" class="icon-btn" id="toggleRegPwd" aria-label="Show password"
                            aria-pressed="false">
                            <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z" />
                                <circle cx="12" cy="12" r="3" />
                            </svg>
                            <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" hidden>
                                <path
                                    d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.76 20.76 0 0 1 5.06-6.94" />
                                <path d="M1 1l22 22" />
                                <path d="M10.58 10.58a3 3 0 1 0 4.24 4.24" />
                                <path d="M9.88 3.48A10.94 10.94 0 0 1 12 4c7 0 11 8 11 8a21.34 21.34 0 0 1-2.24 3.34" />
                            </svg>
                        </button>
                    </div>
                    <p class="field-hint">- Must content at least 8 characters.</p>
                    <p class="field-hint">- At least 1 letter and 1 number to be included.</p>
                    <p class="field-hint">- Must include at least 1 special characters.</p>
                </div>

                <button type="submit" class="btn primary">Create account</button>
            </form>

            <div class="divider" role="separator" aria-label="or"></div>

            <a class="btn ghost" href="user-login.php">Back to login</a>
        </section>
    </main>
    <script src="app.js"></script>
</body>

</html>