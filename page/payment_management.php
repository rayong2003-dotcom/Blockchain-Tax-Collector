<?php 
require '../component/require.php';
require '../config/database.php';
  

$billRecords = [];
$billLoadError = null;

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
    
    foreach ($results as $doc) {
        $normalized = normalizeBillValue($doc);
        if (isset($normalized['_id'])) {
            $normalized['id'] = (string)$normalized['_id'];
            unset($normalized['_id']);
        }
        
        // Handle bill_amount if it's in nested format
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
        
        $normalized['taxpayerName'] = $taxpayerName;
        $billRecords[] = $normalized;
    }
} catch (Exception $e) {
    $billLoadError = $e->getMessage();
    error_log("Bill Records Error: " . $e->getMessage());
    $billRecords = [];
}

// Pagination setup
$recordsPerPage = 3;
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$totalRecords = count($billRecords);
$totalPages = ceil($totalRecords / $recordsPerPage);
$currentPage = min($currentPage, max(1, $totalPages)); // Ensure page is within valid range

// Get records for current page
$startIndex = ($currentPage - 1) * $recordsPerPage;
$paginatedRecords = array_slice($billRecords, $startIndex, $recordsPerPage);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Payment Management — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/payment_management.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>
<div class="dashboard-container">
<?php include '../reuse/sidebarPage.php'; ?>
    <!-- MAIN CONTENT -->
    <div class="main-content">

        <header class="header">
            <div class="header-left">
                <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                <div class="breadcrumb">
                    <a href="../index.php" class="breadcrumb-link">Home</a>
                    <i class="fas fa-chevron-right"></i>
                    <a href="payment_refund_management.php" class="breadcrumb-link">Payment & Refund Management</a>
                    <i class="fas fa-chevron-right"></i>
                    <span>Payment Management</span>
                </div>
            </div>

            <div class="header-right">
                <div class="user-profile" id="userProfile">
                    <img id="headerProfileAvatar" class="user-avatar" alt="Profile Picture" />
                    <i class="fas fa-chevron-down dropdown-icon"></i>
                    <div class="user-dropdown" id="userDropdown">
                        <a href="profile.php" class="dropdown-item"><i class="fas fa-user"></i> Profile</a>
                        <div class="dropdown-divider"></div>
                        <div class="dropdown-item logout-item" id="logoutBtn"><i class="fas fa-sign-out-alt"></i> Logout</div>
                    </div>
                </div>
            </div>
        </header>

        <div class="payment-management-container">

            <!-- Page Header -->
            <div class="page-header">
                <div class="header-content">
                    <button class="back-button" onclick="window.location.href='payment_refund_management.php'">
                        <i class="fas fa-arrow-left"></i>
                        Back to Payment & Refund Management
                    </button>
                    <div class="title-section">
                        <h1>Payment Management</h1>
                        <p>Review and reconcile taxpayer payments</p>
                    </div>
                </div>
            </div>

            <!-- Summary Statistics -->
            <div class="summary-cards">
                <?php
                $totalBills = count($billRecords);
                $totalAmount = 0;
                $pendingCount = 0;
                $paidCount = 0;
                
                foreach ($billRecords as $bill) {
                    $amount = floatval($bill['bill_amount'] ?? 0);
                    $totalAmount += $amount;
                    $status = strtolower($bill['bill_status'] ?? 'pending');
                    if ($status === 'pending') {
                        $pendingCount++;
                    } elseif ($status === 'paid' || $status === 'completed') {
                        $paidCount++;
                    }
                }
                ?>
                <div class="summary-card">
                    <div class="card-icon" style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    <div class="card-content">
                        <h3>Total Bills</h3>
                        <p><?= $totalBills ?></p>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="card-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="card-content">
                        <h3>Paid Bills</h3>
                        <p><?= $paidCount ?></p>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="card-icon" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="card-content">
                        <h3>Pending Bills</h3>
                        <p><?= $pendingCount ?></p>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="card-icon" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                    <div class="card-content">
                        <h3>Total Amount</h3>
                        <p>RM <?= number_format($totalAmount, 2) ?></p>
                    </div>
                </div>
            </div>

            <!-- FILTERS -->
            <div class="filters-section">
                <div class="filters-header">
                    <h3>Filter Records</h3>
                    <p>Use filters to find specific payment records</p>
                </div>

                <div class="filters-grid">
                    <div class="filter-group">
                        <label>Bill Type</label>
                        <select id="billTypeFilter" class="filter-select">
                            <option value="">All Types</option>
                            <option value="income">Income Tax</option>
                            <option value="road">Road Tax</option>
                            <option value="assessment">Assessment Tax</option>
                            <option value="land">Land Tax</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label>Status</label>
                        <select id="statusFilter" class="filter-select">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="paid">Paid</option>
                            <option value="completed">Completed</option>
                            <option value="overdue">Overdue</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label>Date From</label>
                        <input type="date" id="dateFrom" class="filter-input">
                    </div>

                    <div class="filter-group">
                        <label>Date To</label>
                        <input type="date" id="dateTo" class="filter-input">
                    </div>

                    <div class="filter-group">
                        <label>Search</label>
                        <input type="text" id="searchInput" class="filter-input" placeholder="Search by bill ID, tax ID, or user ID">
                    </div>

                    <div class="filter-actions">
                        <button class="apply-filters-btn"><i class="fas fa-filter"></i> Apply</button>
                        <button class="clear-filters-btn"><i class="fas fa-times"></i> Clear</button>
                    </div>
                </div>
            </div>

            <!-- RECORDS TABLE -->
            <div class="records-section">

                <h3>Bill Records</h3>

                <?php if ($billLoadError): ?>
                    <div class="error-banner" style="display:block; margin-bottom: 20px;">
                        <strong>Error:</strong> <?php echo htmlspecialchars($billLoadError, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="table-container">
                    <table class="records-table">
                        <thead>
                            <tr>
                                <th>Bill ID</th>
                                <th>Bill Type</th>
                                <th>Tax ID</th>
                                <th>Taxpayer</th>
                                <th>Amount (RM)</th>
                                <th>Status</th>
                                <th>Created Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody id="recordsTableBody">
                        <?php if (count($billRecords) === 0): ?>
                            <tr>
                                <td colspan="8" style="text-align:center;padding:40px;">
                                    <div style="display:flex;flex-direction:column;align-items:center;gap:12px;">
                                        <i class="fas fa-inbox" style="font-size:48px;color:#cbd5e1;"></i>
                                        <p style="color:#64748b;font-size:16px;font-weight:500;margin:0;">No bill records found</p>
                                        <p style="color:#94a3b8;font-size:14px;margin:0;">Try adjusting your filters or check back later</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            function getBillViewUrl($billType, $billId) {
                                $billTypeLower = strtolower($billType ?? '');
                                $viewPages = [
                                    'land' => 'payment_land_tax.php',
                                    'income' => 'payment_income_tax.php',
                                    'assessment' => 'payment_assessment.php',
                                    'road' => 'payment_road.php'
                                ];
                                
                                $viewPage = $viewPages[$billTypeLower] ?? 'view_bill.php';
                                return $viewPage . '?id=' . urlencode($billId);
                            }
                            
                            foreach ($paginatedRecords as $bill): 
                                $billId = $bill['id'] ?? $bill['_id'] ?? '-';
                                $billType = ucfirst($bill['bill_type'] ?? '-');
                                $billTypeRaw = strtolower($bill['bill_type'] ?? '');
                                $taxId = htmlspecialchars($bill['bill_taxId'] ?? '-', ENT_QUOTES, 'UTF-8');
                                $userId = htmlspecialchars($bill['userId'] ?? '-', ENT_QUOTES, 'UTF-8');
                                $taxpayerName = htmlspecialchars($bill['taxpayerName'] ?? 'Unknown', ENT_QUOTES, 'UTF-8');
                                $amount = floatval($bill['bill_amount'] ?? 0);
                                $status = ucfirst($bill['bill_status'] ?? 'Pending');
                                
                                // Format created date
                                $createdAt = $bill['bill_createdAt'] ?? null;
                                $dateDisplay = '-';
                                if ($createdAt) {
                                    try {
                                        if (is_string($createdAt)) {
                                            $date = new DateTime($createdAt);
                                            $dateDisplay = $date->format('d M Y H:i');
                                        } elseif ($createdAt instanceof MongoDB\BSON\UTCDateTime) {
                                            $milliseconds = (int)(string)$createdAt;
                                            $seconds = floor($milliseconds / 1000);
                                            $date = new DateTime();
                                            $date->setTimestamp($seconds);
                                            $dateDisplay = $date->format('d M Y H:i');
                                        }
                                    } catch (Exception $e) {
                                        $dateDisplay = '-';
                                    }
                                }
                                
                                $viewUrl = getBillViewUrl($billTypeRaw, $billId);
                            ?>
                            <tr data-record-id="<?= htmlspecialchars($billId, ENT_QUOTES, 'UTF-8') ?>">
                                <td><?= htmlspecialchars($bill['bill_id'] ?? $billId, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= $billType ?></td>
                                <td><?= $taxId ?></td>
                                <td><?= $taxpayerName ?></td>
                                <td>RM <?= number_format($amount, 2) ?></td>
                                <td>
                                    <span class="status-badge status-<?= strtolower($status) ?>">
                                        <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td><?= $dateDisplay ?></td>
                                <td>
                                    <a href="<?= $viewUrl ?>" class="action-btn">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>

                    </table>
                </div>

                <!-- Pagination Controls -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination-container" style="display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 24px; padding: 20px;">
                    <button 
                        class="pagination-btn" 
                        onclick="window.location.href='?page=<?= max(1, $currentPage - 1) ?>'"
                        <?= $currentPage <= 1 ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : '' ?>
                        style="padding: 8px 16px; border: 1px solid #e5e7eb; background: white; border-radius: 6px; cursor: pointer; color: #374151; font-weight: 500; transition: all 0.2s;">
                        <i class="fas fa-chevron-left"></i> Previous
                    </button>
                    
                    <div class="pagination-numbers" style="display: flex; gap: 4px;">
                        <?php
                        // Show page numbers
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPages, $currentPage + 2);
                        
                        // Show first page if not in range
                        if ($startPage > 1) {
                            echo '<a href="?page=1" class="pagination-number" style="padding: 8px 12px; border: 1px solid #e5e7eb; background: white; border-radius: 6px; text-decoration: none; color: #374151; font-weight: 500; transition: all 0.2s;">1</a>';
                            if ($startPage > 2) {
                                echo '<span style="padding: 8px 4px; color: #6b7280;">...</span>';
                            }
                        }
                        
                        // Show page numbers in range
                        for ($i = $startPage; $i <= $endPage; $i++) {
                            $isActive = $i === $currentPage;
                            $style = $isActive 
                                ? 'background: #3b82f6; color: white; border-color: #3b82f6;' 
                                : 'background: white; color: #374151; border-color: #e5e7eb;';
                            echo '<a href="?page=' . $i . '" class="pagination-number" style="padding: 8px 12px; border: 1px solid; border-radius: 6px; text-decoration: none; font-weight: 500; transition: all 0.2s; ' . $style . '">' . $i . '</a>';
                        }
                        
                        // Show last page if not in range
                        if ($endPage < $totalPages) {
                            if ($endPage < $totalPages - 1) {
                                echo '<span style="padding: 8px 4px; color: #6b7280;">...</span>';
                            }
                            echo '<a href="?page=' . $totalPages . '" class="pagination-number" style="padding: 8px 12px; border: 1px solid #e5e7eb; background: white; border-radius: 6px; text-decoration: none; color: #374151; font-weight: 500; transition: all 0.2s;">' . $totalPages . '</a>';
                        }
                        ?>
                    </div>
                    
                    <button 
                        class="pagination-btn" 
                        onclick="window.location.href='?page=<?= min($totalPages, $currentPage + 1) ?>'"
                        <?= $currentPage >= $totalPages ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : '' ?>
                        style="padding: 8px 16px; border: 1px solid #e5e7eb; background: white; border-radius: 6px; cursor: pointer; color: #374151; font-weight: 500; transition: all 0.2s;">
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                    
                    <div style="margin-left: 16px; color: #6b7280; font-size: 14px;">
                        Page <?= $currentPage ?> of <?= $totalPages ?> (<?= $totalRecords ?> records)
                    </div>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>

    <script>
        window.billRecordsFromPHP = <?php echo json_encode($billRecords, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        <?php if ($billLoadError): ?>
        window.billLoadError = <?php echo json_encode($billLoadError); ?>;
        <?php endif; ?>
    </script>
    <script src="../js/script.js"></script>
    <script src="../js/payment_management.js"></script>
</body>
</html>
