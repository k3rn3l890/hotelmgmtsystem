<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/config.php';
requireAdmin();

// Debugging session management
error_log('DEBUG: Session contents at start of script:');
error_log(print_r($_SESSION, true));

// Clear any existing success messages from session to prevent unwanted popups
if (isset($_SESSION)) {
    // Detailed logging of session cleanup
    $cleaned_keys = [];
    foreach ($_SESSION as $key => $value) {
        if (strpos($key, 'booking_success_') === 0 || 
            strpos($key, 'success_message') === 0 ||
            $key === 'success_message' ||
            $key === 'show_success_message') {
            $cleaned_keys[] = $key;
            unset($_SESSION[$key]);
        }
    }
    
    // Log which keys were cleaned
    if (!empty($cleaned_keys)) {
        error_log('DEBUG: Cleaned session keys: ' . implode(', ', $cleaned_keys));
    }
    
    // Explicitly reset the flag to false by default
    $_SESSION['show_success_message'] = false;
}

// Debugging session contents after cleanup
error_log('DEBUG: Session contents after cleanup:');
error_log(print_r($_SESSION, true));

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
function safeQueryAll($sql, $default = []) {
    $result = fetchAll($sql);
    return $result ?: $default;
}


// Set page title and subtitle
$page_title = "Reservations Management";
$page_subtitle = "Manage and monitor all hotel bookings";

// Include the admin header
require_once 'includes/admin_header.php';

// Handle booking status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $booking_id = (int)$_POST['booking_id'];
    $action = $_POST['action'];
    
    switch ($action) {
        case 'confirm':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'confirmed' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $_SESSION['booking_success'] = "Booking confirmed successfully!";
            break;
        case 'cancel':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'cancelled' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $_SESSION['booking_success'] = "Booking cancelled successfully!";
            break;
        case 'checkin':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'checked_in' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $_SESSION['booking_success'] = "Guest checked in successfully!";
            break;
        case 'checkout':
            $stmt = $pdo->prepare("UPDATE bookings SET booking_status = 'checked_out' WHERE booking_id = ?");
            $stmt->execute([$booking_id]);
            $_SESSION['booking_success'] = "Guest checked out successfully!";
            break;
    }
    
    header("Location: bookings.php");
    exit();
}

// Get success message from session
$success_message = '';
if (isset($_SESSION['booking_success'])) {
    $success_message = $_SESSION['booking_success'];
    unset($_SESSION['booking_success']);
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
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="../assets/images/favicon.png">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    
    <!-- Responsive CSS -->
    <link rel="stylesheet" href="../assets/css/responsive.css">
    
    <!-- Print CSS -->
    <link rel="stylesheet" href="../assets/css/print.css" media="print">
    
    <!-- Animate.css -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
    
    <!-- Custom Admin Styles -->
    <style>
        /* User Menu Dropdown Styles */
        .user-menu {
            position: relative;
            cursor: pointer;
            padding: 8px;
            border-radius: var(--radius-lg);
            transition: all var(--transition-base);
            display: flex;
            align-items: center;
            gap: 12px;
            z-index: var(--z-dropdown);
        }

        .user-menu:hover {
            background: rgba(212, 175, 55, 0.05);
        }

        .user-dropdown {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            width: 320px;
            background: var(--luxury-white);
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-dramatic);
            border: 1px solid rgba(212, 175, 55, 0.1);
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            z-index: calc(var(--z-dropdown) + 1);
            pointer-events: none;
        }

        .user-dropdown.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
            pointer-events: auto;
        }

        .dropdown-arrow {
            transition: transform 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            display: inline-block !important;
        }

        .dropdown-header {
            padding: var(--space-lg);
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.05) 0%, rgba(212, 175, 55, 0.02) 100%);
            border-radius: 1.5rem 1.5rem 0 0;
        }

        .dropdown-menu-items {
            padding: var(--space-md) 0;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            padding: var(--space-md) var(--space-lg);
            color: var(--luxury-text);
            text-decoration: none;
            transition: all var(--transition-base);
        }

        .dropdown-item:hover {
            background: rgba(212, 175, 55, 0.05);
            color: var(--luxury-gold);
        }

        .dropdown-item i {
            margin-right: var(--space-md);
            width: 20px;
            text-align: center;
        }

        .dropdown-divider {
            height: 1px;
            background: rgba(212, 175, 55, 0.1);
            margin: var(--space-sm) 0;
        }

        .dropdown-user-info {
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .dropdown-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            overflow: hidden;
            background: var(--luxury-pearl);
        }

        .dropdown-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .dropdown-avatar-fallback {
            width: 100%;
            height: 100%;
            display: none;
            align-items: center;
            justify-content: center;
            background: var(--luxury-pearl);
            color: var(--luxury-gold);
            font-size: 1.5rem;
        }

        .dropdown-user-details h4 {
            margin: 0;
            font-size: 1rem;
            color: var(--luxury-black);
        }

        .dropdown-user-details p {
            margin: 4px 0;
            font-size: 0.875rem;
            color: var(--luxury-gray);
        }

        .user-badge {
            display: inline-block;
            padding: 2px 8px;
            background: var(--luxury-gold-light);
            color: var(--luxury-gold);
            border-radius: var(--radius-sm);
            font-size: 0.75rem;
            font-weight: 500;
        }

        .item-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            background: var(--luxury-gold);
            color: var(--luxury-white);
            border-radius: 10px;
            font-size: 0.75rem;
            font-weight: 500;
            margin-left: auto;
        }

        .dropdown-item.active {
            background: var(--luxury-gold-light);
            color: var(--luxury-gold);
        }

        .dropdown-item.logout {
            color: var(--accent-ruby);
        }

        .dropdown-item.logout:hover {
            background: rgba(224, 17, 95, 0.05);
            color: var(--accent-ruby);
        }

        /* Fix z-index stacking */
        .executive-topbar {
            z-index: calc(var(--z-dropdown) - 1) !important;
        }

        /* Ensure dropdown is positioned relative to user menu */
        .topbar-right {
            position: relative;
        }

        /* User Menu Container Styles */
        .user-menu-container {
            position: relative;
            margin-left: 16px;
        }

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

        /* Premium Bookings Table - Complete Redesign */
        .premium-bookings-container {
            background: var(--luxury-white);
            border-radius: 16px;
            box-shadow: 
                0 1px 3px rgba(0, 0, 0, 0.12),
                0 1px 2px rgba(0, 0, 0, 0.24);
            border: 1px solid #e5e7eb;
            overflow: hidden;
            position: relative;
        }

        .bookings-table-header {
            background: #1f2937;
            padding: 24px 32px;
            color: #ffffff;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #374151;
        }

        .table-title {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 18px;
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #ffffff;
        }

        .table-title i {
            color: #d4af37;
            font-size: 16px;
        }

        .results-count {
            font-size: 14px;
            color: #9ca3af;
            background: rgba(255, 255, 255, 0.1);
            padding: 8px 16px;
            border-radius: 6px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .bookings-table-wrapper {
            overflow-x: auto;
            max-height: 600px;
            overflow-y: auto;
        }

        .bookings-table-wrapper::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .bookings-table-wrapper::-webkit-scrollbar-track {
            background: #f3f4f6;
        }

        .bookings-table-wrapper::-webkit-scrollbar-thumb {
            background: #d1d5db;
            border-radius: 3px;
        }

        .bookings-table-wrapper::-webkit-scrollbar-thumb:hover {
            background: #9ca3af;
        }

        .premium-bookings-table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            font-size: 14px;
        }

        .premium-bookings-table thead tr {
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .premium-bookings-table th {
            padding: 16px 20px;
            text-align: left;
            border: none;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #374151;
            white-space: nowrap;
        }

        .th-content {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #374151;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .th-content i {
            font-size: 12px;
            color: #6b7280;
        }

        .booking-row {
            border-bottom: 1px solid #f3f4f6;
            transition: background-color 0.2s ease;
        }

        .booking-row:hover {
            background-color: #f9fafb;
        }

        .booking-row:last-child {
            border-bottom: none;
        }

        .premium-bookings-table td {
            padding: 20px;
            border: none;
            vertical-align: top;
            white-space: nowrap;
        }

        /* Column Widths */
        .guest-column { width: 20%; }
        .booking-column { width: 15%; }
        .room-column { width: 18%; }
        .dates-column { width: 15%; }
        .amount-column { width: 12%; }
        .status-column { width: 12%; }
        .actions-column { width: 8%; }

        /* Guest Cell */
        .guest-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .guest-name {
            font-weight: 600;
            color: #111827;
            font-size: 14px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        .guest-email,
        .guest-phone {
            font-size: 13px;
            color: #6b7280;
            word-break: break-all;
        }

        /* Booking Cell */
        .booking-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .booking-id {
            font-weight: 600;
            color: #111827;
            font-size: 14px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        .confirmation-code {
            font-size: 12px;
            color: #6b7280;
            font-family: 'SF Mono', Monaco, 'Cascadia Code', 'Roboto Mono', Consolas, 'Courier New', monospace;
            background: #f3f4f6;
            padding: 4px 8px;
            border-radius: 4px;
            display: inline-block;
        }

        .booking-date {
            font-size: 12px;
            color: #6b7280;
        }

        /* Room Cell */
        .room-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .room-number {
            font-weight: 600;
            color: #111827;
            font-size: 14px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        .room-category {
            font-size: 12px;
            color: #6b7280;
            background: #f3f4f6;
            padding: 4px 8px;
            border-radius: 4px;
            display: inline-block;
        }

        .room-guests {
            font-size: 12px;
            color: #6b7280;
        }

        /* Dates Cell */
        .dates-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .check-in,
        .check-out {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: #111827;
            font-weight: 500;
        }

        .check-in i {
            color: #059669;
            font-size: 10px;
        }

        .check-out i {
            color: #dc2626;
            font-size: 10px;
        }

        .nights {
            font-size: 12px;
            color: #6b7280;
            font-style: italic;
        }

        /* Amount Cell */
        .amount-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
            text-align: center;
        }

        .total-amount {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 16px;
            font-weight: 600;
            color: #059669;
        }

        .rate-info {
            font-size: 12px;
            color: #6b7280;
        }

        /* Status Badges */
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 6px;
            font-weight: 500;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            white-space: nowrap;
        }

        .status-warning {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .status-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .status-info {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #93c5fd;
        }

        .status-primary {
            background: #e9d5ff;
            color: #5b21b6;
            border: 1px solid #c4b5fd;
        }

        .status-danger {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        .status-dark {
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #d1d5db;
        }

        .status-secondary {
            background: #f3f4f6;
            color: #374151;
            border: 1px solid #d1d5db;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 6px;
            justify-content: center;
        }

        .action-btn {
            width: 28px;
            height: 28px;
            border: none;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            cursor: pointer;
            transition: all 0.2s ease;
            color: #ffffff;
        }

        .action-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .action-btn.confirm {
            background: #059669;
        }

        .action-btn.cancel {
            background: #dc2626;
        }

        .action-btn.checkin {
            background: #2563eb;
        }

        .action-btn.checkout {
            background: #7c3aed;
        }

        .action-btn.view {
            background: #6b7280;
        }

        .action-btn.edit {
            background: #d97706;
        }

        /* Error States */
        .error-text {
            color: #dc2626;
            font-style: italic;
            background: #fef2f2;
            padding: 4px 8px;
            border-radius: 4px;
            border: 1px solid #fecaca;
        }

        .error-cell {
            background: #fef2f2;
            color: #dc2626;
            text-align: center;
            padding: 20px;
        }

        /* Professional Empty State */
        .empty-state-bookings {
            padding: 60px 40px;
            text-align: center;
            background: #ffffff;
        }

        .empty-state-icon {
            width: 80px;
            height: 80px;
            margin: 0 auto 24px;
            background: #f3f4f6;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: #9ca3af;
            border: 2px solid #e5e7eb;
        }

        .empty-state-title {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 20px;
            font-weight: 600;
            color: #111827;
            margin-bottom: 12px;
        }

        .empty-state-message {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 32px;
            max-width: 400px;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.5;
        }

        .empty-state-actions {
            display: flex;
            gap: 12px;
            justify-content: center;
        }

        .premium-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            text-decoration: none;
            transition: all 0.2s ease;
            border: 1px solid transparent;
        }

        .premium-btn.primary {
            background: #059669;
            color: #ffffff;
        }

        .premium-btn.primary:hover {
            background: #047857;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        /* Professional Actions Container */
        .premium-actions-container {
            background: #ffffff;
            border-radius: 12px;
            padding: 24px 32px;
            margin-bottom: 32px;
            box-shadow: 
                0 1px 3px rgba(0, 0, 0, 0.12),
                0 1px 2px rgba(0, 0, 0, 0.24);
            border: 1px solid #e5e7eb;
        }

        .actions-header {
            margin-bottom: 20px;
        }

        .actions-title {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 18px;
            font-weight: 600;
            color: #111827;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .actions-title i {
            color: #6b7280;
            font-size: 16px;
        }

        .actions-buttons {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .export-btn {
            background: #6b7280;
            color: #ffffff;
        }

        .export-btn:hover {
            background: #4b5563;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
        }

        .new-booking-btn {
            background: #059669;
            color: #ffffff;
        }

        .new-booking-btn:hover {
            background: #047857;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .premium-bookings-table {
                font-size: 13px;
            }
            
            .premium-bookings-table td,
            .premium-bookings-table th {
                padding: 16px 12px;
            }
        }

        @media (max-width: 768px) {
            .bookings-table-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 16px;
            }
            
            .table-title {
                font-size: 16px;
            }
            
            .results-count {
                align-self: flex-end;
            }
        }

        /* Enhanced Table Row Animations */
        .booking-row {
            transition: background-color 0.2s ease;
        }

        /* Premium Loading States */
        .table-loading {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 60px 40px;
            background: #ffffff;
        }

        .loading-spinner {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
        }

        .loading-spinner i {
            font-size: 24px;
            color: #6b7280;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .loading-text {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            font-size: 14px;
            color: #6b7280;
            font-weight: 500;
        }

        /* Enhanced Status Badge Animations */
        .status-badge {
            transition: all 0.2s ease;
        }

        /* Premium Hover Effects for Table */
        .premium-bookings-table tbody tr:hover {
            background-color: #f9fafb;
        }

        /* Enhanced Action Button Tooltips */
        .action-btn {
            position: relative;
        }

        .action-btn::after {
            content: attr(title);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0, 0, 0, 0.8);
            color: white;
            padding: 6px 8px;
            border-radius: 4px;
            font-size: 12px;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: all 0.2s ease;
            z-index: 1000;
        }

        .action-btn:hover::after {
            opacity: 1;
            visibility: visible;
            transform: translateX(-50%) translateY(-4px);
        }

        /* Premium Table Header Enhancements */
        .bookings-table-header {
            background: #1f2937;
            position: relative;
        }

        /* Enhanced Empty State */
        .empty-state-bookings {
            position: relative;
        }

        /* Add top padding to body content to account for fixed navbar */
        body {
            padding-top: 76px;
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
                            No bookings have been made yet. New reservations will appear here.
                        </p>
                        <div class="empty-state-actions">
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
                                            <span>Guest</span>
                                        </div>
                                    </th>
                                    <th class="booking-column">
                                        <div class="th-content">
                                            <i class="fas fa-calendar"></i>
                                            <span>Booking</span>
                                        </div>
                                    </th>
                                    <th class="room-column">
                                        <div class="th-content">
                                            <i class="fas fa-bed"></i>
                                            <span>Room</span>
                                        </div>
                                    </th>
                                    <th class="dates-column">
                                        <div class="th-content">
                                            <i class="fas fa-clock"></i>
                                            <span>Dates</span>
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
                                            <div class="guest-name">
                                                <?php 
                                                if ($user) {
                                                    echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']);
                                                } else {
                                                    echo '<span class="error-text">Guest #' . $booking['user_id'] . '</span>';
                                                }
                                                ?>
                                            </div>
                                            <div class="guest-email">
                                                <?php echo $user && $user['email'] ? htmlspecialchars($user['email']) : '<span class="error-text">No email</span>'; ?>
                                            </div>
                                            <div class="guest-phone">
                                                <?php echo $user && $user['phone'] ? htmlspecialchars($user['phone']) : 'N/A'; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="booking-cell">
                                        <div class="booking-info">
                                            <div class="booking-id">
                                                <strong>#<?php echo $booking['booking_id']; ?></strong>
                                            </div>
                                            <div class="confirmation-code">
                                                <?php echo $booking['confirmation_code']; ?>
                                            </div>
                                            <div class="booking-date">
                                                <?php echo date('M j, Y', strtotime($booking['booking_date'])); ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="room-cell">
                                        <div class="room-info">
                                            <div class="room-number">
                                                <?php 
                                                if ($room) {
                                                    echo 'Room ' . $room['room_number'];
                                                } else {
                                                    echo '<span class="error-text">Room #' . $booking['room_id'] . '</span>';
                                                }
                                                ?>
                                            </div>
                                            <div class="room-category">
                                                <?php 
                                                if ($category) {
                                                    echo htmlspecialchars($category['category_name']);
                                                } else {
                                                    echo '<span class="error-text">N/A</span>';
                                                }
                                                ?>
                                            </div>
                                            <div class="room-guests">
                                                <?php echo $booking['adults']; ?> adult<?php echo $booking['adults'] != 1 ? 's' : ''; ?><?php echo $booking['children'] > 0 ? ', ' . $booking['children'] . ' child' . ($booking['children'] != 1 ? 'ren' : '') : ''; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="dates-cell">
                                        <div class="dates-info">
                                            <div class="check-in">
                                                <i class="fas fa-sign-in-alt"></i>
                                                <?php echo date('M j', strtotime($booking['check_in_date'])); ?>
                                            </div>
                                            <div class="check-out">
                                                <i class="fas fa-sign-out-alt"></i>
                                                <?php echo date('M j', strtotime($booking['check_out_date'])); ?>
                                            </div>
                                            <div class="nights">
                                                <?php 
                                                $nights = (new DateTime($booking['check_in_date']))->diff(new DateTime($booking['check_out_date']))->days;
                                                echo $nights . ' night' . ($nights != 1 ? 's' : '');
                                                ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="amount-cell">
                                        <div class="amount-info">
                                            <div class="total-amount">
                                                <?php echo formatCurrency($booking['total_amount']); ?>
                                            </div>
                                            <div class="rate-info">
                                                <?php echo formatCurrency($booking['room_rate']); ?>/night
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
                                            <span><?php echo ucfirst($booking['booking_status']); ?></span>
                                        </div>
                                    </td>
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <?php if ($booking['booking_status'] === 'pending'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="confirm">
                                                    <button type="submit" class="action-btn confirm" title="Confirm">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                </form>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="cancel">
                                                    <button type="submit" class="action-btn cancel" title="Cancel" onclick="return confirm('Are you sure?')">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($booking['booking_status'] === 'confirmed'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="checkin">
                                                    <button type="submit" class="action-btn checkin" title="Check In">
                                                        <i class="fas fa-sign-in-alt"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($booking['booking_status'] === 'checked_in'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="booking_id" value="<?php echo $booking['booking_id']; ?>">
                                                    <input type="hidden" name="action" value="checkout">
                                                    <button type="submit" class="action-btn checkout" title="Check Out">
                                                        <i class="fas fa-sign-out-alt"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <button class="action-btn view" title="View" onclick="viewBookingDetails(<?php echo $booking['booking_id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>

                                            <button class="action-btn edit" title="Edit" onclick="editBooking(<?php echo $booking['booking_id']; ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <?php
                                    } catch (Throwable $e) {
                                        echo '<td colspan="7" class="error-cell">Error: ' . htmlspecialchars($e->getMessage()) . '</td>';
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
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- ApexCharts for Premium Charts -->
    <script src="https://cdn.jsdelivr.net/npm/apexcharts@latest"></script>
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
        class AdminHeaderManager {
            constructor() {
                this.init();
            }

            init() {
                this.initializeUserMenu();
            }

            initializeUserMenu() {
                const userMenu = document.querySelector('.user-menu');
                const userDropdown = document.querySelector('.user-dropdown');
                const dropdownArrow = document.querySelector('.dropdown-arrow');

                if (!userMenu || !userDropdown || !dropdownArrow) {
                    console.error('Required elements not found:', {
                        userMenu: !!userMenu,
                        userDropdown: !!userDropdown,
                        dropdownArrow: !!dropdownArrow
                    });
                    return;
                }

                // Toggle dropdown on user menu click
                userMenu.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    const isVisible = userDropdown.classList.contains('show');
                    
                    // Close any other open dropdowns
                    document.querySelectorAll('.dropdown-menu.show').forEach(dropdown => {
                        if (dropdown !== userDropdown) {
                            dropdown.classList.remove('show');
                        }
                    });
                    
                    // Toggle current dropdown
                    userDropdown.classList.toggle('show');
                    dropdownArrow.style.transform = isVisible ? 'rotate(0)' : 'rotate(180deg)';
                });

                // Close dropdown when clicking outside
                document.addEventListener('click', (e) => {
                    if (!userMenu.contains(e.target) && !userDropdown.contains(e.target)) {
                        userDropdown.classList.remove('show');
                        dropdownArrow.style.transform = 'rotate(0)';
                    }
                });

                // Handle keyboard navigation
                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && userDropdown.classList.contains('show')) {
                        userDropdown.classList.remove('show');
                        dropdownArrow.style.transform = 'rotate(0)';
                    }
                });

                // Initialize dropdown as hidden
                userDropdown.classList.remove('show');
                dropdownArrow.style.transform = 'rotate(0)';
            }
        }

        // Initialize Admin Header Manager
        const adminHeader = new AdminHeaderManager();

        // Initialize Bootstrap tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });

        // Initialize Bootstrap dropdowns
        var dropdownElementList = [].slice.call(document.querySelectorAll('[data-bs-toggle="dropdown"]'));
        var dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
            return new bootstrap.Dropdown(dropdownToggleEl);
        });

        // Booking Management Functions
        function viewBookingDetails(bookingId) {
            window.location.href = `edit-room.php?id=${bookingId}`;
        }

        function editBooking(bookingId) {
            window.location.href = `edit-room.php?id=${bookingId}`;
        }

        function exportBookings() {
            window.location.href = `export-bookings.php`;
        }

        // Auto-refresh pending bookings count
        function refreshPendingCount() {
            fetch('api/notifications.php?action=get_pending_count')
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
            form.addEventListener('submit', function() {
                const button = this.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    const icon = button.querySelector('i');
                    if (icon) {
                        icon.className = 'fas fa-spinner fa-spin';
                    }
                }
            });
        });
    </script>
</body>
</html>
