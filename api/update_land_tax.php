<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
ob_start();
require '../config/database.php';
$output = ob_get_clean();
if ($output && trim($output) !== '') {
    error_log("Database output captured in update_land_tax.php: " . $output);
}
ob_start();
header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found. Please check database configuration.");
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        exit;
    }
    $rateId = $_GET['id'] ?? null;
    if (!$rateId) {
        throw new Exception("Land tax rate ID is required.");
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        throw new Exception("Invalid request data.");
    }
    $requiredFields = ["state", "category", "rate", "unit"];
    foreach ($requiredFields as $field) {
        if (!isset($input[$field]) || $input[$field] === "" || $input[$field] === null) {
            throw new Exception("Field '$field' is required.");
        }
    }
    
    // Validate state value
    $validStates = ["federal_territories", "selangor", "johor", "perak", "penang", "kedah", "perlis", "kelantan", "terengganu", "pahang", "negeri_sembilan", "melaka", "sabah", "sarawak"];
    if (!in_array($input["state"], $validStates)) {
        throw new Exception("Invalid state. Must be one of: " . implode(", ", $validStates));
    }
    
    // Validate category value
    $validCategories = ["residential", "commercial", "industrial", "agriculture", "vacant_land", "development_land"];
    if (!in_array($input["category"], $validCategories)) {
        throw new Exception("Invalid category. Must be one of: " . implode(", ", $validCategories));
    }

    // Validate unit value
    $validUnits = ["per_sqft", "per_acre", "per_sqm", "per_year"];
    if (!in_array($input["unit"], $validUnits)) {
        throw new Exception("Invalid unit. Must be one of: " . implode(", ", $validUnits));
    }
    
    $landTaxRatesCollection = $db->landTaxRates;
    $updateData = [
        'state' => $input['state'],
        'category' => $input['category'],
        'rate' => floatval($input['rate']),
        'unit' => $input['unit'],
        'updatedAt' => new MongoDB\BSON\UTCDateTime()
    ];
    $result = $landTaxRatesCollection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($rateId)],
        ['$set' => $updateData]
    );
    if ($result->getMatchedCount() === 0) {
        throw new Exception("Land tax rate not found or no changes made.");
    }
    ob_end_clean();
    http_response_code(200);
    echo json_encode(['success' => true, 'message' => 'Land tax rate updated successfully']);
} catch (Exception $e) {
    while (ob_get_level()) { ob_end_clean(); }
    error_log("update_land_tax.php Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "error" => "Failed to update land tax rate", "details" => $e->getMessage()]);
    exit;
} catch (Error $e) {
    while (ob_get_level()) { ob_end_clean(); }
    error_log("update_land_tax.php PHP Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "error" => "PHP Error: " . $e->getMessage(), "details" => $e->getMessage()]);
    exit;
}
?>

