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

    if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "error" => "Method not allowed. Only PUT requests are accepted."
        ]);
        exit;
    }

    $rateId = $_GET['id'] ?? null;
    if (!$rateId) {
        throw new Exception("Road tax rate ID is required.");
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception("Invalid JSON input.");
    }
    $requiredFields = ['year', 'region', 'ownershipType', 'minCC', 'baseFee'];
    foreach ($requiredFields as $field) {
        if (!isset($input[$field]) || $input[$field] === "" || $input[$field] === null) {
            throw new Exception("Field '$field' is required.");
        }
    }

    if (!in_array($input['ownershipType'], ['private', 'company'])) {
        throw new Exception("Invalid ownership type. Must be 'private' or 'company'.");
    }

    $roadTaxRatesCollection = $db->roadTaxRates;

    $updateData = [
        'year' => intval($input['year']),
        'region' => $input['region'],
        'ownershipType' => $input['ownershipType'],
        'minCC' => intval($input['minCC']),
        'maxCC' => isset($input['maxCC']) && $input['maxCC'] !== "" && $input['maxCC'] !== null ? intval($input['maxCC']) : null,
        'baseFee' => floatval($input['baseFee']),
        'extraPerCC' => isset($input['extraPerCC']) && $input['extraPerCC'] !== "" ? floatval($input['extraPerCC']) : 0,
        'updatedAt' => new MongoDB\BSON\UTCDateTime()
    ];

    $result = $roadTaxRatesCollection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($rateId)],
        ['$set' => $updateData]
    );

    if ($result->getMatchedCount() === 0) {
        throw new Exception("Road tax rate not found.");
    }

    $json = json_encode([
        'success' => true,
        'message' => 'Road tax rate updated successfully',
        'modifiedCount' => $result->getModifiedCount()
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
        "error" => "Failed to update road tax rate",
        "details" => $e->getMessage()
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
        "error" => "PHP Error",
        "details" => $e->getMessage()
    ]);
    exit;
}
?>

