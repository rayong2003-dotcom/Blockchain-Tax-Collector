<?php
require '../component/require.php';
require '../config/database.php';

$recordId = $_GET['id'] ?? null;

if (!$recordId) {
    header('Location: payment_management.php');
    exit;
}

function normalizeValue($value) {
    if ($value instanceof MongoDB\BSON\ObjectId) {
        return (string)$value;
    }
    if ($value instanceof MongoDB\BSON\UTCDateTime) {
        $milliseconds = (int)(string)$value;
        $seconds = floor($milliseconds / 1000);
        return date('Y-m-d', $seconds);
    }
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

// Step 1: Retrieve bill data first
$billData = null;
$landTaxRecord = null;
$userData = null;

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $billCollection = $db->bill;
    $usersCollection = $db->users;
    $landTaxCollection = $db->landTax;
    
    // Find bill by _id or bill_id
    $billDoc = null;
    try {
        if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
            $billDoc = $billCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } else {
            $billDoc = $billCollection->findOne(['_id' => $recordId]);
        }
    } catch (Exception $e) {
        $billDoc = null;
    }
    
    // If not found by _id, try by bill_id
    if (!$billDoc) {
        $billDoc = $billCollection->findOne(['bill_id' => $recordId]);
    }
    
    if (!$billDoc) {
        error_log("Bill not found with ID: " . $recordId);
        header('Location: payment_management.php?error=notfound');
        exit;
    }
    
    // Normalize bill data
    $billData = [];
    foreach ($billDoc as $key => $value) {
        $billData[$key] = normalizeValue($value);
    }
    
    // Handle bill_amount if it's in nested format
    if (isset($billData['bill_amount'])) {
        if (is_array($billData['bill_amount'])) {
            $billData['bill_amount'] = floatval($billData['bill_amount']['$numberDouble'] ?? $billData['bill_amount']['$numberInt'] ?? 0);
        } else {
            $billData['bill_amount'] = floatval($billData['bill_amount']);
        }
    }
    
    // Handle bill_createdAt if it's in nested format
    if (isset($billData['bill_createdAt'])) {
        if (is_array($billData['bill_createdAt']) && isset($billData['bill_createdAt']['$date'])) {
            $timestamp = $billData['bill_createdAt']['$date']['$numberLong'] ?? null;
            if ($timestamp) {
                $seconds = (int)floor((int)$timestamp / 1000);
                $billData['bill_createdAt'] = date('Y-m-d H:i:s', $seconds);
            }
        } elseif ($billData['bill_createdAt'] instanceof MongoDB\BSON\UTCDateTime) {
            $milliseconds = (int)(string)$billData['bill_createdAt'];
            $seconds = floor($milliseconds / 1000);
            $billData['bill_createdAt'] = date('Y-m-d H:i:s', $seconds);
        }
    }
    
    // Step 2: Join users table using userId or bill_taxId from bill
    $billUserId = $billData['userId'] ?? null;
    $billTaxId = $billData['bill_taxId'] ?? null;
    
    if ($billUserId || $billTaxId) {
        try {
            $userDoc = null;
            
            // Try to find user by userId from bill
            if ($billUserId) {
                $cleanUserId = preg_replace('/[-\s]/', '', (string)$billUserId);
                
                // Try by _id as ObjectId
                if (preg_match('/^[a-f0-9]{24}$/i', $cleanUserId)) {
                    try {
                        $userDoc = $usersCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($cleanUserId)]);
                    } catch (Exception $e) {
                        $userDoc = $usersCollection->findOne(['_id' => $cleanUserId]);
                    }
                }
                
                // Try alternative lookups if not found
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userId' => $billUserId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userId' => $cleanUserId]);
                }
            }
            
            // Try to find user by bill_taxId (userTaxId)
            if (!$userDoc && $billTaxId) {
                $cleanTaxId = preg_replace('/[-\s]/', '', (string)$billTaxId);
                $userDoc = $usersCollection->findOne(['userTaxId' => $billTaxId]);
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userTaxId' => $cleanTaxId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $billTaxId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $cleanTaxId]);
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
                    'icNumber' => $userDoc['userIC'] ?? $userDoc['icNumber'] ?? '',
                    'taxpayerId' => $userDoc['userTaxId'] ?? $userDoc['taxIdentificationNumber'] ?? ''
                ];
            }
        } catch (Exception $e) {
            error_log("Error fetching user data: " . $e->getMessage());
        }
    }
    
    // Step 3: Join landTax table using userId or bill_taxId
    if ($billUserId || $billTaxId) {
        try {
            $landTaxDoc = null;
            
            // Try multiple query strategies
            $queries = [];
            
            // Try by userId variations
            if ($billUserId) {
                $queries[] = ['userId' => $billUserId];
                $queries[] = ['user_Id' => $billUserId];
                $queries[] = ['user_id' => $billUserId];
            }
            
            // Try by bill_taxId variations
            if ($billTaxId) {
                $queries[] = ['taxpayerId' => $billTaxId];
                $queries[] = ['id' => $billTaxId];
                $queries[] = ['_id' => $billTaxId];
                // Try as ObjectId if it looks like one
                if (preg_match('/^[a-f0-9]{24}$/i', $billTaxId)) {
                    try {
                        $queries[] = ['_id' => new MongoDB\BSON\ObjectId($billTaxId)];
                    } catch (Exception $e) {
                        // Ignore
                    }
                }
            }
            
            // Try each query until we find a match
            foreach ($queries as $query) {
                $landTaxDoc = $landTaxCollection->findOne($query, ['sort' => ['_id' => -1]]);
                if ($landTaxDoc) {
                    break;
                }
            }
            
            // If still not found and we have both, try $or query
            if (!$landTaxDoc && $billUserId && $billTaxId) {
                $orQuery = [
                    '$or' => [
                        ['userId' => $billUserId],
                        ['user_Id' => $billUserId],
                        ['taxpayerId' => $billTaxId],
                        ['id' => $billTaxId]
                    ]
                ];
                $landTaxDoc = $landTaxCollection->findOne($orQuery, ['sort' => ['_id' => -1]]);
            }
            
            if ($landTaxDoc) {
                    // Normalize land tax record
                    $landTaxRecord = [];
                    foreach ($landTaxDoc as $key => $value) {
                        $landTaxRecord[$key] = normalizeValue($value);
                    }
                    
                    // Merge user data into landTaxRecord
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
                    if (empty($landTaxRecord['taxpayerId']) && !empty($billUserId)) {
                        $landTaxRecord['taxpayerId'] = (string)$billUserId;
                    }
                }
        } catch (Exception $e) {
            error_log("Error fetching land tax data: " . $e->getMessage());
        }
    }

} catch (Exception $e) {
    error_log("Error fetching bill record: " . $e->getMessage());
    header('Location: payment_management.php?error=fetch');
    exit;
}

function detectPropertyTaxRefund($db, $record, $billData = null) {

    // Helper to extract numeric values safely
    $val = function($k) use ($record) {
        $v = $record[$k] ?? 0;
        if (is_array($v)) $v = $v['$numberInt'] ?? $v['$numberDouble'] ?? 0;
        return floatval(str_replace(',', '', (string)$v));
    };

    // ---------------------------------------------------------
    // 1. DETERMINE PAYMENT AMOUNT (What the user actually paid)
    // ---------------------------------------------------------
    $userPaid = 0;
    if ($billData && isset($billData['bill_amount'])) {
        $rawBillAmount = $billData['bill_amount'];
        if (is_array($rawBillAmount)) {
            $rawBillAmount = $rawBillAmount['$numberDouble'] ?? $rawBillAmount['$numberInt'] ?? 0;
        }
        $userPaid = floatval($rawBillAmount);
    } else {
        $userPaid = $val('amount_due') ?: $val('annual_taxl') ?: $val('Paid Amount');
    }

    $annualValue = $val('annual_value') ?: $val('Annual Value');
    
    // ---------------------------------------------------------
    // 2. CRITICAL FIX: DETECT BILL TYPE EXPLICITLY
    // ---------------------------------------------------------
    // We check this FIRST to avoid the "Annual Value Trap" where Land Tax
    // bills accidentally have an Annual Value field.
    $isLandTax = false;
    $typeCheck = strtolower($record['type'] ?? $record['bill_type'] ?? $record['billType'] ?? '');
    
    // Check for keywords 'land' or 'tanah'
    if (strpos($typeCheck, 'land') !== false || strpos($typeCheck, 'tanah') !== false) {
        $isLandTax = true;
    }

    $officialTax = 0;
    $taxType = "";
    $debugDetails = "";

    // ---------------------------------------------------------
    // 3. ASSESSMENT TAX LOGIC (Cukai Pintu)
    // ---------------------------------------------------------
    // Only run this if it is NOT Land Tax AND has an Annual Value
    if ($annualValue > 0 && !$isLandTax) {
        $taxType = "Assessment Tax (Cukai Pintu)";
        
        // Determine Property Type (Residential, Commercial, Industrial)
        $rawType = strtolower($record['type'] ?? $record['land_use'] ?? '');
        $propertyType = 'residential'; // Default
        
        if (strpos($rawType, 'shop') !== false || strpos($rawType, 'comm') !== false) {
            $propertyType = 'commercial';
        } elseif (strpos($rawType, 'factory') !== false || strpos($rawType, 'indus') !== false) {
            $propertyType = 'industrial';
        }

        // Normalize Council Name (e.g. "DBKL (Kuala Lumpur)" -> "dbkl")
        $council = trim($record['council'] ?? $record['location'] ?? '');
        $councilNormalized = '';
        if (!empty($council)) {
            if (preg_match('/^([A-Z]+)/i', $council, $matches)) {
                $councilNormalized = strtolower($matches[1]); 
            } else {
                $councilNormalized = strtolower($council);
            }
        }

        // Query Database for Rate
        $rateDoc = null;
        if (!empty($councilNormalized)) {
            $rateDoc = $db->assessmentTaxRates->findOne([
                'council' => $councilNormalized,
                'propertyType' => $propertyType
            ]);
        }
        
        // Fallback Query (Regex) if exact match fails
        if (!$rateDoc && !empty($council)) {
            $councilVariations = [
                $councilNormalized,
                strtolower($council),
                $council,
                strtoupper($council),
                preg_replace('/\s*\([^)]*\)\s*/', '', strtolower($council))
            ];
            
            foreach (array_unique($councilVariations) as $councilVar) {
                if (empty($councilVar)) continue;
                $rateDoc = $db->assessmentTaxRates->findOne([
                    'council' => new \MongoDB\BSON\Regex('^' . preg_quote($councilVar, '/') . '$', 'i'),
                    'propertyType' => new \MongoDB\BSON\Regex('^' . preg_quote($propertyType, '/') . '$', 'i')
                ]);
                if ($rateDoc) break;
            }
        }

        if (!$rateDoc) {
            return [
                "status" => "NO_RATE_FOUND",
                "message" => "No Assessment Rate found for $council ($propertyType)",
                "reason" => "Assessment tax rate not found in database."
            ];
        }

        $rawRate = $rateDoc['rate'] ?? 0;
        if (is_array($rawRate)) $rawRate = $rawRate['$numberDouble'] ?? 0;
        $rateVal = floatval($rawRate);
        
        // Handle Percentage (e.g., 4 vs 0.04)
        $calcRate = ($rateVal > 1) ? $rateVal / 100 : $rateVal;

        // Formula: Annual Value * Rate %
        $officialTax = $annualValue * $calcRate;
        $debugDetails = "Annual Value: RM " . number_format($annualValue, 2) . " @ " . ($calcRate * 100) . "%";
    }

    // ---------------------------------------------------------
    // 4. LAND TAX LOGIC (Cukai Tanah)
    // ---------------------------------------------------------
    else {
        $taxType = "Land Tax (Cukai Tanah)";

        // Extract Land Size and Input Unit
        $landStr = $record['land_size'] ?? $record['Land Size'] ?? '';
        $landSize = 0; 
        $inputUnit = 'sqft'; // Default input unit

        if (preg_match('/([\d\.]+)\s*([a-zA-Z]+)/', $landStr, $matches)) {
            $landSize = floatval($matches[1]);
            $inputUnit = strtolower($matches[2]);
        }

        $state = strtolower(str_replace(' ', '_', trim($record['state'] ?? '')));
        $category = strtolower(trim($record['land_use'] ?? ''));

        // Normalize category keys to match DB (e.g. "commercial / bangunan" -> "commercial")
        if (strpos($category, 'comm') !== false) $category = 'commercial';
        if (strpos($category, 'res') !== false) $category = 'residential';
        if (strpos($category, 'agri') !== false) $category = 'agriculture';
        if (strpos($category, 'indus') !== false) $category = 'industrial';

        // Query Database
        $rateDoc = $db->landTaxRates->findOne([
            'state' => new \MongoDB\BSON\Regex('^' . $state, 'i'),
            'category' => new \MongoDB\BSON\Regex('^' . $category, 'i')
        ]);

        if (!$rateDoc) {
            return [
                "status" => "NO_RATE_FOUND",
                "message" => "No Land Tax Rate found for $state ($category)",
                "reason" => "Land tax rate not found in database"
            ];
        }

        $rawRate = $rateDoc['rate'] ?? 0;
        $rateVal = is_array($rawRate) ? floatval($rawRate['$numberDouble'] ?? 0) : floatval($rawRate);
        $dbUnit = strtolower($rateDoc['unit'] ?? ''); // e.g., per_sqft, per_sqm, per_acre

        $calcSize = $landSize;
        
        // --- UNIT CONVERSION LOGIC ---
        
        // CASE A: Database Rate is per SQM (or Meter)
        if (strpos($dbUnit, 'sqm') !== false || strpos($dbUnit, 'meter') !== false) {
            if ($inputUnit == 'sqft' || $inputUnit == 'sf') $calcSize = $landSize * 0.092903; // ft -> m
            elseif ($inputUnit == 'acre') $calcSize = $landSize * 4046.86; // acre -> m
        } 
        
        // CASE B: Database Rate is per SQFT
        elseif (strpos($dbUnit, 'sqft') !== false || strpos($dbUnit, 'sf') !== false) {
            if ($inputUnit == 'sqm' || $inputUnit == 'meter') $calcSize = $landSize * 10.764; // m -> ft
            elseif ($inputUnit == 'acre') $calcSize = $landSize * 43560; // acre -> ft
        }
        
        // CASE C: Database Rate is per ACRE (This fixes your Selangor issue)
        elseif (strpos($dbUnit, 'acre') !== false) {
            if ($inputUnit == 'sqft' || $inputUnit == 'sf') $calcSize = $landSize / 43560; // ft -> acre
            elseif ($inputUnit == 'sqm' || $inputUnit == 'meter') $calcSize = $landSize / 4046.86; // m -> acre
        }

        // Formula: Size * Rate
        $officialTax = $calcSize * $rateVal;

        // Apply Minimum Tax (Default RM 10.00 if not specified)
        $minTax = isset($rateDoc['min_tax']) ? floatval($rateDoc['min_tax']) : 10.00;
        if ($officialTax < $minTax) $officialTax = $minTax;

        $debugDetails = "Size: " . number_format($calcSize, 2) . " ($dbUnit) @ RM $rateVal";
    }

    // ---------------------------------------------------------
    // 5. FINAL COMPARISON & RESULT
    // ---------------------------------------------------------
    $officialTax = round($officialTax, 2);
    $userPaid = round($userPaid, 2);
    $diff = $userPaid - $officialTax;
    $epsilon = 0.50; // Tolerance for small floating point errors

    if ($diff > $epsilon) {
        return [
            "status" => "REFUND_REQUIRED",
            "message" => "Refund Required. User paid RM $userPaid vs Official RM $officialTax",
            "refundAmount" => round($diff, 2),
            "requiredAmount" => $officialTax, 
            "paidAmount" => $userPaid,
            "reason" => "$taxType | $debugDetails"
        ];
    } 
    elseif ($diff < -$epsilon) {
        return [
            "status" => "UNDERPAID",
            "message" => "Underpaid. User paid RM $userPaid vs Official RM $officialTax",
            "amountDue" => round(abs($diff), 2),
            "requiredAmount" => $officialTax,
            "paidAmount" => $userPaid,
            "reason" => "$taxType | $debugDetails"
        ];
    }

    return [
        "status" => "SETTLED",
        "message" => "Tax amount is correct.",
        "requiredAmount" => $officialTax,
        "paidAmount" => $userPaid,
        "reason" => "$taxType | $debugDetails"
    ];
}

// Initialize landTaxRecord as empty array if null
if (!$landTaxRecord) {
    $landTaxRecord = [];
}

// Merge bill data into landTaxRecord for display
if ($billData) {
    // Use bill data to populate missing fields
    if (empty($landTaxRecord['taxpayerId']) && !empty($billData['bill_taxId'])) {
        $landTaxRecord['taxpayerId'] = $billData['bill_taxId'];
    }
    if (empty($landTaxRecord['userId']) && !empty($billData['userId'])) {
        $landTaxRecord['userId'] = $billData['userId'];
    }
    // Use bill amount if available
    if (!empty($billData['bill_amount'])) {
        $landTaxRecord['bill_amount'] = $billData['bill_amount'];
    }
}

$refundResult = detectPropertyTaxRefund($db, $landTaxRecord, $billData);

$rtValue = function($key, $default = '-') use ($landTaxRecord) {
    if (!is_array($landTaxRecord)) {
        return htmlspecialchars($default, ENT_QUOTES, 'UTF-8');
    }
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
                        <a href="payment_management.php">Payment Management</a>
                        <i class="fas fa-chevron-right"></i>
                        <span>Verification</span>
                    </div>
                </div>
            </header>

            <div id="propertyDetails" class="property-details">

                <div class="back-section">
                    <a href="payment_management.php" class="back-button">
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
                            $assignedStaffId = $landTaxRecord['assignedStaffId'] ?? null;
                            $assignedStaffName = $landTaxRecord['assignedStaffName'] ?? null;
                            $assignee = $landTaxRecord['assignee'] ?? null;
                            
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

                    <div class="info-card">
                        <h3>Bill Information</h3>
                        <div class="info-grid">
                            <?php if (isset($billData['bill_id'])): ?>
                            <div class="info-item">
                                <span class="info-label">Bill ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($billData['bill_id'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_type'])): ?>
                            <div class="info-item">
                                <span class="info-label">Bill Type:</span>
                                <span class="info-value"><?php echo htmlspecialchars(ucfirst($billData['bill_type']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_taxId'])): ?>
                            <div class="info-item">
                                <span class="info-label">Tax ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($billData['bill_taxId'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($billData['userId'])): ?>
                            <div class="info-item">
                                <span class="info-label">User ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($billData['userId'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_amount'])): ?>
                            <div class="info-item">
                                <span class="info-label">Bill Amount:</span>
                                <span class="info-value"><?php echo $rtCurrency($billData['bill_amount']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_status'])): ?>
                            <div class="info-item">
                                <span class="info-label">Bill Status:</span>
                                <span class="info-value"><?php echo htmlspecialchars(ucfirst($billData['bill_status']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_createdAt'])): ?>
                            <div class="info-item">
                                <span class="info-label">Created At:</span>
                                <span class="info-value"><?php echo htmlspecialchars($billData['bill_createdAt'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($refundResult): ?>

                    <div class="info-card" style="margin-top: 24px;">

                        <h3>Refund Detection Analysis</h3>

                        <div class="info-grid">

                            <?php 

                            $refundStatus = $refundResult['status'] ?? 'UNKNOWN';

                            $statusClass = '';

                            $statusIcon = '';

                            

                            switch ($refundStatus) {

                                case 'REFUND_REQUIRED':

                                    $statusClass = 'color: #10b981; font-weight: 600;';

                                    $statusIcon = '<i class="fas fa-money-bill-wave" style="color: #10b981; margin-right: 8px;"></i>';

                                    break;

                                case 'UNDERPAID':

                                    $statusClass = 'color: #ef4444; font-weight: 600;';

                                    $statusIcon = '<i class="fas fa-exclamation-triangle" style="color: #ef4444; margin-right: 8px;"></i>';

                                    break;

                                case 'SETTLED':

                                    $statusClass = 'color: #3b82f6; font-weight: 600;';

                                    $statusIcon = '<i class="fas fa-check-circle" style="color: #3b82f6; margin-right: 8px;"></i>';

                                    break;

                                case 'NO_RATE_FOUND':

                                case 'UNKNOWN':

                                default:

                                    $statusClass = 'color: #6b7280; font-weight: 600;';

                                    $statusIcon = '<i class="fas fa-question-circle" style="color: #6b7280; margin-right: 8px;"></i>';

                                    break;

                            }

                            ?>

                            <div class="info-item" style="grid-column: 1 / -1;">

                                <span class="info-label">Status:</span>

                                <span class="info-value" style="<?php echo $statusClass; ?>">

                                    <?php echo $statusIcon; ?>

                                    <?php echo htmlspecialchars($refundStatus, ENT_QUOTES, 'UTF-8'); ?>

                                </span>

                            </div>

                            

                            <?php if (!empty($refundResult['message'])): ?>

                            <div class="info-item" style="grid-column: 1 / -1;">

                                <span class="info-label">Message:</span>

                                <span class="info-value"><?php echo htmlspecialchars($refundResult['message'], ENT_QUOTES, 'UTF-8'); ?></span>

                            </div>

                            <?php endif; ?>

                            

                            <?php if (isset($refundResult['requiredAmount'])): ?>

                            <div class="info-item">

                                <span class="info-label">Required Amount:</span>

                                <span class="info-value"><?php echo $rtCurrency($refundResult['requiredAmount']); ?></span>

                            </div>

                            <?php endif; ?>

                            

                            <?php if (isset($refundResult['paidAmount'])): ?>

                            <div class="info-item">

                                <span class="info-label">Paid Amount:</span>

                                <span class="info-value"><?php echo $rtCurrency($refundResult['paidAmount']); ?></span>

                            </div>

                            <?php endif; ?>

                            

                            <?php if (isset($refundResult['refundAmount'])): ?>

                            <div class="info-item">

                                <span class="info-label">Refund Amount:</span>

                                <span class="info-value" style="color: #10b981; font-weight: 600;">

                                    <?php echo $rtCurrency($refundResult['refundAmount']); ?>

                                </span>

                            </div>

                            <?php endif; ?>

                            

                            <?php if (isset($refundResult['amountDue'])): ?>

                            <div class="info-item">

                                <span class="info-label">Amount Due:</span>

                                <span class="info-value" style="color: #ef4444; font-weight: 600;">

                                    <?php echo $rtCurrency($refundResult['amountDue']); ?>

                                </span>

                            </div>

                            <?php endif; ?>

                            

                            <?php if (!empty($refundResult['reason'])): ?>

                            <div class="info-item" style="grid-column: 1 / -1;">

                                <span class="info-label">Reason:</span>

                                <span class="info-value" style="color: #6b7280; font-style: italic;">

                                    <?php echo htmlspecialchars($refundResult['reason'], ENT_QUOTES, 'UTF-8'); ?>

                                </span>

                            </div>

                            <?php endif; ?>

                        </div>

                    </div>

                    <?php endif; ?>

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

                <div class="action-section" style="background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-top: 16px;">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">
                        <i class="fas fa-gavel" style="color: #3b82f6; margin-right: 8px;"></i>
                        Review and Action
                    </h3>
                    <div class="action-buttons" style="display: flex; flex-wrap: wrap; gap: 12px;">
                        <button class="action-btn" id="btnInitialRefund" style="background: #f59e0b; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(245, 158, 11, 0.2);">
                            <i class="fas fa-money-bill-wave"></i>
                            Initial Refund
                        </button>
                        <button class="action-btn" id="btnRequestAmount" style="background: #3b82f6; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(59, 130, 246, 0.2);">
                            <i class="fas fa-envelope"></i>
                            Request Amount
                        </button>
                        <a href="payment_management.php" class="action-btn" style="background: #6b7280; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; text-decoration: none;">
                            <i class="fas fa-times"></i>
                            Cancel
                        </a>
                    </div>
                </div>

            </div>
                
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script>
        window.recordId = <?php echo json_encode($recordId); ?>;
        window.serverLandTaxData = <?php echo json_encode([$landTaxRecord], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.refundResult = <?php echo json_encode($refundResult ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
    <script src="../js/payment_land.js"></script>
</body>
</html>

