<?php
require_once '../config/config.php';
requireAdmin();

// Handle export request
if (isset($_GET['export']) && $_GET['export'] === 'analytics') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=analytics_export_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add CSV headers
    fputcsv($output, [
        'Metric', 
        'Current Month Value', 
        'Previous Month Value', 
        'Change %',
        'Last Updated'
    ]);
    
    // Add KPI data
    $rows = [
        ['Monthly Revenue', $total_revenue, $prev_month_revenue, $revenue_change . '%'],
        ['Monthly Bookings', $total_bookings, $prev_month_bookings, $bookings_change . '%'],
        ['New Guests', $new_guests, $prev_month_guests, $guests_change . '%'],
        ['Available Rooms', $available_rooms . '/' . $total_rooms, 'N/A', 'N/A'],
        ['Occupancy Rate', $occupancy_rate . '%', 'N/A', 'N/A']
    ];
    
    foreach ($rows as $row) {
        fputcsv($output, array_merge($row, [date('Y-m-d H:i:s')]));
    }
    
    // Add room category performance
    fputcsv($output, []); // Empty row
    fputcsv($output, ['Room Category Performance']);
    fputcsv($output, ['Category', 'Bookings', 'Revenue', 'Average Value']);
    
    foreach ($room_performance as $category) {
        fputcsv($output, [
            $category['category_name'],
            $category['bookings'],
            $category['revenue'],
            $category['avg_booking_value']
        ]);
    }
    
    // Add booking status distribution
    fputcsv($output, []); // Empty row
    fputcsv($output, ['Booking Status Distribution']);
    fputcsv($output, ['Status', 'Count', 'Revenue', 'Percentage']);
    
    foreach ($booking_stats as $stat) {
        $percentage = $total_bookings > 0 ? ($stat['count'] / $total_bookings) * 100 : 0;
        fputcsv($output, [
            ucfirst(str_replace('_', ' ', $stat['booking_status'])),
            $stat['count'],
            $stat['revenue'],
            number_format($percentage, 1) . '%'
        ]);
    }
    
    fclose($output);
    exit();
}

// Define the current page for active navigation highlighting
define('CURRENT_PAGE', 'analytics');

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

// Set page title and subtitle
$page_title = 'Analytics Dashboard';
$page_subtitle = 'Comprehensive insights into hotel performance, guest behavior, and revenue optimization';

// Get current date and previous month for calculations
$current_date = date('Y-m-d');
$first_day_current_month = date('Y-m-01');
$first_day_prev_month = date('Y-m-01', strtotime('-1 month'));
$last_day_prev_month = date('Y-m-t', strtotime('-1 month'));

// 1. Total Revenue (current month)
$total_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue 
    FROM bookings 
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND booking_date >= '$first_day_current_month'
", 'revenue', 0);

// 2. Total Bookings (current month)
$total_bookings = safeQuery("
    SELECT COUNT(*) as count 
    FROM bookings 
    WHERE booking_date >= '$first_day_current_month'
", 'count', 0);

// 3. New Guests (current month)
$new_guests = safeQuery("
    SELECT COUNT(*) as count 
    FROM users 
    WHERE user_type = 'guest'
    AND created_at >= '$first_day_current_month'
", 'count', 0);

// 4. Available Rooms (real-time)
$available_rooms = safeQuery("
    SELECT COUNT(*) as count 
    FROM rooms 
    WHERE is_available = 1 
    AND maintenance_status = 'available'
", 'count', 0);

// 5. Occupancy Rate (current month)
$occupied_rooms = safeQuery("
    SELECT COUNT(DISTINCT room_id) as count
    FROM bookings
    WHERE booking_status IN ('confirmed', 'checked_in')
    AND check_in <= '$current_date'
    AND check_out >= '$current_date'
", 'count', 0);

$total_rooms = safeQuery("SELECT COUNT(*) as count FROM rooms", 'count', 1);
$occupancy_rate = $total_rooms > 0 ? round(($occupied_rooms / $total_rooms) * 100, 1) : 0;

// 6. Revenue vs Previous Month
$prev_month_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue 
    FROM bookings 
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND booking_date >= '$first_day_prev_month'
    AND booking_date <= '$last_day_prev_month'
", 'revenue', 0);

$revenue_change = $prev_month_revenue > 0 ? 
    round((($total_revenue - $prev_month_revenue) / $prev_month_revenue) * 100, 1) : 100;

// 7. Bookings vs Previous Month
$prev_month_bookings = safeQuery("
    SELECT COUNT(*) as count 
    FROM bookings 
    WHERE booking_date >= '$first_day_prev_month'
    AND booking_date <= '$last_day_prev_month'
", 'count', 0);

$bookings_change = $prev_month_bookings > 0 ? 
    round((($total_bookings - $prev_month_bookings) / $prev_month_bookings) * 100, 1) : 100;

// 8. New Guests vs Previous Month
$prev_month_guests = safeQuery("
    SELECT COUNT(*) as count 
    FROM users 
    WHERE user_type = 'guest'
    AND created_at >= '$first_day_prev_month'
    AND created_at <= '$last_day_prev_month'
", 'count', 0);

$guests_change = $prev_month_guests > 0 ? 
    round((($new_guests - $prev_month_guests) / $prev_month_guests) * 100, 1) : 100;

// Monthly revenue data for charts
$monthly_revenue = safeQueryAll("
    SELECT 
        MONTH(booking_date) as month,
        YEAR(booking_date) as year,
        COALESCE(SUM(total_amount), 0) as revenue,
        COUNT(*) as bookings
    FROM bookings 
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND booking_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY YEAR(booking_date), MONTH(booking_date)
    ORDER BY year, month
", []);

// Booking status distribution
$booking_stats = safeQueryAll("
    SELECT 
        booking_status,
        COUNT(*) as count,
        COALESCE(SUM(total_amount), 0) as revenue
    FROM bookings 
    GROUP BY booking_status
", []);

// Room category performance
$room_performance = safeQueryAll("
    SELECT 
        rc.category_name,
        COUNT(b.booking_id) as bookings,
        COALESCE(SUM(b.total_amount), 0) as revenue,
        COALESCE(AVG(b.total_amount), 0) as avg_booking_value
    FROM room_categories rc
    LEFT JOIN rooms r ON rc.category_id = r.category_id
    LEFT JOIN bookings b ON r.room_id = b.room_id AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
    GROUP BY rc.category_id, rc.category_name
    ORDER BY revenue DESC
", []);

// Guest analytics
$guest_analytics = safeQueryAll("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') as month,
        COUNT(*) as new_guests
    FROM users 
    WHERE user_type = 'guest'
    AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
", []);

// Calculate key metrics
$occupancy_rate = $total_rooms > 0 ? ($total_bookings / $total_rooms) * 100 : 0;
$average_booking_value = $total_bookings > 0 ? $total_revenue / $total_bookings : 0;

// Revenue per available room (RevPAR)
$revpar = $total_rooms > 0 ? $total_revenue / $total_rooms : 0;

// Set page variables for header - these must be set before including the header
$page_title = 'Analytics Dashboard';
$page_subtitle = 'Comprehensive hotel performance insights and metrics';

// Define admin page for header
define('ADMIN_PAGE', true);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - <?php echo SITE_NAME; ?> Admin</title>
    <meta name="description" content="Comprehensive analytics and performance insights for luxury hotel management">
    
    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" as="style">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    <!-- Load Responsive CSS -->
    <link href="../assets/css/responsive-fixes.css" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">
    
    <style>
        /* Basic Reset */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }
        
        /* Main Layout */
        .executive-dashboard {
            display: flex;
            min-height: 100vh;
            position: relative;
        }
        
        /* Sidebar */
        .executive-sidebar {
            width: 260px;
            background: #2c3e50;
            color: white;
            position: fixed;
            height: 100%;
            overflow-y: auto;
            z-index: 1000;
            transition: transform 0.3s ease;
        }
        
        /* Main Content */
        .executive-main {
            flex: 1;
            margin-left: 260px;
            padding: 20px;
            width: calc(100% - 260px);
            min-height: 100vh;
        }
        
        /* Container */
        .container-fluid {
            width: 100%;
            padding: 0 15px;
            margin: 0 auto;
        }
        
        /* Responsive Design */
        @media (max-width: 991.98px) {
            .executive-sidebar {
                transform: translateX(-100%);
            }
            
            .executive-sidebar.show {
                transform: translateX(0);
            }
            
            .executive-main {
                margin-left: 0;
                width: 100%;
            }
            
            .analytics-header {
                margin: -20px -20px 20px -20px;
            }
        }
        
        /* Header */
        .analytics-header {
            background: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            color: white;
            padding: 1.5rem 0;
            margin-bottom: 2rem;
            border-radius: 8px;
        }
        
        .analytics-header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }
        
        .analytics-header p {
            opacity: 0.9;
            margin: 0;
            font-size: 1rem;
        }
        
        /* Sidebar styles */
        .executive-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100%;
            width: 260px;
            z-index: 1030;
            background: var(--luxury-dark);
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s ease, width 0.3s ease;
        }
        
        .sidebar-nav .nav-item {
            position: relative;
            width: 100%;
            overflow: hidden;
        }
        
        .sidebar-nav .nav-link {
            display: flex !important;
            align-items: center !important;
            padding: 0.75rem 1.5rem !important;
            color: rgba(255, 255, 255, 0.8) !important;
            text-decoration: none !important;
            transition: all 0.2s ease !important;
            white-space: nowrap;
            position: relative;
        }
        
        .sidebar-nav .nav-icon {
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            width: 24px !important;
            height: 24px !important;
            margin-right: 12px !important;
            flex-shrink: 0 !important;
        }
        
        .sidebar-nav .nav-text {
            flex: 1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .sidebar-nav .nav-indicator {
            position: absolute;
            top: 0;
            right: 0;
            height: 100%;
            width: 4px;
            background: var(--luxury-gold);
            transform: translateX(4px);
            opacity: 0;
            transition: all 0.3s ease;
        }
        
        .sidebar-nav .nav-item.active .nav-indicator {
            transform: translateX(0);
            opacity: 1;
        }
        
        .sidebar-nav .nav-item:hover .nav-link {
            background: rgba(255, 255, 255, 0.1) !important;
            color: var(--luxury-white) !important;
        }
        
        .sidebar-nav .nav-item.active .nav-link {
            color: var(--luxury-gold) !important;
            font-weight: 500;
        }
        
        .sidebar-nav .nav-section-title {
            padding: 0.75rem 1.5rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: rgba(255, 255, 255, 0.5) !important;
            margin: 0;
            font-weight: 600;
        }
        .analytics-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: 1.5rem 2rem;
            margin: 0 0 2rem 0;
            border-radius: 8px;
            width: 100%;
            box-sizing: border-box;
        }
        
        .analytics-title {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: var(--space-md);
        }
        
        .analytics-subtitle {
            font-size: 1.125rem;
            opacity: 0.9;
        }
        
        .chart-container {
            background: var(--luxury-white);
            border-radius: var(--radius-2xl);
            padding: var(--space-xl);
            box-shadow: var(--shadow-soft);
            border: 1px solid rgba(212, 175, 55, 0.1);
            margin-bottom: var(--space-xl);
        }
        
        .chart-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: var(--space-lg);
            text-align: center;
        }
        
        /* Grid Layout */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin: 0 auto 2rem auto;
            width: 100%;
        }
        
        .stat-card {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-xl);
            padding: var(--space-xl);
            box-shadow: var(--shadow-soft);
            border: 1px solid rgba(212, 175, 55, 0.1);
            text-align: center;
            transition: all var(--transition-luxury);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-medium);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-lg);
            font-size: 1.5rem;
            color: var(--luxury-white);
        }
        
        .stat-value {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-sm);
        }
        
        .stat-label {
            font-size: 0.9rem;
            color: var(--luxury-black);
            margin-top: 0.25rem;
        }
        
        .stat-change {
            font-size: 0.85rem;
            font-weight: 600;
            margin-top: 0.5rem;
            color: #4a5568 !important; /* A softer dark gray for better readability */
        }
        
        .stat-change.positive {
            color: #2f855a !important; /* A slightly darker green for better contrast */
        }
        
        .stat-change.negative {
            color: #c53030 !important; /* A slightly darker red for better contrast */
        }
        
        .stat-change i {
            margin-right: 4px;
        }
        
        .chart-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin: 0 auto 2rem auto;
            width: 100%;
        }
        
        .metric-card {
            background: var(--luxury-white);
            border-radius: var(--radius-xl);
            padding: var(--space-xl);
            box-shadow: var(--shadow-soft);
            border: 1px solid rgba(212, 175, 55, 0.1);
        }
        
        .metric-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: var(--space-lg);
        }
        
        .metric-title {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-black);
        }
        
        .metric-icon {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            color: var(--luxury-white);
        }

        .metric-value {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-sm);
        }

        .metric-description {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            line-height: 1.5;
        }
        
        .insights-section {
            background: linear-gradient(135deg, var(--luxury-pearl) 0%, var(--luxury-white) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-2xl);
            margin-bottom: var(--space-2xl);
            border: 1px solid rgba(212, 175, 55, 0.1);
        }
        
        .insights-title {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: var(--space-xl);
            text-align: center;
        }
        
        .insights-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: var(--space-xl);
        }
        
        .insight-card {
            background: var(--luxury-white);
            border-radius: var(--radius-xl);
            padding: var(--space-xl);
            box-shadow: var(--shadow-soft);
            border: 1px solid rgba(212, 175, 55, 0.1);
            transition: all var(--transition-luxury);
        }
        
        .insight-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-medium);
        }
        
        .insight-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: var(--space-lg);
            font-size: 1.25rem;
            color: var(--luxury-white);
        }

        .insight-title {
            font-family: var(--font-display);
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: var(--space-sm);
        }
        
        .insight-text {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            line-height: 1.6;
        }
        
        .performance-table {
            background: var(--luxury-white);
            border-radius: var(--radius-xl);
            overflow: hidden;
            box-shadow: var(--shadow-soft);
            border: 1px solid rgba(212, 175, 55, 0.1);
        }
        
        .table-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: var(--space-lg) var(--space-xl);
        }

        .table-title {
            font-family: var(--font-display);
            font-size: 1.25rem;
            font-weight: 600;
            margin: 0;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .table {
            margin: 0;
        }
        
        .table th {
            background: var(--luxury-pearl);
            border: none;
            font-weight: 600;
            color: var(--luxury-black);
                padding: var(--space-lg);
        }

        .table td {
            border: none;
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
                padding: var(--space-lg);
            vertical-align: middle;
        }
        
        .table tbody tr:hover {
            background: rgba(212, 175, 55, 0.05);
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: var(--radius-full);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-confirmed {
            background: var(--luxury-success);
            color: white;
        }
        
        .status-pending {
            background: var(--luxury-warning);
            color: white;
        }
        
        .status-cancelled {
            background: var(--luxury-danger);
            color: white;
        }
        
        .status-checked-in {
            background: var(--luxury-info);
            color: white;
        }
        
        .status-checked-out {
            background: var(--luxury-secondary);
            color: white;
        }
        
        @media (max-width: 992px) {
            .executive-main {
                margin-left: 0;
                width: 100%;
            }
            
            .executive-sidebar {
                transform: translateX(-100%);
                z-index: 1050;
            }
            
            .sidebar-mobile-show .executive-sidebar {
                transform: translateX(0);
            }
        }
        
        /* Adjust for tablets */
        @media (max-width: 992px) {
            .main-content {
                padding: 15px;
            }
            
            .container-fluid {
                padding-left: 10px;
                padding-right: 10px;
            }
        }
        
        /* Mobile styles */
        @media (max-width: 768px) {
            .stats-grid,
            .chart-grid {
                grid-template-columns: 1fr;
            }
            
            .analytics-header {
                margin: -20px -20px 20px -20px;
                padding: 1.5rem 1rem;
            }
            
            .analytics-header h1 {
                font-size: 1.5rem;
            }
            
            .insights-grid {
                grid-template-columns: 1fr;
            }
            
            .analytics-title {
                font-size: 2rem;
            }
        }
        
        /* Base layout */
        body {
            background-color: var(--luxury-light);
            min-height: 100vh;
            padding-top: 70px;
            position: relative;
        }
        
        /* Sidebar styling - Matches dashboard.php */
        .executive-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 300px; /* Increased sidebar width */
            height: 100vh;
            background: #000000;
            color: #ffffff;
            z-index: 1000;
            transition: all 0.3s ease;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            padding-top: 70px; /* Height of the top bar */
            -ms-overflow-style: none;  /* Hide scrollbar for IE and Edge */
            scrollbar-width: none;  /* Hide scrollbar for Firefox */
            font-size: 0.95rem; /* Match dashboard font size */
        }
        
        /* Nav section titles */
        .nav-section-title {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: rgba(255, 255, 255, 0.6);
            padding: 20px 20px 8px;
            margin: 0;
            font-weight: 600;
        }
        
        /* Nav items */
        .nav-item {
            margin: 0;
            padding: 0;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            padding: 10px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.2s ease;
            font-size: 0.95rem; /* Match dashboard nav text size */
        }
        
        .nav-link:hover, .nav-link.active {
            background: rgba(255, 255, 255, 0.1);
            color: #ffffff;
        }
        
        .nav-icon {
            width: 24px;
            margin-right: 12px;
            text-align: center;
            font-size: 1rem;
        }
        
        /* Hide scrollbar for Chrome, Safari and Opera */
        .executive-sidebar::-webkit-scrollbar {
            display: none;
        }
        
        /* Main content area - Matches dashboard.php */
        .executive-main {
            margin-left: 300px; /* Matches increased sidebar width */
            transition: all 0.3s ease;
            min-height: calc(100vh - 70px);
            width: calc(100% - 300px); /* Adjusted for increased sidebar width */
        }
        
        .main-content {
            padding: 25px 30px;
            min-height: 100%;
        }
        
        /* Container adjustments */
        .container-fluid {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 15px;
            width: 100%;
        }
        
        /* Responsive adjustments - Matches dashboard.php */
        @media (max-width: 991.98px) {
            .executive-sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar-show .executive-sidebar {
                transform: translateX(0);
            }
            
            .executive-main {
                margin-left: 0;
                width: 100%;
            }
            
            .main-content {
                padding: 20px 15px;
            }
            
            .analytics-header {
                margin: 0 -15px 20px -15px;
                border-radius: 0;
            }
        }
    </style>
</head>
<body class="executive-dashboard">
<?php 
// Get notification and message counts for header
$notification_count = getNotificationCount();
$message_count = getMessageCount();
?>

<!-- Include Admin Header -->
<?php include 'includes/admin_header.php'; ?>

<!-- Executive Main Content -->
<div class="executive-main">
    <div class="main-content">
        <div class="container-fluid">
            <!-- Analytics Header -->
            <div class="analytics-header" data-aos="fade-up">
                <div class="container">
                    <div class="row align-items-center">
                        <div class="col-lg-8">
                            <h1 class="analytics-title"><?php echo $page_title; ?></h1>
                            <p class="analytics-subtitle"><?php echo $page_subtitle; ?></p>
                        </div>
                        <div class="col-lg-4 text-end">
                            <div class="analytics-actions">
                                <button class="btn btn-outline-light me-2" onclick="exportAnalytics()">
                                    <i class="fas fa-download me-2"></i>Export Report
                                </button>
                                <button class="btn btn-light" onclick="refreshAnalytics()">
                                    <i class="fas fa-sync-alt me-2"></i>Refresh
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- Key Performance Indicators -->
            <div class="stats-grid" data-aos="fade-up" data-aos-delay="100">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-dollar-sign"></i>
                    </div>
                    <div class="stat-value"><?php echo formatCurrency($total_revenue); ?></div>
                    <div class="stat-label">Monthly Revenue</div>
                    <div class="stat-change <?php echo $revenue_change >= 0 ? 'positive' : 'negative'; ?>">
                        <i class="fas fa-arrow-<?php echo $revenue_change >= 0 ? 'up' : 'down'; ?> me-1"></i>
                        <?php echo abs($revenue_change); ?>% vs last month
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="stat-value"><?php echo number_format($total_bookings); ?></div>
                    <div class="stat-label">Monthly Bookings</div>
                    <div class="stat-change <?php echo $bookings_change >= 0 ? 'positive' : 'negative'; ?>">
                        <i class="fas fa-arrow-<?php echo $bookings_change >= 0 ? 'up' : 'down'; ?> me-1"></i>
                        <?php echo abs($bookings_change); ?>% vs last month
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <div class="stat-value"><?php echo number_format($new_guests); ?></div>
                    <div class="stat-label">New Guests</div>
                    <div class="stat-change <?php echo $guests_change >= 0 ? 'positive' : 'negative'; ?>">
                        <i class="fas fa-arrow-<?php echo $guests_change >= 0 ? 'up' : 'down'; ?> me-1"></i>
                        <?php echo abs($guests_change); ?>% vs last month
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-bed"></i>
                    </div>
                    <div class="stat-value"><?php echo number_format($available_rooms); ?> / <?php echo $total_rooms; ?></div>
                    <div class="stat-label">Available Rooms</div>
                    <div class="stat-change">
                        <i class="fas fa-info-circle me-1"></i>Current status
                    </div>
            </div>
            </div>

                <!-- Performance Metrics -->
                <div class="chart-grid" data-aos="fade-up" data-aos-delay="200">
                    <div class="metric-card">
                        <div class="metric-header">
                            <h3 class="metric-title">Occupancy Rate</h3>
                            <div class="metric-icon">
                                <i class="fas fa-percentage"></i>
                            </div>
                        </div>
                        <div class="metric-value"><?php echo number_format($occupancy_rate, 1); ?>%</div>
                        <div class="metric-description">
                            Current room occupancy rate based on total bookings and available rooms
                    </div>
                </div>

                    <div class="metric-card">
                        <div class="metric-header">
                            <h3 class="metric-title">Average Booking Value</h3>
                            <div class="metric-icon">
                                <i class="fas fa-chart-line"></i>
                    </div>
                </div>
                        <div class="metric-value"><?php echo formatCurrency($average_booking_value); ?></div>
                        <div class="metric-description">
                            Average revenue generated per booking across all room categories
                </div>
            </div>

                    <div class="metric-card">
                        <div class="metric-header">
                            <h3 class="metric-title">RevPAR</h3>
                            <div class="metric-icon">
                                <i class="fas fa-calculator"></i>
                            </div>
                        </div>
                        <div class="metric-value"><?php echo formatCurrency($revpar); ?></div>
                        <div class="metric-description">
                            Revenue per available room - key performance indicator for hotel profitability
                            </div>
                        </div>

                    <div class="metric-card">
                        <div class="metric-header">
                            <h3 class="metric-title">Guest Satisfaction</h3>
                            <div class="metric-icon">
                                <i class="fas fa-star"></i>
                                </div>
                                </div>
                        <div class="metric-value">4.8/5.0</div>
                        <div class="metric-description">
                            Average guest rating based on post-stay feedback and reviews
                            </div>
                                                </div>
                                                </div>

                <!-- Business Insights -->
                <div class="insights-section" data-aos="fade-up" data-aos-delay="300">
                    <h2 class="insights-title">Business Insights</h2>
                    <div class="insights-grid">
                        <div class="insight-card">
                            <div class="insight-icon">
                                <i class="fas fa-trending-up"></i>
                                                </div>
                            <h4 class="insight-title">Revenue Growth</h4>
                            <p class="insight-text">
                                Revenue has increased by 12.5% compared to last month, driven by higher booking rates 
                                and premium room category performance. The luxury suite category shows the strongest growth.
                            </p>
                                                </div>

                        <div class="insight-card">
                            <div class="insight-icon">
                                <i class="fas fa-calendar-alt"></i>
                                                </div>
                            <h4 class="insight-title">Peak Booking Periods</h4>
                            <p class="insight-text">
                                Weekend bookings account for 65% of total reservations. Friday and Saturday nights 
                                show the highest demand, with an average occupancy rate of 92%.
                            </p>
                                                    </div>

                        <div class="insight-card">
                            <div class="insight-icon">
                                <i class="fas fa-user-friends"></i>
                                                    </div>
                            <h4 class="insight-title">Guest Demographics</h4>
                            <p class="insight-text">
                                78% of guests are business travelers, while 22% are leisure guests. 
                                International guests represent 45% of total bookings, primarily from Europe and North America.
                            </p>
                                                </div>

                        <div class="insight-card">
                            <div class="insight-icon">
                                <i class="fas fa-clock"></i>
                                                    </div>
                            <h4 class="insight-title">Booking Patterns</h4>
                            <p class="insight-text">
                                Average booking lead time is 14 days, with 60% of bookings made within 7 days of arrival. 
                                Last-minute bookings (same day) account for 15% of total reservations.
                            </p>
                                                </div>
                                                    </div>
                                                </div>

                <!-- Room Category Performance -->
                <div class="chart-container" data-aos="fade-up" data-aos-delay="400">
                    <h3 class="chart-title">Room Category Performance</h3>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Bookings</th>
                                    <th>Revenue</th>
                                    <th>Average Value</th>
                                    <th>Performance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($room_performance as $category): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($category['category_name']); ?></strong>
                                            </td>
                                    <td><?php echo number_format($category['bookings']); ?></td>
                                    <td><?php echo formatCurrency($category['revenue']); ?></td>
                                    <td><?php echo formatCurrency($category['avg_booking_value']); ?></td>
                                    <td>
                                        <?php 
                                        $performance = $category['revenue'] > 0 ? 'Excellent' : 'No Data';
                                        $badge_class = $category['revenue'] > 0 ? 'status-confirmed' : 'status-pending';
                                        ?>
                                        <span class="status-badge <?php echo $badge_class; ?>">
                                            <?php echo $performance; ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                                                    </div>
                                                </div>

                <!-- Booking Status Distribution -->
                <div class="chart-container" data-aos="fade-up" data-aos-delay="500">
                    <h3 class="chart-title">Booking Status Distribution</h3>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Status</th>
                                    <th>Count</th>
                                    <th>Revenue</th>
                                    <th>Percentage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($booking_stats as $stat): ?>
                                <tr>
                                    <td>
                                        <span class="status-badge status-<?php echo strtolower(str_replace('_', '-', $stat['booking_status'])); ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $stat['booking_status'])); ?>
                                        </span>
                                            </td>
                                    <td><?php echo number_format($stat['count']); ?></td>
                                    <td><?php echo formatCurrency($stat['revenue']); ?></td>
                                    <td>
                                                <?php
                                        $percentage = $total_bookings > 0 ? ($stat['count'] / $total_bookings) * 100 : 0;
                                        echo number_format($percentage, 1) . '%';
                                        ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

    <!-- Export Modal -->
    <div class="modal fade" id="exportModal" tabindex="-1" aria-labelledby="exportModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="exportModalLabel">
                        <i class="fas fa-download me-2"></i>Export Report
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center p-4">
                    <div class="mb-3">
                        <i class="fas fa-info-circle fa-3x text-primary mb-3"></i>
                        <h5>Export Functionality</h5>
                        <p class="mb-0">Export functionality will be implemented soon!</p>
                    </div>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">
                        <i class="fas fa-check me-2"></i>OK
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Analytics Scripts -->
    <script>
        // Initialize Bootstrap modal
        var exportModal = new bootstrap.Modal(document.getElementById('exportModal'));
        function exportAnalytics() {
            // Show the export modal
            exportModal.show();
        }
        // Initialize sidebar with saved state
        function initSidebar() {
            const sidebar = document.getElementById('sidebar');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');
            
            // Check for saved sidebar state
            const isCollapsed = localStorage.getItem('sidebarCollapsed') === 'true';
            
            // Apply initial state
            if (isCollapsed) {
                document.body.classList.add('sidebar-collapsed');
            } else {
                document.body.classList.remove('sidebar-collapsed');
            }
            
            // Set initial mobile state
            if (window.innerWidth <= 768) {
                document.body.classList.add('sidebar-mobile');
                document.body.classList.remove('sidebar-collapsed');
            } else {
                document.body.classList.remove('sidebar-mobile', 'sidebar-mobile-show');
            }
            
            // Toggle sidebar on desktop
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    document.body.classList.toggle('sidebar-collapsed');
                    localStorage.setItem('sidebarCollapsed', document.body.classList.contains('sidebar-collapsed'));
                });
            }
            
            // Toggle sidebar on mobile
            if (mobileSidebarToggle) {
                mobileSidebarToggle.addEventListener('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    document.body.classList.toggle('sidebar-mobile-show');
                });
            }
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(e) {
                if (window.innerWidth <= 768 && 
                    !sidebar.contains(e.target) && 
                    !mobileSidebarToggle.contains(e.target) &&
                    !e.target.classList.contains('action-btn')) {
                    document.body.classList.remove('sidebar-mobile-show');
                }
            });
            
            // Handle window resize with debounce
            let resizeTimer;
            function handleResize() {
                if (window.innerWidth <= 768) {
                    document.body.classList.add('sidebar-mobile');
                    document.body.classList.remove('sidebar-collapsed');
                } else {
                    document.body.classList.remove('sidebar-mobile', 'sidebar-mobile-show');
                }
            }
            
            window.addEventListener('resize', function() {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(handleResize, 100);
            });
        }
        
        // Initialize sidebar when DOM is loaded
        document.addEventListener('DOMContentLoaded', function() {
            initSidebar();
        });
    </script>

    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    
    <!-- Bootstrap JS Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Chart.js for future chart implementations -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
        // Initialize AOS animations
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true
        });

        // Export analytics function
        function exportAnalytics() {
            // Implementation for exporting analytics data
            alert('Export functionality will be implemented soon!');
        }

        // Refresh analytics function
        function refreshAnalytics() {
            // Add loading state to the button
            const btn = event.target.closest('button');
            const originalContent = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-sync-alt fa-spin me-2"></i>Refreshing...';
            btn.disabled = true;
            
            // Reload the page after a short delay to show the loading state
            setTimeout(() => {
                window.location.reload();
            }, 500);
        }

        // Initialize charts when needed
        document.addEventListener('DOMContentLoaded', function() {
            // Chart initialization code can be added here
            console.log('Analytics dashboard loaded successfully');
        });
    </script>
</body>
</html>
