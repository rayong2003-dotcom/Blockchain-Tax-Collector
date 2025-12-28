<?php require '../component/require.php'; ?>
<?php
require_once __DIR__ . '/../vendor/autoload.php';
require '../config/database.php';
use MongoDB\BSON\ObjectId;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!isset($db)) {
            throw new Exception("Database connection not found. Check database.php");
        }

        $collection = $db->staff;

        // --- Get form data ---
        $staffId         = $_POST['staffId'] ?? null;
        $staffName       = trim($_POST['staffName'] ?? '');
        $staffIC         = trim($_POST['staffIC'] ?? '');
        $staffEmail      = trim($_POST['staffEmail'] ?? '');
        $staffPhone      = trim($_POST['staffPhone'] ?? '');
        $staffRole       = trim($_POST['staffRole'] ?? '');
        $staffDepartment = trim($_POST['staffDepartment'] ?? '');
        $staffPassword   = $_POST['staffPassword'] ?? '';
        $confirmPassword = $_POST['confirmPassword'] ?? '';
        $staffAddress    = trim($_POST['staffAddress'] ?? '');
        $staffStatus     = $_POST['staffStatus'] ?? 'Active';

        // ✅ Validate staff ID
        if (empty($staffId)) {
            throw new Exception("Missing staff ID for update.");
        }

        // --- Basic validations ---
        if (!empty($staffName) && !preg_match("/^[A-Za-z\s]+$/", $staffName)) {
            throw new Exception("Invalid staff name. Only letters and spaces allowed.");
        }

        // === Malaysian IC (MyKad) Validation ===
        if (!empty($staffIC)) {
            // Remove hyphens if present (accepts both YYMMDD-PB-G### and YYMMDDPBG###)
            $staffIC = preg_replace('/[-\s]/', '', $staffIC);
            
            // Check if it's exactly 12 digits
            if (!preg_match('/^\d{12}$/', $staffIC)) {
                throw new Exception("Invalid IC format. Must be 12 digits (e.g., 010203-12-3456 or 010203123456).");
            }
            
            // Extract components: YYMMDD-PB-G###
            $year = substr($staffIC, 0, 2);
            $month = substr($staffIC, 2, 2);
            $day = substr($staffIC, 4, 2);
            $placeOfBirth = substr($staffIC, 6, 2);
            
            // Validate date of birth (first 6 digits)
            $fullYear = ($year < 30) ? (2000 + $year) : (1900 + $year);
            
            if (!checkdate((int)$month, (int)$day, $fullYear)) {
                throw new Exception("Invalid date in IC number. Please check the first 6 digits (YYMMDD).");
            }
            
            // Validate place of birth code (Malaysian states: 01-59)
            $placeCode = (int)$placeOfBirth;
            if ($placeCode < 1 || $placeCode > 59) {
                throw new Exception("Invalid place of birth code in IC number. Must be between 01-59.");
            }
            
            // Check for duplicate IC (ignore same user)
            $existingIC = $collection->findOne([
                'staffIC' => $staffIC,
                '_id' => ['$ne' => new ObjectId($staffId)]
            ]);
            if ($existingIC) {
                throw new Exception("This IC number already exists in the system.");
            }
        }

        if (!empty($staffEmail) && !filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email address format.");
        }

        // --- Check for duplicate email (ignore same user) ---
        $existing = $collection->findOne([
            'staffEmail' => strtolower($staffEmail),
            '_id' => ['$ne' => new ObjectId($staffId)]
        ]);
        if ($existing) {
            throw new Exception("This email is already registered by another staff member.");
        }

        // --- Validate & format phone number ---
        $digitsOnly = preg_replace('/\D/', '', $staffPhone);
        if (strpos($digitsOnly, '03') === 0 && strlen($digitsOnly) >= 10) {
            $staffPhone = preg_replace('/(\d{2})(\d{4})(\d{4})/', '$1-$2-$3', $digitsOnly);
        } elseif (strpos($digitsOnly, '01') === 0) {
            if (strlen($digitsOnly) === 10) {
                $staffPhone = preg_replace('/(\d{3})(\d{3})(\d{4})/', '$1-$2-$3', $digitsOnly);
            } elseif (strlen($digitsOnly) === 11) {
                $staffPhone = preg_replace('/(\d{3})(\d{4})(\d{4})/', '$1-$2-$3', $digitsOnly);
            }
        }

        $phonePattern = "/^0\d{1,2}-?\d{3,4}-?\d{4}$/";
        if (!preg_match($phonePattern, $staffPhone)) {
            throw new Exception("Invalid phone format. Use 03-1234-5678 or 012-3456-789.");
        }

        // --- Ensure unique phone (ignore self) ---
        $existingPhone = $collection->findOne([
            'staffPhone' => $staffPhone,
            '_id' => ['$ne' => new ObjectId($staffId)]
        ]);
        if ($existingPhone) {
            throw new Exception("This phone number already exists.");
        }

        // --- Password validation ---
        if (!empty($staffPassword) || !empty($confirmPassword)) {
            if ($staffPassword !== $confirmPassword) {
                throw new Exception("Passwords do not match.");
            }

            if (strlen($staffPassword) < 8) {
                throw new Exception("Password must be at least 8 characters long and contain upper/lowercase letters, numbers, and symbols.");
            }
        }

        // --- Prepare update data ---
        $updateData = [
            'staffName'       => $staffName,
            'staffIC'         => $staffIC,
            'staffEmail'      => strtolower($staffEmail),
            'staffPhone'      => $staffPhone,
            'staffRole'       => $staffRole,
            'staffDepartment' => $staffDepartment,
            'staffAddress'    => $staffAddress,
            'staffStatus'     => $staffStatus,
            'updatedAt'       => date('Y-m-d H:i:s')
        ];

        if (!empty($staffPassword)) {
            $updateData['staffPassword'] = password_hash($staffPassword, PASSWORD_BCRYPT);
        }

        // --- Perform the update ---
        $result = $collection->updateOne(
            ['_id' => new ObjectId($staffId)],
            ['$set' => $updateData]
        );

        if ($result->getModifiedCount() > 0) {
            echo json_encode([
                'success' => true,
                'message' => 'Staff updated successfully!'
            ]);
            exit; // 🛑 stop PHP here
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'No changes were made or staff not found.'
            ]);
            exit; // 🛑 stop PHP here
        }

    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
        exit; // 🛑 stop PHP here too
    }

}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Staff - Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/add_staff.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
            <!-- Header -->
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle" onclick="history.back()">
                        <i class="fas fa-arrow-left"></i>
                    </button>
                    <h1>Edit Staff Member</h1>
                </div>
                
                <div class="header-right">
                    <div class="user-profile" id="userProfile">
                        <img src="https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=40&h=40&fit=crop&crop=face" alt="User" class="profile-img">
                        <i class="fas fa-chevron-down"></i>
                        <div class="user-dropdown" id="userDropdown">
                            <div class="dropdown-item">
                                <i class="fas fa-user"></i>
                                <span>Profile</span>
                            </div>
                            <div class="dropdown-item">
                                <i class="fas fa-cog"></i>
                                <span>Settings</span>
                            </div>
                            <div class="dropdown-divider"></div>
                            <div class="dropdown-item logout-item" id="logoutBtn">
                                <i class="fas fa-sign-out-alt"></i>
                                <span>Logout</span>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Edit Staff Content -->
            <div class="add-staff-content">
                <div class="add-staff-container">
                    <div class="form-header">
                        <h2>Edit Staff Information</h2>
                        <p>Update the staff member's information below.</p>
                    </div>
                    
                    <form class="staff-form-full" id="editStaffForm" action="edit_staff.php" method="POST">
                        <input type="hidden" id="staffId" name="staffId">
                        
                        <div class="form-section">
                            <h3>Personal Information</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffID">Staff ID</label>
                                    <input type="text" id="staffID" name="staffID" readonly
                                            style="background-color:#f8f9fa; color:#6c757d; cursor:not-allowed;">
                                </div>

                                <div class="form-group">
                                    <label for="staffName">Full Name <span class="required">*</span></label>
                                    <input type="text" id="staffName" name="staffName" required placeholder="Enter full name">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffIC">IC Number <span class="required">*</span></label>
                                    <input type="text" id="staffIC" name="staffIC" required placeholder="Enter IC number">
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h3>Contact Information</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffEmail">Email Address <span class="required">*</span></label>
                                    <input type="email" id="staffEmail" name="staffEmail" required placeholder="Enter email address">
                                </div>
                                <div class="form-group">
                                    <label for="staffPhone">Phone Number <span class="required">*</span></label>
                                    <input type="tel" id="staffPhone" name="staffPhone" required placeholder="Enter phone number">
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h3>Work Information</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffDepartment">Department</label>
                                    <select id="staffDepartment" name="staffDepartment" required>
                                        <option value="">Select Department</option>
                                        <option value="System Administration Department">System Administration Department</option>
                                        <option value="Income Tax Department">Income Tax Department</option>
                                        <option value="Road Tax Department">Road Tax Department</option>
                                        <option value="Land Tax Department">Land Tax Department</option>
                                        <option value="Assessment Tax Department">Assessment Tax Department</option>
                                        <option value="Finance & Payment Department">Finance & Payment Department</option>
                                        <option value="Customer Support Department">Customer Support Department</option>
                                        <option value="Data Analytics & Reporting Department">Data Analytics & Reporting Department</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="staffRole">Role/Position <span class="required">*</span></label>
                                    <select id="staffRole" name="staffRole" required>
                                        <option value="">Select Role</option>
                                        <option value="System Administrator">System Administrator</option>
                                        <option value="IT Technician">IT Technician </option>
                                        <option value="Director">Director</option>
                                        <option value="Tax Officer">Tax Officer</option>
                                        <option value="Finance Officer">Finance Officer</option>
                                        <option value="Auditor">Auditor</option>
                                        <option value="Report Analyst">Report Analyst</option>
                                        <option value="Assessment Officer">Assessment Officer</option>
                                        <option value="Support Staff ">Support Staff </option>
                                        <option value="Data Analyst">Data Analyst</option>
                                        <option value="Local Council Officer">Local Council Officer</option>
                                        <option value="Land Office Clerk">Land Office Clerk</option>
                                    </select>
                                </div>
                                
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h3>Account Information</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffPassword">New Password</label>
                                    <input type="password" id="staffPassword" name="staffPassword" placeholder="Leave blank to keep current password">
                                    <i class="fa-solid fa-eye toggle-password"></i>
                                </div>
                                <div class="form-group">
                                    <label for="confirmPassword">Confirm New Password</label>
                                    <input type="password" id="confirmPassword" name="confirmPassword" placeholder="Confirm new password">
                                    <i class="fa-solid fa-eye toggle-password"></i>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-section">
                            <h3>Additional Information</h3>
                            <div class="form-group">
                                <label for="staffAddress">Address</label>
                                <textarea id="staffAddress" name="staffAddress" rows="3" placeholder="Enter full address"></textarea>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffJoinDate">Join Date</label>
                                    <input type="date" id="staffJoinDate" name="staffJoinDate">
                                </div>
                                <div class="form-group">
                                    <label for="staffStatus">Status</label>
                                    <select id="staffStatus" name="staffStatus">
                                        <option value="Active">Active</option>
                                        <option value="Inactive">Inactive</option>
                                        <option value="On Leave">On Leave</option>
                                        <option value="Training">Training</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" class="btn-cancel" onclick="history.back()">
                                <i class="fas fa-arrow-left"></i>
                                Cancel
                            </button>
                            <button type="button" class="btn-reset" onclick="resetForm()">
                                <i class="fas fa-undo"></i>
                                Reset
                            </button>
                            <button type="submit" class="btn-save">
                                <i class="fas fa-save"></i>
                                Update Staff Member
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/edit_staff.js"></script>
</body>
</html>
