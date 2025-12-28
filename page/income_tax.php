<?php 
require 'efilingRestrict.php';
require '../config/database.php';

// Retrieve e-filings data
$efilingsData = [];

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $efilingsCollection = $db->efilings;
    $usersCollection = $db->users;

    /* ----------------------------------------
       JOIN USER DATA
    ---------------------------------------- */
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

        // Fallback: userId
        if (!$user && isset($doc['userId'])) {
            try {
                $uid = $doc['userId'];
                if (!($uid instanceof MongoDB\BSON\ObjectId)) {
                    if (preg_match('/^[a-f0-9]{24}$/i', (string)$uid)) {
                        $uid = new MongoDB\BSON\ObjectId((string)$uid);
                    } else {
                        return null; // invalid objectId string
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

     /* ----------------------------------------
       DATE FORMATTER
    ---------------------------------------- */
    $formatDate = function($date) {
      if (!$date) return null;
      if (is_string($date)) return $date;

      if ($date instanceof MongoDB\BSON\UTCDateTime) {
          try {
              // Convert UTCDateTime to DateTime manually to avoid linter warnings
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


    /* ----------------------------------------
       FORMAT EFILING ITEM
    ---------------------------------------- */
    $formatEfiling = function($doc, $user, $isSingle = false) use ($formatDate) {

        // Assignee
        $assignee = null;
        if (isset($doc['assignee']) && is_array($doc['assignee'])) {
            $assigned = $doc['assignee']['assignedAt'] ?? null;
            $assignee = [
                'id' => (string)($doc['assignee']['id'] ?? ''),
                'name' => $doc['assignee']['name'] ?? '',
                'assignedAt' => $formatDate($assigned)
            ];
        } elseif (isset($doc['assignedStaffId']) || isset($doc['assignedStaffName'])) {
            $assigned = $doc['assignedAt'] ?? null;
            $assignee = [
                'id' => $doc['assignedStaffId'] ?? '',
                'name' => $doc['assignedStaffName'] ?? '',
                'assignedAt' => $formatDate($assigned)
            ];
        } elseif (!empty($doc['acceptedById']) || !empty($doc['acceptedByName'])) {
            $assignee = [
                'id' => $doc['acceptedById'] ?? '',
                'name' => $doc['acceptedByName'] ?? '',
                'assignedAt' => $formatDate($doc['acceptedAt'] ?? null),
                'type' => 'accepted'
            ];
        } elseif (isset($doc['status']) && strtolower($doc['status']) === 'approved' && !empty($doc['approvedByName'])) {
            $assignee = [
                'id' => $doc['approvedById'] ?? $doc['approvedBy'] ?? '',
                'name' => $doc['approvedByName'],
                'assignedAt' => $formatDate($doc['approvedAt'] ?? null),
                'type' => 'approved'
            ];
        } elseif (isset($doc['status']) && strtolower($doc['status']) === 'rejected' && !empty($doc['rejectedByName'])) {
            $assignee = [
                'id' => $doc['rejectedById'] ?? $doc['rejectedBy'] ?? '',
                'name' => $doc['rejectedByName'],
                'assignedAt' => $formatDate($doc['rejectedAt'] ?? null),
                'type' => 'rejected'
            ];
        } elseif (isset($doc['status']) && in_array(strtolower($doc['status']), ['needs-info','needsinfo']) && !empty($doc['needsInfoByName'])) {
            $assignee = [
                'id' => $doc['needsInfoById'] ?? $doc['needsInfoBy'] ?? '',
                'name' => $doc['needsInfoByName'],
                'assignedAt' => $formatDate($doc['needsInfoAt'] ?? null),
                'type' => 'needs-info'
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
        $efiling = [
            '_id' => (string)$doc['_id'],
            'id' => $filingId,
            'filingId' => $filingId,
            'efilingId' => $filingId,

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

            'totalIncome' => (string)$totalIncome,
            'totalRelief' => (string)$totalRelief,
            'totalTaxRelief' => $doc['totalTaxRelief'] ?? (string)$totalRelief,
            'totalAnnualIncome' => $doc['totalAnnualIncome'] ?? (string)$totalIncome,

            'userId' => isset($doc['userId']) ? (string)$doc['userId'] : null,

            'createdAt' => $formatDate($doc['createdAt'] ?? null),
            'updatedAt' => $formatDate($doc['updatedAt'] ?? null)
        ];

        // Debug only for list
        if (!$isSingle) {
            $efiling['_debug'] = [
                'hasTaxId' => !empty($doc['taxIdentificationNumber'] ?? $doc['userTaxId'] ?? $doc['tin'] ?? null),
                'taxIdValue' => $doc['taxIdentificationNumber'] ?? $doc['userTaxId'] ?? $doc['tin'] ?? null,
                'hasUser' => !empty($user),
                'userId' => $efiling['userId']
            ];
        } else {
            $efiling['audit'] = $doc['audit'] ?? [];
        }

        return $efiling;
    };

    $results = $efilingsCollection->find([], [
        'sort' => ['submittedAt' => -1, 'createdAt' => -1]
    ]);

    foreach ($results as $doc) {
        $user = $joinUserData($doc, $usersCollection);
        $efilingsData[] = $formatEfiling($doc, $user, false);
    }

} catch (Exception $e) {
    $efilingsData = [];
    error_log("Error fetching e-filings: " . $e->getMessage());
}

// Helper function to format date for display
$formatDisplayDate = function($dateString) {
    if (!$dateString) return '-';
    try {
        $date = new DateTime($dateString);
        return $date->format('d M Y');
    } catch (Exception $e) {
        return $dateString;
    }
};

// Helper function to get status badge HTML
$getStatusBadge = function($status) {
    $status = strtolower($status ?? 'pending');
    $badges = [
        'pending' => '<span class="status-badge pending">PENDING</span>',
        'assigned' => '<span class="status-badge assigned">ASSIGNED</span>',
        'needs-info' => '<span class="status-badge needs-info">NEEDS INFO</span>',
        'needsinfo' => '<span class="status-badge needs-info">NEEDS INFO</span>',
        'approved' => '<span class="status-badge approved">APPROVED</span>',
        'rejected' => '<span class="status-badge rejected">REJECTED</span>',
        'initial-refund' => '<span class="status-badge needs-info">INITIAL REFUND</span>',
        'refund_processing' => '<span class="status-badge needs-info">REFUND PROCESSING</span>',
        'refund-processing' => '<span class="status-badge needs-info">REFUND PROCESSING</span>',
        'refund' => '<span class="status-badge approved">REFUNDED</span>',
        'refunded' => '<span class="status-badge approved">REFUNDED</span>'
    ];
    return $badges[$status] ?? $badges['pending'];
};

// Helper function to resolve assignee name
$getAssigneeName = function($efiling) {
    $status = strtolower($efiling['status'] ?? 'pending');

    // Explicit assignee object
    if (!empty($efiling['assignee']['name'])) {
        return $efiling['assignee']['name'];
    }

    // Direct assigned staff name (assignStaff.php / accept_job.php)
    if (!empty($efiling['assignedStaffName'])) {
        return $efiling['assignedStaffName'];
    }

    // If status is "assigned" and job was accepted, show acceptedByName
    if ($status === 'assigned' && !empty($efiling['acceptedByName'])) {
        return $efiling['acceptedByName'];
    }

    // Final decision owners
    if ($status === 'approved' && !empty($efiling['approvedByName'])) {
        return $efiling['approvedByName'];
    }
    if ($status === 'rejected' && !empty($efiling['rejectedByName'])) {
        return $efiling['rejectedByName'];
    }
    if (in_array($status, ['needs-info', 'needsinfo']) && !empty($efiling['needsInfoByName'])) {
        return $efiling['needsInfoByName'];
    }
    if ($status === 'initial-refund' && !empty($efiling['initialRefundByName'])) {
        return $efiling['initialRefundByName'];
    }

    // If job is accepted but not explicitly assigned earlier, fall back to acceptedByName
    if (!empty($efiling['acceptedByName'])) {
        return $efiling['acceptedByName'];
    }

    // Last decision actor as a final fallback
    if (!empty($efiling['lastDecisionByName'])) {
        return $efiling['lastDecisionByName'];
    }

    return '-';
};

// Get current user info
$currentUserId = $_SESSION['user_id'] ?? null;
$currentUserStaffId = null;
$currentUserDepartment = null;
if ($currentUserId) {
    try {
        $staffCollection = $db->staff;
        $currentUser = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($currentUserId)]);
        if ($currentUser) {
            $currentUserStaffId = $currentUser['staffID'] ?? null;
            $currentUserDepartment = $currentUser['staffDepartment'] 
                ?? $currentUser['department'] 
                ?? null;
        }
    } catch (Exception $e) {
        error_log("Error fetching current user: " . $e->getMessage());
    }
}

// Filter setup
$statusFilter = $_GET['status'] ?? '';
$dateFrom = $_GET['dateFrom'] ?? '';
$dateTo = $_GET['dateTo'] ?? '';
$searchQuery = $_GET['search'] ?? '';

// Helper function to build pagination URL with filters
$buildPageUrl = function($page) use ($statusFilter, $dateFrom, $dateTo, $searchQuery) {
    $params = [];
    if ($page > 1) $params['page'] = $page;
    if ($statusFilter) $params['status'] = $statusFilter;
    if ($dateFrom) $params['dateFrom'] = $dateFrom;
    if ($dateTo) $params['dateTo'] = $dateTo;
    if ($searchQuery) $params['search'] = $searchQuery;
    return 'income_tax.php' . (!empty($params) ? '?' . http_build_query($params) : '');
};

// Apply filters
$filteredEfilings = $efilingsData;
if (!empty($statusFilter)) {
    $filteredEfilings = array_filter($filteredEfilings, function($efiling) use ($statusFilter) {
        return strtolower($efiling['status']) === strtolower($statusFilter);
    });
}
if (!empty($searchQuery)) {
    $searchLower = strtolower($searchQuery);
    $filteredEfilings = array_filter($filteredEfilings, function($efiling) use ($searchLower) {
        $filingId = strtolower($efiling['filingId'] ?? $efiling['id'] ?? '');
        $taxpayerName = strtolower($efiling['name'] ?? ($efiling['taxpayer']['name'] ?? ''));
        $userIdSearch = strtolower($efiling['userId'] ?? '');
        return strpos($filingId, $searchLower) !== false || 
               ($taxpayerName !== '' && strpos($taxpayerName, $searchLower) !== false) ||
               ($userIdSearch !== '' && strpos($userIdSearch, $searchLower) !== false);
    });
}
if (!empty($dateFrom) || !empty($dateTo)) {
    $filteredEfilings = array_filter($filteredEfilings, function($efiling) use ($dateFrom, $dateTo) {
        if (empty($efiling['submittedAt'])) return false;
        try {
            $submittedDate = new DateTime($efiling['submittedAt']);
            $submittedTimestamp = $submittedDate->getTimestamp();
            
            if (!empty($dateFrom)) {
                $fromDate = new DateTime($dateFrom);
                if ($submittedTimestamp < $fromDate->getTimestamp()) return false;
            }
            if (!empty($dateTo)) {
                $toDate = new DateTime($dateTo);
                $toDate->setTime(23, 59, 59);
                if ($submittedTimestamp > $toDate->getTimestamp()) return false;
            }
            return true;
        } catch (Exception $e) {
            return false;
        }
    });
}

// Re-index array after filtering
$filteredEfilings = array_values($filteredEfilings);

// Calculate summary statistics
$totalRecords = count($filteredEfilings);
$totalPaid = 0;

// Get paid amount from bill collection where bill_type is "income"
try {
    $billCollection = $db->bill ?? null;
    if ($billCollection) {
        $bills = $billCollection->find([
            'bill_type' => 'income',
            'bill_status' => 'Paid'
        ]);
        
        foreach ($bills as $bill) {
            $billAmount = floatval($bill['bill_amount'] ?? 0);
            $totalPaid += $billAmount;
        }
    }
} catch (Exception $e) {
    error_log("Error fetching paid amount from bills: " . $e->getMessage());
    $totalPaid = 0;
}

// Pagination setup
$currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 10;
$totalPages = max(1, ceil($totalRecords / $perPage));
$offset = ($currentPage - 1) * $perPage;
$paginatedEfilings = array_slice($filteredEfilings, $offset, $perPage);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Income Tax — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/income_tax.css" />
    <link rel="stylesheet" href="../css/payment_refund.css" />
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
                        <a href="tax_management.php" class="breadcrumb-link">Tax Management</a><i class="fas fa-chevron-right"></i>
                        <span>Income Tax</span>
                    </div>
                </div>
                <div class="header-right">
                    <div class="notification-bell"><i class="fas fa-bell"></i><span class="notification-badge">5</span></div>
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

            <div class="income-tax-container">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="header-content">
                        <button class="back-button" onclick="goBackToTaxManagement()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Tax Management
                        </button>
                        <div class="title-section">
                            <h1>Income Tax Management</h1>
                            <p>Review taxpayer income tax records, attachments, and process assessments</p>
                        </div>
                    </div>
                </div>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <!-- Income Tax List View (Step 2) -->
                <div id="incomeTaxList" class="income-tax-list">
                    <!-- Summary Cards -->
                    <div class="summary-cards">
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-file-invoice-dollar"></i>
                            </div>
                            <div class="card-content">
                                <h3>Total Records</h3>
                                <p id="totalRecords"><?php echo number_format($totalRecords); ?></p>
                            </div>
                        </div>
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="card-content">
                                <h3>Paid Amount</h3>
                                <p id="totalPaid">RM <?php echo number_format($totalPaid, 2); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- add tax rate table -->
                    <div class="tax-rate-section">
                        <div class="section-header">
                            <div class="header-title-section">
                                <h3>
                                    <i class="fas fa-percentage"></i>
                                    Income Tax Rates
                                </h3>
                                <p class="section-subtitle">Current tax brackets and rates for assessment</p>
                            </div>
                            <div class="header-actions">
                                <div class="year-selector-group">
                                    <label for="taxRateYear">Year:</label>
                                    <select id="taxRateYear" class="year-select" onchange="filterTaxRatesByYear()">
                                    </select>
                                </div>
                                <button class="add-tax-rate-btn" onclick="openAddTaxRateModal()">
                                    <i class="fas fa-plus"></i>
                                    Add Tax Rate
                                </button>
                            </div>
                        </div>
                        <div class="tax-rate-table-container">
                            <table class="tax-rate-table" id="taxRateTable">
                                <thead>
                                    <tr>
                                        <th>Chargeable Income</th>
                                        <th>Calculation (RM)</th>
                                        <th>Rate %</th>
                                        <th>Tax RM</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="taxRateTableBody">
                                    <tr>
                                        <td colspan="5" style="text-align: center; padding: 24px; color: #6b7280;">
                                            <i class="fas fa-spinner fa-spin"></i> Loading tax rates...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- E-filing Records Section -->
                    <div class="payment-container" style="margin-top: 24px;">
                        <!-- Toolbars -->
                        <form method="GET" action="income_tax.php" id="filterForm" class="toolbar" style="display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin: 12px 0 16px;">
                            <label>
                                <span style="display:block;font-size:12px;color:#000000FF; margin-bottom:4px;">Status</span>
                                <select name="status" id="statusFilter" class="filter-select" style="min-width:160px">
                                    <option value="">All</option>
                                    <option value="pending" <?php echo $statusFilter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="assigned" <?php echo $statusFilter === 'assigned' ? 'selected' : ''; ?>>Assigned</option>
                                    <option value="needs-info" <?php echo $statusFilter === 'needs-info' ? 'selected' : ''; ?>>Needs Info</option>
                                    <option value="approved" <?php echo $statusFilter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="rejected" <?php echo $statusFilter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                    <option value="initial-refund" <?php echo $statusFilter === 'initial-refund' ? 'selected' : ''; ?>>Initial Refund</option>
                                    <option value="refund_processing" <?php echo $statusFilter === 'refund_processing' ? 'selected' : ''; ?>>Refund Processing</option>
                                    <option value="refunded" <?php echo $statusFilter === 'refunded' ? 'selected' : ''; ?>>Refunded</option>
                                </select>
                            </label>
                            <label>
                                <span style="display:block;font-size:12px;color:#000000FF; margin-bottom:4px;">Date From</span>
                                <input name="dateFrom" id="dateFrom" type="date" class="filter-select" style="min-width:150px" value="<?php echo htmlspecialchars($dateFrom); ?>"/>
                            </label>
                            <label>
                                <span style="display:block;font-size:12px;color:#000000FF; margin-bottom:4px;">Date To</span>
                                <input name="dateTo" id="dateTo" type="date" class="filter-select" style="min-width:150px" value="<?php echo htmlspecialchars($dateTo); ?>"/>
                            </label>
                            <div style="display: flex; align-items: flex-end; gap: 0; flex: 1; min-width: 300px;">
                                <input name="search" id="searchInput" class="search-input" type="text" placeholder="Search taxpayer / filing ID…" value="<?php echo htmlspecialchars($searchQuery); ?>" style="border-top-right-radius: 0; border-bottom-right-radius: 0; margin-right: 0; flex: 1;"/>
                                <button type="submit" id="searchButton" class="action-btn primary" style="height: fit-content; padding: 8px 16px; border-top-left-radius: 0; border-bottom-left-radius: 0; margin-left: 0;">
                                    <i class="fas fa-search"></i> Search
                                </button>
                            </div>
                            <?php if ($statusFilter || $dateFrom || $dateTo || $searchQuery): ?>
                                <a href="income_tax.php" class="action-btn tertiary" style="height: fit-content; padding: 8px 16px; text-decoration: none;">
                                    <i class="fas fa-times"></i> Clear
                                </a>
                            <?php endif; ?>
                        </form>

                        <!-- Table -->
                        <div class="table-container">
                            <table class="payments-table">
                                <thead>
                                    <tr>
                                        <th><input type="checkbox" id="selectAll"/></th>
                                        <th>Filing ID</th>
                                        <th>Taxpayer</th>
                                        <th>Submitted</th>
                                        <th>Status</th>
                                        <th>Assignee</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="efilingTableBody">
                                    <?php if (empty($paginatedEfilings)): ?>
                                        <tr></tr>
                                            <td colspan="7" style="text-align: center; padding: 40px; color: #6b7280;">
                                                No e-filings found
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($paginatedEfilings as $efiling): ?>
                                            <?php
                                            $taxpayerName = $efiling['name']
                                                ?? ($efiling['taxpayer']['name'] ?? null)
                                                ?? 'N/A';
                                            // Second line: show userId instead of email
                                            $taxpayerUserId = $efiling['userId'] ?? 'N/A';
                                            $submittedDate = $formatDisplayDate($efiling['submittedAt']);
                                            $statusBadge = $getStatusBadge($efiling['status']);
                                            $assigneeName = $getAssigneeName($efiling);
                                            $filingId = $efiling['filingId'] ?? $efiling['id'] ?? '';
                                            $assignedStaffId = $efiling['assignee']['id'] ?? $efiling['assignedStaffId'] ?? null;
                                            $isAssigned = !empty($assignedStaffId);
                                            $status = strtolower($efiling['status'] ?? 'pending');
                                            $isAccepted = !empty($efiling['acceptedAt']) || !empty($efiling['acceptedById']);
                                            $isIncomeTaxUser = in_array($currentUserDepartment, ['Income Tax Department', 'System Administration Department']);
                                                 $canAssign = ($status !== 'approved' && $status !== 'rejected' && !$isAssigned && !$isAccepted);
                                            $canAccept = $isIncomeTaxUser && !$isAccepted && !$isAssigned && $status !== 'approved' && $status !== 'rejected';
                                            ?>
                                            <tr data-filing-id="<?php echo htmlspecialchars($filingId); ?>">
                                                <td><input type="checkbox"></td>
                                                <td><?php echo htmlspecialchars($filingId); ?></td>
                                                <td>
                                                    <div class="customer-info">
                                                        <div class="customer-name"><?php echo htmlspecialchars($taxpayerName); ?></div>
                                                        <div class="customer-email"><?php echo htmlspecialchars($taxpayerUserId); ?></div>
                                                    </div>
                                                </td>
                                                <td><?php echo htmlspecialchars($submittedDate); ?></td>
                                                <td><?php echo $statusBadge; ?></td>
                                                <td><?php echo htmlspecialchars($assigneeName); ?></td>
                                               <td>
                                                   <div class="action-row">
                                                       <button class="action-btn primary" data-action="verify" data-id="<?php echo htmlspecialchars($filingId); ?>">
                                                           <i class="fas fa-eye"></i> Verify
                                                       </button>
                                                       <?php if ($canAssign && !$isAccepted): ?>
                                                           <button type="button" class="action-btn secondary" data-action="assign" data-id="<?php echo htmlspecialchars($filingId); ?>">
                                                               <i class="fas fa-user-plus"></i> Assign
                                                           </button>
                                                       <?php endif; ?>
                                                       <?php if ($isAccepted): ?>
                                                           <span class="badge accepted-pill" style="background:#10b981;color:#fff;padding:4px 10px;border-radius:999px;font-size:12px;">
                                                               Accepted
                                                           </span>
                                                       <?php endif; ?>
                                                   </div>
                                               </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div class="pagination">
                            <?php if ($currentPage > 1): ?>
                                <a href="<?php echo $buildPageUrl($currentPage - 1); ?>" class="page-btn">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            <?php else: ?>
                                <span class="page-btn" style="opacity: 0.5; cursor: not-allowed;">
                                    <i class="fas fa-chevron-left"></i>
                                </span>
                            <?php endif; ?>
                            
                            <div class="page-numbers">
                                <?php
                                $startPage = max(1, $currentPage - 2);
                                $endPage = min($totalPages, $currentPage + 2);
                                
                                if ($startPage > 1): ?>
                                    <a href="<?php echo $buildPageUrl(1); ?>" class="page-number">1</a>
                                    <?php if ($startPage > 2): ?>
                                        <span class="page-number" style="cursor: default;">...</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <?php if ($i == $currentPage): ?>
                                        <span class="page-number active"><?php echo $i; ?></span>
                                    <?php else: ?>
                                        <a href="<?php echo $buildPageUrl($i); ?>" class="page-number"><?php echo $i; ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                
                                <?php if ($endPage < $totalPages): ?>
                                    <?php if ($endPage < $totalPages - 1): ?>
                                        <span class="page-number" style="cursor: default;">...</span>
                                    <?php endif; ?>
                                    <a href="<?php echo $buildPageUrl($totalPages); ?>" class="page-number"><?php echo $totalPages; ?></a>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($currentPage < $totalPages): ?>
                                <a href="<?php echo $buildPageUrl($currentPage + 1); ?>" class="page-btn">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php else: ?>
                                <span class="page-btn" style="opacity: 0.5; cursor: not-allowed;">
                                    <i class="fas fa-chevron-right"></i>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Assign Staff Modal -->
                    <div class="modal" id="assignModal">
                    <div class="modal-card">
                        <div class="modal-header">
                        <h3>Assign Staff</h3>
                        <button class="close-sidebar" id="closeAssign"><i class="fas fa-times"></i></button>
                        </div>
                        <div style="margin-bottom:12px; color:#6b7280; font-size:14px;">Choose a staff member authorized for verification. Capacity is limited.</div>
                        <div class="staff-list" id="staffListHeader">
                        <div>Name</div><div>Role</div><div>Capacity</div>
                        </div>
                        <div id="staffList"></div>
                        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:14px;">
                        <button type="button" class="action-btn tertiary" id="cancelAssign"><i class="fas fa-ban"></i> Cancel</button>
                        <button type="button" class="action-btn primary" id="confirmAssign"><i class="fas fa-user-check"></i> Confirm</button>
                        </div>
                    </div>
                    </div>
                </div>
                <!-- Add Tax Rate Modal -->
                <div id="addTaxRateModal" class="modal" style="display: none;">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2>
                                <i class="fas fa-plus-circle"></i>
                                Add Tax Rate
                            </h2>
                            <button class="close-btn" onclick="closeAddTaxRateModal()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="modal-body">
                            <form id="addTaxRateForm" onsubmit="submitAddTaxRate(event)">
                                <div class="form-group">
                                    <label for="minIncome">Minimum Income (RM) <span class="required">*</span></label>
                                    <input type="number" id="minIncome" name="minIncome" class="form-input" required min="0" step="0.01" placeholder="0">
                                </div>
                                <div class="form-group">
                                    <label for="maxIncome">Maximum Income (RM) <span class="optional">(leave empty for "Exceeding")</span></label>
                                    <input type="number" id="maxIncome" name="maxIncome" class="form-input" min="0" step="0.01" placeholder="5000">
                                </div>
                                <div class="form-group">
                                    <label for="firstAmount">First Amount (RM) <span class="required">*</span></label>
                                    <input type="number" id="firstAmount" name="firstAmount" class="form-input" required min="0" step="0.01" placeholder="5000">
                                </div>
                                <div class="form-group">
                                    <label for="nextAmount">Next Amount (RM) <span class="optional">(leave empty for "Next ringgit")</span></label>
                                    <input type="number" id="nextAmount" name="nextAmount" class="form-input" min="0" step="0.01" placeholder="15000">
                                </div>
                                <div class="form-group">
                                    <label for="rate">Tax Rate (%) <span class="required">*</span></label>
                                    <input type="number" id="rate" name="rate" class="form-input" required min="0" max="100" step="0.01" placeholder="0">
                                </div>
                                <div class="form-group">
                                    <label for="cumulativeTax">Cumulative Tax (RM) <span class="required">*</span></label>
                                    <input type="number" id="cumulativeTax" name="cumulativeTax" class="form-input" required min="0" step="0.01" placeholder="0">
                                </div>
                                <div class="form-group">
                                    <label for="nextTax">Next Tax (RM) <span class="optional">(leave empty for "......")</span></label>
                                    <input type="number" id="nextTax" name="nextTax" class="form-input" min="0" step="0.01" placeholder="150">
                                </div>
                            </form>
                        </div>
                        <div class="modal-footer">
                            <button class="btn-secondary" onclick="closeAddTaxRateModal()">Cancel</button>
                            <button class="btn-primary" onclick="submitAddTaxRate(event)">
                                <i class="fas fa-save"></i>
                                Add Tax Rate
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Overlay -->
                <div id="overlay" class="overlay"></div>
            </div>
        </div>
    </div>

    <script>
    // Server-side e-filings data
    window.serverEfilingsData = <?php echo json_encode($efilingsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    
    // Check for error parameter
    const urlParams = new URLSearchParams(window.location.search);
    const error = urlParams.get('error');
    if (error === 'notfound') {
      window.showErrorOnLoad = 'E-filing not found.';
    } else if (error === 'fetch') {
      window.showErrorOnLoad = 'Error fetching e-filing data.';
    }

  </script>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const filterForm = document.getElementById('filterForm');
      const statusFilter = document.getElementById('statusFilter');
      const dateFrom = document.getElementById('dateFrom');
      const dateTo = document.getElementById('dateTo');
      const searchInput = document.getElementById('searchInput');
      const searchButton = document.getElementById('searchButton');

      if (statusFilter) {
        statusFilter.addEventListener('change', function() {
          filterForm.submit();
        });
      }

      if (dateFrom) {
        dateFrom.addEventListener('change', function() {
          if (dateTo && dateTo.value && dateFrom.value > dateTo.value) {
            alert('Date From cannot be later than Date To');
            dateFrom.value = '';
            return;
          }
          filterForm.submit();
        });
      }

      if (dateTo) {
        dateTo.addEventListener('change', function() {
          if (dateFrom && dateFrom.value && dateTo.value < dateFrom.value) {
            alert('Date To cannot be earlier than Date From');
            dateTo.value = '';
            return;
          }
          filterForm.submit();
        });
      }

      if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
          if (e.key === 'Enter') {
            e.preventDefault();
            filterForm.submit();
          }
        });
      }

      if (searchButton) {
        searchButton.addEventListener('click', function(e) {
          e.preventDefault();
          filterForm.submit();
        });
      }
    });
  </script>

    <script src="../js/script.js"></script>
    <script src="../js/income_tax.js"></script>

</body>
</html>
