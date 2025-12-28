<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Edit Profile — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/profile.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
            <header class="header">
                <div class="header-left">
                    <button class="menu-toggle"><i class="fas fa-bars"></i></button>
                    <div class="breadcrumb">
                        <span>Home</span><i class="fas fa-chevron-right"></i><span>Account Settings</span><i class="fas fa-chevron-right"></i><span>Edit Profile</span>
                    </div>
                </div>
                <div class="header-right">
                    <div class="notification-bell"><i class="fas fa-bell"></i><span class="notification-badge">5</span></div>
                    <div class="user-profile" id="userProfile">
                        <img id="headerProfileAvatar" class="user-avatar" alt="Profile Picture" />
                        <i class="fas fa-chevron-down dropdown-icon"></i>
                        <div class="user-dropdown" id="userDropdown">
                            <div class="dropdown-item">
                                <i class="fas fa-user"></i>
                                <span>Profile</span>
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

            <!-- Edit Profile Content -->
            <div class="account-settings-container">
                <div class="settings-content" style="max-width: 800px; margin: 0 auto;">
                    <div class="profile-card">
                        <div class="card-header">
                            <h3 class="card-title">Edit Profile</h3>
                            <a href="profile.php" class="edit-btn" style="text-decoration: none;">
                                <i class="fas fa-arrow-left"></i> Back to Profile
                            </a>
                        </div>

                        <form id="editProfileForm" class="edit-profile-form">
                            <!-- Personal Information -->
                            <div class="form-section">
                                <h4 class="section-title"><i class="fas fa-user"></i> Personal Information</h4>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="staffName">Full Name <span class="required">*</span></label>
                                        <input type="text" id="staffName" name="staffName" required>
                                        <span class="field-error" id="staffName_error"></span>
                                    </div>
                                </div>

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="staffEmail">Email Address <span class="required">*</span></label>
                                        <input type="email" id="staffEmail" name="staffEmail" required>
                                        <span class="field-error" id="staffEmail_error"></span>
                                    </div>
                                    <div class="form-group">
                                        <label for="staffPhone">Phone Number <span class="required">*</span></label>
                                        <input type="tel" id="staffPhone" name="staffPhone" placeholder="e.g., 03-1234-5678" required>
                                        <span class="field-error" id="staffPhone_error"></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Address Information -->
                            <div class="form-section">
                                <h4 class="section-title"><i class="fas fa-map-marker-alt"></i> Address Information</h4>
                                
                                <div class="form-row">
                                    <div class="form-group full-width">
                                        <label for="staffAddress">Address</label>
                                        <textarea id="staffAddress" name="staffAddress" rows="3" placeholder="Enter your full address"></textarea>
                                        <span class="field-error" id="staffAddress_error"></span>
                                    </div>
                                </div>

                            </div>

                            <!-- Form Actions -->
                            <div class="form-actions">
                                <button type="button" class="btn-cancel" onclick="window.location.href='profile.php'">
                                    <i class="fas fa-times"></i> Cancel
                                </button>
                                <button type="submit" class="btn-save">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/profile.js"></script>
</body>
</html>

