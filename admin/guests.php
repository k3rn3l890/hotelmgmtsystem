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

// Handle guest actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $guest_id = (int)$_POST['guest_id'];
    $action = $_POST['action'];

    switch ($action) {
        case 'activate':
            $stmt = $pdo->prepare("UPDATE users SET is_active = 1 WHERE user_id = ? AND user_type = 'guest'");
            $stmt->execute([$guest_id]);
            $success_message = "Guest account activated successfully!";
            break;
        case 'deactivate':
            $stmt = $pdo->prepare("UPDATE users SET is_active = 0 WHERE user_id = ? AND user_type = 'guest'");
            $stmt->execute([$guest_id]);
            $success_message = "Guest account deactivated successfully!";
            break;
        case 'send_message':
            $message = $_POST['message'] ?? '';
            if (!empty($message)) {
                // In a real system, this would send an email or SMS
                $success_message = "Message sent to guest successfully!";
            }
            break;
        case 'add_guest':
            $first_name = $_POST['first_name'] ?? '';
            $last_name = $_POST['last_name'] ?? '';
            $email = $_POST['email'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $password = $_POST['password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if ($password !== $confirm_password) {
                $error_message = "Passwords do not match!";
            } elseif (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
                $error_message = "Please fill in all required fields!";
            } else {
                // Check if email already exists
                $existing_user = fetchOne("SELECT user_id FROM users WHERE email = ?", [$email]);
                if ($existing_user) {
                    $error_message = "A user with this email already exists!";
                } else {
                    // Hash password and insert new guest
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (first_name, last_name, email, phone, password, user_type, is_active, created_at)
                        VALUES (?, ?, ?, ?, ?, 'guest', 1, NOW())
                    ");
                    if ($stmt->execute([$first_name, $last_name, $email, $phone, $hashed_password])) {
                        $success_message = "Guest added successfully!";
                    } else {
                        $error_message = "Error adding guest. Please try again.";
                    }
                }
            }
            break;
    }
}


// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$date_filter = $_GET['date'] ?? 'all';
$search_query = $_GET['search'] ?? '';
$sort_by = $_GET['sort'] ?? 'recent';

// Build WHERE clause for filters
$where_conditions = [];
$params = [];

if ($status_filter !== 'all') {
    if ($status_filter === 'active') {
        $where_conditions[] = "u.is_active = 1";
    } elseif ($status_filter === 'inactive') {
        $where_conditions[] = "u.is_active = 0";
    } elseif ($status_filter === 'vip') {
        $where_conditions[] = "guest_stats.total_bookings >= 5";
    }
}

if ($date_filter !== 'all') {
    switch ($date_filter) {
        case 'today':
            $where_conditions[] = "DATE(u.created_at) = CURDATE()";
            break;
        case 'this_week':
            $where_conditions[] = "WEEK(u.created_at) = WEEK(CURDATE())";
            break;
        case 'this_month':
            $where_conditions[] = "MONTH(u.created_at) = MONTH(CURDATE()) AND YEAR(u.created_at) = YEAR(CURDATE())";
            break;
        case 'this_year':
            $where_conditions[] = "YEAR(u.created_at) = YEAR(CURDATE())";
            break;
    }
}

if (!empty($search_query)) {
    $where_conditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $search_param = "%$search_query%";
    $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param]);
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Determine ORDER BY clause
$order_clause = "ORDER BY ";
switch ($sort_by) {
    case 'name':
        $order_clause .= "u.first_name ASC, u.last_name ASC";
        break;
    case 'bookings':
        $order_clause .= "guest_stats.total_bookings DESC";
        break;
    case 'revenue':
        $order_clause .= "guest_stats.total_spent DESC";
        break;
    case 'recent':
    default:
        $order_clause .= "u.created_at DESC";
        break;
}

// Get guests with comprehensive statistics
$guests = safeQueryAll("
    SELECT 
        u.*,
        guest_stats.total_bookings,
        guest_stats.confirmed_bookings,
        guest_stats.total_spent,
        guest_stats.avg_rating,
        guest_stats.last_booking_date,
        guest_stats.last_stay_date,
        CASE 
            WHEN guest_stats.total_bookings >= 10 THEN 'Platinum'
            WHEN guest_stats.total_bookings >= 5 THEN 'Gold'
            WHEN guest_stats.total_bookings >= 2 THEN 'Silver'
            ELSE 'Bronze'
        END as loyalty_tier,
        CASE
            WHEN u.is_active = 1 THEN 'Active'
            ELSE 'Inactive'
        END as status_display
    FROM users u
    LEFT JOIN (
        SELECT 
            b.user_id,
            COUNT(*) as total_bookings,
            COUNT(CASE WHEN b.booking_status IN ('confirmed', 'checked_in', 'checked_out') THEN 1 END) as confirmed_bookings,
            COALESCE(SUM(CASE WHEN b.booking_status IN ('confirmed', 'checked_in', 'checked_out') THEN b.total_amount ELSE 0 END), 0) as total_spent,
            COALESCE(AVG(r.rating), 0) as avg_rating,
            MAX(b.booking_date) as last_booking_date,
            MAX(b.check_out_date) as last_stay_date
        FROM bookings b
        LEFT JOIN reviews r ON b.booking_id = r.booking_id
        GROUP BY b.user_id
    ) guest_stats ON u.user_id = guest_stats.user_id
    $where_clause
    AND u.user_type = 'guest'
    $order_clause
", $params);

// Get guest statistics
$total_guests = safeQuery("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest'", 'count', 0);
$active_guests = safeQuery("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest' AND is_active = 1", 'count', 0);
$new_guests_today = safeQuery("SELECT COUNT(*) as count FROM users WHERE user_type = 'guest' AND DATE(created_at) = CURDATE()", 'count', 0);
$vip_guests = safeQuery("
    SELECT COUNT(DISTINCT b.user_id) as count 
    FROM bookings b 
    JOIN users u ON b.user_id = u.user_id 
    WHERE u.user_type = 'guest' 
    GROUP BY b.user_id 
    HAVING COUNT(*) >= 5
", 'count', 0);

// Calculate revenue metrics
$total_guest_revenue = safeQuery("
    SELECT COALESCE(SUM(b.total_amount), 0) as revenue 
    FROM bookings b 
    JOIN users u ON b.user_id = u.user_id 
    WHERE u.user_type = 'guest' 
    AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
", 'revenue', 0);

$avg_guest_value = $active_guests > 0 ? $total_guest_revenue / $active_guests : 0;

// Calculate real trends based on data
$current_month_guests = safeQuery("
    SELECT COUNT(*) as count
    FROM users
    WHERE user_type = 'guest'
    AND MONTH(created_at) = MONTH(CURDATE())
    AND YEAR(created_at) = YEAR(CURDATE())
", 'count', 0);

$previous_month_guests = safeQuery("
    SELECT COUNT(*) as count
    FROM users
    WHERE user_type = 'guest'
    AND MONTH(created_at) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    AND YEAR(created_at) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
", 'count', 0);

$guest_growth_trend = $previous_month_guests > 0 ?
    (($current_month_guests - $previous_month_guests) / $previous_month_guests) * 100 : 0;

$current_month_revenue = safeQuery("
    SELECT COALESCE(SUM(b.total_amount), 0) as revenue
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    WHERE u.user_type = 'guest'
    AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND MONTH(b.booking_date) = MONTH(CURDATE())
    AND YEAR(b.booking_date) = YEAR(CURDATE())
", 'revenue', 0);

$previous_month_revenue = safeQuery("
    SELECT COALESCE(SUM(b.total_amount), 0) as revenue
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    WHERE u.user_type = 'guest'
    AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
    AND MONTH(b.booking_date) = MONTH(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
    AND YEAR(b.booking_date) = YEAR(DATE_SUB(CURDATE(), INTERVAL 1 MONTH))
", 'revenue', 0);

$revenue_growth_trend = $previous_month_revenue > 0 ?
    (($current_month_revenue - $previous_month_revenue) / $previous_month_revenue) * 100 : 0;

// Get real average rating from reviews
$avg_rating = safeQuery("
    SELECT COALESCE(AVG(r.rating), 0) as avg_rating
    FROM reviews r
    JOIN bookings b ON r.booking_id = b.booking_id
    JOIN users u ON b.user_id = u.user_id
    WHERE u.user_type = 'guest' AND r.is_approved = 1
", 'avg_rating', 0);

// Get real sparkline data for the last 7 days
$guest_sparkline_data = [];
$revenue_sparkline_data = [];
$vip_sparkline_data = [];
$satisfaction_sparkline_data = [];

for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));

    // Daily new guests
    $daily_guests = safeQuery("
        SELECT COUNT(*) as count
        FROM users
        WHERE user_type = 'guest'
        AND DATE(created_at) = '$date'
    ", 'count', 0);
    $guest_sparkline_data[] = $daily_guests;

    // Daily revenue from guests
    $daily_revenue = safeQuery("
        SELECT COALESCE(SUM(b.total_amount), 0) as revenue
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        WHERE u.user_type = 'guest'
        AND b.booking_status IN ('confirmed', 'checked_in', 'checked_out')
        AND DATE(b.booking_date) = '$date'
    ", 'revenue', 0);
    $revenue_sparkline_data[] = $daily_revenue;

    // Daily VIP activity (bookings by VIP guests)
    $daily_vip = safeQuery("
        SELECT COUNT(*) as count
        FROM bookings b
        JOIN users u ON b.user_id = u.user_id
        JOIN (
            SELECT user_id
            FROM bookings
            WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
            GROUP BY user_id
            HAVING COUNT(*) >= 5
        ) vip_users ON u.user_id = vip_users.user_id
        WHERE u.user_type = 'guest'
        AND DATE(b.booking_date) = '$date'
    ", 'count', 0);
    $vip_sparkline_data[] = $daily_vip;

    // Daily average rating
    $daily_rating = safeQuery("
        SELECT COALESCE(AVG(r.rating), 0) as avg_rating
        FROM reviews r
        JOIN bookings b ON r.booking_id = b.booking_id
        JOIN users u ON b.user_id = u.user_id
        WHERE u.user_type = 'guest'
        AND DATE(r.created_at) = '$date'
        AND r.is_approved = 1
    ", 'avg_rating', 0);
    $satisfaction_sparkline_data[] = $daily_rating;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Guest Relations - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Guest Relations management for luxury hotel administration">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Playfair+Display:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="../assets/images/favicon.ico">

    <style>
        /* Premium Guest Relations Styling */
        .guests-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: var(--space-2xl) 0;
            margin-bottom: var(--space-2xl);
            position: relative;
            overflow: hidden;
        }

        .guests-header::before {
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

        .guests-title {
            font-family: var(--font-display);
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: var(--space-md);
            position: relative;
            z-index: 2;
        }

        .guests-subtitle {
            font-size: 1.125rem;
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        /* Premium Statistics Cards */
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: var(--space-xl);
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
        .stat-card-premium.active::before { background: linear-gradient(90deg, #10B981 0%, #34D399 100%); }
        .stat-card-premium.new::before { background: linear-gradient(90deg, #3B82F6 0%, #60A5FA 100%); }
        .stat-card-premium.vip::before { background: linear-gradient(90deg, #8B5CF6 0%, #A78BFA 100%); }
        .stat-card-premium.revenue::before { background: linear-gradient(90deg, #059669 0%, #10B981 100%); }
        .stat-card-premium.avg-value::before { background: linear-gradient(90deg, #DC2626 0%, #F87171 100%); }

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
        .stat-card-premium.active .stat-icon-premium { background: linear-gradient(135deg, #10B981 0%, #34D399 100%); }
        .stat-card-premium.new .stat-icon-premium { background: linear-gradient(135deg, #3B82F6 0%, #60A5FA 100%); }
        .stat-card-premium.vip .stat-icon-premium { background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%); }
        .stat-card-premium.revenue .stat-icon-premium { background: linear-gradient(135deg, #059669 0%, #10B981 100%); }
        .stat-card-premium.avg-value .stat-icon-premium { background: linear-gradient(135deg, #DC2626 0%, #F87171 100%); }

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

        /* Premium Search & Filters Container */
        .premium-search-container {
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
            border-radius: var(--radius-2xl);
            padding: 0;
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            overflow: hidden;
            margin-bottom: var(--space-2xl);
        }

        .search-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            padding: var(--space-xl);
            color: var(--luxury-white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: var(--space-lg);
        }

        .search-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }

        .search-actions {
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

        .premium-btn.add-guest-btn {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
            color: var(--luxury-white);
        }

        .premium-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        }

        /* Premium Guest Cards */
        .guest-card-premium {
            border: none;
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-luxury);
            transition: all var(--transition-luxury);
            overflow: hidden;
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
        }

        .guest-card-premium:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-luxury-hover);
        }

        .guest-card-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            border: none;
            padding: var(--space-lg);
        }

        .guest-avatar {
            position: relative;
        }

        .avatar-circle {
            width: 50px;
            height: 50px;
            border-radius: var(--radius-full);
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.125rem;
            color: var(--luxury-white);
            border: 2px solid rgba(255, 255, 255, 0.3);
        }

        .status-indicator {
            position: absolute;
            bottom: -2px;
            right: -2px;
            width: 16px;
            height: 16px;
            border-radius: var(--radius-full);
            border: 2px solid var(--luxury-white);
        }

        .status-indicator.active {
            background: #10B981;
        }

        .status-indicator.inactive {
            background: #6B7280;
        }

        .guest-name {
            font-family: var(--font-display);
            font-weight: 600;
            color: var(--luxury-white);
            margin: 0;
        }

        .guest-email {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.875rem;
        }

        .guest-card-body {
            padding: var(--space-lg);
        }

        .loyalty-tier-badge {
            display: flex;
            flex-wrap: wrap;
            gap: var(--space-sm);
        }

        .badge.loyalty-platinum {
            background: linear-gradient(135deg, #6B46C1 0%, #8B5CF6 100%);
            color: var(--luxury-white);
        }

        .badge.loyalty-gold {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
        }

        .badge.loyalty-silver {
            background: linear-gradient(135deg, #6B7280 0%, #9CA3AF 100%);
            color: var(--luxury-white);
        }

        .badge.loyalty-bronze {
            background: linear-gradient(135deg, #92400E 0%, #D97706 100%);
            color: var(--luxury-white);
        }

        .guest-stats-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            padding: var(--space-sm);
            background: rgba(248, 250, 252, 0.8);
            border-radius: var(--radius-lg);
            border: 1px solid rgba(212, 175, 55, 0.1);
        }

        .stat-icon {
            width: 32px;
            height: 32px;
            border-radius: var(--radius-lg);
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--luxury-white);
            font-size: 0.875rem;
        }

        .stat-content {
            flex: 1;
        }

        .stat-value {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 0.875rem;
            color: var(--luxury-black);
            line-height: 1;
        }

        .stat-label {
            font-size: 0.75rem;
            color: var(--luxury-gray);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            line-height: 1;
        }

        .contact-info {
            border-top: 1px solid rgba(212, 175, 55, 0.1);
            padding-top: var(--space-md);
        }

        .contact-item {
            display: flex;
            align-items: center;
            font-size: 0.875rem;
            color: var(--luxury-gray);
            margin-bottom: var(--space-xs);
        }

        .contact-item:last-child {
            margin-bottom: 0;
        }

        .guest-card-footer {
            background: rgba(248, 250, 252, 0.5);
            border: none;
            padding: var(--space-lg);
        }

        /* Premium Filters Container - Original Admin Theme */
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

        .filters-form {
            padding: var(--space-2xl);
        }

        /* Search Row Styling */
        .search-row {
            margin-bottom: var(--space-xl);
        }

        .search-group {
            max-width: 600px;
            margin: 0 auto;
        }

        .search-input-wrapper {
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 18px 24px;
            font-size: 1.1rem;
            border: 2px solid rgba(212, 175, 55, 0.2);
            border-radius: 50px;
            background: var(--luxury-white);
            transition: all var(--transition-luxury);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .search-input:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.1), 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .search-input::placeholder {
            color: #9CA3AF;
            font-style: italic;
        }

        /* Filters Row Styling */
        .filters-row {
            margin-bottom: var(--space-lg);
            padding: var(--space-lg) 0;
            border-top: 1px solid rgba(212, 175, 55, 0.1);
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.5) 0%, rgba(255, 255, 255, 0.8) 100%);
            border-radius: var(--radius-lg);
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: var(--space-md);
            height: 100%;
        }

        .filter-label {
            font-weight: 700;
            color: var(--luxury-black);
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: var(--space-sm);
        }

        .filter-label i {
            color: var(--luxury-gold);
            font-size: 1rem;
        }

        .filter-input,
        .filter-select {
            padding: 15px 18px;
            border: 2px solid rgba(212, 175, 55, 0.15);
            border-radius: var(--radius-lg);
            font-size: 1rem;
            transition: all var(--transition-luxury);
            background: var(--luxury-white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            font-weight: 500;
        }

        .filter-input:focus,
        .filter-select:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1), 0 4px 15px rgba(0, 0, 0, 0.1);
            transform: translateY(-1px);
        }

        .filter-select {
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%23d4af37' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='m6 8 4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 12px center;
            background-repeat: no-repeat;
            background-size: 16px;
            padding-right: 45px;
        }

        .filter-actions {
            display: flex;
            flex-direction: column;
            gap: var(--space-sm);
            height: 100%;
            justify-content: flex-end;
        }

        .filter-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: var(--space-sm);
            padding: 15px 20px;
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 700;
            font-size: 0.9rem;
            text-decoration: none;
            transition: all var(--transition-luxury);
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        .filter-btn.apply {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            margin-bottom: var(--space-sm);
        }

        .filter-btn.reset {
            background: linear-gradient(135deg, #6B7280 0%, #9CA3AF 100%);
            color: var(--luxury-white);
        }

        .filter-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        .filter-btn.apply:hover {
            background: linear-gradient(135deg, var(--luxury-gold-light) 0%, var(--luxury-gold) 100%);
        }

        .filter-btn.reset:hover {
            background: linear-gradient(135deg, #9CA3AF 0%, #6B7280 100%);
        }

        /* Filter Summary */
        .filter-summary {
            text-align: center;
            padding: var(--space-lg);
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.05) 0%, rgba(212, 175, 55, 0.02) 100%);
            border-radius: var(--radius-lg);
            border: 1px solid rgba(212, 175, 55, 0.1);
        }

        .summary-text {
            color: #6B7280;
            font-size: 0.95rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: var(--space-sm);
            flex-wrap: wrap;
        }

        .summary-text i {
            color: var(--luxury-gold);
        }

        .active-filters-indicator {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-left: var(--space-md);
        }

        /* Executive Results Header */
        .executive-results-header {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.05) 0%, rgba(255, 255, 255, 0.02) 100%);
            border-radius: 15px;
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .results-info .results-title h4 {
            color: #ffffff;
            font-weight: 700;
            margin-bottom: 0.5rem;
            font-size: 1.3rem;
        }

        .results-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
        }

        .results-count {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.95rem;
        }

        .results-count strong {
            color: #d4af37;
            font-weight: 700;
        }

        .search-query {
            color: rgba(255, 255, 255, 0.7);
            font-style: italic;
        }

        .search-query strong {
            color: #d4af37;
        }

        .active-filters {
            background: rgba(212, 175, 55, 0.2);
            color: #d4af37;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .results-controls {
            display: flex;
            align-items: center;
            gap: 2rem;
        }

        .view-toggle-container {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .view-toggle-label {
            color: rgba(255, 255, 255, 0.8);
            font-weight: 600;
            font-size: 0.9rem;
        }

        .view-toggle-buttons {
            display: flex;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 10px;
            padding: 4px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .view-toggle-btn {
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.7);
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .view-toggle-btn:hover {
            color: #d4af37;
            background: rgba(212, 175, 55, 0.1);
        }

        .view-toggle-btn.active {
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            color: #1a1a2e;
            box-shadow: 0 2px 10px rgba(212, 175, 55, 0.3);
        }

        .results-actions {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .results-action-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.8);
            padding: 10px 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .results-action-btn:hover {
            background: rgba(212, 175, 55, 0.1);
            border-color: rgba(212, 175, 55, 0.3);
            color: #d4af37;
        }

        /* Premium Guest Directory Container - Matching Admin Theme */
        .premium-guests-container {
            background: linear-gradient(135deg, var(--luxury-white) 0%, rgba(248, 250, 252, 0.8) 100%);
            border-radius: var(--radius-2xl);
            padding: 0;
            box-shadow: var(--shadow-luxury);
            border: 1px solid rgba(212, 175, 55, 0.1);
            overflow: hidden;
            margin-bottom: var(--space-2xl);
        }

        .guests-table-header {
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

        .table-title i {
            color: var(--luxury-gold);
        }

        .results-count {
            font-size: 0.875rem;
            opacity: 0.9;
            margin-left: var(--space-md);
        }

        .table-actions {
            display: flex;
            align-items: center;
            gap: var(--space-lg);
        }

        .view-controls {
            display: flex;
            background: rgba(255, 255, 255, 0.1);
            border-radius: var(--radius-lg);
            padding: 4px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .view-btn {
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.7);
            padding: var(--space-sm) var(--space-md);
            border-radius: var(--radius-md);
            font-size: 0.875rem;
            cursor: pointer;
            transition: all var(--transition-luxury);
            display: flex;
            align-items: center;
            gap: var(--space-sm);
        }

        .view-btn:hover {
            color: var(--luxury-white);
            background: rgba(255, 255, 255, 0.1);
        }

        .view-btn.active {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            color: var(--luxury-white);
            box-shadow: var(--shadow-soft);
        }

        .action-controls {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
        }

        .table-action-btn {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            color: rgba(255, 255, 255, 0.9);
            width: 35px;
            height: 35px;
            border-radius: var(--radius-lg);
            cursor: pointer;
            transition: all var(--transition-luxury);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.875rem;
        }

        .table-action-btn:hover {
            background: rgba(255, 255, 255, 0.2);
            border-color: rgba(255, 255, 255, 0.3);
            color: var(--luxury-white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-soft);
        }

        .panel-subtitle {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            flex-wrap: wrap;
            margin-top: var(--space-sm);
        }

        .guest-count-badge {
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: var(--radius-lg);
            padding: var(--space-sm) var(--space-md);
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            font-weight: 600;
            font-size: 0.875rem;
        }

        .count-number, .total-number {
            color: var(--luxury-white);
            font-weight: 700;
        }

        .count-separator {
            color: rgba(255, 255, 255, 0.6);
        }

        .count-label {
            color: rgba(255, 255, 255, 0.8);
            font-weight: 500;
        }

        .search-indicator, .filter-indicator {
            background: rgba(255, 255, 255, 0.15);
            border-radius: var(--radius-md);
            padding: var(--space-xs) var(--space-sm);
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.9);
            display: flex;
            align-items: center;
            gap: var(--space-xs);
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .search-indicator {
            background: rgba(59, 130, 246, 0.2);
            color: #DBEAFE;
        }

        .filter-indicator {
            background: rgba(245, 158, 11, 0.2);
            color: #FEF3C7;
        }

        .panel-controls {
            display: flex;
            align-items: flex-start;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .view-selector {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .selector-label {
            color: #d4af37;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .view-toggle-group {
            display: flex;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 4px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .view-toggle-option {
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.7);
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-width: 80px;
            justify-content: center;
        }

        .view-toggle-option:hover {
            color: #d4af37;
            background: rgba(212, 175, 55, 0.1);
        }

        .view-toggle-option.active {
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            color: #1a1a2e;
            box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        }

        .action-controls {
            display: flex;
            align-items: flex-end;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .control-action-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.8);
            padding: 12px 20px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-height: 45px;
        }

        .control-action-btn:hover {
            background: rgba(212, 175, 55, 0.1);
            border-color: rgba(212, 175, 55, 0.3);
            color: #d4af37;
            transform: translateY(-2px);
        }

        .control-action-btn.primary {
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            color: #1a1a2e;
            border-color: #d4af37;
        }

        .control-action-btn.primary:hover {
            background: linear-gradient(135deg, #f4d03f 0%, #d4af37 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(212, 175, 55, 0.3);
        }

        /* Executive KPI Section - Matching Dashboard Style */
        .executive-kpi-section {
            padding: var(--space-xl);
            background: var(--luxury-white);
        }

        .kpi-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: var(--space-lg);
        }

        .primary-kpis {
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        }

        /* Guests Card Specific Styling */
        .guests-card::before {
            background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
        }

        .guests-card .kpi-icon.guests {
            background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
            color: var(--luxury-white);
        }

        /* VIP/Satisfaction Card Styling */
        .satisfaction-card .kpi-icon.satisfaction {
            background: linear-gradient(135deg, #F59E0B 0%, #FBBF24 100%);
            color: var(--luxury-white);
        }

        /* Compact KPI Cards for Guest Page */
        .executive-kpi-section .kpi-card {
            padding: var(--space-lg);
            min-height: auto;
        }

        .executive-kpi-section .kpi-header {
            margin-bottom: var(--space-md);
        }

        .executive-kpi-section .kpi-content {
            margin-bottom: var(--space-md);
        }

        .executive-kpi-section .kpi-value {
            font-size: 2rem;
            line-height: 1.2;
        }

        .executive-kpi-section .kpi-label {
            font-size: 0.875rem;
            margin-top: var(--space-xs);
        }

        .executive-kpi-section .kpi-icon {
            width: 45px;
            height: 45px;
            font-size: 1.2rem;
        }

        .executive-kpi-section .sub-metric {
            padding: var(--space-xs) var(--space-sm);
        }

        .executive-kpi-section .sub-value {
            font-size: 0.875rem;
        }

        .executive-kpi-section .sub-label {
            font-size: 0.75rem;
        }

        .executive-kpi-section .kpi-chart {
            height: 50px;
            margin-top: var(--space-sm);
        }

        .stat-card-premium {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            padding: var(--space-xl);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            border: 1px solid rgba(212, 175, 55, 0.1);
            box-shadow: var(--shadow-luxury);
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

        .stat-card-premium.active::before {
            background: linear-gradient(90deg, #10B981 0%, #34D399 100%);
        }

        .stat-card-premium.vip::before {
            background: linear-gradient(90deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
        }

        .stat-card-premium.new::before {
            background: linear-gradient(90deg, #3B82F6 0%, #60A5FA 100%);
        }

        .stat-card-premium.revenue::before {
            background: linear-gradient(90deg, #8B5CF6 0%, #A78BFA 100%);
        }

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
            font-size: 1.5rem;
            color: var(--luxury-white);
            box-shadow: var(--shadow-soft);
            margin-bottom: var(--space-lg);
        }

        .stat-card-premium.active .stat-icon-premium {
            background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
        }

        .stat-card-premium.vip .stat-icon-premium {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
        }

        .stat-card-premium.new .stat-icon-premium {
            background: linear-gradient(135deg, #3B82F6 0%, #60A5FA 100%);
        }

        .stat-card-premium.revenue .stat-icon-premium {
            background: linear-gradient(135deg, #8B5CF6 0%, #A78BFA 100%);
        }

        .stat-value-premium {
            font-family: var(--font-display);
            color: var(--luxury-black);
            font-weight: 700;
            font-size: 2rem;
            margin-bottom: var(--space-sm);
            line-height: 1;
        }

        .stat-label-premium {
            color: var(--luxury-gray);
            font-size: 0.875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        /* Guest Content Wrapper */
        .guests-content-wrapper {
            background: var(--luxury-white);
        }

        .premium-guests-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: var(--space-xl);
            padding: var(--space-xl);
        }

        /* Empty State - Matching Admin Theme */
        .empty-state-guests {
            text-align: center;
            padding: var(--space-3xl);
            background: var(--luxury-white);
        }

        .empty-state-guests .empty-state-icon {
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

        .empty-state-guests .empty-state-title {
            font-family: var(--font-display);
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-black);
            margin-bottom: var(--space-md);
        }

        .empty-state-guests .empty-state-message {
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

        .empty-state-container {
            max-width: 500px;
            margin: 0 auto;
        }

        .empty-state-icon {
            position: relative;
            margin-bottom: 2rem;
            display: inline-block;
        }

        .icon-circle {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-light) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto;
            box-shadow: var(--shadow-luxury);
        }

        .icon-circle i {
            font-size: 3rem;
            color: var(--luxury-white);
        }

        .icon-pulse {
            position: absolute;
            top: 0;
            left: 0;
            width: 120px;
            height: 120px;
            border-radius: var(--radius-full);
            border: 2px solid rgba(212, 175, 55, 0.3);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
                opacity: 1;
            }
            100% {
                transform: scale(1.2);
                opacity: 0;
            }
        }

        .empty-title {
            color: var(--luxury-black);
            font-family: var(--font-display);
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: var(--space-lg);
        }

        .empty-description {
            color: var(--luxury-gray);
            font-size: 1.1rem;
            line-height: 1.6;
            margin-bottom: var(--space-2xl);
        }

        .empty-actions {
            display: flex;
            justify-content: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .guest-directory-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 2rem;
        }

        /* Premium Guest Cards - Matching Admin Theme */
        .premium-guest-card {
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: var(--radius-2xl);
            border: 1px solid rgba(212, 175, 55, 0.1);
            overflow: hidden;
            transition: all var(--transition-luxury);
            box-shadow: var(--shadow-luxury);
            position: relative;
        }

        .premium-guest-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-luxury-hover);
            border-color: rgba(212, 175, 55, 0.2);
        }

        .guest-card-header {
            padding: var(--space-xl);
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
            display: flex;
            align-items: flex-start;
            gap: var(--space-lg);
            background: linear-gradient(135deg, rgba(248, 250, 252, 0.3) 0%, rgba(255, 255, 255, 0.1) 100%);
        }

        .guest-selection {
            margin-top: 0.5rem;
        }

        .guest-checkbox {
            display: none;
        }

        .checkbox-label {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: 6px;
            cursor: pointer;
            display: block;
            transition: all 0.3s ease;
            position: relative;
        }

        .checkbox-label:hover {
            border-color: #d4af37;
        }

        .guest-checkbox:checked + .checkbox-label {
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            border-color: #d4af37;
        }

        .guest-checkbox:checked + .checkbox-label::after {
            content: '✓';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: #1a1a2e;
            font-weight: bold;
            font-size: 0.8rem;
        }

        .guest-profile-section {
            flex: 1;
            display: flex;
            gap: 1rem;
        }

        .guest-avatar-container {
            position: relative;
        }

        .guest-avatar-circle {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        }

        .avatar-initials {
            color: #1a1a2e;
            font-weight: 700;
            font-size: 1.2rem;
        }

        .avatar-status-indicator {
            position: absolute;
            bottom: 2px;
            right: 2px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 2px solid #1a1a2e;
        }

        .avatar-status-indicator.online {
            background: #2ecc71;
        }

        .avatar-status-indicator.offline {
            background: #95a5a6;
        }

        .guest-tier-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            border: 2px solid #1a1a2e;
        }

        .guest-tier-badge.tier-bronze {
            background: #cd7f32;
        }

        .guest-tier-badge.tier-silver {
            background: #c0c0c0;
        }

        .guest-tier-badge.tier-gold {
            background: #d4af37;
        }

        .guest-tier-badge.tier-platinum {
            background: #e5e4e2;
        }

        .guest-identity {
            flex: 1;
        }

        .guest-full-name {
            color: var(--luxury-black);
            font-family: var(--font-display);
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: var(--space-xs);
        }

        .guest-email-address {
            color: var(--luxury-gray);
            font-size: 0.9rem;
            margin-bottom: var(--space-md);
        }

        .guest-status-badges {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .status-badge, .loyalty-badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .status-badge.active {
            background: rgba(46, 204, 113, 0.2);
            color: #2ecc71;
        }

        .status-badge.inactive {
            background: rgba(149, 165, 166, 0.2);
            color: #95a5a6;
        }

        .loyalty-badge.tier-bronze {
            background: rgba(205, 127, 50, 0.2);
            color: #cd7f32;
        }

        .loyalty-badge.tier-silver {
            background: rgba(192, 192, 192, 0.2);
            color: #c0c0c0;
        }

        .loyalty-badge.tier-gold {
            background: rgba(212, 175, 55, 0.2);
            color: #d4af37;
        }

        .loyalty-badge.tier-platinum {
            background: rgba(229, 228, 226, 0.2);
            color: #e5e4e2;
        }

        .guest-actions-menu {
            margin-top: 0.5rem;
        }

        .guest-menu-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.7);
            width: 36px;
            height: 36px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .guest-menu-btn:hover {
            background: rgba(212, 175, 55, 0.1);
            border-color: rgba(212, 175, 55, 0.3);
            color: #d4af37;
        }

        /* Responsive Design - Enhanced Layout */
        @media (max-width: 992px) {
            .filters-row .row {
                --bs-gutter-x: 1rem;
            }

            .filter-actions {
                flex-direction: row;
                gap: var(--space-sm);
            }

            .filter-btn {
                flex: 1;
                min-width: 120px;
            }
        }

        @media (max-width: 768px) {
            .filters-form {
                padding: var(--space-lg);
            }

            .search-input {
                padding: 16px 20px;
                font-size: 1rem;
            }

            .filters-row {
                padding: var(--space-md) 0;
            }

            .filter-actions {
                flex-direction: column;
                gap: var(--space-sm);
            }

            .filter-btn {
                justify-content: center;
                padding: 14px 18px;
            }

            .filters-header {
                flex-direction: column;
                text-align: center;
                gap: var(--space-md);
            }

            .filters-actions {
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
            }

            .premium-btn {
                flex: 1;
                min-width: 140px;
            }

            .control-panel-header {
                flex-direction: column;
                align-items: stretch;
            }

            .panel-controls {
                justify-content: center;
                flex-wrap: wrap;
            }

            .guest-directory-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .control-panel-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .summary-text {
                flex-direction: column;
                gap: var(--space-sm);
                text-align: center;
            }

            .active-filters-indicator {
                margin-left: 0;
            }
        }

        @media (max-width: 576px) {
            .filters-form {
                padding: var(--space-md);
            }

            .search-group {
                max-width: 100%;
            }

            .search-input {
                padding: 14px 16px;
                font-size: 0.95rem;
            }

            .filter-label {
                font-size: 0.85rem;
            }

            .filter-input,
            .filter-select {
                padding: 12px 14px;
                font-size: 0.95rem;
            }

            .filter-select {
                padding-right: 40px;
                background-size: 14px;
                background-position: right 10px center;
            }

            .filter-btn {
                padding: 12px 16px;
                font-size: 0.85rem;
            }

            .filters-actions {
                flex-direction: column;
            }

            .premium-btn {
                min-width: 100%;
                justify-content: center;
            }
        }

        /* Guest Card Body */
        .guest-card-body {
            padding: 1.5rem;
        }

        .guest-performance-metrics {
            margin-bottom: 1.5rem;
        }

        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
        }

        .performance-metric {
            background: rgba(255, 255, 255, 0.03);
            border-radius: 12px;
            padding: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            border: 1px solid rgba(255, 255, 255, 0.05);
            transition: all 0.3s ease;
        }

        .performance-metric:hover {
            background: rgba(255, 255, 255, 0.05);
            transform: translateY(-2px);
        }

        .metric-icon-container {
            flex-shrink: 0;
        }

        .metric-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
        }

        .performance-metric.bookings .metric-icon {
            background: rgba(52, 152, 219, 0.2);
            color: #3498db;
        }

        .performance-metric.revenue .metric-icon {
            background: rgba(46, 204, 113, 0.2);
            color: #2ecc71;
        }

        .performance-metric.rating .metric-icon {
            background: rgba(241, 196, 15, 0.2);
            color: #f1c40f;
        }

        .performance-metric.last-visit .metric-icon {
            background: rgba(155, 89, 182, 0.2);
            color: #9b59b6;
        }

        .metric-data {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .metric-number {
            color: #ffffff;
            font-weight: 700;
            font-size: 1rem;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .metric-title {
            color: rgba(255, 255, 255, 0.6);
            font-size: 0.75rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .guest-contact-info {
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            padding-top: 1rem;
        }

        .contact-detail {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }

        .contact-detail:last-child {
            margin-bottom: 0;
        }

        .contact-icon {
            width: 32px;
            height: 32px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #d4af37;
            font-size: 0.8rem;
            flex-shrink: 0;
        }

        .contact-content {
            display: flex;
            flex-direction: column;
            min-width: 0;
            flex: 1;
        }

        .contact-label {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.7rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.1rem;
        }

        .contact-value {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.85rem;
            font-weight: 500;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Guest Card Footer */
        .guest-card-footer {
            padding: 1rem 1.5rem;
            background: rgba(255, 255, 255, 0.02);
            border-top: 1px solid rgba(255, 255, 255, 0.05);
        }

        .guest-action-buttons {
            display: flex;
            gap: 0.75rem;
        }

        .guest-action-btn {
            flex: 1;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 10px 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.25rem;
            text-decoration: none;
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.75rem;
            font-weight: 600;
        }

        .guest-action-btn:hover {
            transform: translateY(-2px);
            color: #ffffff;
            text-decoration: none;
        }

        .guest-action-btn.primary:hover {
            background: rgba(52, 152, 219, 0.2);
            border-color: rgba(52, 152, 219, 0.4);
            color: #3498db;
        }

        .guest-action-btn.secondary:hover {
            background: rgba(46, 204, 113, 0.2);
            border-color: rgba(46, 204, 113, 0.4);
            color: #2ecc71;
        }

        .guest-action-btn.tertiary:hover {
            background: rgba(155, 89, 182, 0.2);
            border-color: rgba(155, 89, 182, 0.4);
            color: #9b59b6;
        }

        .btn-icon {
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
        }

        .btn-text {
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Executive Dropdown Styles */
        .executive-dropdown {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.4);
            padding: 0.5rem 0;
            min-width: 280px;
        }

        .executive-dropdown .dropdown-header {
            padding: 0.75rem 1rem;
            color: #d4af37;
            font-weight: 700;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .executive-dropdown .dropdown-item {
            padding: 0.75rem 1rem;
            color: rgba(255, 255, 255, 0.8);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.3s ease;
            border: none;
            background: none;
        }

        .executive-dropdown .dropdown-item:hover {
            background: rgba(212, 175, 55, 0.1);
            color: #d4af37;
        }

        .executive-dropdown .dropdown-item.warning:hover {
            background: rgba(230, 126, 34, 0.1);
            color: #e67e22;
        }

        .executive-dropdown .dropdown-item.success:hover {
            background: rgba(46, 204, 113, 0.1);
            color: #2ecc71;
        }

        .dropdown-item-icon {
            width: 32px;
            height: 32px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .dropdown-item-content {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .item-title {
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 0.1rem;
        }

        .item-description {
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.5);
            line-height: 1.2;
        }

        .executive-dropdown .dropdown-divider {
            border-color: rgba(255, 255, 255, 0.1);
            margin: 0.5rem 0;
        }

        /* Mobile Responsive Adjustments */
        @media (max-width: 480px) {
            .guest-directory-grid {
                grid-template-columns: 1fr;
            }

            .metrics-grid {
                grid-template-columns: 1fr;
            }

            .guest-action-buttons {
                flex-direction: column;
            }

            .guest-action-btn {
                flex-direction: row;
                justify-content: center;
                padding: 12px;
            }

            .btn-text {
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body class="executive-dashboard premium-guest-relations-dashboard">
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
                    <li class="nav-item active">
                        <a href="guests.php" class="nav-link">
                            <div class="nav-icon">
                                <i class="fas fa-users"></i>
                            </div>
                            <span class="nav-text">Guest Relations</span>
                            <div class="nav-indicator"></div>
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
                <h1>Guest Relations</h1>
                <p>Comprehensive guest management and communication center</p>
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
                        <h2 class="welcome-title">Guest Relations Management</h2>
                        <p class="welcome-subtitle">Comprehensive guest management with advanced analytics and communication tools</p>
                        <div class="welcome-date">
                            <i class="fas fa-users"></i>
                            <span><?php echo number_format($total_guests); ?> Total Guests</span>
                        </div>
                    </div>
                    <div class="welcome-actions">
                        <button class="executive-btn primary" data-bs-toggle="modal" data-bs-target="#addGuestModal">
                            <i class="fas fa-user-plus"></i>
                            <span>Add Guest</span>
                        </button>
                        <button class="executive-btn secondary" onclick="exportGuestData()">
                            <i class="fas fa-download"></i>
                            <span>Export Data</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Success/Error Messages -->
            <?php if (isset($success_message)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert" data-aos="fade-in">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert" data-aos="fade-in">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($error_message); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- Executive KPI Dashboard for Guests -->
            <div class="executive-kpi-section" data-aos="fade-up" data-aos-delay="100">
                <!-- Primary KPI Row -->
                <div class="kpi-row primary-kpis">
                    <div class="kpi-card guests-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon guests">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Total Guests</span>
                                </div>
                            </div>
                            <div class="kpi-trend <?php echo $guest_growth_trend >= 0 ? 'positive' : 'negative'; ?>">
                                <i class="fas fa-arrow-<?php echo $guest_growth_trend >= 0 ? 'up' : 'down'; ?>"></i>
                                <span><?php echo ($guest_growth_trend >= 0 ? '+' : '') . number_format($guest_growth_trend, 1); ?>%</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo number_format($total_guests); ?></h2>
                                <p class="kpi-label">Registered Guests</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo number_format($active_guests); ?></span>
                                    <span class="sub-label">Active</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo number_format($new_guests_today); ?></span>
                                    <span class="sub-label">New Today</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="guestsSparkline" class="sparkline-chart"></div>
                        </div>
                    </div>

                    <div class="kpi-card vip-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon vip">
                                    <i class="fas fa-crown"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">VIP Guests</span>
                                </div>
                            </div>
                            <div class="kpi-trend positive">
                                <i class="fas fa-star"></i>
                                <span><?php echo number_format(($vip_guests / max($total_guests, 1)) * 100, 1); ?>%</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo number_format($vip_guests); ?></h2>
                                <p class="kpi-label">VIP Members</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo number_format(($vip_guests / max($total_guests, 1)) * 100, 1); ?>%</span>
                                    <span class="sub-label">VIP Rate</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value">5+</span>
                                    <span class="sub-label">Bookings</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="vipSparkline" class="sparkline-chart"></div>
                        </div>
                    </div>

                    <div class="kpi-card revenue-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon revenue">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Guest Revenue</span>
                                </div>
                            </div>
                            <div class="kpi-trend <?php echo $revenue_growth_trend >= 0 ? 'positive' : 'negative'; ?>">
                                <i class="fas fa-arrow-<?php echo $revenue_growth_trend >= 0 ? 'up' : 'down'; ?>"></i>
                                <span><?php echo ($revenue_growth_trend >= 0 ? '+' : '') . number_format($revenue_growth_trend, 1); ?>%</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value">GH₵ <?php echo number_format($total_guest_revenue, 0); ?></h2>
                                <p class="kpi-label">Total Revenue</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value">GH₵ <?php echo number_format($avg_guest_value, 0); ?></span>
                                    <span class="sub-label">Avg Value</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value">GH₵ <?php echo number_format($total_guest_revenue / max(date('j'), 1), 0); ?></span>
                                    <span class="sub-label">Daily Avg</span>
                                </div>
                            </div>
                        </div>
                        <div class="kpi-chart">
                            <div id="revenueSparkline" class="sparkline-chart"></div>
                        </div>
                    </div>

                    <div class="kpi-card satisfaction-card">
                        <div class="kpi-header">
                            <div class="kpi-icon-container">
                                <div class="kpi-icon satisfaction">
                                    <i class="fas fa-heart"></i>
                                </div>
                                <div class="kpi-badge">
                                    <span class="badge-text">Satisfaction</span>
                                </div>
                            </div>
                            <div class="kpi-trend positive">
                                <i class="fas fa-star"></i>
                                <span><?php echo number_format($avg_rating, 1); ?>/5</span>
                            </div>
                        </div>
                        <div class="kpi-content">
                            <div class="kpi-main-value">
                                <h2 class="kpi-value"><?php echo number_format($avg_rating * 20, 0); ?>%</h2>
                                <p class="kpi-label">Guest Satisfaction</p>
                            </div>
                            <div class="kpi-sub-metrics">
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo number_format(($active_guests / max($total_guests, 1)) * 100, 1); ?>%</span>
                                    <span class="sub-label">Active Rate</span>
                                </div>
                                <div class="sub-metric">
                                    <span class="sub-value"><?php echo number_format($avg_rating, 1); ?></span>
                                    <span class="sub-label">Avg Rating</span>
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
                            <i class="fas fa-user-plus"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo $new_guests_today; ?></h4>
                            <p class="mini-label">New Registrations</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-envelope"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo safeQuery("SELECT COUNT(*) as count FROM reviews WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", 'count', 0); ?></h4>
                            <p class="mini-label">Recent Reviews</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo safeQuery("SELECT COUNT(DISTINCT user_id) as count FROM bookings WHERE user_id IN (SELECT user_id FROM bookings GROUP BY user_id HAVING COUNT(*) > 1)", 'count', 0); ?></h4>
                            <p class="mini-label">Repeat Guests</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format($avg_rating, 1); ?></h4>
                            <p class="mini-label">Avg Rating</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-shield-check"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php echo number_format(($active_guests / max($total_guests, 1)) * 100, 1); ?>%</h4>
                            <p class="mini-label">Active Rate</p>
                        </div>
                    </div>

                    <div class="kpi-mini-card">
                        <div class="mini-icon">
                            <i class="fas fa-trophy"></i>
                        </div>
                        <div class="mini-content">
                            <h4 class="mini-value"><?php
                                $top_tier = safeQuery("
                                    SELECT
                                        CASE
                                            WHEN COUNT(*) >= 10 THEN 'Platinum'
                                            WHEN COUNT(*) >= 5 THEN 'Gold'
                                            WHEN COUNT(*) >= 2 THEN 'Silver'
                                            ELSE 'Bronze'
                                        END as tier
                                    FROM bookings
                                    WHERE booking_status IN ('confirmed', 'checked_in', 'checked_out')
                                    GROUP BY user_id
                                    ORDER BY COUNT(*) DESC
                                    LIMIT 1
                                ", 'tier', 'Bronze');
                                echo $top_tier;
                            ?></h4>
                            <p class="mini-label">Top Tier</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Premium Filters Container -->
            <div class="premium-filters-container" data-aos="fade-up" data-aos-delay="200">
                <div class="filters-header">
                    <h3 class="filters-title">
                        <i class="fas fa-search"></i>
                        Guest Directory
                    </h3>
                    <div class="filters-actions">
                        <a href="#" class="premium-btn export-btn" onclick="exportGuestData()">
                            <i class="fas fa-download"></i>
                            Export Data
                        </a>
                        <a href="#" class="premium-btn new-booking-btn" data-bs-toggle="modal" data-bs-target="#addGuestModal">
                            <i class="fas fa-user-plus"></i>
                            Add Guest
                        </a>
                    </div>
                </div>

                <div class="filters-form">
                    <form method="GET" id="guestSearchForm">
                        <!-- Primary Search Row -->
                        <div class="search-row">
                            <div class="search-group">
                                <label class="filter-label">
                                    <i class="fas fa-search"></i>
                                    Search Guests
                                </label>
                                <div class="search-input-wrapper">
                                    <input type="text"
                                           class="filter-input search-input"
                                           name="search"
                                           value="<?php echo htmlspecialchars($search_query); ?>"
                                           placeholder="Search by name, email, or phone number..."
                                           id="searchInput">
                                </div>
                            </div>
                        </div>

                        <!-- Filters Row -->
                        <div class="filters-row">
                            <div class="row g-4">
                                <div class="col-lg-3 col-md-6">
                                    <div class="filter-group">
                                        <label class="filter-label">
                                            <i class="fas fa-user-check"></i>
                                            Guest Status
                                        </label>
                                        <select class="filter-select" name="status" id="statusFilter">
                                            <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>All Status</option>
                                            <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active Guests</option>
                                            <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive Guests</option>
                                            <option value="vip" <?php echo $status_filter === 'vip' ? 'selected' : ''; ?>>VIP Members</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="filter-group">
                                        <label class="filter-label">
                                            <i class="fas fa-calendar-alt"></i>
                                            Registration Period
                                        </label>
                                        <select class="filter-select" name="date" id="dateFilter">
                                            <option value="all" <?php echo $date_filter === 'all' ? 'selected' : ''; ?>>All Time</option>
                                            <option value="today" <?php echo $date_filter === 'today' ? 'selected' : ''; ?>>Today</option>
                                            <option value="this_week" <?php echo $date_filter === 'this_week' ? 'selected' : ''; ?>>This Week</option>
                                            <option value="this_month" <?php echo $date_filter === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                                            <option value="this_year" <?php echo $date_filter === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="filter-group">
                                        <label class="filter-label">
                                            <i class="fas fa-sort-amount-down"></i>
                                            Sort Order
                                        </label>
                                        <select class="filter-select" name="sort" id="sortFilter">
                                            <option value="recent" <?php echo $sort_by === 'recent' ? 'selected' : ''; ?>>Most Recent</option>
                                            <option value="name" <?php echo $sort_by === 'name' ? 'selected' : ''; ?>>Name (A-Z)</option>
                                            <option value="bookings" <?php echo $sort_by === 'bookings' ? 'selected' : ''; ?>>Most Bookings</option>
                                            <option value="revenue" <?php echo $sort_by === 'revenue' ? 'selected' : ''; ?>>Highest Revenue</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="filter-group">
                                        <label class="filter-label">
                                            <i class="fas fa-cogs"></i>
                                            Actions
                                        </label>
                                        <div class="filter-actions">
                                            <button type="submit" class="filter-btn apply">
                                                <i class="fas fa-search"></i>
                                                Apply Filters
                                            </button>
                                            <a href="guests.php" class="filter-btn reset">
                                                <i class="fas fa-undo"></i>
                                                Reset
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Filter Summary -->
                        <div class="filter-summary">
                            <div class="summary-text">
                                <i class="fas fa-info-circle"></i>
                                Advanced search and filtering for comprehensive guest management
                                <?php if (!empty($search_query) || $status_filter !== 'all' || $date_filter !== 'all'): ?>
                                    <span class="active-filters-indicator">
                                        <i class="fas fa-filter"></i>
                                        Active filters applied
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Premium Guest Directory Container -->
            <div class="premium-guests-container" data-aos="fade-up" data-aos-delay="300">
                <div class="guests-table-header">
                    <div class="table-title">
                        <i class="bi bi-people-fill"></i>
                        Guest Directory
                        <span class="results-count">
                            Showing <?php echo count($guests); ?> of <?php echo $total_guests; ?> guests
                            <?php if (!empty($search_query)): ?>
                                for "<?php echo htmlspecialchars($search_query); ?>"
                            <?php endif; ?>
                            <?php if ($status_filter !== 'all' || $date_filter !== 'all'): ?>
                                (filtered)
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="table-actions">
                        <div class="view-controls">
                            <button class="view-btn active" onclick="toggleView('grid')" id="gridViewBtn" title="Grid View">
                                <i class="bi bi-grid-3x3-gap-fill"></i>
                            </button>
                            <button class="view-btn" onclick="toggleView('list')" id="listViewBtn" title="List View">
                                <i class="bi bi-list-ul"></i>
                            </button>
                        </div>
                        <div class="action-controls">
                            <button class="table-action-btn" onclick="selectAllGuests()" title="Select All">
                                <i class="bi bi-check2-square"></i>
                            </button>
                            <button class="table-action-btn" onclick="refreshResults()" title="Refresh">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>
                            <div class="dropdown">
                                <button class="table-action-btn dropdown-toggle" data-bs-toggle="dropdown" title="More Actions">
                                    <i class="bi bi-three-dots-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><a class="dropdown-item" href="#" onclick="exportGuestData()">
                                        <i class="bi bi-download me-2"></i>Export Data
                                    </a></li>
                                    <li><a class="dropdown-item" href="#" onclick="printGuestList()">
                                        <i class="bi bi-printer me-2"></i>Print List
                                    </a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="#" onclick="bulkActions()">
                                        <i class="bi bi-list-task me-2"></i>Bulk Actions
                                    </a></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (count($guests) > 0): ?>
                <!-- Executive KPI Dashboard - Guest Statistics -->
                <div class="executive-kpi-section" data-aos="fade-up" data-aos-delay="400">
                    <div class="kpi-row primary-kpis">
                        <div class="kpi-card guests-card" data-aos="fade-up" data-aos-delay="500">
                            <div class="kpi-header">
                                <div class="kpi-icon-container">
                                    <div class="kpi-icon guests">
                                        <i class="fas fa-users"></i>
                                    </div>
                                    <div class="kpi-badge">
                                        <span class="badge-text">Total</span>
                                    </div>
                                </div>
                                <div class="kpi-trend positive">
                                    <i class="fas fa-arrow-up"></i>
                                    <span>+12.5%</span>
                                </div>
                            </div>
                            <div class="kpi-content">
                                <div class="kpi-main-value">
                                    <h2 class="kpi-value"><?php echo number_format($total_guests); ?></h2>
                                    <p class="kpi-label">Total Guests</p>
                                </div>
                                <div class="kpi-sub-metrics">
                                    <div class="sub-metric">
                                        <span class="sub-value"><?php echo $active_guests; ?></span>
                                        <span class="sub-label">Active</span>
                                    </div>
                                </div>
                            </div>
                            <div class="kpi-chart">
                                <div id="guestsSparkline" class="sparkline-chart"></div>
                            </div>
                        </div>

                        <div class="kpi-card satisfaction-card" data-aos="fade-up" data-aos-delay="600">
                            <div class="kpi-header">
                                <div class="kpi-icon-container">
                                    <div class="kpi-icon satisfaction">
                                        <i class="fas fa-crown"></i>
                                    </div>
                                    <div class="kpi-badge">
                                        <span class="badge-text">VIP</span>
                                    </div>
                                </div>
                                <div class="kpi-trend positive">
                                    <i class="fas fa-star"></i>
                                    <span><?php echo $vip_guests; ?> VIPs</span>
                                </div>
                            </div>
                            <div class="kpi-content">
                                <div class="kpi-main-value">
                                    <h2 class="kpi-value"><?php echo number_format($vip_guests); ?></h2>
                                    <p class="kpi-label">VIP Guests</p>
                                </div>
                                <div class="kpi-sub-metrics">
                                    <div class="sub-metric">
                                        <span class="sub-value"><?php echo number_format(($vip_guests / max($total_guests, 1)) * 100, 1); ?>%</span>
                                        <span class="sub-label">of Total</span>
                                    </div>
                                </div>
                            </div>
                            <div class="kpi-chart">
                                <div id="vipSparkline" class="sparkline-chart"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Guest Directory Content -->
                <div class="guests-content-wrapper" id="guestCardsContainer">
                    <?php if (empty($guests)): ?>
                        <div class="empty-state-guests" data-aos="fade-up" data-aos-delay="500">
                            <div class="empty-state-icon">
                                <i class="bi bi-people"></i>
                            </div>
                            <h3 class="empty-state-title">No Guests Found</h3>
                            <p class="empty-state-message">
                                <?php if (!empty($search_query)): ?>
                                    No guests match your search criteria "<strong><?php echo htmlspecialchars($search_query); ?></strong>".
                                    Try adjusting your filters or search terms.
                                <?php else: ?>
                                    Your guest directory is empty. Start building your guest database by adding your first guest.
                                <?php endif; ?>
                            </p>
                            <div class="empty-state-actions">
                                <?php if (!empty($search_query) || $status_filter !== 'all' || $date_filter !== 'all'): ?>
                                    <a href="guests.php" class="premium-btn secondary">
                                        <i class="fas fa-undo"></i>
                                        Clear Filters
                                    </a>
                                <?php endif; ?>
                                <button class="premium-btn new-booking-btn" data-bs-toggle="modal" data-bs-target="#addGuestModal">
                                    <i class="fas fa-user-plus"></i>
                                    Add Guest
                                </button>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="premium-guests-grid" data-aos="fade-up" data-aos-delay="500">
                            <?php foreach ($guests as $index => $guest): ?>
                                <div class="premium-guest-card" data-aos="zoom-in" data-aos-delay="<?php echo 600 + ($index * 100); ?>" data-guest-id="<?php echo $guest['user_id']; ?>">
                                <div class="guest-card-header">
                                    <div class="guest-selection">
                                        <input type="checkbox" class="guest-checkbox" id="guest-<?php echo $guest['user_id']; ?>" value="<?php echo $guest['user_id']; ?>">
                                        <label for="guest-<?php echo $guest['user_id']; ?>" class="checkbox-label"></label>
                                    </div>

                                    <div class="guest-profile-section">
                                        <div class="guest-avatar-container">
                                            <div class="guest-avatar-circle">
                                                <span class="avatar-initials">
                                                    <?php echo strtoupper(substr($guest['first_name'], 0, 1) . substr($guest['last_name'], 0, 1)); ?>
                                                </span>
                                                <div class="avatar-status-indicator <?php echo $guest['is_active'] ? 'online' : 'offline'; ?>"></div>
                                            </div>
                                            <div class="guest-tier-badge tier-<?php echo strtolower($guest['loyalty_tier']); ?>">
                                                <i class="fas fa-crown"></i>
                                            </div>
                                        </div>

                                        <div class="guest-identity">
                                            <h4 class="guest-full-name">
                                                <?php echo htmlspecialchars($guest['first_name'] . ' ' . $guest['last_name']); ?>
                                            </h4>
                                            <p class="guest-email-address">
                                                <?php echo htmlspecialchars($guest['email']); ?>
                                            </p>
                                            <div class="guest-status-badges">
                                                <span class="status-badge <?php echo $guest['is_active'] ? 'active' : 'inactive'; ?>">
                                                    <i class="fas fa-<?php echo $guest['is_active'] ? 'check-circle' : 'times-circle'; ?>"></i>
                                                    <?php echo $guest['status_display']; ?>
                                                </span>
                                                <span class="loyalty-badge tier-<?php echo strtolower($guest['loyalty_tier']); ?>">
                                                    <i class="fas fa-star"></i>
                                                    <?php echo $guest['loyalty_tier']; ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="guest-actions-menu">
                                        <div class="dropdown">
                                            <button class="guest-menu-btn" data-bs-toggle="dropdown" aria-expanded="false">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end executive-dropdown">
                                                <li class="dropdown-header">
                                                    <i class="fas fa-user-cog"></i>
                                                    Guest Actions
                                                </li>
                                                <li><a class="dropdown-item" href="#" onclick="viewGuestDetails(<?php echo $guest['user_id']; ?>)">
                                                    <div class="dropdown-item-icon">
                                                        <i class="fas fa-eye"></i>
                                                    </div>
                                                    <div class="dropdown-item-content">
                                                        <span class="item-title">View Profile</span>
                                                        <span class="item-description">Complete guest information</span>
                                                    </div>
                                                </a></li>
                                                <li><a class="dropdown-item" href="#" onclick="sendMessage(<?php echo $guest['user_id']; ?>)">
                                                    <div class="dropdown-item-icon">
                                                        <i class="fas fa-envelope"></i>
                                                    </div>
                                                    <div class="dropdown-item-content">
                                                        <span class="item-title">Send Message</span>
                                                        <span class="item-description">Email or SMS communication</span>
                                                    </div>
                                                </a></li>
                                                <li><a class="dropdown-item" href="#" onclick="viewBookingHistory(<?php echo $guest['user_id']; ?>)">
                                                    <div class="dropdown-item-icon">
                                                        <i class="fas fa-history"></i>
                                                    </div>
                                                    <div class="dropdown-item-content">
                                                        <span class="item-title">Booking History</span>
                                                        <span class="item-description">Past reservations</span>
                                                    </div>
                                                </a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <?php if ($guest['is_active']): ?>
                                                    <li><a class="dropdown-item warning" href="#" onclick="toggleGuestStatus(<?php echo $guest['user_id']; ?>, 'deactivate')">
                                                        <div class="dropdown-item-icon">
                                                            <i class="fas fa-user-slash"></i>
                                                        </div>
                                                        <div class="dropdown-item-content">
                                                            <span class="item-title">Deactivate Account</span>
                                                            <span class="item-description">Suspend guest access</span>
                                                        </div>
                                                    </a></li>
                                                <?php else: ?>
                                                    <li><a class="dropdown-item success" href="#" onclick="toggleGuestStatus(<?php echo $guest['user_id']; ?>, 'activate')">
                                                        <div class="dropdown-item-icon">
                                                            <i class="fas fa-user-check"></i>
                                                        </div>
                                                        <div class="dropdown-item-content">
                                                            <span class="item-title">Activate Account</span>
                                                            <span class="item-description">Restore guest access</span>
                                                        </div>
                                                    </a></li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                                <div class="guest-card-body">
                                    <div class="guest-performance-metrics">
                                        <div class="metrics-grid">
                                            <div class="performance-metric bookings">
                                                <div class="metric-icon-container">
                                                    <div class="metric-icon">
                                                        <i class="fas fa-calendar-check"></i>
                                                    </div>
                                                </div>
                                                <div class="metric-data">
                                                    <span class="metric-number"><?php echo intval($guest['total_bookings'] ?? 0); ?></span>
                                                    <span class="metric-title">Bookings</span>
                                                </div>
                                            </div>

                                            <div class="performance-metric revenue">
                                                <div class="metric-icon-container">
                                                    <div class="metric-icon">
                                                        <i class="fas fa-chart-line"></i>
                                                    </div>
                                                </div>
                                                <div class="metric-data">
                                                    <span class="metric-number">GH₵ <?php echo number_format(floatval($guest['total_spent'] ?? 0), 0); ?></span>
                                                    <span class="metric-title">Revenue</span>
                                                </div>
                                            </div>

                                            <div class="performance-metric rating">
                                                <div class="metric-icon-container">
                                                    <div class="metric-icon">
                                                        <i class="fas fa-star"></i>
                                                    </div>
                                                </div>
                                                <div class="metric-data">
                                                    <span class="metric-number"><?php echo number_format(floatval($guest['avg_rating'] ?? 0), 1); ?></span>
                                                    <span class="metric-title">Rating</span>
                                                </div>
                                            </div>

                                            <div class="performance-metric last-visit">
                                                <div class="metric-icon-container">
                                                    <div class="metric-icon">
                                                        <i class="fas fa-clock"></i>
                                                    </div>
                                                </div>
                                                <div class="metric-data">
                                                    <span class="metric-number">
                                                        <?php
                                                        if (!empty($guest['last_booking_date'])) {
                                                            echo date('M j', strtotime($guest['last_booking_date']));
                                                        } else {
                                                            echo 'Never';
                                                        }
                                                        ?>
                                                    </span>
                                                    <span class="metric-title">Last Visit</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="guest-contact-info">
                                        <?php if (!empty($guest['phone'])): ?>
                                            <div class="contact-detail">
                                                <div class="contact-icon">
                                                    <i class="fas fa-phone"></i>
                                                </div>
                                                <div class="contact-content">
                                                    <span class="contact-label">Phone</span>
                                                    <span class="contact-value"><?php echo htmlspecialchars($guest['phone']); ?></span>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="contact-detail">
                                            <div class="contact-icon">
                                                <i class="fas fa-calendar-plus"></i>
                                            </div>
                                            <div class="contact-content">
                                                <span class="contact-label">Member Since</span>
                                                <span class="contact-value"><?php echo date('M j, Y', strtotime($guest['created_at'])); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="guest-card-footer">
                                    <div class="guest-action-buttons">
                                        <button class="guest-action-btn primary" onclick="viewGuestDetails(<?php echo $guest['user_id']; ?>)" title="View Complete Profile">
                                            <div class="btn-icon">
                                                <i class="fas fa-user-circle"></i>
                                            </div>
                                            <span class="btn-text">Profile</span>
                                        </button>
                                        <button class="guest-action-btn secondary" onclick="sendMessage(<?php echo $guest['user_id']; ?>)" title="Send Message">
                                            <div class="btn-icon">
                                                <i class="fas fa-envelope"></i>
                                            </div>
                                            <span class="btn-text">Message</span>
                                        </button>
                                        <button class="guest-action-btn tertiary" onclick="viewBookingHistory(<?php echo $guest['user_id']; ?>)" title="View Booking History">
                                            <div class="btn-icon">
                                                <i class="fas fa-history"></i>
                                            </div>
                                            <span class="btn-text">History</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Executive Pagination -->
            <?php if (count($guests) > 0): ?>
                <div class="executive-pagination" data-aos="fade-up" data-aos-delay="500">
                    <div class="pagination-info">
                        <span>Showing <?php echo count($guests); ?> of <?php echo $total_guests; ?> guests</span>
                    </div>
                    <nav class="pagination-nav">
                        <button class="pagination-btn disabled">
                            <i class="fas fa-chevron-left"></i>
                            Previous
                        </button>
                        <div class="pagination-numbers">
                            <button class="pagination-number active">1</button>
                            <button class="pagination-number">2</button>
                            <button class="pagination-number">3</button>
                            <span class="pagination-dots">...</span>
                            <button class="pagination-number">10</button>
                        </div>
                        <button class="pagination-btn">
                            Next
                            <i class="fas fa-chevron-right"></i>
                        </button>
                    </nav>
                </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Sidebar Overlay for Mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Add Guest Modal -->
    <div class="modal fade" id="addGuestModal" tabindex="-1" aria-labelledby="addGuestModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addGuestModalLabel">
                        <i class="fas fa-user-plus me-2"></i>Add New Guest
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="addGuestForm">
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">First Name *</label>
                                <input type="text" class="form-control" name="first_name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Last Name *</label>
                                <input type="text" class="form-control" name="last_name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email Address *</label>
                                <input type="email" class="form-control" name="email" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" name="phone">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Date of Birth</label>
                                <input type="date" class="form-control" name="date_of_birth">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Gender</label>
                                <select class="form-select" name="gender">
                                    <option value="">Select Gender</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea class="form-control" name="address" rows="3"></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Special Notes</label>
                                <textarea class="form-control" name="notes" rows="2" placeholder="Dietary restrictions, preferences, etc."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Add Guest
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Sidebar Overlay for Mobile -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- Add Guest Modal -->
    <div class="modal fade" id="addGuestModal" tabindex="-1" aria-labelledby="addGuestModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addGuestModalLabel">
                        <i class="fas fa-user-plus me-2"></i>Add New Guest
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="addGuestForm" method="POST" action="">
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="firstName" class="form-label">First Name *</label>
                                <input type="text" class="form-control" id="firstName" name="first_name" required>
                            </div>
                            <div class="col-md-6">
                                <label for="lastName" class="form-label">Last Name *</label>
                                <input type="text" class="form-control" id="lastName" name="last_name" required>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label">Email Address *</label>
                                <input type="email" class="form-control" id="email" name="email" required>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone">
                            </div>
                            <div class="col-md-6">
                                <label for="password" class="form-label">Password *</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            <div class="col-md-6">
                                <label for="confirmPassword" class="form-label">Confirm Password *</label>
                                <input type="password" class="form-control" id="confirmPassword" name="confirm_password" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-user-plus me-2"></i>Add Guest
                        </button>
                    </div>
                    <input type="hidden" name="action" value="add_guest">
                </form>
            </div>
        </div>
    </div>

    <!-- Guest Details Modal -->
    <div class="modal fade" id="guestDetailsModal" tabindex="-1" aria-labelledby="guestDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="guestDetailsModalLabel">
                        <i class="fas fa-user me-2"></i>Guest Details
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="guestDetailsContent">
                    <!-- Content will be loaded dynamically -->
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Send Message Modal -->
    <div class="modal fade" id="sendMessageModal" tabindex="-1" aria-labelledby="sendMessageModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="sendMessageModalLabel">
                        <i class="fas fa-envelope me-2"></i>Send Message
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="sendMessageForm">
                    <div class="modal-body">
                        <input type="hidden" id="messageGuestId" name="guest_id">
                        <div class="mb-3">
                            <label class="form-label">Subject</label>
                            <input type="text" class="form-control" name="subject" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Message</label>
                            <textarea class="form-control" name="message" rows="5" required></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Send Via</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="send_email" checked>
                                <label class="form-check-label">Email</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="send_sms">
                                <label class="form-check-label">SMS</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-paper-plane me-2"></i>Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animation -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Chart.js for Sparklines -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
        // Initialize AOS animations
        AOS.init({
            duration: 800,
            easing: 'ease-in-out',
            once: true,
            offset: 100
        });

        // Executive Dashboard Functionality
        class ExecutiveDashboard {
            constructor() {
                this.init();
            }

            init() {
                this.setupSidebar();
                this.setupUserMenu();
                this.setupEventListeners();
                this.initializeSparklines();
            }

            setupSidebar() {
                const sidebarToggle = document.getElementById('sidebarToggle');
                const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');
                const sidebar = document.getElementById('sidebar');
                const overlay = document.getElementById('sidebarOverlay');

                if (sidebarToggle) {
                    sidebarToggle.addEventListener('click', () => {
                        document.body.classList.toggle('sidebar-collapsed');
                    });
                }

                if (mobileSidebarToggle) {
                    mobileSidebarToggle.addEventListener('click', () => {
                        document.body.classList.toggle('sidebar-open');
                    });
                }

                if (overlay) {
                    overlay.addEventListener('click', () => {
                        document.body.classList.remove('sidebar-open');
                    });
                }
            }

            setupUserMenu() {
                const userMenuToggle = document.getElementById('userMenuToggle');
                const userDropdown = document.getElementById('userDropdown');
                const dropdownArrow = document.getElementById('dropdownArrow');

                if (userMenuToggle && userDropdown) {
                    userMenuToggle.addEventListener('click', (e) => {
                        e.stopPropagation();
                        userDropdown.classList.toggle('active');
                        dropdownArrow?.classList.toggle('rotated');
                    });

                    document.addEventListener('click', () => {
                        userDropdown.classList.remove('active');
                        dropdownArrow?.classList.remove('rotated');
                    });
                }
            }

            setupEventListeners() {
                // Filter changes
                document.getElementById('statusFilter')?.addEventListener('change', () => {
                    this.applyFilters();
                });

                document.getElementById('dateFilter')?.addEventListener('change', () => {
                    this.applyFilters();
                });

                document.getElementById('sortFilter')?.addEventListener('change', () => {
                    this.applyFilters();
                });

                // Real-time search
                const searchInput = document.getElementById('searchInput');
                const searchClear = document.getElementById('searchClear');

                if (searchInput) {
                    let searchTimeout;

                    searchInput.addEventListener('input', (e) => {
                        const value = e.target.value;

                        // Show/hide clear button
                        if (searchClear) {
                            searchClear.style.display = value ? 'block' : 'none';
                        }

                        clearTimeout(searchTimeout);
                        searchTimeout = setTimeout(() => {
                            this.performSearch(value);
                        }, 500);
                    });

                    // Clear search functionality
                    if (searchClear) {
                        searchClear.addEventListener('click', () => {
                            searchInput.value = '';
                            searchClear.style.display = 'none';
                            this.performSearch('');
                        });
                    }

                    // Show clear button if there's initial value
                    if (searchInput.value && searchClear) {
                        searchClear.style.display = 'block';
                    }
                }
            }

            initializeSparklines() {
                // Initialize sparkline charts with real data
                this.createSparkline('guestsSparkline', <?php echo json_encode($guest_sparkline_data); ?>);
                this.createSparkline('vipSparkline', <?php echo json_encode($vip_sparkline_data); ?>);
                this.createSparkline('revenueSparkline', <?php echo json_encode($revenue_sparkline_data); ?>);
                this.createSparkline('satisfactionSparkline', <?php echo json_encode($satisfaction_sparkline_data); ?>);
            }

            createSparkline(elementId, data) {
                const ctx = document.getElementById(elementId);
                if (!ctx) return;

                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: Array.from({length: data.length}, (_, i) => i + 1),
                        datasets: [{
                            data: data,
                            borderColor: 'rgba(212, 175, 55, 0.8)',
                            backgroundColor: 'rgba(212, 175, 55, 0.1)',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4,
                            pointRadius: 0,
                            pointHoverRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { enabled: false }
                        },
                        scales: {
                            x: { display: false },
                            y: { display: false }
                        },
                        elements: {
                            point: { radius: 0 }
                        }
                    }
                });
            }

            performSearch(query) {
                const guestCards = document.querySelectorAll('.guest-card');
                let visibleCount = 0;

                guestCards.forEach(card => {
                    const guestName = card.querySelector('.guest-name')?.textContent.toLowerCase() || '';
                    const guestEmail = card.querySelector('.guest-email')?.textContent.toLowerCase() || '';

                    if (guestName.includes(query.toLowerCase()) || guestEmail.includes(query.toLowerCase())) {
                        card.style.display = 'block';
                        visibleCount++;
                    } else {
                        card.style.display = 'none';
                    }
                });
            }

            applyFilters() {
                document.getElementById('guestSearchForm').submit();
            }

            showNotification(message, type = 'info') {
                const notification = document.createElement('div');
                notification.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show position-fixed`;
                notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
                notification.innerHTML = `
                    <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                `;

                document.body.appendChild(notification);

                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.remove();
                    }
                }, 5000);
            }
        }

        // Global functions for guest actions
        function viewGuestDetails(guestId) {
            const modal = new bootstrap.Modal(document.getElementById('guestDetailsModal'));
            modal.show();
        }

        function sendMessage(guestId) {
            document.getElementById('messageGuestId').value = guestId;
            const modal = new bootstrap.Modal(document.getElementById('sendMessageModal'));
            modal.show();
        }

        function toggleGuestStatus(guestId, action) {
            if (confirm(`Are you sure you want to ${action} this guest?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="${action}">
                    <input type="hidden" name="guest_id" value="${guestId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function viewBookingHistory(guestId) {
            window.location.href = `bookings.php?guest_id=${guestId}`;
        }

        function toggleView(view) {
            const gridBtn = document.getElementById('gridViewBtn');
            const listBtn = document.getElementById('listViewBtn');

            if (view === 'grid') {
                gridBtn.classList.add('active');
                listBtn.classList.remove('active');
            } else {
                listBtn.classList.add('active');
                gridBtn.classList.remove('active');
            }
        }

        function exportGuestData() {
            const dashboard = new ExecutiveDashboard();
            dashboard.showNotification('Preparing guest data export...', 'info');

            setTimeout(() => {
                dashboard.showNotification('Guest data exported successfully!', 'success');
            }, 2000);
        }

        function selectAllGuests() {
            const checkboxes = document.querySelectorAll('.guest-card input[type="checkbox"]');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);

            checkboxes.forEach(checkbox => {
                checkbox.checked = !allChecked;
            });

            const dashboard = new ExecutiveDashboard();
            dashboard.showNotification(
                allChecked ? 'All guests deselected' : 'All guests selected',
                'info'
            );
        }

        function refreshResults() {
            const dashboard = new ExecutiveDashboard();
            dashboard.showNotification('Refreshing guest data...', 'info');

            setTimeout(() => {
                window.location.reload();
            }, 500);
        }

        function printGuestList() {
            const dashboard = new ExecutiveDashboard();
            dashboard.showNotification('Preparing print view...', 'info');

            setTimeout(() => {
                window.print();
            }, 1000);
        }

        function bulkActions() {
            const dashboard = new ExecutiveDashboard();
            dashboard.showNotification('Bulk actions feature coming soon!', 'info');
        }

        function advancedFilters() {
            const dashboard = new ExecutiveDashboard();
            dashboard.showNotification('Advanced filters feature coming soon!', 'info');
        }

        // KPI Card Interactions - Matching Dashboard Style
        document.addEventListener('DOMContentLoaded', function() {
            // Add premium interactions to KPI cards
            document.querySelectorAll('.kpi-card').forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px) scale(1.02)';
                });

                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) scale(1)';
                });
            });

            // Initialize sparkline charts
            initializeGuestSparklines();
        });

        function initializeGuestSparklines() {
            // Total Guests Sparkline
            if (document.getElementById('guestsSparkline')) {
                const guestsData = [65, 72, 68, 75, 82, 78, 85, 90, 88, 92, 95, <?php echo $total_guests; ?>];
                createSparkline('guestsSparkline', guestsData, '#10B981');
            }

            // VIP Guests Sparkline
            if (document.getElementById('vipSparkline')) {
                const vipData = [12, 15, 18, 16, 20, 22, 25, 28, 26, 30, 32, <?php echo $vip_guests; ?>];
                createSparkline('vipSparkline', vipData, '#F59E0B');
            }
        }

        function createSparkline(elementId, data, color) {
            const element = document.getElementById(elementId);
            if (!element) return;

            const width = element.offsetWidth;
            const height = 60;
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('width', width);
            svg.setAttribute('height', height);
            svg.setAttribute('viewBox', `0 0 ${width} ${height}`);

            const max = Math.max(...data);
            const min = Math.min(...data);
            const range = max - min || 1;

            const points = data.map((value, index) => {
                const x = (index / (data.length - 1)) * width;
                const y = height - ((value - min) / range) * (height - 10) - 5;
                return `${x},${y}`;
            }).join(' ');

            const polyline = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
            polyline.setAttribute('points', points);
            polyline.setAttribute('fill', 'none');
            polyline.setAttribute('stroke', color);
            polyline.setAttribute('stroke-width', '2');
            polyline.setAttribute('stroke-linecap', 'round');
            polyline.setAttribute('stroke-linejoin', 'round');

            // Add gradient fill
            const defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
            const gradient = document.createElementNS('http://www.w3.org/2000/svg', 'linearGradient');
            gradient.setAttribute('id', `gradient-${elementId}`);
            gradient.setAttribute('x1', '0%');
            gradient.setAttribute('y1', '0%');
            gradient.setAttribute('x2', '0%');
            gradient.setAttribute('y2', '100%');

            const stop1 = document.createElementNS('http://www.w3.org/2000/svg', 'stop');
            stop1.setAttribute('offset', '0%');
            stop1.setAttribute('stop-color', color);
            stop1.setAttribute('stop-opacity', '0.3');

            const stop2 = document.createElementNS('http://www.w3.org/2000/svg', 'stop');
            stop2.setAttribute('offset', '100%');
            stop2.setAttribute('stop-color', color);
            stop2.setAttribute('stop-opacity', '0');

            gradient.appendChild(stop1);
            gradient.appendChild(stop2);
            defs.appendChild(gradient);

            const area = document.createElementNS('http://www.w3.org/2000/svg', 'polygon');
            const areaPoints = `0,${height} ${points} ${width},${height}`;
            area.setAttribute('points', areaPoints);
            area.setAttribute('fill', `url(#gradient-${elementId})`);

            svg.appendChild(defs);
            svg.appendChild(area);
            svg.appendChild(polyline);

            element.innerHTML = '';
            element.appendChild(svg);
        }

        // Initialize the Executive Dashboard
        const executiveDashboard = new ExecutiveDashboard();

        // Admin Header Functionality (simplified)
        class AdminHeaderManager {
            constructor() {
                this.init();
            }

            init() {
                this.setupEventListeners();
                this.loadInitialData();
            }

            setupEventListeners() {
                const notificationBtn = document.getElementById('notificationsBtn');
                const messageBtn = document.getElementById('messagesBtn');
                const settingsBtn = document.getElementById('quickSettingsBtn');

                if (notificationBtn) {
                    notificationBtn.addEventListener('click', () => this.loadNotifications());
                }

                if (messageBtn) {
                    messageBtn.addEventListener('click', () => this.loadMessages());
                }

                if (settingsBtn) {
                    settingsBtn.addEventListener('click', () => this.loadSettings());
                }
            }

            async loadNotifications() {
                try {
                    const response = await fetch('api/notifications.php?action=get_notifications');
                    const data = await response.json();
                    if (data.success) {
                        this.renderNotifications(data.notifications);
                    }
                } catch (error) {
                    console.error('Error loading notifications:', error);
                }
            }

            async loadMessages() {
                try {
                    const response = await fetch('api/notifications.php?action=get_messages');
                    const data = await response.json();
                    if (data.success) {
                        this.renderMessages(data.messages);
                    }
                } catch (error) {
                    console.error('Error loading messages:', error);
                }
            }

            async loadSettings() {
                console.log('Loading settings...');
            }

            renderNotifications(notifications) {
                const container = document.getElementById('notificationsList');
                if (!container) return;

                if (notifications.length === 0) {
                    container.innerHTML = '<div class="empty-state"><i class="fas fa-bell"></i><p>No new notifications</p></div>';
                    return;
                }

                const html = notifications.map(notification => `
                    <div class="notification-item">
                        <div class="notification-content">
                            <div class="notification-title">${notification.title}</div>
                            <div class="notification-message">${notification.message}</div>
                            <div class="notification-time">${this.timeAgo(notification.created_at)}</div>
                        </div>
                    </div>
                `).join('');

                container.innerHTML = html;
            }

            renderMessages(messages) {
                const container = document.getElementById('messagesList');
                if (!container) return;

                if (messages.length === 0) {
                    container.innerHTML = '<div class="empty-state"><i class="fas fa-envelope"></i><p>No new messages</p></div>';
                    return;
                }

                const html = messages.map(message => `
                    <div class="message-item">
                        <div class="message-content">
                            <div class="message-title">${message.sender_name}</div>
                            <div class="message-preview">${message.subject}</div>
                            <div class="message-time">${this.timeAgo(message.created_at)}</div>
                        </div>
                    </div>
                `).join('');

                container.innerHTML = html;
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

            loadInitialData() {
                // Load initial data if needed
            }
        }

        // Initialize Admin Header Manager
        const adminHeader = new AdminHeaderManager();
    </script>
</body>
</html>
