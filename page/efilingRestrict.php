<?php
require '../component/require.php';

$allowedDepartment = ['Income Tax Department', 'System Administration Department'];

// Get user department from database
$userDepartment = '';
if (isset($_SESSION['user_id'])) {
    require '../config/database.php';
    $collection = $db->staff;
    $staff = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION['user_id'])]);
    if ($staff) {
        $userDepartment = trim($staff['staffDepartment'] ?? '');
    }
}

// Normalize department comparison (case-insensitive and trim whitespace)
$userDepartmentNormalized = trim(strtolower($userDepartment));

$hasAccess = false;

// Check if user is from allowed department
if (!empty($userDepartment)) {
    foreach ($allowedDepartment as $allowedDept) {
        if (trim(strtolower($allowedDept)) === $userDepartmentNormalized) {
            $hasAccess = true;
            break;
        }
    }
}

if (!$hasAccess) {
    $errorMessage = "Access Denied: Only staff from Income Tax Department or System Administrator Department can access E-filing Approval.";
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied - Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .access-denied-container {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
        }
        .access-denied-card {
            background: white;
            border-radius: 16px;
            padding: 48px;
            max-width: 500px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        .access-denied-icon {
            font-size: 64px;
            color: #ef4444;
            margin-bottom: 24px;
        }
        .access-denied-title {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 16px;
        }
        .access-denied-message {
            font-size: 16px;
            color: #6b7280;
            margin-bottom: 32px;
            line-height: 1.6;
        }
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s;
        }
        .back-button:hover {
            background: #2563eb;
        }
    </style>
</head>
<body>
    
    <div class="access-denied-container">
        <div class="access-denied-card">
            <div class="access-denied-icon">
                <i class="fas fa-shield-alt"></i>
            </div>
            <h1 class="access-denied-title">Access Denied</h1>
            <p class="access-denied-message">
                <?php echo htmlspecialchars($errorMessage); ?>
            </p>
            <a href="javascript:history.back()" class="back-button">
                <i class="fas fa-arrow-left"></i>
                Go Back
            </a>
        </div>
    </div>
</body>
</html>
    <?php
    exit;
}
?>