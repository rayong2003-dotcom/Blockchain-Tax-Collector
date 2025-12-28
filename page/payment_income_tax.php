<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Refund Case Details — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/refund_management.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>
    <div class="dashboard-container">
        <?php
        require '../component/require.php';
        require '../config/database.php';
        include '../reuse/sidebarPage.php';

        $recordId = $_GET['id'] ?? '';

        if (!$recordId) {
            header('Location: payment_management.php');
            exit;
        }

        // Normalize function
        function normalizeBillValue($value)
        {
            if ($value instanceof MongoDB\BSON\ObjectId) {
                return (string) $value;
            }
            if ($value instanceof MongoDB\BSON\UTCDateTime) {
                $milliseconds = (int) (string) $value;
                $seconds = floor($milliseconds / 1000);
                return date('Y-m-d H:i:s', $seconds);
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
                return array_map('normalizeBillValue', $value);
            }
            return $value;
        }

        $billData = null;
        $caseData = null;
        $collectionName = 'efilings';
        $taxCategory = 'income';

        try {
            if (!isset($db)) {
                throw new Exception("Database connection not found.");
            }

            $billCollection = $db->bill;
            $usersCollection = $db->users;
            $efilingsCollection = $db->efilings;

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
                $billData[$key] = normalizeBillValue($value);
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
                        $seconds = (int) floor((int) $timestamp / 1000);
                        $billData['bill_createdAt'] = date('Y-m-d H:i:s', $seconds);
                    }
                } elseif ($billData['bill_createdAt'] instanceof MongoDB\BSON\UTCDateTime) {
                    $milliseconds = (int) (string) $billData['bill_createdAt'];
                    $seconds = floor($milliseconds / 1000);
                    $billData['bill_createdAt'] = date('Y-m-d H:i:s', $seconds);
                }
            }

            // Step 2: Get user information using userId from bill
            $userData = null;
            $billUserId = $billData['userId'] ?? null;

            if ($billUserId) {
                try {
                    $userDoc = null;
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
                            'ic' => $userDoc['userIC'] ?? $userDoc['ic'] ?? '',
                            'userTaxId' => $userDoc['userTaxId'] ?? $userDoc['taxIdentificationNumber'] ?? ''
                        ];
                    }
                } catch (Exception $e) {
                    error_log("Error fetching user data: " . $e->getMessage());
                }
            }

            // Step 3: Get efilings data using bill_taxId
            $billTaxId = $billData['bill_taxId'] ?? null;
            if ($billTaxId) {
                try {
                    $efilingDoc = $efilingsCollection->findOne(['filingId' => $billTaxId], ['sort' => ['_id' => -1]]);
                    if (!$efilingDoc) {
                        $efilingDoc = $efilingsCollection->findOne(['efilingId' => $billTaxId], ['sort' => ['_id' => -1]]);
                    }
                    if (!$efilingDoc) {
                        $efilingDoc = $efilingsCollection->findOne(['id' => $billTaxId], ['sort' => ['_id' => -1]]);
                    }
                    if ($efilingDoc) {
                        $caseData = [];
                        foreach ($efilingDoc as $key => $value) {
                            $caseData[$key] = normalizeBillValue($value);
                        }

                        // Merge user data into caseData if available
                        if ($userData && !empty($userData['name'])) {
                            if (!isset($caseData['name']) || empty($caseData['name'])) {
                                $caseData['name'] = $userData['name'];
                            }
                            if (!empty($userData['email']) && !isset($caseData['email'])) {
                                $caseData['email'] = $userData['email'];
                            }
                            if (!empty($userData['phone']) && !isset($caseData['phone'])) {
                                $caseData['phone'] = $userData['phone'];
                            }
                            if (!empty($userData['address']) && !isset($caseData['address'])) {
                                $caseData['address'] = $userData['address'];
                            }
                            if (!empty($userData['ic']) && !isset($caseData['ic'])) {
                                $caseData['ic'] = $userData['ic'];
                            }
                            if (!empty($userData['userTaxId']) && !isset($caseData['tin'])) {
                                $caseData['tin'] = $userData['userTaxId'];
                                $caseData['taxIdentificationNumber'] = $userData['userTaxId'];
                            }
                        }
                    }
                } catch (Exception $e) {
                    error_log("Error fetching efilings data: " . $e->getMessage());
                }
            }
        } catch (Exception $e) {
            error_log("Error fetching bill record: " . $e->getMessage());
            header('Location: payment_management.php?error=fetch');
            exit;
        }

        if (!$billData) {
            header('Location: payment_management.php?error=notfound');
            exit;
        }

        function normalizeValue($value)
        {
            if ($value instanceof MongoDB\BSON\Int32 || $value instanceof MongoDB\BSON\Int64) {
                return (float) $value->__toString();
            }
            if ($value instanceof MongoDB\BSON\Decimal128) {
                return (float) (string) $value->__toString();
            }
            if ($value instanceof MongoDB\BSON\UTCDateTime) {
                return $value->toDateTime()->format('Y-m-d H:i:s');
            }
            if (is_array($value)) {
                if (isset($value['$numberDouble'])) {
                    return (float) $value['$numberDouble'];
                }
                if (isset($value['$numberInt'])) {
                    return (float) $value['$numberInt'];
                }
                if (isset($value['$date']) && isset($value['$date']['$numberLong'])) {
                    return date('Y-m-d H:i:s', $value['$date']['$numberLong'] / 1000);
                }
            }
            return $value;
        }

        function formatDate($date)
        {
            if (!$date)
                return 'N/A';
            if ($date instanceof MongoDB\BSON\UTCDateTime) {
                return $date->toDateTime()->format('Y-m-d H:i:s');
            }
            if (is_array($date)) {
                if (isset($date['$date']) && isset($date['$date']['$numberLong'])) {
                    return date('Y-m-d H:i:s', $date['$date']['$numberLong'] / 1000);
                }
            }
            if (is_string($date)) {
                return date('Y-m-d H:i:s', strtotime($date));
            }
            return 'N/A';
        }

        function getCategoryDisplayName($category)
        {
            $names = [
                'income' => 'Income Tax',

            ];
            return $names[$category] ?? $category;
        }

        function getStatusDisplayName($status)
        {
            $names = [
                'refund_processing' => 'Refund Processing',
                'refunded' => 'Refunded',
                'refund' => 'Refunded'
            ];
            return $names[$status] ?? ucfirst($status);
        }

        function detectRefundStatus($db, $efilingRecord, $billData = null)
        {
            $val = function ($key) use ($efilingRecord) {
                $v = $efilingRecord[$key] ?? 0;
                if (is_object($v) && method_exists($v, '__toString'))
                    $v = (string) $v;
                return floatval(str_replace(',', '', $v));
            };

            $chargeableIncome = $val('chargeableIncome');
            $declaredRebate = $val('totalRebate');

            // Get actual amount paid from bill table (bill_amount) - this is what user actually paid
            $paidTax = 0;
            if ($billData && isset($billData['bill_amount'])) {
                $rawBillAmount = $billData['bill_amount'];
                if (is_array($rawBillAmount)) {
                    $rawBillAmount = $rawBillAmount['$numberDouble'] ?? $rawBillAmount['$numberInt'] ?? 0;
                }
                $paidTax = floatval($rawBillAmount);
            } else {

                $paidTax = $val('totalTaxCharged');
            }

            $assessmentYear = isset($efilingRecord['year']) ? intval($efilingRecord['year']) : 2024;

            $rateDoc = $db->taxRates->findOne([
                'year' => $assessmentYear,
                'minIncome' => ['$lte' => $chargeableIncome],
                'maxIncome' => ['$gte' => $chargeableIncome]
            ]);

            if (!$rateDoc) {
                return [
                    "status" => "ERROR",
                    "message" => "No tax bracket found for income RM $chargeableIncome"
                ];
            }

            $toNum = fn($n) => (is_object($n) && method_exists($n, '__toString'))
                ? floatval((string) $n) : floatval($n);

            $firstAmount = $toNum($rateDoc['firstAmount']);
            $cumulativeTax = $toNum($rateDoc['cumulativeTax']);
            $ratePercent = $toNum($rateDoc['rate']);

            $excessIncome = $chargeableIncome - $firstAmount;
            if ($excessIncome < 0)
                $excessIncome = 0;

            $grossTax = $cumulativeTax + ($excessIncome * ($ratePercent / 100));

            $statutoryRebate = ($chargeableIncome <= 35000) ? 400 : 0;
            $finalRebate = max($declaredRebate, $statutoryRebate);

            $officialTax = $grossTax - $finalRebate;
            if ($officialTax < 0)
                $officialTax = 0;

            // Compare actual amount paid (bill_amount) with calculated official tax
            $difference = $paidTax - $officialTax;

            if ($difference > 0) {
                return [
                    "status" => "REFUND_REQUIRED",
                    "message" => "Refund Approved.",
                    "refundAmount" => round($difference, 2),
                    "finalBill" => round($officialTax, 2),
                    "paid" => round($paidTax, 2)
                ];
            } elseif ($difference < 0) {
                return [
                    "status" => "PAYMENT_REQUIRED",
                    "message" => "Underpaid. Payment Required.",
                    "amountDue" => round(abs($difference), 2),
                    "finalBill" => round($officialTax, 2),
                    "paid" => round($paidTax, 2)
                ];
            }

            return [
                "status" => "SETTLED",
                "message" => "Account Balanced.",
                "finalBill" => round($officialTax, 2),
                "paid" => round($paidTax, 2)
            ];
        }

        $status = strtolower($caseData['status'] ?? $billData['bill_status'] ?? 'pending');
        $normalizedStatus = $status;

        $taxpayerName = $caseData['name'] ?? 'Unknown';
        $taxpayerId = $caseData['tin'] ?? $caseData['taxIdentificationNumber'] ?? $billData['bill_taxId'] ?? 'N/A';
        $caseIdString = (string) ($billData['_id'] ?? $billData['bill_id'] ?? $recordId);

        // Run refund detection for income tax
        $refundResult = null;
        if ($caseData && $taxCategory === 'income') {
            $refundResult = detectRefundStatus($db, $caseData, $billData);
        }
        ?>

        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <a href="payment_refund_management.php" class="breadcrumb-link">Payment & Refund
                            Management</a><i class="fas fa-chevron-right"></i>
                        <a href="payment_management.php" class="breadcrumb-link">Payment Management</a><i
                            class="fas fa-chevron-right"></i>
                        <span>Case Details</span>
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

            <div class="refund-detail-container"
                style="padding: 24px; background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%); min-height: 100vh;">
                <div class="back-section" style="margin-bottom: 24px;">
                    <a href="payment_management.php" class="back-button"
                        style="background: none; border: none; color: #3b82f6; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; text-decoration: none;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Payment Management
                    </a>
                </div>

                <div class="detail-header"
                    style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <h1 style="margin: 0 0 8px 0; font-size: 24px; color: #111827; font-weight: 600;">Income Tax
                                Payment Details</h1>
                            <p style="margin: 0; color: #6b7280; font-size: 14px;">Bill ID:
                                <?php echo htmlspecialchars($billData['bill_id'] ?? $caseIdString, ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>
                        <div>
                            <span class="status-badge <?php echo strtolower($normalizedStatus); ?>"
                                style="padding: 8px 16px; border-radius: 6px; font-weight: 600; font-size: 14px;">
                                <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $normalizedStatus)), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="detail-content"
                    style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-bottom: 24px;">
                    <div class="info-card"
                        style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3
                            style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">
                            Taxpayer Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <?php if (isset($caseData['tin'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Taxpayer ID:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['tin'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['ic'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">IC Number:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['ic'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['name'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Name:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['address'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Address:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['address'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['phone'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Phone:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['phone'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['email'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Email:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($taxCategory === 'income'): ?>
                        <div class="info-card"
                            style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            <h3
                                style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">
                                Income Tax Information</h3>
                            <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                                <?php if (isset($caseData['totalIncome'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Income:</span>
                                        <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                            <?php echo number_format(normalizeValue($caseData['totalIncome']), 2); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['totalRelief'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Relief:</span>
                                        <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                            <?php echo number_format(normalizeValue($caseData['totalRelief']), 2); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['chargeableIncome'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Chargeable
                                            Income:</span>
                                        <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                            <?php echo number_format(normalizeValue($caseData['chargeableIncome']), 2); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['totalIncomeTax'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Income
                                            Tax:</span>
                                        <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                            <?php echo number_format(normalizeValue($caseData['totalIncomeTax']), 2); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['totalRebate'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Rebate:</span>
                                        <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                            <?php echo number_format(normalizeValue($caseData['totalRebate']), 2); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['totalTaxCharged'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Pay:</span>
                                        <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                            <?php echo number_format(normalizeValue($caseData['totalTaxCharged']), 2); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['status'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Status:</span>
                                        <span
                                            style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['status']), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($caseData['createdAt'])): ?>
                                    <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                        <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Submitted Date:</span>
                                        <span
                                            style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo formatDate($caseData['createdAt']); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Bill Information Card -->
                    <div class="info-card"
                        style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3
                            style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">
                            Bill Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <?php if (isset($billData['bill_id'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Bill ID:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($billData['bill_id'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_type'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Bill Type:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($billData['bill_type']), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_taxId'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Tax ID:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($billData['bill_taxId'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['userId'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">User ID:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($billData['userId'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_amount'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Bill Amount:</span>
                                    <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                        <?php echo number_format($billData['bill_amount'], 2); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_status'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Bill Status:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($billData['bill_status']), ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($billData['bill_createdAt'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Created At:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($billData['bill_createdAt'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($taxCategory === 'road'): ?>
                    <div class="info-card"
                        style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 24px;">
                        <h3
                            style="margin: 0 0 16px 0; font-size: 18px; color: #111827; border-bottom: 2px solid #e5e7eb; padding-bottom: 8px;">
                            Road Tax Details</h3>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <?php if (isset($caseData['vehiclePlate'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Vehicle Plate:</span>
                                    <strong
                                        style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['vehiclePlate'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['cc'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Engine CC:</span>
                                    <strong
                                        style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars(normalizeValue($caseData['cc']), ENT_QUOTES, 'UTF-8'); ?>
                                        cc</strong>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['amount'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Paid Amount:</span>
                                    <strong style="color: #111827; font-size: 14px;">RM
                                        <?php echo number_format(normalizeValue($caseData['amount']), 2); ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php elseif ($taxCategory === 'land'): ?>
                    <div class="info-card"
                        style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 24px;">
                        <h3
                            style="margin: 0 0 16px 0; font-size: 18px; color: #111827; border-bottom: 2px solid #e5e7eb; padding-bottom: 8px;">
                            Land Tax Details</h3>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <?php if (isset($caseData['lotNumber'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Lot Number:</span>
                                    <strong
                                        style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['lotNumber'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['landSize'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Land Size:</span>
                                    <strong
                                        style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['landSize'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['state'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">State:</span>
                                    <strong
                                        style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['state'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php elseif ($taxCategory === 'assessment'): ?>
                    <div class="info-card"
                        style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 24px;">
                        <h3
                            style="margin: 0 0 16px 0; font-size: 18px; color: #111827; border-bottom: 2px solid #e5e7eb; padding-bottom: 8px;">
                            Assessment Tax Details</h3>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <?php if (isset($caseData['propertyAddress'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Property Address:</span>
                                    <strong
                                        style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['propertyAddress'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['annualValue'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Annual Value:</span>
                                    <strong style="color: #111827; font-size: 14px;">RM
                                        <?php echo number_format(normalizeValue($caseData['annualValue']), 2); ?></strong>
                                </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['annual_taxl'])): ?>
                                <div class="info-row">
                                    <span style="color: #6b7280; font-size: 14px;">Annual Tax:</span>
                                    <strong style="color: #111827; font-size: 14px;">RM
                                        <?php echo number_format(normalizeValue($caseData['annual_taxl']), 2); ?></strong>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($refundResult && $taxCategory === 'income'): ?>
                    <div class="info-card"
                        style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-top: 24px;">
                        <h3
                            style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">
                            Refund Detection Analysis</h3>
                        <div class="info-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                            <?php
                            $refundStatus = $refundResult['status'] ?? 'UNKNOWN';
                            $statusClass = '';
                            $statusIcon = '';

                            switch ($refundStatus) {
                                case 'REFUND_REQUIRED':
                                    $statusClass = 'color: #10b981; font-weight: 600;';
                                    $statusIcon = '<i class="fas fa-money-bill-wave" style="color: #10b981; margin-right: 8px;"></i>';
                                    break;
                                case 'PAYMENT_REQUIRED':
                                case 'UNDERPAID':
                                    $statusClass = 'color: #ef4444; font-weight: 600;';
                                    $statusIcon = '<i class="fas fa-exclamation-triangle" style="color: #ef4444; margin-right: 8px;"></i>';
                                    break;
                                case 'SETTLED':
                                    $statusClass = 'color: #3b82f6; font-weight: 600;';
                                    $statusIcon = '<i class="fas fa-check-circle" style="color: #3b82f6; margin-right: 8px;"></i>';
                                    break;
                                case 'ERROR':
                                case 'UNKNOWN':
                                default:
                                    $statusClass = 'color: #6b7280; font-weight: 600;';
                                    $statusIcon = '<i class="fas fa-question-circle" style="color: #6b7280; margin-right: 8px;"></i>';
                                    break;
                            }
                            ?>
                            <div class="info-item"
                                style="grid-column: 1 / -1; display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Status:</span>
                                <span style="<?php echo $statusClass; ?> font-size: 15px;">
                                    <?php echo $statusIcon; ?>
                                    <?php echo htmlspecialchars($refundStatus, ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>

                            <?php if (!empty($refundResult['message'])): ?>
                                <div class="info-item"
                                    style="grid-column: 1 / -1; display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Message:</span>
                                    <span
                                        style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($refundResult['message'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($refundResult['finalBill'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Official Tax
                                        (Calculated):</span>
                                    <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                        <?php echo number_format($refundResult['finalBill'], 2); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($refundResult['paid'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Actual Amount Paid (Bill
                                        Amount):</span>
                                    <span style="color: #111827; font-size: 15px; font-weight: 600;">RM
                                        <?php echo number_format($refundResult['paid'], 2); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($refundResult['refundAmount'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Refund Amount:</span>
                                    <span style="color: #10b981; font-size: 15px; font-weight: 600;">RM
                                        <?php echo number_format($refundResult['refundAmount'], 2); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($refundResult['amountDue'])): ?>
                                <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                    <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Amount Due:</span>
                                    <span style="color: #ef4444; font-size: 15px; font-weight: 600;">RM
                                        <?php echo number_format($refundResult['amountDue'], 2); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="action-section"
                    style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); max-width: 800px; margin: 0 auto;">
                    <h3
                        style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">
                        Actions</h3>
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
        const billId = '<?php echo htmlspecialchars($recordId, ENT_QUOTES, 'UTF-8'); ?>';
        const billTaxId = '<?php echo htmlspecialchars($billData['bill_taxId'] ?? '', ENT_QUOTES, 'UTF-8'); ?>';
        window.filingId = billTaxId || billId;
        window.serverIncomeTaxData = <?php echo json_encode($caseData ?? []); ?>;
        window.refundResult = <?php echo json_encode($refundResult ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(function () {
                const btnInitialRefund = document.getElementById('btnInitialRefund');
                if (btnInitialRefund && !btnInitialRefund.disabled && !btnInitialRefund.hasAttribute('data-wired')) {
                    console.log('Wiring up Initial Refund button (fallback)');
                    btnInitialRefund.setAttribute('data-wired', 'true');
                    btnInitialRefund.addEventListener('click', function (e) {
                        if (this.disabled || this.style.pointerEvents === 'none') {
                            e.preventDefault();
                            e.stopPropagation();
                            console.log('Initial Refund button is disabled, ignoring click');
                            return false;
                        }
                        e.preventDefault();
                        console.log('Initial Refund button clicked (fallback handler)');
                        if (typeof handleInitialRefund === 'function') {
                            handleInitialRefund();
                        } else {
                            console.error('handleInitialRefund function not found');
                            Swal.fire('Error', 'Initial refund function not available. Please refresh the page.', 'error');
                        }
                    });
                }
            }, 500);
        });
    </script>
    <script src="../js/payment_income.js"></script>
</body>

</html>