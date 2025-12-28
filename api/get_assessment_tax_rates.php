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
        $assessmentTaxRatesCollection = $db->assessmentTaxRates;
    } catch (Exception $collError) {
        throw new Exception("Failed to access assessmentTaxRates collection: " . $collError->getMessage());
    }
    
    try {
        $results = $assessmentTaxRatesCollection->find([], ['sort' => ['council' => 1, 'propertyType' => 1]]);
        $assessmentTaxRates = [];
        
        foreach ($results as $doc) {
            $assessmentTaxRates[] = [
                '_id' => (string)$doc['_id'],
                'council' => $doc['council'] ?? null,
                'propertyType' => $doc['propertyType'] ?? null,
                'rate' => $doc['rate'] ?? 0,
                'minRate' => $doc['minRate'] ?? $doc['rate'] ?? 0,
                'maxRate' => $doc['maxRate'] ?? $doc['rate'] ?? 0,
                'description' => $doc['description'] ?? ''
            ];
        }
        
        ob_end_clean();
        echo json_encode($assessmentTaxRates);
    } catch (Exception $queryError) {
        error_log("Query error in get_assessment_tax_rates.php: " . $queryError->getMessage());
        ob_end_clean();
        echo json_encode([]);
    }
    
} catch (Exception $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    error_log("get_assessment_tax_rates.php Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    echo json_encode([
        "error" => "Failed to fetch assessment tax rates",
        "details" => $e->getMessage(),
        "file" => basename($e->getFile()),
        "line" => $e->getLine()
    ]);
    exit;
} catch (Error $e) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    error_log("get_assessment_tax_rates.php PHP Error: " . $e->getMessage());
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

