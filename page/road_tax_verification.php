<?php
require '../component/require.php';
require '../config/database.php';

// Get record ID from URL
$recordId = $_GET['id'] ?? null;

if (!$recordId) {
    header('Location: road_tax.php');
    exit;
}

// Retrieve single road tax record
$roadTaxRecord = null;
try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $collection = $db->roadTax;
    $usersCollection = $db->users;
    
    // Try to find by _id first (if it's an ObjectId string)
    try {
        if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
            $record = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } else {
            $record = $collection->findOne(['_id' => $recordId]);
        }
    } catch (Exception $e) {
        $record = null;
    }
    
    // If not found by _id, try by id field
    if (!$record) {
        $record = $collection->findOne(['id' => $recordId]);
    }
    
    // If still not found, try by taxpayerId
    if (!$record) {
        $record = $collection->findOne(['taxpayerId' => $recordId]);
    }
    
    if (!$record) {
        error_log("Road tax record not found with ID: " . $recordId);
        header('Location: road_tax.php?error=notfound');
        exit;
    }

    // Normalize the record
    function normalizeValue($value) {
        if ($value instanceof MongoDB\BSON\ObjectId) {
            return (string)$value;
        }
        if ($value instanceof MongoDB\BSON\UTCDateTime) {
            $milliseconds = (int)(string)$value;
            $seconds = floor($milliseconds / 1000);
            return date('Y-m-d', $seconds);
        }
        // Handle MongoDB int32 and int64 types
        if (is_object($value)) {
            $className = get_class($value);
            if (strpos($className, 'Int64') !== false || strpos($className, 'Int32') !== false) {
                return (int)(string)$value;
            }
            if (strpos($className, 'Decimal128') !== false) {
                return (float)(string)$value;
            }
        }
        if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
            return iterator_to_array($value);
        }
        if (is_array($value)) {
            return array_map('normalizeValue', $value);
        }
        return $value;
    }

    $roadTaxRecord = [];
    foreach ($record as $key => $value) {
        $roadTaxRecord[$key] = normalizeValue($value);
    }

    // Join user data to get name from users table using userId
    $userData = null;
    $userId = $roadTaxRecord['userId'] ?? null;
    
    if ($userId) {
        try {
            $userDoc = null;
            
            // Try to find by userId (could be ObjectId or string)
            if ($userId) {
                $cleanUserId = preg_replace('/[-\s]/', '', (string)$userId);
                
                // Try by _id as ObjectId
                if (preg_match('/^[a-f0-9]{24}$/i', $cleanUserId)) {
                    try {
                        $userDoc = $usersCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($cleanUserId)]);
                    } catch (Exception $e) {
                        // If ObjectId creation fails, try as string
                        $userDoc = $usersCollection->findOne(['_id' => $cleanUserId]);
                    }
                }
                
                // Try alternative lookups if not found
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userId' => $userId]);
            }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userId' => $cleanUserId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userTaxId' => $userId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userTaxId' => $cleanUserId]);
                }
            }
            
            if ($userDoc) {
                $userName = $userDoc['userName'] ?? $userDoc['name'] ?? $userDoc['fullName'] ?? '';
                
                // If still no name, search for any field containing 'name'
                if (empty($userName)) {
                    foreach ($userDoc as $key => $value) {
                        if (stripos($key, 'name') !== false && is_string($value) && !empty($value)) {
                            $userName = $value;
                            break;
                        }
                    }
                }
                
                $userData = [
                    'name' => $userName ?: 'Unknown',
                    'email' => $userDoc['userEmail'] ?? $userDoc['email'] ?? '',
                    'phone' => $userDoc['userPhone'] ?? $userDoc['phone'] ?? '',
                    'address' => $userDoc['userAddress'] ?? $userDoc['address'] ?? '',
                    'userIC' => $userDoc['userIC'] ?? $userDoc['ic'] ?? '',
                    'userTaxId' => $userDoc['userTaxId'] ?? $userDoc['taxIdentificationNumber'] ?? ''
                ];
            }
        } catch (Exception $e) {
            error_log("Error fetching user data: " . $e->getMessage());
        }
    }
    
    if ($userData && !empty($userData['name'])) {
        $roadTaxRecord['name'] = $userData['name'];
        if (!empty($userData['email'])) {
            $roadTaxRecord['email'] = $userData['email'];
        }
        if (!empty($userData['phone'])) {
            $roadTaxRecord['phone'] = $userData['phone'];
        }
        if (!empty($userData['address'])) {
            $roadTaxRecord['address'] = $userData['address'];
        }
    }

} catch (Exception $e) {
    error_log("Error fetching road tax record: " . $e->getMessage());
    header('Location: road_tax.php?error=fetch');
    exit;
}

// function detectRoadTaxRefund($db, $record)
// {
//     $regionRaw = strtolower(trim($record['region'] ?? ''));
//     $ownershipRaw = strtolower(trim($record['ownership'] ?? ''));
//     $paid = floatval($record['amount'] ?? 0);

//     // Helper to safely convert various number formats from MongoDB
//     $toNumber = function($value) {
//         if (is_object($value)) {
//             // Handle MongoDB Int32/Int64/Decimal128 objects
//             if (method_exists($value, '__toString')) {
//                 return (string)$value;
//             }
//         }
//         return $value;
//     };

//     $cc = floatval($toNumber($record['cc'] ?? 0));

  
//     $isPrivate = false;
//     if (in_array($ownershipRaw, ['persendirian', 'private', 'individual', 'p', 'pribadi'])) {
//         $isPrivate = true;
//     }

//     $region = 'peninsular'; 
//     if (strpos($regionRaw, 'sabah') !== false) $region = 'sabah';
//     elseif (strpos($regionRaw, 'sabah_sarawak') !== false) $region = 'sabah_sarawak';
//     elseif (strpos($regionRaw, 'sarawak') !== false) $region = 'sarawak';
//     elseif (strpos($regionRaw, 'labuan') !== false) $region = 'labuan';
//     elseif (strpos($regionRaw, 'langkawi') !== false) $region = 'langkawi';

//     $year = null;
//     if (!empty($record['effectiveStart'])) {
//         try {
//             $year = intval(date('Y', strtotime(str_replace('/', '-', $record['effectiveStart']))));
//         } catch (Exception $e) { $year = null; }
//     }

//     if (!$cc || !$year) {
//         return ["status" => "UNKNOWN", "reason" => "Missing CC ($cc) or Year ($year)"];
//     }

//     if ($isPrivate) {
//         $ownershipQuery = [
//             '$in' => [
//                 new \MongoDB\BSON\Regex('^private', 'i'),      
//                 new \MongoDB\BSON\Regex('^persendirian', 'i'), 
//                 new \MongoDB\BSON\Regex('^individual', 'i')    
//             ]
//         ];
//     } else {
//         $ownershipQuery = [
//             '$in' => [
//                 new \MongoDB\BSON\Regex('^company', 'i'),
//                 new \MongoDB\BSON\Regex('^syarikat', 'i'),
//                 new \MongoDB\BSON\Regex('^corporate', 'i'),
//                 new \MongoDB\BSON\Regex('^commercial', 'i')
//             ]
//         ];
//     }

//     $query = [
//         'region' => new \MongoDB\BSON\Regex($region, "i"), 
//         'ownershipType' => $ownershipQuery, 
//         'year' => $year,
//         'minCC' => ['$lte' => $cc],
//         '$or' => [
//             ['maxCC' => ['$gte' => $cc]],
//             ['maxCC' => null]
//         ]
//     ];

//     $rateDoc = $db->roadTaxRates->findOne($query, ['sort' => ['minCC' => -1]]);

//     if (!$rateDoc) {
//         unset($query['year']);
//         $rateDoc = $db->roadTaxRates->findOne($query, ['sort' => ['minCC' => -1]]);
//     }

//     if (!$rateDoc) {
//         return ["status" => "NO_RATE_FOUND", "reason" => "No rate found for $region / $ownershipRaw ($cc cc)"];
//     }

//     $minCC = floatval($toNumber($rateDoc['minCC']));
//     $baseFee = floatval($toNumber($rateDoc['baseFee']));
//     $extraPerCC = floatval($toNumber($rateDoc['extraPerCC']));

  
//     $annualRate = $baseFee;

//     if ($extraPerCC > 0 && $cc > $minCC) {
        
//         $calculationFloor = $minCC - 1; 
//         $annualRate = $baseFee + (($cc - $calculationFloor) * $extraPerCC);
//     }

//     $annualRate = round($annualRate, 2);
//     $sixMonthRate = round($annualRate / 2, 2);
    
//     $epsilon = 0.50; 

//     if (abs($paid - $annualRate) <= $epsilon) 
//         return ["status" => "SETTLED", "requiredAmount" => $annualRate, "paidAmount" => $paid, "message" => "Valid 1 Year Payment"];
    
//     if (abs($paid - $sixMonthRate) <= $epsilon) 
//         return ["status" => "SETTLED", "requiredAmount" => $sixMonthRate, "paidAmount" => $paid, "message" => "Valid 6 Month Payment"];
    
//     $targetRate = ($paid < ($annualRate * 0.75)) ? $sixMonthRate : $annualRate;
//     $diff = $paid - $targetRate;

//     if ($diff > $epsilon) {
//         return [
//             "status" => "REFUND_REQUIRED",
//             "requiredAmount" => $targetRate,
//             "paidAmount" => $paid,
//             "refundAmount" => round($diff, 2),
//             "message" => "Refund Required."
//         ];
//     } else {
//         return [
//             "status" => "UNDERPAID",
//             "requiredAmount" => $targetRate,
//             "paidAmount" => $paid,
//             "amountDue" => round(abs($diff), 2),
//             "message" => "Insufficient Payment."
//         ];
//     }
// }
// function detectRoadTaxRefund($db, $record)
// {
//     $regionRaw = strtolower(trim($record['region'] ?? ''));
//     $ownershipRaw = strtolower(trim($record['ownership'] ?? ''));
    
    
//     $assessedAmount = floatval($record['assessedAmount'] ?? $record['assessedFee'] ?? $record['roadTaxRate'] ?? 0);
//     $unpaidAmount = floatval($record['roadTax'] ?? 0);
//     $paidAmount = floatval($record['amount'] ?? $record['paidAmount'] ?? 0);
    
  
//     if ($assessedAmount > 0 && $unpaidAmount > 0) {
//         $paid = $assessedAmount - $unpaidAmount;
//     } else {
//         $paid = $paidAmount;
//     }
    
   
//     if ($paid <= 0 && $unpaidAmount > 0) {
        
//     }

//     $toNumber = function($value) {
//         if (is_object($value)) {
//             if (method_exists($value, '__toString')) {
//                 return (string)$value;
//             }
//         }
//         return $value;
//     };

//     $cc = floatval($toNumber($record['cc'] ?? 0));

//     $isPrivate = false;
//     if (in_array($ownershipRaw, ['persendirian', 'private', 'individual', 'p', 'pribadi'])) {
//         $isPrivate = true;
//     }

//     $region = 'peninsular'; 
//     if (strpos($regionRaw, 'sabah') !== false) $region = 'sabah';
//     elseif (strpos($regionRaw, 'sarawak') !== false) $region = 'sarawak'; // Order matters: check specific first
//     elseif (strpos($regionRaw, 'labuan') !== false) $region = 'labuan';
//     elseif (strpos($regionRaw, 'langkawi') !== false) $region = 'langkawi';

//     $year = null;
//     $dateString = $record['createdAt'] ?? null;

//     if (!empty($dateString)) {
//         try {
//             if (is_object($dateString) && method_exists($dateString, 'toDateTime')) {
//                 $year = intval($dateString->toDateTime()->format('Y'));
//             } else {
//                 $timestamp = strtotime(str_replace('/', '-', $dateString));
//                 if ($timestamp) {
//                     $year = intval(date('Y', $timestamp));
//                 }
//             }
//         } catch (Exception $e) { $year = null; }
//     }
    
//     if (!$year) {
//         $year = intval(date('Y')); 
//     }

//     if (!$cc) {
//         return ["status" => "UNKNOWN", "reason" => "Missing CC ($cc)"];
//     }

//     if ($isPrivate) {
//         $ownershipQuery = [
//             '$in' => [
//                 new \MongoDB\BSON\Regex('^private', 'i'),      
//                 new \MongoDB\BSON\Regex('^persendirian', 'i'), 
//                 new \MongoDB\BSON\Regex('^individual', 'i')    
//             ]
//         ];
//     } else {
//         $ownershipQuery = [
//             '$in' => [
//                 new \MongoDB\BSON\Regex('^company', 'i'),
//                 new \MongoDB\BSON\Regex('^syarikat', 'i'),
//                 new \MongoDB\BSON\Regex('^corporate', 'i'),
//                 new \MongoDB\BSON\Regex('^commercial', 'i')
//             ]
//         ];
//     }

//     $query = [
//         'region' => new \MongoDB\BSON\Regex($region, "i"), 
//         'ownershipType' => $ownershipQuery, 
//         'year' => $year,
//         'minCC' => ['$lte' => $cc],
//         '$or' => [
//             ['maxCC' => ['$gte' => $cc]],
//             ['maxCC' => null]
//         ]
//     ];

//     $rateDoc = $db->roadTaxRates->findOne($query, ['sort' => ['minCC' => -1]]);

//     if (!$rateDoc) {
//         unset($query['year']);
//         $rateDoc = $db->roadTaxRates->findOne($query, ['sort' => ['minCC' => -1]]);
//     }

//     if (!$rateDoc) {
//         return ["status" => "NO_RATE_FOUND", "reason" => "No rate found for $region / $ownershipRaw ($cc cc)"];
//     }

//     $minCC = floatval($toNumber($rateDoc['minCC']));
//     $baseFee = floatval($toNumber($rateDoc['baseFee']));
//     $extraPerCC = floatval($toNumber($rateDoc['extraPerCC']));

//     $annualRate = $baseFee;

//     if ($extraPerCC > 0 && $cc > $minCC) {

//         $calculationFloor = $minCC - 1; 
//         $annualRate = $baseFee + (($cc - $calculationFloor) * $extraPerCC);
//     }

//     $annualRate = round($annualRate, 2);
//     $sixMonthRate = round($annualRate / 2, 2);
    
//     if ($paid <= 0 && $unpaidAmount > 0) {

//         $assessedAmount = $annualRate; 
//         $paid = max(0, $assessedAmount - $unpaidAmount);
//     }
    
//     $epsilon = 0.50; 

//     if (abs($paid - $annualRate) <= $epsilon) 
//         return ["status" => "SETTLED", "requiredAmount" => $annualRate, "paidAmount" => $paid, "message" => "Valid 1 Year Payment"];
    
//     if (abs($paid - $sixMonthRate) <= $epsilon) 
//         return ["status" => "SETTLED", "requiredAmount" => $sixMonthRate, "paidAmount" => $paid, "message" => "Valid 6 Month Payment"];
    
//     $targetRate = ($paid < ($annualRate * 0.75)) ? $sixMonthRate : $annualRate;
//     $diff = $paid - $targetRate;

//     if ($diff > $epsilon) {
//         return [
//             "status" => "REFUND_REQUIRED",
//             "requiredAmount" => $targetRate,
//             "paidAmount" => $paid,
//             "refundAmount" => round($diff, 2),
//             "message" => "Refund Required."
//         ];
//     } else {
//         return [
//             "status" => "UNDERPAID",
//             "requiredAmount" => $targetRate,
//             "paidAmount" => $paid,
//             "amountDue" => round(abs($diff), 2),
//             "message" => "Insufficient Payment."
//         ];
//     }
// }

$rtValue = function($key, $default = '-') use ($roadTaxRecord) {
    return htmlspecialchars($roadTaxRecord[$key] ?? $default, ENT_QUOTES, 'UTF-8');
};

$rtCurrency = function($amount) {
    return 'RM ' . number_format((float)$amount, 2);
};

$rtDate = function($dateStr) {
    if (!$dateStr || $dateStr === '-') return '-';
    try {
        $date = new DateTime($dateStr);
        return $date->format('d M Y');
    } catch (Exception $e) {
        return $dateStr;
    }
};

// Extract nested data
$vehicle = $roadTaxRecord['vehicle'][0] ?? $roadTaxRecord['vehicle'] ?? [];
$roadtax = $roadTaxRecord['roadtax'][0] ?? $roadTaxRecord['roadtax'] ?? [];
$status = strtolower($roadTaxRecord['status'] ?? 'pending');

$refundDetectionData = [
    'region' => $roadtax['region'] ?? $roadTaxRecord['region'] ?? '',
    'ownership' => $roadTaxRecord['ownership'] ?? '',
    'cc' => $roadTaxRecord['cc'] ?? 0,
    'amount' => $roadtax['amount'] ?? $roadTaxRecord['amount'] ?? 0, // paid amount
    'roadTax' => $roadtax['roadTax'] ?? $roadTaxRecord['roadTax'] ?? 0, // unpaid amount
    'assessedAmount' => $roadtax['assessedAmount'] ?? $roadTaxRecord['assessedAmount'] ?? $roadtax['assessedFee'] ?? $roadTaxRecord['assessedFee'] ?? 0,
    'effectiveStart' => $roadtax['effectiveStart'] ?? $roadTaxRecord['effectiveStart'] ?? ''
];

// $refundResult = detectRoadTaxRefund($db, $refundDetectionData);

$statusBadges = [
    'pending' => '<span class="status-badge pending">PENDING</span>',
    'assigned' => '<span class="status-badge assigned">ASSIGNED</span>',
    'needs-info' => '<span class="status-badge needs-info">NEEDS INFO</span>',
    'approved' => '<span class="status-badge approved">APPROVED</span>',
    'rejected' => '<span class="status-badge rejected">REJECTED</span>',
    'complete' => '<span class="status-badge complete">COMPLETE</span>'
];
$statusBadge = $statusBadges[$status] ?? $statusBadges['pending'];

// Get vehicle plate for title - use plateNumber instead of plate
$vehiclePlate = $roadTaxRecord['plateNumber'] ?? $vehicle['plateNumber'] ?? $vehicle['plate'] ?? 'N/A';
$taxpayerName = $roadTaxRecord['name'] ?? 'Unknown';

// Get make and model to display together
$make = $roadTaxRecord['make'] ?? '';
$model = $roadTaxRecord['model'] ?? '';
$makeModel = trim(($make ? $make . ' ' : '') . ($model ? $model : ''));
if (empty($makeModel)) {
    $makeModel = $vehicle['makeModel'] ?? $vehicle['model'] ?? 'N/A';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Road Tax Verification — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/road_tax.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="dashboard-container">
        <?php include '../reuse/sidebarPage.php'; ?>

        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <a href="tax_management.php" class="breadcrumb-link">Tax Management</a><i class="fas fa-chevron-right"></i>
                        <a href="road_tax.php" class="breadcrumb-link">Road Tax</a><i class="fas fa-chevron-right"></i>
                        <span>Verification</span>
                    </div>
                </div>
                <div class="header-right">
                    <div class="user-profile" id="userProfile">
                        <img id="headerProfileAvatar" class="user-avatar" alt="Profile Picture" />
                        <i class="fas fa-chevron-down dropdown-icon"></i>
                        <div class="user-dropdown" id="userDropdown">
                            <a href="profile.php" class="dropdown-item">
                                <i class="fas fa-user"></i>
                                <span>Profile</span>
                            </a>
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-item logout-item" id="logoutBtn">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="road-tax-container" style="padding: 24px; margin-top: 20px;">
                <div class="back-section" style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <a href="road_tax.php" class="back-button" style="margin-bottom: 16px; display: inline-block;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Road Tax List
                    </a>
                    <div class="record-header" style="display: flex; justify-content: space-between; align-items: center; margin-top: 0;">
                        <h2 style="font-size: 24px; font-weight: 600; color: #1f2937; margin: 0;">Road Tax Record - <?php echo htmlspecialchars($vehiclePlate, ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars($taxpayerName, ENT_QUOTES, 'UTF-8'); ?>)</h2>
                        <div class="record-status">
                            <?php echo $statusBadge; ?>
                        </div>
                    </div>
                </div>

                <div class="record-info-section" style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <div class="info-card">
                        <h3>Taxpayer Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Taxpayer ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($userData['userTaxId'] ?? $roadTaxRecord['userId'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">IC Number:</span>
                                <span class="info-value"><?php echo htmlspecialchars($userData['userIC'] ?? $roadTaxRecord['icNumber'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Name:</span>
                                <span class="info-value"><?php echo htmlspecialchars($taxpayerName, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php if (!empty($roadTaxRecord['address'])): ?>
                            <div class="info-item">
                                <span class="info-label">Address:</span>
                                <span class="info-value"><?php echo $rtValue('address'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['phone'])): ?>
                            <div class="info-item">
                                <span class="info-label">Phone:</span>
                                <span class="info-value"><?php echo $rtValue('phone'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['email'])): ?>
                            <div class="info-item">
                                <span class="info-label">Email:</span>
                                <span class="info-value"><?php echo $rtValue('email'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3>Vehicle Details</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Plate Number:</span>
                                <span class="info-value"><?php echo htmlspecialchars($vehiclePlate, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Make & Model:</span>
                                <span class="info-value"><?php echo htmlspecialchars($makeModel, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php if (!empty($roadTaxRecord['manufacture'])): ?>
                            <div class="info-item">
                                <span class="info-label">Manufacture Year:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['manufacture'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['transmission'])): ?>
                            <div class="info-item">
                                <span class="info-label">Transmission:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['transmission'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['variant'])): ?>
                            <div class="info-item">
                                <span class="info-label">Variant:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['variant'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['cc'])): ?>
                            <div class="info-item">
                                <span class="info-label">Engine CC:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['cc'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['roadTax'])): ?>
                            <div class="info-item">
                                <span class="info-label">Unpaid Amount (Road Tax):</span>
                                <span class="info-value"><?php echo $rtCurrency($roadTaxRecord['roadTax']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($vehicle['chassis'])): ?>
                            <div class="info-item">
                                <span class="info-label">Chassis:</span>
                                <span class="info-value"><?php echo htmlspecialchars($vehicle['chassis'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($vehicle['engineNo'])): ?>
                            <div class="info-item">
                                <span class="info-label">Engine No:</span>
                                <span class="info-value"><?php echo htmlspecialchars($vehicle['engineNo'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadTaxRecord['ownership'])): ?>
                            <div class="info-item">
                                <span class="info-label">Ownership:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['ownership'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3>Road Tax Assessment</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Submitted Date:</span>
                                <span class="info-value"><?php echo $rtDate($roadtax['createdAt'] ?? $roadTaxRecord['createdAt'] ?? '-'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Region:</span>
                                <span class="info-value"><?php echo $rtValue('region', $roadtax['region'] ?? '-'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Assessed Amount:</span>
                                <span class="info-value"><?php 
                                    $assessed = $roadtax['assessedAmount'] ?? $roadTaxRecord['assessedAmount'] ?? $roadtax['assessedFee'] ?? $roadTaxRecord['assessedFee'] ?? 0;
                                    echo $rtCurrency($assessed);
                                ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Paid Amount:</span>
                                <span class="info-value"><?php echo $rtCurrency($roadtax['amount'] ?? $roadTaxRecord['amount'] ?? $roadTaxRecord['paidAmount'] ?? 0); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Unpaid Amount (Road Tax):</span>
                                <span class="info-value"><?php echo $rtCurrency($roadtax['roadTax'] ?? $roadTaxRecord['roadTax'] ?? 0); ?></span>
                            </div>
                            <?php if (!empty($roadTaxRecord['acceptedById']) || !empty($roadTaxRecord['acceptedByName'])): ?>
                            <div class="info-item">
                                <span class="info-label">Accepted By ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['acceptedById'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Accepted By Name:</span>
                                <span class="info-value"><?php echo htmlspecialchars($roadTaxRecord['acceptedByName'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($roadtax['dueDate'])): ?>
                            <div class="info-item">
                                <span class="info-label">Due Date:</span>
                                <span class="info-value"><?php echo $rtDate($roadtax['dueDate']); ?></span>
                            </div>
                            <?php endif; ?>
                            </div>
                        </div>

       
                </div>

                <div class="attachments-section" style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">Uploaded Attachments</h3>
                    <div class="attachments-grid">
                        <?php 
                        $attachments = [];
                        if (!empty($roadTaxRecord['geran'])) {
                            if (is_array($roadTaxRecord['geran'])) {
                                $attachments = $roadTaxRecord['geran'];
                            } else {
                                $attachments = [['name' => (string)$roadTaxRecord['geran']]];
                            }
                        }
                        ?>
                        <?php if (!empty($attachments)): ?>
                            <?php foreach ($attachments as $attachment): 
                                $fileNameRaw = is_array($attachment) ? ($attachment['name'] ?? $attachment['filename'] ?? 'Document') : (string)$attachment;
                                $fileName = basename($fileNameRaw);
                                $fileUrl = is_array($attachment) ? ($attachment['url'] ?? $attachment['path'] ?? '') : '';
                                $fileSize = is_array($attachment) ? ($attachment['size'] ?? '') : '';
                                $fileType = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                                
                                $iconClass = 'fas fa-file';
                                if (in_array($fileType, ['pdf'])) {
                                    $iconClass = 'fas fa-file-pdf';
                                } elseif (in_array($fileType, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'])) {
                                    $iconClass = 'fas fa-file-image';
                                } elseif (in_array($fileType, ['doc', 'docx'])) {
                                    $iconClass = 'fas fa-file-word';
                                } elseif (in_array($fileType, ['xls', 'xlsx'])) {
                                    $iconClass = 'fas fa-file-excel';
                                }
                                
                                // Normalize relative URLs
                                if ($fileUrl) {
                                    if (strpos($fileUrl, 'uploads/') === 0 || strpos($fileUrl, 'uploaded_geran/') === 0) {
                                        $fileUrl = '../' . $fileUrl;
                                    } elseif (strpos($fileUrl, '../') !== 0 && !preg_match('#^(?:https?:)?//#i', $fileUrl)) {
                                        $fileUrl = '../' . ltrim($fileUrl, '/');
                                    }
                                }
                                
                                // If no URL provided, try to resolve by name from uploaded_geran folder
                                if (!$fileUrl && !empty($fileName)) {
                                    $serverPathGeran = __DIR__ . '/../uploaded_geran/' . $fileName;
                                    if (file_exists($serverPathGeran)) {
                                        $fileUrl = '../uploaded_geran/' . $fileName;
                                    } else {
                                        // Fallback: also try in uploads folder
                                        $serverPathUploads = __DIR__ . '/../uploads/' . $fileName;
                                        if (file_exists($serverPathUploads)) {
                                            $fileUrl = '../uploads/' . $fileName;
                                        }
                                    }
                                }
                                
                                $isImage = in_array($fileType, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp']);
                            ?>
                            <div class="attachment-item" style="cursor: pointer;" onclick="viewAttachment('<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8'); ?>')">
                                <div class="attachment-icon">
                                    <?php if ($isImage && !empty($fileUrl)): ?>
                                        <img src="<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8'); ?>" style="width: 48px; height: 48px; object-fit: cover; border-radius: 4px; border: 1px solid #e5e7eb;" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-block';">
                                        <i class="<?php echo $iconClass; ?>" style="display: none; color: #6b7280;"></i>
                                    <?php else: ?>
                                        <i class="<?php echo $iconClass; ?>" style="color: #6b7280;"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="attachment-name"><?php echo htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php if (!empty($fileSize)): ?>
                                <div class="attachment-size"><?php echo htmlspecialchars($fileSize, ENT_QUOTES, 'UTF-8'); ?></div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #6b7280;">
                                <i class="fas fa-file" style="font-size: 48px; margin-bottom: 12px; opacity: 0.3;"></i>
                                <p style="margin: 0;">No attachments uploaded</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php 
                $isRefunded = in_array(strtolower($status), ['refunded', 'refund', 'refund_processing']);
                $showDecisionSection = !$isRefunded;
                ?>
                <?php if ($showDecisionSection): ?>
                <div class="action-section" style="background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">Review and Action</h3>
                    <div class="decision-buttons" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center;">
                        <?php 
                        $isApproved = in_array(strtolower($status), ['approved', 'complete']);
                        $disabledAttr = $isApproved ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : '';
                        ?>
                        <button class="action-btn" id="btnApprove" <?php echo $disabledAttr; ?> style="background: #10b981; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(16, 185, 129, 0.2);">
                            <i class="fas fa-check-circle"></i>
                            Approve
                        </button>
                        <button class="action-btn" id="btnReject" <?php echo $disabledAttr; ?> style="background: #ef4444; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(239, 68, 68, 0.2);">
                            <i class="fas fa-times-circle"></i>
                            Reject
                        </button>
                        <button class="action-btn" id="btnRequestInfo" <?php echo $disabledAttr; ?> style="background: #3b82f6; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(59, 130, 246, 0.2);">
                            <i class="fas fa-info-circle"></i>
                            Request More Information
                        </button>
                    </div>
                </div>
                <?php endif; ?>

                <?php
                $needsInfoDescription = $roadTaxRecord['needsInfoDescription'] ?? null;
                $needsInfoFiles = $roadTaxRecord['needsInfoFiles'] ?? $roadTaxRecord['needsInfoAttachments'] ?? [];
                $needsInfoAt = $roadTaxRecord['needsInfoAt'] ?? null;
                $needsInfoByName = $roadTaxRecord['needsInfoByName'] ?? null;
                
                if ($needsInfoDescription || (!empty($needsInfoFiles) && is_array($needsInfoFiles))):
                    if (is_array($needsInfoFiles)) {
                        $filesList = [];
                        foreach ($needsInfoFiles as $file) {
                            if (is_array($file)) {
                                $filesList[] = $file;
                            } elseif (is_object($file)) {
                                $filesList[] = (array)$file;
                            }
                        }
                        $needsInfoFiles = $filesList;
                    }
                ?>
                <div class="action-section" style="background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-top: 16px;">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">
                        <i class="fas fa-info-circle" style="color: #f59e0b; margin-right: 8px;"></i>
                        Needs Information Request
                    </h3>
                    
                    <?php if ($needsInfoAt): 
                        $needsInfoDate = '';
                        if (is_numeric($needsInfoAt)) {
                            $needsInfoDate = date('d M Y, h:i A', $needsInfoAt / 1000);
                        } elseif (is_string($needsInfoAt)) {
                            $timestamp = strtotime($needsInfoAt);
                            $needsInfoDate = $timestamp ? date('d M Y, h:i A', $timestamp) : $needsInfoAt;
                        } else {
                            $needsInfoDate = date('d M Y, h:i A');
                        }
                    ?>
                        <div style="margin-bottom: 12px; font-size: 14px; color: #6b7280;">
                            <i class="fas fa-clock" style="margin-right: 6px;"></i>
                            Requested on: <?php echo $needsInfoDate; ?>
                            <?php if ($needsInfoByName): ?>
                                by <?php echo htmlspecialchars($needsInfoByName); ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($needsInfoDescription): ?>
                        <div style="margin-bottom: 16px; padding: 16px; background: #f9fafb; border-radius: 8px; border-left: 4px solid #f59e0b;">
                            <h4 style="font-size: 14px; font-weight: 600; color: #374151; margin: 0 0 8px 0;">Description:</h4>
                            <p style="margin: 0; color: #4b5563; line-height: 1.6; white-space: pre-wrap;"><?php echo htmlspecialchars($needsInfoDescription); ?></p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($needsInfoFiles) && is_array($needsInfoFiles)): ?>
                        <div style="margin-top: 16px;">
                            <h4 style="font-size: 14px; font-weight: 600; color: #374151; margin: 0 0 12px 0;">Uploaded Files:</h4>
                            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px;">
                                <?php foreach ($needsInfoFiles as $file): 
                                    $fileName = $file['name'] ?? 'Unknown';
                                    $filePath = $file['path'] ?? ''; 
                                    $fileType = $file['type'] ?? '';
                                    $fileSize = $file['size'] ?? 0;
                                    
                                    $isImage = strpos($fileType, 'image/') === 0;
                                    $isPdf = strpos($fileType, 'application/pdf') === 0;
                                    $icon = $isImage ? 'fa-image' : ($isPdf ? 'fa-file-pdf' : 'fa-file');
                                    
                                    $fileUrl = $filePath;
                                    if ($filePath && strpos($filePath, 'uploads/') === 0) {
                                        $fileUrl = '../' . $filePath;
                                    } 
                                    
                                    $fileSizeFormatted = $fileSize > 0 ? number_format($fileSize / 1024, 2) . ' KB' : 'Unknown size';
                                ?>
                                <div style="border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; background: #f9fafb; cursor: pointer; transition: all 0.2s;" 
                                     onclick="viewAttachment('<?php echo htmlspecialchars($fileUrl); ?>', '<?php echo htmlspecialchars($fileName); ?>')"
                                     onmouseover="this.style.borderColor='#f59e0b'; this.style.background='#fff7ed';"
                                     onmouseout="this.style.borderColor='#e5e7eb'; this.style.background='#f9fafb';">
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <?php if ($isImage && $fileUrl !== ''): ?>
                                            <img src="<?php echo htmlspecialchars($fileUrl); ?>" 
                                                 alt="<?php echo htmlspecialchars($fileName); ?>"
                                                 style="width: 60px; height: 60px; object-fit: cover; border-radius: 6px; border: 1px solid #e5e7eb;" 
                                                 onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                            <div style="width: 60px; height: 60px; background: #fef3c7; border-radius: 6px; display: none; align-items: center; justify-content: center;">
                                                <i class="fas <?php echo $icon; ?>" style="font-size: 24px; color: #f59e0b;"></i>
                                            </div>
                                        <?php else: ?>
                                            <div style="width: 60px; height: 60px; background: #fef3c7; border-radius: 6px; display: flex; align-items: center; justify-content: center;">
                                                <i class="fas <?php echo $icon; ?>" style="font-size: 24px; color: #f59e0b;"></i>
                                            </div>
                                        <?php endif; ?>
                                        <div style="flex: 1; min-width: 0;">
                                            <div style="font-weight: 600; color: #1f2937; margin-bottom: 4px; word-break: break-word; font-size: 13px;">
                                                <?php echo htmlspecialchars($fileName); ?>
                                            </div>
                                            <div style="font-size: 11px; color: #6b7280;">
                                                <?php echo $fileSizeFormatted; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script>
        window.recordId = <?php echo json_encode($recordId); ?>;
        window.serverRoadTaxData = <?php echo json_encode([$roadTaxRecord], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.refundResult = <?php echo json_encode($refundResult ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
    <script src="../js/road_tax_verification.js"></script>
    
</body>
</html>