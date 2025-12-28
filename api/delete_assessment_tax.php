<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

ob_start();
require '../config/database.php';
$output = ob_get_clean();
if ($output && trim($output) !== '') {
    error_log("Database output captured: " . $output);
}

ob_start();
header("Content-Type: application/json; charset=UTF-8");

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found. Please check database configuration.");
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "error" => "Method not allowed"
        ]);
        exit;
    }

    // Get ID from query string
    $id = $_GET['id'] ?? null;
    if (!$id) {
        throw new Exception("ID parameter is required.");
    }

    // Delete document
    $collection = $db->assessmentTaxRates;
    $deleteResult = $collection->deleteOne(['_id' => new MongoDB\BSON\ObjectId($id)]);

    if ($deleteResult->getDeletedCount() === 0) {
        throw new Exception("Assessment tax rate not found.");
    }

    $json = json_encode([
        "success" => true,
        "message" => "Assessment tax rate deleted successfully."
    ]);

    while (ob_get_level()) {
        ob_end_clean();
    }
    
    echo $json;

} catch (Exception $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
    exit;
} catch (Error $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "success" => false,
        "error" => "PHP Error: " . $e->getMessage()
    ]);
    exit;
}
?>

