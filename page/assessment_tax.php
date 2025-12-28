<?php
require '../component/require.php';
require '../config/database.php';

$assessmentTaxRates = [];
$assessmentTaxRatesError = null;

$assessmentTaxRecords = [];
$assessmentTaxRecordsError = null;

function getCouncilLabel($council) {
    $councilMap = [
        'dbkl' => 'DBKL (Kuala Lumpur)',
        'mbpj' => 'MBPJ (Petaling Jaya)',
        'mbsa' => 'MBSA (Shah Alam)',
        'mpsj' => 'MBSJ (Subang Jaya)',
        'mpkj' => 'MPKJ (Kajang)',
        'mpaj' => 'MPAJ (Ampang Jaya)',
        'mbpp_penang' => 'MBPP (Penang)',
        'mbsp_penang' => 'MBSP (Seberang Perai)',
        'mbjb_johor_council' => 'MBJB (Johor Bahru)',
        'melaka_council' => 'Melaka Council',
        'ipoh_council' => 'Ipoh City Council',
        'sabah_council' => 'Sabah Councils',
        'sarawak_council' => 'Sarawak Councils'
    ];
    return $councilMap[$council] ?? $council;
}

function getPropertyTypeLabel($propertyType) {
    $typeMap = [
        'residential' => 'Residential',
        'commercial' => 'Commercial',
        'industrial' => 'Industrial',
        'agricultural' => 'Agricultural',
        'mixed_use' => 'Mixed Use',
        'vacant_land' => 'Vacant Land'
    ];
    return $typeMap[$propertyType] ?? ucfirst(str_replace('_', ' ', $propertyType));
}

try {
    if (isset($db)) {
        $ratesCollection = $db->assessmentTaxRates ?? null;
        if ($ratesCollection) {
            $councilFilter = $_GET['council'] ?? '';
            
            $queryFilter = [];
            if (!empty($councilFilter)) {
                $queryFilter['council'] = $councilFilter;
            }
            
            $ratesResult = $ratesCollection->find(
                $queryFilter, 
                [
                    'sort' => ['council' => 1, 'propertyType' => 1],
                    'projection' => ['_id' => 1, 'council' => 1, 'propertyType' => 1, 'rate' => 1, 'minRate' => 1, 'maxRate' => 1, 'description' => 1]
                ]
            );
            
            foreach ($ratesResult as $doc) {
                $assessmentTaxRates[] = [
                    '_id' => (string)$doc['_id'],
                    'council' => $doc['council'] ?? '',
                    'propertyType' => $doc['propertyType'] ?? '',
                    'rate' => $doc['rate'] ?? 0,
                    'minRate' => $doc['minRate'] ?? $doc['rate'] ?? 0,
                    'maxRate' => $doc['maxRate'] ?? $doc['rate'] ?? 0,
                    'description' => $doc['description'] ?? ''
                ];
            }
        }
    }
} catch (Exception $e) {
    $assessmentTaxRatesError = $e->getMessage();
    error_log("Assessment Tax Rates Error: " . $e->getMessage());
}

try {
    if (isset($db)) {
        $recordsCollection = $db->assessment_tax ?? null;
        if (!$recordsCollection) {
            $collections = $db->listCollections();
            $collectionNames = [];
            foreach ($collections as $col) {
                $collectionNames[] = $col->getName();
            }
            error_log("Available collections: " . implode(", ", $collectionNames));
            throw new Exception("assessment_tax collection not found. Available: " . implode(", ", $collectionNames));
        }
        if ($recordsCollection) {
            $statusFilter = $_GET['status'] ?? '';
            $yearFilter = $_GET['year'] ?? '';
            $searchQuery = $_GET['search'] ?? '';
            
            $recordsFilter = [];
            if (!empty($statusFilter)) {
                $recordsFilter['status'] = $statusFilter;
            }
            if (!empty($yearFilter)) {
                $recordsFilter['year'] = $yearFilter;
            }
            if (!empty($searchQuery)) {
                $recordsFilter['$or'] = [
                    ['propertyOwner' => ['$regex' => $searchQuery, '$options' => 'i']],
                    ['userId' => ['$regex' => $searchQuery, '$options' => 'i']],
                    ['address' => ['$regex' => $searchQuery, '$options' => 'i']]
                ];
            }
            
            $recordsResult = $recordsCollection->find(
                $recordsFilter,
                ['sort' => ['_id' => -1]]
            );
            
            foreach ($recordsResult as $doc) {
                $assessmentTaxRecords[] = [
                    '_id' => (string)$doc['_id'],
                    'userId' => $doc['userId'] ?? '',
                    'propertyOwner' => $doc['propertyOwner'] ?? '',
                    'address' => $doc['address'] ?? '',
                    'postcode' => $doc['postcode'] ?? '',
                    'city' => $doc['city'] ?? '',
                    'state' => $doc['state'] ?? '',
                    'council' => $doc['council'] ?? '',
                    'rental' => $doc['rental'] ?? 0,
                    'type' => $doc['type'] ?? '',
                    'annual_taxl' => $doc['annualTax'] ?? $doc['annual_taxl'] ?? $doc['annual_tax'] ?? 0,
                    'status' => $doc['status'] ?? 'pending',
                    'assignedStaffId' => $doc['assignedStaffId'] ?? $doc['assignee']['id'] ?? null,
                    'assignedStaffName' => $doc['assignedStaffName'] ?? $doc['assignee']['name'] ?? null,
                    'acceptedAt' => $doc['acceptedAt'] ?? null,
                    'acceptedById' => $doc['acceptedById'] ?? null,
                    'acceptedByName' => $doc['acceptedByName'] ?? null,
                    'assignee' => $doc['assignee'] ?? null
                ];
            }
        }
    }
} catch (Exception $e) {
    $assessmentTaxRecordsError = $e->getMessage();
    error_log("Assessment Tax Records Error: " . $e->getMessage());
}

$totalPaidAmount = 0;
try {
    $billCollection = $db->bill ?? null;
    if ($billCollection) {
        $bills = $billCollection->find([
            '$or' => [
                ['bill_type' => 'assessment'],
                ['bill_type' => 'assessment_tax']
            ],
            'bill_status' => 'Paid'
        ]);
        
        foreach ($bills as $bill) {
            $billAmount = floatval($bill['bill_amount'] ?? 0);
            $totalPaidAmount += $billAmount;
        }
    }
} catch (Exception $e) {
    error_log("Error fetching paid amount from bills: " . $e->getMessage());
    $totalPaidAmount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Assessment Tax — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/assessment_tax.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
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
                        <span>Assessment Tax</span>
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

            <div class="assessment-tax-container">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="header-content">
                        <button class="back-button" onclick="goBackToTaxManagement()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Tax Management
                        </button>
                        <div class="title-section">
                            <h1>Assessment Tax Management</h1>
                            <p>Review property assessment tax records, attachments, and process assessments</p>
                        </div>
                    </div>
                </div>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <!-- Taxpayers List View -->
                <div id="taxpayersList" class="taxpayers-list">
                    <!-- Summary Cards -->
                    <div class="summary-cards">
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-home"></i>
                            </div>
                            <div class="card-content">
                                <h3>Total Properties</h3>
                                <p id="totalProperties">0</p>
                            </div>
                        </div>
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="card-content">
                                <h3>Paid Amount</h3>
                                <p id="totalPaid">RM <?php echo number_format($totalPaidAmount, 2); ?></p>
                            </div>
                        </div>
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="card-content">
                                <h3>Arrears</h3>
                                <p id="totalArrears">$0</p>
                            </div>
                        </div>
                    </div>

                    <!-- Assessment tax table-->
                    <div class="assessment-tax-rate-section">
                        <div class="section-header">
                            <h3><i class="fas fa-home"></i> Assessment Tax Rates</h3>

                            <div class="header-actions">
                                <select id="assessmentTaxStateFilter" onchange="filterAssessmentTaxRates()">
                                    <?php $selectedCouncil = $_GET['council'] ?? ''; ?>
                                    <option value="" <?php echo $selectedCouncil === '' ? 'selected' : ''; ?>>All Councils</option>
                                    <option value="dbkl" <?php echo $selectedCouncil === 'dbkl' ? 'selected' : ''; ?>>DBKL (Kuala Lumpur)</option>
                                    <option value="mbpj" <?php echo $selectedCouncil === 'mbpj' ? 'selected' : ''; ?>>MBPJ (Petaling Jaya)</option>
                                    <option value="mbsa" <?php echo $selectedCouncil === 'mbsa' ? 'selected' : ''; ?>>MBSA (Shah Alam)</option>
                                    <option value="mpsj" <?php echo $selectedCouncil === 'mpsj' ? 'selected' : ''; ?>>MBSJ (Subang Jaya)</option>
                                    <option value="mpkj" <?php echo $selectedCouncil === 'mpkj' ? 'selected' : ''; ?>>MPKJ (Kajang)</option>
                                    <option value="mpaj" <?php echo $selectedCouncil === 'mpaj' ? 'selected' : ''; ?>>MPAJ (Ampang Jaya)</option>
                                    <option value="mbpp_penang" <?php echo $selectedCouncil === 'mbpp_penang' ? 'selected' : ''; ?>>MBPP (Penang)</option>
                                    <option value="mbsp_penang" <?php echo $selectedCouncil === 'mbsp_penang' ? 'selected' : ''; ?>>MBSP (Seberang Perai)</option>
                                    <option value="mbjb_johor_council" <?php echo $selectedCouncil === 'mbjb_johor_council' ? 'selected' : ''; ?>>MBJB (Johor Bahru)</option>
                                    <option value="melaka_council" <?php echo $selectedCouncil === 'melaka_council' ? 'selected' : ''; ?>>Melaka Council</option>
                                    <option value="ipoh_council" <?php echo $selectedCouncil === 'ipoh_council' ? 'selected' : ''; ?>>Ipoh City Council</option>
                                    <option value="sabah_council" <?php echo $selectedCouncil === 'sabah_council' ? 'selected' : ''; ?>>Sabah Councils</option>
                                    <option value="sarawak_council" <?php echo $selectedCouncil === 'sarawak_council' ? 'selected' : ''; ?>>Sarawak Councils</option>
                                </select>
                                
                                <button class="add-btn" onclick="openAddAssessmentTaxModal()">
                                    <i class="fas fa-plus"></i> Add Assessment Tax Rate
                                </button>
                            </div>
                        </div>

                        <table class="assessment-tax-table">
                            <thead>
                                <tr>
                                    <th>Council / Region</th>
                                    <th>Property Type</th>
                                    <th>Rate (%)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="assessmentTaxRateTable">
                                <?php if ($assessmentTaxRatesError): ?>
                                    <tr>
                                        <td colspan="4" style="text-align: center; color: red; padding: 20px;">
                                            <strong>Error:</strong> <?php echo htmlspecialchars($assessmentTaxRatesError); ?>
                                        </td>
                                    </tr>
                                <?php elseif (empty($assessmentTaxRates)): ?>
                                    <tr>
                                        <td colspan="4" style="text-align: center; padding: 20px;">
                                            No assessment tax rates found
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php 
                                    $assessmentPage = isset($_GET['assessment_page']) ? (int)$_GET['assessment_page'] : 1;
                                    $assessmentPageSize = 3;
                                    $assessmentTotalPages = ceil(count($assessmentTaxRates) / $assessmentPageSize);
                                    $assessmentStart = ($assessmentPage - 1) * $assessmentPageSize;
                                    $assessmentPaginated = array_slice($assessmentTaxRates, $assessmentStart, $assessmentPageSize);
                                    
                                    foreach ($assessmentPaginated as $rate): 
                                    ?>
                                        <tr data-rate-id="<?php echo htmlspecialchars($rate['_id']); ?>">
                                            <td data-label="Council / Region"><?php echo htmlspecialchars(getCouncilLabel($rate['council'])); ?></td>
                                            <td data-label="Property Type"><?php echo htmlspecialchars(getPropertyTypeLabel($rate['propertyType'])); ?></td>
                                            <td data-label="Rate (%)">
                                                <?php 
                                                if (isset($rate['minRate']) && isset($rate['maxRate'])) {
                                                    if ($rate['minRate'] == $rate['maxRate']) {
                                                        echo number_format((float)$rate['minRate'], 2) . '%';
                                                    } else {
                                                        echo number_format((float)$rate['minRate'], 2) . '–' . number_format((float)$rate['maxRate'], 2) . '%';
                                                    }
                                                } elseif (isset($rate['rate'])) {
                                                    echo number_format((float)$rate['rate'], 2) . '%';
                                                } else {
                                                    echo 'N/A';
                                                }
                                                ?>
                                            </td>
                                            <td data-label="Actions">
                                                <div class="action-buttons">
                                                    <button class="action-btn primary" onclick="editAssessmentTaxRate('<?php echo htmlspecialchars($rate['_id']); ?>')" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="action-btn danger" onclick="deleteAssessmentTaxRate('<?php echo htmlspecialchars($rate['_id']); ?>')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <!-- Pagination -->
                        <?php 
                        $councilFilter = $_GET['council'] ?? '';
                        $paginationUrl = '?';
                        if (!empty($councilFilter)) {
                            $paginationUrl .= 'council=' . urlencode($councilFilter) . '&';
                        }
                        if (!empty($assessmentTaxRates) && $assessmentTotalPages > 1): 
                        ?>
                        <div class="pagination" id="assessmentTaxRatesPagination" style="display: flex; margin-top: 20px; justify-content: center;">
                            <button class="page-btn" onclick="window.location.href='<?php echo $paginationUrl; ?>assessment_page=<?php echo max(1, $assessmentPage - 1); ?>'" <?php echo $assessmentPage <= 1 ? 'disabled' : ''; ?>>
                                <i class="fas fa-chevron-left"></i>
                            </button>
                            <div class="page-numbers" id="assessmentTaxRatePageNumbers">
                                <?php 
                                $startPage = max(1, $assessmentPage - 2);
                                $endPage = min($assessmentTotalPages, $assessmentPage + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): 
                                ?>
                                    <button class="page-number <?php echo $i === $assessmentPage ? 'active' : ''; ?>" onclick="window.location.href='<?php echo $paginationUrl; ?>assessment_page=<?php echo $i; ?>'">
                                        <?php echo $i; ?>
                                    </button>
                                <?php endfor; ?>
                            </div>
                            <button class="page-btn" onclick="window.location.href='<?php echo $paginationUrl; ?>assessment_page=<?php echo min($assessmentTotalPages, $assessmentPage + 1); ?>'" <?php echo $assessmentPage >= $assessmentTotalPages ? 'disabled' : ''; ?>>
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>


                    <!-- Filters and Search -->
                    <div class="filters-section">
                        <div class="filter-group">
                            <label for="statusFilter">Status</label>
                            <select id="statusFilter" class="filter-select">
                                <option value="">All Status</option>
                                <option value="complete">Complete</option>
                                <option value="needs_info">Needs Info</option>
                                <option value="corrected">Corrected</option>
                                <option value="refund_pending">Refund Pending</option>
                                <option value="pending">Pending</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="yearFilter">Assessment Year</label>
                            <input type="text" id="yearFilter" class="filter-select" placeholder="All Years" pattern="[0-9]{4}" maxlength="4" inputmode="numeric" style="min-width: 150px;" onkeypress="return /[0-9]/i.test(event.key)">
                        </div>
                        <div class="filter-group">
                            <label for="searchInput">Search</label>
                            <input type="text" id="searchInput" class="search-input" placeholder="Search taxpayer name or property address...">
                        </div>
                    </div>

                    <!-- Taxpayers Table -->
                    <div class="table-container">
                        <table class="records-table">
                            <thead>
                                <tr>
                                    <th>Taxpayer Name</th>
                                    <th>Taxpayer ID</th>
                                    <th>Property Address</th>
                                    <th>Annual Tax (RM)</th>
                                    <th>Status</th>
                                    <th>Assignee</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="recordsTableBody">
                                <?php if (isset($assessmentTaxRecordsError) && $assessmentTaxRecordsError): ?>
                                    <tr>
                                        <td colspan="7" style="text-align: center; color: red; padding: 20px;">
                                            <strong>Error:</strong> <?php echo htmlspecialchars($assessmentTaxRecordsError); ?>
                                        </td>
                                    </tr>
                                <?php elseif (!empty($assessmentTaxRecords)): ?>
                                    <?php 
                                    $recordsPage = isset($_GET['records_page']) ? (int)$_GET['records_page'] : 1;
                                    $recordsPageSize = 5;
                                    $recordsTotalPages = ceil(count($assessmentTaxRecords) / $recordsPageSize);
                                    $recordsStart = ($recordsPage - 1) * $recordsPageSize;
                                    $recordsPaginated = array_slice($assessmentTaxRecords, $recordsStart, $recordsPageSize);
                                    
                                    foreach ($recordsPaginated as $record): 
                                        $assignee = null;
                                        // Priority: assignedStaffId/assignedStaffName/assignee > acceptedById/acceptedByName
                                        if (isset($record['assignedStaffId']) || isset($record['assignedStaffName'])) {
                                            $assignee = [
                                                'id' => $record['assignedStaffId'] ?? '',
                                                'name' => $record['assignedStaffName'] ?? ''
                                            ];
                                        } elseif (isset($record['assignee']) && is_array($record['assignee']) && !empty($record['assignee']['name'])) {
                                            $assignee = [
                                                'id' => $record['assignee']['id'] ?? '',
                                                'name' => $record['assignee']['name'] ?? ''
                                            ];
                                        }
                                        // Don't show acceptedById/acceptedByName in assignee column
                                        $assigneeDisplay = $assignee ? htmlspecialchars($assignee['name'] . ($assignee['id'] ? ' (' . $assignee['id'] . ')' : ''), ENT_QUOTES, 'UTF-8') : '-';
                                    ?>
                                        <tr data-record-id="<?php echo htmlspecialchars($record['_id']); ?>">
                                            <td><?php echo htmlspecialchars($record['propertyOwner'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($record['userId'] ?? 'N/A'); ?></td>
                                            <td>
                                                <?php 
                                                $addressParts = array_filter([
                                                    $record['address'] ?? '',
                                                    $record['postcode'] ?? '',
                                                    $record['city'] ?? '',
                                                    $record['state'] ?? ''
                                                ]);
                                                $fullAddress = !empty($addressParts) ? implode(', ', $addressParts) : 'N/A';
                                                echo htmlspecialchars($fullAddress);
                                                ?>
                                            </td>
                                            <td>RM <?php echo number_format((float)($record['annual_taxl'] ?? 0), 2); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo htmlspecialchars(strtolower($record['status'] ?? 'pending')); ?>">
                                                    <?php echo htmlspecialchars(ucfirst($record['status'] ?? 'Pending')); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $assigneeDisplay; ?></td>
                                            <td>
                                                <div class="action-row">
                                                    <?php 
                                                    $recordId = $record['_id'];
                                                    $isAssigned = !empty($record['assignedStaffId'] ?? $record['assignee']['id'] ?? null);
                                                    $isAccepted = !empty($record['acceptedAt'] ?? $record['acceptedById'] ?? null);
                                                    $status = strtolower($record['status'] ?? 'pending');
                                                    $canAssign = ($status !== 'approved' && $status !== 'rejected' && !$isAssigned && !$isAccepted);
                                                    
                                                    if ($isAccepted || $isAssigned) {
                                                        $viewUrl = 'assessment_tax_verification.php?id=' . urlencode($recordId);
                                                    } else {
                                                        $viewUrl = 'accept_assessment_job.php?id=' . urlencode($recordId);
                                                    }
                                                    ?>
                                                    <a href="<?php echo htmlspecialchars($viewUrl); ?>" class="action-btn primary">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                    <?php if ($canAssign): ?>
                                                        <button class="action-btn secondary" data-action="assign" data-id="<?php echo htmlspecialchars($recordId); ?>">
                                                            <i class="fas fa-user-plus"></i> Assign
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" style="text-align: center; padding: 20px;">
                                            No assessment tax records found
                                            <?php if (isset($assessmentTaxRecordsError)): ?>
                                                <br><small style="color: #999;">Error: <?php echo htmlspecialchars($assessmentTaxRecordsError); ?></small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>

                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="pagination">
                        <button class="page-btn" id="prevPage" onclick="changePage(-1)">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <div class="page-numbers" id="pageNumbers">
                        </div>
                        <button class="page-btn" id="nextPage" onclick="changePage(1)">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>

                
            </div>
        </div>
    </div>

    <!-- Add Assessment Tax Rate Modal -->
    <div id="addAssessmentTaxModal" class="modal" style="display:none;">
        <div class="modal-content add-assessment-tax-modal">
            <div class="modal-header">
                <h3 id="assessmentTaxModalTitle"><i class="fas fa-plus-circle"></i> Add Assessment Tax Rate</h3>
                <button class="close-btn" onclick="closeAddAssessmentTaxModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <form id="addAssessmentTaxForm" class="add-assessment-tax-form">
                <input type="hidden" id="at_editId" value="">

                <div class="form-section">
                    <h4 class="section-title">
                        <i class="fas fa-map-marker-alt"></i> Council / Region
                    </h4>

                    <div class="form-group">
                        <label for="at_council">Council / Region <span class="required">*</span></label>
                        <select id="at_council" required>
                            <option value="">Select Council</option>
                            <option value="dbkl">DBKL (Kuala Lumpur)</option>
                            <option value="mbpj">MBPJ (Petaling Jaya)</option>
                            <option value="mbsa">MBSA (Shah Alam)</option>
                            <option value="mpsj">MBSJ (Subang Jaya)</option>
                            <option value="mpkj">MPKJ (Kajang)</option>
                            <option value="mpaj">MPAJ (Ampang Jaya)</option>
                            <option value="mbpp_penang">MBPP (Penang)</option>
                            <option value="mbsp_penang">MBSP (Seberang Perai)</option>
                            <option value="mbjb_johor_council">MBJB (Johor Bahru) </option>
                            <option value="melaka_council">Melaka Council</option>
                            <option value="ipoh_council">Ipoh City Council</option>
                            <option value="sabah_council">Sabah Councils</option>
                            <option value="sarawak_council">Sarawak Councils</option>
                        </select>
                        <small class="form-hint">Select the council or region</small>
                    </div>
                </div>

                <div class="form-section">
                    <h4 class="section-title">
                        <i class="fas fa-home"></i> Property Type
                    </h4>

                    <div class="form-group">
                        <label for="at_propertyType">Property Type <span class="required">*</span></label>
                        <select id="at_propertyType" required>
                            <option value="">Select Property Type</option>
                            <option value="residential">Residential</option>
                            <option value="commercial">Commercial</option>
                            <option value="industrial">Industrial</option>
                            <option value="agricultural">Agricultural</option>
                            <option value="mixed_use">Mixed Use</option>
                            <option value="vacant">Vacant Land</option>
                        </select>
                    </div>
                </div>

                <div class="form-section">
                    <h4 class="section-title">
                        <i class="fas fa-percentage"></i> Rate Details
                    </h4>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="at_minRate">Minimum Rate (%)</label>
                            <input type="number" id="at_minRate" placeholder="e.g., 4" step="0.01" min="0" max="100">
                            <small class="form-hint">Enter minimum rate (0-100) - Optional</small>
                        </div>

                        <div class="form-group">
                            <label for="at_maxRate">Maximum Rate (%)</label>
                            <input type="number" id="at_maxRate" placeholder="e.g., 8" step="0.01" min="0" max="100">
                            <small class="form-hint">Enter maximum rate (0-100) - Optional</small>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn-cancel" onclick="closeAddAssessmentTaxModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="button" class="btn-save" onclick="submitAssessmentTaxRate()">
                        <i class="fas fa-save"></i> <span id="saveAssessmentTaxButtonText">Save Assessment Tax Rate</span>
                    </button>
                </div>
            </form>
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
                                <button class="action-btn tertiary" id="cancelAssign"><i class="fas fa-ban"></i> Cancel</button>
                                <button class="action-btn primary" id="confirmAssign"><i class="fas fa-user-check"></i> Confirm</button>
                            </div>
                        </div>
                    </div>
                </div>

    <script>
        window.assessmentTaxRecordsFromPHP = <?php echo json_encode($assessmentTaxRecords); ?>;
    </script>
    <script src="../js/script.js"></script>
    <script src="../js/assessment_tax.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.addEventListener('click', function(e) {
                const assignBtn = e.target.closest('button[data-action="assign"]');
                if (assignBtn) {
                    const recordId = assignBtn.getAttribute('data-id');
                    if (recordId && typeof openAssignAssessmentTax === 'function') {
                        openAssignAssessmentTax(recordId);
                    }
                }
            });

            const closeAssignBtn = document.getElementById('closeAssign');
            const cancelAssignBtn = document.getElementById('cancelAssign');
            const confirmAssignBtn = document.getElementById('confirmAssign');
            
            if (closeAssignBtn) {
                closeAssignBtn.addEventListener('click', function() {
                    const modal = document.getElementById('assignModal');
                    if (modal) modal.style.display = 'none';
                });
            }
            if (cancelAssignBtn) {
                cancelAssignBtn.addEventListener('click', function() {
                    const modal = document.getElementById('assignModal');
                    if (modal) modal.style.display = 'none';
                });
            }
            if (confirmAssignBtn) {
                confirmAssignBtn.addEventListener('click', function() {
                    if (typeof confirmAssign === 'function') {
                        confirmAssign();
                    }
                });
            }
        });
    </script>
</body>
</html>

