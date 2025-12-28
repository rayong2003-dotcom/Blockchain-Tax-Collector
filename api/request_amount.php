<?php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ob_start();

header('Content-Type: application/json');
require '../component/require.php';
require '../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['id']) || !isset($data['taxType']) || !isset($data['amount'])) {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit;
}

$recordId = $data['id'];
$taxType = $data['taxType']; // 'income', 'land', 'assessment', 'road'
$amount = floatval($data['amount']);
$email = trim($data['email'] ?? '');
$remarks = trim($data['remarks'] ?? '');
$staffId = $_SESSION['user_id'] ?? 'SYSTEM';
$staffName = $_SESSION['user_name'] ?? 'System';

// Validate email
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Valid email is required']);
    exit;
}

// Validate amount
if ($amount <= 0) {
    ob_clean();
    echo json_encode(['success' => false, 'message' => 'Amount must be greater than 0']);
    exit;
}

try {
    // Determine collection based on tax type
    $collectionName = '';
    switch ($taxType) {
        case 'income':
            $collectionName = 'efilings';
            break;
        case 'land':
            $collectionName = 'landTax';
            break;
        case 'assessment':
            $collectionName = 'assessment_tax';
            break;
        case 'road':
            $collectionName = 'roadTax';
            break;
        default:
            throw new Exception('Invalid tax type');
    }
    
    $collection = $db->$collectionName;
    
    // Find the record
    $query = null;
    $record = null;
    
    if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
        try {
            $query = ['_id' => new MongoDB\BSON\ObjectId($recordId)];
            $record = $collection->findOne($query);
        } catch (Exception $e) {
            // Continue to try other methods
        }
    }
    
    if (!$record) {
        // Try by various ID fields
        $idFields = ['filingId', 'efilingId', 'id', 'propertyId', 'carId', 'title_number', 'titleNumber'];
        foreach ($idFields as $field) {
            $record = $collection->findOne([$field => $recordId]);
            if ($record) break;
        }
    }
    
    if (!$record) {
        error_log("Request Amount API: Record not found. ID searched: " . $recordId);
        ob_clean();
        echo json_encode([
            'success' => false, 
            'message' => 'Record not found. Please check the record ID.'
        ]);
        exit;
    }
    
    // Get the actual _id from the found record
    $actualId = $record['_id'];
    
    // Get taxpayer information for email
    $taxpayerName = $record['name'] ?? 
                   ($record['taxpayer'] && is_array($record['taxpayer']) ? ($record['taxpayer']['name'] ?? $record['taxpayer']['fullName'] ?? '') : '') ??
                   $record['propertyOwner'] ?? 
                   $record['owner_name'] ?? 
                   'Taxpayer';
    
    $taxpayerEmail = $email; // Use the provided email
    
    // Update the record with request amount information
    $updateResult = $collection->updateOne(
        ['_id' => $actualId],
        [
            '$set' => [
                'status' => 'request_amount',
                'requestAmount' => $amount,
                'requestRemarks' => $remarks,
                'requestEmail' => $email,
                'requestStaffId' => $staffId,
                'requestStaffName' => $staffName,
                'requestedAt' => new MongoDB\BSON\UTCDateTime(),
                'updatedAt' => new MongoDB\BSON\UTCDateTime()
            ],
            '$push' => [
                'audit' => [
                    'event' => 'AMOUNT_REQUESTED',
                    'amount' => $amount,
                    'email' => $email,
                    'remarks' => $remarks,
                    'by' => $staffId,
                    'byName' => $staffName,
                    'at' => new MongoDB\BSON\UTCDateTime()
                ]
            ]
        ]
    );
    
    if ($updateResult->getModifiedCount() > 0 || $updateResult->getMatchedCount() > 0) {
        // Send email
        $emailSent = sendRequestAmountEmail($email, $taxpayerName, $amount, $remarks, $taxType, $staffName);
        
        ob_clean();
        echo json_encode([
            'success' => true, 
            'message' => 'Request amount saved successfully' . ($emailSent ? ' and email sent' : ' (email sending failed)')
        ]);
    } else {
        ob_clean();
        echo json_encode([
            'success' => false, 
            'message' => 'Record found but not updated. Matched: ' . $updateResult->getMatchedCount()
        ]);
    }
    
} catch (Exception $e) {
    error_log("Request Amount API Error: " . $e->getMessage());
    ob_clean();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

ob_end_flush();

function sendRequestAmountEmail($email, $taxpayerName, $amount, $remarks, $taxType, $staffName) {
    $mail = new PHPMailer(true);
    
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'dkknight2900@gmail.com';
        $mail->Password = 'bzdvtuaiqdauuusz';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        
        $mail->setFrom('noreply@taxcollector.com', 'Tax Collector System');
        $mail->addAddress($email, $taxpayerName);
        $mail->addReplyTo('support@taxcollector.com', 'Tax Collector Support');
        
        $taxTypeDisplay = ucfirst($taxType) . ' Tax';
        
        $mail->isHTML(true);
        $mail->Subject = "Amount Request - {$taxTypeDisplay}";
        $mail->Body = "
            <html>
            <head>
                <style>
                    body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                    .header { background: #3451D1; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
                    .content { background: #f9f9f9; padding: 20px; border-radius: 0 0 8px 8px; }
                    .info-box { background: white; padding: 15px; margin: 15px 0; border-radius: 5px; border-left: 4px solid #3451D1; }
                    .amount { font-size: 24px; font-weight: bold; color: #10b981; }
                    .footer { margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd; font-size: 12px; color: #666; }
                </style>
            </head>
            <body>
                <div class='container'>
                    <div class='header'>
                        <h2>Amount Request - {$taxTypeDisplay}</h2>
                    </div>
                    <div class='content'>
                        <p>Dear {$taxpayerName},</p>
                        <p>We have received a request for the following amount regarding your {$taxTypeDisplay} filing:</p>
                        
                        <div class='info-box'>
                            <p><strong>Requested Amount:</strong></p>
                            <p class='amount'>RM " . number_format($amount, 2) . "</p>
                        </div>
                        
                        " . (!empty($remarks) ? "<div class='info-box'><p><strong>Remarks:</strong></p><p>{$remarks}</p></div>" : "") . "
                        
                        <div class='info-box'>
                            <p><strong>Requested By:</strong> {$staffName}</p>
                            <p><strong>Date:</strong> " . date('Y-m-d H:i:s') . "</p>
                        </div>
                        
                        <p>Please review this request and contact us if you have any questions.</p>
                        
                        <div class='footer'>
                            <p>This is an automated email from the Tax Collector System.</p>
                            <p>If you have any questions, please contact our support team.</p>
                        </div>
                    </div>
                </div>
            </body>
            </html>
        ";
        
        $mail->AltBody = "Amount Request - {$taxTypeDisplay}\n\nDear {$taxpayerName},\n\nWe have received a request for RM " . number_format($amount, 2) . " regarding your {$taxTypeDisplay} filing.\n\n" . (!empty($remarks) ? "Remarks: {$remarks}\n\n" : "") . "Requested By: {$staffName}\nDate: " . date('Y-m-d H:i:s') . "\n\nPlease review this request and contact us if you have any questions.";
        
        return $mail->send();
    } catch (Exception $e) {
        error_log("Email sending failed: " . $mail->ErrorInfo);
        return false;
    }
}
?>

