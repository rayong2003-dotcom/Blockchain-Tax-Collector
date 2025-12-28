<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Refund Management — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/refund_management.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
            require '../component/require.php';
            require '../config/database.php';
            include '../reuse/sidebarPage.php';
            
            $refundCases = [];
            
            $collections = [
                ['name' => 'efilings', 'taxCategory' => 'income', 'amountField' => 'refundAmount'],
                ['name' => 'landTax', 'taxCategory' => 'land', 'amountField' => 'refundAmount'],
                ['name' => 'assessment_tax', 'taxCategory' => 'assessment', 'amountField' => 'refundAmount'],
                ['name' => 'roadTax', 'taxCategory' => 'road', 'amountField' => 'refundAmount']
            ];
            
            foreach ($collections as $collectionInfo) {
                try {
                    $collection = $db->{$collectionInfo['name']};
                    $cursor = $collection->find([
                        '$or' => [
                            ['status' => 'refund_processing'],
                            ['status' => 'refund'],
                            ['status' => 'refunded'],
                            ['refundAmount' => ['$exists' => true, '$gt' => 0]]
                        ]
                    ], ['sort' => ['_id' => -1]]);
                    
                    foreach ($cursor as $doc) {
                        $status = strtolower($doc['status'] ?? 'pending');
                        
                        if (strpos($status, 'refund') === false && !isset($doc['refundAmount'])) {
                            continue;
                        }
                        
                        $id = (string)$doc['_id'];
                        $name = $doc['name'] ?? $doc['propertyOwner'] ?? $doc['owner_name'] ?? 'Unknown';
                        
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
                        
                        $createdDate = date('Y-m-d');
                        if (isset($doc['createdAt'])) {
                            if ($doc['createdAt'] instanceof MongoDB\BSON\UTCDateTime) {
                                $createdDate = $doc['createdAt']->toDateTime()->format('Y-m-d');
                            } else {
                                $createdDate = date('Y-m-d', strtotime($doc['createdAt']));
                            }
                        } elseif (isset($doc['refundInitiatedAt'])) {
                            if ($doc['refundInitiatedAt'] instanceof MongoDB\BSON\UTCDateTime) {
                                $createdDate = $doc['refundInitiatedAt']->toDateTime()->format('Y-m-d');
                            }
                        }
                        
                        $reason = 'overpayment';
                        if (isset($doc['refundReason'])) {
                            $reason = $doc['refundReason'];
                        }
                        
                        $normalizedStatus = 'refund_processing';
                        if ($status === 'refund' || $status === 'refunded') {
                            $normalizedStatus = 'refunded';
                        } elseif ($status === 'refund_processing') {
                            $normalizedStatus = 'refund_processing';
                        }
                        
                        $refundCases[] = [
                            'id' => $id,
                            'taxpayerId' => $doc['taxpayerId'] ?? $doc['userId'] ?? '',
                            'taxpayerName' => $name,
                            'taxCategory' => $collectionInfo['taxCategory'],
                            'refundAmount' => $refundAmount,
                            'reason' => $reason,
                            'status' => $normalizedStatus,
                            'createdDate' => $createdDate,
                            'collection' => $collectionInfo['name']
                        ];
                    }
                } catch (Exception $e) {
                    error_log("Error processing collection {$collectionInfo['name']}: " . $e->getMessage());
                }
            }
            
            $totalCases = count($refundCases);
            
            $recordsPerPage = 10;
            $currentPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
            $totalPages = ceil($totalCases / $recordsPerPage);
            $startIndex = ($currentPage - 1) * $recordsPerPage;
            $endIndex = $startIndex + $recordsPerPage;
            $paginatedCases = array_slice($refundCases, $startIndex, $recordsPerPage);
            
            function getCategoryDisplayName($category) {
                $names = [
                    'income' => 'Income Tax',
                    'road' => 'Road Tax',
                    'assessment' => 'Assessment Tax',
                    'land' => 'Land Tax'
                ];
                return $names[$category] ?? $category;
            }
            
            function getStatusDisplayName($status) {
                $names = [
                    'refund_processing' => 'Refund Processing',
                    'refunded' => 'Refunded',
                    'refund' => 'Refunded'
                ];
                return $names[$status] ?? $status;
            }
            
            function getReasonDisplayName($reason) {
                $names = [
                    'overpayment' => 'Overpayment',
                    'duplicate_payment' => 'Duplicate Payment',
                    'incorrect_amount' => 'Incorrect Amount',
                    'other' => 'Other'
                ];
                return $names[$reason] ?? $reason;
            }
        ?>

        <!-- Main Content -->
        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <a href="payment_refund_management.php" class="breadcrumb-link">Payment & Refund Management</a><i class="fas fa-chevron-right"></i>
                        <span>Refund Management</span>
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

            <div class="refund-management-container">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="header-content">
                        <button class="back-button" onclick="goBackToPaymentRefundManagement()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Payment & Refund Management
                        </button>
                        <div class="title-section">
                            <h1 id="pageTitle">Refund Management</h1>
                            <p id="pageSubtitle">Review and process refund cases</p>
                        </div>
                    </div>
                </div>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <!-- Filters Section -->
                <div class="filters-section">
                    <div class="filters-header">
                        <h3>Filter Refund Cases</h3>
                        <p>Use filters to find specific refund cases</p>
                    </div>
                    
                    <div class="filters-grid">
                        <div class="filter-group">
                            <label for="categoryFilter">Tax Category</label>
                            <select id="categoryFilter" class="filter-select">
                                <option value="">All Categories</option>
                                <option value="income">Income Tax</option>
                                <option value="road">Road Tax</option>
                                <option value="assessment">Assessment Tax</option>
                                <option value="land">Land Tax</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="statusFilter">Status</label>
                            <select id="statusFilter" class="filter-select">
                                <option value="">All Status</option>
                                <option value="refund_processing">Refund Processing</option>
                                <option value="refunded">Refunded</option>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="dateFrom">Date From</label>
                            <input type="date" id="dateFrom" class="filter-input">
                        </div>
                        
                        <div class="filter-group">
                            <label for="dateTo">Date To</label>
                            <input type="date" id="dateTo" class="filter-input">
                        </div>
                        
                        <div class="filter-group">
                            <label for="searchInput">Search</label>
                            <input type="text" id="searchInput" class="filter-input" placeholder="Search by case ID or taxpayer name...">
                        </div>
                    </div>
                </div>

                <!-- Refund Cases List -->
                <div class="cases-section">
                    <div class="cases-header">
                        <h3>Refund Cases</h3>
                        <div class="cases-summary">
                            <span><?php echo $totalCases; ?> cases found</span>
                            <?php if ($totalPages > 1): ?>
                                <span style="margin-left: 16px; color: #6b7280;">
                                    Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="table-container">
                        <table class="cases-table">
                            <thead>
                                <tr>
                                    <th>Case ID</th>
                                    <th>Taxpayer</th>
                                    <th>Tax Category</th>
                                    <th>Refund Amount</th>
                                    <th>Status</th>
                                    <th>Submited Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="casesTableBody">
                                <?php if (empty($refundCases)): ?>
                                    <tr>
                                        <td colspan="7" class="no-records">
                                            <div class="no-records-content">
                                                <i class="fas fa-inbox"></i>
                                                <p>No refund cases found</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($paginatedCases as $case): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($case['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo htmlspecialchars($case['taxpayerName'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo getCategoryDisplayName($case['taxCategory']); ?></td>
                                        <td style="color: #166534; font-weight: bold;">RM <?php echo number_format($case['refundAmount'], 2); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo $case['status']; ?>">
                                                <?php echo getStatusDisplayName($case['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($case['createdDate'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <button class="action-btn primary" onclick="viewCaseDetails('<?php echo htmlspecialchars($case['id'], ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars($case['taxCategory'], ENT_QUOTES, 'UTF-8'); ?>')">
                                                <i class="fas fa-eye"></i>
                                                View
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <?php if ($totalPages > 1): ?>
                    <div class="pagination" style="display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 24px; padding: 16px;">
                        <button class="page-btn" onclick="changePage(<?php echo $currentPage - 1; ?>)" <?php echo $currentPage <= 1 ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : ''; ?>>
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <div class="page-numbers" style="display: flex; gap: 4px;">
                            <?php
                            $startPage = max(1, $currentPage - 2);
                            $endPage = min($totalPages, $currentPage + 2);
                            
                            if ($startPage > 1): ?>
                                <button class="page-number" onclick="changePage(1)">1</button>
                                <?php if ($startPage > 2): ?>
                                    <span style="padding: 8px;">...</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            
                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                <button class="page-number <?php echo $i === $currentPage ? 'active' : ''; ?>" onclick="changePage(<?php echo $i; ?>)">
                                    <?php echo $i; ?>
                                </button>
                            <?php endfor; ?>
                            
                            <?php if ($endPage < $totalPages): ?>
                                <?php if ($endPage < $totalPages - 1): ?>
                                    <span style="padding: 8px;">...</span>
                                <?php endif; ?>
                                <button class="page-number" onclick="changePage(<?php echo $totalPages; ?>)"><?php echo $totalPages; ?></button>
                            <?php endif; ?>
                        </div>
                        <button class="page-btn" onclick="changePage(<?php echo $currentPage + 1; ?>)" <?php echo $currentPage >= $totalPages ? 'disabled style="opacity: 0.5; cursor: not-allowed;"' : ''; ?>>
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Overlay -->
                <div id="overlay" class="overlay"></div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/payment_refund.js"></script>
    <script>
        function goBackToPaymentRefundManagement() {
            window.location.href = 'payment_refund_management.php';
        }
        
        function viewCaseDetails(caseId, taxCategory) {
            if (taxCategory === 'road') {
                window.location.href = `payment_refund_detail_road.php?id=${caseId}`;
            } else if (taxCategory === 'land') {
                window.location.href = `payment_refund_detail_land.php?id=${caseId}`;
            } else if (taxCategory === 'assessment') {
                window.location.href = `payment_refund_detail_assessmemt.php?id=${caseId}`;
            } else {
                window.location.href = `payment_refund_detail.php?id=${caseId}`;
            }
        }
        
        function changePage(page) {
            if (page < 1) return;
            const url = new URL(window.location.href);
            url.searchParams.set('page', page);
            window.location.href = url.toString();
        }
    </script>
    <style>
        .page-btn {
            padding: 8px 12px;
            border: 1px solid #d1d5db;
            background: white;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
        }
        .page-btn:hover:not(:disabled) {
            background: #f3f4f6;
        }
        .page-number {
            padding: 8px 12px;
            border: 1px solid #d1d5db;
            background: white;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            min-width: 40px;
        }
        .page-number:hover {
            background: #f3f4f6;
        }
        .page-number.active {
            background: #3b82f6;
            color: white;
            border-color: #3b82f6;
        }
    </style>
</body>
</html>

