<?php
require '../component/require.php';
require '../config/database.php';

function getCouncilLabel($council) {
    $councilMap = [
        'dbkl' => 'DBKL (Kuala Lumpur)',
        'mbpj' => 'MBPJ (Petaling Jaya)',
        'mbsa' => 'MBSA (Shah Alam)',
        'mpsj' => 'MBSJ (Subang Jaya)',
        'mbsj' => 'MBSJ (Subang Jaya)',
        'mpkj' => 'MPKJ (Kajang)',
        'mpaj' => 'MPAJ (Ampang Jaya)',
        'mbjb' => 'MBJB (Johor Bahru)',
        'mbpp' => 'MBPP (Penang)',
        'mbsp' => 'MBSP (Seberang Perai)',
        'mbi' => 'MBI (Ipoh)',
        'mbs' => 'MBS (Seremban)',
        'mbmb' => 'MBMB (Melaka)',
        'mbas' => 'MBAS (Alor Setar)',
        'mpb' => 'MPB (Batu Pahat)',
        'melaka_council' => 'Melaka Council',
        'ipoh_council' => 'Ipoh City Council',
        'sabah_council' => 'Sabah Councils',
        'sarawak_council' => 'Sarawak Councils'
    ];
    return $councilMap[strtolower($council)] ?? $council;
}

function getCouncilFromState($state) {
    $stateToCouncilMap = [
        'federal_territories' => ['dbkl'],
        'selangor' => ['mbpj', 'mbsa', 'mpsj', 'mbsj', 'mpkj', 'mpaj'],
        'johor' => ['mbjb', 'mpb'],
        'penang' => ['mbpp', 'mbsp'],
        'perak' => ['mbi'],
        'kedah' => ['mbas'],
        'negeri_sembilan' => ['mbs'],
        'melaka' => ['mbmb', 'melaka_council'],
        'sabah' => ['sabah_council'],
        'sarawak' => ['sarawak_council']
    ];
    
    $stateLower = strtolower(trim($state));
    $stateLower = str_replace(' ', '_', $stateLower);
    
    return $stateToCouncilMap[$stateLower] ?? [];
}

function getStatesFromCouncil($council) {
    // Reverse mapping: council to states
    $councilToStateMap = [
        'dbkl' => ['federal_territories'],
        'mbpj' => ['selangor'],
        'mbsa' => ['selangor'],
        'mpsj' => ['selangor'],
        'mbsj' => ['selangor'],
        'mpkj' => ['selangor'],
        'mpaj' => ['selangor'],
        'mbjb' => ['johor'],
        'mpb' => ['johor'],
        'mbpp' => ['penang'],
        'mbsp' => ['penang'],
        'mbi' => ['perak'],
        'mbas' => ['kedah'],
        'mbs' => ['negeri_sembilan'],
        'mbmb' => ['melaka'],
        'melaka_council' => ['melaka'],
        'ipoh_council' => ['perak'],
        'sabah_council' => ['sabah'],
        'sarawak_council' => ['sarawak']
    ];
    
    $councilLower = strtolower(trim($council));
    return $councilToStateMap[$councilLower] ?? [];
}

$landTaxCollection = $db->landTax;

$landTaxRecords = [];

try {
    $results = $landTaxCollection->find([], [
        'sort' => ['_id' => -1]  
    ]);

    foreach ($results as $doc) {
        $record = [];
        foreach ($doc as $key => $value) {
            if ($key === '_id' && $value instanceof MongoDB\BSON\ObjectId) {
                $record['_id'] = (string)$value;
                $record['id'] = (string)$value; 
            } elseif ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
                $record[$key] = iterator_to_array($value);
            } elseif ($value instanceof MongoDB\BSON\UTCDateTime) {
                $record[$key] = (string)$value;
            } elseif (is_object($value)) {
                $className = get_class($value);
                if (strpos($className, 'Int64') !== false || strpos($className, 'Int32') !== false) {
                    $record[$key] = (int)(string)$value;
                } elseif (strpos($className, 'Decimal128') !== false) {
                    $record[$key] = (float)(string)$value;
                } else {
                    $record[$key] = $value;
                }
            } else {
                $record[$key] = $value;
            }
        }
        $landTaxRecords[] = $record;
    }

} catch (Exception $e) {
    echo "<script>alert('Error loading land tax records: {$e->getMessage()}');</script>";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Land Tax — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/land_tax.css" />
    <link rel="stylesheet" href="../css/styles.css" />
    
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        /* SAME STYLE AS ASSESSMENT TAX */
.action-row {
    display: flex;
    flex-direction: column;
    gap: 10px;
    align-items: flex-start;
}

.action-btn {
    display: inline-flex !important;
    align-items: center;
    gap: 6px;
    padding: 8px 16px !important;
    border: 1px solid transparent !important;
    border-radius: 8px !important;
    font-size: 14px !important;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    white-space: nowrap;
    text-decoration: none !important;
}

.action-btn i {
    font-size: 14px;
}

/* Purple View button - looks like a button */
.action-btn.primary {
    background: #8b5cf6 !important;
    color: white !important;
    border-color: #8b5cf6 !important;
}
.action-btn.primary i {
    color: white !important;
}
.action-btn.primary:hover {
    background: #7c3aed !important;
    border-color: #7c3aed !important;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(139, 92, 246, 0.3);
}

/* Orange Assign button */
.action-btn.secondary {
    background: #f59e0b !important;
    color: white !important;
    border-color: #f59e0b !important;
    margin-top: 8px;
}
.action-btn.secondary:hover:not(:disabled) {
    background: #d97706 !important;
    border-color: #d97706 !important;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(245, 158, 11, 0.3);
}

.action-btn.secondary:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    background: #f3f4f6 !important;
    color: #9ca3af !important;
    border-color: #d1d5db !important;
}

    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include '../reuse/sidebarPage.php'; ?>

        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <a href="tax_management.php" class="breadcrumb-link">Tax Management</a><i class="fas fa-chevron-right"></i>
                        <span>Land Tax</span>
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



            <div class="land-tax-container">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="header-content">
                        <button class="back-button" onclick="goBackToTaxManagement()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Tax Management
                        </button>
                        <div class="title-section">
                            <h1>Land Tax Management</h1>
                            <p>Review land tax records, attachments, and process quit rent assessments</p>
                        </div>
                    </div>
                </div>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <div id="taxpayersList" class="taxpayers-list">
                    <!-- Summary Cards -->
                    <div class="summary-cards">
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-map"></i>
                            </div>
                            <div class="card-content">
                                <h3>Total Parcels</h3>
                                <p id="totalParcels"><?php echo count($landTaxRecords); ?></p>
                            </div>
                        </div>
                        
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="card-content">
                                <h3>Paid Amount</h3>
                                <p id="totalPaid"><?php 
                                    $totalPaid = 0;
                                    foreach ($landTaxRecords as $record) {
                                        $totalPaid += floatval($record['amount_due'] ?? $record['paidAmount'] ?? 0);
                                    }
                                    echo 'RM ' . number_format($totalPaid, 2);
                                ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="land-tax-rate-section">
                        <div class="section-header">
                            <h3><i class="fas fa-landmark"></i> Land Tax Rates</h3>

                            <div class="header-actions">
                                <select id="landTaxStateFilter" onchange="filterLandTaxRates()">
                                    <?php $selectedCouncil = $_GET['council'] ?? ''; ?>
                                    <option value="" <?php echo $selectedCouncil === '' ? 'selected' : ''; ?>>All Councils</option>
                                    <option value="dbkl" <?php echo $selectedCouncil === 'dbkl' ? 'selected' : ''; ?>>DBKL (Kuala Lumpur)</option>
                                    <option value="mbpj" <?php echo $selectedCouncil === 'mbpj' ? 'selected' : ''; ?>>MBPJ (Petaling Jaya)</option>
                                    <option value="mbsa" <?php echo $selectedCouncil === 'mbsa' ? 'selected' : ''; ?>>MBSA (Shah Alam)</option>
                                    <option value="mpsj" <?php echo $selectedCouncil === 'mpsj' ? 'selected' : ''; ?>>MBSJ (Subang Jaya)</option>
                                    <option value="mbsj" <?php echo $selectedCouncil === 'mbsj' ? 'selected' : ''; ?>>MBSJ (Subang Jaya)</option>
                                    <option value="mpkj" <?php echo $selectedCouncil === 'mpkj' ? 'selected' : ''; ?>>MPKJ (Kajang)</option>
                                    <option value="mpaj" <?php echo $selectedCouncil === 'mpaj' ? 'selected' : ''; ?>>MPAJ (Ampang Jaya)</option>
                                    <option value="mbjb" <?php echo $selectedCouncil === 'mbjb' ? 'selected' : ''; ?>>MBJB (Johor Bahru)</option>
                                    <option value="mbpp" <?php echo $selectedCouncil === 'mbpp' ? 'selected' : ''; ?>>MBPP (Penang)</option>
                                    <option value="mbsp" <?php echo $selectedCouncil === 'mbsp' ? 'selected' : ''; ?>>MBSP (Seberang Perai)</option>
                                    <option value="mbi" <?php echo $selectedCouncil === 'mbi' ? 'selected' : ''; ?>>MBI (Ipoh)</option>
                                    <option value="mbs" <?php echo $selectedCouncil === 'mbs' ? 'selected' : ''; ?>>MBS (Seremban)</option>
                                    <option value="mbmb" <?php echo $selectedCouncil === 'mbmb' ? 'selected' : ''; ?>>MBMB (Melaka)</option>
                                    <option value="mbas" <?php echo $selectedCouncil === 'mbas' ? 'selected' : ''; ?>>MBAS (Alor Setar)</option>
                                    <option value="mpb" <?php echo $selectedCouncil === 'mpb' ? 'selected' : ''; ?>>MPB (Batu Pahat)</option>
                                    <option value="melaka_council" <?php echo $selectedCouncil === 'melaka_council' ? 'selected' : ''; ?>>Melaka Council</option>
                                    <option value="ipoh_council" <?php echo $selectedCouncil === 'ipoh_council' ? 'selected' : ''; ?>>Ipoh City Council</option>
                                    <option value="sabah_council" <?php echo $selectedCouncil === 'sabah_council' ? 'selected' : ''; ?>>Sabah Councils</option>
                                    <option value="sarawak_council" <?php echo $selectedCouncil === 'sarawak_council' ? 'selected' : ''; ?>>Sarawak Councils</option>
                                </select>
                                
                                <button class="add-btn" onclick="openAddLandTaxModal()">
                                    <i class="fas fa-plus"></i> Add Land Tax Rate
                                </button>
                            </div>
                        </div>

                        <table class="land-tax-table">
                            <thead>
                                <tr>
                                    <th>Council / Region</th>
                                    <th>Category</th>
                                    <th>Rate (RM)</th>
                                    <th>Unit</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="landTaxRateTable">
                                <tr><td colspan="5" class="loading">Loading...</td></tr>
                            </tbody>
                        </table>
                        
                        <!-- Land Tax Rates Pagination -->
                        <div class="pagination" id="landTaxRatesPagination" style="display: none; margin-top: 20px; justify-content: center;">
                            <button class="page-btn" id="prevLandTaxRatePage" onclick="changeLandTaxRatePage(-1)">
                                <i class="fas fa-chevron-left"></i>
                            </button>
                            <div class="page-numbers" id="landTaxRatePageNumbers">
                                <!-- Page numbers will be generated by JavaScript -->
                            </div>
                            <button class="page-btn" id="nextLandTaxRatePage" onclick="changeLandTaxRatePage(1)">
                                <i class="fas fa-chevron-right"></i>
                            </button>
                        </div>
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
                            <label for="yearFilter">Tax Year</label>
                            <select id="yearFilter" class="filter-select">
                                <option value="">All Years</option>
                                <option value="2024">2024</option>
                                <option value="2023">2023</option>
                                <option value="2022">2022</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="searchInput">Search</label>
                            <input type="text" id="searchInput" class="search-input" placeholder="Search taxpayer name or parcel ID...">
                        </div>
                        <button class="apply-filters-btn" onclick="applyFilters()">
                            <i class="fas fa-filter"></i>
                            Apply Filters
                        </button>
                    </div>

                    <!-- Taxpayers Table -->
                    <div class="table-container">
                        <table class="land-tax-records-table">
                            <thead>
                                <tr>
                                <th>Taxpayer ID</th>
                                <th>Lot Number</th>
                                <th>Location</th>
                                <th>Use / Category</th>
                                <th>Paid Amount</th>
                                <th>Status</th>
                                <th>Assigned Staff</th>
                                <th>Actions</th>

                                </tr>
                            </thead>
                            <tbody id="recordsTableBody">
                                <?php if (count($landTaxRecords) === 0): ?>
                                    <tr>
                                        <td colspan="8" style="text-align: center; padding: 20px; color: #6b7280;">
                                            No land tax records found.
                                        </td>
                                    </tr>

                                <?php else: ?>

                                    <?php 
                                    $recordsPage = isset($_GET['records_page']) ? (int)$_GET['records_page'] : 1;
                                    $recordsPageSize = 5;
                                    $recordsTotalPages = ceil(count($landTaxRecords) / $recordsPageSize);
                                    $recordsStart = ($recordsPage - 1) * $recordsPageSize;
                                    $recordsPaginated = array_slice($landTaxRecords, $recordsStart, $recordsPageSize);

                                    foreach ($recordsPaginated as $record):

                                        // Extract record ID properly
                                        $rawId = $record['_id'] ?? $record['id'] ?? null;
                                        
                                        if ($rawId instanceof MongoDB\BSON\ObjectId) {
                                            $recordId = (string)$rawId;
                                        } elseif (is_array($rawId)) {
                                            $recordId = $rawId['$oid'] ?? (string)reset($rawId);
                                        } else {
                                            $recordId = (string)$rawId;
                                        }
                                        
                                        if (!$recordId || $recordId === '') {
                                            continue; // Skip records without valid ID
                                        }

                                        
                                        $rawUser = $record['user_Id'] ?? ($record['userId'] ?? '-');

                                        if (is_array($rawUser)) {
                                            $userId = $rawUser['$oid'] ?? reset($rawUser);
                                        } else {
                                            $userId = (string)$rawUser;
                                        }

                                       
                                        $lotNumber = $record['lot_number'] ?? '-';

                                        $locationParts = array_filter([
                                            $record['mukim'] ?? '',
                                            $record['district'] ?? '',
                                            $record['state'] ?? ''
                                        ]);
                                        $location = !empty($locationParts) ? implode(', ', $locationParts) : '-';

                                        $useCategory = trim(
                                            ($record['land_use'] ?? '') . ' / ' . ($record['land_category'] ?? ''),
                                            ' /'
                                        );
                                        if ($useCategory === '') $useCategory = '-';

                                        $paidAmount = floatval($record['amount_due'] ?? 0);
                                        $status = strtolower($record['status'] ?? 'pending');

                                      
                                        $assignee = null;

                                        if (!empty($record['assignee']['name'])) {
                                            $assignee = [
                                                'id'   => $record['assignee']['id'] ?? '',
                                                'name' => $record['assignee']['name']
                                            ];
                                        } elseif (!empty($record['assignedStaffId']) || !empty($record['assignedStaffName'])) {
                                            $assignee = [
                                                'id'   => $record['assignedStaffId'] ?? '',
                                                'name' => $record['assignedStaffName'] ?? ''
                                            ];
                                        }

                                        $assigneeDisplay = $assignee 
                                            ? htmlspecialchars($assignee['name'] . ($assignee['id'] ? " ({$assignee['id']})" : ''), ENT_QUOTES, 'UTF-8') 
                                            : '-';

                                       
                                        // Check assignment status - handle both array and direct values
                                        $assignedStaffIdValue = null;
                                        if (isset($record['assignedStaffId'])) {
                                            if (is_array($record['assignedStaffId'])) {
                                                $assignedStaffIdValue = $record['assignedStaffId']['$oid'] ?? reset($record['assignedStaffId']);
                                            } else {
                                                $assignedStaffIdValue = $record['assignedStaffId'];
                                            }
                                        }
                                        if (empty($assignedStaffIdValue) && isset($record['assignee']['id'])) {
                                            if (is_array($record['assignee']['id'])) {
                                                $assignedStaffIdValue = $record['assignee']['id']['$oid'] ?? reset($record['assignee']['id']);
                                            } else {
                                                $assignedStaffIdValue = $record['assignee']['id'];
                                            }
                                        }
                                        
                                        $isAssigned = !empty($assignedStaffIdValue);
                                        $isAccepted = !empty($record['acceptedAt'] ?? $record['acceptedById'] ?? null);
                                        
                                        // Allow assignment if: not approved/rejected, not already assigned, not already accepted
                                        $canAssign = ($status !== 'approved' && $status !== 'rejected' && !$isAssigned && !$isAccepted);

                                       
                                        if ($isAssigned || $isAccepted) {
                                            $viewUrl = 'land_tax_verification.php?id=' . urlencode($recordId);
                                        } else {
                                            $viewUrl = 'accept_land_tax_job.php?id=' . urlencode($recordId);
                                        }
                                    ?>

                                    <tr data-record-id="<?php echo htmlspecialchars($recordId); ?>">

                                        <td><?php echo htmlspecialchars($userId); ?></td>

                                        <td><?php echo htmlspecialchars($lotNumber); ?></td>

                                        <td><?php echo htmlspecialchars($location); ?></td>

                                        <td><?php echo htmlspecialchars($useCategory); ?></td>

                                        <td>RM <?php echo number_format($paidAmount, 2); ?></td>

                                        <td>
                                            <span class="status-badge status-<?php echo htmlspecialchars($status); ?>">
                                                <?php echo htmlspecialchars(ucfirst($status)); ?>
                                            </span>
                                        </td>

                                        <td><?php echo $assigneeDisplay; ?></td>

                                        <td>
                                            <div class="action-row">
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
                                <?php endif; ?>
                            </tbody>


                        </table>
                    </div>

                    <!-- Pagination Info -->
                    <div class="pagination-info" style="display: flex; justify-content: space-between; align-items: center; margin: 20px 0; padding: 12px 0; border-top: 1px solid #e5e7eb;">
                        <div class="pagination-results-text">
                            <span id="paginationResultsText">
                                <?php 
                                $totalRecords = count($landTaxRecords);
                                $startIndex = $totalRecords === 0 ? 0 : $recordsStart + 1;
                                $endIndex = min($recordsStart + $recordsPageSize, $totalRecords);
                                echo "Showing {$startIndex} - {$endIndex} results out of {$totalRecords}";
                                ?>
                            </span>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <div class="pagination">
                        <button class="page-btn" id="prevPage" onclick="window.location.href='?records_page=<?php echo max(1, $recordsPage - 1); ?>'" <?php echo $recordsPage <= 1 ? 'disabled' : ''; ?>>
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <div class="page-numbers" id="pageNumbers">
                            <?php 
                            if ($recordsTotalPages > 0) {
                                $startPage = max(1, $recordsPage - 2);
                                $endPage = min($recordsTotalPages, $recordsPage + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): 
                            ?>
                                <button class="page-number <?php echo $i === $recordsPage ? 'active' : ''; ?>" onclick="window.location.href='?records_page=<?php echo $i; ?>'">
                                    <?php echo $i; ?>
                                </button>
                            <?php 
                                endfor;
                            } else {
                                echo '<button class="page-number active">1</button>';
                            }
                            ?>
                        </div>
                        <button class="page-btn" id="nextPage" onclick="window.location.href='?records_page=<?php echo min($recordsTotalPages, $recordsPage + 1); ?>'" <?php echo $recordsPage >= $recordsTotalPages ? 'disabled' : ''; ?>>
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>

                <!-- Add Land Tax Rate Modal -->
                <div id="addLandTaxModal" class="modal" style="display:none;">
                    <div class="modal-content add-assessment-tax-modal">
                        <div class="modal-header">
                            <h3 id="landTaxModalTitle"><i class="fas fa-plus-circle"></i> Add Land Tax Rate</h3>
                            <button class="close-btn" onclick="closeAddLandTaxModal()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <form id="addLandTaxForm" class="add-assessment-tax-form">
                            <input type="hidden" id="lt_editId" value="">
                            
                            <div class="form-section">
                                <h4 class="section-title">
                                    <i class="fas fa-map-marker-alt"></i> Location Details
                                </h4>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="lt_state">State/Region <span class="required">*</span></label>
                                        <select id="lt_state" required>
                                            <option value="">Select State/Region</option>
                                            <option value="federal_territories">Federal Territories</option>
                                            <option value="selangor">Selangor</option>
                                            <option value="johor">Johor</option>
                                            <option value="perak">Perak</option>
                                            <option value="penang">Penang</option>
                                            <option value="kedah">Kedah</option>
                                            <option value="perlis">Perlis</option>
                                            <option value="kelantan">Kelantan</option>
                                            <option value="terengganu">Terengganu</option>
                                            <option value="pahang">Pahang</option>
                                            <option value="negeri_sembilan">Negeri Sembilan</option>
                                            <option value="melaka">Melaka</option>
                                            <option value="sabah">Sabah</option>
                                            <option value="sarawak">Sarawak</option>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label for="lt_category">Category <span class="required">*</span></label>
                                        <input type="text" id="lt_category" placeholder="e.g., Residential, Commercial" required>
                                    </div>
                                </div>
                            </div>

                            <div class="form-section">
                                <h4 class="section-title">
                                    <i class="fas fa-percentage"></i> Rate Details
                                </h4>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="lt_rate">Rate (RM) <span class="required">*</span></label>
                                        <input type="number" id="lt_rate" placeholder="e.g., 0.50" step="0.01" min="0" required>
                                    </div>

                                    <div class="form-group">
                                        <label for="lt_unit">Unit <span class="required">*</span></label>
                                        <select id="lt_unit" required>
                                            <option value="">Select Unit</option>
                                            <option value="per_sqft">Per Square Foot (sq ft)</option>
                                            <option value="per_sqm">Per Square Meter (m²)</option>
                                            <option value="per_acre">Per Acre</option>
                                            <option value="per_year">Per Year</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions">
                                <button type="button" class="btn-cancel" onclick="closeAddLandTaxModal()">
                                    <i class="fas fa-times"></i> Cancel
                                </button>
                                <button type="button" class="btn-save" onclick="submitLandTaxRate()">
                                    <i class="fas fa-save"></i> <span id="saveLandTaxButtonText">Save Land Tax Rate</span>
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
        window.landTaxRecordsFromPHP = <?php echo json_encode($landTaxRecords); ?>;
    </script>
    <script src="../js/script.js"></script>
    <script src="../js/land_tax.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.addEventListener('click', function(e) {
                const assignBtn = e.target.closest('button[data-action="assign"]');
                if (assignBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const recordId = assignBtn.getAttribute('data-id');
                    console.log('Assign button clicked, recordId:', recordId);
                    
                    if (recordId) {
                        if (typeof window.openAssignLandTax === 'function') {
                            window.openAssignLandTax(recordId);
                        } else {
                            console.error('openAssignLandTax function not found');
                            alert('Assign function not available. Please refresh the page.');
                        }
                    } else {
                        console.error('No record ID found on assign button');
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
