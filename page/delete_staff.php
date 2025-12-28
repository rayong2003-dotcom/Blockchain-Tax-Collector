<?php
require_once __DIR__ . '/../vendor/autoload.php';
require '../config/database.php';
use MongoDB\BSON\ObjectId;

header('Content-Type: application/json');

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $collection = $db->staff;
    $staffId = $_POST['staffId'] ?? null;

    if (empty($staffId)) {
        throw new Exception("Missing staff ID.");
    }

    // ✅ Convert to ObjectId
    $filter = ['_id' => new ObjectId($staffId)];
    $deleteResult = $collection->deleteOne($filter);

    if ($deleteResult->getDeletedCount() > 0) {
        echo json_encode([
            'success' => true,
            'message' => "Staff '{$staffId}' deleted successfully."
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => "No staff found with ID '{$staffId}'."
        ]);
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
