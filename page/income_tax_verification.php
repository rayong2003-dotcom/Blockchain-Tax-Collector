<?php 
require '../component/require.php';
require '../config/database.php';


$filingId = $_GET['id'] ?? null;

if (!$filingId) {
    header('Location: income_tax.php');
    exit;
}


$incomeTaxData = null;
try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $efilingsCollection = $db->efilings;
    $usersCollection = $db->users;

    $joinUserData = function($doc, $usersCollection) {
        $taxId = $doc['taxIdentificationNumber'] ?? $doc['userTaxId'] ?? $doc['tin'] ?? null;
        $user = null;

        if ($taxId) {
            try {
                $cleanTaxId = preg_replace('/[-\s]/', '', $taxId);

                $userDoc = $usersCollection->findOne(['userTaxId' => $taxId]);
                if (!$userDoc) $userDoc = $usersCollection->findOne(['userTaxId' => $cleanTaxId]);
                if (!$userDoc) $userDoc = $usersCollection->findOne(['userIC' => $taxId]);
                if (!$userDoc && $cleanTaxId !== $taxId)
                    $userDoc = $usersCollection->findOne(['userIC' => $cleanTaxId]);
                if (!$userDoc) $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $taxId]);

                if ($userDoc) {
                    $userName = $userDoc['userName'] ?? $userDoc['name'] ?? $userDoc['fullName'] ?? '';

                    if (empty($userName)) {
                        foreach ($userDoc as $key => $value) {
                            if (stripos($key, 'name') !== false && is_string($value)) {
                                $userName = $value;
                                break;
                            }
                        }
                    }

                    $user = [
                        'name' => $userName ?: '',
                        'email' => $userDoc['userEmail'] ?? $userDoc['email'] ?? '',
                        'phone' => $userDoc['userPhone'] ?? $userDoc['phone'] ?? '',
                        'address' => $userDoc['userAddress'] ?? $userDoc['address'] ?? '',
                        'ic' => $userDoc['userIC'] ?? $userDoc['ic'] ?? ''
                    ];
                }
            } catch (Exception $e) {}
        }


        if (!$user && isset($doc['userId'])) {
            try {
                $uid = $doc['userId'];
                if (!($uid instanceof MongoDB\BSON\ObjectId)) {
                    if (preg_match('/^[a-f0-9]{24}$/i', (string)$uid)) {
                        $uid = new MongoDB\BSON\ObjectId((string)$uid);
                    } else {
                        return null;
                    }
                }

                $userDoc = $usersCollection->findOne(['_id' => $uid]);

                if ($userDoc) {
                    $user = [
                        'name' => $userDoc['userName'] ?? '',
                        'email' => $userDoc['userEmail'] ?? '',
                        'phone' => $userDoc['userPhone'] ?? '',
                        'address' => $userDoc['userAddress'] ?? '',
                        'ic' => $userDoc['userIC'] ?? ''
                    ];
                }
            } catch (Exception $e) {}
        }

        return $user;
    };

    $formatDate = function($date) {
        if (!$date) return null;
        if (is_string($date)) return $date;

        if ($date instanceof MongoDB\BSON\UTCDateTime) {
            try {
              
                $milliseconds = (int)(string)$date;
                $seconds = floor($milliseconds / 1000);
                $dt = new DateTime();
                $dt->setTimestamp($seconds);
                return $dt->format('c');
            } catch (Exception $e) {
                return null;
            }
        }
        return (string)$date;
    };

// function detectRefundStatus($db, $efilingRecord) {


//         $val = function($key) use ($efilingRecord) {
//             $v = $efilingRecord[$key] ?? 0;
//             if (is_object($v) && method_exists($v, '__toString')) $v = (string)$v;
//             return floatval(str_replace(',', '', $v));
//         };
    
//         $chargeableIncome = $val('chargeableIncome');
//         $declaredTax      = $val('totalTaxCharged'); 
//         $declaredRebate   = $val('totalRebate');
    
//         $assessmentYear = isset($efilingRecord['year']) ? intval($efilingRecord['year']) : 2024;
    
//         $rateDoc = $db->taxRates->findOne([
//             'year' => $assessmentYear,
//             'minIncome' => ['$lte' => $chargeableIncome],
//             'maxIncome' => ['$gte' => $chargeableIncome]
//         ]);
    
//         if (!$rateDoc) {
//             return [
//                 "status" => "ERROR",
//                 "message" => "No tax bracket found for income RM $chargeableIncome"
//             ];
//         }
    
//         $toNum = fn($n) => (is_object($n) && method_exists($n, '__toString')) 
//                             ? floatval((string)$n) : floatval($n);
    
//         $firstAmount   = $toNum($rateDoc['firstAmount']);
//         $cumulativeTax = $toNum($rateDoc['cumulativeTax']);
//         $ratePercent   = $toNum($rateDoc['rate']);
    
//         $excessIncome = $chargeableIncome - $firstAmount;
//         if ($excessIncome < 0) $excessIncome = 0;
    
//         $grossTax = $cumulativeTax + ($excessIncome * ($ratePercent / 100));
    
//         $statutoryRebate = ($chargeableIncome <= 35000) ? 400 : 0;
//         $finalRebate = max($declaredRebate, $statutoryRebate);
    
//         $officialTax = $grossTax - $finalRebate;
//         if ($officialTax < 0) $officialTax = 0;
    
//         $paidTax = $declaredTax; 
    
    
//         $difference = $paidTax - $officialTax;
    
//         if ($difference > 0) {
//             return [
//                 "status" => "REFUND_REQUIRED",
//                 "message" => "Refund Approved.",
//                 "refundAmount" => round($difference, 2),
//                 "finalBill" => round($officialTax, 2),
//                 "paid" => round($paidTax, 2)
//             ];
//         } 
//         elseif ($difference < 0) {
//             return [
//                 "status" => "PAYMENT_REQUIRED",
//                 "message" => "Underpaid. Payment Required.",
//                 "amountDue" => round(abs($difference), 2),
//                 "finalBill" => round($officialTax, 2),
//                 "paid" => round($paidTax, 2)
//             ];
//         }
    
//         return [
//             "status" => "SETTLED",
//             "message" => "Account Balanced.",
//             "finalBill" => round($officialTax, 2),
//             "paid" => round($paidTax, 2)
//         ];
//     }

    $formatIncomeTax = function($doc, $user, $isSingle = false) use ($formatDate, $db) {
        // Assignee
        $assignee = null;
        $accepted = null;
        if (isset($doc['assignee']) && is_array($doc['assignee'])) {
            $assigned = $doc['assignee']['assignedAt'] ?? null;
            $assignee = [
                'id' => (string)($doc['assignee']['id'] ?? ''),
                'name' => $doc['assignee']['name']?? '',
                'assignedAt' => $formatDate($assigned)
            ];
        } elseif (isset($doc['assignedStaffId']) || isset($doc['assignedStaffName'])) {
            $assigned = $doc['assignedAt'] ?? null;
            $assignee = [
                'id' => $doc['assignedStaffId'] ?? '',
                'name' => $doc['assignedStaffName'] ?? '',
                'assignedAt' => $formatDate($assigned)
            ];
        } elseif (!empty($doc['acceptedByName'])) {
            $assigned = $doc['acceptedAt'] ?? null;
            $assignee = [
                'id' => $doc['acceptedById'] ?? '',
                'name' => $doc['acceptedByName'],
                'assignedAt' => $formatDate($assigned),
                'type' => 'accepted'
            ];
        } elseif (isset($doc['status']) && strtolower($doc['status']) === 'approved' && !empty($doc['approvedByName'])) {
            $assigned = $doc['approvedAt'] ?? null;
            $assignee = [
                'id' => $doc['approvedById'] ?? $doc['approvedBy'] ?? '',
                'name' => $doc['approvedByName'],
                'assignedAt' => $formatDate($assigned),
                'type' => 'approved'
            ];
        } elseif (isset($doc['status']) && strtolower($doc['status']) === 'rejected' && !empty($doc['rejectedByName'])) {
            $assigned = $doc['rejectedAt'] ?? null;
            $assignee = [
                'id' => $doc['rejectedById'] ?? $doc['rejectedBy'] ?? '',
                'name' => $doc['rejectedByName'],
                'assignedAt' => $formatDate($assigned),
                'type' => 'rejected'
            ];
        }

        // Attachments
        $attachments = [];
        if (!empty($doc['attachments']) && is_array($doc['attachments'])) {
            foreach ($doc['attachments'] as $att) {
                $attachments[] = [
                    'name' => $att['name'] ?? '',
                    'required' => $att['required'] ?? false,
                    'present' => $att['present'] ?? false,
                    'size' => $att['size'] ?? '',
                    'url' => $att['url'] ?? '',
                    'uploadedAt' => isset($att['uploadedAt'])
                        ? $formatDate($att['uploadedAt'])
                        : null
                ];
            }
        }

        // Filing ID
        $filingId = $doc['filingId'] ?? $doc['efilingId'] ?? '';

        // Totals
        $totalIncome = $doc['totalIncome'] ?? 
            (floatval($doc['incomeEmployment'] ?? 0) +
             floatval($doc['incomeRents'] ?? 0) +
             floatval($doc['incomeOther'] ?? 0));

        $totalRelief = $doc['totalRelief'] ?? $doc['totalTaxRelief'] ??
            (floatval($doc['reliefMedical'] ?? 0) +
             floatval($doc['reliefBasic'] ?? 0) +
             floatval($doc['reliefDisabled'] ?? 0) +
             floatval($doc['reliefEducation'] ?? 0) +
             floatval($doc['reliefInsurance'] ?? 0) +
             floatval($doc['reliefEpf'] ?? 0));

        // FINAL CLEAN OBJECT
        $incomeTax = [
            '_id' => (string)$doc['_id'],
            'id' => $filingId,
            'filingId' => $filingId,
            'incomeTaxId' => $filingId,

            'category' => $doc['category'] ?? '',
            'submittedAt' => $formatDate($doc['submittedAt'] ?? $doc['createdAt'] ?? null),
            'status' => isset($doc['status']) ? strtolower($doc['status']) : 'pending',
            'approvedById' => $doc['approvedById'] ?? $doc['approvedBy'] ?? '',
            'approvedByName' => $doc['approvedByName'] ?? '',
            'approvedAt' => $formatDate($doc['approvedAt'] ?? null),
            'rejectedById' => $doc['rejectedById'] ?? $doc['rejectedBy'] ?? '',
            'rejectedByName' => $doc['rejectedByName'] ?? '',
            'rejectedAt' => $formatDate($doc['rejectedAt'] ?? null),
            'needsInfoById' => $doc['needsInfoById'] ?? $doc['needsInfoBy'] ?? '',
            'needsInfoByName' => $doc['needsInfoByName'] ?? '',
            'needsInfoAt' => $formatDate($doc['needsInfoAt'] ?? null),
            'needsInfoDescription' => $doc['needsInfoDescription'] ?? '',
            'needsInfoFiles' => $doc['needsInfoFiles'] ?? [],
            'lastDecisionById' => $doc['lastDecisionById'] ?? '',
            'lastDecisionByName' => $doc['lastDecisionByName'] ?? '',
            'lastDecisionAt' => $formatDate($doc['lastDecisionAt'] ?? null),

            'assignee' => $assignee,
            'attachments' => $attachments,

            'taxpayer' => $user,
            'taxIdentificationNumber' => $doc['taxIdentificationNumber'] ?? '',
            'userTaxId' => $doc['userTaxId'] ?? '',
            'tin' => $doc['tin'] ?? '',
            'ic' => $doc['ic'] ?? '',
            'name' => $doc['name'] ?? ($user['name'] ?? ''),
            
            'birthDate' => $doc['birthDate'] ?? '',
            'gender' => $doc['gender'] ?? '',
            'maritalStatus' => $doc['maritalStatus'] ?? '',
            'marriedDate' => $doc['marriedDate'] ?? null,
            'address' => $doc['address'] ?? '',
            'postcode' => $doc['postcode'] ?? '',
            'city' => $doc['city'] ?? '',
            'state' => $doc['state'] ?? '',

            // Income & relief
            'incomeEmployment' => $doc['incomeEmployment'] ?? '0',
            'incomeRents' => $doc['incomeRents'] ?? '0',
            'incomeOther' => $doc['incomeOther'] ?? '0',

            'reliefMedical' => $doc['reliefMedical'] ?? '0',
            'reliefBasic' => $doc['reliefBasic'] ?? '0',
            'reliefDisabled' => $doc['reliefDisabled'] ?? '0',
            'reliefEducation' => $doc['reliefEducation'] ?? '0',
            'reliefInsurance' => $doc['reliefInsurance'] ?? '0',
            'reliefEpf' => $doc['reliefEpf'] ?? '0',

            'totalIncome'      => (float)$totalIncome,
            'totalRelief'      => (float)$totalRelief,
            'totalTaxRelief'   => $doc['totalTaxRelief'] ?? (float)$totalRelief,
            'totalAnnualIncome'=> $doc['totalAnnualIncome'] ?? (float)$totalIncome,
            'chargeableIncome' => (float)($doc['chargeableIncome'] ?? $doc['taxableIncome'] ?? 0),
            'totalIncomeTax'   => (float)($doc['totalIncomeTax'] ?? 0),
            'totalRebate'      => (float)($doc['totalRebate'] ?? 0),
            'totalTaxCharged'  => (float)($doc['totalTaxCharged'] ?? 0),

            'userId' => isset($doc['userId']) ? (string)$doc['userId'] : null,
            
            // 'refundStatus' => detectRefundStatus($db, [
            //     'chargeableIncome' => (float)($doc['chargeableIncome'] ?? $doc['taxableIncome'] ?? 0),
            //     'pcbAmount' => (float)($doc['pcbAmount'] ?? 0),
            //     'totalTaxCharged' => (float)($doc['totalTaxCharged'] ?? 0),
            //     'totalRebate' => (float)($doc['totalRebate'] ?? 0)
            // ]),

            'createdAt' => $formatDate($doc['createdAt'] ?? null),
            'updatedAt' => $formatDate($doc['updatedAt'] ?? null)
        ];

        // Debug only for list
        if (!$isSingle) {
            $incomeTax['_debug'] = [
                'hasTaxId' => !empty($doc['taxIdentificationNumber'] ?? $doc['userTaxId'] ?? $doc['tin'] ?? null),
                'taxIdValue' => $doc['taxIdentificationNumber'] ?? $doc['userTaxId'] ?? $doc['tin'] ?? null,
                'hasUser' => !empty($user),
                'userId' => $incomeTax['userId']
            ];
        } else {
            $incomeTax['audit'] = $doc['audit'] ?? [];
        }

        return $incomeTax;
    };

    $doc = null;
    
    if (preg_match('/^[a-f0-9]{24}$/i', $filingId)) {
        try {
            $doc = $efilingsCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($filingId)]);
        } catch (Exception $e) {
            $doc = $efilingsCollection->findOne(['_id' => $filingId]);
        }
    }
    
    if (!$doc) {
        $doc = $efilingsCollection->findOne(['filingId' => $filingId]);
    }
    
    if (!$doc) {
        $doc = $efilingsCollection->findOne(['efilingId' => $filingId]);
    }
    
    if (!$doc) {
        $doc = $efilingsCollection->findOne(['id' => $filingId]);
    }
    
    if (!$doc) {
        error_log("Income tax filing not found with ID: " . $filingId);
        header('Location: income_tax.php?error=notfound');
        exit;
    }

    $user = $joinUserData($doc, $usersCollection);
    
    // Debug: Log status value
    error_log("Status value: " . ($doc['status'] ?? 'NOT SET'));
    error_log("Status type: " . gettype($doc['status'] ?? null));
    
    $incomeTaxData = $formatIncomeTax($doc, $user, true);

} catch (Exception $e) {
    error_log("Error fetching income tax filing: " . $e->getMessage());
    header('Location: income_tax.php?error=fetch');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Income Tax Verification — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/efiling_approval.css" />
    <link rel="stylesheet" href="../css/efiling_verification.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
            require '../component/require.php';   
            include '../reuse/sidebarPage.php'; 
        ?>

        <!-- Main Content -->
        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <a href="income_tax.php" class="breadcrumb-link">Income Tax</a><i class="fas fa-chevron-right"></i>
                        <span>Verification</span>
                    </div>
                </div>
                <div class="header-right">
                    <div class="notification-bell"><i class="fas fa-bell"></i><span class="notification-badge">2</span></div>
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

            <div class="verification-container">
                <!-- Back Button -->
                <a href="income_tax.php" class="back-button">
                    <i class="fas fa-arrow-left"></i>
                    Back to Income Tax
                </a>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <!-- Filing Header -->
                <div class="filing-header">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <div>
                            <h1 id="filingTitle">Income Tax Verification</h1>
                            <p id="filingSubtitle">Review and verify income tax details and attachments</p>
                        </div>
                        <div class="status-indicator" id="filingStatusBadge">
                            <i class="fas fa-circle"></i>
                            <span id="filingStatusText">Loading...</span>
                        </div>
                    </div>
                    
                    <div class="filing-info">
                        <div class="info-card">
                            <h4>Filing ID</h4>
                            <p id="filingId">-</p>
                        </div>
                        <div class="info-card">
                            <h4>Taxpayer</h4>
                            <p id="taxpayerName">-</p>
                        </div>
                        <div class="info-card">
                            <h4>Category</h4>
                            <p id="filingCategory">Income Tax</p>
                        </div>
                        <div class="info-card">
                            <h4>Submitted Date</h4>
                            <p id="submittedDate">-</p>
                        </div>
                        <div class="info-card">
                            <h4>Assignee</h4>
                            <p id="assigneeName">-</p>
                        </div>
                        <div class="info-card">
                            <h4>User ID</h4>
                            <p id="taxpayerEmail">-</p>
                        </div>
                    </div>
                </div>

                <!-- Income Tax Details Section -->
                <div class="attachments-section">
                    <h3 style="margin: 0 0 20px 0; color: #1f2937;">Income Tax Details</h3>
                    <div id="efilingDetailsList">
                    </div>
                </div>

                <?php 
                $currentStatus = strtolower($incomeTaxData['status'] ?? 'pending');
                $isApproved = in_array($currentStatus, ['approved', 'complete']);
                $isRefunded = in_array($currentStatus, ['refunded', 'refund', 'refund_processing']);
                $showDecisionSection = !$isRefunded;
                ?>
                <?php if ($showDecisionSection): ?>
                <div class="decision-section">
                    <h3 style="margin: 0 0 20px 0; color: #1f2937;">Verification Decision</h3>
                    
                    <div id="needsInfoFilesSection" style="display: none; margin-bottom: 24px; padding: 20px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                        <h4 style="margin: 0 0 12px 0; color: #1f2937; font-size: 16px; font-weight: 600;">
                            <i class="fas fa-info-circle" style="color: #3b82f6; margin-right: 8px;"></i>
                            Requested Information Files
                        </h4>
                        <div id="needsInfoDescription" style="margin-bottom: 16px; padding: 12px; background: white; border-radius: 6px; color: #374151; font-size: 14px; line-height: 1.5;"></div>
                        <div id="needsInfoFilesList" style="display: grid; gap: 12px;">
                        </div>
                    </div>
                    
                    <div class="decision-buttons" style="flex-wrap: wrap; gap: 12px;">
                        <?php 
                        $disabledAttr = $isApproved ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : '';
                        ?>
                        <button class="action-btn primary" id="btnApprove" <?php echo $disabledAttr; ?>>
                            <i class="fas fa-check"></i>
                            Approve
                        </button>
                        <button class="action-btn tertiary" id="btnReject" <?php echo $disabledAttr; ?>>
                            <i class="fas fa-times"></i>
                            Reject
                        </button>
                        <button class="action-btn secondary" id="btnRequestInfo" <?php echo $disabledAttr; ?> style="background: #3b82f6; color: white; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease;">
                            <i class="fas fa-info-circle"></i>
                            Request More Information
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Pass PHP data to JavaScript -->
    <script>
        window.serverIncomeTaxData = <?php echo json_encode($incomeTaxData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.filingId = <?php echo json_encode($filingId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    
    <script src="../js/script.js"></script>
    <script src="../js/income_tax_verification.js"></script>

</body>
</html>
