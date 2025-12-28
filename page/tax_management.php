<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Tax Management — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/tax_management.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
            require '../component/require.php';
            
            // Get user department from database
            $userDepartment = '';
            if (isset($_SESSION['user_id'])) {
                require '../config/database.php';
                $collection = $db->staff;
                $staff = $collection->findOne(['_id' => new MongoDB\BSON\ObjectId($_SESSION['user_id'])]);
                if ($staff) {
                    $userDepartment = trim($staff['staffDepartment'] ?? '');
                }
            }
            
            // Normalize department comparison (case-insensitive and trim whitespace)
            $userDepartmentNormalized = trim(strtolower($userDepartment));
            
            // Map categories to departments
            $categoryDepartments = [
                'income' => 'income tax department',
                'road' => 'road tax department',
                'land' => 'land tax department',
                'assessment' => 'assessment tax department'
            ];
            
            // Determine which categories user can access
            $isSystemAdmin = trim(strtolower($userDepartment)) === 'system administration department';
            $canAccessIncome = $isSystemAdmin || trim(strtolower($userDepartment)) === 'income tax department';
            $canAccessRoad = $isSystemAdmin || trim(strtolower($userDepartment)) === 'road tax department';
            $canAccessLand = $isSystemAdmin || trim(strtolower($userDepartment)) === 'land tax department';
            $canAccessAssessment = $isSystemAdmin || trim(strtolower($userDepartment)) === 'assessment tax department';
            
            include '../reuse/sidebarPage.php'; 
    ?>

        <!-- Main Content -->
        <div class="main-content">
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <a href="../index.php" class="breadcrumb-link">Home</a><i class="fas fa-chevron-right"></i>
                        <span>Tax Management</span>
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

            <div class="tax-container">
                <!-- Page Header -->
                <div class="page-header">
                    <h1 id="pageTitle">Tax Management</h1>
                    <p id="pageSubtitle">Manage multiple tax categories from one central dashboard</p>
                </div>

                <!-- Error Banner -->
                <div id="errorBanner" class="error-banner"></div>

                <!-- Tax Categories Dashboard (Step 2) -->
                <div id="categoriesDashboard" class="categories-dashboard">
                    <h2>Select Tax Category</h2>
                    <div class="category-cards">
                        <div class="category-card" data-category="income" onclick="selectCategory('income')">
                            <div class="category-icon">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div class="category-info">
                                <h3>Income Tax</h3>
                                <p>Individual and business income tax records</p>
                                <div class="category-stats">
                                    <span class="stat-item">
                                        <i class="fas fa-users"></i>
                                        <span id="incomeCount">0</span> Records
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="category-card" data-category="road" onclick="selectCategory('road')">
                            <div class="category-icon">
                                <i class="fas fa-car"></i>
                            </div>
                            <div class="category-info">
                                <h3>Road Tax</h3>
                                <p>Vehicle registration and road tax records</p>
                                <div class="category-stats">
                                    <span class="stat-item">
                                        <i class="fas fa-car"></i>
                                        <span id="roadCount">0</span> Vehicles
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="category-card" data-category="land" onclick="selectCategory('land')">
                            <div class="category-icon">
                                <i class="fas fa-home"></i>
                            </div>
                            <div class="category-info">
                                <h3>Land Tax</h3>
                                <p>Property ownership and land tax records</p>
                                <div class="category-stats">
                                    <span class="stat-item">
                                        <i class="fas fa-home"></i>
                                        <span id="landCount">0</span> Properties
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="category-card" data-category="assessment" onclick="selectCategory('assessment')">
                            <div class="category-icon">
                                <i class="fas fa-clipboard-check"></i>
                            </div>
                            <div class="category-info">
                                <h3>Assessment Tax</h3>
                                <p>Property assessment and valuation records</p>
                                <div class="category-stats">
                                    <span class="stat-item">
                                        <i class="fas fa-clipboard-check"></i>
                                        <span id="assessmentCount">0</span> Assessments
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Category Records View (Step 4) -->
                <div id="categoryRecords" class="category-records" style="display: none;">
                    <!-- Back Button -->
                    <div class="back-section">
                        <button class="back-button" onclick="goBackToCategories()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Categories
                        </button>
                        <div class="category-header">
                            <h2 id="selectedCategoryTitle">Category Records</h2>
                            <div class="category-summary" id="categorySummary">
                                <!-- Summary will be populated by JavaScript -->
                            </div>
                        </div>
                    </div>

                    <!-- Filters and Search -->
                    <div class="filters-section">
                        <div class="filter-group">
                            <label for="statusFilter">Status</label>
                            <select id="statusFilter" class="filter-select">
                                <option value="">All Status</option>
                                <option value="current">Current</option>
                                <option value="overdue">Overdue</option>
                                <option value="paid">Paid</option>
                                <option value="partial">Partial Payment</option>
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
                            <input type="text" id="searchInput" class="search-input" placeholder="Search taxpayer name or ID...">
                        </div>
                        <button class="apply-filters-btn" onclick="applyFilters()">
                            <i class="fas fa-filter"></i>
                            Apply Filters
                        </button>
                    </div>

                    <!-- Records Table -->
                    <div class="table-container">
                        <table class="records-table">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="selectAllRecords"></th>
                                    <th>Taxpayer ID</th>
                                    <th>Name</th>
                                    <th>Amount Due</th>
                                    <th>Payment Status</th>
                                    <th>Due Date</th>
                                    <th>Compliance</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="recordsTableBody">
                                <!-- Records will be populated by JavaScript -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="pagination">
                        <button class="page-btn" id="prevPage" onclick="changePage(-1)">
                            <i class="fas fa-chevron-left"></i>
                        </button>
                        <div class="page-numbers" id="pageNumbers">
                            <!-- Page numbers will be generated by JavaScript -->
                        </div>
                        <button class="page-btn" id="nextPage" onclick="changePage(1)">
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </div>
                </div>

                <!-- No Records Message (A1 Alternative Flow) -->
                <div id="noRecordsMessage" class="no-records" style="display: none;">
                    <div class="no-records-content">
                        <i class="fas fa-inbox"></i>
                        <h3>No Records Found</h3>
                        <p id="noRecordsText">No records exist for the selected category.</p>
                        <button class="back-button" onclick="goBackToCategories()">
                            <i class="fas fa-arrow-left"></i>
                            Back to Categories
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/tax_management.js"></script>
</body>
</html>
