<?php
require '../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $category = $_GET['category'] ?? '';

    if (empty($category)) {
        echo json_encode(["success" => false, "error" => "Category parameter is required"]);
        exit;
    }

    $count = 0;
    
    switch ($category) {
        case 'road':
            $collection = $db->roadTax;
            $count = $collection->countDocuments([]);
            break;
            
        case 'land':
            $collection = $db->landTax;
            $count = $collection->countDocuments([]);
            break;
            
        case 'assessment':
            $collection = $db->assessment_tax;
            $count = $collection->countDocuments([]);
            break;
            
        default:
            echo json_encode(["success" => false, "error" => "Invalid category"]);
            exit;
    }

    echo json_encode([
        "success" => true,
        "count" => $count,
        "category" => $category
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
}
?>

