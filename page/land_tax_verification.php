<?php
require '../component/require.php';
require '../config/database.php';

$recordId = $_GET['id'] ?? null;

if (!$recordId) {
    header('Location: land_tax.php');
    exit;
}

$landTaxRecord = null;

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $collection = $db->landTax;
    $usersCollection = $db->users;

    $record = null;
    
    try {
        // First try: If it looks like an ObjectId, try as ObjectId
        if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
            try {
                $record = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
            } catch (Exception $e) {
                // If ObjectId creation fails, try as string
                $record = $collection->findOne(['_id' => $recordId]);
            }
        } else {
            $record = $collection->findOne(['_id' => $recordId]);
        }

        // Second try: Find by 'id' field
        if (!$record) {
            $record = $collection->findOne(['id' => $recordId]);
        }

        // Third try: Try all records and match by string conversion
        if (!$record) {
            $allRecords = $collection->find([]);
            foreach ($allRecords as $r) {
                $rId = (string)($r['_id'] ?? '');
                if ($rId === $recordId || (string)($r['id'] ?? '') === $recordId) {
                    $record = $r;
                    break;
                }
            }
        }
    } catch (Exception $e) {
        error_log("Error searching for land tax record: " . $e->getMessage());
    }

    if (!$record) {
        error_log("Land tax record not found. ID searched: " . $recordId);
        header('Location: land_tax.php?error=notfound');
        exit;
    }

    function normalizeValue($value) {
        if ($value instanceof MongoDB\BSON\ObjectId) {
            return (string)$value;
        }
        if ($value instanceof MongoDB\BSON\UTCDateTime) {
            $ms = (int)(string)$value;
            return date('Y-m-d', $ms / 1000);
        }
        if (is_object($value)) {
            $class = get_class($value);
            if (strpos($class, 'Int') !== false) return (int)(string)$value;
            if (strpos($class, 'Decimal') !== false) return (float)(string)$value;
        }
        if ($value instanceof MongoDB\Model\BSONDocument ||
            $value instanceof MongoDB\Model\BSONArray) {
            return iterator_to_array($value);
        }
        if (is_array($value)) {
            return array_map('normalizeValue', $value);
        }
        return $value;
    }

    $landTaxRecord = [];
    foreach ($record as $key => $value) {
        $landTaxRecord[$key] = normalizeValue($value);
    }

    $userData = null;
    // Try multiple field names for userId
    $userId = $landTaxRecord['user_Id'] ?? $landTaxRecord['userId'] ?? $landTaxRecord['user_id'] ?? null;
    
    // Convert ObjectId to string if needed
    if ($userId instanceof MongoDB\BSON\ObjectId) {
        $userId = (string)$userId;
    }

    if ($userId) {
        try {
            $userDoc = null;
            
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
                    $userDoc = $usersCollection->findOne(['userTaxId' => $userId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userTaxId' => $cleanUserId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $userId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $cleanUserId]);
                }
            }

            if ($userDoc) {
                // Try multiple field names for name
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
                    'icNumber' => $userDoc['userIC'] ?? $userDoc['icNumber'] ?? '',
                    'taxpayerId' => $userDoc['userTaxId'] ?? $userDoc['taxIdentificationNumber'] ?? (string)($userDoc['_id'] ?? '')
                ];
            }

        } catch (Exception $e) {
            error_log("Error fetching user data: " . $e->getMessage());
        }
    }

    // Override with user data if available (similar to assessment_tax)
    if ($userData && !empty($userData['name'])) {
        if (!isset($landTaxRecord['name']) || empty($landTaxRecord['name'])) {
            $landTaxRecord['name'] = $userData['name'];
        }
        if (!empty($userData['email']) && !isset($landTaxRecord['email'])) {
            $landTaxRecord['email'] = $userData['email'];
        }
        if (!empty($userData['phone']) && !isset($landTaxRecord['phone'])) {
            $landTaxRecord['phone'] = $userData['phone'];
        }
        if (!empty($userData['address']) && !isset($landTaxRecord['address'])) {
            $landTaxRecord['address'] = $userData['address'];
        }
        if (!empty($userData['icNumber']) && !isset($landTaxRecord['icNumber'])) {
            $landTaxRecord['icNumber'] = $userData['icNumber'];
        }
        if (!empty($userData['taxpayerId']) && !isset($landTaxRecord['taxpayerId'])) {
            $landTaxRecord['taxpayerId'] = $userData['taxpayerId'];
        }
    }
    
    // Map userId to taxpayerId if taxpayerId is not set
    if (empty($landTaxRecord['taxpayerId']) && !empty($userId)) {
        $landTaxRecord['taxpayerId'] = (string)$userId;
    }

} catch (Exception $e) {
    header('Location: land_tax.php?error=fetch');
    exit;
}

// function detectPropertyTaxRefund($db, $record) {

//     $val = function($k) use ($record) {
//         $v = $record[$k] ?? 0;
//         if (is_array($v)) $v = $v['$numberInt'] ?? $v['$numberDouble'] ?? 0;
//         return floatval(str_replace(',', '', (string)$v));
//     };

//     $userPaid    = $val('amount_due') ?: $val('annual_taxl') ?: $val('Paid Amount');
//     $annualValue = $val('annual_value') ?: $val('Annual Value');
    
//     $officialTax = 0;
//     $taxType = "";
//     $debugDetails = "";

//     if ($annualValue > 0) {
//         $taxType = "Assessment Tax (Cukai Pintu)";
        

//         $rawType = strtolower($record['type'] ?? $record['land_use'] ?? '');
//         $propertyType = 'residential';
        
//         if (strpos($rawType, 'shop') !== false || strpos($rawType, 'comm') !== false) {
//             $propertyType = 'commercial';
//         } elseif (strpos($rawType, 'factory') !== false || strpos($rawType, 'indus') !== false) {
//             $propertyType = 'industrial';
//         }

//         $council = trim($record['council'] ?? $record['location'] ?? '');
        
//         // Normalize council name - database stores as lowercase (e.g., "mpkj")
//         $councilNormalized = '';
//         if (!empty($council)) {
//             // Extract just the council code (e.g., "MPKJ" from "MPKJ (Kajang)")
//             if (preg_match('/^([A-Z]+)/i', $council, $matches)) {
//                 $councilNormalized = strtolower($matches[1]); // Prioritize lowercase to match DB
//             } else {
//                 $councilNormalized = strtolower($council);
//             }
//         }

//         $rateDoc = null;
        
//         // Try exact match with normalized lowercase first (matches database format)
//         if (!empty($councilNormalized)) {
//             $rateDoc = $db->assessmentTaxRates->findOne([
//                 'council' => $councilNormalized,
//                 'propertyType' => $propertyType
//             ]);
//         }
        
//         // If not found, try case-insensitive regex match with variations
//         if (!$rateDoc && !empty($council)) {
//             $councilVariations = [
//                 $councilNormalized,
//                 strtolower($council),
//                 $council,
//                 strtoupper($council),
//                 preg_replace('/\s*\([^)]*\)\s*/', '', strtolower($council))
//             ];
            
//             foreach (array_unique($councilVariations) as $councilVar) {
//                 if (empty($councilVar)) continue;
//                 $rateDoc = $db->assessmentTaxRates->findOne([
//                     'council' => new \MongoDB\BSON\Regex('^' . preg_quote($councilVar, '/') . '$', 'i'),
//                     'propertyType' => new \MongoDB\BSON\Regex('^' . preg_quote($propertyType, '/') . '$', 'i')
//                 ]);
//                 if ($rateDoc) break;
//             }
//         }

//         if (!$rateDoc) {
//             return [
//                 "status" => "NO_RATE_FOUND",
//                 "message" => "No Assessment Rate found for $council ($propertyType)",
//                 "reason" => "Assessment tax rate not found in database. Please ensure the rate exists for this council and property type."
//             ];
//         }

//         $rawRate = $rateDoc['rate'] ?? 0;
//         if (is_array($rawRate)) $rawRate = $rawRate['$numberDouble'] ?? 0;
//         $rateVal = floatval($rawRate);
        
//         $calcRate = ($rateVal > 1) ? $rateVal / 100 : $rateVal;

//         $officialTax = $annualValue * $calcRate;
//         $debugDetails = "Annual Value: RM " . number_format($annualValue, 2) . " @ " . ($calcRate * 100) . "%";
//     }

//     else {
//         $taxType = "Land Tax (Cukai Tanah)";

//         $landStr = $record['land_size'] ?? $record['Land Size'] ?? '';
//         $landSize = 0; 
//         $inputUnit = 'sqft'; 

//         if (preg_match('/([\d\.]+)\s*([a-zA-Z]+)/', $landStr, $matches)) {
//             $landSize = floatval($matches[1]);
//             $inputUnit = strtolower($matches[2]);
//         }

//         $state = strtolower(str_replace(' ', '_', trim($record['state'] ?? '')));
//         $category = strtolower(trim($record['land_use'] ?? ''));

//         $rateDoc = $db->landTaxRates->findOne([
//             'state' => new \MongoDB\BSON\Regex('^' . $state, 'i'),
//             'category' => new \MongoDB\BSON\Regex('^' . $category, 'i')
//         ]);

//         if (!$rateDoc) {
//             return [
//                 "status" => "NO_RATE_FOUND",
//                 "message" => "No Land Tax Rate found for $state ($category)",
//                 "reason" => "Land tax rate not found in database"
//             ];
//         }

//         $rawRate = $rateDoc['rate'] ?? 0;
//         $rateVal = is_array($rawRate) ? floatval($rawRate['$numberDouble'] ?? 0) : floatval($rawRate);
//         $dbUnit = strtolower($rateDoc['unit'] ?? '');

//         $calcSize = $landSize;
        
//         if (strpos($dbUnit, 'sqm') !== false || strpos($dbUnit, 'meter') !== false) {
//             if ($inputUnit == 'sqft' || $inputUnit == 'sf') $calcSize = $landSize * 0.092903;
//             elseif ($inputUnit == 'acre') $calcSize = $landSize * 4046.86;
//         } 
//         elseif (strpos($dbUnit, 'sqft') !== false || strpos($dbUnit, 'sf') !== false) {
//             if ($inputUnit == 'sqm' || $inputUnit == 'meter') $calcSize = $landSize * 10.764;
//             elseif ($inputUnit == 'acre') $calcSize = $landSize * 43560;
//         }

//         $officialTax = $calcSize * $rateVal;

//         $minTax = isset($rateDoc['min_tax']) ? floatval($rateDoc['min_tax']) : 10.00;
//         if ($officialTax < $minTax) $officialTax = $minTax;

//         $debugDetails = "Size: " . number_format($calcSize, 2) . " ($dbUnit) @ RM $rateVal";
//     }

//     $officialTax = round($officialTax, 2);
//     $userPaid = round($userPaid, 2);
//     $diff = $userPaid - $officialTax;
//     $epsilon = 0.50;

//     if ($diff > $epsilon) {
//         return [
//             "status" => "REFUND_REQUIRED",
//             "message" => "Refund Required. User paid RM $userPaid vs Official RM $officialTax",
//             "refundAmount" => round($diff, 2),
//             "requiredAmount" => $officialTax, 
//             "paidAmount" => $userPaid,
//             "reason" => "$taxType | $debugDetails"
//         ];
//     } 
//     elseif ($diff < -$epsilon) {
//         return [
//             "status" => "UNDERPAID",
//             "message" => "Underpaid. User paid RM $userPaid vs Official RM $officialTax",
//             "amountDue" => round(abs($diff), 2),
//             "requiredAmount" => $officialTax,
//             "paidAmount" => $userPaid,
//             "reason" => "$taxType | $debugDetails"
//         ];
//     }

//     return [
//         "status" => "SETTLED",
//         "message" => "Tax amount is correct.",
//         "requiredAmount" => $officialTax,
//         "paidAmount" => $userPaid,
//         "reason" => "$taxType | $debugDetails"
//     ];
// }

// $refundResult = detectPropertyTaxRefund($db, $landTaxRecord);

$rtValue = function($key, $default = '-') use ($landTaxRecord) {
    return htmlspecialchars($landTaxRecord[$key] ?? $default, ENT_QUOTES, 'UTF-8');
};

$rtCurrency = function($amount) {
    return 'RM ' . number_format((float)$amount, 2);
};

$status = strtolower($landTaxRecord['status'] ?? 'pending');

$statusBadges = [
    'pending' => '<span class="status-badge pending">PENDING</span>',
    'needs_info' => '<span class="status-badge needs-info">NEEDS INFO</span>',
    'approved' => '<span class="status-badge approved">APPROVED</span>',
    'rejected' => '<span class="status-badge rejected">REJECTED</span>',
    'complete' => '<span class="status-badge complete">COMPLETE</span>',
];
$statusBadge = $statusBadges[$status] ?? $statusBadges['pending'];

$lotNumber = $rtValue('lot_number');
$mukim = $rtValue('mukim');
$locationStr = $mukim . ", " . $rtValue('district') . ", " . $rtValue('state');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Land Tax Verification</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/assessment_tax.css" />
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
                        <a href="../index.php">Home</a>
                        <i class="fas fa-chevron-right"></i>
                        <a href="tax_management.php">Tax Management</a>
                        <i class="fas fa-chevron-right"></i>
                        <a href="land_tax.php">Land Tax</a>
                        <i class="fas fa-chevron-right"></i>
                        <span>Verification</span>
                    </div>
                </div>
            </header>

            <div id="propertyDetails" class="property-details">

                <div class="back-section">
                    <a href="land_tax.php" class="back-button">
                        <i class="fas fa-arrow-left"></i>
                        Back to Land Tax List
                    </a>

                    <div class="record-header">
                        <h2>Land Tax - Lot <?php echo $lotNumber; ?></h2>
                        <div class="record-status"><?php echo $statusBadge; ?></div>
                    </div>
                </div>

                <div class="record-info-section">

                    <div class="info-card">
                        <h3>Taxpayer Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Taxpayer ID:</span>
                                <span class="info-value"><?php echo $rtValue('taxpayerId', $rtValue('user_Id', $rtValue('userId'))); ?></span>
                            </div>
                            <?php if (!empty($landTaxRecord['icNumber'])): ?>
                            <div class="info-item">
                                <span class="info-label">IC Number:</span>
                                <span class="info-value"><?php echo $rtValue('icNumber'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($landTaxRecord['name'])): ?>
                            <div class="info-item">
                                <span class="info-label">Name:</span>
                                <span class="info-value"><?php echo $rtValue('name'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($landTaxRecord['address'])): ?>
                            <div class="info-item">
                                <span class="info-label">Address:</span>
                                <span class="info-value"><?php echo $rtValue('address'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($landTaxRecord['phone'])): ?>
                            <div class="info-item">
                                <span class="info-label">Phone:</span>
                                <span class="info-value"><?php echo $rtValue('phone'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3>Land Information</h3>
                        <div class="info-grid">

                            <div class="info-item">
                                <span class="info-label">Title Number:</span>
                                <span class="info-value"><?php echo $rtValue('title_number'); ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Lot Number:</span>
                                <span class="info-value"><?php echo $lotNumber; ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Location:</span>
                                <span class="info-value"><?php echo $locationStr; ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Land Use / Category:</span>
                                <span class="info-value">
                                    <?php echo $rtValue('land_use') . " / " . $rtValue('land_category'); ?>
                                </span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Tenure:</span>
                                <span class="info-value"><?php echo $rtValue('tenure'); ?></span>
                            </div>

                            <?php if (!empty($landTaxRecord['lease_expiry'])): ?>
                            <div class="info-item">
                                <span class="info-label">Lease Expiry:</span>
                                <span class="info-value"><?php echo $rtValue('lease_expiry'); ?></span>
                            </div>
                            <?php endif; ?>

                            <div class="info-item">
                                <span class="info-label">Land Size:</span>
                                <span class="info-value"><?php echo $rtValue('land_size'); ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Building Area:</span>
                                <span class="info-value"><?php echo $rtValue('building_area'); ?></span>
                            </div>

                        </div>
                    </div>

                    <div class="info-card">
                        <h3>Land Tax Details</h3>
                        <div class="info-grid">

                            <?php if (!empty($landTaxRecord['council'])): ?>
                            <div class="info-item">
                                <span class="info-label">Council:</span>
                                <span class="info-value">
                                    <?php 
                                    $council = $landTaxRecord['council'] ?? '';
                                    $councilMap = [
                                        'dbkl' => 'DBKL',
                                        'mbpj' => 'MBPJ',
                                        'mbsa' => 'MBSA',
                                        'mpsj' => 'MBSJ',
                                        'mbsj' => 'MBSJ',
                                        'mpkj' => 'MPKJ',
                                        'mpaj' => 'MPAJ',
                                        'mbjb' => 'MBJB',
                                        'mbpp' => 'MBPP',
                                        'mbsp' => 'MBSP',
                                        'mbi' => 'MBI',
                                        'mbs' => 'MBS',
                                        'mbmb' => 'MBMB',
                                        'mbas' => 'MBAS',
                                        'mpb' => 'MPB',
                                        'melaka_council' => 'Melaka Council',
                                        'ipoh_council' => 'Ipoh City Council',
                                        'sabah_council' => 'Sabah Councils',
                                        'sarawak_council' => 'Sarawak Councils'
                                    ];
                                    echo isset($councilMap[strtolower($council)]) ? $councilMap[strtolower($council)] : strtoupper($council);
                                    ?>
                                </span>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($landTaxRecord['tax_year'])): ?>
                            <div class="info-item">
                                <span class="info-label">Tax Year:</span>
                                <span class="info-value"><?php echo $rtValue('tax_year'); ?></span>
                            </div>
                            <?php endif; ?>

                            <div class="info-item">
                                <span class="info-label">Annual Value:</span>
                                <span class="info-value"><?php echo $rtCurrency($rtValue('annual_value',0)); ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Rate:</span>
                                <span class="info-value"><?php echo $rtValue('assessment_rate'); ?></span>
                            </div>

                            <?php
                            // Calculate amount due from annual_value * assessment_rate
                            $annualValue = floatval($landTaxRecord['annual_value'] ?? 0);
                            $assessmentRate = floatval($landTaxRecord['assessment_rate'] ?? 0);
                            $calculatedAmountDue = $annualValue * $assessmentRate;
                            ?>

                            <div class="info-item">
                                <span class="info-label">Paid Amount:</span>
                                <span class="info-value"><?php echo $rtCurrency($rtValue('amount_due',0)); ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Outstanding:</span>
                                <span class="info-value"><?php echo $rtCurrency($rtValue('outstanding',0)); ?></span>
                            </div>

                            <div class="info-item">
                                <span class="info-label">Penalty:</span>
                                <span class="info-value"><?php echo $rtCurrency($rtValue('penalty',0)); ?></span>
                            </div>

                            <?php 
                            // Get assigned staff information
                            $assignedStaffId = $landTaxRecord['assignedStaffId'] ?? null;
                            $assignedStaffName = $landTaxRecord['assignedStaffName'] ?? null;
                            $assignee = $landTaxRecord['assignee'] ?? null;
                            
                            // Handle assignee object
                            if ($assignee && is_array($assignee)) {
                                if (empty($assignedStaffId) && !empty($assignee['id'])) {
                                    $assignedStaffId = is_array($assignee['id']) ? ($assignee['id']['$oid'] ?? reset($assignee['id'])) : $assignee['id'];
                                }
                                if (empty($assignedStaffName) && !empty($assignee['name'])) {
                                    $assignedStaffName = $assignee['name'];
                                }
                            }
                            
                            if (!empty($assignedStaffId) || !empty($assignedStaffName)): 
                            ?>
                            <div class="info-item">
                                <span class="info-label">Assigned Staff Name:</span>
                                <span class="info-value"><?php echo htmlspecialchars($assignedStaffName ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Assigned Staff ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($assignedStaffId ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>

                  

                </div>

                <div class="attachments-section">
                    <h3>Uploaded Attachments</h3>
                    <div class="attachments-grid">

                        <?php 
                        $files = $landTaxRecord['attachments'] ?? [];

                        if (empty($files)): ?>
                            <p>No attachments uploaded.</p>
                        <?php else: ?>
                            <?php foreach ($files as $f): ?>
                                <div class="attachment-item">
                                    <i class="fas fa-file"></i>
                                    <?php echo htmlspecialchars($f['name'] ?? 'file'); ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                    </div>
                </div>

                <div class="action-section">
                    <h3>Review and Action</h3>
                    <div class="action-buttons">

                        <?php
                        $disable = ($status === 'approved' || $status === 'complete')
                            ? 'disabled style="opacity:0.5;cursor:not-allowed;"'
                            : '';
                        ?>

                        <button class="action-btn success" id="btnApprove" <?php echo $disable; ?>>
                            <i class="fas fa-check-circle"></i> Mark Complete
                        </button>

                        <button class="action-btn warning" id="btnRequestInfo" <?php echo $disable; ?>>
                            <i class="fas fa-info-circle"></i> Needs Info
                        </button>

                        <button class="action-btn danger" id="btnReject" <?php echo $disable; ?>>
                            <i class="fas fa-times-circle"></i> Reject
                        </button>

                    </div>
                </div>

            </div>
                <?php
                $needsInfoDescription = $landTaxRecord['needsInfoDescription'] ?? null;
                $needsInfoFiles = $landTaxRecord['needsInfoFiles'] ?? $landTaxRecord['needsInfoAttachments'] ?? [];
                $needsInfoAt = $landTaxRecord['needsInfoAt'] ?? null;
                $needsInfoByName = $landTaxRecord['needsInfoByName'] ?? null;
                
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

    <script>
        window.recordId = <?php echo json_encode($recordId); ?>;
        window.serverLandTaxData = <?php echo json_encode([$landTaxRecord]); ?>;
        window.refundResult = <?php echo json_encode($refundResult ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>

    <script src="../js/script.js"></script>
    <script src="../js/land_tax_verification.js"></script>
</body>
</html>
