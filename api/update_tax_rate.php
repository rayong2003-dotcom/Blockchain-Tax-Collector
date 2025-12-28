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

    // Only accept PUT requests
    if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }

    // Get rate ID from query parameter
    $rateId = $_GET['id'] ?? null;
    if (!$rateId) {
        throw new Exception("Tax rate ID is required.");
    }

    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception("Invalid request data.");
    }

    // Validate required fields
    $requiredFields = ['year', 'minIncome', 'firstAmount', 'rate', 'cumulativeTax'];
    foreach ($requiredFields as $field) {
        if (!isset($input[$field]) || $input[$field] === null) {
            throw new Exception("Field '$field' is required.");
        }
    }

    $taxRatesCollection = $db->taxRates;

    // Prepare update document
    $updateData = [
        'year' => intval($input['year']),
        'minIncome' => floatval($input['minIncome']),
        'maxIncome' => isset($input['maxIncome']) && $input['maxIncome'] !== null ? floatval($input['maxIncome']) : null,
        'firstAmount' => floatval($input['firstAmount']),
        'nextAmount' => isset($input['nextAmount']) && $input['nextAmount'] !== null ? floatval($input['nextAmount']) : null,
        'rate' => floatval($input['rate']),
        'cumulativeTax' => floatval($input['cumulativeTax']),
        'nextTax' => isset($input['nextTax']) && $input['nextTax'] !== null ? floatval($input['nextTax']) : null,
        'updatedAt' => new MongoDB\BSON\UTCDateTime()
    ];

    // Update in database
    $result = $taxRatesCollection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($rateId)],
        ['$set' => $updateData]
    );

    if ($result->getMatchedCount() === 0) {
        throw new Exception("Tax rate not found.");
    }

    // End output buffer before sending JSON
    while (ob_get_level()) {
        ob_end_clean();
    }

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Tax rate updated successfully'
    ]);

} catch (Exception $e) {
    // End any output buffer before sending JSON error
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "error" => "Failed to update tax rate",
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

