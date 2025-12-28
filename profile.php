<?php
if(!isset($_SESSION['user_id'])){
    session_start();
}
require 'config/database.php';
$user_collection = $db->users;
$user_email = $_SESSION['user_email'];
$user = $user_collection->findOne(['userEmail' => $user_email]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Collector - Profile</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <meta name="description" content="View your Tax Collector profile details.">
</head>

<body>
    <div class="layout">
        <?php include 'sidebar.php'; ?>
        <main class="container">
            <section class="card">
                <h1 class="app-title">Tax Collector</h1>
                <h2 class="card-title">Profile</h2>

                <div class="kv">
                    <div class="kv-row">
                        <div class="kv-key">Username</div>
                        <div class="kv-value" id="pfUsername"><?php echo $user['userName']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Identity Card Number</div>
                        <div class="kv-value" id="pfIdCard"><?php echo $user['userIC']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Phone number</div>
                        <div class="kv-value" id="pfPhone"><?php echo $user['userPhone']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Email</div>
                        <div class="kv-value" id="pfEmail"><?php echo $user['userEmail']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Address</div>
                        <div class="kv-value" id="pfAddress"><?php echo $user['userAddress']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Postcode</div>
                        <div class="kv-value" id="pfPostcode"><?php echo $user['userPostcode']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">City</div>
                        <div class="kv-value" id="pfCity"><?php echo $user['userCity']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">State</div>
                        <div class="kv-value" id="pfState"><?php echo $user['userState']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Tax Identification Number</div>
                        <div class="kv-value" id="pfTaxId"><?php echo $user['userTaxId']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Birth Date</div>
                        <div class="kv-value" id="pfBirthDate"><?php echo $user['userBirthDate']; ?></div>
                    </div>
                    <div class="kv-row">
                        <div class="kv-key">Gender</div>
                        <div class="kv-value" id="pfGender"><?php echo $user['userGender']; ?></div>
                    </div>
                </div>

                <div class="actions-stack">
                    <a class="btn primary" href="edit-profile.php" id="editProfileBtn">Edit Profile</a>
                    <a class="btn primary" href="change-password.php" id="changePasswordBtn">Change password</a>
                    <a class="btn primary" href="user-login.php" id="logoutBtn">Log out</a>
                </div>
            </section>
        </main>
    </div>

    <script src="app.js"></script>
</body>

</html>