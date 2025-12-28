<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

ob_start();

// DB connection
require '../config/database.php';

$output = ob_get_clean();
if ($output && trim($output) !== '') {
    error_log("Database output captured: " . $output);
}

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

    $required = ["year", "region", "ownershipType", "minCC", "baseFee"];
    foreach ($required as $field) {
        if (!isset($data[$field]) || $data[$field] === "" || $data[$field] === null) {
            throw new Exception("Field '$field' is required.");
        }
    }

    if (!in_array($data["ownershipType"], ["private", "company"])) {
        throw new Exception("Invalid ownership type. Must be 'private' or 'company'.");
    }

    $document = [
        "year" => intval($data["year"]),
        "region" => $data["region"],
        "ownershipType" => $data["ownershipType"],
        "minCC" => intval($data["minCC"]),
        "maxCC" => isset($data["maxCC"]) && $data["maxCC"] !== "" && $data["maxCC"] !== null ? intval($data["maxCC"]) : null,
        "baseFee" => floatval($data["baseFee"]),
        "extraPerCC" => isset($data["extraPerCC"]) && $data["extraPerCC"] !== "" ? floatval($data["extraPerCC"]) : 0,
        "createdAt" => new MongoDB\BSON\UTCDateTime()
    ];

    $collection = $db->roadTaxRates;
    $result = $collection->insertOne($document);

    $json = json_encode([
        "success" => true,
        "message" => "Road tax rate added successfully.",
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
