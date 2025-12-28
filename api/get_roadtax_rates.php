<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

ob_start();

try {
    ob_start();
    
    require '../config/database.php';
    
    $dbOutput = ob_get_clean();
    if ($dbOutput && trim($dbOutput) !== '') {
        error_log("Database.php output detected: " . $dbOutput);
        throw new Exception("Database connection failed. Check server logs for details.");
    }
    
    ob_start();
    
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    
    if (!isset($db)) {
        throw new Exception("Database connection variable '\$db' is not set. Check database.php configuration.");
    }
    
    try {
        $roadTaxRatesCollection = $db->roadTaxRates;
    } catch (Exception $collError) {
        throw new Exception("Failed to access roadTaxRates collection: " . $collError->getMessage());
    }
    
    $normalizeValue = function($value) {
        if (is_object($value)) {
            $className = get_class($value);
            if (strpos($className, 'Int64') !== false || strpos($className, 'Int32') !== false) {
                return (int)(string)$value;
            }
            if (strpos($className, 'Decimal128') !== false) {
                return (float)(string)$value;
            }
        }
        return $value;
    };
    
    $region = isset($_GET['region']) && $_GET['region'] !== '' ? $_GET['region'] : null;
    $year = isset($_GET['year']) && $_GET['year'] !== '' ? $_GET['year'] : null;
    $ownershipType = isset($_GET['ownershipType']) && $_GET['ownershipType'] !== '' ? $_GET['ownershipType'] : null;
    
    $filter = [];
    
    // Handle region filter - "sabah" should include both "sabah" and "sarawak"
    // since the UI shows "Sabah and Sarawak" as one option
    if ($region !== null) {
        if (strtolower($region) === 'sabah') {
            $filter['region'] = ['$in' => ['sabah', 'sarawak']];
        } else {
            $filter['region'] = $region;
        }
    }
    
    // Handle year filter - try both int and string formats
    // MongoDB can handle $or at top level along with other conditions
    if ($year !== null) {
        $filter['$or'] = [
            ['year' => (int)$year],
            ['year' => (string)$year]
        ];
    }
    if ($ownershipType !== null) {
        $filter['ownershipType'] = $ownershipType;
    }
    
    $results = $roadTaxRatesCollection->find($filter, ['sort' => ['minCC' => 1]]);
    $roadTaxRates = [];
    
    foreach ($results as $doc) {
        $roadTaxRates[] = [
            '_id' => (string)$doc['_id'],
            'id' => (string)$doc['_id'],
            'year' => $normalizeValue($doc['year'] ?? null),
            'region' => $normalizeValue($doc['region'] ?? null),
            'ownershipType' => $normalizeValue($doc['ownershipType'] ?? 'private'),
            'minCC' => $normalizeValue($doc['minCC'] ?? 0),
            'maxCC' => isset($doc['maxCC']) && $doc['maxCC'] !== null ? $normalizeValue($doc['maxCC']) : null,
            'baseFee' => $normalizeValue($doc['baseFee'] ?? 0),
            'extraPerCC' => $normalizeValue($doc['extraPerCC'] ?? 0)
        ];
    }
    
    ob_end_clean();
    echo json_encode($roadTaxRates);
    
} catch (Exception $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    error_log("get_roadtax_rates.php Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    
    echo json_encode([
        "error" => "Failed to fetch road tax rates",
        "details" => $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ]);
    exit;
    
} catch (Error $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    
    error_log("get_roadtax_rates.php PHP Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    
    echo json_encode([
        "error" => "PHP Error",
        "details" => $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ]);
    exit;
}
?>
