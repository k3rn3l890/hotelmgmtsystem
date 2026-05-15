<?php
require_once '../config/config.php';
requireAdmin();

/**
 * Safe database query helper to prevent array offset errors
 */
function safeQuery($sql, $key = null, $default = 0) {
    $result = fetchOne($sql);
    if (!$result) {
        return $default;
    }
    return $key ? ($result[$key] ?? $default) : $result;
}

/**
 * Safe array query helper for multiple results
 */
function safeQueryAll($sql, $default = []) {
    $result = fetchAll($sql);
    return $result ?: $default;
}

// Get dashboard statistics using safe queries
$total_bookings = safeQuery("SELECT COUNT(*) as count FROM bookings", 'count', 0);
$total_revenue = safeQuery("SELECT COALESCE(SUM(total_amount), 0) as revenue FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')", 'revenue', 0);
$total_guests = safeQuery("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest'", 'count', 0);
$available_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms WHERE is_available = 1 AND maintenance_status = 'available'", 'count', 0);

// Recent bookings
$recent_bookings = fetchAll("
    SELECT b.*, u.first_name, u.last_name, u.email, r.room_number, rc.category_name
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    ORDER BY b.booking_date DESC
    LIMIT 10
");

// Monthly revenue data for chart
$monthly_revenue = fetchAll("
    SELECT 
        DATE_FORMAT(booking_date, '%Y-%m') as month,
        SUM(total_amount) as revenue,
        COUNT(*) as bookings
    FROM bookings 
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND booking_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(booking_date, '%Y-%m')
    ORDER BY month
");

// Get notification and message counts for header
$notification_count = getNotificationCount();
$message_count = getMessageCount();

// Check if we have real data
$has_real_data = hasRealData();
$data_summary = getRealDataSummary();

// Calculate real trend data for KPI cards using safe queries
$current_month_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND MONTH(booking_date) = MONTH(CURDATE())
    AND YEAR(booking_date) = YEAR(CURDATE())
", 'revenue', 0);

$previous_month_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND MONTH(booking_date) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    AND YEAR(booking_date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
", 'revenue', 0);

$revenue_trend = $previous_month_revenue > 0 ?
    (($current_month_revenue - $previous_month_revenue) / $previous_month_revenue) * 100 : 0;

$current_month_bookings = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE MONTH(booking_date) = MONTH(CURDATE())
    AND YEAR(booking_date) = YEAR(CURDATE())
", 'count', 0);

$previous_month_bookings = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE MONTH(booking_date) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    AND YEAR(booking_date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
", 'count', 0);

$bookings_trend = $previous_month_bookings > 0 ?
    (($current_month_bookings - $previous_month_bookings) / $previous_month_bookings) * 100 : 0;

$current_month_guests = safeQuery("
    SELECT COUNT(*) as count
    FROM users
    WHERE user_type = 'guest'
    AND MONTH(created_at) = MONTH(CURDATE())
    AND YEAR(created_at) = YEAR(CURDATE())
", 'count', 0);

$previous_month_guests_result = fetchOne("
    SELECT COUNT(*) as count
    FROM users
    WHERE user_type = 'guest'
    AND MONTH(created_at) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    AND YEAR(created_at) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
");
$previous_month_guests = $previous_month_guests_result ? $previous_month_guests_result['count'] : 0;

$guests_trend = $previous_month_guests > 0 ?
    (($current_month_guests - $previous_month_guests) / $previous_month_guests) * 100 : 0;

// Calculate occupancy trend using safe queries
$total_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms", 'count', 1); // Prevent division by zero
$current_occupancy = $total_rooms > 0 ? ($total_bookings / $total_rooms) * 100 : 0;

$previous_month_bookings_for_occupancy = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND MONTH(booking_date) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    AND YEAR(booking_date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
", 'count', 0);

$previous_occupancy = $total_rooms > 0 ? ($previous_month_bookings_for_occupancy / $total_rooms) * 100 : 0;
$occupancy_trend = $previous_occupancy > 0 ?
    (($current_occupancy - $previous_occupancy) / $previous_occupancy) * 100 : 0;

// Get real sparkline data for the last 7 days using safe queries
$revenue_sparkline = safeQueryAll("
    SELECT DATE(booking_date) as date, COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(booking_date)
    ORDER BY date
", []);

$bookings_sparkline = safeQueryAll("
    SELECT DATE(booking_date) as date, COUNT(*) as count
    FROM bookings
    WHERE booking_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(booking_date)
    ORDER BY date
", []);

$guests_sparkline = safeQueryAll("
    SELECT DATE(created_at) as date, COUNT(*) as count
    FROM users
    WHERE user_type = 'guest'
    AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date
", []);

// Get real occupancy data for the last 7 days using safe queries
$occupancy_sparkline = safeQueryAll("
    SELECT
        DATE(check_in_date) as date,
        COUNT(*) as bookings,
        (COUNT(*) / (SELECT COUNT(*) FROM rooms)) * 100 as occupancy_rate
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND check_in_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(check_in_date)
    ORDER BY date
", []);

// Get recent bookings for activity feed using safe queries
$recent_bookings = safeQueryAll("
    SELECT b.*, u.first_name, u.last_name, u.email,
           CONCAT(u.first_name, ' ', u.last_name) as guest_name,
           r.room_number, rc.category_name
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    ORDER BY b.booking_date DESC
    LIMIT 10
", []);

// Get real occupancy data for the chart (last 7 days)
$daily_occupancy_data = fetchAll("
    SELECT
        DAYNAME(check_in_date) as day_name,
        DATE(check_in_date) as date,
        COUNT(*) as bookings,
        (COUNT(*) / (SELECT COUNT(*) FROM rooms)) * 100 as occupancy_rate
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND check_in_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(check_in_date), DAYNAME(check_in_date)
    ORDER BY date
");

// Get real daily bookings for the chart
$daily_bookings_data = fetchAll("
    SELECT
        DAYNAME(booking_date) as day_name,
        DATE(booking_date) as date,
        COUNT(*) as new_bookings
    FROM bookings
    WHERE booking_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    GROUP BY DATE(booking_date), DAYNAME(booking_date)
    ORDER BY date
");

// Enhanced KPI Data Collection using safe queries
$today_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND DATE(booking_date) = CURDATE()
", 'revenue', 0);

// Additional Hotel-Specific KPIs
$weekly_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
", 'revenue', 0);

$monthly_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND MONTH(booking_date) = MONTH(CURDATE())
    AND YEAR(booking_date) = YEAR(CURDATE())
", 'revenue', 0);

$average_daily_rate = safeQuery("
    SELECT COALESCE(AVG(total_amount / DATEDIFF(check_out_date, check_in_date)), 0) as adr
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND DATEDIFF(check_out_date, check_in_date) > 0
", 'adr', 0);

$length_of_stay = safeQuery("
    SELECT COALESCE(AVG(DATEDIFF(check_out_date, check_in_date)), 0) as avg_los
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
", 'avg_los', 0);

$no_show_rate = safeQuery("
    SELECT
        CASE
            WHEN total_bookings.count > 0
            THEN (no_shows.count / total_bookings.count) * 100
            ELSE 0
        END as rate
    FROM
        (SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'no_show') no_shows,
        (SELECT COUNT(*) as count FROM bookings WHERE check_in_date <= CURDATE()) total_bookings
", 'rate', 0);

$cancellation_rate = safeQuery("
    SELECT
        CASE
            WHEN total_bookings.count > 0
            THEN (cancelled.count / total_bookings.count) * 100
            ELSE 0
        END as rate
    FROM
        (SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'cancelled') cancelled,
        (SELECT COUNT(*) as count FROM bookings) total_bookings
", 'rate', 0);

$room_utilization = safeQuery("
    SELECT
        CASE
            WHEN total_room_nights.nights > 0
            THEN (occupied_nights.nights / total_room_nights.nights) * 100
            ELSE 0
        END as utilization
    FROM
        (SELECT COUNT(*) * 30 as nights FROM rooms) total_room_nights,
        (SELECT COALESCE(SUM(DATEDIFF(check_out_date, check_in_date)), 0) as nights
         FROM bookings
         WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
         AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) occupied_nights
", 'utilization', 0);

$guest_loyalty_rate = safeQuery("
    SELECT
        CASE
            WHEN total_guests.count > 0
            THEN (repeat_guests.count / total_guests.count) * 100
            ELSE 0
        END as loyalty_rate
    FROM
        (SELECT COUNT(DISTINCT user_id) as count FROM bookings) total_guests,
        (SELECT COUNT(DISTINCT user_id) as count
         FROM bookings
         GROUP BY user_id
         HAVING COUNT(*) > 1) repeat_guests
", 'loyalty_rate', 0);

$staff_efficiency = safeQuery("
    SELECT
        CASE
            WHEN staff_count.count > 0
            THEN bookings_per_staff.count / staff_count.count
            ELSE 0
        END as efficiency
    FROM
        (SELECT COUNT(*) as count FROM users WHERE user_type = 'admin') staff_count,
        (SELECT COUNT(*) as count FROM bookings WHERE MONTH(booking_date) = MONTH(CURDATE())) bookings_per_staff
", 'efficiency', 0);

$maintenance_efficiency = safeQuery("
    SELECT
        CASE
            WHEN total_rooms.count > 0
            THEN ((total_rooms.count - maintenance_rooms.count) / total_rooms.count) * 100
            ELSE 100
        END as efficiency
    FROM
        (SELECT COUNT(*) as count FROM rooms) total_rooms,
        (SELECT COUNT(*) as count FROM rooms WHERE maintenance_status != 'available') maintenance_rooms
", 'efficiency', 100);

$peak_season_performance = safeQuery("
    SELECT
        COALESCE(AVG(occupancy_rate), 0) as performance
    FROM (
        SELECT
            DATE(check_in_date) as date,
            (COUNT(*) / (SELECT COUNT(*) FROM rooms)) * 100 as occupancy_rate
        FROM bookings
        WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
        AND check_in_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        GROUP BY DATE(check_in_date)
    ) daily_occupancy
", 'performance', 0);

$yesterday_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND DATE(booking_date) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
", 'revenue', 0);

$today_bookings = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE DATE(booking_date) = CURDATE()
", 'count', 0);

$pending_bookings = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE booking_status = 'pending'
", 'count', 0);

$confirmed_bookings = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
", 'count', 0);

$cancelled_bookings = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE booking_status = 'cancelled'
", 'count', 0);

$average_booking_value = $confirmed_bookings > 0 ? $total_revenue / $confirmed_bookings : 0;

$total_payments = safeQuery("
    SELECT COALESCE(SUM(payment_amount), 0) as total
    FROM payments
    WHERE payment_status = 'completed'
", 'total', 0);

$pending_payments = safeQuery("
    SELECT COALESCE(SUM(payment_amount), 0) as total
    FROM payments
    WHERE payment_status = 'pending'
", 'total', 0);

$reviews_count = safeQuery("
    SELECT COUNT(*) as count
    FROM reviews
", 'count', 0);

$average_rating = safeQuery("
    SELECT COALESCE(AVG(rating), 0) as avg_rating
    FROM reviews
    WHERE is_approved = 1
", 'avg_rating', 0);

$repeat_guests = safeQuery("
    SELECT COUNT(DISTINCT user_id) as count
    FROM bookings
    WHERE user_id IN (
        SELECT user_id
        FROM bookings
        GROUP BY user_id
        HAVING COUNT(*) > 1
    )
", 'count', 0);

$new_guests_this_month_result = fetchOne("
    SELECT COUNT(*) as count
    FROM users
    WHERE user_type = 'guest'
    AND MONTH(created_at) = MONTH(CURDATE())
    AND YEAR(created_at) = YEAR(CURDATE())
");
$new_guests_this_month = $new_guests_this_month_result ? $new_guests_this_month_result['count'] : 0;

$check_ins_today = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE DATE(check_in_date) = CURDATE()
    AND booking_status IN ('confirmed', 'checked_in')
", 'count', 0);

$check_outs_today = safeQuery("
    SELECT COUNT(*) as count
    FROM bookings
    WHERE DATE(check_out_date) = CURDATE()
    AND booking_status IN ('confirmed', 'checked_out')
", 'count', 0);

$maintenance_rooms = safeQuery("
    SELECT COUNT(*) as count
    FROM rooms
    WHERE maintenance_status = 'maintenance'
", 'count', 0);

$out_of_order_rooms = safeQuery("
    SELECT COUNT(*) as count
    FROM rooms
    WHERE maintenance_status = 'out_of_order'
", 'count', 0);

// Calculate advanced metrics
$occupancy_rate = $total_rooms > 0 ? (($total_bookings / $total_rooms) * 100) : 0;
$revenue_per_available_room = $total_rooms > 0 ? ($total_revenue / $total_rooms) : 0;
$guest_satisfaction_score = $average_rating * 20; // Convert 5-star to 100-point scale
$booking_conversion_rate = $total_bookings > 0 ? (($confirmed_bookings / $total_bookings) * 100) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Executive Dashboard - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Executive dashboard for luxury hotel management and analytics">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- ApexCharts for premium charts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
</head>
<body class="executive-dashboard">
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
                    <li class="nav-item active">
                        <a href="dashboard.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <span class="nav-text">Dashboard</span>
                            <div class="nav-indicator"></div>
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
                            <?php
                            $pending_bookings = fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'pending'")['count'];
                            if ($pending_bookings > 0):
                            ?>
                                <span class="nav-badge"><?php echo $pending_bookings; ?></span>
                            <?php endif; ?>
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
                    <li class="nav-item">
                        <a href="settings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-cog"></i>
                            </div>
                            <span class="nav-text">Settings</span>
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
                <h1>Executive Dashboard</h1>
                <p>Real-time insights and hotel performance metrics</p>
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

            <div class="user-menu" id="userMenuToggle">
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
                <i class="fas fa-chevron-down dropdown-arrow" id="dropdownArrow"></i>

                <!-- User Dropdown Menu -->
                <div class="user-dropdown" id="userDropdown">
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
                        <a href="profile.php" class="dropdown-item">
                            <i class="fas fa-user-circle"></i>
                            <span>My Profile</span>
                        </a>
                        <a href="settings.php" class="dropdown-item">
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

    <!-- Executive Main Content -->
    <div class="executive-main">
        <div class="main-content">
            <!-- Welcome Section -->
            <div class="welcome-section" data-aos="fade-up">
                <div class="welcome-content">
                    <div class="welcome-text">
                        <h2 class="welcome-title">Good <?php echo date('H') < 12 ? 'Morning' : (date('H') < 18 ? 'Afternoon' : 'Evening'); ?>, <?php echo $_SESSION['first_name']; ?></h2>
                        <p class="welcome-subtitle">Here's your hotel's performance overview for today</p>
                        <div class="welcome-date">
                            <i class="fas fa-calendar-alt"></i>
                            <span><?php echo date('l, F j, Y'); ?></span>
                        </div>
                    </div>
                    <div class="welcome-actions">
                        <button class="executive-btn primary">
                            <i class="fas fa-plus"></i>
                            <span>New Reservation</span>
                        </button>
                        <button class="executive-btn secondary">
                            <i class="fas fa-download"></i>
                            <span>Export Report</span>
                        </button>
                    </div>
                </div>
            </div>



            <!-- Executive KPI Dashboard -->
            <div class="executive-kpi-section" data-aos="fade-up" data-aos-delay="100">

                <!-- Primary KPI Row -->
                <div class="kpi-row primary-kpis">
                    <div class="kpi-card revenue-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon revenue">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Revenue</span>
                                </div>
                            </div>
                            <div class="kpi-trend <?php echo $revenue_trend >= 0 ? 'positive' : 'negative'; ?>">
                                <i class="fas fa-arrow-<?php echo $revenue_trend >= 0 ? 'up' : 'down'; ?>"></i>
                                <span><?php echo ($revenue_trend >= 0 ? '+' : '') . number_format($revenue_trend, 1); ?>%</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo formatCurrency($total_revenue); ?></h2>
                                <p class="kpi-label">Total Revenue</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo formatCurrency($today_revenue); ?></span>
                                    <span class="sub-label">Today</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo formatCurrency($average_booking_value); ?></span>
                                    <span class="sub-label">Avg. Booking</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="revenueSparkline" class="sparkline-chart"></div>
                        </div>
                    </div>

                    <div class="kpi-card bookings-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon bookings">
                                    <i class="fas fa-calendar-check"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Bookings</span>
                                </div>
                            </div>
                            <div class="kpi-trend <?php echo $bookings_trend >= 0 ? 'positive' : 'negative'; ?>">
                                <i class="fas fa-arrow-<?php echo $bookings_trend >= 0 ? 'up' : 'down'; ?>"></i>
                                <span><?php echo ($bookings_trend >= 0 ? '+' : '') . number_format($bookings_trend, 1); ?>%</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo number_format($total_bookings); ?></h2>
                                <p class="kpi-label">Total Bookings</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo $today_bookings; ?></span>
                                    <span class="sub-label">Today</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo $pending_bookings; ?></span>
                                    <span class="sub-label">Pending</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="bookingsSparkline" class="sparkline-chart"></div>
                        </div>
                    </div>

                    <div class="kpi-card occupancy-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon occupancy">
                                    <i class="fas fa-bed"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Occupancy</span>
                                </div>
                            </div>
                            <div class="kpi-trend <?php echo $occupancy_trend >= 0 ? 'positive' : ($occupancy_trend < 0 ? 'negative' : 'neutral'); ?>">
                                <i class="fas fa-arrow-<?php echo $occupancy_trend > 0 ? 'up' : ($occupancy_trend < 0 ? 'down' : 'right'); ?>"></i>
                                <span><?php echo ($occupancy_trend >= 0 ? '+' : '') . number_format($occupancy_trend, 1); ?>%</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo number_format($occupancy_rate, 1); ?>%</h2>
                                <p class="kpi-label">Occupancy Rate</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo $available_rooms; ?></span>
                                    <span class="sub-label">Available</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo $maintenance_rooms; ?></span>
                                    <span class="sub-label">Maintenance</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="occupancySparkline" class="sparkline-chart"></div>
                        </div>
                    </div>

                    <div class="kpi-card satisfaction-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon satisfaction">
                                    <i class="fas fa-star"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Satisfaction</span>
                                </div>
                            </div>
                            <div class="kpi-trend positive">
                                <i class="fas fa-star"></i>
                                <span><?php echo number_format($average_rating, 1); ?>/5</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo number_format($guest_satisfaction_score, 0); ?>%</h2>
                                <p class="kpi-label">Guest Satisfaction</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo $reviews_count; ?></span>
                                    <span class="sub-label">Reviews</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo $repeat_guests; ?></span>
                                    <span class="sub-label">Repeat Guests</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="satisfactionSparkline" class="sparkline-chart"></div>
                        </div>
                    </div>
                </div>

                <!-- Secondary KPI Row -->
                <div class="kpi-row secondary-kpis">
                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-sign-in-alt"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo $check_ins_today; ?></h4>
                            <p class="mini-label">Check-ins Today</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-sign-out-alt"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo $check_outs_today; ?></h4>
                            <p class="mini-label">Check-outs Today</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo formatCurrency($revenue_per_available_room); ?></h4>
                            <p class="mini-label">RevPAR</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-percentage"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($booking_conversion_rate, 1); ?>%</h4>
                            <p class="mini-label">Conversion Rate</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-user-plus"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo $new_guests_this_month; ?></h4>
                            <p class="mini-label">New Guests</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-tools"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo $out_of_order_rooms; ?></h4>
                            <p class="mini-label">Out of Order</p>
                        </div>
                    </div>
                </div>

                <!-- Additional Hotel-Specific KPI Row -->
                <div class="kpi-row tertiary-kpis">
                    <div class="kpi-mini-card advanced">
                        <div class="mini-icon adr">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo formatCurrency($average_daily_rate); ?></h4>
                            <p class="mini-label">Average Daily Rate</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card advanced">
                        <div class="mini-icon los">
                            <i class="fas fa-calendar-week"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($length_of_stay, 1); ?> days</h4>
                            <p class="mini-label">Avg Length of Stay</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card advanced">
                        <div class="mini-icon utilization">
                            <i class="fas fa-chart-area"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($room_utilization, 1); ?>%</h4>
                            <p class="mini-label">Room Utilization</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card advanced">
                        <div class="mini-icon loyalty">
                            <i class="fas fa-heart"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($guest_loyalty_rate, 1); ?>%</h4>
                            <p class="mini-label">Guest Loyalty</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card advanced">
                        <div class="mini-icon no-show">
                            <i class="fas fa-user-times"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($no_show_rate, 1); ?>%</h4>
                            <p class="mini-label">No-Show Rate</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card advanced">
                        <div class="mini-icon cancellation">
                            <i class="fas fa-ban"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($cancellation_rate, 1); ?>%</h4>
                            <p class="mini-label">Cancellation Rate</p>
                        </div>
                    </div>
                </div>

                <!-- Operational Excellence KPI Row -->
                <div class="kpi-row operational-kpis">
                    <div class="kpi-operational-card">
                        <div class="operational-header">
                            <h4>Weekly Performance</h4>
                            <i class="fas fa-calendar-week"></i>
                        </div>
                        <div class="operational-metrics">
                            <div class="operational-metric">
                                <span class="metric-label">Weekly Revenue</span>
                                <span class="metric-value"><?php echo formatCurrency($weekly_revenue); ?></span>
                            </div>
                            <div class="operational-metric">
                                <span class="metric-label">Monthly Revenue</span>
                                <span class="metric-value"><?php echo formatCurrency($monthly_revenue); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="kpi-operational-card">
                        <div class="operational-header">
                            <h4>Operational Efficiency</h4>
                            <i class="fas fa-cogs"></i>
                        </div>
                        <div class="operational-metrics">
                            <div class="operational-metric">
                                <span class="metric-label">Staff Efficiency</span>
                                <span class="metric-value"><?php echo number_format($staff_efficiency, 1); ?> bookings/staff</span>
                            </div>
                            <div class="operational-metric">
                                <span class="metric-label">Maintenance Efficiency</span>
                                <span class="metric-value"><?php echo number_format($maintenance_efficiency, 1); ?>%</span>
                            </div>
                        </div>
                    </div>

                    <div class="kpi-operational-card">
                        <div class="operational-header">
                            <h4>Market Performance</h4>
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div class="operational-metrics">
                            <div class="operational-metric">
                                <span class="metric-label">Peak Season Performance</span>
                                <span class="metric-value"><?php echo number_format($peak_season_performance, 1); ?>%</span>
                            </div>
                            <div class="operational-metric">
                                <span class="metric-label">Market Position</span>
                                <span class="metric-value">Premium</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Advanced Performance Metrics -->
            <div class="performance-metrics-section" data-aos="fade-up" data-aos-delay="150">
                <div class="metrics-header">
                    <h3 class="metrics-title">Advanced Performance Metrics</h3>
                    <div class="metrics-period">
                        <span class="period-label">Current Period:</span>
                        <span class="period-value"><?php echo date('F Y'); ?></span>
                    </div>
                </div>

                <div class="metrics-grid">
                    <div class="metric-card financial">
                        <div class="metric-header">
                            <h4>Financial Performance</h4>
                            <i class="fas fa-chart-pie"></i>
                        </div>
                        <div class="metric-content">
                            <div class="metric-row">
                                <span class="metric-label">Total Payments Received</span>
                                <span class="metric-value"><?php echo formatCurrency($total_payments); ?></span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Pending Payments</span>
                                <span class="metric-value pending"><?php echo formatCurrency($pending_payments); ?></span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Revenue per Available Room</span>
                                <span class="metric-value"><?php echo formatCurrency($revenue_per_available_room); ?></span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Average Booking Value</span>
                                <span class="metric-value"><?php echo formatCurrency($average_booking_value); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="metric-card operational">
                        <div class="metric-header">
                            <h4>Operational Metrics</h4>
                            <i class="fas fa-cogs"></i>
                        </div>
                        <div class="metric-content">
                            <div class="metric-row">
                                <span class="metric-label">Booking Conversion Rate</span>
                                <span class="metric-value"><?php echo number_format($booking_conversion_rate, 1); ?>%</span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Confirmed Bookings</span>
                                <span class="metric-value"><?php echo $confirmed_bookings; ?></span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Cancelled Bookings</span>
                                <span class="metric-value cancelled"><?php echo $cancelled_bookings; ?></span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Rooms in Maintenance</span>
                                <span class="metric-value maintenance"><?php echo $maintenance_rooms; ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="metric-card guest-experience">
                        <div class="metric-header">
                            <h4>Guest Experience</h4>
                            <i class="fas fa-heart"></i>
                        </div>
                        <div class="metric-content">
                            <div class="metric-row">
                                <span class="metric-label">Guest Satisfaction Score</span>
                                <span class="metric-value satisfaction"><?php echo number_format($guest_satisfaction_score, 0); ?>%</span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Average Rating</span>
                                <span class="metric-value"><?php echo number_format($average_rating, 1); ?>/5.0</span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Total Reviews</span>
                                <span class="metric-value"><?php echo $reviews_count; ?></span>
                            </div>
                            <div class="metric-row">
                                <span class="metric-label">Repeat Guests</span>
                                <span class="metric-value"><?php echo $repeat_guests; ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Executive Analytics Section -->
            <div class="analytics-section" data-aos="fade-up" data-aos-delay="200">
                <div class="analytics-header">
                    <h3 class="analytics-title">Performance Analytics</h3>
                    <div class="analytics-controls">
                        <div class="time-selector">
                            <button class="time-btn active" data-period="7d">7 Days</button>
                            <button class="time-btn" data-period="30d">30 Days</button>
                            <button class="time-btn" data-period="90d">90 Days</button>
                            <button class="time-btn" data-period="1y">1 Year</button>
                        </div>
                    </div>
                </div>

                <div class="analytics-grid">
                    <div class="analytics-card primary">
                        <div class="analytics-card-header">
                            <h4>Revenue Performance</h4>
                            <div class="chart-controls">
                                <button class="chart-control active" data-chart="revenue">Revenue</button>
                                <button class="chart-control" data-chart="profit">Profit</button>
                            </div>
                        </div>
                        <div class="analytics-chart">
                            <div id="revenueChart" style="height: 300px;"></div>
                        </div>
                        <div class="analytics-insights">
                            <div class="insight-item">
                                <span class="insight-label">Peak Revenue Day</span>
                                <span class="insight-value">
                                    <?php
                                    $peak_day = fetchOne("
                                        SELECT DAYNAME(booking_date) as day_name, SUM(total_amount) as revenue
                                        FROM bookings
                                        WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
                                        AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                                        GROUP BY DAYNAME(booking_date)
                                        ORDER BY revenue DESC
                                        LIMIT 1
                                    ");
                                    echo $peak_day ? $peak_day['day_name'] : 'N/A';
                                    ?>
                                </span>
                            </div>
                            <div class="insight-item">
                                <span class="insight-label">Average Daily Revenue</span>
                                <span class="insight-value">
                                    <?php
                                    $days_in_month = date('t');
                                    echo formatCurrency($current_month_revenue / $days_in_month);
                                    ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="analytics-card secondary">
                        <div class="analytics-card-header">
                            <h4>Occupancy & Bookings</h4>
                            <div class="chart-legend">
                                <div class="legend-item">
                                    <span class="legend-color occupancy"></span>
                                    <span>Occupancy Rate</span>
                                </div>
                                <div class="legend-item">
                                    <span class="legend-color bookings"></span>
                                    <span>New Bookings</span>
                                </div>
                            </div>
                        </div>
                        <div class="analytics-chart">
                            <div id="occupancyChart" style="height: 300px;"></div>
                        </div>
                        <div class="analytics-insights">
                            <div class="insight-item">
                                <span class="insight-label">Current Occupancy</span>
                                <span class="insight-value"><?php echo round((($total_bookings / max($available_rooms + $total_bookings, 1)) * 100), 1); ?>%</span>
                            </div>
                            <div class="insight-item">
                                <span class="insight-label">Booking Conversion</span>
                                <span class="insight-value">
                                    <?php
                                    $total_inquiries = fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")['count'];
                                    $confirmed_bookings = fetchOne("SELECT COUNT(*) as count FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out') AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")['count'];
                                    $conversion_rate = $total_inquiries > 0 ? ($confirmed_bookings / $total_inquiries) * 100 : 0;
                                    echo number_format($conversion_rate, 1) . '%';
                                    ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        <!-- Recent Bookings -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="fw-bold mb-0">Recent Bookings</h5>
                        <a href="bookings.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if ($recent_bookings && count($recent_bookings) > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Booking ID</th>
                                            <th>Guest</th>
                                            <th>Room</th>
                                            <th>Check-in</th>
                                            <th>Check-out</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_bookings as $booking): ?>
                                            <?php if (isRealData($booking)): ?>
                                            <tr>
                                                <td class="fw-semibold"><?php echo htmlspecialchars($booking['confirmation_code']); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($booking['first_name'] . ' ' . $booking['last_name']); ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($booking['email']); ?></small>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars($booking['category_name']); ?>
                                                    <br><small class="text-muted">Room <?php echo $booking['room_number']; ?></small>
                                                </td>
                                                <td><?php echo date('M j, Y', strtotime($booking['check_in_date'])); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($booking['check_out_date'])); ?></td>
                                                <td class="fw-semibold"><?php echo formatCurrency($booking['total_amount']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php
                                                        echo $booking['booking_status'] === 'confirmed' ? 'success' :
                                                            ($booking['booking_status'] === 'pending' ? 'warning' : 'secondary');
                                                    ?>">
                                                        <?php echo ucfirst($booking['booking_status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- ApexCharts for Premium Charts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@latest"></script>
    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>

    <!-- User Menu Dropdown Functionality -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Get elements with null checks
        const userMenuToggle = document.getElementById('userMenuToggle');
        const userDropdown = document.getElementById('userDropdown');
        const dropdownArrow = document.getElementById('dropdownArrow');

        // Only proceed if all elements exist
        if (!userMenuToggle || !userDropdown || !dropdownArrow) {
            console.error('User menu elements not found');
            return;
        }

        // Toggle dropdown on click
        userMenuToggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();

            const isVisible = userDropdown.classList.contains('show');

            if (isVisible) {
                userDropdown.classList.remove('show');
                dropdownArrow.style.transform = 'rotate(0deg)';
            } else {
                userDropdown.classList.add('show');
                dropdownArrow.style.transform = 'rotate(180deg)';
            }
        });

        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (userMenuToggle && userDropdown && !userMenuToggle.contains(e.target)) {
                userDropdown.classList.remove('show');
                if (dropdownArrow) {
                    dropdownArrow.style.transform = 'rotate(0deg)';
                }
            }
        });

        // Prevent dropdown from closing when clicking inside it
        if (userDropdown) {
            userDropdown.addEventListener('click', function(e) {
                e.stopPropagation();
            });
        }

        // Close dropdown when pressing Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && userDropdown && dropdownArrow) {
                userDropdown.classList.remove('show');
                dropdownArrow.style.transform = 'rotate(0deg)';
            }
        });

        // Add click handlers for dropdown items
        const dropdownItems = userDropdown.querySelectorAll('.dropdown-item');
        dropdownItems.forEach(item => {
            item.addEventListener('click', function(e) {
                // Close dropdown when item is clicked (except for logout)
                if (!this.classList.contains('logout')) {
                    userDropdown.classList.remove('show');
                    dropdownArrow.style.transform = 'rotate(0deg)';
                }
            });
        });

        // Debug logging
        console.log('User menu initialized successfully');
        console.log('Elements found:', {
            userMenuToggle: !!userMenuToggle,
            userDropdown: !!userDropdown,
            dropdownArrow: !!dropdownArrow
        });
    });
    </script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-out-cubic',
            once: true,
            offset: 50
        });

        // Sidebar functionality
        const sidebar = document.getElementById('sidebar');
        const sidebarToggle = document.getElementById('sidebarToggle');
        const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');

        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function() {
                sidebar.classList.toggle('collapsed');
            });
        }

        if (mobileSidebarToggle) {
            mobileSidebarToggle.addEventListener('click', function() {
                sidebar.classList.toggle('open');
            });
        }

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(e.target) && !mobileSidebarToggle.contains(e.target)) {
                    sidebar.classList.remove('open');
                }
            }
        });

        // Close sidebar on window resize if mobile
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) {
                sidebar.classList.remove('open');
            }
        });

        // Handle New Reservation button click
        const newReservationBtn = document.querySelector('.welcome-actions .executive-btn.primary');
        if (newReservationBtn) {
            newReservationBtn.addEventListener('click', function(e) {
                e.preventDefault();
                // Add loading state
                const originalText = this.innerHTML;
                this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
                this.disabled = true;
                
                // Redirect to new booking page after a short delay for visual feedback
                setTimeout(() => {
                    window.location.href = 'bookings.php?action=create';
                }, 300);
            });
        }

        // Handle Export Report button click
        const exportReportBtn = document.querySelector('.welcome-actions .executive-btn.secondary');
        if (exportReportBtn) {
            exportReportBtn.addEventListener('click', async function(e) {
                e.preventDefault();
                
                // Add loading state
                const originalContent = this.innerHTML;
                this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Preparing...';
                this.disabled = true;
                
                try {
                    // Get current date for filename
                    const today = new Date();
                    const dateString = today.toISOString().split('T')[0];
                    const filename = `hotel-report-${dateString}.csv`;
                    
                    // Show processing state
                    this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
                    
                    // Fetch the report data from the server
                    const response = await fetch('export_dashboard.php');
                    
                    if (!response.ok) {
                        throw new Error('Failed to generate report');
                    }
                    
                    // Get the response as a blob
                    const blob = await response.blob();
                    
                    // Create a download link
                    const url = window.URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.style.display = 'none';
                    a.href = url;
                    a.download = filename;
                    
                    // Add the link to the document and trigger the download
                    document.body.appendChild(a);
                    a.click();
                    
                    // Clean up
                    window.URL.revokeObjectURL(url);
                    document.body.removeChild(a);
                    
                    // Show success state briefly
                    this.innerHTML = '<i class="fas fa-check"></i> Exported!';
                    
                } catch (error) {
                    console.error('Export failed:', error);
                    this.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Failed';
                    
                    // Show error message to user
                    const errorMsg = document.createElement('div');
                    errorMsg.className = 'alert alert-danger mt-2';
                    errorMsg.textContent = 'Failed to generate report. Please try again.';
                    this.parentNode.appendChild(errorMsg);
                    
                    // Remove error message after 5 seconds
                    setTimeout(() => {
                        if (errorMsg.parentNode) {
                            errorMsg.parentNode.removeChild(errorMsg);
                        }
                    }, 5000);
                } finally {
                    // Reset button state after a delay
                    setTimeout(() => {
                        this.innerHTML = originalContent;
                        this.disabled = false;
                    }, 2000);
                }
            });
        }

        // Premium Revenue Chart with ApexCharts
        const revenueData = <?php echo json_encode($monthly_revenue); ?>;

        const revenueOptions = {
            series: [{
                name: 'Revenue',
                data: revenueData.map(item => item.revenue)
            }],
            chart: {
                type: 'area',
                height: 300,
                toolbar: { show: false },
                background: 'transparent'
            },
            colors: ['#D4AF37'],
            fill: {
                type: 'gradient',
                gradient: {
                    shadeIntensity: 1,
                    opacityFrom: 0.7,
                    opacityTo: 0.1,
                    stops: [0, 90, 100]
                }
            },
            dataLabels: { enabled: false },
            stroke: {
                curve: 'smooth',
                width: 3
            },
            xaxis: {
                categories: revenueData.map(item => item.month),
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: {
                    style: {
                        colors: '#6B7280',
                        fontSize: '12px',
                        fontFamily: 'Inter, sans-serif'
                    }
                }
            },
            yaxis: {
                labels: {
                    style: {
                        colors: '#6B7280',
                        fontSize: '12px',
                        fontFamily: 'Inter, sans-serif'
                    },
                    formatter: function(value) {
                        return 'GH₵ ' + value.toLocaleString();
                    }
                }
            },
            grid: {
                borderColor: '#E5E7EB',
                strokeDashArray: 5,
                xaxis: { lines: { show: false } },
                yaxis: { lines: { show: true } }
            },
            tooltip: {
                theme: 'dark',
                style: {
                    fontSize: '12px',
                    fontFamily: 'Inter, sans-serif'
                },
                y: {
                    formatter: function(value) {
                        return 'GH₵ ' + value.toLocaleString();
                    }
                }
            }
        };

        const revenueChart = new ApexCharts(document.querySelector("#revenueChart"), revenueOptions);
        revenueChart.render();

        // Premium Occupancy Chart with Real Data
        const occupancyData = <?php echo json_encode($daily_occupancy_data); ?>;
        const bookingsData = <?php echo json_encode($daily_bookings_data); ?>;

        // Prepare data arrays for the chart
        const occupancyRates = [];
        const newBookings = [];
        const dayLabels = [];

        // Create arrays for the last 7 days, filling missing days with 0
        const today = new Date();
        for (let i = 6; i >= 0; i--) {
            const date = new Date(today);
            date.setDate(date.getDate() - i);
            const dateStr = date.toISOString().split('T')[0];
            const dayName = date.toLocaleDateString('en-US', { weekday: 'short' });

            dayLabels.push(dayName);

            // Find occupancy data for this date
            const occupancyItem = occupancyData.find(item => item.date === dateStr);
            occupancyRates.push(occupancyItem ? parseFloat(occupancyItem.occupancy_rate) : 0);

            // Find bookings data for this date
            const bookingItem = bookingsData.find(item => item.date === dateStr);
            newBookings.push(bookingItem ? parseInt(bookingItem.new_bookings) : 0);
        }

        const occupancyOptions = {
            series: [
                {
                    name: 'Occupancy Rate',
                    type: 'column',
                    data: occupancyRates
                },
                {
                    name: 'New Bookings',
                    type: 'line',
                    data: newBookings
                }
            ],
            chart: {
                height: 300,
                type: 'line',
                toolbar: { show: false },
                background: 'transparent'
            },
            colors: ['#8B5CF6', '#10B981'],
            stroke: {
                width: [0, 3],
                curve: 'smooth'
            },
            plotOptions: {
                bar: {
                    borderRadius: 4,
                    columnWidth: '60%'
                }
            },
            fill: {
                opacity: [0.8, 1]
            },
            labels: dayLabels,
            markers: {
                size: 6,
                strokeWidth: 2,
                fillOpacity: 1,
                strokeOpacity: 1,
                colors: ['#10B981']
            },
            xaxis: {
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: {
                    style: {
                        colors: '#6B7280',
                        fontSize: '12px',
                        fontFamily: 'Inter, sans-serif'
                    }
                }
            },
            yaxis: [
                {
                    title: { text: 'Occupancy Rate (%)' },
                    labels: {
                        style: {
                            colors: '#6B7280',
                            fontSize: '12px',
                            fontFamily: 'Inter, sans-serif'
                        }
                    }
                },
                {
                    opposite: true,
                    title: { text: 'New Bookings' },
                    labels: {
                        style: {
                            colors: '#6B7280',
                            fontSize: '12px',
                            fontFamily: 'Inter, sans-serif'
                        }
                    }
                }
            ],
            grid: {
                borderColor: '#E5E7EB',
                strokeDashArray: 5
            },
            tooltip: {
                theme: 'dark',
                shared: true,
                intersect: false
            }
        };

        const occupancyChart = new ApexCharts(document.querySelector("#occupancyChart"), occupancyOptions);
        occupancyChart.render();

        // Enhanced Sparkline Charts for KPI Cards
        function createSparkline(elementId, data, color, type = 'line') {
            const options = {
                series: [{ data: data }],
                chart: {
                    type: type,
                    width: '100%',
                    height: 60,
                    sparkline: { enabled: true },
                    background: 'transparent'
                },
                colors: [color],
                stroke: {
                    curve: 'smooth',
                    width: 3
                },
                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 1,
                        opacityFrom: 0.4,
                        opacityTo: 0.1,
                        stops: [0, 90, 100]
                    }
                },
                plotOptions: {
                    bar: {
                        borderRadius: 2,
                        columnWidth: '80%'
                    }
                },
                tooltip: {
                    enabled: true,
                    theme: 'dark',
                    style: {
                        fontSize: '12px',
                        fontFamily: 'Inter, sans-serif'
                    },
                    y: {
                        formatter: function(value) {
                            if (elementId.includes('revenue')) {
                                return 'GH₵ ' + value.toLocaleString();
                            }
                            return value.toString();
                        }
                    }
                }
            };

            const element = document.querySelector(`#${elementId}`);
            if (element) {
                const chart = new ApexCharts(element, options);
                chart.render();
            }
        }

        // Prepare real sparkline data
        const revenueSparklineData = <?php echo json_encode($revenue_sparkline); ?>;
        const bookingsSparklineData = <?php echo json_encode($bookings_sparkline); ?>;
        const occupancySparklineData = <?php echo json_encode($occupancy_sparkline); ?>;
        const guestsSparklineData = <?php echo json_encode($guests_sparkline); ?>;

        // Create arrays for sparklines (last 7 days)
        const revenueValues = [];
        const bookingValues = [];
        const occupancyValues = [];
        const guestValues = [];

        // Fill arrays for the last 7 days
        for (let i = 6; i >= 0; i--) {
            const date = new Date();
            date.setDate(date.getDate() - i);
            const dateStr = date.toISOString().split('T')[0];

            // Revenue data
            const revenueItem = revenueSparklineData.find(item => item.date === dateStr);
            revenueValues.push(revenueItem ? parseFloat(revenueItem.revenue) : 0);

            // Bookings data
            const bookingItem = bookingsSparklineData.find(item => item.date === dateStr);
            bookingValues.push(bookingItem ? parseInt(bookingItem.count) : 0);

            // Occupancy data
            const occupancyItem = occupancySparklineData.find(item => item.date === dateStr);
            occupancyValues.push(occupancyItem ? parseFloat(occupancyItem.occupancy_rate) : 0);

            // Guests data
            const guestItem = guestsSparklineData.find(item => item.date === dateStr);
            guestValues.push(guestItem ? parseInt(guestItem.count) : 0);
        }

        // Create enhanced sparklines for KPI cards with real data
        createSparkline('revenueSparkline', revenueValues, '#10B981', 'area');
        createSparkline('bookingsSparkline', bookingValues, '#3B82F6', 'column');
        createSparkline('occupancySparkline', occupancyValues, '#8B5CF6', 'area');
        createSparkline('satisfactionSparkline', [4.2, 4.1, 4.3, 4.5, 4.4, 4.6, 4.8], '#F59E0B', 'line');

        // Time period selector
        document.querySelectorAll('.time-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                document.querySelectorAll('.time-btn').forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                // Here you would typically reload chart data for the selected period
                console.log('Selected period:', this.dataset.period);
            });
        });

        // Chart controls
        document.querySelectorAll('.chart-control').forEach(btn => {
            btn.addEventListener('click', function() {
                const parent = this.closest('.chart-controls');
                parent.querySelectorAll('.chart-control').forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                // Here you would typically switch chart data
                console.log('Selected chart:', this.dataset.chart);
            });
        });

        // Real-time updates simulation
        setInterval(() => {
            // Simulate real-time data updates
            const indicators = document.querySelectorAll('.status-indicator');
            indicators.forEach(indicator => {
                indicator.style.animation = 'none';
                setTimeout(() => {
                    indicator.style.animation = 'pulse 2s infinite';
                }, 10);
            });
        }, 30000);

        // Add premium interactions
        document.querySelectorAll('.kpi-card').forEach(card => {
            card.addEventListener('mouseenter', function() {
                this.style.transform = 'translateY(-8px) scale(1.02)';
            });

            card.addEventListener('mouseleave', function() {
                this.style.transform = 'translateY(0) scale(1)';
            });
        });

        // Admin Header Functionality
        class AdminHeaderManager {
            constructor() {
                this.settingsBtn = document.getElementById('quickSettingsBtn');
                this.userMenuToggle = document.getElementById('userMenuToggle');
                this.sidebarToggle = document.getElementById('sidebarToggle');
                this.mobileSidebarToggle = document.getElementById('mobileSidebarToggle');
                this.sidebar = document.getElementById('sidebar');
                this.sidebarOverlay = document.getElementById('sidebarOverlay');

                this.init();
            }

            init() {
                // Initialize event listeners
                if (this.settingsBtn) {
                    this.settingsBtn.addEventListener('click', (e) => this.toggleDropdown(e, 'settings'));
                }

                if (this.userMenuToggle) {
                    this.userMenuToggle.addEventListener('click', (e) => {
                        e.stopPropagation();
                        document.body.classList.toggle('user-menu-open');
                    });
                }

                if (this.sidebarToggle) {
                    this.sidebarToggle.addEventListener('click', () => {
                        document.body.classList.toggle('sidebar-collapsed');
                        this.saveSidebarState();
                    });
                }

                if (this.mobileSidebarToggle) {
                    this.mobileSidebarToggle.addEventListener('click', () => {
                        document.body.classList.add('sidebar-show');
                        if (this.sidebarOverlay) {
                            this.sidebarOverlay.style.display = 'block';
                        }
                    });
                }

                if (this.sidebarOverlay) {
                    this.sidebarOverlay.addEventListener('click', () => {
                        document.body.classList.remove('sidebar-show');
                        this.sidebarOverlay.style.display = 'none';
                    });
                }

                // Close dropdowns when clicking outside
                document.addEventListener('click', (e) => {
                    if (!e.target.closest('.action-item')) {
                        this.closeAllDropdowns();
                    }
                });

                // Load initial data
                this.loadSidebarState();
            }

            toggleDropdown(e, type) {
                e.preventDefault();
                e.stopPropagation();
                
                // Close all other dropdowns first
                this.closeAllDropdowns();
                
                // Toggle the clicked dropdown
                const dropdown = document.getElementById(`${type}Dropdown`);
                if (dropdown) {
                    dropdown.classList.toggle('show');
                }
            }

            closeAllDropdowns() {
                document.querySelectorAll('.dropdown-menu.show').forEach(dropdown => {
                    dropdown.classList.remove('show');
                });
            }

            saveSidebarState() {
                const isCollapsed = document.body.classList.contains('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed', isCollapsed);
            }

            loadSidebarState() {
                const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
                if (isCollapsed) {
                    document.body.classList.add('sidebar-collapsed');
                }
                if (diffInSeconds < 86400) return `${Math.floor(diffInSeconds / 3600)} hours ago`;
                return `${Math.floor(diffInSeconds / 86400)} days ago`;
            }

            camelCase(str) {
                return str.replace(/_([a-z])/g, (match, letter) => letter.toUpperCase());
            }

            snakeCase(str) {
                return str.replace(/([A-Z])/g, '_$1').toLowerCase();
            }
        }

        // Initialize Admin Header Manager
        const adminHeader = new AdminHeaderManager();
    </script>
</body>
</html>
