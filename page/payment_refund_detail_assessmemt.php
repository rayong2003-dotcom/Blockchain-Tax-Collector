<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Refund Case Details — Assessment Tax</title>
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
            $collectionName = '';
            $taxCategory = '';
            
            if (!$caseId) {
                header('Location: payment_refund.php');
                exit;
            }
            
            // 1. DEFINE COLLECTIONS TO SEARCH
            $collections = [
                ['name' => 'assessment_tax', 'taxCategory' => 'assessment'],
                ['name' => 'assessmentTax', 'taxCategory' => 'assessment'],
     
            ];
            
            foreach ($collections as $collectionInfo) {
                try {
                    $collection = $db->{$collectionInfo['name']};
                    $query = null;
                    
                    // Try to find by ObjectID
                    if (preg_match('/^[a-f0-9]{24}$/i', $caseId)) {
                        try {
                            $query = ['_id' => new MongoDB\BSON\ObjectId($caseId)];
                        } catch (Exception $e) {}
                    }
                    // Fallback to String ID
                    if (!$query) {
                        $query = ['_id' => $caseId];
                    }
                    
                    // Also try by 'id' field if _id doesn't work
                    $doc = $collection->findOne($query);
                    if (!$doc) {
                        $doc = $collection->findOne(['id' => $caseId]);
                    }
                    
                    if ($doc) {
                        $status = strtolower($doc['status'] ?? 'pending');
                        $refundAmount = 0;
                        
                        if (isset($doc['refundAmount'])) {
                            $rawAmount = $doc['refundAmount'];
                            if (is_array($rawAmount)) {
                                $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                            }
                            $refundAmount = floatval($rawAmount);
                        }
                        
                        // Accept if it has refund status or refund amount, or if it's a valid assessment tax record
                        if (strpos($status, 'refund') !== false || $refundAmount > 0 || $collectionInfo['taxCategory'] === 'assessment') {
                            $caseData = $doc;
                            $collectionName = $collectionInfo['name'];
                            $taxCategory = $collectionInfo['taxCategory'];
                            break;
                        }
                    }
                } catch (Exception $e) {
                    error_log("Error searching {$collectionInfo['name']}: " . $e->getMessage());
                }
            }
            
            if (!$caseData) {
                // Try additional search strategies before giving up
                // Check assessment_tax collection directly with multiple query strategies
                try {
                    $assessmentCollection = $db->assessment_tax;
                    
                    // Try multiple query strategies
                    $searchQueries = [];
                    if (preg_match('/^[a-f0-9]{24}$/i', $caseId)) {
                        try {
                            $searchQueries[] = ['_id' => new MongoDB\BSON\ObjectId($caseId)];
                        } catch (Exception $e) {}
                    }
                    $searchQueries[] = ['_id' => $caseId];
                    $searchQueries[] = ['id' => $caseId];
                    $searchQueries[] = ['userId' => $caseId];
                    
                    foreach ($searchQueries as $searchQuery) {
                        $doc = $assessmentCollection->findOne($searchQuery);
                        if ($doc) {
                            $caseData = $doc;
                            $collectionName = 'assessment_tax';
                            $taxCategory = 'assessment';
                            break;
                        }
                    }
                } catch (Exception $e) {
                    error_log("Additional search failed: " . $e->getMessage());
                }
            }
            
            if (!$caseData) {
                header('Location: payment_refund.php?error=not_found');
                exit;
            }

            // --- HELPER FUNCTIONS ---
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

            // Normalize Case Data
            if ($caseData instanceof MongoDB\Model\BSONDocument) {
                $caseData = iterator_to_array($caseData);
            }
            
            foreach ($caseData as $key => $value) {
                if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
                    $caseData[$key] = iterator_to_array($value);
                } elseif ($value instanceof MongoDB\BSON\ObjectId) {
                    $caseData[$key] = (string)$value;
                }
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
                        
                        if (preg_match('/^[a-f0-9]{24}$/i', $cleanUserId)) {
                            try {
                                $userDoc = $usersCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($cleanUserId)]);
                            } catch (Exception $e) {
                                $userDoc = $usersCollection->findOne(['_id' => $cleanUserId]);
                            }
                        }
                        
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
                    
                    if (!$userDoc && $efilingId) {
                        $userDoc = $usersCollection->findOne(['efilingId' => $efilingId]);
                    }
                    
                    if ($userDoc) {
                        if ($userDoc instanceof MongoDB\Model\BSONDocument) {
                            $userData = iterator_to_array($userDoc);
                        } elseif (is_array($userDoc)) {
                            $userData = $userDoc;
                        } else {
                            $userData = (array)$userDoc;
                        }
                        
                        foreach ($userData as $key => $value) {
                            if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
                                $userData[$key] = iterator_to_array($value);
                            } elseif ($value instanceof MongoDB\BSON\ObjectId) {
                                $userData[$key] = (string)$value;
                            }
                        }
                        
                        $userName = $userData['userName'] ?? $userData['name'] ?? $userData['fullName'] ?? '';
                        
                        if (empty($userName)) {
                            foreach ($userData as $key => $value) {
                                if (stripos($key, 'name') !== false && is_string($value) && !empty($value)) {
                                    $userName = $value;
                                    break;
                                }
                            }
                        }
                        
                        // Always merge user data, prioritizing user data from users table
                        if (!empty($userName)) {
                            $caseData['name'] = $userName;
                        }
                        
                        $userIC = $userData['userIC'] ?? $userData['ic'] ?? $userData['icNumber'] ?? '';
                        if (!empty($userIC)) {
                            $caseData['ic'] = $userIC;
                            $caseData['icNumber'] = $userIC;
                        }
                        
                        $userTIN = $userData['userTaxId'] ?? $userData['taxIdentificationNumber'] ?? $userData['tin'] ?? '';
                        if (!empty($userTIN)) {
                            $caseData['tin'] = $userTIN;
                        }
                        
                        $userGender = $userData['gender'] ?? '';
                        if (!empty($userGender)) {
                            $caseData['gender'] = $userGender;
                        }
                        
                        $userMaritalStatus = $userData['maritalStatus'] ?? '';
                        if (!empty($userMaritalStatus)) {
                            $caseData['maritalStatus'] = $userMaritalStatus;
                        }
                        
                        // Taxpayer mailing address from users table (separate from property address)
                        $userAddress = $userData['userAddress'] ?? $userData['address'] ?? '';
                        if (!empty($userAddress)) {
                            $caseData['taxpayerAddress'] = $userAddress;
                            // Also set address if not already set (for backward compatibility)
                            if (!isset($caseData['address']) || empty($caseData['address'])) {
                                $caseData['address'] = $userAddress;
                            }
                        }
                        
                        $userEmail = $userData['userEmail'] ?? $userData['email'] ?? '';
                        if (!empty($userEmail)) {
                            $caseData['email'] = $userEmail;
                        }
                        
                        $userPhone = $userData['userPhone'] ?? $userData['phone'] ?? '';
                        if (!empty($userPhone)) {
                            $caseData['phone'] = $userPhone;
                        }
                        
                        // Always update efilingId and userId from users table if available
                        if (isset($userData['efilingId']) && !empty($userData['efilingId'])) {
                            $caseData['efilingId'] = $userData['efilingId'];
                        }
                        
                        if (isset($userData['userId']) && !empty($userData['userId'])) {
                            $caseData['userId'] = $userData['userId'];
                        }
                        
                        error_log("Assessment Tax - User found and merged. Name: " . ($caseData['name'] ?? 'null') . ", IC: " . ($caseData['ic'] ?? 'null') . ", TIN: " . ($caseData['tin'] ?? 'null') . ", Gender: " . ($caseData['gender'] ?? 'null') . ", Email: " . ($caseData['email'] ?? 'null') . ", Phone: " . ($caseData['phone'] ?? 'null') . ", Address: " . ($caseData['taxpayerAddress'] ?? 'null'));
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

            // Fallback for Name if User DB failed but record has propertyOwner
            if (!isset($caseData['name']) && isset($caseData['propertyOwner'])) {
                $caseData['name'] = $caseData['propertyOwner'];
            }
            
            // Ensure propertyOwner is used as name if name is not set
            if (isset($caseData['propertyOwner']) && (!isset($caseData['name']) || empty($caseData['name']))) {
                $caseData['name'] = $caseData['propertyOwner'];
            }

            $refundAmount = isset($caseData['refundAmount']) ? normalizeValue($caseData['refundAmount']) : 0;
            $status = strtolower($caseData['status'] ?? 'pending');
            $normalizedStatus = ($status === 'refund' || $status === 'refunded') ? 'refunded' : 'refund_processing';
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

            $propertyId = $caseIdString;
            if ($taxCategory === 'assessment') {
                $propertyId = $caseData['propertyId'] ?? $caseData['accountNo'] ?? $caseData['property_id'] ?? $caseIdString;
            } elseif ($taxCategory === 'land' && isset($caseData['title_number'])) {
                $propertyId = $caseData['title_number'];
            }
        ?>
        
        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="payment_refund.php" class="breadcrumb-link">Refund Management</a><i class="fas fa-chevron-right"></i>
                        <span>Assessment Tax Details</span>
                    </div>
                </div>
            </header>

            <div class="refund-detail-container" style="padding: 24px; background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); min-height: 100vh;">
                <div class="back-section" style="margin-bottom: 24px;">
                    <button class="back-button" onclick="goBack()" style="background: none; border: none; color: #0284c7; cursor: pointer; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-arrow-left"></i> Back to List
                    </button>
                </div>

                <div class="detail-header" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <h1 style="margin: 0 0 8px 0; font-size: 24px; color: #0c4a6e; font-weight: 700;">
                                <i class="fas fa-home" style="margin-right: 10px;"></i>Assessment Tax Refund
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
                        <h3 style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">Taxpayer Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <?php if (isset($caseData['userId']) || isset($caseData['taxpayerId'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">User ID:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">
                                    <?php 
                                    $userId = $caseData['userId'] ?? $caseData['taxpayerId'] ?? null; 
                                    echo $userId ? htmlspecialchars((string)$userId, ENT_QUOTES, 'UTF-8') : 'N/A'; 
                                    ?>
                                </span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['efilingId'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">E-Filing ID:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($caseData['efilingId'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['name']) || isset($caseData['propertyOwner'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Name:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['name'] ?? $caseData['propertyOwner'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['tin'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">TIN:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['tin'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['ic']) || isset($caseData['icNumber'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">IC Number:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['ic'] ?? $caseData['icNumber'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['gender'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Gender:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['gender']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['maritalStatus'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Marital Status:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['maritalStatus']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['taxpayerAddress']) || isset($caseData['address'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Address:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['taxpayerAddress'] ?? $caseData['address'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['email'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Email:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['email'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['phone'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Phone:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['phone'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($taxCategory === 'assessment'): ?>
                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 16px; color: #0284c7; font-weight: 700; text-transform: uppercase; border-bottom: 2px solid #e0f2fe; padding-bottom: 12px;">
                            Property & Tax Info
                        </h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            
                            <?php if (isset($caseData['propertyId']) || isset($caseData['accountNo']) || isset($caseData['property_id'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Property ID:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600; font-family: monospace;">
                                    <?php echo htmlspecialchars($caseData['propertyId'] ?? $caseData['accountNo'] ?? $caseData['property_id'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Property Address</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600; line-height: 1.4;">
                                    <?php echo htmlspecialchars($caseData['address'] ?? 'N/A'); ?>
                                </span>
                                <span style="display:block; color: #6b7280; font-size: 13px; margin-top:2px;">
                                    <?php 
                                        $loc = [];
                                        if(isset($caseData['postcode'])) $loc[] = $caseData['postcode'];
                                        if(isset($caseData['city'])) $loc[] = $caseData['city'];
                                        if(isset($caseData['state'])) $loc[] = $caseData['state'];
                                        echo htmlspecialchars(implode(', ', $loc));
                                    ?>
                                </span>
                            </div>

                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                <div class="info-item">
                                    <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Council</span>
                                    <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['council'] ?? 'N/A'); ?></span>
                                </div>
                                <div class="info-item">
                                    <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Type</span>
                                    <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo htmlspecialchars($caseData['type'] ?? 'N/A'); ?></span>
                                </div>
                            </div>

                            <hr style="border: 0; border-top: 1px dashed #e5e7eb; margin: 5px 0;">

                            <?php if (isset($caseData['rental'])): ?>
                            <div style="display: flex; justify-content: space-between;">
                                <span style="color: #6b7280; font-size: 13px;">Estimated Rental:</span>
                                <span style="color: #111827; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['rental']), 2); ?></span>
                            </div>
                            <?php endif; ?>

                            <div style="display: flex; justify-content: space-between; margin-top: 5px; background: #f0f9ff; padding: 10px; border-radius: 6px;">
                                <span style="color: #0369a1; font-size: 14px; font-weight: 700;">Annual Tax:</span>
                                <span style="color: #0369a1; font-size: 16px; font-weight: 800;">RM <?php echo number_format(normalizeValue($caseData['annualTax'] ?? 0), 2); ?></span>
                            </div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 16px; color: #4b5563; font-weight: 700; text-transform: uppercase; border-bottom: 2px solid #f3f4f6; padding-bottom: 12px;">
                            Refund Status
                        </h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <div style="text-align: center; padding: 10px 0;">
                                <span style="display: block; color: #6b7280; font-size: 13px; margin-bottom: 5px;">Total Refund Amount</span>
                                <span style="display: block; color: #166534; font-size: 32px; font-weight: 800;">RM <?php echo number_format($refundAmount, 2); ?></span>
                            </div>

                            <?php if (isset($caseData['refundInitiatedAt'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Initiated At</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600;"><?php echo formatDate($caseData['refundInitiatedAt']); ?></span>
                            </div>
                            <?php endif; ?>

                            <?php 
                            $initiatedBy = $caseData['refundInitiatedBy'] ?? null;
                            $initiatedByName = $caseData['refundInitiatedByName'] ?? null;
                            
                            // If not found in direct fields, check audit trail
                            if (!$initiatedByName && $refundAudit && isset($refundAudit['byName'])) {
                                $initiatedByName = $refundAudit['byName'];
                            }
                            
                            // If still not found and we have the ID, try to look it up from staff collection
                            if (!$initiatedByName && $initiatedBy) {
                                try {
                                    $staffCollection = $db->staff;
                                    $staffQuery = null;
                                    
                                    // Try as ObjectId first
                                    if (preg_match('/^[a-f0-9]{24}$/i', $initiatedBy)) {
                                        try {
                                            $staffQuery = ['_id' => new MongoDB\BSON\ObjectId($initiatedBy)];
                                        } catch (Exception $e) {
                                            $staffQuery = ['_id' => $initiatedBy];
                                        }
                                    } else {
                                        // Try as staffID
                                        $staffQuery = ['staffID' => $initiatedBy];
                                    }
                                    
                                    $staff = $staffCollection->findOne($staffQuery);
                                    if ($staff) {
                                        $initiatedByName = $staff['staffName'] ?? $staff['name'] ?? null;
                                    }
                                } catch (Exception $e) {
                                    // Silently fail if lookup fails
                                }
                            }
                            
                            if ($initiatedBy): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Initiated By</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($initiatedBy, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($initiatedByName): ?>
                                    <span style="display:block; color: #6b7280; font-size: 12px; margin-top: 2px;"><?php echo htmlspecialchars($initiatedByName, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (isset($caseData['refundRemarks'])): ?>
                            <div class="info-item">
                                <span style="display:block; color: #9ca3af; font-size: 12px; font-weight: 500;">Remarks</span>
                                <span style="color: #111827; font-size: 14px; font-weight: 500;"><?php echo htmlspecialchars($caseData['refundRemarks'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php 
                            $completedBy = $caseData['refundCompletedBy'] ?? null;
                            $completedByName = $caseData['refundCompletedByName'] ?? null;
                            
                            // If not found in direct fields, check audit trail
                            if (!$completedBy && $refundCompletedAudit && isset($refundCompletedAudit['by'])) {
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
                            <div style="margin-top: 20px; background: #f9fafb; padding: 15px; border-radius: 6px;">
                                <span style="display:block; color: #9ca3af; font-size: 11px; font-weight: 700; text-transform: uppercase; margin-bottom: 12px;">Audit Trail</span>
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
                            <button onclick="completeRefund()" style="padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; background: #0284c7; color: white; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 6px -1px rgba(2, 132, 199, 0.4);">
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
        const collectionName = '<?php echo $collectionName; ?>';
        const refundAmount = <?php echo $refundAmount; ?>;
        // Property ID for assessment tax
        const propertyId = '<?php echo htmlspecialchars($propertyId, ENT_QUOTES, 'UTF-8'); ?>';

        function goBack() { window.history.back(); }

        function completeRefund() {
            Swal.fire({
                title: 'Process Refund',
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

                        <label style="display:block; font-weight:600; margin-bottom:4px;">Property ID</label>
                        <input id="refId" class="swal2-input" value="${propertyId}" readonly style="margin:0; width:100%; background:#f3f4f6; color:#6b7280; cursor:not-allowed;">
                    </div>
                `,
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                confirmButtonText: 'Confirm Transfer',
                preConfirm: () => {
                    const bank = document.getElementById('bankName').value;
                    const acc = document.getElementById('accNum').value;
                    const propertyId = document.getElementById('refId').value;
                    if (!acc) { Swal.showValidationMessage('Account Number is required'); return false; }
                    return { bank, acc, ref: propertyId };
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
                    });
                }
            })
        }
    </script>
</body>
</html>