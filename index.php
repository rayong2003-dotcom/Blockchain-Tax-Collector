<?php 
require 'component/require.php';
require 'config/database.php';

$currentUserId = $_SESSION['user_id'] ?? null;
$currentUserStaffId = null;
$currentUserDepartment = null;
$currentUserName = null;

if ($currentUserId) {
    try {
        $staffCollection = $db->staff;
        $currentUser = $staffCollection->findOne(['_id' => new MongoDB\BSON\ObjectId($currentUserId)]);
        if ($currentUser) {
            $currentUserStaffId = $currentUser['staffID'] ?? null;
            $currentUserDepartment = trim($currentUser['staffDepartment'] ?? $currentUser['department'] ?? '');
            $currentUserName = $currentUser['staffName'] ?? $currentUser['name'] ?? '';
        }
    } catch (Exception $e) {
        error_log("Error fetching current user: " . $e->getMessage());
    }
}

// Helper function to format date
$formatDate = function($date) {
    if (!$date) return null;
    if (is_string($date)) return $date;
    if ($date instanceof MongoDB\BSON\UTCDateTime) {
        try {
            $milliseconds = (int)(string)$date;
            $seconds = floor($milliseconds / 1000);
            $dt = new DateTime();
            $dt->setTimestamp($seconds);
            return $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }
    return (string)$date;
};

// Determine which collections to query based on department
$isSystemAdmin = strtolower($currentUserDepartment) === 'system administration department';
$collectionsToQuery = [];

if ($isSystemAdmin) {
    // System Admin can see all
    $collectionsToQuery = [
        ['name' => 'efilings', 'type' => 'Income Tax', 'url' => 'page/income_tax_verification.php'],
        ['name' => 'roadTax', 'type' => 'Road Tax', 'url' => 'page/road_tax_verification.php'],
        ['name' => 'landTax', 'type' => 'Land Tax', 'url' => 'page/land_tax_verification.php'],
        ['name' => 'assessment_tax', 'type' => 'Assessment Tax', 'url' => 'page/assessment_tax_verification.php']
    ];
} else {
    // Map department to collections
    $deptLower = strtolower($currentUserDepartment);
    if (strpos($deptLower, 'income') !== false) {
        $collectionsToQuery[] = ['name' => 'efilings', 'type' => 'Income Tax', 'url' => 'page/income_tax_verification.php'];
    }
    if (strpos($deptLower, 'road') !== false) {
        $collectionsToQuery[] = ['name' => 'roadTax', 'type' => 'Road Tax', 'url' => 'page/road_tax_verification.php'];
    }
    if (strpos($deptLower, 'land') !== false) {
        $collectionsToQuery[] = ['name' => 'landTax', 'type' => 'Land Tax', 'url' => 'page/land_tax_verification.php'];
    }
    if (strpos($deptLower, 'assessment') !== false) {
        $collectionsToQuery[] = ['name' => 'assessment_tax', 'type' => 'Assessment Tax', 'url' => 'page/assessment_tax_verification.php'];
    }
}

// Fetch jobs assigned to or accepted by current user
$todoJobs = [];
$doneJobs = [];
$allJobs = [];

if ($currentUserStaffId && !empty($collectionsToQuery)) {
    foreach ($collectionsToQuery as $collectionInfo) {
        try {
            $collection = $db->{$collectionInfo['name']};
            
            // Query for jobs assigned to or accepted by current user
            $query = [
                '$or' => [
                    ['assignedStaffId' => $currentUserStaffId],
                    ['acceptedById' => $currentUserStaffId],
                    ['assignee.id' => $currentUserStaffId]
                ]
            ];
            
            $results = $collection->find($query, ['sort' => ['createdAt' => -1], 'limit' => 100]);
            
            foreach ($results as $doc) {
                $status = strtolower($doc['status'] ?? 'pending');
                // refund_processing is NOT a done job - it's still in progress
                $isDone = in_array($status, ['approved', 'rejected', 'refunded', 'refund', 'complete']);
                
                // Get record ID
                $recordId = (string)$doc['_id'];
                
                // Get name/title - handle different collection structures
                $name = 'Unknown';
                if (isset($doc['taxpayer']['name'])) {
                    $name = $doc['taxpayer']['name'];
                } elseif (isset($doc['name'])) {
                    $name = $doc['name'];
                } elseif (isset($doc['propertyOwner'])) {
                    $name = $doc['propertyOwner'];
                } elseif (isset($doc['owner_name'])) {
                    $name = $doc['owner_name'];
                } elseif (isset($doc['taxpayerName'])) {
                    $name = $doc['taxpayerName'];
                }
                
                // Get filing ID or identifier
                $filingId = $doc['filingId'] ?? $doc['efilingId'] ?? $doc['id'] ?? $recordId;
                
                // Get dates
                $submittedAt = $formatDate($doc['submittedAt'] ?? $doc['createdAt'] ?? null);
                $assignedAt = $formatDate($doc['assignedAt'] ?? $doc['acceptedAt'] ?? null);
                
                // Get assignee/acceptor name
                $assigneeName = $doc['assignedStaffName'] ?? 
                               $doc['acceptedByName'] ?? 
                               ($doc['assignee']['name'] ?? '') ?? 
                               '-';
                
                $job = [
                    'id' => $recordId,
                    'filingId' => $filingId,
                    'type' => $collectionInfo['type'],
                    'name' => $name,
                    'status' => $status,
                    'submittedAt' => $submittedAt,
                    'assignedAt' => $assignedAt,
                    'assigneeName' => $assigneeName,
                    'url' => $collectionInfo['url'] . '?id=' . urlencode($recordId)
                ];
                
                $allJobs[] = $job;
                
                if ($isDone) {
                    $doneJobs[] = $job;
                } else {
                    $todoJobs[] = $job;
                }
            }
        } catch (Exception $e) {
            error_log("Error fetching jobs from {$collectionInfo['name']}: " . $e->getMessage());
        }
    }
}

// Pagination settings
$itemsPerPage = 2; // Display 2 records per page
$currentTab = $_GET['tab'] ?? 'todo'; // 'todo' or 'done'
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

// Calculate stats
$totalJobs = count($allJobs);
$todoCount = count($todoJobs);
$doneCount = count($doneJobs);
$approvedCount = count(array_filter($allJobs, function($j) { return $j['status'] === 'approved'; }));
$rejectedCount = count(array_filter($allJobs, function($j) { return $j['status'] === 'rejected'; }));
$inProgressCount = count(array_filter($allJobs, function($j) { 
    return in_array($j['status'], ['assigned', 'needs-info', 'needsinfo', 'pending', 'refund_processing']); 
}));

// Paginate jobs based on current tab
$jobsToDisplay = ($currentTab === 'done') ? $doneJobs : $todoJobs;
$totalPages = ceil(count($jobsToDisplay) / $itemsPerPage);
$currentPage = min($currentPage, max(1, $totalPages)); // Ensure valid page number
$offset = ($currentPage - 1) * $itemsPerPage;
$paginatedJobs = array_slice($jobsToDisplay, $offset, $itemsPerPage);

$totalForProgress = $totalJobs > 0 ? $totalJobs : 1;
$todoPercent = round(($todoCount / $totalForProgress) * 100);
$inProgressPercent = round(($inProgressCount / $totalForProgress) * 100);
$rejectedPercent = round(($rejectedCount / $totalForProgress) * 100);
$completedPercent = round(($doneCount / $totalForProgress) * 100);
$overallProgress = $doneCount > 0 ? round(($doneCount / $totalForProgress) * 100) : 0;

$getStatusClass = function($status) {
    $status = strtolower($status);
    $classes = [
        'pending' => 'to-do',
        'assigned' => 'in-progress',
        'needs-info' => 'in-progress',
        'needsinfo' => 'in-progress',
        'approved' => 'completed',
        'rejected' => 'rejected',
        'refunded' => 'completed',
        'refund' => 'completed',
        'refund_processing' => 'in-progress',
        'complete' => 'completed'
    ];
    return $classes[$status] ?? 'to-do';
};

// Helper function to format date for display
$formatDisplayDate = function($dateString) {
    if (!$dateString) return 'N/A';
    try {
        $date = new DateTime($dateString);
        return $date->format('d M Y');
    } catch (Exception $e) {
        return $dateString;
    }
};

// Helper function to get initials for avatar
$getInitials = function($name) {
    if (empty($name) || $name === '-') return '?';
    $words = explode(' ', trim($name));
    if (count($words) >= 2) {
        return strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    }
    return strtoupper(substr($name, 0, 2));
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blockchain Based Tax Collector Application Dashboard</title>
    <link rel="stylesheet" href="css/styles.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .status-tag.to-do { background: #e0e7ff; color: #4338ca; }
        .status-tag.in-progress { background: #fef3c7; color: #92400e; }
        .status-tag.completed { background: #d1fae5; color: #065f46; }
        .status-tag.rejected { background: #fee2e2; color: #991b1b; }
        .task-card { cursor: pointer; transition: transform 0.2s; }
        .task-card:hover { transform: translateY(-2px); }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <?php include 'reuse/sidebar.php'; ?>
        <div class="main-content">
            <?php require 'reuse/header.php'; ?>
            <div class="dashboard-content">
                <div class="stats-row">
                    <div class="stat-card">
                        <i class="fas fa-file-alt"></i>
                        <div class="stat-number"><?php echo $totalJobs; ?></div>
                        <div class="stat-label">Total Jobs</div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-check-circle"></i>
                        <div class="stat-number"><?php echo $approvedCount; ?></div>
                        <div class="stat-label">Approved</div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-times-circle"></i>
                        <div class="stat-number"><?php echo $rejectedCount; ?></div>
                        <div class="stat-label">Rejected</div>
                    </div>
                    <div class="stat-card">
                        <i class="fas fa-clock"></i>
                        <div class="stat-number"><?php echo $todoCount; ?></div>
                        <div class="stat-label">To Do</div>
                    </div>
                </div>

                <div class="main-layout">
                    <div class="content-left">
                        <div class="todo-section">
                            <h2>To Do List</h2>
                            <div class="todo-tabs">
                                <button class="tab-btn <?php echo $currentTab === 'todo' ? 'active' : ''; ?>" onclick="showTodoTab('todo', 1)">To Do <?php echo $todoCount; ?></button>
                                <button class="tab-btn <?php echo $currentTab === 'done' ? 'active' : ''; ?>" onclick="showTodoTab('done', 1)">Done <?php echo $doneCount; ?></button>
                            </div>
                        
                        <div class="todo-items" id="todoItems">
                            <?php if (empty($paginatedJobs)): ?>
                                <div style="text-align: center; padding: 40px; color: #6b7280;">
                                    <i class="fas fa-<?php echo $currentTab === 'done' ? 'inbox' : 'check-circle'; ?>" style="font-size: 48px; margin-bottom: 12px; opacity: 0.3;"></i>
                                    <p><?php echo $currentTab === 'done' ? 'No completed jobs yet.' : 'No pending jobs. Great work!'; ?></p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($paginatedJobs as $job): 
                                    $statusClass = $getStatusClass($job['status']);
                                    $initials = $getInitials($job['assigneeName']);
                                    $displayDate = $formatDisplayDate($job['submittedAt']);
                                ?>
                                <div class="task-card" onclick="window.location.href='<?php echo htmlspecialchars($job['url'], ENT_QUOTES, 'UTF-8'); ?>'">
                                    <div class="task-header">
                                        <input type="checkbox" class="task-checkbox" <?php echo $currentTab === 'done' ? 'checked' : ''; ?> onclick="event.stopPropagation();">
                                        <h3><?php echo htmlspecialchars($job['type'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                        <button class="task-menu" onclick="event.stopPropagation();">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                    </div>
                                    <p class="task-description"><?php echo htmlspecialchars($job['name'], ENT_QUOTES, 'UTF-8'); ?> - <?php echo htmlspecialchars($job['filingId'], ENT_QUOTES, 'UTF-8'); ?></p>
                                    <div class="task-deadlines">
                                        <span>Submitted: <?php echo htmlspecialchars($displayDate, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if ($job['assignedAt']): ?>
                                            <span><?php echo $currentTab === 'done' ? 'Completed' : 'Assigned'; ?>: <?php echo htmlspecialchars($formatDisplayDate($job['assignedAt']), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="task-footer">
                                        <div class="task-tags">
                                            <span class="status-tag <?php echo $statusClass; ?>"><?php echo strtoupper(str_replace('_', ' ', $job['status'])); ?></span>
                                        </div>
                                        <div class="task-assignee">
                                            <div class="assignee-avatar"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></div>
                                            <span><?php echo htmlspecialchars($job['assigneeName'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <i class="fas fa-link"></i>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            
                            <!-- Pagination Controls -->
                            <?php if ($totalPages > 1): ?>
                            <div class="pagination" style="display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 24px; padding: 16px;">
                                <button class="pagination-btn" onclick="changePage(<?php echo max(1, $currentPage - 1); ?>)" <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>>
                                    <i class="fas fa-chevron-left"></i>
                                </button>
                                <span class="pagination-info" style="padding: 0 16px; color: #64748b; font-size: 14px;">
                                    Page <?php echo $currentPage; ?> of <?php echo $totalPages; ?>
                                </span>
                                <button class="pagination-btn" onclick="changePage(<?php echo min($totalPages, $currentPage + 1); ?>)" <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>>
                                    <i class="fas fa-chevron-right"></i>
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                        </div>
                    </div>

                    <div class="content-right">
                        <!-- Daily Progress -->
                    <div class="progress-section">
                        <div class="progress-header">
                            <h3>Daily Progress</h3>
                            <button class="progress-menu">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                        </div>
                        <div class="progress-chart">
                            <div class="progress-circle">
                                <div class="progress-text"><?php echo $overallProgress; ?>%<br><?php echo $doneCount; ?> Jobs</div>
                            </div>
                        </div>
                        <div class="progress-legend">
                            <div class="legend-item">
                                <div class="legend-dot purple"></div>
                                <span>To Do: <?php echo $todoPercent; ?>%</span>
                                <span class="legend-count"><?php echo $todoCount; ?></span>
                            </div>
                            <div class="legend-item">
                                <div class="legend-dot yellow"></div>
                                <span>In Progress: <?php echo $inProgressPercent; ?>%</span>
                                <span class="legend-count"><?php echo $inProgressCount; ?></span>
                            </div>
                            <div class="legend-item">
                                <div class="legend-dot red"></div>
                                <span>Rejected: <?php echo $rejectedPercent; ?>%</span>
                                <span class="legend-count"><?php echo $rejectedCount; ?></span>
                            </div>
                            <div class="legend-item">
                                <div class="legend-dot green"></div>
                                <span>Completed: <?php echo $completedPercent; ?>%</span>
                                <span class="legend-count"><?php echo $doneCount; ?></span>
                            </div>
                        </div>
                    </div>

 
                </div>
            </div>
        </div>
    </div>

    <script src="js/script.js"></script>
    <style>
        .pagination-btn {
            padding: 8px 12px;
            border: 1px solid #e5e7eb;
            background: white;
            border-radius: 8px;
            cursor: pointer;
            color: #374151;
            transition: all 0.2s;
        }
        .pagination-btn:hover:not(:disabled) {
            background: #f3f4f6;
            border-color: #d1d5db;
        }
        .pagination-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
    </style>
    <script>
        function showTodoTab(tab, page = 1) {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            url.searchParams.set('page', page);
            window.location.href = url.toString();
        }
        
        function changePage(page) {
            const url = new URL(window.location.href);
            url.searchParams.set('page', page);
            window.location.href = url.toString();
        }
    </script>
</body>
</html>
