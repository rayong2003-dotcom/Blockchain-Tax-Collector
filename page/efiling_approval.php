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
              // Convert UTCDateTime to DateTime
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
        } elseif (!empty($doc['acceptedById']) || !empty($doc['acceptedByName'])) {
            $assignee = [
                'id' => $doc['acceptedById'] ?? '',
                'name' => $doc['acceptedByName'] ?? '',
                'assignedAt' => $formatDate($doc['acceptedAt'] ?? null),
                'type' => 'accepted'
            ];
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
            'acceptedById' => $doc['acceptedById'] ?? '',
            'acceptedByName' => $doc['acceptedByName'] ?? '',
            'acceptedAt' => $formatDate($doc['acceptedAt'] ?? null),
            'lastDecisionById' => $doc['lastDecisionById'] ?? '',
            'lastDecisionByName' => $doc['lastDecisionByName'] ?? '',
            'lastDecisionAt' => $formatDate($doc['lastDecisionAt'] ?? null),

            'assignee' => $assignee,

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

?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>E-filing Approval — Blockchain Tax Collector</title>
  <!-- Reuse your existing styles if available -->
  <link rel="stylesheet" href="../css/styles.css" />
  <link rel="stylesheet" href="../css/payment_refund.css" />
  <link rel="stylesheet" href="../css/efiling_approval.css" />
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

    <!-- Main -->
    <div class="main-content">
      <header class="header">
        <div class="header-left">
          <button class="menu-toggle"><i class="fas fa-bars"></i></button>
          <div class="breadcrumb">
            <span>Home</span><i class="fas fa-chevron-right"></i><span>E-filing Approval</span>
          </div>
        </div>
        <div class="header-right">
          <div class="notification-bell"><i class="fas fa-bell"></i><span class="notification-badge">2</span></div>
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

      <div class="payment-container">
        <div class="page-header">
          <h1 id="pageTitle">E-filing Approval</h1>
          <p id="pageSubtitle" style="color: #374151; font-size: 16px; margin: 0; line-height: 1.5;">Review submitted e-filings, verify details, and assign staff securely.</p>
        </div>

        <!-- Toolbars -->
        <div id="errorBanner" class="error-banner"></div>
        <div class="toolbar">
          <label>
            <span style="display:block;font-size:12px;color:#000000FF">Status</span>
            <select id="statusFilter" class="filter-select" style="min-width:160px">
              <option value="">All</option>
              <option value="pending">Pending</option>
              <option value="assigned">Assigned</option>
              <option value="needs-info">Needs Info</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
            </select>
          </label>
          <label>
            <span style="display:block;font-size:12px;color:#000000FF">Date From</span>
            <input id="dateFrom" type="date" class="filter-select" style="min-width:150px"/>
          </label>
          <label>
            <span style="display:block;font-size:12px;color:#000000FF">Date To</span>
            <input id="dateTo" type="date" class="filter-select" style="min-width:150px"/>
          </label>
          <input id="searchBox" class="search-input" type="text" placeholder="Search taxpayer / filing ID…"/>
        </div>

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
            <tbody id="efilingTableBody"></tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div class="pagination">
          <button class="page-btn" id="prevPage"><i class="fas fa-chevron-left"></i></button>
          <div class="page-numbers" id="paginationNumbers">
          </div>
          <button class="page-btn" id="nextPage"><i class="fas fa-chevron-right"></i></button>
        </div>
      </div>
    </div>

    <div class="payment-details-sidebar" id="detailsSidebar">
      <div class="sidebar-header">
        <div class="sidebar-title">
          <h3>E-filing details</h3>
          <div class="payment-id">
            <span id="selectedFilingId">EF-000000</span>
            <button class="copy-btn" id="copyFilingId"><i class="fas fa-copy"></i></button>
          </div>
        </div>
        <button class="close-sidebar" id="closeSidebar"><i class="fas fa-times"></i></button>
      </div>

      <div class="sidebar-content">
        <div class="payment-info">
          <div class="info-item">
            <span class="info-label">Submitted at:</span>
            <span class="info-value" id="filingSubmittedAt">-</span>
          </div>
          <div class="info-item">
            <span class="info-label">Status:</span>
            <span class="status-badge pending" id="filingStatus">Pending</span>
          </div>
          <div class="info-item">
            <span class="info-label">Category:</span>
            <span class="info-value" id="filingCategory">-</span>
          </div>
        </div>

        <div class="info-section">
          <h4>Taxpayer</h4>
          <div class="info-item"><span class="info-label">Full name:</span><span class="info-value" id="tpName">-</span></div>
          <div class="info-item"><span class="info-label">Email:</span><span class="info-value" id="tpEmail">-</span></div>
          <div class="info-item"><span class="info-label">Phone:</span><span class="info-value" id="tpPhone">-</span></div>
          <div class="info-item"><span class="info-label">Address:</span><span class="info-value" id="tpAddr">-</span></div>
        </div>

        <div class="info-section">
          <h4>Attachments</h4>
          <div id="attachList"></div>
          <div class="sidebar-body-note">Click to preview (mock) — validation checks ensure required docs exist.</div>
        </div>

        <div class="info-section">
          <h4>Verification</h4>
          <div class="action-row">
            <button class="action-btn primary" id="btnApprove"><i class="fas fa-check"></i> Approve</button>
            <button class="action-btn tertiary" id="btnReject"><i class="fas fa-times"></i> Reject</button>
            <button class="action-btn secondary" id="btnNeedsInfo"><i class="fas fa-info-circle"></i> Needs Info</button>
          </div>
        </div>
      </div>
    </div>
    <div class="overlay" id="overlay"></div>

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
    // Server-side e-filings data
    window.serverEfilingsData = <?php echo json_encode($efilingsData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    
    const urlParams = new URLSearchParams(window.location.search);
    const error = urlParams.get('error');
    if (error === 'notfound') {
      window.showErrorOnLoad = 'E-filing not found.';
    } else if (error === 'fetch') {
      window.showErrorOnLoad = 'Error fetching e-filing data.';
    }
  </script>

  <script src="../js/script.js"></script>
  <script src="../js/efiling_approval.js"></script>
</body>
</html>
