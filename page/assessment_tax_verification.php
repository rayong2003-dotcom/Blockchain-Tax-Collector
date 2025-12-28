<?php
require '../component/require.php';
require '../config/database.php';

$recordId = $_GET['id'] ?? null;

if (!$recordId) {
    header('Location: assessment_tax.php');
    exit;
}

$assessmentTaxRecord = null;
try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $collection = $db->assessment_tax;
    $usersCollection = $db->users;
    
    try {
        if (preg_match('/^[a-f0-9]{24}$/i', $recordId)) {
            $record = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($recordId)]);
        } else {
            $record = $collection->findOne(['_id' => $recordId]);
        }
    } catch (Exception $e) {
        $record = null;
    }
    
    if (!$record) {
        $record = $collection->findOne(['id' => $recordId]);
    }
    
    if (!$record) {
        $record = $collection->findOne(['userId' => $recordId]);
    }
    
    if (!$record) {
        error_log("Assessment tax record not found with ID: " . $recordId);
        header('Location: assessment_tax.php?error=notfound');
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

    $assessmentTaxRecord = [];
    foreach ($record as $key => $value) {
        $normalizedValue = normalizeValue($value);
        $assessmentTaxRecord[$key] = $normalizedValue;
        if ($key === 'annualTax') {
            $assessmentTaxRecord['annual_taxl'] = $normalizedValue;
            $assessmentTaxRecord['annual_tax'] = $normalizedValue;
        }
    }

    $userData = null;
    $userId = $assessmentTaxRecord['userId'] ?? null;
    
    if ($userId) {
        try {
            $userDoc = null;
            
            // Try to find by userId
            if ($userId) {
                $cleanUserId = preg_replace('/[-\s]/', '', $userId);
                $userDoc = $usersCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($userId)]);
                if (!$userDoc && preg_match('/^[a-f0-9]{24}$/i', $cleanUserId)) {
                    $userDoc = $usersCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($cleanUserId)]);
                }
                if (!$userDoc) $userDoc = $usersCollection->findOne(['userTaxId' => $userId]);
                if (!$userDoc) $userDoc = $usersCollection->findOne(['userTaxId' => $cleanUserId]);
                if (!$userDoc) $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $userId]);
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
    
    // Override with user data if available
    if ($userData && !empty($userData['name'])) {
        if (!isset($assessmentTaxRecord['name']) || empty($assessmentTaxRecord['name'])) {
            $assessmentTaxRecord['name'] = $userData['name'];
        }
        if (!empty($userData['email']) && !isset($assessmentTaxRecord['email'])) {
            $assessmentTaxRecord['email'] = $userData['email'];
        }
        if (!empty($userData['phone']) && !isset($assessmentTaxRecord['phone'])) {
            $assessmentTaxRecord['phone'] = $userData['phone'];
        }
        if (!empty($userData['address']) && !isset($assessmentTaxRecord['address'])) {
            $assessmentTaxRecord['address'] = $userData['address'];
        }
        if (!empty($userData['icNumber']) && !isset($assessmentTaxRecord['icNumber'])) {
            $assessmentTaxRecord['icNumber'] = $userData['icNumber'];
        }
        if (!empty($userData['taxpayerId']) && !isset($assessmentTaxRecord['taxpayerId'])) {
            $assessmentTaxRecord['taxpayerId'] = $userData['taxpayerId'];
        }
    }
    
    // Map userId to taxpayerId if taxpayerId is not set
    if (empty($assessmentTaxRecord['taxpayerId']) && !empty($assessmentTaxRecord['userId'])) {
        $assessmentTaxRecord['taxpayerId'] = $assessmentTaxRecord['userId'];
    }

} catch (Exception $e) {
    error_log("Error fetching assessment tax record: " . $e->getMessage());
    header('Location: assessment_tax.php?error=fetch');
    exit;
}
// function detectAssessmentRefund($db, $record) {
    
//     $val = function($k) use ($record) {
//         $v = $record[$k] ?? 0;
//         if (is_array($v)) $v = $v['$numberInt'] ?? $v['$numberDouble'] ?? 0;
//         return floatval($v);
//     };

//     $council       = trim($record['council'] ?? '');
//     $specificType  = trim($record['type'] ?? '');   
//     $monthlyRental = $val('rental');               
//     $userPaidTax   = $val('annual_taxl');        

//     $dbPropertyType = 'residential'; 
//     $commercialKeywords = ['shop', 'office', 'retail', 'mall', 'hotel', 'commercial', 'biz'];
//     $industrialKeywords = ['factory', 'warehouse', 'plant', 'industrial', 'kilang'];
    
//     foreach ($commercialKeywords as $kw) {
//         if (stripos($specificType, $kw) !== false) $dbPropertyType = 'commercial';
//     }
//     foreach ($industrialKeywords as $kw) {
//         if (stripos($specificType, $kw) !== false) $dbPropertyType = 'industrial';
//     }
//     $rateDoc = $db->assessmentTaxRates->findOne([
//         'council' => new MongoDB\BSON\Regex('^' . preg_quote($council) . '$', 'i'), 
//         'propertyType' => new MongoDB\BSON\Regex('^' . preg_quote($dbPropertyType) . '$', 'i')
//     ]);

//     if (!$rateDoc) {
//         return [
//             "status" => "ERROR", 
//             "message" => "No rate found for $council ($dbPropertyType). Check Database."
//         ];
//     }

//     // Extract Rate (Handle $numberDouble if present)
//     $rawRate = $rateDoc['rate'] ?? 0;
//     if (is_array($rawRate)) $rawRate = $rawRate['$numberDouble'] ?? $rawRate['$numberInt'] ?? 0;
//     $ratePercent = floatval($rawRate); // e.g. 8.0

//     // 4. PERFORM OFFICIAL MALAYSIA CALCULATION
//     // Annual Value = Monthly Rental * 12
//     // Tax = Annual Value * Rate%
//     $annualValue = $monthlyRental * 12; 
//     $officialTax = $annualValue * ($ratePercent / 100);

//     // 5. DETECT REFUND
//     $difference = $userPaidTax - $officialTax;
//     $epsilon = 0.50;

//     // SCENARIO A: REFUND REQUIRED
//     if ($difference > $epsilon) {
//         return [
//             "status" => "REFUND_REQUIRED",
//             "message" => "Refund Required. User paid RM $userPaidTax, but official tax is RM " . number_format($officialTax, 2),
//             "refundAmount" => round($difference, 2),
//             "officialTax" => round($officialTax, 2),
//             "userPaid" => round($userPaidTax, 2),
//             "details" => "Rent: RM $monthlyRental/mo | Rate: $ratePercent%"
//         ];
//     }
    
//     // SCENARIO B: UNDERPAID
//     elseif ($difference < -$epsilon) {
//         return [
//             "status" => "PAYMENT_REQUIRED",
//             "message" => "Underpaid. Official tax is RM " . number_format($officialTax, 2),
//             "amountDue" => round(abs($difference), 2),
//             "officialTax" => round($officialTax, 2),
//             "userPaid" => round($userPaidTax, 2),
//             "details" => "Rent: RM $monthlyRental/mo | Rate: $ratePercent%"
//         ];
//     }

//     // SCENARIO C: SETTLED
//     return [
//         "status" => "SETTLED",
//         "message" => "Assessment Tax is correct.",
//         "officialTax" => round($officialTax, 2),
//         "userPaid" => round($userPaidTax, 2)
//     ];
// }

// $refundResult = detectAssessmentRefund($db, $assessmentTaxRecord);

// Helper functions
$rtValue = function($key, $default = '-') use ($assessmentTaxRecord) {
    return htmlspecialchars($assessmentTaxRecord[$key] ?? $default, ENT_QUOTES, 'UTF-8');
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


$currentUserStaffId = null;
$currentUserId = null;
if (isset($_SESSION['user_id'])) {
    try {
        $staffCollection = $db->staff;
        $currentStaff = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION['user_id'])]);
        if ($currentStaff) {
            $currentUserStaffId = $currentStaff['staffID'] ?? null;
            $currentUserId = (string)$currentStaff['_id'];
        }
    } catch (Exception $e) {
        error_log("Error fetching current user: " . $e->getMessage());
    }
}

// Get assigned/accepted staff ID from record
$assignedStaffId = $assessmentTaxRecord['assignedStaffId'] ?? null;
$acceptedById = $assessmentTaxRecord['acceptedById'] ?? null;
if (!empty($assessmentTaxRecord['assignee']) && is_array($assessmentTaxRecord['assignee'])) {
    $assignedStaffId = $assignedStaffId ?? ($assessmentTaxRecord['assignee']['id'] ?? null);
}

// Check if current user is assigned or accepted this job
$isAssignedToCurrentUser = false;
$hasAssignment = !empty($assignedStaffId) || !empty($acceptedById);
if ($currentUserStaffId && $hasAssignment) {
    $isAssignedToCurrentUser = 
        ($assignedStaffId && $assignedStaffId === $currentUserStaffId) ||
        ($acceptedById && $acceptedById === $currentUserStaffId) ||
        ($assignedStaffId && $assignedStaffId === $currentUserId) ||
        ($acceptedById && $acceptedById === $currentUserId);
}

// Extract status and other data
$status = strtolower($assessmentTaxRecord['status'] ?? 'pending');

$statusBadges = [
    'pending' => '<span class="status-badge pending">PENDING</span>',
    'assigned' => '<span class="status-badge assigned">ASSIGNED</span>',
    'needs_info' => '<span class="status-badge needs-info">NEEDS INFO</span>',
    'approved' => '<span class="status-badge approved">APPROVED</span>',
    'rejected' => '<span class="status-badge rejected">REJECTED</span>',
    'complete' => '<span class="status-badge complete">COMPLETE</span>',
    'refund_pending' => '<span class="status-badge refund-pending">REFUND PENDING</span>',
    'refund_processing' => '<span class="status-badge refund-processing">REFUND PROCESSING</span>',
    'refund-processing' => '<span class="status-badge refund-processing">REFUND PROCESSING</span>',
    'refund' => '<span class="status-badge refunded">REFUNDED</span>',
    'refunded' => '<span class="status-badge refunded">REFUNDED</span>',
    'initial-refund' => '<span class="status-badge initial-refund">INITIAL REFUND</span>'
];
$statusBadge = $statusBadges[$status] ?? $statusBadges['pending'];

// Get property owner for title
$propertyOwner = $assessmentTaxRecord['propertyOwner'] ?? 'Unknown';
$propertyAddress = $assessmentTaxRecord['address'] ?? 'N/A';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Assessment Tax Verification — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/assessment_tax.css" />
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
                        <a href="assessment_tax.php" class="breadcrumb-link">Assessment Tax</a><i class="fas fa-chevron-right"></i>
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

            <div id="propertyDetails" class="property-details">
                <div class="back-section" style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <a href="assessment_tax.php" class="back-button" style="margin-bottom: 16px; display: inline-block;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Assessment Tax List
                    </a>
                    <div class="record-header" style="display: flex; justify-content: space-between; align-items: center; margin-top: 0;">
                        <h2 style="font-size: 24px; font-weight: 600; color: #1f2937; margin: 0;">Property Assessment Tax - <?php echo htmlspecialchars($propertyOwner, ENT_QUOTES, 'UTF-8'); ?></h2>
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
                                <span class="info-value"><?php echo $rtValue('taxpayerId', $rtValue('userId')); ?></span>
                            </div>
                            <?php if (!empty($assessmentTaxRecord['icNumber'])): ?>
                            <div class="info-item">
                                <span class="info-label">IC Number:</span>
                                <span class="info-value"><?php echo $rtValue('icNumber'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['name']) || !empty($assessmentTaxRecord['propertyOwner'])): ?>
                            <div class="info-item">
                                <span class="info-label">Name:</span>
                                <span class="info-value"><?php echo $rtValue('name', $rtValue('propertyOwner')); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['address'])): ?>
                            <div class="info-item">
                                <span class="info-label">Address:</span>
                                <span class="info-value"><?php echo $rtValue('address'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['phone'])): ?>
                            <div class="info-item">
                                <span class="info-label">Phone:</span>
                                <span class="info-value"><?php echo $rtValue('phone'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['email'])): ?>
                            <div class="info-item">
                                <span class="info-label">Email:</span>
                                <span class="info-value"><?php echo $rtValue('email'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3>Property Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Property Owner:</span>
                                <span class="info-value"><?php echo $rtValue('propertyOwner'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Address:</span>
                                <span class="info-value"><?php echo $rtValue('address'); ?></span>
                            </div>
                            <?php if (!empty($assessmentTaxRecord['postcode'])): ?>
                            <div class="info-item">
                                <span class="info-label">Postcode:</span>
                                <span class="info-value"><?php echo $rtValue('postcode'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['city'])): ?>
                            <div class="info-item">
                                <span class="info-label">City:</span>
                                <span class="info-value"><?php echo $rtValue('city'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['state'])): ?>
                            <div class="info-item">
                                <span class="info-label">State:</span>
                                <span class="info-value"><?php echo $rtValue('state'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['council'])): ?>
                            <div class="info-item">
                                <span class="info-label">Council:</span>
                                <span class="info-value">
                                    <?php 
                                    $council = $assessmentTaxRecord['council'] ?? '';
                                    $councilMap = [
                                        'dbkl' => 'DBKL',
                                        'mbpj' => 'MBPJ',
                                        'mbsa' => 'MBSA',
                                        'mpsj' => 'MBSJ',
                                        'mpkj' => 'MPKJ',
                                        'mpaj' => 'MPAJ',
                                        'mbpp_penang' => 'MBPP',
                                        'mbsp_penang' => 'MBSP',
                                        'mbjb_johor_council' => 'MBJB',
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
                            <?php if (!empty($assessmentTaxRecord['type'])): ?>
                            <div class="info-item">
                                <span class="info-label">Property Type:</span>
                                <span class="info-value"><?php echo $rtValue('type'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3>Assessment Tax Details</h3>
                        <div class="info-grid">
                            <?php if (!empty($assessmentTaxRecord['rental'])): ?>
                            <div class="info-item">
                                <span class="info-label">Monthly Rental:</span>
                                <span class="info-value">
                                    <?php 
                                    $rental = $assessmentTaxRecord['rental'];
                                    if (is_string($rental)) {
                                        $rental = floatval($rental);
                                    }
                                    echo $rtCurrency($rental);
                                    ?>
                                </span>
                            </div>
                            <?php endif; ?>
                            <div class="info-item">
                                <span class="info-label">Annual Tax:</span>
                                <span class="info-value">
                                    <?php 
                                    $annualTax = null;
                                    if (isset($assessmentTaxRecord['annualTax'])) {
                                        $annualTax = $assessmentTaxRecord['annualTax'];
                                    } elseif (isset($assessmentTaxRecord['annual_taxl'])) {
                                        $annualTax = $assessmentTaxRecord['annual_taxl'];
                                    } elseif (isset($assessmentTaxRecord['annual_tax'])) {
                                        $annualTax = $assessmentTaxRecord['annual_tax'];
                                    } else {
                                        $annualTax = 0;
                                    }

                                    // Convert to numeric value (handles Int32, Int64, string, etc.)
                                    if (is_string($annualTax)) {
                                        $annualTax = floatval($annualTax);
                                    } elseif (is_numeric($annualTax)) {
                                        $annualTax = (float)$annualTax;
                                    } else {
                                        $annualTax = 0;
                                    }

                                    echo $rtCurrency($annualTax);
                                    ?>
                                </span>
                            </div>

                            <?php if (!empty($assessmentTaxRecord['status'])): ?>
                            <div class="info-item">
                                <span class="info-label">Status:</span>
                                <span class="info-value"><?php echo $statusBadge; ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($assessmentTaxRecord['assignedStaffId']) || !empty($assessmentTaxRecord['assignee'])): ?>
                            <?php 
                            $assignee = null;
                            if (!empty($assessmentTaxRecord['assignee'])) {
                                $assignee = is_array($assessmentTaxRecord['assignee']) ? $assessmentTaxRecord['assignee'] : [];
                            }
                            ?>
                            <?php if ($assignee && !empty($assignee['name'])): ?>
                            <div class="info-item">
                                <span class="info-label">Assigned Staff:</span>
                                <span class="info-value"><?php echo htmlspecialchars($assignee['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Staff ID:</span>
                                <span class="info-value"><?php echo htmlspecialchars($assignee['id'] ?? $assessmentTaxRecord['assignedStaffId'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php elseif (!empty($assessmentTaxRecord['assignedStaffId'])): ?>
                            <div class="info-item">
                                <span class="info-label">Assigned Staff ID:</span>
                                <span class="info-value"><?php echo $rtValue('assignedStaffId'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

           
                </div>

                <div class="attachments-section" style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">Uploaded Attachments</h3>
                    <div class="attachments-grid">
                        <?php if (!empty($assessmentTaxRecord['attachments']) && is_array($assessmentTaxRecord['attachments']) && count($assessmentTaxRecord['attachments']) > 0): ?>
                            <?php foreach ($assessmentTaxRecord['attachments'] as $attachment): 
                                $fileName = $attachment['name'] ?? 'Document';
                                $fileUrl = $attachment['url'] ?? $attachment['path'] ?? '';
                                $fileSize = $attachment['size'] ?? '';
                                $fileType = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                                
                                $iconClass = 'fas fa-file';
                                if (in_array($fileType, ['pdf'])) {
                                    $iconClass = 'fas fa-file-pdf';
                                } elseif (in_array($fileType, ['jpg', 'jpeg', 'png', 'gif', 'bmp'])) {
                                    $iconClass = 'fas fa-file-image';
                                } elseif (in_array($fileType, ['doc', 'docx'])) {
                                    $iconClass = 'fas fa-file-word';
                                } elseif (in_array($fileType, ['xls', 'xlsx'])) {
                                    $iconClass = 'fas fa-file-excel';
                                }
                                
                                if ($fileUrl && strpos($fileUrl, 'uploads/') === 0) {
                                    $fileUrl = '../' . $fileUrl;
                                }
                            ?>
                            <div class="attachment-item" style="cursor: pointer;" onclick="viewAttachment('<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8'); ?>')">
                                <div class="attachment-icon">
                                    <i class="<?php echo $iconClass; ?>" style="color: #6b7280;"></i>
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

                <div class="action-section" style="background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">Review and Action</h3>
                    <div class="action-buttons">
                        <?php 
                        $isApproved = in_array(strtolower($status), ['approved', 'complete', 'refund_processing', 'refund-processing', 'refund', 'refunded', 'initial-refund']);
                        // Disable buttons if:
                        // 1. Status is final (approved, complete, refund_processing, etc.)
                        // 2. No one is assigned/accepted yet
                        // 3. User is not the assigned/accepted staff
                        $shouldDisable = $isApproved || !$hasAssignment || !$isAssignedToCurrentUser;
                        $disabledAttr = $shouldDisable ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : '';
                        
                        // Show message if not assigned or no assignment exists
                        $showMessage = false;
                        $messageText = '';
                        if (!$isApproved) {
                            if (!$hasAssignment) {
                                $showMessage = true;
                                $messageText = 'This assessment tax record has not been assigned yet. Please assign it to a staff member first.';
                            } elseif (!$isAssignedToCurrentUser) {
                                $showMessage = true;
                                $assignedName = $assessmentTaxRecord['assignedStaffName'] ?? 
                                              ($assessmentTaxRecord['assignee']['name'] ?? null) ?? 
                                              $assessmentTaxRecord['acceptedByName'] ?? 
                                              'another staff member';
                                $messageText = 'This assessment tax record is assigned to ' . htmlspecialchars($assignedName, ENT_QUOTES, 'UTF-8') . '. Only the assigned or accepted staff can make decisions.';
                            }
                        }
                        ?>
                        <?php if ($showMessage): ?>
                        <div style="grid-column: 1 / -1; padding: 12px; background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; margin-bottom: 16px; color: #92400e; font-size: 14px;">
                            <i class="fas fa-info-circle" style="margin-right: 8px;"></i>
                            <?php echo $messageText; ?>
                        </div>
                        <?php endif; ?>
                        <button class="action-btn success" id="btnApprove" <?php echo $disabledAttr; ?>>
                            <i class="fas fa-check-circle"></i>
                            Mark Complete
                        </button>
                        <button class="action-btn warning" id="btnRequestInfo" <?php echo $disabledAttr; ?>>
                            <i class="fas fa-info-circle"></i>
                            Needs Info
                        </button>
                        <button class="action-btn danger" id="btnReject" <?php echo $disabledAttr; ?>>
                            <i class="fas fa-times-circle"></i>
                            Reject
                        </button>
                        <button class="action-btn" id="btnInitialRefund" <?php echo $disabledAttr; ?> style="background: #8b5cf6; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease; box-shadow: 0 2px 4px rgba(139, 92, 246, 0.2);">
                            <i class="fas fa-money-bill-wave"></i>
                            Initial Refund
                        </button>
                    </div>
                </div>

                <?php
                $needsInfoDescription = $assessmentTaxRecord['needsInfoDescription'] ?? null;
                $needsInfoFiles = $assessmentTaxRecord['needsInfoFiles'] ?? $assessmentTaxRecord['needsInfoAttachments'] ?? [];
                $needsInfoAt = $assessmentTaxRecord['needsInfoAt'] ?? null;
                $needsInfoByName = $assessmentTaxRecord['needsInfoByName'] ?? null;
                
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
        window.serverAssessmentTaxData = <?php echo json_encode([$assessmentTaxRecord], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.refundResult = <?php echo json_encode($refundResult ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
    <script src="../js/assessment_tax_verification.js"></script>
</body>
</html>