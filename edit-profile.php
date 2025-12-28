<?php
require 'config/database.php';
$user_collection = $db->users;
$user_email = $_SESSION['user_email'];
$user = $user_collection->findOne(['userEmail' => $user_email]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"]);
    $idcard = trim($_POST["idcard"]);
    $phone = trim($_POST["phone"]);
    $email = trim($_POST["email"]);
    $address = trim($_POST["address"]);
    $postcode = trim($_POST["postcode"]);
    $city = trim($_POST["city"]);
    $state = trim($_POST["state"]);
    $birthDate = trim($_POST["birthDate"]);
    $gender = trim($_POST["gender"]);

    try {
        $collection = $db->users;
        $collection->updateOne(['userEmail' => $user_email], ['$set' => ['userName' => $username, 'userIC' => $idcard, 'userPhone' => $phone, 'userEmail' => $email, 'userAddress' => $address, 'userPostcode' => $postcode, 'userCity' => $city, 'userState' => $state, 'userBirthDate' => $birthDate, 'userGender' => $gender]]);
        header("Location: profile.php");
        exit;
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
    <title>Tax Collector - Edit Profile</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="Edit your Tax Collector profile details.">
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="app-title">Tax Collector</h1>
                <h2 class="card-title">Edit Profile</h2>

                <form id="editProfileForm" class="form" method="post" action="edit-profile.php" novalidate>
                    <div class="form-row">
                        <label for="regUsername">Username</label>
                        <input type="text" id="regUsername" name="username" value="<?php echo $user['userName']; ?>"
                            required>
                    </div>

                    <div class="form-row">
                        <label for="regIdCard">Identity card number</label>
                        <input type="text" id="regIdCard" name="idcard" value="<?php echo $user['userIC']; ?>" required>
                    </div>

                    <div class="form-row">
                        <label for="regPhone">Phone number</label>
                        <input type="tel" id="regPhone" name="phone" value="<?php echo $user['userPhone']; ?>" required>
                    </div>

                    <div class="form-row">
                        <label for="regEmail">Email</label>
                        <input type="email" id="regEmail" name="email" value="<?php echo $user['userEmail']; ?>"
                            required>
                    </div>

                    <div class="form-row">
                        <label for="regAddress">Address</label>
                        <textarea id="regAddress" name="address" rows="2" value="<?php echo $user['userAddress']; ?>"
                            required></textarea>
                    </div>

                    <div class="form-row">
                        <label for="regPostcode">Postcode</label>
                        <input type="text" id="regPostcode" name="postcode" value="<?php echo $user['userPostcode']; ?>"
                            required>
                    </div>

                    <div class="form-row">
                        <label for="regCity">City</label>
                        <input type="text" id="regCity" name="city" value="<?php echo $user['userCity']; ?>" required>
                    </div>

                    <div class="form-row">
                        <label for="regState">State</label>
                        <select id="regState" name="state" required>
                            <option value="Johor" <?php if ($user['userState'] == "Johor")
                                echo "selected"; ?>>Johor
                            </option>
                            <option value="Kedah" <?php if ($user['userState'] == "Kedah")
                                echo "selected"; ?>>Kedah
                            </option>
                            <option value="Kelantan" <?php if ($user['userState'] == "Kelantan")
                                echo "selected"; ?>>
                                Kelantan</option>
                            <option value="Melaka" <?php if ($user['userState'] == "Melaka")
                                echo "selected"; ?>>Melaka
                            </option>
                            <option value="Negeri Sembilan" <?php if ($user['userState'] == "Negeri Sembilan")
                                echo "selected"; ?>>Negeri Sembilan</option>
                            <option value="Pahang" <?php if ($user['userState'] == "Pahang")
                                echo "selected"; ?>>Pahang
                            </option>
                            <option value="Perak" <?php if ($user['userState'] == "Perak")
                                echo "selected"; ?>>Perak
                            </option>
                            <option value="Perlis" <?php if ($user['userState'] == "Perlis")
                                echo "selected"; ?>>Perlis
                            </option>
                            <option value="Sabah" <?php if ($user['userState'] == "Sabah")
                                echo "selected"; ?>>Sabah
                            </option>
                            <option value="Sarawak" <?php if ($user['userState'] == "Sarawak")
                                echo "selected"; ?>>Sarawak
                            </option>
                            <option value="Selangor" <?php if ($user['userState'] == "Selangor")
                                echo "selected"; ?>>
                                Selangor</option>
                            <option value="Terengganu" <?php if ($user['userState'] == "Terengganu")
                                echo "selected"; ?>>
                                Terengganu</option>
                            <option value="W.P. Kuala Lumpur" <?php if ($user['userState'] == "W.P. Kuala Lumpur")
                                echo "selected"; ?>>W.P. Kuala Lumpur</option>
                            <option value="W.P. Labuan" <?php if ($user['userState'] == "W.P. Labuan")
                                echo "selected"; ?>>W.P. Labuan</option>
                            <option value="W.P. Putrajaya" <?php if ($user['userState'] == "W.P. Putrajaya")
                                echo "selected"; ?>>W.P. Putrajaya</option>
                        </select>
                    </div>

                    <div class="form-row">
                        <label for="regBirthDate">Birth Date</label>
                        <input type="date" id="regBirthDate" name="birthDate"
                            value="<?php echo $user['userBirthDate']; ?>" required>
                    </div>

                    <div class="form-row">
                        <label for="regGender">Gender</label>
                        <select id="regGender" name="gender" required>
                            <option value="male" <?php if ($user['userGender'] == "male")
                                echo "selected"; ?>>Male
                            </option>
                            <option value="female" <?php if ($user['userGender'] == "female")
                                echo "selected"; ?>>Female
                            </option>
                        </select>
                    </div>

                    <button type="submit" class="btn primary">Save changes</button>
                </form>

                <div class="divider" role="separator" aria-label="or"></div>

                <a class="btn ghost" href="profile.php">Cancel</a>
            </section>
        </main>
    </div>

    <script src="app.js"></script>
</body>

</html>