<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Refund Case Details — Blockchain Tax Collector</title>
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
            
            $collections = [
            
                ['name' => 'roadTax', 'taxCategory' => 'road']
            ];
            
            foreach ($collections as $collectionInfo) {
                try {
                    $collection = $db->{$collectionInfo['name']};
                    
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
                        $status = strtolower($doc['status'] ?? 'pending');
                        $refundAmount = 0;
                        
                        if (isset($doc['refundAmount'])) {
                            $rawAmount = $doc['refundAmount'];
                            if (is_array($rawAmount)) {
                                $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                            }
                            $refundAmount = floatval($rawAmount);
                        }
                        
                        if (strpos($status, 'refund') !== false || $refundAmount > 0) {
                            $caseData = $doc;
                            $collectionName = $collectionInfo['name'];
                            $taxCategory = $collectionInfo['taxCategory'];
                            break;
                        }
                    }
                } catch (Exception $e) {
                    error_log("Error searching collection {$collectionInfo['name']}: " . $e->getMessage());
                }
            }
            
            if (!$caseData) {
                header('Location: payment_refund.php?error=not_found');
                exit;
            }
                        function normalizeCaseData($data) {
                if ($data instanceof MongoDB\Model\BSONDocument) {
                    $data = iterator_to_array($data);
                }
                $normalized = [];
                foreach ($data as $key => $value) {
                    if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
                        $normalized[$key] = iterator_to_array($value);
                    } elseif ($value instanceof MongoDB\BSON\ObjectId) {
                        $normalized[$key] = (string)$value;
                    } elseif (is_array($value)) {
                        $normalized[$key] = normalizeCaseData($value);
                    } else {
                        $normalized[$key] = $value;
                    }
                }
                return $normalized;
            }
            
            // Normalize the case data
            $caseData = normalizeCaseData($caseData);
            
            function normalizeValue($value) {
                if ($value instanceof MongoDB\BSON\Int32 || $value instanceof MongoDB\BSON\Int64) {
                    return (float)$value->__toString();
                }
                if ($value instanceof MongoDB\BSON\Decimal128) {
                    return (float)(string)$value->__toString();
                }
                if ($value instanceof MongoDB\BSON\UTCDateTime) {
                    return $value->toDateTime()->format('Y-m-d H:i:s');
                }
                if (is_array($value)) {
                    if (isset($value['$numberDouble'])) {
                        return (float)$value['$numberDouble'];
                    }
                    if (isset($value['$numberInt'])) {
                        return (float)$value['$numberInt'];
                    }
                    if (isset($value['$date']) && isset($value['$date']['$numberLong'])) {
                        return date('Y-m-d H:i:s', $value['$date']['$numberLong'] / 1000);
                    }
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
                if (is_string($date)) {
                    return date('Y-m-d H:i:s', strtotime($date));
                }
                return 'N/A';
            }
            
            function getCategoryDisplayName($category) {
                $names = [
                    'road' => 'Road Tax',
                 
                ];
                return $names[$category] ?? $category;
            }
            
            function getStatusDisplayName($status) {
                $names = [
                    'refund_processing' => 'Refund Processing',
                    'refunded' => 'Refunded',
                    'refund' => 'Refunded'
                ];
                return $names[$status] ?? ucfirst($status);
            }
            
            $refundAmount = 0;
            if (isset($caseData['refundAmount'])) {
                $rawAmount = $caseData['refundAmount'];
                if (is_array($rawAmount)) {
                    $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                }
                $refundAmount = floatval($rawAmount);
            }
            
            $status = strtolower($caseData['status'] ?? 'pending');
            $normalizedStatus = 'refund_processing';
            if ($status === 'refund' || $status === 'refunded') {
                $normalizedStatus = 'refunded';
            } elseif ($status === 'refund_processing') {
                $normalizedStatus = 'refund_processing';
            }
            
            $taxpayerName = $caseData['name'] ?? $caseData['propertyOwner'] ?? $caseData['owner_name'] ?? 'Unknown';
            $taxpayerId = $caseData['taxpayerId'] ?? $caseData['userId'] ?? $caseData['ic'] ?? 'N/A';
            $caseIdString = (string)$caseData['_id'];
            
            $vehicle = [];
            $roadtax = [];
            if ($taxCategory === 'road') {
                if (isset($caseData['vehicle'])) {
                    if (is_array($caseData['vehicle'])) {
                        // Check if it's an indexed array
                        if (isset($caseData['vehicle'][0]) && is_array($caseData['vehicle'][0])) {
                            $vehicle = $caseData['vehicle'][0];
                        } else {
                            $vehicle = $caseData['vehicle'];
                        }
                    }
                }
                
                if (empty($vehicle) || (!isset($vehicle['plateNumber']) && !isset($vehicle['plate']) && !isset($vehicle['chassis']) && !isset($vehicle['model']))) {
                    if (isset($caseData['plateNumber']) || isset($caseData['plate']) || isset($caseData['chassis']) || isset($caseData['model'])) {
                        $vehicle = [
                            'plateNumber' => $caseData['plateNumber'] ?? $caseData['plate'] ?? null,
                            'plate' => $caseData['plate'] ?? $caseData['plateNumber'] ?? null,
                            'chassis' => $caseData['chassis'] ?? null,
                            'engineNo' => $caseData['engineNo'] ?? null,
                            'make' => $caseData['make'] ?? null,
                            'model' => $caseData['model'] ?? null,
                            'manufacture' => $caseData['manufacture'] ?? null,
                            'transmission' => $caseData['transmission'] ?? null,
                            'variant' => $caseData['variant'] ?? null
                        ];
                    }
                }
                
                // Always merge direct fields from caseData to ensure we have the data
                if (isset($caseData['plateNumber']) && empty($vehicle['plateNumber'])) {
                    $vehicle['plateNumber'] = $caseData['plateNumber'];
                }
                if (isset($caseData['plate']) && empty($vehicle['plate']) && empty($vehicle['plateNumber'])) {
                    $vehicle['plate'] = $caseData['plate'];
                    $vehicle['plateNumber'] = $caseData['plate'];
                }
                if (isset($caseData['chassis']) && empty($vehicle['chassis'])) {
                    $vehicle['chassis'] = $caseData['chassis'];
                }
                if (isset($caseData['engineNo']) && empty($vehicle['engineNo'])) {
                    $vehicle['engineNo'] = $caseData['engineNo'];
                }
                if (isset($caseData['make']) && empty($vehicle['make'])) {
                    $vehicle['make'] = $caseData['make'];
                }
                if (isset($caseData['model']) && empty($vehicle['model'])) {
                    $vehicle['model'] = $caseData['model'];
                }
                if (isset($caseData['manufacture']) && empty($vehicle['manufacture'])) {
                    $vehicle['manufacture'] = $caseData['manufacture'];
                }
                if (isset($caseData['transmission']) && empty($vehicle['transmission'])) {
                    $vehicle['transmission'] = $caseData['transmission'];
                }
                if (isset($caseData['variant']) && empty($vehicle['variant'])) {
                    $vehicle['variant'] = $caseData['variant'];
                }
                
                // Handle roadtax data - could be array or direct fields
                if (isset($caseData['roadtax'])) {
                    if (is_array($caseData['roadtax'])) {
                        // Check if it's an indexed array
                        if (isset($caseData['roadtax'][0]) && is_array($caseData['roadtax'][0])) {
                            $roadtax = $caseData['roadtax'][0];
                        } else {
                            $roadtax = $caseData['roadtax'];
                        }
                    }
                }
                
                // Fetch user data if userId/taxpayerId exists
                $userId = $caseData['userId'] ?? $caseData['taxpayerId'] ?? $caseData['user_Id'] ?? null;
                $efilingId = $caseData['efilingId'] ?? null;
                
                if ($userId || $efilingId) {
                    try {
                        $usersCollection = $db->users;
                        $userDoc = null;
                        
                        // Try to find user by userId with multiple strategies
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
                            
                            // Map user data to caseData with field name variations
                            if (!empty($userName) && (!isset($caseData['name']) || empty($caseData['name']))) {
                                $caseData['name'] = $userName;
                            }
                            
                            $userIC = $userData['userIC'] ?? $userData['ic'] ?? $userData['icNumber'] ?? '';
                            if (!empty($userIC) && (!isset($caseData['ic']) && !isset($caseData['icNumber']))) {
                                $caseData['ic'] = $userIC;
                                $caseData['icNumber'] = $userIC;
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
                            error_log("User not found. user_Id: " . ($userId ?? 'null') . ", efilingId: " . ($efilingId ?? 'null') . ". Using caseData directly.");
                        }
                    } catch (Exception $e) {
                        error_log("Error fetching user data: " . $e->getMessage());
                    }
                }
            }
        ?>
        
        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <a href="payment_refund_management.php" class="breadcrumb-link">Payment & Refund Management</a><i class="fas fa-chevron-right"></i>
                        <a href="payment_refund.php" class="breadcrumb-link">Refund Management</a><i class="fas fa-chevron-right"></i>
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

            <div class="refund-detail-container" style="padding: 24px; background: linear-gradient(135deg, #e0e7ff 0%, #f3e8ff 100%); min-height: 100vh;">
                <div class="back-section" style="margin-bottom: 24px;">
                    <button class="back-button" onclick="goBack()" style="background: none; border: none; color: #3b82f6; cursor: pointer; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-arrow-left"></i>
                        Back to Refund Management
                    </button>
                </div>

                <div class="detail-header" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <h1 style="margin: 0 0 8px 0; font-size: 24px; color: #111827; font-weight: 600;">Refund Case Details</h1>
                            <p style="margin: 0; color: #6b7280; font-size: 14px;">Case ID: <?php echo htmlspecialchars($caseIdString, ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>
                        <div>
                            <span class="status-badge <?php echo $normalizedStatus; ?>" style="padding: 8px 16px; border-radius: 6px; font-weight: 600; font-size: 14px;">
                                <?php echo getStatusDisplayName($normalizedStatus); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="detail-content" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-bottom: 24px;">
                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">Taxpayer Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <?php if ($taxCategory == 'road'): ?>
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
                            <?php if (isset($caseData['name'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Name:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['name'], ENT_QUOTES, 'UTF-8'); ?></span>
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
                            <?php if (isset($caseData['address'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Address:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['address'], ENT_QUOTES, 'UTF-8'); ?></span>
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

                    <?php if ($taxCategory === 'road'): ?>
                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">Road Tax Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Plate Number:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['plateNumber'] ?? $vehicle['plateNumber'] ?? $caseData['plate'] ?? $vehicle['plate'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Chassis:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['chassis'] ?? $vehicle['chassis'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Engine No:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['engineNo'] ?? $vehicle['engineNo'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Make:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['make'] ?? $vehicle['make'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Model:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php 
                                    $make = $caseData['make'] ?? $vehicle['make'] ?? '';
                                    $model = $caseData['model'] ?? $vehicle['model'] ?? '';
                                    $makeModel = trim(($make ? $make . ' ' : '') . ($model ? $model : ''));
                                    echo htmlspecialchars($makeModel ?: 'N/A', ENT_QUOTES, 'UTF-8'); 
                                ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Manufacture Year:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['manufacture'] ?? $vehicle['manufacture'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Transmission:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['transmission'] ?? $vehicle['transmission'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Variant:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['variant'] ?? $vehicle['variant'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">CC:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php 
                                    $ccValue = $caseData['cc'] ?? 0;
                                    if (is_object($ccValue) && method_exists($ccValue, '__toString')) {
                                        $ccValue = (string)$ccValue;
                                    }
                                    echo htmlspecialchars(normalizeValue($ccValue), ENT_QUOTES, 'UTF-8'); 
                                ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Ownership:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['ownership'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Effective Start:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['effectiveStart'] ?? $roadtax['effectiveStart'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Effective End:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['effectiveEnd'] ?? $roadtax['effectiveEnd'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Region:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['region'] ?? $roadtax['region'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Unpaid Amount (Road Tax):</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php 
                                    $roadTaxValue = $caseData['roadTax'] ?? 0;
                                    if (is_object($roadTaxValue) && method_exists($roadTaxValue, '__toString')) {
                                        $roadTaxValue = (string)$roadTaxValue;
                                    }
                                    if (is_array($roadTaxValue)) {
                                        $roadTaxValue = $roadTaxValue['$numberDouble'] ?? $roadTaxValue['$numberInt'] ?? 0;
                                    }
                                    echo number_format(normalizeValue($roadTaxValue), 2); 
                                ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Amount:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php 
                                    $amountValue = $caseData['amount'] ?? $roadtax['amount'] ?? 0;
                                    if (is_object($amountValue) && method_exists($amountValue, '__toString')) {
                                        $amountValue = (string)$amountValue;
                                    }
                                    echo number_format(normalizeValue($amountValue), 2); 
                                ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Status:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['status'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        </div>
                    </div>
                    <?php elseif ($taxCategory === 'income'): ?>
                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">Income Tax Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <?php if (isset($caseData['totalIncome'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Income:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['totalIncome']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['totalRelief'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Relief:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['totalRelief']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['chargeableIncome'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Chargeable Income:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['chargeableIncome']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['totalIncomeTax'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Income Tax:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['totalIncomeTax']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['totalRebate'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Rebate:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['totalRebate']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['totalTaxCharged'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Total Pay:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($caseData['totalTaxCharged']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['status'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Status:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst($caseData['status']), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['createdAt'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Submitted Date:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo formatDate($caseData['createdAt']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="info-card" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                        <h3 style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">Refund Information</h3>
                        <div class="info-grid" style="display: flex; flex-direction: column; gap: 16px;">
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Tax Category:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo getCategoryDisplayName($taxCategory); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Refund Amount:</span>
                                <span style="color: #166534; font-size: 15px; font-weight: 600;">RM <?php echo number_format($refundAmount, 2); ?></span>
                            </div>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Refund Reason:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $caseData['refundReason'] ?? 'Overpayment')), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        <?php
                        $refundAudit = null;
                        $refundCompletedAudit = null;
                        if (isset($caseData['audit']) && is_array($caseData['audit'])) {
                            foreach ($caseData['audit'] as $auditEntry) {
                                if (isset($auditEntry['event']) && $auditEntry['event'] === 'REFUND_INITIATED') {
                                    $refundAudit = $auditEntry;
                                }
                                if (isset($auditEntry['event']) && $auditEntry['event'] === 'REFUND_COMPLETED') {
                                    $refundCompletedAudit = $auditEntry;
                                }
                            }
                        }
                        ?>
                            <?php if ($refundAudit && isset($refundAudit['amount'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Amount:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;">RM <?php echo number_format(normalizeValue($refundAudit['amount']), 2); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($refundAudit && isset($refundAudit['by'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">By:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($refundAudit['by'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($refundAudit && isset($refundAudit['at'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">At:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo formatDate($refundAudit['at']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['initialRefundAt'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Initial Refund At:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo formatDate($caseData['initialRefundAt']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['initialRefundBy'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Initial Refund By:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['initialRefundBy'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['initialRefundById'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Initial Refund By ID:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['initialRefundById'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['initialRefundByName'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Initial Refund By Name:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['initialRefundByName'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundBankName']) && $normalizedStatus === 'refunded'): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Bank Name:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['refundBankName'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundAccountNo']) && $normalizedStatus === 'refunded'): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Account Number:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['refundAccountNo'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundReferenceId']) && $normalizedStatus === 'refunded'): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Reference ID:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo htmlspecialchars($caseData['refundReferenceId'], ENT_QUOTES, 'UTF-8'); ?></span>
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
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Completed By:</span>
                                <?php if ($completedBy): ?>
                                    <span style="color: #111827; font-size: 15px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($completedBy, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if ($completedByName): ?>
                                        <span style="color: #6b7280; font-size: 12px; margin-top: 2px;"><?php echo htmlspecialchars($completedByName, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: #9ca3af; font-size: 15px; font-weight: 500;">Not available</span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundCompletedAt']) && $normalizedStatus === 'refunded'): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Completed At:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo formatDate($caseData['refundCompletedAt']); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundCancelledBy'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Cancelled/Rejected By:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600; font-family: monospace;"><?php echo htmlspecialchars($caseData['refundCancelledBy'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if (isset($caseData['refundCancelledByName'])): ?>
                                    <span style="color: #6b7280; font-size: 12px; margin-top: 2px;"><?php echo htmlspecialchars($caseData['refundCancelledByName'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($caseData['refundCancelledAt'])): ?>
                            <div class="info-item" style="display: flex; flex-direction: column; gap: 4px;">
                                <span style="color: #6b7280; font-size: 13px; font-weight: 500;">Cancelled At:</span>
                                <span style="color: #111827; font-size: 15px; font-weight: 600;"><?php echo formatDate($caseData['refundCancelledAt']); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <?php 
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
                                    $logByName = $log['byName'] ?? null;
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
                                                <span style="color: #6b7280; display: block; font-size: 11px;">
                                                    By: <?php echo htmlspecialchars($logBy, ENT_QUOTES, 'UTF-8'); ?>
                                                    <?php if($logByName): ?>
                                                        (<?php echo htmlspecialchars($logByName, ENT_QUOTES, 'UTF-8'); ?>)
                                                    <?php endif; ?>
                                                </span>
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
                
                <?php if ($taxCategory === 'land'): ?>
                <div class="info-card" style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 24px;">
                    <h3 style="margin: 0 0 16px 0; font-size: 18px; color: #111827; border-bottom: 2px solid #e5e7eb; padding-bottom: 8px;">Land Tax Details</h3>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <?php if (isset($caseData['lotNumber'])): ?>
                        <div class="info-row">
                            <span style="color: #6b7280; font-size: 14px;">Lot Number:</span>
                            <strong style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['lotNumber'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($caseData['landSize'])): ?>
                        <div class="info-row">
                            <span style="color: #6b7280; font-size: 14px;">Land Size:</span>
                            <strong style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['landSize'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($caseData['state'])): ?>
                        <div class="info-row">
                            <span style="color: #6b7280; font-size: 14px;">State:</span>
                            <strong style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['state'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php elseif ($taxCategory === 'assessment'): ?>
                <div class="info-card" style="background: white; padding: 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 24px;">
                    <h3 style="margin: 0 0 16px 0; font-size: 18px; color: #111827; border-bottom: 2px solid #e5e7eb; padding-bottom: 8px;">Assessment Tax Details</h3>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <?php if (isset($caseData['propertyAddress'])): ?>
                        <div class="info-row">
                            <span style="color: #6b7280; font-size: 14px;">Property Address:</span>
                            <strong style="color: #111827; font-size: 14px;"><?php echo htmlspecialchars($caseData['propertyAddress'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($caseData['annualValue'])): ?>
                        <div class="info-row">
                            <span style="color: #6b7280; font-size: 14px;">Annual Value:</span>
                            <strong style="color: #111827; font-size: 14px;">RM <?php echo number_format(normalizeValue($caseData['annualValue']), 2); ?></strong>
                        </div>
                        <?php endif; ?>
                        <?php if (isset($caseData['annual_taxl'])): ?>
                        <div class="info-row">
                            <span style="color: #6b7280; font-size: 14px;">Annual Tax:</span>
                            <strong style="color: #111827; font-size: 14px;">RM <?php echo number_format(normalizeValue($caseData['annual_taxl']), 2); ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="action-section" style="background: white; padding: 24px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); max-width: 800px; margin: 0 auto;">
                    <h3 style="margin: 0 0 20px 0; font-size: 18px; color: #111827; font-weight: 600; border-bottom: 2px solid #e5e7eb; padding-bottom: 12px;">Actions</h3>
                    <div style="display: flex; gap: 16px; justify-content: center; align-items: center; padding: 20px 0;">
                        <?php if ($normalizedStatus === 'refund_processing'): ?>
                        <button id="btnCancelRefund" class="action-btn cancel" onclick="cancelRefund()" style="padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 14px; background: #dc2626; color: white; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease;">
                            <i class="fas fa-times"></i>
                            Cancel Refund
                        </button>
                        <button id="btnCompleteRefund" class="action-btn complete" onclick="completeRefund()" style="padding: 12px 24px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 14px; background: #166534; color: white; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s ease;">
                            <i class="fas fa-check"></i>
                            Complete Refund
                        </button>
                        <?php else: ?>
                        <p style="color: #6b7280; font-size: 14px; margin: 0; text-align: center;">This refund case has already been processed.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script>
        const caseId = '<?php echo htmlspecialchars($caseIdString, ENT_QUOTES, 'UTF-8'); ?>';
        const collectionName = '<?php echo htmlspecialchars($collectionName, ENT_QUOTES, 'UTF-8'); ?>';
        const refundAmount = <?php echo $refundAmount; ?>;
        const currentStatus = '<?php echo $normalizedStatus; ?>';
        <?php if ($taxCategory === 'road'): ?>
        const referenceId = '<?php echo htmlspecialchars($vehicle['plate'] ?? $caseData['plate'] ?? '', ENT_QUOTES, 'UTF-8'); ?>';
        <?php endif; ?>

        function goBack() {
            window.location.href = 'payment_refund.php';
        }

        function completeRefund() {
            processRefund(caseId);
        }

        function processRefund(recordId) {
            Swal.fire({
                title: 'Process Refund Disbursement',
                html: `
                    <p style="font-size:14px; color:#666; margin-bottom:15px;">
                        Please enter the recipient's bank details to record this transaction.
                    </p>
                    <div style="text-align:left">
                        <label><strong>Bank Name:</strong></label>
                        <select id="bankName" class="swal2-input" style="margin-top:5px; width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                            <option value="Maybank">Maybank</option>
                            <option value="CIMB">CIMB Bank</option>
                            <option value="Public Bank">Public Bank</option>
                            <option value="RHB">RHB Bank</option>
                            <option value="Hong Leong">Hong Leong Bank</option>
                            <option value="Bank Islam">Bank Islam</option>
                        </select>
                        <label style="margin-top:10px; display:block;"><strong>Account Number:</strong></label>
                        <input id="accNum" class="swal2-input" placeholder="e.g. 1122334455" style="margin-top:5px; width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <label style="margin-top:10px; display:block;"><strong>Reference ID (Proof):</strong></label>
                        <input id="refId" class="swal2-input" type="text" value="${referenceId || ''}" placeholder="${referenceId || 'e.g. REF-2025-001'}" readonly style="margin-top:5px; width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; cursor:not-allowed;">
                    </div>
                `,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: 'Confirm Transfer',
                confirmButtonColor: '#166534',
                cancelButtonText: 'Cancel',
                didOpen: () => {
                    const refInput = document.getElementById('refId');
                    if (refInput) {
                        refInput.removeAttribute('readonly');
                        refInput.removeAttribute('disabled');
                        refInput.readOnly = false;
                        refInput.disabled = false;
                    }
                },
                preConfirm: () => {
                    const bank = document.getElementById('bankName').value;
                    const acc = document.getElementById('accNum').value;
                    const ref = document.getElementById('refId').value;
                    if (!acc || !ref) {
                        Swal.showValidationMessage('Please enter Account Number and Reference ID');
                        return false;
                    }
                    return { bank: bank, account: acc, reference: ref };
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    submitRefundToDatabase(recordId, result.value);
                }
            });
        }

        function submitRefundToDatabase(id, details) {
            Swal.fire({title: 'Processing...', didOpen: () => Swal.showLoading()});
            
            fetch('../api/complete_refund.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: id,
                    collection: collectionName,
                    bank_name: details.bank,
                    account_no: details.account,
                    reference_id: details.reference,
                    amount: refundAmount,
                    action: 'complete_refund'
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    Swal.fire('Refunded!', `Money transferred to ${details.bank}.`, 'success')
                    .then(() => window.location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Update failed.', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('Error', 'System error occurred.', 'error');
            });
        }

        function cancelRefund() {
            Swal.fire({
                title: 'Cancel Refund?',
                text: 'Are you sure you want to cancel this refund request?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, Cancel Refund',
                cancelButtonText: 'No, Keep It'
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('../api/process_refund.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            id: caseId,
                            collection: collectionName,
                            action: 'cancel',
                            amount: refundAmount
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Success!', 'Refund request cancelled successfully.', 'success')
                            .then(() => {
                                window.location.href = 'payment_refund.php';
                            });
                        } else {
                            Swal.fire('Error', data.message || 'Failed to cancel refund.', 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        Swal.fire('Error', 'System error occurred.', 'error');
                    });
                }
            });
        }
    </script>
</body>
</html>

