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

// Report Generation Logic
$report_type = $_GET['type'] ?? 'overview';
$date_range = $_GET['range'] ?? '30';
$export_format = $_GET['format'] ?? 'html';

// Date range calculation
$end_date = date('Y-m-d');
$start_date = date('Y-m-d', strtotime("-{$date_range} days"));

// Comprehensive Report Data Collection
$report_data = [
    'overview' => [
        'total_bookings' => safeQuery("SELECT COUNT(*) as count FROM bookings WHERE booking_date BETWEEN ? AND ?", 'count', 0, [$start_date, $end_date]),
        'total_revenue' => safeQuery("SELECT COALESCE(SUM(total_amount), 0) as revenue FROM bookings WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out') AND booking_date BETWEEN ? AND ?", 'revenue', 0, [$start_date, $end_date]),
        'total_guests' => safeQuery("SELECT COUNT(DISTINCT user_id) as count FROM bookings WHERE booking_date BETWEEN ? AND ?", 'count', 0, [$start_date, $end_date]),
        'average_rating' => safeQuery("SELECT COALESCE(AVG(rating), 0) as avg_rating FROM reviews WHERE created_at BETWEEN ? AND ?", 'avg_rating', 0, [$start_date, $end_date])
    ]
];

// Booking Status Distribution
$booking_status_data = safeQueryAll("
    SELECT 
        booking_status,
        COUNT(*) as count,
        COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings 
    WHERE booking_date BETWEEN ? AND ?
    GROUP BY booking_status
    ORDER BY count DESC
", [], [$start_date, $end_date]);

// Room Category Performance
$category_performance = safeQueryAll("
    SELECT 
        rc.category_name,
        COUNT(b.booking_id) as bookings,
        COALESCE(SUM(b.total_amount), 0) as revenue,
        COALESCE(AVG(b.total_amount), 0) as avg_revenue,
        COUNT(DISTINCT b.user_id) as unique_guests
    FROM room_categories rc
    LEFT JOIN rooms r ON rc.category_id = r.category_id
    LEFT JOIN bookings b ON r.room_id = b.room_id 
        AND b.booking_date BETWEEN ? AND ?
        AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
    GROUP BY rc.category_id, rc.category_name
    ORDER BY revenue DESC
", [], [$start_date, $end_date]);

// Guest Analytics
$guest_analytics = safeQueryAll("
    SELECT 
        CONCAT(u.first_name, ' ', u.last_name) as guest_name,
        u.email,
        COUNT(b.booking_id) as total_bookings,
        COALESCE(SUM(b.total_amount), 0) as total_spent,
        COALESCE(AVG(b.total_amount), 0) as avg_booking_value,
        MAX(b.booking_date) as last_booking_date
    FROM users u
    JOIN bookings b ON u.user_id = b.user_id
    WHERE b.booking_date BETWEEN ? AND ?
    AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
    GROUP BY u.user_id
    ORDER BY total_spent DESC
    LIMIT 20
", [], [$start_date, $end_date]);

// Daily Performance Metrics
$daily_metrics = safeQueryAll("
    SELECT 
        DATE(booking_date) as date,
        DATE_FORMAT(booking_date, '%M %d, %Y') as formatted_date,
        COUNT(*) as bookings,
        COALESCE(SUM(total_amount), 0) as revenue,
        COUNT(DISTINCT user_id) as unique_guests
    FROM bookings 
    WHERE booking_date BETWEEN ? AND ?
    AND booking_status IN ('confirmed', 'checked_in', 'checked_out')
    GROUP BY DATE(booking_date)
    ORDER BY date DESC
", [], [$start_date, $end_date]);

// Revenue Trends
$revenue_trends = safeQueryAll("
    SELECT 
        WEEK(booking_date) as week_number,
        YEAR(booking_date) as year,
        COALESCE(SUM(total_amount), 0) as weekly_revenue,
        COUNT(*) as weekly_bookings
    FROM bookings 
    WHERE booking_date BETWEEN ? AND ?
    AND booking_status IN ('confirmed', 'checked_in', 'checked_out')
    GROUP BY YEAR(booking_date), WEEK(booking_date)
    ORDER BY year, week_number
", [], [$start_date, $end_date]);

// Payment Analysis
$payment_analysis = safeQueryAll("
    SELECT 
        p.payment_method,
        p.payment_status,
        COUNT(*) as transaction_count,
        COALESCE(SUM(p.payment_amount), 0) as total_amount
    FROM payments p
    JOIN bookings b ON p.booking_id = b.booking_id
    WHERE b.booking_date BETWEEN ? AND ?
    GROUP BY p.payment_method, p.payment_status
    ORDER BY total_amount DESC
", [], [$start_date, $end_date]);

// Occupancy Analysis
$occupancy_data = safeQueryAll("
    SELECT 
        DATE(check_in_date) as date,
        COUNT(*) as occupied_rooms,
        (SELECT COUNT(*) FROM rooms WHERE is_available = 1) as total_rooms,
        ROUND((COUNT(*) / (SELECT COUNT(*) FROM rooms WHERE is_available = 1)) * 100, 2) as occupancy_rate
    FROM bookings 
    WHERE check_in_date BETWEEN ? AND ?
    AND booking_status IN ('confirmed', 'checked_in', 'checked_out')
    GROUP BY DATE(check_in_date)
    ORDER BY date DESC
", [], [$start_date, $end_date]);

// Get notification and message counts for header
$notification_count = getNotificationCount();
$message_count = getMessageCount();

// Report metadata
$report_metadata = [
    'generated_at' => date('Y-m-d H:i:s'),
    'generated_by' => $_SESSION['first_name'] . ' ' . $_SESSION['last_name'],
    'date_range' => $date_range . ' days',
    'start_date' => $start_date,
    'end_date' => $end_date,
    'total_records' => count($daily_metrics)
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Intelligence Reports Hub - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Advanced business intelligence reports and predictive analytics dashboard">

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
    <!-- Chart.js with advanced plugins -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
    <!-- ApexCharts for advanced visualizations -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@3.44.0/dist/apexcharts.min.js"></script>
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

        /* Reports Page Specific Styles */
        .reports-header {
            background: linear-gradient(135deg, #374151 0%, #1F2937 100%);
            color: var(--luxury-white);
            padding: var(--space-2xl) 0;
            margin-bottom: var(--space-2xl);
        }

        .reports-title {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: var(--space-md);
        }

        .reports-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            margin-bottom: var(--space-lg);
        }

        .report-filters {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-xl);
            border: 1px solid rgba(212, 175, 55, 0.1);
            box-shadow: var(--shadow-luxury);
            margin-bottom: var(--space-2xl);
        }

        .report-card {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-xl);
            border: 1px solid rgba(212, 175, 55, 0.1);
            box-shadow: var(--shadow-luxury);
            margin-bottom: var(--space-xl);
            transition: var(--transition-luxury);
        }

        .report-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-luxury-hover);
        }

        .report-card-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-lg);
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .report-card-title i {
            color: var(--luxury-gold);
        }

        .report-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-lg);
            margin-bottom: var(--space-2xl);
        }

        .summary-metric {
            text-align: center;
            padding: var(--space-lg);
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-xl);
            border: 1px solid rgba(212, 175, 55, 0.1);
            transition: var(--transition-luxury);
        }

        .summary-metric:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-soft);
        }

        .summary-metric .metric-icon {
            width: 50px;
            height: 50px;
            border-radius: var(--radius-full);
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-md);
            font-size: 1.2rem;
        }

        .summary-metric .metric-value {
            font-family: var(--font-display);
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-xs);
        }

        .summary-metric .metric-label {
            color: var(--luxury-gray);
            font-size: 0.875rem;
            font-weight: 600;
        }

        .data-table {
            background: var(--luxury-white);
            border-radius: var(--radius-xl);
            overflow: hidden;
            box-shadow: var(--shadow-soft);
        }

        .data-table th {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            font-weight: 600;
            padding: var(--space-md) var(--space-lg);
            border: none;
        }

        .data-table td {
            padding: var(--space-md) var(--space-lg);
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
        }

        .data-table tbody tr:hover {
            background: rgba(212, 175, 55, 0.05);
        }
        /* Premium Intelligence Reports Styles */
        .intelligence-reports-hub {
            margin-left: 280px;
            min-height: 100vh;
            background: transparent;
        }

        .reports-header-clean {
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

        .intelligence-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
        }

        .intelligence-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .intelligence-controls {
            display: flex;
            gap: 12px;
        }

        .intelligence-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 12px;
            padding: 12px 20px;
            color: var(--luxury-white);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: var(--transition-premium);
            cursor: pointer;
        }

        .intelligence-btn:hover {
            background: var(--gradient-gold);
            border-color: var(--luxury-gold);
            transform: translateY(-2px);
        }

        .intelligence-metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 24px;
            margin-bottom: 48px;
        }

        .intelligence-metric {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--border-radius-lg);
            padding: 32px;
            position: relative;
            overflow: hidden;
            transition: var(--transition-premium);
        }

        .intelligence-metric:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-premium);
            border-color: var(--luxury-gold);
        }

        .intelligence-metric::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-gold);
        }

        .intelligence-metric .metric-icon {
            width: 64px;
            height: 64px;
            background: var(--gradient-gold);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--luxury-white);
            margin-bottom: 24px;
            box-shadow: var(--shadow-glow);
        }

        .intelligence-metric .metric-value {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--luxury-white);
            margin-bottom: 8px;
        }

        .intelligence-metric .metric-label {
            color: var(--luxury-gray-light);
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 16px;
        }

        .intelligence-metric .metric-trend {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .intelligence-metric .metric-trend.positive { color: #10B981; }
        .intelligence-metric .metric-trend.negative { color: #EF4444; }
        .intelligence-metric .metric-trend.neutral { color: var(--luxury-gray-light); }

        .advanced-report-controls {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: var(--border-radius-lg);
            padding: 32px;
            margin-bottom: 48px;
        }

        .controls-header {
            margin-bottom: 24px;
        }

        .controls-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--luxury-white);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .controls-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 24px;
            align-items: end;
        }

        .control-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .control-label {
            color: var(--luxury-gray-light);
            font-size: 0.875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .control-select {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 10px;
            padding: 12px 16px;
            color: var(--luxury-white);
            font-size: 0.875rem;
            transition: all 0.2s ease;
        }

        .control-select:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .control-select option {
            background: var(--luxury-slate);
            color: var(--luxury-white);
        }

        .control-actions {
            display: flex;
            gap: 12px;
        }

        .control-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(212, 175, 55, 0.3);
            border-radius: 10px;
            padding: 12px 20px;
            color: var(--luxury-white);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s ease;
            cursor: pointer;
            flex: 1;
            justify-content: center;
        }

        .control-btn.primary {
            background: var(--gradient-gold);
            border-color: var(--luxury-gold);
        }

        .control-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        .control-btn.primary:hover {
            box-shadow: var(--shadow-glow);
        }

        @media (max-width: 768px) {
            .intelligence-reports-hub {
                margin-left: 0;
            }

            .mobile-sidebar-toggle {
                display: block;
            }

            .header-content {
                padding: 16px 20px;
            }

            .page-title {
                font-size: 1.5rem;
            }

            .user-profile .user-name {
                display: none;
            }

            .intelligence-dashboard {
                padding: 16px;
            }

            .controls-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="premium-reports-dashboard">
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
                <p class="user-role">Intelligence Analyst</p>
                <div class="user-status">
                    <span class="status-indicator"></span>
                    <span class="status-text">Live Reports</span>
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
                    <li class="nav-item active">
                        <a href="reports.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-file-contract"></i>
                            </div>
                            <span class="nav-text">Intelligence Reports</span>
                            <div class="nav-indicator"></div>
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

    <!-- Premium Intelligence Reports Hub -->
    <div class="intelligence-reports-hub">
        <!-- Clean Reports Header -->
        <div class="reports-header-clean">
            <div class="container-fluid">
                <div class="header-content">
                    <div class="header-left">
                        <button class="mobile-sidebar-toggle" id="mobileSidebarToggle">
                            <i class="fas fa-bars"></i>
                        </button>
                        <div class="page-title-section">
                            <h1 class="page-title">Business Reports</h1>
                        </div>
                    </div>

                    <div class="header-right">
                        <div class="header-actions">
                            <button class="action-btn" id="printReportBtn" title="Print Report">
                                <i class="fas fa-print"></i>
                            </button>
                            <button class="action-btn" id="exportReportBtn" title="Export Report">
                                <i class="fas fa-download"></i>
                            </button>
                            <button class="action-btn" id="refreshReportBtn" title="Refresh Data">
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

        <!-- Intelligence Reports Dashboard -->
        <div class="intelligence-dashboard">
            <div class="container-fluid">
                <!-- Report Intelligence Overview -->
                <div class="report-intelligence-section" data-aos="fade-up" data-aos-delay="100">
                    <div class="intelligence-header">
                        <h2 class="intelligence-title">
                            <i class="fas fa-chart-network"></i>
                            Business Overview
                        </h2>
                        <div class="intelligence-controls">
                            <button class="intelligence-btn" id="realtimeToggle" onclick="toggleRealtimeUpdates()">
                                <i class="fas fa-satellite-dish"></i>
                                <span>Live Updates <span id="realtimeStatus" class="badge bg-success">OFF</span></span>
                            </button>

                        </div>
                    </div>

                    <div class="intelligence-metrics-grid">
                        <div class="intelligence-metric primary" data-aos="zoom-in" data-aos-delay="200">
                            <div class="metric-icon">
                                <i class="fas fa-file-contract"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value"><?php echo number_format($report_data['overview']['total_bookings']); ?></div>
                                <div class="metric-label">Total Reports Generated</div>
                                <div class="metric-trend positive">
                                    <i class="fas fa-arrow-up"></i>
                                    <span>+12.5%</span>
                                </div>
                            </div>
                        </div>

                        <div class="intelligence-metric secondary" data-aos="zoom-in" data-aos-delay="300">
                            <div class="metric-icon">
                                <i class="fas fa-brain"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value"><?php echo formatCurrency($report_data['overview']['total_revenue']); ?></div>
                                <div class="metric-label">Revenue Analyzed</div>
                                <div class="metric-trend positive">
                                    <i class="fas fa-trending-up"></i>
                                    <span>Optimized</span>
                                </div>
                            </div>
                        </div>

                        <div class="intelligence-metric tertiary" data-aos="zoom-in" data-aos-delay="400">
                            <div class="metric-icon">
                                <i class="fas fa-users-cog"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value"><?php echo number_format($report_data['overview']['total_guests']); ?></div>
                                <div class="metric-label">Guest Profiles</div>
                                <div class="metric-trend neutral">
                                    <i class="fas fa-database"></i>
                                    <span>Active</span>
                                </div>
                            </div>
                        </div>

                        <div class="intelligence-metric quaternary" data-aos="zoom-in" data-aos-delay="500">
                            <div class="metric-icon">
                                <i class="fas fa-star"></i>
                            </div>
                            <div class="metric-content">
                                <div class="metric-value"><?php echo number_format($report_data['overview']['average_rating'], 1); ?></div>
                                <div class="metric-label">Intelligence Score</div>
                                <div class="metric-trend positive">
                                    <i class="fas fa-check"></i>
                                    <span>Excellent</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Advanced Report Controls -->
                <div class="advanced-report-controls" data-aos="fade-up" data-aos-delay="600">
                    <div class="controls-header">
                        <h2 class="controls-title">
                            <i class="fas fa-sliders-h"></i>
                            Intelligence Controls
                        </h2>
                    </div>

                    <div class="controls-grid">
                        <div class="control-group">
                            <label class="control-label">Report Intelligence</label>
                            <select class="control-select" id="reportType" onchange="updateReport()">
                                <option value="overview" <?php echo $report_type === 'overview' ? 'selected' : ''; ?>>Business Intelligence</option>
                                <option value="revenue" <?php echo $report_type === 'revenue' ? 'selected' : ''; ?>>Revenue Analytics</option>
                                <option value="bookings" <?php echo $report_type === 'bookings' ? 'selected' : ''; ?>>Booking Intelligence</option>
                                <option value="guests" <?php echo $report_type === 'guests' ? 'selected' : ''; ?>>Guest Analytics</option>
                                <option value="occupancy" <?php echo $report_type === 'occupancy' ? 'selected' : ''; ?>>Occupancy Intelligence</option>
                            </select>
                        </div>
                        <div class="control-group">
                            <label class="control-label">Time Intelligence</label>
                            <select class="control-select" id="dateRange" onchange="updateReport()">
                                <option value="7" <?php echo $date_range === '7' ? 'selected' : ''; ?>>Last 7 Days</option>
                                <option value="30" <?php echo $date_range === '30' ? 'selected' : ''; ?>>Last 30 Days</option>
                                <option value="90" <?php echo $date_range === '90' ? 'selected' : ''; ?>>Last 90 Days</option>
                                <option value="365" <?php echo $date_range === '365' ? 'selected' : ''; ?>>Last Year</option>
                            </select>
                        </div>
                        <div class="control-group">
                            <label class="control-label">Export Intelligence</label>
                            <select class="control-select" id="exportFormat">
                                <option value="pdf">PDF Report</option>
                                <option value="excel">Smart Excel</option>
                                <option value="csv">Data Export</option>
                                <option value="json">API Data</option>
                            </select>
                        </div>
                        <div class="control-group">
                            <div class="control-actions">
                                <button class="control-btn primary" onclick="generateReport()">
                                    <i class="fas fa-file-export"></i>
                                    <span>Export</span>
                                </button>
                                <button class="control-btn secondary" onclick="resetFilters()">
                                    <i class="fas fa-undo"></i>
                                    <span>Reset</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Report Summary -->
                <div class="report-summary" data-aos="fade-up" data-aos-delay="200">
                    <div class="summary-metric">
                        <div class="metric-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="metric-value"><?php echo number_format($report_data['overview']['total_bookings']); ?></div>
                        <div class="metric-label">Total Bookings</div>
                    </div>
                    <div class="summary-metric">
                        <div class="metric-icon">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="metric-value"><?php echo formatCurrency($report_data['overview']['total_revenue']); ?></div>
                        <div class="metric-label">Total Revenue</div>
                    </div>
                    <div class="summary-metric">
                        <div class="metric-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="metric-value"><?php echo number_format($report_data['overview']['total_guests']); ?></div>
                        <div class="metric-label">Unique Guests</div>
                    </div>
                    <div class="summary-metric">
                        <div class="metric-icon">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="metric-value"><?php echo number_format($report_data['overview']['average_rating'], 1); ?></div>
                        <div class="metric-label">Average Rating</div>
                    </div>
                </div>

                <!-- Detailed Reports -->
                <div class="row">
                    <div class="col-lg-6">
                        <div class="report-card" data-aos="fade-up" data-aos-delay="300">
                            <h3 class="report-card-title">
                                <i class="fas fa-chart-pie"></i>
                                Booking Status Distribution
                            </h3>
                            <div class="table-responsive">
                                <table class="table data-table">
                                    <thead>
                                        <tr>
                                            <th>Status</th>
                                            <th>Count</th>
                                            <th>Revenue</th>
                                            <th>Percentage</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $total_bookings = array_sum(array_column($booking_status_data, 'count'));
                                        foreach ($booking_status_data as $status):
                                            $percentage = $total_bookings > 0 ? ($status['count'] / $total_bookings) * 100 : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="badge bg-<?php echo $status['booking_status'] === 'confirmed' ? 'success' : ($status['booking_status'] === 'pending' ? 'warning' : 'secondary'); ?>">
                                                    <?php echo ucfirst($status['booking_status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo number_format($status['count']); ?></td>
                                            <td class="text-success fw-bold"><?php echo formatCurrency($status['revenue']); ?></td>
                                            <td><?php echo number_format($percentage, 1); ?>%</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="report-card" data-aos="fade-up" data-aos-delay="400">
                            <h3 class="report-card-title">
                                <i class="fas fa-bed"></i>
                                Room Category Performance
                            </h3>
                            <div class="table-responsive">
                                <table class="table data-table">
                                    <thead>
                                        <tr>
                                            <th>Category</th>
                                            <th>Bookings</th>
                                            <th>Revenue</th>
                                            <th>Avg. Rate</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($category_performance as $category): ?>
                                        <tr>
                                            <td class="fw-bold"><?php echo htmlspecialchars($category['category_name']); ?></td>
                                            <td><?php echo number_format($category['bookings']); ?></td>
                                            <td class="text-success fw-bold"><?php echo formatCurrency($category['revenue']); ?></td>
                                            <td><?php echo formatCurrency($category['avg_revenue']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-12">
                        <div class="report-card" data-aos="fade-up" data-aos-delay="500">
                            <h3 class="report-card-title">
                                <i class="fas fa-users"></i>
                                Top Performing Guests
                            </h3>
                            <div class="table-responsive">
                                <table class="table data-table">
                                    <thead>
                                        <tr>
                                            <th>Guest Name</th>
                                            <th>Email</th>
                                            <th>Total Bookings</th>
                                            <th>Total Spent</th>
                                            <th>Avg. Booking Value</th>
                                            <th>Last Booking</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($guest_analytics as $guest): ?>
                                        <tr>
                                            <td class="fw-bold"><?php echo htmlspecialchars($guest['guest_name']); ?></td>
                                            <td class="text-muted"><?php echo htmlspecialchars($guest['email']); ?></td>
                                            <td><?php echo number_format($guest['total_bookings']); ?></td>
                                            <td class="text-success fw-bold"><?php echo formatCurrency($guest['total_spent']); ?></td>
                                            <td><?php echo formatCurrency($guest['avg_booking_value']); ?></td>
                                            <td><?php echo date('M j, Y', strtotime($guest['last_booking_date'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-12">
                        <div class="report-card" data-aos="fade-up" data-aos-delay="600">
                            <h3 class="report-card-title">
                                <i class="fas fa-chart-line"></i>
                                Daily Performance Metrics
                            </h3>
                            <div class="table-responsive">
                                <table class="table data-table">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Bookings</th>
                                            <th>Revenue</th>
                                            <th>Unique Guests</th>
                                            <th>Avg. Booking Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach (array_slice($daily_metrics, 0, 10) as $metric): ?>
                                        <tr>
                                            <td class="fw-bold"><?php echo $metric['formatted_date']; ?></td>
                                            <td><?php echo number_format($metric['bookings']); ?></td>
                                            <td class="text-success fw-bold"><?php echo formatCurrency($metric['revenue']); ?></td>
                                            <td><?php echo number_format($metric['unique_guests']); ?></td>
                                            <td><?php echo $metric['bookings'] > 0 ? formatCurrency($metric['revenue'] / $metric['bookings']) : formatCurrency(0); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Report Metadata -->
                <div class="row">
                    <div class="col-lg-12">
                        <div class="report-card" data-aos="fade-up" data-aos-delay="700">
                            <h3 class="report-card-title">
                                <i class="fas fa-info-circle"></i>
                                Report Information
                            </h3>
                            <div class="row">
                                <div class="col-md-6">
                                    <p><strong>Generated At:</strong> <?php echo date('F j, Y \a\t g:i A', strtotime($report_metadata['generated_at'])); ?></p>
                                    <p><strong>Generated By:</strong> <?php echo htmlspecialchars($report_metadata['generated_by']); ?></p>
                                    <p><strong>Report Period:</strong> <?php echo $report_metadata['date_range']; ?></p>
                                </div>
                                <div class="col-md-6">
                                    <p><strong>Start Date:</strong> <?php echo date('F j, Y', strtotime($report_metadata['start_date'])); ?></p>
                                    <p><strong>End Date:</strong> <?php echo date('F j, Y', strtotime($report_metadata['end_date'])); ?></p>
                                    <p><strong>Total Records:</strong> <?php echo number_format($report_metadata['total_records']); ?></p>
                                </div>
                            </div>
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

        // Global variables
        let realtimeInterval = null;
        const REAL_TIME_UPDATE_INTERVAL = 30000; // 30 seconds

        // Report functionality
        function updateReport() {
            try {
                const reportType = document.getElementById('reportType').value;
                const dateRange = document.getElementById('dateRange').value;
                window.location.href = `reports.php?type=${encodeURIComponent(reportType)}&range=${encodeURIComponent(dateRange)}`;
            } catch (error) {
                console.error('Error updating report:', error);
                showAlert('error', 'Failed to update report. Please try again.');
            }
        }

        async function generateReport() {
            try {
                const reportType = document.getElementById('reportType').value;
                const dateRange = document.getElementById('dateRange').value;
                const exportFormat = document.getElementById('exportFormat').value;
                
                // Show loading state
                const generateBtn = document.querySelector('.control-btn.primary');
                const originalText = generateBtn.innerHTML;
                generateBtn.disabled = true;
                generateBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Generating...';

                // Simulate API call with timeout
                await new Promise(resolve => setTimeout(resolve, 1500));
                
                // Redirect to download the report
                window.location.href = `reports_export.php?type=${encodeURIComponent(reportType)}&range=${encodeURIComponent(dateRange)}&format=${encodeURIComponent(exportFormat)}`;
                
            } catch (error) {
                console.error('Error generating report:', error);
                showAlert('error', 'Failed to generate report. Please try again.');
            } finally {
                if (generateBtn) {
                    generateBtn.disabled = false;
                    generateBtn.innerHTML = originalText;
                }
            }
        }

        function exportReport() {
            try {
                const reportType = document.getElementById('reportType').value;
                const dateRange = document.getElementById('dateRange').value;
                window.open(`reports_export.php?type=${encodeURIComponent(reportType)}&range=${encodeURIComponent(dateRange)}&format=pdf`, '_blank');
            } catch (error) {
                console.error('Error exporting report:', error);
                showAlert('error', 'Failed to export report. Please try again.');
            }
        }

        function toggleRealtimeUpdates() {
            const realtimeBtn = document.getElementById('realtimeToggle');
            const statusBadge = document.getElementById('realtimeStatus');
            
            if (realtimeInterval) {
                // Turn off realtime updates
                clearInterval(realtimeInterval);
                realtimeInterval = null;
                realtimeBtn.classList.remove('active');
                statusBadge.textContent = 'OFF';
                statusBadge.className = 'badge bg-secondary';
                showAlert('info', 'Live updates disabled');
            } else {
                // Turn on realtime updates
                realtimeInterval = setInterval(updateReport, REAL_TIME_UPDATE_INTERVAL);
                realtimeBtn.classList.add('active');
                statusBadge.textContent = 'ON';
                statusBadge.className = 'badge bg-success';
                showAlert('success', 'Live updates enabled - Refreshing every 30 seconds');
            }
        }

        function resetFilters() {
            try {
                window.location.href = 'reports.php';
            } catch (error) {
                console.error('Error resetting filters:', error);
                showAlert('error', 'Failed to reset filters. Please try again.');
            }
        }

        // Show alert message
        function showAlert(type, message) {
            const alertHtml = `
                <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Create alerts container if it doesn't exist
            let alertsContainer = document.getElementById('alerts-container');
            if (!alertsContainer) {
                alertsContainer = document.createElement('div');
                alertsContainer.id = 'alerts-container';
                document.querySelector('.intelligence-dashboard').prepend(alertsContainer);
            }
            
            // Add alert to container
            alertsContainer.insertAdjacentHTML('afterbegin', alertHtml);
            
            // Auto-remove alert after 5 seconds
            setTimeout(() => {
                const alert = alertsContainer.querySelector('.alert');
                if (alert) {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }
            }, 5000);
        }

        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            // Print functionality
            if (document.getElementById('printReportBtn')) {
                document.getElementById('printReportBtn').addEventListener('click', function() {
                    window.print();
                });
            }

            // Export functionality
            if (document.getElementById('exportReportBtn')) {
                document.getElementById('exportReportBtn').addEventListener('click', exportReport);
            }

            // Refresh functionality
            if (document.getElementById('refreshReportBtn')) {
                document.getElementById('refreshReportBtn').addEventListener('click', function() {
                    // Show loading state
                    const refreshBtn = document.getElementById('refreshReportBtn');
                    const originalHtml = refreshBtn.innerHTML;
                    refreshBtn.disabled = true;
                    refreshBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                    
                    // Reload page after a short delay to show loading state
                    setTimeout(() => {
                        location.reload();
                    }, 500);
                });
            }

            // Initialize tooltips
            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        });
    </script>

    <style>
        .report-meta {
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

        .report-actions .btn {
            border-radius: var(--radius-xl);
            padding: 12px 24px;
            font-weight: 600;
            transition: var(--transition-luxury);
        }

        .report-actions .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        @media print {
            .executive-sidebar,
            .executive-topbar,
            .report-filters,
            .report-actions {
                display: none !important;
            }

            .executive-main {
                margin-left: 0 !important;
                padding-top: 0 !important;
            }

            .report-card {
                break-inside: avoid;
                margin-bottom: var(--space-lg);
            }
        }
    </style>
</body>
</html>
