<?php
// Ensure this file is only included in admin pages
if (!defined('ADMIN_PAGE')) {
    define('ADMIN_PAGE', true);
}

// Get current page for active navigation
$current_page = basename($_SERVER['PHP_SELF'], '.php');
?>

<!-- Load Responsive CSS -->
<link href="../assets/css/responsive-fixes.css" rel="stylesheet">

<!-- Load Bootstrap CSS and JavaScript -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Load Admin Header JavaScript -->
<script src="js/admin-header.js" defer></script>

<!-- Executive Sidebar Navigation -->
<div class="executive-sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="brand-container">
            <div class="brand-icon">
                <i class="fas fa-crown"></i>
            </div>
            <div class="brand-text">
                <span class="brand-name">EVITA</span>
                <span class="brand-tagline">EXECUTIVE</span>
            </div>
        </div>
        <button class="sidebar-toggle" id="sidebarToggle">
            <i class="fas fa-bars"></i>
        </button>
    </div>

    <div class="sidebar-user">
        <div class="user-avatar">
            <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
            <div class="avatar-fallback">
                <i class="fas fa-user-tie"></i>
            </div>
        </div>
        <div class="user-info">
            <h4 class="user-name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></h4>
            <p class="user-role">Executive Administrator</p>
            <div class="user-status">
                <span class="status-indicator"></span>
                <span class="status-text">Online</span>
            </div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">
            <h6 class="nav-section-title">OVERVIEW</h6>
            <ul class="nav-menu">
                <li class="nav-item <?php echo $current_page === 'dashboard' ? 'active' : ''; ?>">
                    <a href="dashboard.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <span class="nav-text">Dashboard</span>
                        <?php if ($current_page === 'dashboard'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page === 'analytics' ? 'active' : ''; ?>">
                    <a href="analytics.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <span class="nav-text">Analytics</span>
                        <?php if ($current_page === 'analytics'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </div>

        <div class="nav-section">
            <h6 class="nav-section-title">OPERATIONS</h6>
            <ul class="nav-menu">
                <li class="nav-item <?php echo $current_page === 'bookings' ? 'active' : ''; ?>">
                    <a href="bookings.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <span class="nav-text">Reservations</span>
                        <?php
                        $pending_bookings = fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'pending'")['count'];
                        if ($pending_bookings > 0):
                        ?>
                            <span class="nav-badge"><?php echo $pending_bookings; ?></span>
                        <?php endif; ?>
                        <?php if ($current_page === 'bookings'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page === 'rooms' ? 'active' : ''; ?>">
                    <a href="rooms.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-bed"></i>
                        </div>
                        <span class="nav-text">Accommodations</span>
                        <?php if ($current_page === 'rooms'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page === 'guests' ? 'active' : ''; ?>">
                    <a href="guests.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <span class="nav-text">Guest Relations</span>
                        <?php if ($current_page === 'guests'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </div>

        <div class="nav-section">
            <h6 class="nav-section-title">BUSINESS</h6>
            <ul class="nav-menu">
                <li class="nav-item <?php echo $current_page === 'revenue' ? 'active' : ''; ?>">
                    <a href="revenue.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-brain"></i>
                        </div>
                        <span class="nav-text">Revenue AI</span>
                        <?php if ($current_page === 'revenue'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page === 'reports' ? 'active' : ''; ?>">
                    <a href="reports.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-file-contract"></i>
                        </div>
                        <span class="nav-text">Intelligence Reports</span>
                        <?php if ($current_page === 'reports'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item <?php echo $current_page === 'settings' ? 'active' : ''; ?>">
                    <a href="settings.php" class="nav-link">
                        <div class="nav-icon">
                            <i class="fas fa-cog"></i>
                        </div>
                        <span class="nav-text">Settings</span>
                        <?php if ($current_page === 'settings'): ?>
                            <div class="nav-indicator"></div>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <div class="sidebar-footer">
        <div class="quick-actions">
            <a href="../index.php" class="quick-action" title="View Website">
                <i class="fas fa-external-link-alt"></i>
            </a>
            <a href="../auth/logout.php" class="quick-action logout" title="Sign Out">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        </div>
    </div>
</div>

<!-- Executive Top Bar -->
<div class="executive-topbar">
    <div class="topbar-left">
        <button class="mobile-sidebar-toggle" id="mobileSidebarToggle">
            <i class="fas fa-bars"></i>
        </button>
        <div class="page-title">
            <h1><?php echo $page_title ?? 'Admin Panel'; ?></h1>
            <p><?php echo $page_subtitle ?? 'Luxury hotel management system'; ?></p>
        </div>
    </div>

    <div class="topbar-right">
        <div class="topbar-actions">
            <div class="action-item">
                <button class="action-btn" id="quickSettingsBtn" title="Quick Settings" data-bs-toggle="dropdown">
                    <i class="fas fa-cog"></i>
                </button>
                <div class="dropdown-menu settings-dropdown" id="settingsDropdown">
                    <div class="dropdown-header">
                        <h6>Quick Settings</h6>
                    </div>
                    <div class="dropdown-body" id="settingsList">
                        <div class="setting-item">
                            <div class="setting-info">
                                <span class="setting-label">Maintenance Mode</span>
                                <small class="setting-description">Temporarily disable bookings</small>
                            </div>
                            <div class="setting-control">
                                <label class="toggle-switch">
                                    <input type="checkbox" id="maintenanceMode">
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <div class="setting-item">
                            <div class="setting-info">
                                <span class="setting-label">Auto-confirm Bookings</span>
                                <small class="setting-description">Automatically confirm new reservations</small>
                            </div>
                            <div class="setting-control">
                                <label class="toggle-switch">
                                    <input type="checkbox" id="autoConfirmBookings">
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        <div class="setting-item">
                            <div class="setting-info">
                                <span class="setting-label">Email Notifications</span>
                                <small class="setting-description">Send email alerts for new bookings</small>
                            </div>
                            <div class="setting-control">
                                <label class="toggle-switch">
                                    <input type="checkbox" id="emailNotifications">
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="dropdown-footer">
                        <a href="settings.php" class="view-all-link">Advanced settings</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Menu Container -->
        <div class="user-menu-container">
            <!-- User Menu Trigger -->
            <div class="user-menu">
                <div class="user-avatar-small">
                    <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                    <div class="avatar-fallback-small">
                        <i class="fas fa-user-tie"></i>
                    </div>
                </div>
                <div class="user-details">
                    <span class="user-name"><?php echo $_SESSION['first_name']; ?></span>
                    <span class="user-role">Administrator</span>
                </div>
                <i class="fas fa-chevron-down dropdown-arrow"></i>
            </div>

            <!-- User Dropdown -->
            <div class="user-dropdown">
                <div class="dropdown-header">
                    <div class="dropdown-user-info">
                        <div class="dropdown-avatar">
                            <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                            <div class="dropdown-avatar-fallback">
                                <i class="fas fa-user-tie"></i>
                            </div>
                        </div>
                        <div class="dropdown-user-details">
                            <h4><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></h4>
                            <p><?php echo $_SESSION['email']; ?></p>
                            <span class="user-badge">Administrator</span>
                        </div>
                    </div>
                </div>

                <div class="dropdown-menu-items">
                    <a href="profile.php" class="dropdown-item <?php echo $current_page === 'profile' ? 'active' : ''; ?>">
                        <i class="fas fa-user-circle"></i>
                        <span>My Profile</span>
                    </a>
                    <a href="settings.php" class="dropdown-item <?php echo $current_page === 'settings' ? 'active' : ''; ?>">
                        <i class="fas fa-cog"></i>
                        <span>Account Settings</span>
                    </a>
                    <a href="notifications.php" class="dropdown-item">
                        <i class="fas fa-bell"></i>
                        <span>Notifications</span>
                        <?php if ($notification_count > 0): ?>
                            <span class="item-badge"><?php echo $notification_count; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="security.php" class="dropdown-item">
                        <i class="fas fa-shield-alt"></i>
                        <span>Security</span>
                    </a>
                    <div class="dropdown-divider"></div>
                    <a href="../index.php" class="dropdown-item" target="_blank">
                        <i class="fas fa-external-link-alt"></i>
                        <span>View Website</span>
                    </a>
                    <a href="help.php" class="dropdown-item">
                        <i class="fas fa-question-circle"></i>
                        <span>Help & Support</span>
                    </a>
                    <div class="dropdown-divider"></div>
                    <a href="../auth/logout.php" class="dropdown-item logout">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Sign Out</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add top padding to body content to account for fixed navbar -->
<style>
    body {
        padding-top: 76px;
    }
    
    .action-btn {
        width: 45px !important;
        height: 45px !important;
        background: var(--luxury-pearl) !important;
        border: none !important;
        border-radius: var(--radius-lg) !important;
        color: var(--luxury-gray) !important;
        cursor: pointer !important;
        transition: all var(--transition-base) !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        font-size: 1.125rem !important;
        position: relative !important;
        visibility: visible !important;
        opacity: 1 !important;
    }
    
    .action-btn:hover {
        background: var(--luxury-gold) !important;
        color: var(--luxury-black) !important;
        transform: translateY(-2px) !important;
        box-shadow: var(--shadow-soft) !important;
    }
    
    .action-btn i {
        display: inline-block !important;
        visibility: visible !important;
        opacity: 1 !important;
        font-family: "Font Awesome 6 Free" !important;
        font-weight: 900 !important;
    }
    
    .notification-badge {
        position: absolute !important;
        top: -5px !important;
        right: -5px !important;
        background: #EF4444 !important;
        color: var(--luxury-white) !important;
        font-size: 0.7rem !important;
        font-weight: 600 !important;
        padding: 2px 6px !important;
        border-radius: var(--radius-full) !important;
        min-width: 18px !important;
        text-align: center !important;
        line-height: 1.2 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    
    .topbar-actions {
        display: flex !important;
        align-items: center !important;
        gap: var(--space-md) !important;
        visibility: visible !important;
        opacity: 1 !important;
    }
    
    .action-item {
        position: relative !important;
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
    }
    
    /* Ensure Font Awesome icons are loaded */
    .fas, .fa-bell, .fa-envelope, .fa-cog {
        font-family: "Font Awesome 6 Free" !important;
        font-weight: 900 !important;
        display: inline-block !important;
        visibility: visible !important;
        opacity: 1 !important;
    }

    /* User Menu Container Styles */
    .user-menu-container {
        position: relative;
        margin-left: 16px;
    }

    /* Ensure dropdown is positioned relative to container */
    .user-dropdown {
        position: absolute;
        top: 100%;
        right: 0;
    }
</style>
