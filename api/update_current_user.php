<?php
session_start();
require '../config/database.php';

header('Content-Type: application/json');

try {
    // Check if user is logged in
    if (!isset($_SESSION["user_id"])) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "error" => "Unauthorized",
            "details" => "User not logged in"
        ]);
        exit;
    }

    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "error" => "Method not allowed"
        ]);
        exit;
    }

    $userId = $_SESSION["user_id"];
    $collection = $db->staff;

    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception("Invalid JSON input.");
    }

    // Get form data (Work Information - Role and Department - are not editable in profile, only in edit_staff.php)
    $staffName = trim($input['staffName'] ?? '');
    $staffIC = trim($input['staffIC'] ?? '');
    $staffEmail = trim($input['staffEmail'] ?? '');
    $staffPhone = trim($input['staffPhone'] ?? '');
    $staffAddress = trim($input['staffAddress'] ?? '');

    // Validation
    if (empty($staffName)) {
        throw new Exception("Staff name is required.");
    }

    if (!empty($staffEmail) && !filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
        throw new Exception("Invalid email address format.");
    }

    // Check for duplicate email (ignore same user)
    if (!empty($staffEmail)) {
        $existing = $collection->findOne([
            'staffEmail' => strtolower($staffEmail),
            '_id' => ['$ne' => new MongoDB\BSON\ObjectId($userId)]
        ]);
        if ($existing) {
            throw new Exception("This email is already registered by another staff member.");
        }
    }

    // Validate & format phone number
    if (!empty($staffPhone)) {
        $digitsOnly = preg_replace('/\D/', '', $staffPhone);
        if (strpos($digitsOnly, '03') === 0 && strlen($digitsOnly) >= 10) {
            $staffPhone = preg_replace('/(\d{2})(\d{4})(\d{4})/', '$1-$2-$3', $digitsOnly);
        } elseif (strpos($digitsOnly, '01') === 0) {
            if (strlen($digitsOnly) === 10) {
                $staffPhone = preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1-$2-$3', $digitsOnly);
            } elseif (strlen($digitsOnly) === 11) {
                $staffPhone = preg_replace('/(\d{3})(\d{4})(\d{4})/', '$1-$2-$3', $digitsOnly);
            }
        }

        $phonePattern = "/^0\d{1,2}-?\d{3,4}-?\d{4}$/";
        if (!preg_match($phonePattern, $staffPhone)) {
            throw new Exception("Invalid phone format. Use 03-1234-5678 or 012-3456-789.");
        }

        // Check for duplicate phone (ignore same user)
        $existingPhone = $collection->findOne([
            'staffPhone' => $staffPhone,
            '_id' => ['$ne' => new MongoDB\BSON\ObjectId($userId)]
        ]);
        if ($existingPhone) {
            throw new Exception("This phone number already exists.");
        }
    }

    // Prepare update data (Work Information - Role and Department - are not editable in profile, only in edit_staff.php)
    $updateData = [
        'staffName' => $staffName,
        'staffEmail' => strtolower($staffEmail),
        'staffPhone' => $staffPhone,
        'staffAddress' => $staffAddress,
        'updatedAt' => date('Y-m-d H:i:s')
    ];

    // Add IC if provided
    if (!empty($staffIC)) {
        $staffIC = preg_replace('/[-\s]/', '', $staffIC);
        if (preg_match('/^\d{12}$/', $staffIC)) {
            $updateData['staffIC'] = $staffIC;
        }
    }

    // Update in database
    $result = $collection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($userId)],
        ['$set' => $updateData]
    );

    if ($result->getMatchedCount() === 0) {
        throw new Exception("User not found.");
    }

    // Update session data
    $_SESSION["user_name"] = $staffName;
    if (!empty($staffEmail)) {
        $_SESSION["user_email"] = strtolower($staffEmail);
    }

    echo json_encode([
        "success" => true,
        "message" => "Profile updated successfully"
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => "Failed to update profile",
        "details" => $e->getMessage()
    ]);
}
?>

