<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Refund Case Details — Land Tax</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/refund_management.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="dashboard-container">
        <?php 
            require '../component/require.php';
            require '../config/database.php';
            include '../reuse/sidebarPage.php';
            
            $caseId = $_GET['id'] ?? '';
            $caseData = null;
            $collectionName = 'landTax'; // Specifically targeting Land Tax
            
            if (!$caseId) {
                header('Location: payment_refund.php');
                exit;
            }
            
            try {
                $collection = $db->$collectionName;
                
                // Handle MongoDB ObjectId or String ID
                $query = null;
                if (preg_match('/^[a-f0-9]{24}$/i', $caseId)) {
                    try {
                        $query = ['_id' => new MongoDB\BSON\ObjectId($caseId)];
                    } catch (Exception $e) {}
                }
                if (!$query) {
                    $query = ['_id' => $caseId];
                }
                
                $doc = $collection->findOne($query);
                
                if ($doc) {
                    $caseData = $doc;
                } else {
                    // Fallback to check if it exists in other collections just in case, but prioritize Land
                    header('Location: payment_refund.php?error=not_found');
                    exit;
                }

            } catch (Exception $e) {
                error_log("Error searching collection: " . $e->getMessage());
            }

            // --- HELPER FUNCTIONS FOR BSON NORMALIZATION ---
            
            function normalizeValue($value) {
                if ($value instanceof MongoDB\BSON\Int32 || $value instanceof MongoDB\BSON\Int64) {
                    return (float)$value->__toString();
                }
                if ($value instanceof MongoDB\BSON\Decimal128) {
                    return (float)(string)$value->__toString();
                }
                if (is_array($value)) {
                    if (isset($value['$numberDouble'])) return (float)$value['$numberDouble'];
                    if (isset($value['$numberInt'])) return (float)$value['$numberInt'];
                }
                return $value;
            }
            
            function formatDate($date) {
                if (!$date) return 'N/A';
                if ($date instanceof MongoDB\BSON\UTCDateTime) {
                    return $date->toDateTime()->format('Y-m-d H:i:s');
                }
                if (is_array($date)) {
                    if (isset($date['$date']) && isset($date['$date']['$numberLong'])) {
                        return date('Y-m-d H:i:s', $date['$date']['$numberLong'] / 1000);
                    }
                }
                return 'N/A';
            }
            
            // Normalize case data to array
            if ($caseData instanceof MongoDB\Model\BSONDocument) {
                $caseData = iterator_to_array($caseData);
            }

            $userId = $caseData['user_Id'] ?? $caseData['userId'] ?? $caseData['taxpayerId'] ?? null;
            $efilingId = $caseData['efilingId'] ?? null;
            $userData = [];
            
            if ($userId || $efilingId) {
                try {
                    $usersCollection = $db->users;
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
                        if (!$userDoc) {
                            $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $userId]);
                        }
                        if (!$userDoc) {
                            $userDoc = $usersCollection->findOne(['taxIdentificationNumber' => $cleanUserId]);
                        }
                    }
                    
                    // Try by efilingId if still not found
                    if (!$userDoc && $efilingId) {
                        $userDoc = $usersCollection->findOne(['efilingId' => $efilingId]);
                    }
                    
                    if ($userDoc) {
                        // Normalize user document to array
                        if ($userDoc instanceof MongoDB\Model\BSONDocument) {
                            $userData = iterator_to_array($userDoc);
                        } elseif (is_array($userDoc)) {
                            $userData = $userDoc;
                        } else {
                            $userData = (array)$userDoc;
                        }
                        
                        // Normalize nested BSON types in userData
                        foreach ($userData as $key => $value) {
                            if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
                                $userData[$key] = iterator_to_array($value);
                            } elseif ($value instanceof MongoDB\BSON\ObjectId) {
                                $userData[$key] = (string)$value;
                            }
                        }
                        
                        // Extract user information with multiple field name variations
                        $userName = $userData['userName'] ?? $userData['name'] ?? $userData['fullName'] ?? '';
                        
                        // If still no name, search for any field containing 'name'
                        if (empty($userName)) {
                            foreach ($userData as $key => $value) {
                                if (stripos($key, 'name') !== false && is_string($value) && !empty($value)) {
                                    $userName = $value;
                                    break;
                                }
                            }
                        }
                        
                        if (!empty($userName) && (!isset($caseData['name']) || empty($caseData['name']))) {
                            $caseData['name'] = $userName;
                        }
                        
                        $userIC = $userData['userIC'] ?? $userData['ic'] ?? $userData['icNumber'] ?? '';
                        if (!empty($userIC) && (!isset($caseData['ic']) || empty($caseData['ic']))) {
                            $caseData['ic'] = $userIC;
                        }
                        
                        $userTIN = $userData['userTaxId'] ?? $userData['taxIdentificationNumber'] ?? $userData['tin'] ?? '';
                        if (!empty($userTIN) && (!isset($caseData['tin']) || empty($caseData['tin']))) {
                            $caseData['tin'] = $userTIN;
                        }
                        
                        $userGender = $userData['gender'] ?? '';
                        if (!empty($userGender) && (!isset($caseData['gender']) || empty($caseData['gender']))) {
                            $caseData['gender'] = $userGender;
                        }
                        
                        $userMaritalStatus = $userData['maritalStatus'] ?? '';
                        if (!empty($userMaritalStatus) && (!isset($caseData['maritalStatus']) || empty($caseData['maritalStatus']))) {
                            $caseData['maritalStatus'] = $userMaritalStatus;
                        }
                        
                        $userAddress = $userData['userAddress'] ?? $userData['address'] ?? '';
                        if (!empty($userAddress) && (!isset($caseData['address']) || empty($caseData['address']))) {
                            $caseData['address'] = $userAddress;
                        }
                        
                        $userEmail = $userData['userEmail'] ?? $userData['email'] ?? '';
                        if (!empty($userEmail) && (!isset($caseData['email']) || empty($caseData['email']))) {
                            $caseData['email'] = $userEmail;
                        }
                        
                        $userPhone = $userData['userPhone'] ?? $userData['phone'] ?? '';
                        if (!empty($userPhone) && (!isset($caseData['phone']) || empty($caseData['phone']))) {
                            $caseData['phone'] = $userPhone;
                        }
                        
                        if (isset($userData['efilingId']) && !isset($caseData['efilingId'])) {
                            $caseData['efilingId'] = $userData['efilingId'];
                        }
                        
                        if (isset($userData['userId']) && !isset($caseData['userId'])) {
                            $caseData['userId'] = $userData['userId'];
                        }
                        
                        error_log("User found and merged. Name: " . ($caseData['name'] ?? 'null') . ", IC: " . ($caseData['ic'] ?? 'null') . ", TIN: " . ($caseData['tin'] ?? 'null') . ", Gender: " . ($caseData['gender'] ?? 'null'));
                    } else {
                        if (isset($caseData['user_Id']) && !isset($caseData['userId'])) {
                            $caseData['userId'] = $caseData['user_Id'];
                        }
                        error_log("User not found. user_Id: " . ($userId ?? 'null') . ", efilingId: " . ($efilingId ?? 'null') . ". Using caseData directly.");
                    }
                } catch (Exception $e) {
                    error_log("Error fetching user data: " . $e->getMessage());
                }
            }

            $refundAmount = 0;
            if (isset($caseData['refundAmount'])) {
                $refundAmount = normalizeValue($caseData['refundAmount']);
            }
            
            $status = strtolower($caseData['status'] ?? 'pending');
            $normalizedStatus = ($status === 'refund' || $status === 'refunded') ? 'refunded' : 'refund_processing';

            $referenceId = $caseData['title_number'] ?? $caseData['_id'];
            $caseIdString = (string)$caseData['_id'];
            
            $refundAudit = null;
            $refundCompletedAudit = null;
            if (isset($caseData['audit'])) {
                $auditArray = $caseData['audit'];
                if ($auditArray instanceof MongoDB\Model\BSONArray || $auditArray instanceof MongoDB\Model\BSONDocument) {
                    $auditArray = iterator_to_array($auditArray);
                }
                
                if (is_array($auditArray)) {
                    foreach ($auditArray as $auditEntry) {
                        if ($auditEntry instanceof MongoDB\Model\BSONDocument) {
                            $auditEntry = iterator_to_array($auditEntry);
                        }
                        
                        if (isset($auditEntry['event']) && $auditEntry['event'] === 'REFUND_INITIATED') {
                            $refundAudit = $auditEntry;
                        }
                        if (isset($auditEntry['event']) && $auditEntry['event'] === 'REFUND_COMPLETED') {
                            $refundCompletedAudit = $auditEntry;
                        }
                    }
                }
            }
        ?>
        
        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="payment_refund.php" class="breadcrumb-link">Refund Management</a><i class="fas fa-chevron-right"></i>
                        <span>Land Tax Case Details</span>
                    </div>
                </div>
            </header>

            <div class="refund-detail-container" style="padding: 24px; background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%); min-height: 100vh;">
                <div class="back-section" style="margin-bottom: 24px;">
                    <button class="back-button" onclick="goBack()" style="background: none; border: none; color: #047857; cursor: pointer; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-arrow-left"></i> Back to List
                    </button>
                </div>

                <div class="detail-header" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <h1 style="margin: 0 0 8px 0; font-size: 24px; color: #064e3b; font-weight: 700;">
                                <i class="fas fa-leaf" style="margin-right: 10px;"></i>Land Tax Refund
                            </h1>
                            <p style="margin: 0; color: #6b7280; font-size: 14px;">Case ID: <span style="font-family: monospace;"><?php echo htmlspecialchars($caseIdString); ?></span></p>
                        </div>
                        <div>
                            <span style="padding: 8px 16px; border-radius: 6px; font-weight: 600; font-size: 14px; background-color: <?php echo ($normalizedStatus == 'refunded' ? '#dcfce7' : '#fef9c3'); ?>; color: <?php echo ($normalizedStatus == 'refunded' ? '#166534' : '#854d0e'); ?>;">
                                <?php echo ucfirst(str_replace('_', ' ', $normalizedStatus)); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="detail-content" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-bottom: 24px;">
                    
                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 16px; color: #4b5563; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 2px solid #f3f4f6; padding-bottom: 12px;">
                            Taxpayer Details
                        </h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <?php if (isset($caseData['efilingId'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">E-Filing ID</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($caseData['efilingId'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['userId'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">User ID</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['userId'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['name'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Name</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['tin'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">TIN</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['tin'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['ic'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">IC Number</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['ic'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['gender'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Gender</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['gender']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['maritalStatus'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Marital Status</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['maritalStatus']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['address'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Address</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 500; line-height: 1.4;"><?php echo htmlspecialchars($caseData['address'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['email'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Email</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 500;"><?php echo htmlspecialchars($caseData['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['phone'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Phone</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 500;"><?php echo htmlspecialchars($caseData['phone'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 16px; color: #059669; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 2px solid #ecfdf5; padding-bottom: 12px;">
                            Land Information
                        </h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; background: #f0fdf4; padding: 12px; border-radius: 8px;">
                                <div>
                                    <span style="display:block; color: #065f46; font-size: 11px; font-weight: 600; text-transform: uppercase;">Title Number</span>
                                    <span style="color: #064e3b; font-size: 14px; font-weight: 700;"><?php echo htmlspecialchars($caseData['title_number'] ?? 'N/A'); ?></span>
                                </div>
                                <div>
                                    <span style="display:block; color: #065f46; font-size: 11px; font-weight: 600; text-transform: uppercase;">Lot Number</span>
                                    <span style="color: #064e3b; font-size: 14px; font-weight: 700;"><?php echo htmlspecialchars($caseData['lot_number'] ?? 'N/A'); ?></span>
                                </div>
                            </div>

                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Location (Mukim / District / State)</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;">
                                    <?php echo htmlspecialchars(($caseData['mukim']??'').', '.($caseData['district']??'').', '.($caseData['state']??'')); ?>
                                </span>
                            </div>

                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                <div class="info-item">
                                    <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Category</span>
                                    <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['land_category'] ?? 'N/A'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Use</span>
                                    <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['land_use'] ?? 'N/A'); ?></span>
                                </div>
                            </div>
                            
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Tenure</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['tenure'] ?? 'N/A'); ?></span>
                            </div>
                            
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Council</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['council'] ?? 'N/A'); ?></span>
                            </div>
                            
                            <?php if (isset($caseData['building_area'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Building Area</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['building_area'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>

                            <hr style="border: 0; border-top: 1px dashed #e5e7eb; margin: 5px 0;">

                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: #6b7280; font-size: 13px;">Annual Value:</span>
                                <span style="color: #111827; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['annual_value'] ?? 0), 2); ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: #6b7280; font-size: 13px;">Rate:</span>
                                <span style="color: #111827; font-weight: 600;"><?php echo number_format(normalizeValue($caseData['assessment_rate'] ?? 0) * 100, 2); ?>%</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; margin-top: 5px;">
                                <span style="color: #059669; font-size: 14px; font-weight: 700;">Amount Due (<?php echo $caseData['tax_year'] ?? ''; ?>):</span>
                                <span style="color: #059669; font-size: 16px; font-weight: 700;">RM <?php echo number_format(normalizeValue($caseData['amount_due'] ?? 0), 2); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 16px; color: #4b5563; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 2px solid #f3f4f6; padding-bottom: 12px;">
                            Refund Status
                        </h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <div style="text-align: center; padding: 20px 0;">
                                <span style="display: block; color: #6b7280; font-size: 13px; margin-bottom: 5px;">Total Refund Amount</span>
                                <span style="display: block; color: #166534; font-size: 32px; font-weight: 800;">RM <?php echo number_format($refundAmount, 2); ?></span>
                            </div>
                            
                            <?php if ($refundAudit && isset($refundAudit['amount'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Refund Amount (from audit)</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;">RM <?php echo number_format(normalizeValue($refundAudit['amount']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($refundAudit && isset($refundAudit['by'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Initiated By</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($refundAudit['by'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($refundAudit && isset($refundAudit['at'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Initiated At</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo formatDate($refundAudit['at']); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['refundInitiatedBy'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Initiated By ID (from document)</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($caseData['refundInitiatedBy'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['refundInitiatedAt'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Initiated At (from document)</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo formatDate($caseData['refundInitiatedAt']); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php 
                            $completedBy = $caseData['refundCompletedBy'] ?? null;
                            $completedByName = $caseData['refundCompletedByName'] ?? null;
                            
                            // If not found in direct fields, check audit trail
                            if (!$completedBy && $refundCompletedAudit && isset($refundCompletedAudit['by'])) {
                                $completedBy = $refundCompletedAudit['by'];
                                $completedByName = $refundCompletedAudit['byName'] ?? null;
                            }
                            
                            // Show if we have the data OR if status is refunded
                            if ($completedBy || $normalizedStatus === 'refunded'): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Completed By</span>
                                <?php if ($completedBy): ?>
                                    <span style="color: #111827; font-size: 14px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($completedBy, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if ($completedByName): ?>
                                        <span style="display:block; color: #6b7280; font-size: 12px; margin-top: 2px;"><?php echo htmlspecialchars($completedByName, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #9ca3af; font-size: 14px; font-weight: 500;">Not available</span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundCompletedAt'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Completed At</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo formatDate($caseData['refundCompletedAt']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundCancelledBy'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Cancelled/Rejected By</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($caseData['refundCancelledBy'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if (isset($caseData['refundCancelledByName'])): ?>
                                    <span style="display:block; color: #6b7280; font-size: 12px; margin-top: 2px;"><?php echo htmlspecialchars($caseData['refundCancelledByName'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundCancelledAt'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Cancelled At</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo formatDate($caseData['refundCancelledAt']); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['refundRemarks'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Remarks</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 500;"><?php echo htmlspecialchars($caseData['refundRemarks'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>

                            <?php 
                            // Normalize audit array for display
                            $auditArray = [];
                            if (isset($caseData['audit'])) {
                                $auditRaw = $caseData['audit'];
                                if ($auditRaw instanceof MongoDB\Model\BSONArray || $auditRaw instanceof MongoDB\Model\BSONDocument) {
                                    $auditRaw = iterator_to_array($auditRaw);
                                }
                                if (is_array($auditRaw)) {
                                    foreach ($auditRaw as $logEntry) {
                                        if ($logEntry instanceof MongoDB\Model\BSONDocument) {
                                            $auditArray[] = iterator_to_array($logEntry);
                                        } else {
                                            $auditArray[] = $logEntry;
                                        }
                                    }
                                }
                            }
                            ?>
                            <?php if (!empty($auditArray)): ?>
                            <div style="margin-top: 10px; background: #f9fafb; padding: 10px; border-radius: 6px;">
                                <span style="display:block; color: #9ca3af; font-size: 11px; font-weight: 700; text-transform: uppercase; margin-bottom: 8px;">Audit Trail</span>
                                <?php foreach (array_reverse($auditArray) as $log): ?>
                                    <?php 
                                    // Normalize log entry values
                                    $logEvent = $log['event'] ?? 'LOG';
                                    $logAmount = isset($log['amount']) ? normalizeValue($log['amount']) : null;
                                    $logBy = $log['by'] ?? null;
                                    $logAt = isset($log['at']) ? formatDate($log['at']) : null;
                                    $logRemarks = $log['remarks'] ?? null;
                                    $logNote = $log['note'] ?? null;
                                    ?>
                                    <div style="display: flex; gap: 10px; margin-bottom: 8px; font-size: 12px; padding: 8px; background: white; border-radius: 4px;">
                                        <div style="min-width: 8px; height: 8px; background: #cbd5e1; border-radius: 50%; margin-top: 4px;"></div>
                                        <div style="flex: 1;">
                                            <span style="display: block; color: #111827; font-weight: 600;"><?php echo htmlspecialchars($logEvent, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php if($logAmount !== null): ?>
                                                <span style="color: #166534; font-weight: 600;">Amount: RM <?php echo number_format($logAmount, 2); ?></span>
                                            <?php endif; ?>
                                            <?php if($logBy): ?>
                                                <span style="color: #6b7280; display: block; font-size: 11px;">By: <?php echo htmlspecialchars($logBy, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                            <?php if($logAt): ?>
                                                <span style="color: #6b7280; display: block; font-size: 11px;">At: <?php echo $logAt; ?></span>
                                            <?php endif; ?>
                                            <?php if($logRemarks): ?>
                                                <span style="color: #6b7280; display: block; font-size: 11px; margin-top: 4px;">Remarks: <?php echo htmlspecialchars($logRemarks, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                            <?php if($logNote): ?>
                                                <span style="color: #6b7280; display: block; font-size: 11px; margin-top: 4px;">Note: <?php echo htmlspecialchars($logNote, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="action-section" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); max-width: 800px; margin: 0 auto; text-align: center;">
                    <?php if ($normalizedStatus === 'refund_processing'): ?>
                        <h3 style="margin: 0 0 20px 0; font-size: 16px; color: #111827; font-weight: 600;">Authorize Refund Disbursement</h3>
                        <div style="display: flex; gap: 16px; justify-content: center;">
                            <button onclick="cancelRefund()" style="padding: 12px 24px; border: 1px solid #dc2626; border-radius: 8px; cursor: pointer; font-weight: 600; background: white; color: #dc2626; display: inline-flex; align-items: center; gap: 8px;">
                                <i class="fas fa-times"></i> Reject
                            </button>
                            <button onclick="completeRefund()" style="padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; background: #059669; color: white; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 6px -1px rgba(5, 150, 105, 0.4);">
                                <i class="fas fa-check"></i> Approve & Transfer
                            </button>
                        </div>
                    <?php else: ?>
                        <div style="padding: 20px; background: #f0fdf4; border-radius: 8px; color: #166534;">
                            <i class="fas fa-check-circle"></i> This refund has been completed.
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script>
        const caseId = '<?php echo $caseIdString; ?>';
        const collectionName = 'landTax';
        const refundAmount = <?php echo $refundAmount; ?>;
        // Uses the Title Number from your JSON (GRN 143567) as the Reference ID
        const referenceId = '<?php echo htmlspecialchars($referenceId, ENT_QUOTES, 'UTF-8'); ?>';

        function goBack() { window.history.back(); }

        function completeRefund() {
            Swal.fire({
                title: 'Process Land Tax Refund',
                html: `
                    <div style="text-align:left; font-size: 14px; color: #374151;">
                        <p style="margin-bottom: 15px;">Transferring <strong>RM ${refundAmount.toFixed(2)}</strong> to the taxpayer.</p>
                        
                        <label style="display:block; font-weight:600; margin-bottom:4px;">Bank Name</label>
                        <select id="bankName" class="swal2-input" style="margin:0 0 15px 0; width:100%;">
                            <option value="Maybank">Maybank</option>
                            <option value="CIMB">CIMB Bank</option>
                            <option value="Public Bank">Public Bank</option>
                            <option value="RHB">RHB Bank</option>
                        </select>

                        <label style="display:block; font-weight:600; margin-bottom:4px;">Account Number</label>
                        <input id="accNum" class="swal2-input" placeholder="e.g. 1122334455" style="margin:0 0 15px 0; width:100%;">

                        <label style="display:block; font-weight:600; margin-bottom:4px;">Reference ID (Title No.)</label>
                        <input id="refId" class="swal2-input" value="${referenceId}" readonly style="margin:0; width:100%; background:#f3f4f6; color:#6b7280;">
                    </div>
                `,
                showCancelButton: true,
                confirmButtonColor: '#059669',
                confirmButtonText: 'Confirm Transfer',
                preConfirm: () => {
                    const bank = document.getElementById('bankName').value;
                    const acc = document.getElementById('accNum').value;
                    const ref = document.getElementById('refId').value;
                    if (!acc) { Swal.showValidationMessage('Account Number is required'); return false; }
                    return { bank, acc, ref };
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    submitRefund(result.value);
                }
            });
        }

        function submitRefund(details) {
            Swal.fire({title: 'Processing...', didOpen: () => Swal.showLoading()});
            
            fetch('../api/complete_refund.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: caseId,
                    collection: collectionName,
                    bank_name: details.bank,
                    account_no: details.acc,
                    reference_id: details.ref,
                    amount: refundAmount,
                    action: 'complete_refund'
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('Success', 'Refund processed successfully', 'success').then(() => location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Failed', 'error');
                }
            })
            .catch(() => Swal.fire('Error', 'Server error', 'error'));
        }

        function cancelRefund() {
            Swal.fire({
                title: 'Reject Refund?',
                text: "This will mark the case as rejected.",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                confirmButtonText: 'Yes, Reject'
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('../api/process_refund.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            id: caseId,
                            collection: collectionName,
                            action: 'cancel',
                            amount: refundAmount
                        })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Success!', 'Refund rejected.', 'success').then(() => window.location.href = 'payment_refund.php');
                        } else {
                            Swal.fire('Error', data.message, 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire('Error', 'System error occurred.', 'error');
                    });
                }
            })
        }
    </script>
</body>
</html>