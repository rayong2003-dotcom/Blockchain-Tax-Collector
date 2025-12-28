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
            "error" => "Method not allowed"
        ]);
        exit;
    }

    // Get ID from query string
    $id = $_GET['id'] ?? null;
    if (!$id) {
        throw new Exception("ID parameter is required.");
    }

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {
        throw new Exception("Invalid JSON input.");
    }

    $required = ["council", "propertyType"];
    foreach ($required as $field) {
        if (!isset($data[$field]) || $data[$field] === "" || $data[$field] === null) {
            throw new Exception("Field '$field' is required.");
        }
    }

    // Check if using new format (minRate/maxRate) or old format (rate)
    $hasMinMax = isset($data["minRate"]) && isset($data["maxRate"]);
    $hasRate = isset($data["rate"]);
    
    if (!$hasMinMax && !$hasRate) {
        throw new Exception("Either 'rate' or both 'minRate' and 'maxRate' must be provided.");
    }

    // Validate council value
    $validCouncils = ["dbkl", "mbpj", "mbsa", "mpsj", "mpkj", "mpaj", "mbpp_penang", "mbsp_penang", "mbjb_johor_council", "melaka_council", "ipoh_council", "sabah_council", "sarawak_council"];
    if (!in_array($data["council"], $validCouncils)) {
        throw new Exception("Invalid council. Must be one of: " . implode(", ", $validCouncils));
    }

    // Validate property type
    $validPropertyTypes = ["residential", "commercial", "industrial", "agricultural", "mixed_use", "vacant"];
    if (!in_array($data["propertyType"], $validPropertyTypes)) {
        throw new Exception("Invalid property type. Must be one of: " . implode(", ", $validPropertyTypes));
    }

    // Prepare update data
    $updateData = [
        "council" => $data["council"],
        "propertyType" => $data["propertyType"],
        "description" => isset($data["description"]) ? trim($data["description"]) : "",
        "updatedAt" => new MongoDB\BSON\UTCDateTime()
    ];

    // Handle rate fields
    if ($hasMinMax) {
        $minRate = floatval($data["minRate"]);
        $maxRate = floatval($data["maxRate"]);
        
        if (!is_numeric($data["minRate"]) || $minRate < 0 || $minRate > 100) {
            throw new Exception("Minimum rate must be a number between 0 and 100.");
        }
        if (!is_numeric($data["maxRate"]) || $maxRate < 0 || $maxRate > 100) {
            throw new Exception("Maximum rate must be a number between 0 and 100.");
        }
        if ($minRate > $maxRate) {
            throw new Exception("Minimum rate cannot be greater than maximum rate.");
        }
        
        $updateData["minRate"] = $minRate;
        $updateData["maxRate"] = $maxRate;
        $updateData["rate"] = $minRate; 
    } else {
        $rate = floatval($data["rate"]);
        if (!is_numeric($data["rate"]) || $rate < 0 || $rate > 100) {
            throw new Exception("Rate must be a number between 0 and 100.");
        }
        $updateData["rate"] = $rate;
        $updateData["minRate"] = $rate; 
        $updateData["maxRate"] = $rate;
    }

    // Update document
    $collection = $db->assessmentTaxRates;
    $updateResult = $collection->updateOne(
        ['_id' => new MongoDB\BSON\ObjectId($id)],
        ['$set' => $updateData]
    );

    if ($updateResult->getMatchedCount() === 0) {
        throw new Exception("Assessment tax rate not found.");
    }

    $json = json_encode([
        "success" => true,
        "message" => "Assessment tax rate updated successfully."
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

