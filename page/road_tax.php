<?php
require '../component/require.php';
require '../config/database.php';

$roadTaxRecords = [];
$roadTaxLoadError = null;

function normalizeRoadTaxValue($value) {
    if ($value instanceof MongoDB\BSON\ObjectId) {
        return (string)$value;
    }

    if ($value instanceof MongoDB\BSON\UTCDateTime) {
        $milliseconds = (int) (string) $value;
        $seconds = (int) floor($milliseconds / 1000);
        return gmdate('c', $seconds);
    }

    if ($value instanceof MongoDB\Model\BSONDocument || $value instanceof MongoDB\Model\BSONArray) {
        $value = iterator_to_array($value);
    }

    if (is_array($value)) {
        $normalized = [];
        foreach ($value as $key => $val) {
            $normalized[$key] = normalizeRoadTaxValue($val);
        }
        return $normalized;
    }

    return $value;
}

function rtValue($record, $key, $fallback = '-') {
    $value = $record[$key] ?? $fallback;
    return htmlspecialchars($value === '' ? $fallback : (string)$value, ENT_QUOTES, 'UTF-8');
}

function rtCurrency($value) {
    if (!is_numeric($value)) return 'RM 0.00';
    return 'RM ' . number_format((float)$value, 2);
}

function getRoadTaxAssignee($record) {
    if (isset($record['assignee']) && is_array($record['assignee']) && !empty($record['assignee']['name'])) {
        return [
            'id' => $record['assignee']['id'] ?? '',
            'name' => $record['assignee']['name'] ?? ''
        ];
    }
    if (isset($record['assignedStaffId']) || isset($record['assignedStaffName'])) {
        return [
            'id' => $record['assignedStaffId'] ?? '',
            'name' => $record['assignedStaffName'] ?? ''
        ];
    }
    return null;
}

function getRoadTaxPaidAmount($record) {
    $candidates = [
        $record['paidAmount'] ?? null,
        $record['amount'] ?? null,
        $record['assessedFee'] ?? null,
        $record['roadTaxRate'] ?? null
    ];

    foreach ($candidates as $value) {
        if ($value !== null && $value !== '' && is_numeric($value)) {
            return (float)$value;
        }
    }

    if (!empty($record['roadtax'])) {
        $roadtax = $record['roadtax'];
        if (is_array($roadtax)) {
            if (isset($roadtax['amount']) && is_numeric($roadtax['amount'])) {
                return (float)$roadtax['amount'];
            }
            if (isset($roadtax[0]) && is_array($roadtax[0]) && isset($roadtax[0]['amount']) && is_numeric($roadtax[0]['amount'])) {
                return (float)$roadtax[0]['amount'];
            }
        }
    }

    if (!empty($record['assessmentDetails']) && is_array($record['assessmentDetails'])) {
        $assessmentAmount = $record['assessmentDetails']['roadTaxRate'] ?? $record['assessmentDetails']['amount'] ?? null;
        if ($assessmentAmount !== null && is_numeric($assessmentAmount)) {
            return (float)$assessmentAmount;
        }
    }

    return 0;
}

function normalizeNumericValue($value) {
    if ($value === null || $value === '') {
        return null;
    }
    
    if (is_object($value)) {
        $className = get_class($value);
        if (strpos($className, 'MongoDB\\BSON\\') === 0) {
            if (method_exists($value, '__toString')) {
                return (float)(string)$value;
            }
        }
        if (property_exists($value, 'value')) {
            return (float)$value->value;
        }
        if (method_exists($value, '__toString')) {
            $strValue = (string)$value;
            if (is_numeric($strValue)) {
                return (float)$strValue;
            }
        }
        return null;
    }
    
    // Handle string numbers
    if (is_string($value)) {
        $trimmed = trim($value);
        if ($trimmed === '' || !is_numeric($trimmed)) {
            return null;
        }
        return (float)$trimmed;
    }
    
    // Handle regular numeric types (int, float)
    if (is_numeric($value)) {
        return (float)$value;
    }
    
    return null;
}

function getRoadTaxDisplayAmount($record) {
    $candidates = [
        $record['assessedAmount'] ?? null,
        $record['assessedFee'] ?? null,
        $record['amount'] ?? null,
        $record['roadTax'] ?? null
    ];

    foreach ($candidates as $value) {
        $normalized = normalizeNumericValue($value);
        if ($normalized !== null) {
            return $normalized;
        }
    }

    if (!empty($record['roadtax'])) {
        $roadtax = $record['roadtax'];
        if (is_array($roadtax)) {
            if (isset($roadtax[0]) && is_array($roadtax[0])) {
                $roadtax = $roadtax[0];
            }
            
            $nestedCandidates = [
                $roadtax['assessedAmount'] ?? null,
                $roadtax['assessedFee'] ?? null,
                $roadtax['amount'] ?? null,
                $roadtax['roadTax'] ?? null
            ];
            
            foreach ($nestedCandidates as $value) {
                $normalized = normalizeNumericValue($value);
                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }
    }

    // Try assessmentDetails
    if (!empty($record['assessmentDetails']) && is_array($record['assessmentDetails'])) {
        $assessmentAmount = $record['assessmentDetails']['amount'] ?? $record['assessmentDetails']['assessedAmount'] ?? $record['assessmentDetails']['assessedFee'] ?? null;
        $normalized = normalizeNumericValue($assessmentAmount);
        if ($normalized !== null) {
            return $normalized;
        }
    }

    return 0;
}

try {
    if (!isset($db)) {
        throw new Exception("Database connection not found.");
    }

    $collection = $db->roadTax ?? null;
    if (!$collection) {
        throw new Exception("roadTax collection does not exist.");
    }

    $results = $collection->find([], ['sort' => ['_id' => -1]]);

    foreach ($results as $doc) {
        $normalized = normalizeRoadTaxValue($doc);
        if (isset($normalized['_id'])) {
            $normalized['id'] = (string)$normalized['_id'];
            unset($normalized['_id']);
        }
        
        $roadTaxRecords[] = $normalized;
    }
} catch (Exception $e) {
    $roadTaxLoadError = $e->getMessage();
    $roadTaxRecords = [];
}

$totalVehicles = count($roadTaxRecords);
$totalPaidAmount = 0;
$totalExpired = 0;

try {
    $billCollection = $db->bill ?? null;
    if ($billCollection) {
        $bills = $billCollection->find([
            '$or' => [
                ['bill_type' => 'road'],
                ['bill_type' => 'road_tax']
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

foreach ($roadTaxRecords as $record) {
    $status = strtolower($record['status'] ?? '');
    if ($status === 'expired') {
        $totalExpired++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Road Tax — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/road_tax.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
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
                        <span>Road Tax</span>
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

            <div class="road-tax-container">
                <!-- Page Header -->
                <div class="page-header">
                    <div class="header-content">
                        <button class="back-button" onclick="goBackToTaxManagement()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Tax Management
                        </button>
                        <div class="title-section">
                            <h1>Road Tax Management</h1>
                            <p>Review vehicle road tax records, attachments, and process renewals</p>
                        </div>
                    </div>
                </div>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <!-- Taxpayers List View (Step 2) -->
                <div id="taxpayersList" class="taxpayers-list">
                    <!-- Summary Cards -->
                    <div class="summary-cards">
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-car"></i>
                            </div>
                            <div class="card-content">
                                <h3>Total Vehicles</h3>
                                <p id="totalVehicles"><?php echo number_format($totalVehicles); ?></p>
                            </div>
                        </div>
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="card-content">
                                <h3>Paid Amount</h3>
                                <p id="totalPaid"><?php echo rtCurrency($totalPaidAmount); ?></p>
                            </div>
                        </div>
                        <div class="summary-card">
                            <div class="card-icon">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="card-content">
                                <h3>Expired</h3>
                                <p id="totalExpired"><?php echo number_format($totalExpired); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- road tax table-->
                    <div class="road-tax-rate-section">
                        <div class="section-header">
                            <h3><i class="fas fa-list"></i> Road Tax Rates</h3>
                            <div class="header-actions">
                                <select id="roadTaxRegion" onchange="loadRoadTaxRates()">
                                    <option value="peninsular">Peninsular Malaysia</option>
                                    <option value="sabah">Sabah and Sarawak</option>
                                    <option value="langkawi">Langkawi</option>
                                </select>

                                <select id="roadTaxYear" onchange="loadRoadTaxRates()">
                                    <option value="2023">2023</option>
                                    <option value="2024">2024</option>
                                    <option value="2025" selected>2025</option>
                                </select>

                                <select id="roadTaxOwnershipType" onchange="loadRoadTaxRates()">
                                    <option value="">All Ownership Types</option>
                                    <option value="private">Private Owner</option>
                                    <option value="company">Company-Owned</option>
                                </select>

                                <button class="add-btn" onclick="openAddRoadTaxModal()">
                                    <i class="fas fa-plus"></i> Add Road Tax Rate
                                </button>
                            </div>
                        </div>

                        <table class="road-tax-table">
                            <thead>
                                <tr>
                                    
                                    <th>Ownership Type</th>
                                    <th>Engine CC Range</th>
                                    <th>Base Fee (RM)</th>
                                    <th>Extra / CC (RM)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="roadTaxRateTable">
                                <tr><td colspan="5" class="loading">Loading...</td></tr>
                            </tbody>
                        </table>
                        
                        <div class="pagination" id="roadTaxRatesPagination" style="display: none; margin-top: 20px; justify-content: center;">
                            <button class="page-btn" id="prevRoadTaxRatePage" onclick="changeRoadTaxRatePage(-1)">
                                <i class="fas fa-chevron-left"></i>
                            </button>
                            <div class="page-numbers" id="roadTaxRatePageNumbers">
                            </div>
                            <button class="page-btn" id="nextRoadTaxRatePage" onclick="changeRoadTaxRatePage(1)">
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
                                <option value="pending">Pending</option>
                                <option value="assigned">Assigned</option>
                                <option value="needs_info">Needs Info</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                                <option value="complete">Complete</option>
                                <option value="refund_processing">Refund Processing</option>
                                <option value="refunded">Refunded</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="yearFilter">Tax Year</label>
                            <input type="text" id="yearFilter" class="filter-select" placeholder="All Years" pattern="[0-9]{4}" maxlength="4" inputmode="numeric" style="min-width: 150px;" onkeypress="return /[0-9]/i.test(event.key)">
                        </div>
                        <div class="filter-group">
                            <label for="searchInput">Search</label>
                            <input type="text" id="searchInput" class="search-input" placeholder="Search taxpayer name or vehicle plate...">
                        </div>
                    </div>

                    <!-- Taxpayers Table -->
                    <div class="table-container">
                        <?php if ($roadTaxLoadError): ?>
                            <div class="error-banner" style="display:block;">
                                <?php echo htmlspecialchars($roadTaxLoadError, ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        <?php endif; ?>

                        <table class="records-table">
                            <thead>
                                <tr>
                                    <th>Taxpayer ID</th>
                                    <th>Plate</th>
                                    <th>Model</th>
                                    <th>Region</th>
                                    <th>Period</th>
                                    <th>Amount (RM)</th>
                                    <th>Status</th>
                                    <th>Assignee</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="recordsTableBody">
                                <?php if (empty($roadTaxRecords)): ?>
                                    <tr>
                                        <td colspan="9" style="text-align:center; padding:24px; color:#6b7280;">
                                            No road tax records found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($roadTaxRecords as $record): ?>
                                        <?php
                                        $assignee = getRoadTaxAssignee($record);
                                        $assigneeDisplay = $assignee ? htmlspecialchars($assignee['name'] . ($assignee['id'] ? ' (' . $assignee['id'] . ')' : ''), ENT_QUOTES, 'UTF-8') : '-';
                                        ?>
                                        <tr>
                                            <td><?php echo rtValue($record, 'userId'); ?></td>
                                            <td><?php echo rtValue($record, 'plateNumber'); ?></td>
                                            <td>
                                                <?php 
                                                // Combine make and model like JavaScript does
                                                $make = $record['make'] ?? '';
                                                $model = $record['model'] ?? '';
                                                $makeModel = $record['makeModel'] ?? '';
                                                if (empty($makeModel) && !empty($make) && !empty($model)) {
                                                    $makeModel = trim($make . ' ' . $model);
                                                } elseif (empty($makeModel)) {
                                                    $makeModel = !empty($model) ? $model : (!empty($make) ? $make : '-');
                                                }
                                                echo htmlspecialchars($makeModel, ENT_QUOTES, 'UTF-8');
                                                ?>
                                            </td>
                                            <td><?php echo rtValue($record, 'region'); ?></td>
                                            <td>
                                                <?php 
                                                // Use createdAt as submitted date, extract year
                                                $createdAt = $record['createdAt'] ?? null;
                                                $period = $record['period'] ?? $record['assessmentDetails']['period'] ?? null;
                                                if ($period) {
                                                    echo htmlspecialchars($period, ENT_QUOTES, 'UTF-8');
                                                } elseif ($createdAt) {
                                                    try {
                                                        if (is_string($createdAt)) {
                                                            $date = new DateTime($createdAt);
                                                            echo htmlspecialchars($date->format('Y'), ENT_QUOTES, 'UTF-8');
                                                        } elseif ($createdAt instanceof MongoDB\BSON\UTCDateTime) {
                                                            $milliseconds = (int)(string)$createdAt;
                                                            $seconds = floor($milliseconds / 1000);
                                                            $date = new DateTime();
                                                            $date->setTimestamp($seconds);
                                                            echo htmlspecialchars($date->format('Y'), ENT_QUOTES, 'UTF-8');
                                                        } else {
                                                            echo '-';
                                                        }
                                                    } catch (Exception $e) {
                                                        echo '-';
                                                    }
                                                } else {
                                                    echo '-';
                                                }
                                                ?>
                                            </td>
                                            <td><?php echo rtCurrency(getRoadTaxDisplayAmount($record)); ?></td>
                                            <td>
                                                <span class="status-badge <?php echo strtolower($record['status'] ?? 'pending'); ?>">
                                                    <?php echo htmlspecialchars(strtoupper($record['status'] ?? 'Pending'), ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $assigneeDisplay; ?></td>
                                            <td>
                                                <div class="action-row">
                                                    <?php 
                                                    $recordId = rtValue($record, 'id');
                                                    $isAssigned = !empty($record['assignedStaffId'] ?? $record['assignee']['id'] ?? null);
                                                    $isAccepted = !empty($record['acceptedAt'] ?? $record['acceptedById'] ?? null);
                                                    $status = strtolower($record['status'] ?? 'pending');
                                                    $canAssign = ($status !== 'approved' && $status !== 'rejected' && !$isAssigned && !$isAccepted);
                                                    
                                                    if ($isAccepted || $isAssigned) {
                                                        $viewUrl = 'road_tax_verification.php?id=' . urlencode($recordId);
                                                    } else {
                                                        $viewUrl = 'accept_road_tax_job.php?id=' . urlencode($recordId);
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
                                <?php endif; ?>
                            </tbody>
                        </table>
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

    <!-- Add Road Tax Rate Modal -->
    <div id="addRoadTaxModal" class="modal add-road-tax-modal" style="display:none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle"><i class="fas fa-plus-circle"></i> Add Road Tax Rate</h3>
                <button class="close-btn" onclick="closeAddRoadTaxModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form id="addRoadTaxForm" class="add-road-tax-form">
                <input type="hidden" id="rt_editId" value="">
                
                <div class="form-section">
                    <h4 class="section-title">
                        <i class="fas fa-info-circle"></i> Basic Information
                    </h4>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="rt_region">Region <span class="required">*</span></label>
                            <select id="rt_region" required>
                                <option value="">Select Region</option>
                                <option value="peninsular_malaysia">Peninsular Malaysia</option>
                                <option value="sabah">Sabah</option>
                                <option value="sarawak">Sarawak</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="rt_year">Year <span class="required">*</span></label>
                            <select id="rt_year" required>
                                <option value="">Select Year</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="rt_ownershipType">Ownership Type <span class="required">*</span></label>
                            <select id="rt_ownershipType" required>
                                <option value="">Select Ownership Type</option>
                                <option value="private">Private</option>
                                <option value="company">Company</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <h4 class="section-title">
                        <i class="fas fa-cog"></i> Engine CC Range
                    </h4>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="rt_minCC">Minimum CC <span class="required">*</span></label>
                            <input type="number" id="rt_minCC" placeholder="e.g., 0" min="0" required>
                            <small class="form-hint">Enter minimum engine capacity in CC</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="rt_maxCC">Maximum CC</label>
                            <input type="number" id="rt_maxCC" placeholder="e.g., 1000 or leave empty for ∞" min="0">
                            <small class="form-hint">Leave empty for unlimited (∞)</small>
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <h4 class="section-title">
                        <i class="fas fa-dollar-sign"></i> Fee Structure
                    </h4>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="rt_baseFee">Base Fee (RM) <span class="required">*</span></label>
                            <input type="number" id="rt_baseFee" placeholder="e.g., 20.00" step="0.01" min="0" required>
                            <small class="form-hint">Base fee amount in RM</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="rt_extraPerCC">Extra / CC (RM)</label>
                            <input type="number" id="rt_extraPerCC" placeholder="e.g., 90.00 or leave empty for -" step="0.01" min="0">
                            <small class="form-hint">Additional fee per CC. Leave empty if not applicable</small>
                        </div>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn-cancel" onclick="closeAddRoadTaxModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="button" class="btn-save" onclick="submitRoadTaxRate()">
                        <i class="fas fa-save"></i> <span id="saveButtonText">Save Road Tax Rate</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../js/script.js"></script>
    <script src="../js/road_tax.js"></script>
    <script>
        window.serverRoadTaxData = <?php echo json_encode($roadTaxRecords, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        <?php if ($roadTaxLoadError): ?>
        window.serverRoadTaxError = <?php echo json_encode($roadTaxLoadError); ?>;
        <?php endif; ?>
    </script>
    <script src="../js/road_tax.js"></script>
    <script src="../js/road_tax_rate.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.addEventListener('click', function(e) {
                const assignBtn = e.target.closest('button[data-action="assign"]');
                if (assignBtn) {
                    const recordId = assignBtn.getAttribute('data-id');
                    if (recordId && typeof openAssignRoadTax === 'function') {
                        openAssignRoadTax(recordId);
                    }
                }
            });

            const closeAssignBtn = document.getElementById('closeAssign');
            const cancelAssignBtn = document.getElementById('cancelAssign');
            const confirmAssignBtn = document.getElementById('confirmAssign');
            
            if (closeAssignBtn) {
                closeAssignBtn.addEventListener('click', function() {
                    if (typeof closeAssign === 'function') {
                        closeAssign();
                    } else {
                        const modal = document.getElementById('assignModal');
                        if (modal) modal.style.display = 'none';
                    }
                });
            }
            if (cancelAssignBtn) {
                cancelAssignBtn.addEventListener('click', function() {
                    if (typeof closeAssign === 'function') {
                        closeAssign();
                    } else {
                        const modal = document.getElementById('assignModal');
                        if (modal) modal.style.display = 'none';
                    }
                });
            }
            if (confirmAssignBtn) {
                const newConfirmBtn = confirmAssignBtn.cloneNode(true);
                confirmAssignBtn.parentNode.replaceChild(newConfirmBtn, confirmAssignBtn);
                
                newConfirmBtn.addEventListener('click', function(e) {
                    console.log('Inline confirm button clicked', e);
                    e.preventDefault();
                    e.stopPropagation();
                    if (typeof confirmAssign === 'function') {
                        confirmAssign();
                    } else {
                        console.error('confirmAssign function not found');
                    }
                });
            }
        });
    </script>
</body>
</html>
