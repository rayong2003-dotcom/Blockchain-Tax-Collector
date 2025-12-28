<?php
// Suppress warnings/notices to ensure clean JSON output
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require '../config/database.php';

// End any output buffer to ensure clean JSON
while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    // Only accept DELETE requests
    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }

    // Get rate ID from query parameter
    $rateId = $_GET['id'] ?? null;
    if (!$rateId) {
        throw new Exception("Tax rate ID is required.");
    }

    $taxRatesCollection = $db->taxRates;

    // Delete from database
    $result = $taxRatesCollection->deleteOne([
        '_id' => new MongoDB\BSON\ObjectId($rateId)
    ]);

    if ($result->getDeletedCount() === 0) {
        throw new Exception("Tax rate not found.");
    }

    // End output buffer before sending JSON
    while (ob_get_level()) {
        ob_end_clean();
    }

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Tax rate deleted successfully'
    ]);

} catch (Exception $e) {
    // End any output buffer before sending JSON error
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "error" => "Failed to delete tax rate",
        "details" => $e->getMessage()
    ]);
    exit;
} catch (Error $e) {
    // Catch PHP 7+ errors
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "error" => "PHP Error",
        "details" => $e->getMessage()
    ]);
    exit;
}
?>

