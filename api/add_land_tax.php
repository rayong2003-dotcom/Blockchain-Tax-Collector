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

    try {
        $db->listCollections();
    } catch (Exception $dbError) {
        throw new Exception("Database connection error: " . $dbError->getMessage());
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "error" => "Method not allowed"
        ]);
        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {
        throw new Exception("Invalid JSON input.");
    }

    // Validate required fields
    $required = ["state", "category", "rate", "unit"];
    foreach ($required as $field) {
        if (!isset($data[$field]) || $data[$field] === "" || $data[$field] === null) {
            throw new Exception("Field '$field' is required.");
        }
    }

    // Validate state value
    $validStates = ["federal_territories", "selangor", "johor", "perak", "penang", "kedah", "perlis", "kelantan", "terengganu", "pahang", "negeri_sembilan", "melaka", "sabah", "sarawak"];
    if (!in_array($data["state"], $validStates)) {
        throw new Exception("Invalid state. Must be one of: " . implode(", ", $validStates));
    }

    // Validate category value
    $validCategories = ["residential", "commercial", "industrial", "agriculture", "vacant_land", "development_land"];
    if (!in_array($data["category"], $validCategories)) {
        throw new Exception("Invalid category. Must be one of: " . implode(", ", $validCategories));
    }

    // Validate unit value
    $validUnits = ["per_sqft", "per_acre", "per_sqm", "per_year"];
    if (!in_array($data["unit"], $validUnits)) {
        throw new Exception("Invalid unit. Must be one of: " . implode(", ", $validUnits));
    }

    // Prepare document
    $document = [
        "state" => $data["state"],
        "category" => $data["category"],
        "rate" => floatval($data["rate"]),
        "unit" => $data["unit"],
        "createdAt" => new MongoDB\BSON\UTCDateTime()
    ];

    // Insert into MongoDB
    $collection = $db->landTaxRates;
    $result = $collection->insertOne($document);

    $json = json_encode([
        "success" => true,
        "message" => "Land tax rate added successfully.",
        "id" => (string)$result->getInsertedId()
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

