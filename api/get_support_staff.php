<?php
session_start();
require '../config/database.php';

// Set timezone to Malaysia
date_default_timezone_set('Asia/Kuala_Lumpur');

header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    // Only staff can access this endpoint
    if (!isset($_SESSION["user_id"])) {
        http_response_code(401);
        echo json_encode(["error" => "Unauthorized"]);
        exit;
    }

    $staffCollection = $db->staff;
    
    // Get all active staff with role "Support Staff" OR department "Customer Support Department"
    $query = [
        'staffStatus' => 'active',
        '$or' => [
            ['staffRole' => 'Support Staff'],
            ['staffDepartment' => 'Customer Support Department']
        ]
    ];
    
    $results = $staffCollection->find(
        $query,
        [
            'sort' => ['staffName' => 1],
            'collation' => [
                'locale' => 'en',
                'strength' => 2
            ]
        ]
    );
    
    $supportStaff = [];
    
    foreach ($results as $staffDoc) {
        $supportStaff[] = [
            'id' => (string)$staffDoc['_id'],
            'name' => $staffDoc['staffName'] ?? '',
            'role' => $staffDoc['staffRole'] ?? '',
            'department' => $staffDoc['staffDepartment'] ?? '',
            'email' => $staffDoc['staffEmail'] ?? ''
        ];
    }
    
    echo json_encode([
        "success" => true,
        "staff" => $supportStaff
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "error" => "Failed to fetch support staff",
        "details" => $e->getMessage()
    ]);
}
?>

