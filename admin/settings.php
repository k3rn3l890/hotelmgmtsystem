<?php
require_once '../config/config.php';
requireAdmin();

// Handle settings updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    switch ($action) {
        case 'update_general':
            $site_name = $_POST['site_name'] ?? '';
            $site_description = $_POST['site_description'] ?? '';
            $contact_email = $_POST['contact_email'] ?? '';
            $contact_phone = $_POST['contact_phone'] ?? '';
            $address = $_POST['address'] ?? '';
            
            // In a real application, these would be stored in a settings table
            $success_message = "General settings updated successfully!";
            break;
            
        case 'update_booking':
            $booking_advance_days = (int)($_POST['booking_advance_days'] ?? 365);
            $cancellation_hours = (int)($_POST['cancellation_hours'] ?? 24);
            $auto_confirm = isset($_POST['auto_confirm']) ? 1 : 0;
            $require_payment = isset($_POST['require_payment']) ? 1 : 0;
            
            $success_message = "Booking settings updated successfully!";
            break;
            
        case 'update_email':
            $smtp_host = $_POST['smtp_host'] ?? '';
            $smtp_port = (int)($_POST['smtp_port'] ?? 587);
            $smtp_username = $_POST['smtp_username'] ?? '';
            $smtp_password = $_POST['smtp_password'] ?? '';
            $from_email = $_POST['from_email'] ?? '';
            $from_name = $_POST['from_name'] ?? '';
            
            $success_message = "Email settings updated successfully!";
            break;
            
        case 'update_payment':
            $currency = $_POST['currency'] ?? 'GHS';
            $tax_rate = (float)($_POST['tax_rate'] ?? 0);
            $payment_methods = $_POST['payment_methods'] ?? [];
            
            $success_message = "Payment settings updated successfully!";
            break;
            
        case 'update_security':
            $session_timeout = (int)($_POST['session_timeout'] ?? 30);
            $password_expiry = (int)($_POST['password_expiry'] ?? 90);
            $max_login_attempts = (int)($_POST['max_login_attempts'] ?? 5);
            $two_factor_auth = isset($_POST['two_factor_auth']) ? 1 : 0;
            
            $success_message = "Security settings updated successfully!";
            break;
    }
}

// Current settings (in a real app, these would come from database)
$current_settings = [
    'general' => [
        'site_name' => SITE_NAME,
        'site_description' => 'Luxury Hotel Management System',
        'contact_email' => 'info@evitahotel.com',
        'contact_phone' => '+233 123 456 789',
        'address' => 'Accra, Ghana'
    ],
    'booking' => [
        'booking_advance_days' => 365,
        'cancellation_hours' => 24,
        'auto_confirm' => true,
        'require_payment' => false
    ],
    'email' => [
        'smtp_host' => 'smtp.gmail.com',
        'smtp_port' => 587,
        'smtp_username' => '',
        'smtp_password' => '',
        'from_email' => 'noreply@evitahotel.com',
        'from_name' => 'Evita Hotel'
    ],
    'payment' => [
        'currency' => 'GHS',
        'tax_rate' => 12.5,
        'payment_methods' => ['credit_card', 'mobile_money', 'bank_transfer']
    ],
    'security' => [
        'session_timeout' => 30,
        'password_expiry' => 90,
        'max_login_attempts' => 5,
        'two_factor_auth' => false
    ]
];

// Get notification and message counts for header
$notification_count = getNotificationCount();
$message_count = getMessageCount();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Intelligence Settings Hub - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Advanced system configuration and intelligent settings management">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">

    <style>
        :root {
            --luxury-gold: #D4AF37;
            --luxury-gold-light: #F4D03F;
            --luxury-gold-dark: #B8941F;
            --luxury-white: #FFFFFF;
            --luxury-black: #0F172A;
            --luxury-gray: #64748B;
            --luxury-gray-light: #94A3B8;
            --luxury-pearl: #F8FAFC;
            --luxury-slate: #1E293B;
            --luxury-blue: #3B82F6;
            --luxury-green: #10B981;
            --luxury-red: #EF4444;
            --luxury-purple: #8B5CF6;
            --shadow-premium: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --shadow-luxury: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-glow: 0 0 20px rgba(212, 175, 55, 0.3);
            --gradient-gold: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            --gradient-dark: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-slate) 100%);
            --gradient-glass: linear-gradient(135deg, rgba(255, 255, 255, 0.1) 0%, rgba(255, 255, 255, 0.05) 100%);
            --border-radius: 20px;
            --border-radius-lg: 24px;
            --border-radius-xl: 32px;
            --transition-premium: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            --font-display: 'Playfair Display', serif;
            --font-body: 'Inter', sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-body);
            background: linear-gradient(135deg, #0F172A 0%, #1E293B 50%, #334155 100%);
            color: var(--luxury-white);
            line-height: 1.6;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Glass morphism background */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background:
                radial-gradient(circle at 20% 20%, rgba(212, 175, 55, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(59, 130, 246, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 40% 60%, rgba(139, 92, 246, 0.1) 0%, transparent 50%);
            pointer-events: none;
            z-index: -1;
        }

        /* Premium Intelligence Settings Styles */
        .intelligence-settings-hub {
            margin-left: 280px;
            min-height: 100vh;
            background: transparent;
        }

        .settings-header-clean {
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(212, 175, 55, 0.2);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 24px 32px;
            max-width: 100%;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .mobile-sidebar-toggle {
            display: none;
            background: none;
            border: none;
            color: var(--luxury-white);
            font-size: 1.25rem;
            padding: 8px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .mobile-sidebar-toggle:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .page-title {
            font-family: var(--font-display);
            font-size: 1.875rem;
            font-weight: 700;
            color: var(--luxury-white);
            margin: 0;
            line-height: 1.2;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .action-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 8px;
            padding: 10px;
            color: var(--luxury-white);
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            cursor: pointer;
            width: 40px;
            height: 40px;
        }

        .action-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            color: var(--luxury-white);
            border-color: var(--luxury-gold);
        }

        .user-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 12px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 10px;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .user-profile:hover {
            background: rgba(255, 255, 255, 0.15);
            border-color: var(--luxury-gold);
        }

        .user-profile .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            overflow: hidden;
            position: relative;
        }

        .user-profile .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-profile .avatar-fallback {
            width: 100%;
            height: 100%;
            background: var(--gradient-gold);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 0.75rem;
        }

        .user-profile .user-name {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-white);
            white-space: nowrap;
        }

        .intelligence-dashboard {
            padding: 32px;
        }

        /* Fix sidebar scroll behavior */
        .executive-sidebar {
            scroll-behavior: auto !important;
        }

        .sidebar-nav {
            scroll-behavior: auto !important;
        }

        /* Prevent automatic scrolling on navigation clicks */
        .nav-link {
            scroll-behavior: auto !important;
        }

        /* Override any smooth scroll behavior */
        html {
            scroll-behavior: auto !important;
        }

        .configuration-header {
            margin-bottom: 32px;
        }

        .configuration-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        /* Settings Page Specific Styles */
        .settings-header {
            background: linear-gradient(135deg, #1F2937 0%, #374151 100%);
            color: var(--luxury-white);
            padding: var(--space-2xl) 0;
            margin-bottom: var(--space-2xl);
        }

        .settings-title {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: var(--space-md);
        }

        .settings-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: var(--space-lg);
        }

        .settings-nav {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-lg);
            border: 1px solid rgba(212, 175, 55, 0.1);
            box-shadow: var(--shadow-luxury);
            margin-bottom: var(--space-xl);
        }

        .settings-nav .nav-pills .nav-link {
            border-radius: var(--radius-xl);
            padding: var(--space-md) var(--space-lg);
            margin-right: var(--space-sm);
            margin-bottom: var(--space-sm);
            color: var(--luxury-gray);
            font-weight: 600;
            transition: var(--transition-luxury);
            border: 1px solid transparent;
        }

        .settings-nav .nav-pills .nav-link:hover {
            background: rgba(212, 175, 55, 0.1);
            color: var(--luxury-gold);
            border-color: rgba(212, 175, 55, 0.2);
        }

        .settings-nav .nav-pills .nav-link.active {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            border-color: var(--luxury-gold);
        }

        .settings-section {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-2xl);
            border: 1px solid rgba(212, 175, 55, 0.1);
            box-shadow: var(--shadow-luxury);
            margin-bottom: var(--space-xl);
        }

        .settings-section-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-lg);
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .settings-section-title i {
            color: var(--luxury-gold);
        }

        .form-label {
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: var(--space-sm);
        }

        .form-control, .form-select {
            border-radius: var(--radius-xl);
            border: 1px solid rgba(212, 175, 55, 0.2);
            padding: var(--space-md) var(--space-lg);
            transition: var(--transition-luxury);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 0.2rem rgba(212, 175, 55, 0.25);
        }

        .form-check-input:checked {
            background-color: var(--luxury-gold);
            border-color: var(--luxury-gold);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border: none;
            border-radius: var(--radius-xl);
            padding: var(--space-md) var(--space-2xl);
            font-weight: 600;
            transition: var(--transition-luxury);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        .alert {
            border-radius: var(--radius-xl);
            border: none;
            padding: var(--space-lg) var(--space-xl);
        }

        .alert-success {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
            color: var(--luxury-white);
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: var(--space-lg);
        }
    </style>
</head>
<body class="executive-dashboard premium-settings-dashboard">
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
                <p class="user-role">Intelligence Administrator</p>
                <div class="user-status">
                    <span class="status-indicator"></span>
                    <span class="status-text">System Config</span>
                </div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">
                <h6 class="nav-section-title">OVERVIEW</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="dashboard.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <span class="nav-text">Dashboard</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="analytics.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-pie"></i>
                            </div>
                            <span class="nav-text">Analytics</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="nav-section">
                <h6 class="nav-section-title">OPERATIONS</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="bookings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <span class="nav-text">Reservations</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="rooms.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-bed"></i>
                            </div>
                            <span class="nav-text">Accommodations</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="guests.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <span class="nav-text">Guest Relations</span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="nav-section">
                <h6 class="nav-section-title">BUSINESS</h6>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="revenue.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-brain"></i>
                            </div>
                            <span class="nav-text">Revenue AI</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="reports.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-file-contract"></i>
                            </div>
                            <span class="nav-text">Intelligence Reports</span>
                        </a>
                    </li>
                    <li class="nav-item active">
                        <a href="settings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-sliders-h"></i>
                            </div>
                            <span class="nav-text">Intelligence Settings</span>
                            <div class="nav-indicator"></div>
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

    <!-- Premium Intelligence Settings Hub -->
    <div class="intelligence-settings-hub">
        <!-- Clean Settings Header -->
        <div class="settings-header-clean">
            <div class="container-fluid">
                <div class="header-content">
                    <div class="header-left">
                        <button class="mobile-sidebar-toggle" id="mobileSidebarToggle">
                            <i class="fas fa-bars"></i>
                        </button>
                        <div class="page-title-section">
                            <h1 class="page-title">Intelligence Settings</h1>
                        </div>
                    </div>

                    <div class="header-right">
                        <div class="header-actions">
                            <button class="action-btn" id="backupBtn">
                                <i class="fas fa-download"></i>
                            </button>
                            <button class="action-btn" id="syncBtn">
                                <i class="fas fa-sync-alt"></i>
                            </button>
                        </div>

                        <div class="user-profile">
                            <div class="user-avatar">
                                <img src="../assets/images/admin-avatar.jpg" alt="Admin" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <div class="avatar-fallback">
                                    <i class="fas fa-user"></i>
                                </div>
                            </div>
                            <div class="user-info">
                                <span class="user-name"><?php echo $_SESSION['first_name'] . ' ' . $_SESSION['last_name']; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Intelligence Settings Dashboard -->
        <div class="intelligence-dashboard">
            <div class="container-fluid">
                <!-- Settings Configuration Section -->
                <div class="settings-configuration-section" data-aos="fade-up" data-aos-delay="100">
                    <div class="configuration-header">
                        <h2 class="configuration-title">
                            <i class="fas fa-cogs"></i>
                            System Configuration
                        </h2>
                    </div>
                </div>

            <!-- Settings Content -->
            <div class="container-fluid">
                <?php if (isset($success_message)): ?>
                <div class="alert alert-success" data-aos="fade-up" data-aos-delay="100">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo $success_message; ?>
                </div>
                <?php endif; ?>

                <!-- Settings Navigation -->
                <div class="settings-nav" data-aos="fade-up" data-aos-delay="100">
                    <ul class="nav nav-pills" id="settingsTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="general-tab" data-bs-toggle="pill" data-bs-target="#general" type="button" role="tab">
                                <i class="fas fa-building me-2"></i>General
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="booking-tab" data-bs-toggle="pill" data-bs-target="#booking" type="button" role="tab">
                                <i class="fas fa-calendar-check me-2"></i>Booking
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="email-tab" data-bs-toggle="pill" data-bs-target="#email" type="button" role="tab">
                                <i class="fas fa-envelope me-2"></i>Email
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="payment-tab" data-bs-toggle="pill" data-bs-target="#payment" type="button" role="tab">
                                <i class="fas fa-credit-card me-2"></i>Payment
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="security-tab" data-bs-toggle="pill" data-bs-target="#security" type="button" role="tab">
                                <i class="fas fa-shield-alt me-2"></i>Security
                            </button>
                        </li>
                    </ul>
                </div>

                <!-- Settings Content Tabs -->
                <div class="tab-content" id="settingsTabContent">
                    <!-- General Settings -->
                    <div class="tab-pane fade show active" id="general" role="tabpanel">
                        <div class="settings-section" data-aos="fade-up" data-aos-delay="200">
                            <h3 class="settings-section-title">
                                <i class="fas fa-building"></i>
                                General Settings
                            </h3>
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_general">
                                <div class="settings-grid">
                                    <div>
                                        <label for="site_name" class="form-label">Hotel Name</label>
                                        <input type="text" class="form-control" id="site_name" name="site_name"
                                               value="<?php echo htmlspecialchars($current_settings['general']['site_name']); ?>" required>
                                    </div>
                                    <div>
                                        <label for="contact_email" class="form-label">Contact Email</label>
                                        <input type="email" class="form-control" id="contact_email" name="contact_email"
                                               value="<?php echo htmlspecialchars($current_settings['general']['contact_email']); ?>" required>
                                    </div>
                                    <div>
                                        <label for="contact_phone" class="form-label">Contact Phone</label>
                                        <input type="tel" class="form-control" id="contact_phone" name="contact_phone"
                                               value="<?php echo htmlspecialchars($current_settings['general']['contact_phone']); ?>" required>
                                    </div>
                                    <div>
                                        <label for="address" class="form-label">Hotel Address</label>
                                        <input type="text" class="form-control" id="address" name="address"
                                               value="<?php echo htmlspecialchars($current_settings['general']['address']); ?>" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="site_description" class="form-label">Hotel Description</label>
                                    <textarea class="form-control" id="site_description" name="site_description" rows="3" required><?php echo htmlspecialchars($current_settings['general']['site_description']); ?></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Save General Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Booking Settings -->
                    <div class="tab-pane fade" id="booking" role="tabpanel">
                        <div class="settings-section" data-aos="fade-up" data-aos-delay="200">
                            <h3 class="settings-section-title">
                                <i class="fas fa-calendar-check"></i>
                                Booking Settings
                            </h3>
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_booking">
                                <div class="settings-grid">
                                    <div>
                                        <label for="booking_advance_days" class="form-label">Advance Booking Days</label>
                                        <input type="number" class="form-control" id="booking_advance_days" name="booking_advance_days"
                                               value="<?php echo $current_settings['booking']['booking_advance_days']; ?>" min="1" max="730" required>
                                        <small class="form-text" style="color: black;">Maximum days in advance guests can book</small>
                                    </div>
                                    <div>
                                        <label for="cancellation_hours" class="form-label">Cancellation Hours</label>
                                        <input type="number" class="form-control" id="cancellation_hours" name="cancellation_hours"
                                               value="<?php echo $current_settings['booking']['cancellation_hours']; ?>" min="1" max="168" required>
                                        <small class="form-text" style="color: black;">Hours before check-in to allow cancellation</small>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="auto_confirm" name="auto_confirm"
                                                   <?php echo $current_settings['booking']['auto_confirm'] ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="auto_confirm" style="color: black;">
                                                Auto-confirm bookings
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="require_payment" name="require_payment"
                                                   <?php echo $current_settings['booking']['require_payment'] ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="require_payment" style="color: black;">
                                                Require payment at booking
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Save Booking Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Email Settings -->
                    <div class="tab-pane fade" id="email" role="tabpanel">
                        <div class="settings-section" data-aos="fade-up" data-aos-delay="200">
                            <h3 class="settings-section-title">
                                <i class="fas fa-envelope"></i>
                                Email Settings
                            </h3>
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_email">
                                <div class="settings-grid">
                                    <div>
                                        <label for="smtp_host" class="form-label">SMTP Host</label>
                                        <input type="text" class="form-control" id="smtp_host" name="smtp_host"
                                               value="<?php echo htmlspecialchars($current_settings['email']['smtp_host']); ?>" required>
                                    </div>
                                    <div>
                                        <label for="smtp_port" class="form-label">SMTP Port</label>
                                        <input type="number" class="form-control" id="smtp_port" name="smtp_port"
                                               value="<?php echo $current_settings['email']['smtp_port']; ?>" required>
                                    </div>
                                    <div>
                                        <label for="smtp_username" class="form-label">SMTP Username</label>
                                        <input type="text" class="form-control" id="smtp_username" name="smtp_username"
                                               value="<?php echo htmlspecialchars($current_settings['email']['smtp_username']); ?>">
                                    </div>
                                    <div>
                                        <label for="smtp_password" class="form-label">SMTP Password</label>
                                        <input type="password" class="form-control" id="smtp_password" name="smtp_password"
                                               value="<?php echo htmlspecialchars($current_settings['email']['smtp_password']); ?>">
                                    </div>
                                    <div>
                                        <label for="from_email" class="form-label">From Email</label>
                                        <input type="email" class="form-control" id="from_email" name="from_email"
                                               value="<?php echo htmlspecialchars($current_settings['email']['from_email']); ?>" required>
                                    </div>
                                    <div>
                                        <label for="from_name" class="form-label">From Name</label>
                                        <input type="text" class="form-control" id="from_name" name="from_name"
                                               value="<?php echo htmlspecialchars($current_settings['email']['from_name']); ?>" required>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Save Email Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Payment Settings -->
                    <div class="tab-pane fade" id="payment" role="tabpanel">
                        <div class="settings-section" data-aos="fade-up" data-aos-delay="200">
                            <h3 class="settings-section-title">
                                <i class="fas fa-credit-card"></i>
                                Payment Settings
                            </h3>
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_payment">
                                <div class="settings-grid">
                                    <div>
                                        <label for="currency" class="form-label">Default Currency</label>
                                        <select class="form-select" id="currency" name="currency" required disabled>
                                            <option value="GHS" selected>Ghana Cedi (GHS)</option>
                                        </select>
                                        <small class="form-text text-muted">Currently only GHS is supported</small>
                                    </div>
                                    <div>
                                        <label for="tax_rate" class="form-label">Tax Rate (%)</label>
                                        <input type="number" class="form-control" id="tax_rate" name="tax_rate"
                                               value="<?php echo $current_settings['payment']['tax_rate']; ?>" min="0" max="100" step="0.1" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Accepted Payment Methods</label>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="payment_methods[]" value="credit_card"
                                                       <?php echo in_array('credit_card', $current_settings['payment']['payment_methods']) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" style="color: black;">Credit Card</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="payment_methods[]" value="mobile_money"
                                                       <?php echo in_array('mobile_money', $current_settings['payment']['payment_methods']) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" style="color: black;">Mobile Money</label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="payment_methods[]" value="bank_transfer"
                                                       <?php echo in_array('bank_transfer', $current_settings['payment']['payment_methods']) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" style="color: black;">Bank Transfer</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Save Payment Settings
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Security Settings -->
                    <div class="tab-pane fade" id="security" role="tabpanel">
                        <div class="settings-section" data-aos="fade-up" data-aos-delay="200">
                            <h3 class="settings-section-title">
                                <i class="fas fa-shield-alt"></i>
                                Security Settings
                            </h3>
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_security">
                                <div class="settings-grid">
                                    <div>
                                        <label for="session_timeout" class="form-label">Session Timeout (minutes)</label>
                                        <input type="number" class="form-control" id="session_timeout" name="session_timeout"
                                               value="<?php echo $current_settings['security']['session_timeout']; ?>" min="5" max="480" required>
                                    </div>
                                    <div>
                                        <label for="password_expiry" class="form-label">Password Expiry (days)</label>
                                        <input type="number" class="form-control" id="password_expiry" name="password_expiry"
                                               value="<?php echo $current_settings['security']['password_expiry']; ?>" min="30" max="365" required>
                                    </div>
                                    <div>
                                        <label for="max_login_attempts" class="form-label">Max Login Attempts</label>
                                        <input type="number" class="form-control" id="max_login_attempts" name="max_login_attempts"
                                               value="<?php echo $current_settings['security']['max_login_attempts']; ?>" min="3" max="10" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="two_factor_auth" name="two_factor_auth"
                                               <?php echo $current_settings['security']['two_factor_auth'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="two_factor_auth" style="color: black;">
                                            Enable Two-Factor Authentication
                                        </label>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Save Security Settings
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar Overlay for Mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Custom Admin Header JS -->
    <script src="js/admin-header.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true,
            offset: 100
        });

        // Settings functionality
        function saveAllSettings() {
            // In a real application, this would save all settings at once
            alert('All settings saved successfully!');
        }

        function backupSettings() {
            // Create backup data
            const backupData = {
                timestamp: new Date().toISOString(),
                settings: <?php echo json_encode($current_settings); ?>
            };

            // Download backup file
            const dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(backupData, null, 2));
            const downloadAnchorNode = document.createElement('a');
            downloadAnchorNode.setAttribute("href", dataStr);
            downloadAnchorNode.setAttribute("download", `settings_backup_${new Date().toISOString().split('T')[0]}.json`);
            document.body.appendChild(downloadAnchorNode);
            downloadAnchorNode.click();
            downloadAnchorNode.remove();
        }

        function restoreSettings() {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = '.json';
            input.onchange = function(event) {
                const file = event.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        try {
                            const backup = JSON.parse(e.target.result);
                            if (confirm('Are you sure you want to restore settings from this backup?')) {
                                // In a real application, this would restore the settings
                                alert('Settings restored successfully!');
                                location.reload();
                            }
                        } catch (error) {
                            alert('Invalid backup file format!');
                        }
                    };
                    reader.readAsText(file);
                }
            };
            input.click();
        }

        function resetToDefaults() {
            if (confirm('Are you sure you want to reset all settings to default values? This action cannot be undone.')) {
                // In a real application, this would reset to defaults
                alert('Settings reset to defaults!');
                location.reload();
            }
        }

        // Button event listeners
        document.getElementById('backupBtn').addEventListener('click', backupSettings);

        // Fix sidebar scroll issue
        document.addEventListener('DOMContentLoaded', function() {
            // Prevent sidebar from auto-scrolling to top
            const sidebar = document.getElementById('sidebar');
            const navLinks = sidebar.querySelectorAll('.nav-link');

            navLinks.forEach(link => {
                link.addEventListener('click', function(e) {
                    // Store current scroll position
                    const currentScrollTop = sidebar.scrollTop;

                    // Prevent default scroll behavior
                    setTimeout(() => {
                        sidebar.scrollTop = currentScrollTop;
                    }, 0);
                });
            });

            // Override any smooth scroll behavior
            sidebar.style.scrollBehavior = 'auto';
            document.documentElement.style.scrollBehavior = 'auto';
        });
    </script>

    <style>
        .settings-meta {
            display: flex;
            gap: var(--space-lg);
            margin-top: var(--space-md);
        }

        .meta-item {
            color: rgba(255, 255, 255, 0.9);
            font-size: 0.875rem;
            display: flex;
            align-items: center;
        }

        .settings-actions .btn {
            border-radius: var(--radius-xl);
            padding: 12px 24px;
            font-weight: 600;
            transition: var(--transition-luxury);
        }

        .settings-actions .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        .form-text {
            font-size: 0.8rem;
            color: var(--luxury-gray);
            margin-top: var(--space-xs);
        }
    </style>
</body>
</html>
