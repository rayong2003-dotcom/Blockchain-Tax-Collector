<?php 
require '../component/require.php';
require 'report_restrict.php'; 
require '../config/database.php';

$paymentRecords = [];
$paymentLoadError = null;

// Normalize MongoDB BSON values
function normalizeBillValue($value) {
    if ($value instanceof MongoDB\BSON\ObjectId) {
        return (string)$value;
    }
    
    if ($value instanceof MongoDB\BSON\UTCDateTime) {
        $milliseconds = (int)(string)$value;
        $seconds = (int)floor($milliseconds / 1000);
        return gmdate('c', $seconds);
    }
    
    if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
        $value = iterator_to_array($value);
    }
    
    if (is_array($value)) {
        $normalized = [];
        foreach ($value as $key => $val) {
            $normalized[$key] = normalizeBillValue($val);
        }
        return $normalized;
    }
    
    // Handle numberDouble and numberInt
    if (is_object($value)) {
        $className = get_class($value);
        if (strpos($className, 'Int64') !== false || strpos($className, 'Int32') !== false) {
            return (int)(string)$value;
        }
        if (strpos($className, 'Decimal128') !== false || strpos($className, 'numberDouble') !== false) {
            return (float)(string)$value;
        }
    }
    
    return $value;
}

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $billCollection = $db->bill ?? null;
    if (!$billCollection) {
        throw new Exception("bill collection does not exist.");
    }

    $results = $billCollection->find([], ['sort' => ['_id' => -1]]);
    $usersCollection = $db->users ?? null;
    
    // Also fetch refunds from tax collections
    $refundCollections = [
        ['name' => 'efilings', 'category' => 'Income', 'amountField' => 'refundAmount'],
        ['name' => 'landTax', 'category' => 'Land', 'amountField' => 'refundAmount'],
        ['name' => 'assessment_tax', 'category' => 'Assessment', 'amountField' => 'refundAmount'],
        ['name' => 'roadTax', 'category' => 'Road', 'amountField' => 'refundAmount']
    ];
    
    $refundCollections = [
        ['name' => 'efilings', 'category' => 'Income', 'amountField' => 'refundAmount'],
        ['name' => 'landTax', 'category' => 'Land', 'amountField' => 'refundAmount'],
        ['name' => 'assessment_tax', 'category' => 'Assessment', 'amountField' => 'refundAmount'],
        ['name' => 'roadTax', 'category' => 'Road', 'amountField' => 'refundAmount']
    ];
    
    foreach ($results as $doc) {
        $normalized = normalizeBillValue($doc);
        if (isset($normalized['_id'])) {
            $normalized['id'] = (string)$normalized['_id'];
            unset($normalized['_id']);
        }
        
        if (isset($normalized['bill_amount'])) {
            if (is_array($normalized['bill_amount'])) {
                $normalized['bill_amount'] = floatval($normalized['bill_amount']['$numberDouble'] ?? $normalized['bill_amount']['$numberInt'] ?? 0);
            } else {
                $normalized['bill_amount'] = floatval($normalized['bill_amount']);
            }
        }
        
        $taxpayerName = 'Unknown';
        $billUserId = $normalized['userId'] ?? null;
        
        if ($billUserId && $usersCollection) {
            try {
                $userDoc = null;
                $cleanUserId = preg_replace('/[-\s]/', '', (string)$billUserId);
                
                // Try multiple query strategies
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
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userTaxId' => $billUserId]);
                }
                if (!$userDoc) {
                    $userDoc = $usersCollection->findOne(['userTaxId' => $cleanUserId]);
                }
                
                if ($userDoc) {
                    // Try to get name from various possible fields
                    $taxpayerName = $userDoc['userName'] ?? $userDoc['name'] ?? $userDoc['fullName'] ?? '';
                    
                    if (empty($taxpayerName)) {
                        // Search for any field containing 'name'
                        foreach ($userDoc as $key => $value) {
                            if (stripos($key, 'name') !== false && is_string($value) && !empty($value)) {
                                $taxpayerName = $value;
                                break;
                            }
                        }
                    }
                    
                    if (empty($taxpayerName)) {
                        $taxpayerName = 'Unknown';
                    }
                }
            } catch (Exception $e) {
                error_log("Error fetching user name for userId {$billUserId}: " . $e->getMessage());
            }
        }
        
        // Format dates
        $dueDate = null;
        $paidDate = null;
        $createdAt = $normalized['bill_createdAt'] ?? null;
        
        if ($createdAt) {
            try {
                if (is_string($createdAt)) {
                    $date = new DateTime($createdAt);
                    $dueDate = $date->format('Y-m-d');
                } elseif ($createdAt instanceof MongoDB\BSON\UTCDateTime) {
                    $milliseconds = (int)(string)$createdAt;
                    $seconds = floor($milliseconds / 1000);
                    $date = new DateTime();
                    $date->setTimestamp($seconds);
                    $dueDate = $date->format('Y-m-d');
                }
            } catch (Exception $e) {
                $dueDate = null;
            }
        }
        
        // Determine status
        $status = 'Pending';
        $billStatus = strtolower($normalized['bill_status'] ?? 'pending');
        if ($billStatus === 'paid' || $billStatus === 'completed') {
            $status = 'Paid';
            $paidDate = $dueDate; // Use created date as paid date for now
        } elseif ($billStatus === 'refunded' || $billStatus === 'refund') {
            $status = 'Refunded';
        } elseif ($billStatus === 'overdue') {
            $status = 'Overdue';
        } else {
            $status = 'Pending';
        }
        
        // Extract year and month from period or date
        $year = date('Y');
        $month = date('m');
        if ($dueDate) {
            $dateParts = explode('-', $dueDate);
            if (count($dateParts) >= 2) {
                $year = $dateParts[0];
                $month = $dateParts[1];
            }
        }
        
        // Map bill_type to category
        $billType = strtolower($normalized['bill_type'] ?? '');
        $category = 'Income';
        if (strpos($billType, 'income') !== false) {
            $category = 'Income';
        } elseif (strpos($billType, 'assessment') !== false) {
            $category = 'Assessment';
        } elseif (strpos($billType, 'land') !== false) {
            $category = 'Land';
        } elseif (strpos($billType, 'road') !== false) {
            $category = 'Road';
        }
        
        // Create payment record in format expected by JavaScript
        $paymentRecords[] = [
            'id' => $normalized['id'] ?? $normalized['bill_id'] ?? uniqid(),
            'taxpayer' => $taxpayerName,
            'taxId' => $normalized['bill_taxId'] ?? '-',
            'category' => $category,
            'amount' => floatval($normalized['bill_amount'] ?? 0),
            'status' => $status,
            'dueDate' => $dueDate ?? date('Y-m-d'),
            'paidDate' => $paidDate,
            'period' => $year . '-' . $month,
            'year' => intval($year)
        ];
    }
    
    // Fetch refunds from tax collections
    foreach ($refundCollections as $collectionInfo) {
        try {
            $collection = $db->{$collectionInfo['name']} ?? null;
            if (!$collection) {
                continue;
            }
            
            // Find records with refunded status
            $refundResults = $collection->find([
                '$or' => [
                    ['status' => 'refunded'],
                    ['status' => 'refund'],
                    ['refundAmount' => ['$exists' => true, '$gt' => 0]]
                ]
            ], ['sort' => ['_id' => -1]]);
            
            foreach ($refundResults as $doc) {
                $status = strtolower($doc['status'] ?? '');
                
                // Only process if status is refunded or has refundAmount
                if (strpos($status, 'refund') === false && !isset($doc['refundAmount'])) {
                    continue;
                }
                
                // Get refund amount
                $refundAmount = 0;
                if (isset($doc['refundAmount'])) {
                    $rawAmount = $doc['refundAmount'];
                    if (is_array($rawAmount)) {
                        $rawAmount = $rawAmount['$numberDouble'] ?? $rawAmount['$numberInt'] ?? 0;
                    }
                    $refundAmount = floatval($rawAmount);
                }
                
                if ($refundAmount <= 0) {
                    continue;
                }
                
                // Get taxpayer name
                $taxpayerName = 'Unknown';
                $nameFields = ['name', 'propertyOwner', 'owner_name', 'taxpayerName'];
                foreach ($nameFields as $field) {
                    if (isset($doc[$field]) && !empty($doc[$field])) {
                        $taxpayerName = $doc[$field];
                        break;
                    }
                }
                
                // Get dates
                $dueDate = null;
                $paidDate = null;
                $createdAt = $doc['refundCompletedAt'] ?? $doc['refundInitiatedAt'] ?? $doc['createdAt'] ?? null;
                
                if ($createdAt) {
                    try {
                        if ($createdAt instanceof MongoDB\BSON\UTCDateTime) {
                            $milliseconds = (int)(string)$createdAt;
                            $seconds = floor($milliseconds / 1000);
                            $date = new DateTime();
                            $date->setTimestamp($seconds);
                            $dueDate = $date->format('Y-m-d');
                            $paidDate = $dueDate;
                        } elseif (is_string($createdAt)) {
                            $date = new DateTime($createdAt);
                            $dueDate = $date->format('Y-m-d');
                            $paidDate = $dueDate;
                        }
                    } catch (Exception $e) {
                        $dueDate = date('Y-m-d');
                        $paidDate = $dueDate;
                    }
                } else {
                    $dueDate = date('Y-m-d');
                    $paidDate = $dueDate;
                }
                
                // Extract year and month
                $year = date('Y');
                $month = date('m');
                if ($dueDate) {
                    $dateParts = explode('-', $dueDate);
                    if (count($dateParts) >= 2) {
                        $year = $dateParts[0];
                        $month = $dateParts[1];
                    }
                }
                
                // Create refund record
                $paymentRecords[] = [
                    'id' => (string)$doc['_id'],
                    'taxpayer' => $taxpayerName,
                    'taxId' => $doc['taxpayerId'] ?? $doc['userId'] ?? '-',
                    'category' => $collectionInfo['category'],
                    'amount' => $refundAmount,
                    'status' => 'Refunded',
                    'dueDate' => $dueDate,
                    'paidDate' => $paidDate,
                    'period' => $year . '-' . $month,
                    'year' => intval($year)
                ];
            }
        } catch (Exception $e) {
            error_log("Error fetching refunds from {$collectionInfo['name']}: " . $e->getMessage());
        }
    }
} catch (Exception $e) {
    $paymentLoadError = $e->getMessage();
    error_log("Payment Records Error: " . $e->getMessage());
    $paymentRecords = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Reports & Analytics - Blockchain Tax Collector</title>

  <!-- Your styles (optional; JS also injects base styles) -->
  <link rel="stylesheet" href="../css/styles.css" />
  <link rel="stylesheet" href="../css/reports_analytics.css" />
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <!-- Chart.js (optional but recommended for charts) -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
  <div class="dashboard-container">
    <!-- Sidebar -->
    <?php include '../reuse/sidebarPage.php'; ?>

    <!-- Main Content -->
    <main class="main-content">
      <!-- Header -->
      <header class="header">
        <div class="header-left">
          <button class="menu-toggle"><i class="fas fa-bars"></i></button>
          <h1>Reports &amp; Analytics</h1>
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

      <!-- Tax Reports UI mounts here (built entirely by reports_analytics.js) -->
      <section id="taxReportsRoot"></section>
      <noscript style="color:#b91c1c; display:block; margin:12px 0;">
        JavaScript is required to view Reports &amp; Analytics.
      </noscript>
    </main>
  </div>

  <!-- Your general app JS if needed -->
  <script src="../js/script.js"></script>

  <!-- Pass payment data from PHP to JavaScript -->
  <script>
    window.paymentRecordsFromPHP = <?php echo json_encode($paymentRecords, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    <?php if ($paymentLoadError): ?>
    window.paymentLoadError = <?php echo json_encode($paymentLoadError, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    <?php endif; ?>
  </script>

  <!-- Tax Reports script (your full code that builds filters, KPIs, charts, paginated table) -->
  <script src="../js/reports_analytics.js?v=2025-09-12"></script>
</body>
</html>
