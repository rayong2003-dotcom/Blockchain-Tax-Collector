<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Income Tax — Blockchain Tax Collector</title>
    <link rel="stylesheet" href="../css/styles.css" />
    <link rel="stylesheet" href="../css/profile.css" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet"/>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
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
                    <button class="menu-toggle">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="breadcrumb">
                        <span>Home</span>
                        <i class="fas fa-chevron-right"></i>
                        <span>Profile</span>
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

            <!-- Account Settings Content -->
            <div class="account-settings-container">
                <!-- Left Navigation Sidebar -->
                <div class="settings-sidebar">
                    <h2 class="settings-title">Account Settings</h2>
                    <nav class="settings-nav">
                        <a href="#" class="nav-item active" data-section="profile">
                            <i class="fas fa-user"></i>
                            <span>My Profile</span>
                        </a>
                        <a href="#" class="nav-item" data-section="security">
                            <i class="fas fa-shield-alt"></i>
                            <span>Security</span>
                        </a>
                        <a href="#" class="nav-item" data-section="teams">
                            <i class="fas fa-users"></i>
                            <span>Teams</span>
                        </a>
                        <a href="#" class="nav-item" data-section="notifications">
                            <i class="fas fa-bell"></i>
                            <span>Notifications</span>
                        </a>
                    </nav>
                </div>

                <!-- Main Content Area -->
                <div class="settings-content">
                    <!-- My Profile Section -->
                    <div class="settings-section active" id="profile-section">
                        <!-- Profile Summary -->
                        <div class="profile-card">
                            <div class="profile-summary">
                                <div class="profile-avatar-container">
                                    <div class="profile-avatar">
                                        <img id="profileAvatar" alt="Profile Picture" />
                                        <div class="avatar-overlay">
                                            <label for="profileImageUpload" class="avatar-upload-btn" title="Change Profile Picture">
                                                <i class="fas fa-camera"></i>
                                            </label>
                                            <input type="file" id="profileImageUpload" accept="image/*" style="display: none;">
                                        </div>
                                    </div>
                                </div>
                                <div class="profile-info">
                                    <h3 class="profile-name" id="profileName">Loading...</h3>
                                    <p class="profile-role" id="profileRole">Loading...</p>
                                    <p class="profile-location" id="profileLocation"><i class="fas fa-map-marker-alt"></i> Loading...</p>
                                </div>
                                <button class="edit-btn" onclick="editProfileSummary()">
                                    <i class="fas fa-pencil-alt"></i> Edit
                                </button>
                            </div>
                        </div>

                        <!-- Personal Information -->
                        <div class="profile-card">
                            <div class="card-header">
                                <h3 class="card-title">Personal Information</h3>
                                <button class="edit-btn" onclick="editPersonalInfo()">
                                    <i class="fas fa-pencil-alt"></i> Edit
                                </button>
                            </div>
                            <div class="card-content">
                                <div class="info-grid">
                                    <div class="info-item">
                                        <label>First Name</label>
                                        <p class="info-value" id="firstName">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>Last Name</label>
                                        <p class="info-value" id="lastName">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>Email address</label>
                                        <p class="info-value" id="emailAddress">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>Phone</label>
                                        <p class="info-value" id="phoneNumber">Loading...</p>
                                    </div>
                                    <div class="info-item full-width">
                                        <label>Bio</label>
                                        <p class="info-value" id="bio">Loading...</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Address -->
                        <div class="profile-card">
                            <div class="card-header">
                                <h3 class="card-title">Address</h3>
                                <button class="edit-btn" onclick="editAddress()">
                                    <i class="fas fa-pencil-alt"></i> Edit
                                </button>
                            </div>
                            <div class="card-content">
                                <div class="info-grid">
                                    <div class="info-item full-width">
                                        <label>Address</label>
                                        <p class="info-value" id="fullAddress">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>IC Number</label>
                                        <p class="info-value" id="icNumber">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>Department</label>
                                        <p class="info-value" id="department">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>Staff ID</label>
                                        <p class="info-value" id="staffID">Loading...</p>
                                    </div>
                                    <div class="info-item">
                                        <label>Join Date</label>
                                        <p class="info-value" id="joinDate">Loading...</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="settings-section" id="security-section">
                        <div class="profile-card">
                            <div class="card-header">
                                <h3 class="card-title">Security Settings</h3>
                            </div>
                            <div class="card-content">
                                <form id="changePasswordForm" class="password-change-form">
                                    <div class="form-section">
                                        <h4 class="section-title"><i class="fas fa-lock"></i> Change Password</h4>
                                        
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="oldPassword">Current Password <span class="required">*</span></label>
                                                <input type="password" id="oldPassword" name="oldPassword" required>
                                                <i class="fa-solid fa-eye toggle-password" data-target="oldPassword"></i>
                                                <span class="field-error" id="oldPassword_error"></span>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="newPassword">New Password <span class="required">*</span></label>
                                                <input type="password" id="newPassword" name="newPassword" required>
                                                <i class="fa-solid fa-eye toggle-password" data-target="newPassword"></i>
                                                <small class="form-hint">Must be at least 8 characters long</small>
                                                <span class="field-error" id="newPassword_error"></span>
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="confirmPassword">Confirm New Password <span class="required">*</span></label>
                                                <input type="password" id="confirmPassword" name="confirmPassword" required>
                                                <i class="fa-solid fa-eye toggle-password" data-target="confirmPassword"></i>
                                                <span class="field-error" id="confirmPassword_error"></span>
                                            </div>
                                        </div>

                                        <div class="form-actions">
                                            <button type="submit" class="btn-save">
                                                <i class="fas fa-save"></i> Change Password
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="settings-section" id="teams-section">
                        <div class="profile-card">
                            <h3 class="card-title">Teams</h3>
                            <p>Teams content will go here.</p>
                        </div>
                    </div>

                    <div class="settings-section" id="team-member-section">
                        <div class="profile-card">
                            <h3 class="card-title">Team Member</h3>
                            <p>Team member content will go here.</p>
                        </div>
                    </div>

                    <!-- <div class="settings-section" id="notifications-section">
                        <div class="profile-card">
                            <h3 class="card-title">Notifications</h3>
                            <p>Notifications settings content will go here.</p>
                        </div>
                    </div> -->
                </div>
            </div>
        </div>
    </div>

    <script src="../js/script.js"></script>
    <script src="../js/profile.js"></script>
</body>
</html>

