<?php
require '../component/require.php';
require '../config/database.php';

$recordId = $_GET['id'] ?? null;

if (!$recordId) {
    header('Location: payment_management.php');
    exit;
}

function normalizeValue($value)
{
    if ($value instanceof MongoDB\BSON\ObjectId) {
        return (string) $value;
    }
    if ($value instanceof MongoDB\BSON\UTCDateTime) {
        $milliseconds = (int) (string) $value;
        $seconds = floor($milliseconds / 1000);
        return date('Y-m-d', $seconds);
    }
    if (is_object($value)) {
        $className = get_class($value);
        if (strpos($className, 'Int64') !== false || strpos($className, 'Int32') !== false) {
            return (int) (string) $value;
        }
        if (strpos($className, 'Decimal128') !== false) {
            return (float) (string) $value;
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

$billData = null;
$assessmentTaxRecord = null;
$userData = null;

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $billCollection = $db->bill;
    $usersCollection = $db->users;
    $assessmentTaxCollection = $db->assessment_tax;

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

    if (!$billDoc) {
        $billDoc = $billCollection->findOne(['bill_id' => $recordId]);
    }

    if (!$billDoc) {
        error_log("Bill not found with ID: " . $recordId);
        header('Location: payment_management.php?error=notfound');
        exit;
    }

    $billData = [];
    foreach ($billDoc as $key => $value) {
        $billData[$key] = normalizeValue($value);
    }

    if (isset($billData['bill_amount'])) {
        if (is_array($billData['bill_amount'])) {
            $billData['bill_amount'] = floatval($billData['bill_amount']['$numberDouble'] ?? $billData['bill_amount']['$numberInt'] ?? 0);
        } else {
            $billData['bill_amount'] = floatval($billData['bill_amount']);
        }
    }

    if (isset($billData['bill_createdAt'])) {
        if (is_array($billData['bill_createdAt']) && isset($billData['bill_createdAt']['$date'])) {
            $timestamp = $billData['bill_createdAt']['$date']['$numberLong'] ?? null;
            if ($timestamp) {
                $seconds = (int) floor((int) $timestamp / 1000);
                $billData['bill_createdAt'] = date('Y-m-d H:i:s', $seconds);
            }
        } elseif ($billData['bill_createdAt'] instanceof MongoDB\BSON\UTCDateTime) {
            $milliseconds = (int) (string) $billData['bill_createdAt'];
            $seconds = floor($milliseconds / 1000);
            $billData['bill_createdAt'] = date('Y-m-d H:i:s', $seconds);
        }
    }

    $billUserId = $billData['userId'] ?? null;
    $billTaxId = $billData['bill_taxId'] ?? null;

    if ($billUserId || $billTaxId) {
        try {
            $userDoc = null;

            if ($billUserId) {
                $cleanUserId = preg_replace('/[-\s]/', '', (string) $billUserId);

                if (preg_match('/^[a-f0-9]{24}$/i', $cleanUserId)) {
                    try {
                        $userDoc = $usersCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($cleanUserId)]);
                    } catch (Exception $e) {
                        $userDoc = $usersCollection->findOne(['_id' => $cleanUserId]);
                    }
                }

                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userId' => $billUserId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userId' => $cleanUserId]);
                }
            }

            if (!$userDoc && $billTaxId) {
                $cleanTaxId = preg_replace('/[-\s]/', '', (string) $billTaxId);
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

    if ($billUserId || $billTaxId) {
        try {
            $assessmentTaxQuery = [];

            if ($billUserId) {
                $assessmentTaxQuery['userId'] = $billUserId;
            }

            if ($billTaxId) {
                $assessmentTaxQuery['taxpayerId'] = $billTaxId;
            }

            if ($billUserId && $billTaxId) {
                $assessmentTaxQuery = [
                    '$or' => [
                        ['userId' => $billUserId],
                        ['taxpayerId' => $billTaxId]
                    ]
                ];
            }

            if (!empty($assessmentTaxQuery)) {
                $assessmentTaxDoc = $assessmentTaxCollection->findOne($assessmentTaxQuery, ['sort' => ['_id' => -1]]);

                if ($assessmentTaxDoc) {
                    $assessmentTaxRecord = [];
                    foreach ($assessmentTaxDoc as $key => $value) {
                        $normalizedValue = normalizeValue($value);
                        $assessmentTaxRecord[$key] = $normalizedValue;
                        if ($key === 'annualTax') {
                            $assessmentTaxRecord['annual_taxl'] = $normalizedValue;
                            $assessmentTaxRecord['annual_tax'] = $normalizedValue;
                        }
                    }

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

                    if (empty($assessmentTaxRecord['taxpayerId']) && !empty($assessmentTaxRecord['userId'])) {
                        $assessmentTaxRecord['taxpayerId'] = $assessmentTaxRecord['userId'];
                    }
                }
            }
        } catch (Exception $e) {
            error_log("Error fetching assessment tax data: " . $e->getMessage());
        }
    }

} catch (Exception $e) {
    error_log("Error fetching bill record: " . $e->getMessage());
    header('Location: payment_management.php?error=fetch');
    exit;
}
function detectAssessmentRefund($db, $record, $billData = null)
{

    $val = function ($k) use ($record) {
        $v = $record[$k] ?? 0;
        if (is_array($v))
            $v = $v['$numberInt'] ?? $v['$numberDouble'] ?? 0;
        return floatval($v);
    };

    $council = trim($record['council'] ?? '');
    $specificType = trim($record['type'] ?? '');
    $monthlyRental = $val('rental');

    // Get actual amount paid from bill table (bill_amount) - this is what user actually paid
    $userPaidTax = 0;
    if ($billData && isset($billData['bill_amount'])) {
        $rawBillAmount = $billData['bill_amount'];
        if (is_array($rawBillAmount)) {
            $rawBillAmount = $rawBillAmount['$numberDouble'] ?? $rawBillAmount['$numberInt'] ?? 0;
        }
        $userPaidTax = floatval($rawBillAmount);
    } else {
        // Fallback: use annual_taxl if bill_amount not available
        $userPaidTax = $val('annual_taxl');
    }

    $dbPropertyType = 'residential';
    $commercialKeywords = ['shop', 'office', 'retail', 'mall', 'hotel', 'commercial', 'biz'];
    $industrialKeywords = ['factory', 'warehouse', 'plant', 'industrial', 'kilang'];

    foreach ($commercialKeywords as $kw) {
        if (stripos($specificType, $kw) !== false)
            $dbPropertyType = 'commercial';
    }
    foreach ($industrialKeywords as $kw) {
        if (stripos($specificType, $kw) !== false)
            $dbPropertyType = 'industrial';
    }
    $rateDoc = $db->assessmentTaxRates->findOne([
        'council' => new MongoDB\BSON\Regex('^' . preg_quote($council) . '$', 'i'),
        'propertyType' => new MongoDB\BSON\Regex('^' . preg_quote($dbPropertyType) . '$', 'i')
    ]);

    if (!$rateDoc) {
        return [
            "status" => "ERROR",
            "message" => "No rate found for $council ($dbPropertyType). Check Database."
        ];
    }

    $rawRate = $rateDoc['rate'] ?? 0;
    if (is_array($rawRate))
        $rawRate = $rawRate['$numberDouble'] ?? $rawRate['$numberInt'] ?? 0;
    $ratePercent = floatval($rawRate);

    $annualValue = $monthlyRental * 12;
    $officialTax = $annualValue * ($ratePercent / 100);

    $difference = $userPaidTax - $officialTax;
    $epsilon = 0.50;

    if ($difference > $epsilon) {
        return [
            "status" => "REFUND_REQUIRED",
            "message" => "Refund Required. User paid RM $userPaidTax, but official tax is RM " . number_format($officialTax, 2),
            "refundAmount" => round($difference, 2),
            "officialTax" => round($officialTax, 2),
            "userPaid" => round($userPaidTax, 2),
            "details" => "Rent: RM $monthlyRental/mo | Rate: $ratePercent%"
        ];
    } elseif ($difference < -$epsilon) {
        return [
            "status" => "PAYMENT_REQUIRED",
            "message" => "Underpaid. Official tax is RM " . number_format($officialTax, 2),
            "amountDue" => round(abs($difference), 2),
            "officialTax" => round($officialTax, 2),
            "userPaid" => round($userPaidTax, 2),
            "details" => "Rent: RM $monthlyRental/mo | Rate: $ratePercent%"
        ];
    }

    return [
        "status" => "SETTLED",
        "message" => "Assessment Tax is correct.",
        "officialTax" => round($officialTax, 2),
        "userPaid" => round($userPaidTax, 2)
    ];
}

$refundResult = detectAssessmentRefund($db, $assessmentTaxRecord, $billData);

$rtValue = function ($key, $default = '-') use ($assessmentTaxRecord) {
    return htmlspecialchars($assessmentTaxRecord[$key] ?? $default, ENT_QUOTES, 'UTF-8');
};

$rtCurrency = function ($amount) {
    return 'RM ' . number_format((float) $amount, 2);
};

$rtDate = function ($dateStr) {
    if (!$dateStr || $dateStr === '-')
        return '-';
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
            $currentUserId = (string) $currentStaff['_id'];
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Assessment Tax Verification — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/assessment_tax.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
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
                        <a href="tax_management.php" class="breadcrumb-link">Tax Management</a><i
                            class="fas fa-chevron-right"></i>
                        <a href="payment_management.php" class="breadcrumb-link">Payment Management</a><i
                            class="fas fa-chevron-right"></i>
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
                <div class="back-section"
                    style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <a href="payment_management.php" class="back-button"
                        style="margin-bottom: 16px; display: inline-block;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Assessment Tax List
                    </a>
                    <div class="record-header"
                        style="display: flex; justify-content: space-between; align-items: center; margin-top: 0;">
                        <h2 style="font-size: 24px; font-weight: 600; color: #1f2937; margin: 0;">Property Assessment
                            Tax - <?php echo htmlspecialchars($propertyOwner, ENT_QUOTES, 'UTF-8'); ?></h2>
                        <div class="record-status">
                            <?php echo $statusBadge; ?>
                        </div>
                    </div>
                </div>

                <div class="record-info-section"
                    style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <div class="info-card">
                        <h3>Taxpayer Information</h3>
                        <div class="info-grid">
                            <div class="info-item">
                                <span class="info-label">Taxpayer ID:</span>
                                <span
                                    class="info-value"><?php echo $rtValue('taxpayerId', $rtValue('userId')); ?></span>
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
                                    <span
                                        class="info-value"><?php echo $rtValue('name', $rtValue('propertyOwner')); ?></span>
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
                                    // Check multiple possible field names (database may use different naming conventions)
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
                                        $annualTax = (float) $annualTax;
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
                                        <span
                                            class="info-value"><?php echo htmlspecialchars($assignee['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div class="info-item">
                                        <span class="info-label">Staff ID:</span>
                                        <span
                                            class="info-value"><?php echo htmlspecialchars($assignee['id'] ?? $assessmentTaxRecord['assignedStaffId'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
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

                    <div class="info-card">
                        <h3>Bill Information</h3>
                        <div class="info-grid">
                            <?php if (isset($billData['bill_id'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Bill ID:</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($billData['bill_id'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_type'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Bill Type:</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars(ucfirst($billData['bill_type']), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_taxId'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Tax ID:</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($billData['bill_taxId'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['userId'])): ?>
                                <div class="info-item">
                                    <span class="info-label">User ID:</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($billData['userId'], ENT_QUOTES, 'UTF-8'); ?></span>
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
                                    <span
                                        class="info-value"><?php echo htmlspecialchars(ucfirst($billData['bill_status']), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_createdAt'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Created At:</span>
                                    <span
                                        class="info-value"><?php echo htmlspecialchars($billData['bill_createdAt'], ENT_QUOTES, 'UTF-8'); ?></span>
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
                                    case 'PAYMENT_REQUIRED':
                                        $statusClass = 'color: #ef4444; font-weight: 600;';
                                        $statusIcon = '<i class="fas fa-exclamation-triangle" style="color: #ef4444; margin-right: 8px;"></i>';
                                        break;
                                    case 'SETTLED':
                                        $statusClass = 'color: #3b82f6; font-weight: 600;';
                                        $statusIcon = '<i class="fas fa-check-circle" style="color: #3b82f6; margin-right: 8px;"></i>';
                                        break;
                                    case 'NO_RATE_FOUND':
                                    case 'ERROR':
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
                                        <span
                                            class="info-value"><?php echo htmlspecialchars($refundResult['message'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php endif; ?>

                                <?php if (isset($refundResult['requiredAmount']) || isset($refundResult['officialTax'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Required Amount:</span>
                                        <span
                                            class="info-value"><?php echo $rtCurrency($refundResult['requiredAmount'] ?? $refundResult['officialTax'] ?? 0); ?></span>
                                    </div>
                                <?php endif; ?>

                                <?php if (isset($refundResult['paidAmount']) || isset($refundResult['userPaid'])): ?>
                                    <div class="info-item">
                                        <span class="info-label">Paid Amount:</span>
                                        <span
                                            class="info-value"><?php echo $rtCurrency($refundResult['paidAmount'] ?? $refundResult['userPaid'] ?? 0); ?></span>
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

                                <?php if (!empty($refundResult['reason']) || !empty($refundResult['details'])): ?>
                                    <div class="info-item" style="grid-column: 1 / -1;">
                                        <span class="info-label">Reason:</span>
                                        <span class="info-value" style="color: #6b7280; font-style: italic;">
                                            <?php echo htmlspecialchars($refundResult['reason'] ?? $refundResult['details'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="attachments-section"
                    style="background: white; border-radius: 12px; padding: 24px; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">Uploaded
                        Attachments</h3>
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
                                <div class="attachment-item" style="cursor: pointer;"
                                    onclick="viewAttachment('<?php echo htmlspecialchars($fileUrl, ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8'); ?>')">
                                    <div class="attachment-icon">
                                        <i class="<?php echo $iconClass; ?>" style="color: #6b7280;"></i>
                                    </div>
                                    <div class="attachment-name"><?php echo htmlspecialchars($fileName, ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                    <?php if (!empty($fileSize)): ?>
                                        <div class="attachment-size"><?php echo htmlspecialchars($fileSize, ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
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

                <div class="action-section"
                    style="background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                    <h3 style="font-size: 18px; font-weight: 600; color: #1f2937; margin: 0 0 16px 0;">
                        <i class="fas fa-gavel" style="color: #3b82f6; margin-right: 8px;"></i>
                        Review and Action
                    </h3>
                    <div class="decision-buttons"
                        style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center;">

                        <!-- Initial Refund -->
                        <button class="action-btn" id="btnInitialRefund" style="background: #f59e0b; color: white; border: none; padding: 12px 24px;
    border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px;">
                            <i class="fas fa-money-bill-wave"></i>
                            Initial Refund
                        </button>

                        <!-- Refund Blockchain -->
                        <a href="blockchain-refund.php?id=<?php echo urlencode($recordId); ?>" class="action-btn" style="background: #7c3aed; color: white; border: none; padding: 12px 24px;
    border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px; text-decoration: none;">
                            <i class="fab fa-ethereum"></i>
                            Refund Blockchain
                        </a>

                        <!-- Request Amount -->
                        <button class="action-btn" id="btnRequestAmount" style="background: #3b82f6; color: white; border: none; padding: 12px 24px;
    border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px;">
                            <i class="fas fa-envelope"></i>
                            Request Amount
                        </button>

                        <!-- Cancel -->
                        <a href="payment_management.php" class="action-btn" style="background: #6b7280; color: white; border: none; padding: 12px 24px;
    border-radius: 8px; font-weight: 600; font-size: 15px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 8px; text-decoration: none;">
                            <i class="fas fa-times"></i>
                            Cancel
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script>
        window.recordId = <?php echo json_encode($recordId); ?>;
        window.serverAssessmentTaxData = <?php echo json_encode([$assessmentTaxRecord], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        window.refundResult = <?php echo json_encode($refundResult ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    </script>
    <script src="../js/payment_assessment.js"></script>
</body>

</html>