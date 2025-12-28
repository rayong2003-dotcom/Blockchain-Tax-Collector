<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
ob_start();
require '../config/database.php';
$output = ob_get_clean();
if ($output && trim($output) !== '') {
    error_log("Database output captured in delete_land_tax.php: " . $output);
}
ob_start();
header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }
    $rateId = $_GET['id'] ?? null;
    if (!$rateId) {
        throw new Exception("Land tax rate ID is required.");
    }
    $landTaxRatesCollection = $db->landTaxRates;
    $result = $landTaxRatesCollection->deleteOne(['_id' => new MongoDB\BSON\ObjectId($rateId)]);
    if ($result->getDeletedCount() === 0) {
        throw new Exception("Land tax rate not found.");
    }
    ob_end_clean();
    http_response_code(200);
    echo json_encode(['success' => true, 'message' => 'Land tax rate deleted successfully']);
} catch (Exception $e) {
    while (ob_get_level()) { ob_end_clean(); }
    error_log("delete_land_tax.php Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Failed to delete land tax rate", "details" => $e->getMessage()]);
    exit;
} catch (Error $e) {
    while (ob_get_level()) { ob_end_clean(); }
    error_log("delete_land_tax.php PHP Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "PHP Error", "details" => $e->getMessage()]);
    exit;
}
?>

