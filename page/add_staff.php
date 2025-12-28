<?php require 'restrict.php'; ?>
<?php
require '../config/database.php'; 

if ($_SERVER['REQUEST_METHOD'] === 'POST') {  
    try {
        $collection = $db->staff;

        $staffName       = trim($_POST['staffName'] ?? '');
        $staffIC         = trim($_POST['staffIC'] ?? '');
        $staffEmail      = trim($_POST['staffEmail'] ?? '');
        $staffPhone      = trim($_POST['staffPhone'] ?? '');
        $staffRole       = trim($_POST['staffRole'] ?? '');
        $staffDepartment = trim($_POST['staffDepartment'] ?? '');
        $staffPassword   = $_POST['staffPassword'] ?? '';
        $confirmPassword = $_POST['confirmPassword'] ?? '';
        $staffAddress    = trim($_POST['staffAddress'] ?? '');
        $staffJoinDate   = date('Y-m-d');
        $staffStatus     = $_POST['staffStatus'] ?? 'Active';

        // === Basic Validation ===
           if (!preg_match("/^[A-Za-z\s\/\-\'\.]+$/", $staffName)) {
            throw new Exception("Invalid staff name format. Allowed: letters, spaces, forward slashes (A/L, A/P), hyphens, apostrophes, and periods.");
        }

        // === Malaysian IC (MyKad) Validation ===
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
        $genderDigit = substr($staffIC, 11, 1); // Last digit indicates gender
        
        // Validate date of birth (first 6 digits)
        // Year: 00-99 (1900-2099, but we'll accept any valid date)
        $fullYear = ($year < 30) ? (2000 + $year) : (1900 + $year); // 00-29 = 2000-2029, 30-99 = 1930-1999
        
        if (!checkdate((int)$month, (int)$day, $fullYear)) {
            throw new Exception("Invalid date in IC number. Please check the first 6 digits (YYMMDD).");
        }
        
       
        $placeCode = (int)$placeOfBirth;
        if ($placeCode < 1 || $placeCode > 59) {
            throw new Exception("Invalid place of birth code in IC number. Must be between 01-59.");
        }
        
        // IC is already normalized (without hyphens) above for consistent storage
        
        // Check for duplicate IC
        if ($collection->findOne(['staffIC' => $staffIC])) {
            throw new Exception("This IC number already exists in the system.");
        }

        if (!filter_var($staffEmail, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email address format.");
        }
        if ($collection->findOne(['staffEmail' => strtolower($staffEmail)])) {
            throw new Exception("This email is already registered.");
        }

        // --- Phone Validation ---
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
        if ($collection->findOne(['staffPhone' => $staffPhone])) {
            throw new Exception("This phone number already exists.");
        }

        // --- Password Validation ---
        if ($staffPassword !== $confirmPassword) {
            throw new Exception("Passwords do not match.");
        }
        if (strlen($staffPassword) < 6) {
            throw new Exception("Password must be at least 6 characters long.");
        }

        // --- Allowed Status ---
        $allowedStatuses = ["Active", "Pending", "Inactive", "Suspended", "Terminated", "On Leave"];
        if (!in_array($staffStatus, $allowedStatuses)) {
            throw new Exception("Invalid staff status.");
        }

        // ✅ Generate Staff ID Automatically
        function generateStaffID($db, $department) {
            $deptCodes = [
                'System Administration Department' => 'SYS',
                'Executive Management Department' => 'DIR',
                'Income Tax Department' => 'INC',
                'Road Tax Department' => 'RDX',
                'Land Tax Department' => 'LND',
                'Assessment Tax Department' => 'ASM',
                'Finance & Payment Department' => 'FIN',
                'Customer Support Department' => 'SUP',
                'Compliance & Audit Department' => 'AUD',
                'Data Analytics & Reporting Department' => 'DAT',
                'Local Council Department' => 'LCD',
                'Land Management Department' => 'LMD'
            ];

            $prefix = $deptCodes[$department] ?? 'GEN'; 
            $year = date('y'); // last two digits of year

            // Find latest staffID in same department & year
            $collection = $db->staff;
            $latest = $collection->findOne(
                ['staffID' => ['$regex' => "^$prefix-$year-"]],
                ['sort' => ['staffID' => -1]]
            );

            $nextSeq = 1;
            if ($latest && isset($latest['staffID'])) {
                $parts = explode('-', $latest['staffID']);
                if (isset($parts[2])) {
                    $nextSeq = intval($parts[2]) + 1;
                }
            }

            return sprintf("%s-%s-%03d", $prefix, $year, $nextSeq);
        }

        $staffID = generateStaffID($db, $staffDepartment);

        // --- Insert Staff Record ---
        $hashedPassword = password_hash($staffPassword, PASSWORD_BCRYPT);
        $insertData = [
            'staffID'        => $staffID,
            'staffName'      => $staffName,
            'staffIC'        => $staffIC,
            'staffEmail'     => strtolower($staffEmail),
            'staffPhone'     => $staffPhone,
            'staffRole'      => $staffRole,
            'staffDepartment'=> $staffDepartment,
            'staffPassword'  => $hashedPassword,
            'staffAddress'   => $staffAddress,
            'staffJoinDate'  => $staffJoinDate,
            'staffStatus'    => $staffStatus,
            'createdAt'      => date('Y-m-d H:i:s')
        ];

        $result = $collection->insertOne($insertData);

        if ($result->getInsertedCount() > 0) {
            echo "<script>alert('✅ Staff member added successfully!\\nGenerated Staff ID: {$staffID}'); window.location.href='staff.php';</script>";
        } else {
            throw new Exception("Insert failed. Please try again.");
        }

    } catch (Exception $e) {
        echo "<script>alert('⚠️ Error: " . addslashes($e->getMessage()) . "'); window.history.back();</script>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Staff - Blockchain Tax Collector</title>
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
                    <h1>Add New Staff Member</h1>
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

            <div class="add-staff-content">
                <div class="add-staff-container">
                    <div class="form-header">
                        <h2>Staff Information</h2>
                        <p>Please fill in all the required information to add a new staff member.</p>
                    </div>

                    <form class="staff-form-full" id="staffForm" action="add_staff.php" method="POST">

                        <!-- Personal Information -->
                        <div class="form-section">
                            <h3>Personal Information</h3>
                            <div class="form-row">
                                
                                <div class="form-group">
                                    <label for="staffName">Full Name <span class="required">*</span></label>
                                    <input type="text" id="staffName" name="staffName" 
                                           required pattern="[A-Za-z\s\/\-\'\.]+" 
                                           placeholder="Enter full name">
                                </div>
                                <div class="form-group">
                                    <label for="staffIC">IC Number (MyKad) <span class="required">*</span></label>
                                    <input type="text" id="staffIC" name="staffIC" 
                                           required 
                                           pattern="\d{6}-?\d{2}-?\d{4}|\d{12}"
                                           maxlength="14"
                                           placeholder="010203-12-3456 or 010203123456"
                                           oninput="formatMalaysianIC(this)">
                                    <!-- <small style="color: #666; display: block; margin-top: 5px;">
                                        Format: YYMMDD-PB-G### (e.g., 010203-12-3456) or 12 digits without hyphens
                                    </small> -->
                                </div>
                            </div>
                        </div>

                        <!-- Contact Information -->
                        <div class="form-section">
                            <h3>Contact Information</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffEmail">Email Address <span class="required">*</span></label>
                                    <input type="email" id="staffEmail" name="staffEmail" 
                                           required placeholder="Enter email address">
                                </div>
                                <div class="form-group">
                                    <label for="staffPhone">Phone Number <span class="required">*</span></label>
                                    <input type="tel" id="staffPhone" name="staffPhone"
                                            required
                                            pattern="0\d{1,2}-?\d{3,4}-?\d{4}"
                                            title="Valid formats: 03-1234-5678, 0312345678, 012-3456-789, or 0123456789"
                                            placeholder="03-1234-5678 or 012-3456-789">
                                    </div>

                            </div>
                        </div>

                        <!-- Work Information -->
                        <div class="form-section">
                            <h3>Work Information</h3>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffDepartment">Department <span class="required">*</span></label>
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
                                    <label for="staffRole">Role / Position <span class="required">*</span></label>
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

                        <!-- Account Information -->
                        <div class="form-section">
                            <h3>Account Information</h3>
                            <p class="password-hint">
                                💡 <strong>Password Tips:</strong> Use a unique passphrase at least 
                                <strong>8 characters</strong> long with a mix of 
                                <strong>uppercase</strong>, <strong>lowercase</strong>, 
                                <strong>numbers</strong>, and <strong>symbols</strong>.
                            </p>

                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffPassword">Password <span class="required">*</span></label>
                                    <input type="password" id="staffPassword" name="staffPassword" 
                                        required minlength="8" 
                                        placeholder="Enter password (min 8 characters)">
                                    <i class="fa-solid fa-eye toggle-password"></i>
                                </div>

                                <div class="form-group">
                                    <label for="confirmPassword">Confirm Password <span class="required">*</span></label>
                                    <input type="password" id="confirmPassword" name="confirmPassword" 
                                        required minlength="8"
                                        placeholder="Confirm password">
                                    <i class="fa-solid fa-eye toggle-password"></i>
                                </div>
                            </div>
                        </div>

                        <!-- Additional Information -->
                        <div class="form-section">
                            <h3>Additional Information</h3>
                            <div class="form-group">
                                <label for="staffAddress">Address</label>
                                <textarea id="staffAddress" name="staffAddress" rows="3" placeholder="Enter full address"></textarea>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="staffStatus">Status</label>
                                    <select id="staffStatus" name="staffStatus">
                                        <option value="Active">Active</option>
                                        <option value="Pending">Pending</option>
                                        <option value="Inactive">Inactive</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="form-actions">
                            <button type="button" class="btn-cancel" onclick="history.back()">
                                <i class="fas fa-arrow-left"></i> Cancel
                            </button>
                            <button type="reset" class="btn-reset">
                                <i class="fas fa-undo"></i> Reset
                            </button>
                            <button type="submit" class="btn-save">
                                <i class="fas fa-save"></i> Add Staff Member
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script src="../js/add_staff.js"></script>
    <script src="../js/script.js"></script>
   
</body>
</html>