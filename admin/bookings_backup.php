<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/config.php';
requireAdmin();

// Get database connection
$pdo = getDbConnection();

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
function safeQueryAll($sql, $params = [], $default = []) {
    $result = fetchAll($sql, $params);
    return $result ?: $default;
}

// Handle booking status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $booking_id = (int)$_POST['booking_id'];
    $action = $_POST['action'];
    
    switch ($action) {
        case 'confirm':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'confirmed' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $success_message = "Booking confirmed successfully!";
            break;
        case 'cancel':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'cancelled' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $success_message = "Booking cancelled successfully!";
            break;
        case 'checkin':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'checked_in' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $success_message = "Guest checked in successfully!";
            break;
        case 'checkout':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'checked_out' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $success_message = "Guest checked out successfully!";
            break;
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$date_filter = $_GET['date'] ?? 'all';
$search_query = $_GET['search'] ?? '';

// Build WHERE clause for filters
$where_conditions = [];
$params = [];

if ($status_filter !== 'all') {
    $where_conditions[] = "b.booking_status = ?";
    $params[] = $status_filter;
}

if ($date_filter !== 'all') {
    switch ($date_filter) {
        case 'today':
            $where_conditions[] = "DATE(b.check_in_date) = CURDATE()";
            break;
        case 'tomorrow':
            $where_conditions[] = "DATE(b.check_in_date) = DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
            break;
        case 'this_week':
            $where_conditions[] = "WEEK(b.check_in_date) = WEEK(CURDATE())";
            break;
        case 'this_month':
            $where_conditions[] = "MONTH(b.check_in_date) = MONTH(CURDATE()) AND YEAR(b.check_in_date) = YEAR(CURDATE())";
            break;
    }
}

if (!empty($search_query)) {
    $where_conditions[] = "(COALESCE(u.first_name, '') LIKE ? OR COALESCE(u.last_name, '') LIKE ? OR COALESCE(u.email, '') LIKE ? OR COALESCE(r.room_number, '') LIKE ?)";
    $search_param = "%$search_query%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Debug output for SQL and params
if (isset($_GET['debug']) && $_GET['debug'] == '1') {
    echo '<div style="background:#222;color:#fff;padding:10px;margin:10px 0;font-size:14px;">';
    echo '<strong>DEBUG SQL:</strong><br>';
    echo '<pre>' . htmlspecialchars('
    SELECT 
        b.*, 
        u.first_name, 
        u.last_name, 
        u.email, 
        u.phone, 
        r.room_number, 
        rc.category_name, 
        rc.base_price, 
        DATEDIFF(b.check_out_date, b.check_in_date) as nights, 
        COALESCE(b.payment_status, "unpaid") AS payment_status, 
        CASE 
            WHEN b.booking_status = "confirmed" THEN "Confirmed"
            WHEN b.booking_status = "pending" THEN "Pending"
            WHEN b.booking_status = "cancelled" THEN "Cancelled"
            WHEN b.booking_status = "checked_in" THEN "Checked In"
            WHEN b.booking_status = "checked_out" THEN "Checked Out"
            WHEN b.booking_status = "no_show" THEN "No Show"
            ELSE "Unknown"
        END as status_display
    FROM bookings b
    LEFT JOIN users u ON b.user_id = u.user_id
    LEFT JOIN rooms r ON b.room_id = r.room_id
    LEFT JOIN room_categories rc ON r.category_id = rc.category_id
    ' . $where_clause . '
    ORDER BY b.booking_date DESC, b.check_in_date ASC
');
    echo '</pre>';
    echo '<strong>Params:</strong> ' . json_encode($params) . '<br>';
    
    // Test the query directly
    try {
        $test_query = "
            SELECT 
                b.*, 
                u.first_name, 
                u.last_name, 
                u.email, 
                u.phone, 
                r.room_number, 
                rc.category_name, 
                rc.base_price, 
                DATEDIFF(b.check_out_date, b.check_in_date) as nights, 
                COALESCE(b.payment_status, 'unpaid') AS payment_status,
                CASE 
                    WHEN b.booking_status = 'confirmed' THEN 'Confirmed'
                    WHEN b.booking_status = 'pending' THEN 'Pending'
                    WHEN b.booking_status = 'cancelled' THEN 'Cancelled'
                    WHEN b.booking_status = 'checked_in' THEN 'Checked In'
                    WHEN b.booking_status = 'checked_out' THEN 'Checked Out'
                    WHEN b.booking_status = 'no_show' THEN 'No Show'
                    ELSE 'Unknown'
                END as status_display
            FROM bookings b
            LEFT JOIN users u ON b.user_id = u.user_id
            LEFT JOIN rooms r ON b.room_id = r.room_id
            LEFT JOIN room_categories rc ON r.category_id = rc.category_id
            $where_clause
            ORDER BY b.booking_date DESC, b.check_in_date ASC
        ";
        
        $stmt = $pdo->prepare($test_query);
        $stmt->execute($params);
        $test_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo '<strong>Direct Query Results:</strong> ' . count($test_results) . ' rows<br>';
        if (count($test_results) > 0) {
            echo '<strong>First booking:</strong> ' . json_encode($test_results[0]) . '<br>';
        }
        
        // Test safeQueryAll function
        $safe_results = safeQueryAll($test_query, $params);
        echo '<strong>safeQueryAll Results:</strong> ' . count($safe_results) . ' rows<br>';
        
    } catch (Exception $e) {
        echo '<strong>Query Error:</strong> ' . $e->getMessage() . '<br>';
    }
    
    echo '</div>';
}

// Get all bookings without filters
$bookings = safeQueryAll("
    SELECT 
        b.*, 
        u.first_name, 
        u.last_name, 
        u.email, 
        u.phone, 
        r.room_number, 
        rc.category_name, 
        rc.base_price, 
        DATEDIFF(b.check_out_date, b.check_in_date) as nights, 
        COALESCE(b.payment_status, 'unpaid') AS payment_status,
        CASE 
            WHEN b.booking_status = 'confirmed' THEN 'Confirmed'
            WHEN b.booking_status = 'pending' THEN 'Pending'
            WHEN b.booking_status = 'cancelled' THEN 'Cancelled'
            WHEN b.booking_status = 'checked_in' THEN 'Checked In'
            WHEN b.booking_status = 'checked_out' THEN 'Checked Out'
            WHEN b.booking_status = 'no_show' THEN 'No Show'
            ELSE 'Unknown'
        END as status_display
    FROM bookings b
    LEFT JOIN users u ON b.user_id = u.user_id
    LEFT JOIN rooms r ON b.room_id = r.room_id
    LEFT JOIN room_categories rc ON r.category_id = rc.category_id
    ORDER BY b.booking_date DESC, b.check_in_date ASC
");

// Debug output
if (isset($_GET['debug']) && $_GET['debug'] == '1') {
    echo '<div style="background:#222;color:#fff;padding:10px;margin:10px 0;font-size:14px;">';
    echo '<strong>DEBUG:</strong><br>';
    echo 'Bookings array count: ' . count($bookings) . '<br>';
    echo 'Bookings array: ' . json_encode($bookings) . '<br>';
    echo '</div>';
}

// Get booking statistics
$total_bookings = safeQuery("SELECT COUNT(*) as count FROM bookings", 'count', 0);
$pending_bookings = safeQuery("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'pending'", 'count', 0);
$confirmed_bookings = safeQuery("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'confirmed'", 'count', 0);
$checked_in_today = safeQuery("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'checked_in' AND DATE(check_in_date) = CURDATE()", 'count', 0);
$checking_out_today = safeQuery("SELECT COUNT(*) as count FROM bookings WHERE booking_status = 'checked_in' AND DATE(check_out_date) = CURDATE()", 'count', 0);

// Calculate revenue
$total_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue 
    FROM bookings 
    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
", 'revenue', 0);

$pending_revenue = safeQuery("
    SELECT COALESCE(SUM(total_amount), 0) as revenue 
    FROM bookings 
    WHERE booking_status = 'pending'
", 'revenue', 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservations Management - Hotel Admin</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    
    <style>
        .bookings-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: var(--space-2xl) 0;
            margin-bottom: var(--space-2xl);
            position: relative;
            overflow: hidden;
        }
        
        .bookings-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            animation: shimmer 3s linear infinite;
        }
        
        @keyframes shimmer {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }
        
        .bookings-title {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: var(--space-md);
            position: relative;
            z-index: 2;
        }
        
        .bookings-subtitle {
            font-size: 1.125rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }
        
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-lg);
            margin-bottom: var(--space-2xl);
        }
        
        .stat-card-premium {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-xl);
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            text-align: center;
            transition: all var(--transition-luxury);
            position: relative;
            overflow: hidden;
        }
        
        .stat-card-premium::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            border-radius: var(--radius-2xl) var(--radius-2xl) 0 0;
        }
        
        .stat-card-premium.total::before { background: linear-gradient(90deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%); }
        .stat-card-premium.pending::before { background: linear-gradient(90deg, #F59E0B 0%, #FBBF24 100%); }
        .stat-card-premium.confirmed::before { background: linear-gradient(90deg, #10B981 0%, #34D399 100%); }
        .stat-card-premium.checkin::before { background: linear-gradient(90deg, #8B5CF6 0%, #A78BFA 100%); }
        .stat-card-premium.checkout::before { background: linear-gradient(90deg, #EF4444 0%, #F87171 100%); }
        .stat-card-premium.revenue::before { background: linear-gradient(90deg, #059669 0%, #10B981 100%); }
        
        .stat-card-premium:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-luxury-hover);
        }
        
        .stat-icon-premium {
            width: 60px;
            height: 60px;
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-lg);
            font-size: 1.5rem;
            color: var(--luxury-white);
            box-shadow: var(--shadow-soft);
        }
        
        .stat-card-premium.total .stat-icon-premium { background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%); }
        .stat-card-premium.pending .stat-icon-premium { background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%); }
        .stat-card-premium.confirmed .stat-icon-premium { background: linear-gradient(135deg, #10B981 0%, #34D399 100%); }
        .stat-card-premium.checkin .stat-icon-premium { background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%); }
        .stat-card-premium.checkout .stat-icon-premium { background: linear-gradient(135deg, #EF4444 0%, #F87171 100%); }
        .stat-card-premium.revenue .stat-icon-premium { background: linear-gradient(135deg, #059669 0%, #10B981 100%); }
        
        .stat-value-premium {
            font-family: var(--font-display);
            font-size: 2rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-sm);
        }
        
        .stat-label-premium {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-gray);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* Premium Filters Container */
        .premium-filters-container {
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
            border-radius: var(--radius-2xl);
            padding: 0;
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            overflow: hidden;
            margin-bottom: var(--space-2xl);
        }

        .filters-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            padding: var(--space-xl);
            color: var(--luxury-white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: var(--space-lg);
        }

        .filters-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .filters-actions {
            display: flex;
            gap: var(--space-md);
        }

        .premium-btn {
            display: inline-flex;
            align-items: center;
            gap: var(--space-sm);
            padding: var(--space-md) var(--space-lg);
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            transition: all var(--transition-luxury);
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .premium-btn.export-btn {
            background: rgba(255, 255, 255, 0.2);
            color: var(--luxury-white);
            border: 1px solid rgba(255, 255, 255, 0.3);
        }

        .premium-btn.new-booking-btn {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
            color: var(--luxury-white);
        }

        .premium-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        }

        .premium-btn.primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
        }

        .premium-btn.secondary {
            background: var(--luxury-white);
            color: var(--luxury-gold);
            border: 1px solid rgba(212, 175, 55, 0.2);
        }

        .filters-form {
            padding: var(--space-2xl);
        }

        .filters-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: var(--space-lg);
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: var(--space-sm);
        }

        .filter-label {
            font-weight: 600;
            color: var(--luxury-black);
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .filter-label i {
            color: var(--luxury-gold);
        }

        .filter-input,
        .filter-select {
            padding: var(--space-md);
            border: 2px solid rgba(212, 175, 55, 0.1);
            border-radius: var(--radius-lg);
            font-size: 1rem;
            transition: all var(--transition-luxury);
            background: var(--luxury-white);
        }

        .filter-input:focus,
        .filter-select:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .filter-actions {
            display: flex;
            gap: var(--space-sm);
        }

        .filter-btn {
            display: inline-flex;
            align-items: center;
            gap: var(--space-sm);
            padding: var(--space-md) var(--space-lg);
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            transition: all var(--transition-luxury);
            cursor: pointer;
        }

        .filter-btn.apply {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
        }

        .filter-btn.reset {
            background: var(--luxury-white);
            color: #6B7280;
            border: 1px solid rgba(107, 114, 128, 0.2);
        }

        .filter-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        /* Premium Bookings Container */
        .premium-bookings-container {
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
            border-radius: var(--radius-2xl);
            padding: 0;
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            overflow: hidden;
        }

        .bookings-table-header {
            background: linear-gradient(135deg, #1F2937 0%, #374151 100%);
            padding: var(--space-xl);
            color: var(--luxury-white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: var(--space-lg);
        }

        .table-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .results-count {
            font-size: 0.875rem;
            opacity: 0.9;
        }

        .bookings-table-wrapper {
            overflow-x: auto;
            max-height: 800px;
            overflow-y: auto;
        }

        .premium-bookings-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: var(--luxury-white);
        }

        .premium-bookings-table thead tr {
            background: linear-gradient(135deg, #374151 0%, #4B5563 100%);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .premium-bookings-table th {
            padding: var(--space-lg);
            text-align: left;
            border: none;
            position: relative;
        }

        .premium-bookings-table th:not(:last-child)::after {
            content: '';
            position: absolute;
            right: 0;
            top: 25%;
            height: 50%;
            width: 1px;
            background: rgba(255, 255, 255, 0.1);
        }

        .th-content {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            color: var(--luxury-white);
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .th-content i {
            font-size: 1rem;
            color: var(--luxury-gold);
        }

        .booking-row {
            transition: all var(--transition-luxury);
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
        }

        .booking-row:hover {
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.02) 0%, rgba(212, 175, 55, 0.05) 100%);
            transform: translateX(5px);
        }

        .booking-row:last-child {
            border-bottom: none;
        }

        .premium-bookings-table td {
            padding: var(--space-lg);
            border: none;
            vertical-align: middle;
        }

        /* Guest Cell */
        .guest-info {
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .guest-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 1.5rem;
            box-shadow: var(--shadow-soft);
        }

        .guest-details .guest-name {
            font-family: var(--font-display);
            font-size: 1rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin: 0 0 var(--space-xs) 0;
        }

        .guest-details .guest-email,
        .guest-details .guest-phone {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            margin: 0;
        }

        /* Booking Cell */
        .booking-info .booking-id {
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-xs);
        }

        .booking-info .booking-date,
        .booking-info .confirmation-code {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            margin-bottom: var(--space-xs);
        }

        /* Room Cell */
        .room-info .room-number {
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-xs);
            display: flex;
            align-items: center;
            gap: var(--space-sm);
        }

        .room-info .room-number i {
            color: var(--luxury-gold);
        }

        .room-info .room-category,
        .room-info .room-nights {
            font-size: 0.875rem;
            color: var(--luxury-gray);
            margin-bottom: var,--space-xs);
        }

        /* Dates Cell */
        .dates-info .check-in,
        .dates-info .check-out {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            margin-bottom: var(--space-xs);
            font-size: 0.875rem;
        }

        /* Amount Cell */
        .amount-info {
            text-align: center;
        }

        .amount-info .total-amount {
            font-family: var(--font-display);
            font-size: 1.125rem;
            font-weight: 700;
            color: #10B981;
            margin-bottom: var(--space-sm);
        }

        .badge {
            padding: var(--space-xs) var(--space-sm);
            border-radius: var(--radius-md);
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .badge-success { background: #D1FAE5; color: #065F46; }
        .badge-warning { background: #FEF3C7; color: #92400E; }
        .badge-secondary { background: #F3F4F6; color: #374151; }

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--space-sm);
            padding: var(--space-sm) var(--space-md);
            border-radius: var(--radius-lg);
            font-weight: 600;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .status-warning {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.1) 0%, rgba(251, 191, 36, 0.05) 100%);
            color: #92400E;
            border: 1px solid rgba(245, 158, 11, 0.2);
        }

        .status-success {
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.1) 0%, rgba(52, 211, 153, 0.05) 100%);
            color: #065F46;
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .status-info {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1) 0%, rgba(96, 165, 250, 0.05) 100%);
            color: #1E40AF;
            border: 1px solid rgba(59, 130, 246, 0.2);
        }

        .status-primary {
            background: linear-gradient(135deg, rgba(139, 92, 246, 0.1) 0%, rgba(167, 139, 250, 0.05) 100%);
            color: #5B21B6;
            border: 1px solid rgba(139, 92, 246, 0.2);
        }

        .status-danger {
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.1) 0%, rgba(248, 113, 113, 0.05) 100%);
            color: #991B1B;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .status-dark {
            background: linear-gradient(135deg, rgba(55, 65, 81, 0.1) 0%, rgba(75, 85, 99, 0.05) 100%);
            color: #374151;
            border: 1px solid rgba(55, 65, 81, 0.2);
        }

        .status-secondary {
            background: linear-gradient(135deg, rgba(107, 114, 128, 0.1) 0%, rgba(156, 163, 175, 0.05) 100%);
            color: #374151;
            border: 1px solid rgba(107, 114, 128, 0.2);
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: var(--space-sm);
            justify-content: center;
        }

        .action-btn {
            width: 35px;
            height: 35px;
            border: none;
            border-radius: var(--radius-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
            cursor: pointer;
            transition: all var(--transition-luxury);
            box-shadow: var(--shadow-soft);
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-medium);
        }

        .action-btn.confirm {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
            color: var(--luxury-white);
        }

        .action-btn.cancel {
            background: linear-gradient(135deg, #EF4444 0%, #F87171 100%);
            color: var(--luxury-white);
        }

        .action-btn.checkin {
            background: linear-gradient(135deg, #3B82F6 0%, #60A5FA 100%);
            color: var(--luxury-white);
        }

        .action-btn.checkout {
            background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%);
            color: var(--luxury-white);
        }

        .action-btn.view {
            background: linear-gradient(135deg, #6B7280 0%, #9CA3AF 100%);
            color: var(--luxury-white);
        }

        .action-btn.edit {
            background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
            color: var(--luxury-white);
        }

        /* Empty State */
        .empty-state-bookings {
            text-align: center;
            padding: var(--space-3xl);
        }

        .empty-state-bookings .empty-state-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-xl);
            font-size: 2rem;
            color: var(--luxury-white);
            box-shadow: var(--shadow-soft);
        }

        .empty-state-bookings .empty-state-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-md);
        }

        .empty-state-bookings .empty-state-message {
            font-size: 1rem;
            color: var(--luxury-gray);
            margin-bottom: var(--space-xl);
            max-width: 500px;
            margin-left: auto;
            margin-right: auto;
        }

        .empty-state-actions {
            display: flex;
            gap: var(--space-md);
            justify-content: center;
            flex-wrap: wrap;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .filters-grid {
                grid-template-columns: 1fr;
                gap: var(--space-md);
            }

            .filter-actions {
                justify-content: center;
            }

            .filters-header,
            .bookings-table-header {
                flex-direction: column;
                text-align: center;
            }
        }

        @media (max-width: 768px) {
            .stats-overview {
                grid-template-columns: repeat(2, 1fr);
            }

            .premium-bookings-table {
                font-size: 0.875rem;
            }

            .premium-bookings-table th,
            .premium-bookings-table td {
                padding: var(--space-md);
            }

            .guest-info {
                flex-direction: column;
                text-align: center;
                gap: var(--space-sm);
            }

            .guest-avatar {
                width: 40px;
                height: 40px;
                font-size: 1.25rem;
            }

            .action-buttons {
                flex-wrap: wrap;
            }

            .action-btn {
                width: 30px;
                height: 30px;
                font-size: 0.75rem;
            }
        }

        @media (max-width: 480px) {
            .stats-overview {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="executive-dashboard premium-reservations-dashboard">
    <!-- Executive Admin Layout -->
    <div class="executive-sidebar" id="executiveSidebar">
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
                    <li class="nav-item active">
                        <a href="bookings.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <span class="nav-text">Reservations</span>
                            <?php if ($pending_bookings > 0): ?>
                                <span class="nav-badge"><?php echo $pending_bookings; ?></span>
                            <?php endif; ?>
                            <div class="nav-indicator"></div>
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
                <h1>Reservations Management</h1>
                <p>Comprehensive booking and guest management system</p>
            </div>
        </div>

        <div class="topbar-right">
            <div class="topbar-actions">
                <div class="action-item">
                    <button class="action-btn" id="notificationsBtn" title="Notifications" data-bs-toggle="dropdown">
                        <i class="fas fa-bell"></i>
                        <?php if ($pending_bookings > 0): ?>
                            <span class="notification-badge" id="notificationCount"><?php echo $pending_bookings; ?></span>
                        <?php else: ?>
                            <span class="notification-badge" id="notificationCount" style="display: none;">0</span>
                        <?php endif; ?>
                    </button>
                    <div class="dropdown-menu notification-dropdown" id="notificationDropdown">
                        <div class="dropdown-header">
                            <h6>Notifications</h6>
                            <button class="mark-all-read" id="markAllNotificationsRead">Mark all as read</button>
                        </div>
                        <div class="dropdown-body" id="notificationsList">
                            <div class="loading-spinner">
                                <i class="fas fa-spinner fa-spin"></i>
                                <span>Loading notifications...</span>
                            </div>
                        </div>
                        <div class="dropdown-footer">
                            <a href="notifications.php" class="view-all-link">View all notifications</a>
                        </div>
                    </div>
                </div>
                <div class="action-item">
                    <button class="action-btn" id="messagesBtn" title="Messages" data-bs-toggle="dropdown">
                        <i class="fas fa-envelope"></i>
                        <span class="notification-badge" id="messageCount" style="display: none;">0</span>
                    </button>
                    <div class="dropdown-menu message-dropdown" id="messageDropdown">
                        <div class="dropdown-header">
                            <h6>Messages</h6>
                            <button class="mark-all-read" id="markAllMessagesRead">Mark all as read</button>
                        </div>
                        <div class="dropdown-body" id="messagesList">
                            <div class="loading-spinner">
                                <i class="fas fa-spinner fa-spin"></i>
                                <span>Loading messages...</span>
                            </div>
                        </div>
                        <div class="dropdown-footer">
                            <a href="messages.php" class="view-all-link">View all messages</a>
                        </div>
                    </div>
                </div>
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
            <!-- Success Message -->
            <?php if (isset($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert" data-aos="fade-down">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <!-- Bookings Header -->
            <div class="bookings-header">
                <div class="container">
                    <div class="row">
                        <div class="col-12" data-aos="fade-up">
                            <h1 class="bookings-title">
                                <i class="fas fa-calendar-check me-3"></i>
                                Reservations Management
                            </h1>
                            <p class="bookings-subtitle">
                                Comprehensive booking management and guest services dashboard
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="container">
                <!-- Statistics Overview -->
                <div class="stats-overview" data-aos="fade-up" data-aos-delay="100">
                    <div class="stat-card-premium total">
                        <div class="stat-icon-premium">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($total_bookings); ?></div>
                        <div class="stat-label-premium">Total Bookings</div>
                    </div>

                    <div class="stat-card-premium pending">
                        <div class="stat-icon-premium">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($pending_bookings); ?></div>
                        <div class="stat-label-premium">Pending Review</div>
                    </div>

                    <div class="stat-card-premium confirmed">
                        <div class="stat-icon-premium">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($confirmed_bookings); ?></div>
                        <div class="stat-label-premium">Confirmed</div>
                    </div>

                    <div class="stat-card-premium checkin">
                        <div class="stat-icon-premium">
                            <i class="fas fa-sign-in-alt"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($checked_in_today); ?></div>
                        <div class="stat-label-premium">Check-ins Today</div>
                    </div>

                    <div class="stat-card-premium checkout">
                        <div class="stat-icon-premium">
                            <i class="fas fa-sign-out-alt"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo number_format($checking_out_today); ?></div>
                        <div class="stat-label-premium">Check-outs Today</div>
                    </div>

                    <div class="stat-card-premium revenue">
                        <div class="stat-icon-premium">
                            <i class="fas fa-dollar-sign"></i>
                        </div>
                        <div class="stat-value-premium"><?php echo formatCurrency($total_revenue); ?></div>
                        <div class="stat-label-premium">Total Revenue</div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="premium-actions-container" data-aos="fade-up" data-aos-delay="200">
                    <div class="actions-header">
                        <h3 class="actions-title">
                            <i class="fas fa-cogs"></i>
                            Booking Actions
                        </h3>
                    </div>
                    <div class="actions-buttons">
                        <button class="premium-btn export-btn" onclick="exportBookings()">
                            <i class="fas fa-download"></i>
                            Export Data
                        </button>
                        <button class="premium-btn new-booking-btn" onclick="window.location.href='../booking.php'">
                            <i class="fas fa-plus"></i>
                            New Booking
                        </button>
                    </div>
                </div>

                <!-- Premium Bookings Table -->
                <div class="premium-bookings-container" data-aos="fade-up" data-aos-delay="300">
                    <div class="bookings-table-header">
                        <h3 class="table-title">
                            <i class="fas fa-list-alt"></i>
                            Reservations Overview
                        </h3>
                        <div class="table-info">
                            <span class="results-count">
                                Showing <?php echo count($bookings); ?> of <?php echo $total_bookings; ?> bookings
                            </span>
                        </div>
                    </div>

                    <?php if (empty($bookings)): ?>
                    <div class="empty-state-bookings">
                        <div class="empty-state-icon">
                            <i class="fas fa-calendar-times"></i>
                        </div>
                        <h4 class="empty-state-title">No Bookings Found</h4>
                        <p class="empty-state-message">
                            <?php if (!empty($search_query) || $status_filter !== 'all' || $date_filter !== 'all'): ?>
                                No bookings match your current filters. Try adjusting your search criteria.
                            <?php else: ?>
                                No bookings have been made yet. New reservations will appear here.
                            <?php endif; ?>
                        </p>
                        <div class="empty-state-actions">
                            <?php if (!empty($search_query) || $status_filter !== 'all' || $date_filter !== 'all'): ?>
                                <a href="bookings.php" class="premium-btn secondary">
                                    <i class="fas fa-undo"></i>
                                    Clear Filters
                                </a>
                            <?php endif; ?>
                            <a href="../booking.php" class="premium-btn primary">
                                <i class="fas fa-plus"></i>
                                Create New Booking
                            </a>
                        </div>
                    </div>
                    <?php else: ?>
                    <div class="bookings-table-wrapper">
                        <table class="premium-bookings-table">
                            <thead>
                                <tr>
                                    <th class="guest-column">
                                        <div class="th-content">
                                            <i class="fas fa-user"></i>
                                            <span>Guest Information</span>
                                        </div>
                                    </th>
                                    <th class="booking-column">
                                        <div class="th-content">
                                            <i class="fas fa-calendar"></i>
                                            <span>Booking Details</span>
                                        </div>
                                    </th>
                                    <th class="room-column">
                                        <div class="th-content">
                                            <i class="fas fa-bed"></i>
                                            <span>Accommodation</span>
                                        </div>
                                    </th>
                                    <th class="dates-column">
                                        <div class="th-content">
                                            <i class="fas fa-clock"></i>
                                            <span>Stay Period</span>
                                        </div>
                                    </th>
                                    <th class="amount-column">
                                        <div class="th-content">
                                            <i class="fas fa-dollar-sign"></i>
                                            <span>Amount</span>
                                        </div>
                                    </th>
                                    <th class="status-column">
                                        <div class="th-content">
                                            <i class="fas fa-flag"></i>
                                            <span>Status</span>
                                        </div>
                                    </th>
                                    <th class="actions-column">
                                        <div class="th-content">
                                            <i class="fas fa-cogs"></i>
                                            <span>Actions</span>
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $index => $booking): ?>
                                <tr class="booking-row" data-aos="fade-up" data-aos-delay="<?php echo 50 + ($index * 25); ?>">
                                    <?php
                                    try {
                                        // Fetch user, room, and category data for each booking
                                        $user = fetchOne("SELECT * FROM users WHERE user_id = ?", [$booking['user_id']]);
                                        $room = fetchOne("SELECT * FROM rooms WHERE room_id = ?", [$booking['room_id']]);
                                        $category = $room ? fetchOne("SELECT * FROM room_categories WHERE category_id = ?", [$room['category_id']]) : null;
                                    ?>
                                    <td class="guest-cell">
                                        <div class="guest-info">
                                            <div class="guest-avatar">
                                                <i class="fas fa-user-circle"></i>
                                            </div>
                                            <div class="guest-details">
                                                <h5 class="guest-name">
                                                    <?php 
                                                    if ($user) {
                                                        echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
                                                    } else {
                                                        echo '<span style="color: #dc3545;">Guest #' . $booking['user_id'] . ' (User not found)</span>';
                                                    }
                                                    ?>
                                                </h5>
                                                <p class="guest-email">
                                                    <?php echo $user && $user['email'] ? htmlspecialchars($user['email']) : '<span style="color: #dc3545;">Email not available</span>'; ?>
                                                </p>
                                                <p class="guest-phone">
                                                    <?php echo $user && $user['phone'] ? htmlspecialchars($user['phone']) : 'N/A'; ?>
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="booking-cell">
                                        <div class="booking-info">
                                            <div class="booking-id">
                                                <strong>ID: #<?php echo $booking['booking_id']; ?></strong>
                                            </div>
                                            <div class="booking-date">
                                                Booked: <?php echo date('M j, Y', strtotime($booking['booking_date'])); ?>
                                            </div>
                                            <div class="confirmation-code">
                                                Code: <?php echo $booking['confirmation_code']; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="room-cell">
                                        <div class="room-info">
                                            <div class="room-number">
                                                <i class="fas fa-door-open"></i>
                                                <?php 
                                                if ($room) {
                                                    echo 'Room ' . $room['room_number'];
                                                } else {
                                                    echo '<span style="color: #dc3545;">Room #' . $booking['room_id'] . ' (Room not found)</span>';
                                                }
                                                ?>
                                            </div>
                                            <div class="room-category">
                                                <?php 
                                                if ($category) {
                                                    echo htmlspecialchars($category['category_name']);
                                                } else {
                                                    echo '<span style="color: #dc3545;">Category not found</span>';
                                                }
                                                ?>
                                            </div>
                                            <div class="room-nights">
                                                <?php 
                                                $nights = (new DateTime($booking['check_in_date']))->diff(new DateTime($booking['check_out_date']))->days;
                                                echo $nights . ' night' . ($nights != 1 ? 's' : '');
                                                ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="dates-cell">
                                        <div class="dates-info">
                                            <div class="check-in">
                                                <i class="fas fa-sign-in-alt text-success"></i>
                                                <?php echo date('M j, Y', strtotime($booking['check_in_date'])); ?>
                                            </div>
                                            <div class="check-out">
                                                <i class="fas fa-sign-out-alt text-danger"></i>
                                                <?php echo date('M j, Y', strtotime($booking['check_out_date'])); ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="amount-cell">
                                        <div class="amount-info">
                                            <div class="total-amount">
                                                <?php echo formatCurrency($booking['total_amount']); ?>
                                            </div>
                                            <div class="payment-status">
                                                <?php $payment_status = $booking['payment_status'] ?? 'unpaid'; ?>
                                                <?php if ($payment_status === 'paid'): ?>
                                                    <span class="badge badge-success">Paid</span>
                                                <?php elseif ($payment_status === 'pending'): ?>
                                                    <span class="badge badge-warning">Pending</span>
                                                <?php else: ?>
                                                    <span class="badge badge-secondary">Unpaid</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="status-cell">
                                        <?php
                                        $status_class = '';
                                        $status_icon = '';
                                        switch ($booking['booking_status']) {
                                            case 'pending':
                                                $status_class = 'warning';
                                                $status_icon = 'fa-clock';
                                                break;
                                            case 'confirmed':
                                                $status_class = 'success';
                                                $status_icon = 'fa-check-circle';
                                                break;
                                            case 'checked_in':
                                                $status_class = 'info';
                                                $status_icon = 'fa-sign-in-alt';
                                                break;
                                            case 'checked_out':
                                                $status_class = 'primary';
                                                $status_icon = 'fa-sign-out-alt';
                                                break;
                                            case 'cancelled':
                                                $status_class = 'danger';
                                                $status_icon = 'fa-times-circle';
                                                break;
                                            case 'no_show':
                                                $status_class = 'dark';
                                                $status_icon = 'fa-user-times';
                                                break;
                                            default:
                                                $status_class = 'secondary';
                                                $status_icon = 'fa-question-circle';
                                        }
                                        ?>
                                        <div class="status-badge status-<?php echo $status_class; ?>">
                                            <i class="fas <?php echo $status_icon; ?>"></i>
                                            <span>
                                                <?php
                                                switch ($booking['booking_status']) {
                                                    case 'confirmed': echo 'Confirmed'; break;
                                                    case 'pending': echo 'Pending'; break;
                                                    case 'cancelled': echo 'Cancelled'; break;
                                                    case 'checked_in': echo 'Checked In'; break;
                                                    case 'checked_out': echo 'Checked Out'; break;
                                                    case 'no_show': echo 'No Show'; break;
                                                    default: echo 'Unknown';
                                                }
                                                ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <?php if ($booking['booking_status'] === 'pending'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="confirm">
                                                    <button type="submit" class="action-btn confirm" title="Confirm Booking">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                </form>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="cancel">
                                                    <button type="submit" class="action-btn cancel" title="Cancel Booking" onclick="return confirm('Are you sure you want to cancel this booking?')">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($booking['booking_status'] === 'confirmed'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="checkin">
                                                    <button type="submit" class="action-btn checkin" title="Check In Guest">
                                                        <i class="fas fa-sign-in-alt"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($booking['booking_status'] === 'checked_in'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="checkout">
                                                    <button type="submit" class="action-btn checkout" title="Check Out Guest">
                                                        <i class="fas fa-sign-out-alt"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <button class="action-btn view" title="View Details" onclick="viewBookingDetails(<?php echo $booking['booking_id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>

                                            <button class="action-btn edit" title="Edit Booking" onclick="editBooking(<?php echo $booking['booking_id']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <?php
                                    } catch (Throwable $e) {
                                        echo '<td colspan="7" style="color:#dc3545;padding:10px;">Error rendering booking ID #' . $booking['booking_id'] . ': ' . htmlspecialchars($e->getMessage()) . '</td>';
                                    }
                                    ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true
        });

        // User Menu Dropdown Functionality
        const userMenuToggle = document.getElementById('userMenuToggle');
        const userDropdown = document.getElementById('userDropdown');
        const dropdownArrow = document.getElementById('dropdownArrow');

        if (userMenuToggle && userDropdown && dropdownArrow) {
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

            document.addEventListener('click', function(e) {
                if (userMenuToggle && userDropdown && !userMenuToggle.contains(e.target)) {
                    userDropdown.classList.remove('show');
                    if (dropdownArrow) {
                        dropdownArrow.style.transform = 'rotate(0deg)';
                    }
                }
            });

            if (userDropdown) {
                userDropdown.addEventListener('click', function(e) {
                    e.stopPropagation();
                });
            }
        }

        // Booking Management Functions
        function viewBookingDetails(bookingId) {
            // Create modal or redirect to booking details page
            alert('View booking details for ID: ' + bookingId + '\n\nThis would open a detailed view of the booking.');
        }

        function editBooking(bookingId) {
            // Redirect to edit booking page
            alert('Edit booking ID: ' + bookingId + '\n\nThis would open the booking edit form.');
        }

        function exportBookings() {
            // Export bookings data
            alert('Export bookings data\n\nThis would generate and download a CSV/Excel file with booking data.');
        }

        // Auto-refresh pending bookings count
        function refreshPendingCount() {
            fetch('api/get_pending_count.php')
                .then(response => response.json())
                .then(data => {
                    const badge = document.querySelector('.nav-badge');
                    const notificationBadge = document.querySelector('.notification-badge');

                    if (data.count > 0) {
                        if (badge) badge.textContent = data.count;
                        if (notificationBadge) notificationBadge.textContent = data.count;
                    } else {
                        if (badge) badge.style.display = 'none';
                        if (notificationBadge) notificationBadge.style.display = 'none';
                    }
                })
                .catch(error => console.log('Error refreshing pending count:', error));
        }

        // Refresh every 30 seconds
        setInterval(refreshPendingCount, 30000);

        // Form submission with loading state
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function(e) {
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

                    // Re-enable after 3 seconds as fallback
                    setTimeout(() => {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = submitBtn.getAttribute('data-original-html') || submitBtn.innerHTML;
                    }, 3000);
                }
            });
        });

        // Store original button HTML for restoration
        document.querySelectorAll('button[type="submit"]').forEach(btn => {
            btn.setAttribute('data-original-html', btn.innerHTML);
        });

        // Admin Header Functionality
        class AdminHeaderManager {
            constructor() {
                this.notificationBtn = document.getElementById('notificationsBtn');
                this.messageBtn = document.getElementById('messagesBtn');
                this.settingsBtn = document.getElementById('quickSettingsBtn');
                this.lastUpdate = 0;
                this.updateInterval = 30000; // 30 seconds

                this.init();
            }

            init() {
                this.setupEventListeners();
                this.loadInitialData();
                this.startPeriodicUpdates();
            }

            setupEventListeners() {
                // Notifications
                if (this.notificationBtn) {
                    this.notificationBtn.addEventListener('click', () => {
                        this.loadNotifications();
                    });
                }

                // Messages
                if (this.messageBtn) {
                    this.messageBtn.addEventListener('click', () => {
                        this.loadMessages();
                    });
                }

                // Settings
                if (this.settingsBtn) {
                    this.settingsBtn.addEventListener('click', () => {
                        this.loadSettings();
                    });
                }

                // Mark all as read buttons
                document.addEventListener('click', (e) => {
                    if (e.target.id === 'markAllNotificationsRead') {
                        this.markAllNotificationsRead();
                    }
                    if (e.target.id === 'markAllMessagesRead') {
                        this.markAllMessagesRead();
                    }
                });

                // Setting toggles
                document.addEventListener('change', (e) => {
                    if (e.target.matches('.setting-control input[type="checkbox"]')) {
                        this.toggleSetting(e.target);
                    }
                });
            }

            async loadNotifications() {
                const dropdown = document.getElementById('notificationsList');
                if (!dropdown) return;

                try {
                    const response = await fetch('api/notifications.php?action=get_notifications');
                    const data = await response.json();

                    if (data.success) {
                        this.renderNotifications(data.notifications);
                        this.updateNotificationCount(data.count);
                    }
                } catch (error) {
                    console.error('Error loading notifications:', error);
                    dropdown.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p>Error loading notifications</p></div>';
                }
            }

            async loadMessages() {
                const dropdown = document.getElementById('messagesList');
                if (!dropdown) return;

                try {
                    const response = await fetch('api/notifications.php?action=get_messages');
                    const data = await response.json();

                    if (data.success) {
                        this.renderMessages(data.messages);
                        this.updateMessageCount(data.count);
                    }
                } catch (error) {
                    console.error('Error loading messages:', error);
                    dropdown.innerHTML = '<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p>Error loading messages</p></div>';
                }
            }

            async loadSettings() {
                try {
                    const response = await fetch('api/notifications.php?action=get_settings');
                    const data = await response.json();

                    if (data.success) {
                        this.updateSettingsUI(data.settings);
                    }
                } catch (error) {
                    console.error('Error loading settings:', error);
                }
            }

            renderNotifications(notifications) {
                const container = document.getElementById('notificationsList');
                if (!container) return;

                if (notifications.length === 0) {
                    container.innerHTML = '<div class="empty-state"><i class="fas fa-bell"></i><p>No new notifications</p></div>';
                    return;
                }

                const html = notifications.map(notification => `
                    <div class="notification-item ${notification.is_read ? '' : 'unread'}" data-type="${notification.type}" data-id="${notification.reference_id}">
                        <div class="notification-content">
                            <div class="notification-icon ${notification.type}">
                                <i class="fas fa-${this.getNotificationIcon(notification.type)}"></i>
                            </div>
                            <div class="notification-text">
                                <div class="notification-title">${notification.title}</div>
                                <div class="notification-message">${notification.message}</div>
                                <div class="notification-time">${this.timeAgo(notification.created_at)}</div>
                            </div>
                        </div>
                    </div>
                `).join('');

                container.innerHTML = html;

                // Add click handlers
                container.querySelectorAll('.notification-item').forEach(item => {
                    item.addEventListener('click', () => {
                        this.markNotificationAsRead(item.dataset.type, item.dataset.id);
                        item.classList.remove('unread');
                    });
                });
            }

            renderMessages(messages) {
                const container = document.getElementById('messagesList');
                if (!container) return;

                if (messages.length === 0) {
                    container.innerHTML = '<div class="empty-state"><i class="fas fa-envelope"></i><p>No new messages</p></div>';
                    return;
                }

                const html = messages.map(message => `
                    <div class="message-item ${message.is_read ? '' : 'unread'}" data-type="${message.type}" data-id="${message.reference_id}">
                        <div class="message-content">
                            <div class="message-icon ${message.type}">
                                <i class="fas fa-${this.getMessageIcon(message.type)}"></i>
                            </div>
                            <div class="message-text">
                                <div class="message-title">${message.sender_name}</div>
                                <div class="message-preview">${message.subject}</div>
                                <div class="message-time">${this.timeAgo(message.created_at)}</div>
                            </div>
                        </div>
                    </div>
                `).join('');

                container.innerHTML = html;
            }

            updateSettingsUI(settings) {
                Object.keys(settings).forEach(key => {
                    const checkbox = document.getElementById(this.camelCase(key));
                    if (checkbox) {
                        checkbox.checked = settings[key];
                    }
                });
            }

            async toggleSetting(checkbox) {
                const setting = this.snakeCase(checkbox.id);
                const value = checkbox.checked;

                try {
                    const response = await fetch('api/notifications.php?action=toggle_setting', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ setting, value })
                    });

                    const data = await response.json();
                    if (!data.success) {
                        checkbox.checked = !value; // Revert on error
                        console.error('Error updating setting:', data.error);
                    }
                } catch (error) {
                    checkbox.checked = !value; // Revert on error
                    console.error('Error updating setting:', error);
                }
            }

            async markNotificationAsRead(type, id) {
                try {
                    await fetch('api/notifications.php?action=mark_notification_read', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({ type, id })
                    });
                } catch (error) {
                    console.error('Error marking notification as read:', error);
                }
            }

            async markAllNotificationsRead() {
                this.loadNotifications();
            }

            async markAllMessagesRead() {
                this.loadMessages();
            }

            updateNotificationCount(count) {
                const badge = document.getElementById('notificationCount');
                if (badge) {
                    if (count > 0) {
                        badge.textContent = count;
                        badge.style.display = 'inline';
                    } else {
                        badge.style.display = 'none';
                    }
                }
            }

            updateMessageCount(count) {
                const badge = document.getElementById('messageCount');
                if (badge) {
                    if (count > 0) {
                        badge.textContent = count;
                        badge.style.display = 'inline';
                    } else {
                        badge.style.display = 'none';
                    }
                }
            }

            loadInitialData() {
                this.loadSettings();
            }

            startPeriodicUpdates() {
                setInterval(() => {
                    this.updateCounts();
                }, this.updateInterval);
            }

            async updateCounts() {
                try {
                    const [notificationsResponse, messagesResponse] = await Promise.all([
                        fetch('api/notifications.php?action=get_notifications'),
                        fetch('api/notifications.php?action=get_messages')
                    ]);

                    const [notificationsData, messagesData] = await Promise.all([
                        notificationsResponse.json(),
                        messagesResponse.json()
                    ]);

                    if (notificationsData.success) {
                        this.updateNotificationCount(notificationsData.count);
                    }

                    if (messagesData.success) {
                        this.updateMessageCount(messagesData.count);
                    }
                } catch (error) {
                    console.error('Error updating counts:', error);
                }
            }

            getNotificationIcon(type) {
                const icons = {
                    booking: 'calendar-plus',
                    review: 'star',
                    payment: 'credit-card',
                    system: 'cog'
                };
                return icons[type] || 'bell';
            }

            getMessageIcon(type) {
                const icons = {
                    guest_inquiry: 'user',
                    review_response: 'star',
                    system: 'cog'
                };
                return icons[type] || 'envelope';
            }

            timeAgo(dateString) {
                const now = new Date();
                const date = new Date(dateString);
                const diffInSeconds = Math.floor((now - date) / 1000);

                if (diffInSeconds < 60) return 'just now';
                if (diffInSeconds < 3600) return `${Math.floor(diffInSeconds / 60)} minutes ago`;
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
