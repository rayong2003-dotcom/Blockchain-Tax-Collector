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

    // Only accept POST requests
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }

    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        $input = $_POST;
    }

    // Validate required fields
    $requiredFields = ['year', 'minIncome', 'firstAmount', 'rate', 'cumulativeTax'];
    foreach ($requiredFields as $field) {
        if (!isset($input[$field]) || $input[$field] === '') {
            throw new Exception("Field '$field' is required.");
        }
    }

    $taxRatesCollection = $db->taxRates;

    // Prepare document
    $taxRate = [
        'year' => intval($input['year']),
        'minIncome' => floatval($input['minIncome']),
        'maxIncome' => isset($input['maxIncome']) && $input['maxIncome'] !== '' ? floatval($input['maxIncome']) : null,
        'firstAmount' => floatval($input['firstAmount']),
        'nextAmount' => isset($input['nextAmount']) && $input['nextAmount'] !== '' ? floatval($input['nextAmount']) : null,
        'rate' => floatval($input['rate']),
        'cumulativeTax' => floatval($input['cumulativeTax']),
        'nextTax' => isset($input['nextTax']) && $input['nextTax'] !== '' ? floatval($input['nextTax']) : null,
        'createdAt' => new MongoDB\BSON\UTCDateTime()
    ];

    // Insert into database
    $result = $taxRatesCollection->insertOne($taxRate);

    // End output buffer before sending JSON
    while (ob_get_level()) {
        ob_end_clean();
    }

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Tax rate added successfully',
        'id' => (string)$result->getInsertedId()
    ]);

} catch (Exception $e) {
    // End any output buffer before sending JSON error
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        "error" => "Failed to add tax rate",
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

