<?php
require '../component/require.php';

$allowedRoles = ['System Administrator', 'Director'];
$userRole = trim($_SESSION['user_role'] ?? '');

$userRoleNormalized = trim(strtolower($userRole));
$hasAccess = false;
foreach ($allowedRoles as $allowedRole) {
    if (trim(strtolower($allowedRole)) === $userRoleNormalized) {
        $hasAccess = true;
        break;
    }
}

if (!$hasAccess) {
    // User doesn't have permission
    $errorMessage = "Access Denied: Only System Administrators and Directors can access Staff Management.";
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied - Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .access-denied-container {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
        }
        .access-denied-card {
            background: white;
            border-radius: 16px;
            padding: 48px;
            max-width: 500px;
            width: 100%;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        .access-denied-icon {
            font-size: 64px;
            color: #ef4444;
            margin-bottom: 24px;
        }
        .access-denied-title {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 16px;
        }
        .access-denied-message {
            font-size: 16px;
            color: #6b7280;
            margin-bottom: 32px;
            line-height: 1.6;
        }
        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s;
        }
        .back-button:hover {
            background: #2563eb;
        }
    </style>
</head>
<body>
    
    <div class="access-denied-container">
        <div class="access-denied-card">
            <div class="access-denied-icon">
                <i class="fas fa-shield-alt"></i>
            </div>
            <h1 class="access-denied-title">Access Denied</h1>
            <p class="access-denied-message">
                <?php echo htmlspecialchars($errorMessage); ?>
            </p>
            <a href="javascript:history.back()" class="back-button">
                <i class="fas fa-arrow-left"></i>
                Go Back
            </a>
        </div>
    </div>
</body>
</html>
    <?php
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Management - Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/staff.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
            <!-- Header -->
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <h1>Staff</h1>
                </div>
                
                <div class="header-right">
                    <!-- Test Buttons -->
                    <div style="display: flex; gap: 10px; margin-right: 20px;">
                        
                    </div>
                    
                    <a href="add_staff.php" class="btn-add-staff">
                        <i class="fas fa-plus"></i>
                        Add Staff
                    </a>
                    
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

            <!-- Staff Management Content -->
            <div class="staff-content">
                <!-- Search and Filter Bar -->
                <div class="search-filter-bar">
                    <div class="search-container">
                        <i class="fas fa-search search-icon"></i>
                        <input type="text" class="search-input" placeholder="Search member" id="searchInput">
                    </div>
                    
                    <div class="filter-container">
                        <div class="filter-dropdown">
                            <i class="fas fa-users"></i>
                            <select class="filter-select" id="staffFilter">
                                <option value="all">All Staff</option>
                                <option value="system administrator">System Administrator</option>
                                <option value="it technician">IT Technician</option>
                                <option value="director">Director</option>
                                <option value="tax officer">Tax Officer</option>
                                <option value="finance officer">Finance Officer</option>
                                <option value="auditor">Auditor</option>
                                <option value="report analyst">Report Analyst</option>
                                <option value="support staff">Support Staff</option>
                                <option value="data analyst">Data Analyst</option>
                                <option value="local council officer">Local Council Officer</option>
                                <option value="land office clerk">Land Office Clerk</option>
                            </select>

                        </div>
                        
                        <div class="filter-dropdown">
                            <i class="fas fa-calendar"></i>
                            <select class="filter-select" id="dateFilter">
                                <option value="all">All dates</option>
                                <option value="today">Today</option>
                                <option value="week">This week</option>
                                <option value="month">This month</option>
                                <option value="year">This year</option>
                            </select>
                        </div>
                        
                        <div class="filter-dropdown">
                            <i class="fas fa-tag"></i>
                            <select class="filter-select" id="statusFilter">
                                <option value="all">All statuses</option>
                                <option value="active">Active</option>
                                <option value="sick leave">Sick leave</option>
                                <option value="on training">On training</option>
                                <option value="vacation">Vacation</option>
                            </select>
                        </div>
                    
                    </div>
                </div>

                <!-- Results Summary and Pagination Control -->
                <div class="results-controls">
                    <div class="results-summary">
                        <span id="resultsText">Showing 1 - 6 results out of 26</span>
                    </div>
                    
                    <div class="pagination-control">
                        <label for="resultsPerPage">Results per page:</label>
                        <select id="resultsPerPage" class="results-select">
                            <option value="6" selected>6</option>
                            <option value="10">10</option>
                            <option value="20">20</option>
                            <option value="50">50</option>
                        </select>
                    </div>
                </div>

                <!-- Staff Table -->
                <div class="staff-table-container">
                    <table class="staff-table" id="staffTable">
                        <thead>
                            <tr>
                                <th class="checkbox-column">
                                    <input type="checkbox" id="selectAll" class="table-checkbox">
                                </th>
                                <th class="sortable" data-column="name">
                                    Name <i class="fas fa-sort"></i>
                                </th>
                                <th class="sortable" data-column="position">
                                    Position <i class="fas fa-sort"></i>
                                </th>
                                <th class="sortable" data-column="contacts">
                                    Contacts <i class="fas fa-sort"></i>
                                </th>
                                <th class="sortable" data-column="status">
                                    Status <i class="fas fa-sort"></i>
                                </th>
                                <th class="actions-column">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="staffTableBody">
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div class="pagination">
                    <button class="pagination-btn" id="prevBtn" disabled>
                        <i class="fas fa-chevron-left"></i>
                        Previous
                    </button>
                    
                    <div class="pagination-numbers" id="paginationNumbers">
                        <!-- Page numbers will be generated by JavaScript -->
                    </div>
                    
                    <button class="pagination-btn" id="nextBtn">
                        Next
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>


    <!-- Add Staff Modal -->
    <div class="modal" id="addStaffModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Add New Staff Member</h2>
                <button class="modal-close" id="closeModal">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form class="staff-form" id="staffForm">
                <div class="form-group">
                    <label for="staffName">Staff Name</label>
                    <input type="text" id="staffName" name="staffName" required>
                </div>
                
                <div class="form-group">
                    <label for="staffEmail">Email</label>
                    <input type="email" id="staffEmail" name="staffEmail" required>
                </div>
                
                <div class="form-group">
                    <label for="staffPhone">Phone Number</label>
                    <input type="tel" id="staffPhone" name="staffPhone" required>
                </div>
                
                <div class="form-group">
                    <label for="staffPassword">Password</label>
                    <input type="password" id="staffPassword" name="staffPassword" required>
                </div>
                
                <div class="form-group">
                    <label for="staffRole">Role</label>
                    <select id="staffRole" name="staffRole" required>
                        <option value="">Select Role</option>
                        <option value="Administrator">Administrator</option>
                        <option value="Product Manager">Product Manager</option>
                        <option value="Integration Specialist">Integration Specialist</option>
                        <option value="Content Manager">Content Manager</option>
                        <option value="Data Analyst">Data Analyst</option>
                        <option value="IT Support">IT Support</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="staffIC">IC Number</label>
                    <input type="text" id="staffIC" name="staffIC" required>
                </div>
                
                <div class="form-actions">
                    <button type="button" class="btn-cancel" id="cancelBtn">Cancel</button>
                    <button type="submit" class="btn-save">Save Staff Member</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Action Menu -->
    <div class="action-menu" id="actionMenu">
        <div class="action-item" data-action="view">
            <i class="fas fa-eye"></i>
            <span>View profile</span>
        </div>
        <div class="action-item" data-action="edit">
            <i class="fas fa-edit"></i>
            <span>Edit profile</span>
        </div>
        <div class="action-item" data-action="delete">
            <i class="fas fa-trash"></i>
            <span>Delete</span>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/staff.js"></script>
    <script src="../js/delete_staff.js"></script>
    <script src="../js/view_staff.js"></script>
</body>
</html>
