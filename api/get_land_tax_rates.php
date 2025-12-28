<?php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

ob_start();
try {
    require '../config/database.php';
    $dbOutput = ob_get_clean();
    if ($dbOutput && trim($dbOutput) !== '') {
        error_log("Database.php output detected: " . $dbOutput);
        throw new Exception("Database connection failed. Check server logs for details.");
    }
    
    if (!headers_sent()) {
        header('Content-Type: application/json');
    }
    
    if (!isset($db)) {
        throw new Exception("Database connection variable '\$db' is not set. Check database.php configuration.");
    }
    
    try {
        $landTaxRatesCollection = $db->landTaxRates;
    } catch (Exception $collError) {
        throw new Exception("Failed to access landTaxRates collection: " . $collError->getMessage());
    }
    
    try {
        $results = $landTaxRatesCollection->find([], ['sort' => ['state' => 1, 'category' => 1]]);
        $landTaxRates = [];
        
        foreach ($results as $doc) {
            $landTaxRates[] = [
                '_id' => (string)$doc['_id'],
                'state' => $doc['state'] ?? null,
                'category' => $doc['category'] ?? null,
                'rate' => $doc['rate'] ?? 0,
                'unit' => $doc['unit'] ?? null
            ];
        }
        
        ob_end_clean();
        echo json_encode($landTaxRates);
    } catch (Exception $queryError) {
        error_log("Query error in get_land_tax_rates.php: " . $queryError->getMessage());
        ob_end_clean();
        echo json_encode([]);
    }
    
} catch (Exception $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    error_log("get_land_tax_rates.php Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    echo json_encode([
        "error" => "Failed to fetch land tax rates",
        "details" => $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ]);
    exit;
} catch (Error $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    error_log("get_land_tax_rates.php PHP Error: " . $e->getMessage());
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

