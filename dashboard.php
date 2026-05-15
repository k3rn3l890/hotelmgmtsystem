<?php
session_start();
require_once 'config/config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    header('Location: auth/login.php');
    exit();
}

// Redirect admin users to admin dashboard
if ($_SESSION['user_type'] === 'admin') {
    header('Location: admin/dashboard.php');
    exit();
}

$user_id = $_SESSION['user_id'];

// Get user data
$user = fetchOne("SELECT * FROM users WHERE user_id = ?", [$user_id]);

// Get user's recent bookings
$recent_bookings = fetchAll("
    SELECT b.*, rc.category_name, r.room_number
    FROM bookings b
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    WHERE b.user_id = ?
    ORDER BY b.booking_date DESC
    LIMIT 3
", [$user_id]);

// Ensure we have an array
if (!is_array($recent_bookings)) {
    $recent_bookings = [];
}

// Get total bookings count
$total_bookings_result = fetchOne("SELECT COUNT(*) as count FROM bookings WHERE user_id = ?", [$user_id]);
$total_bookings = $total_bookings_result ? $total_bookings_result['count'] : 0;

// Get upcoming bookings
$upcoming_bookings = fetchAll("
    SELECT b.*, rc.category_name, r.room_number
    FROM bookings b
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    WHERE b.user_id = ? AND b.check_in_date >= CURDATE() AND b.booking_status = 'confirmed'
    ORDER BY b.check_in_date ASC
    LIMIT 2
", [$user_id]);

// Ensure we have an array
if (!is_array($upcoming_bookings)) {
    $upcoming_bookings = [];
}

// Get available rooms for quick booking - using same query structure as search.php
$available_rooms = fetchAll("
    SELECT DISTINCT rc.category_id, rc.category_name, rc.description, rc.base_price, rc.max_occupancy,
           (SELECT ri.image_url FROM room_images ri
            JOIN rooms r2 ON ri.room_id = r2.room_id
            WHERE r2.category_id = rc.category_id AND ri.is_primary = 1
            LIMIT 1) as primary_image,
           COALESCE(COUNT(r.room_id), 0) as available_count
    FROM room_categories rc
    LEFT JOIN rooms r ON rc.category_id = r.category_id
                      AND r.is_available = 1
                      AND r.maintenance_status = 'available'
    GROUP BY rc.category_id, rc.category_name, rc.description, rc.base_price, rc.max_occupancy
    HAVING available_count > 0
    ORDER BY rc.base_price ASC
    LIMIT 6
");

// Ensure we have an array
if (!is_array($available_rooms)) {
    $available_rooms = [];
}

// Do NOT show dummy/mock rooms when no rooms are available

// Debug: Check what we got (uncomment for debugging)
// echo "<!-- Debug: Available rooms count: " . count($available_rooms) . " -->";
// if (!empty($available_rooms)) {
//     echo "<!-- Debug: First room data: " . print_r($available_rooms[0], true) . " -->";
// }

// Debug: Check actual image URLs in database
// $sample_images = fetchAll("SELECT image_url FROM room_images LIMIT 5", []);
// echo "<!-- Debug: Sample image URLs: " . print_r($sample_images, true) . " -->";

// Get user statistics
$user_stats = [
    'total_bookings' => $total_bookings,
    'upcoming_bookings' => count($upcoming_bookings),
    'member_since' => isset($user['date_created']) && $user['date_created'] ? date('F Y', strtotime($user['date_created'])) : 'Unknown',
    'last_booking' => !empty($recent_bookings) && isset($recent_bookings[0]['booking_date']) && $recent_bookings[0]['booking_date'] ? date('M j, Y', strtotime($recent_bookings[0]['booking_date'])) : 'No bookings yet'
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo SITE_NAME; ?> | Your Luxury Experience</title>
    
    <!-- Luxury Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400&family=Montserrat:wght@300;400;500;600;700&family=Lora:ital,wght@0,400;0,500;0,600;1,400;1,500&display=swap" rel="stylesheet">
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        /* Navbar blur effect */
        .luxury-nav.scrolled {
            background-color: rgba(26, 26, 26, 0.8) !important;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        /* Ensure content doesn't jump when navbar becomes fixed */
        body {
            padding-top: 80px;
        }
        
        @media (max-width: 991.98px) {
            .luxury-nav {
                background-color: rgba(26, 26, 26, 0.95) !important;
                backdrop-filter: blur(10px);
                -webkit-backdrop-filter: blur(10px);
            }
            
            .navbar-collapse {
                background-color: rgba(26, 26, 26, 0.95);
                padding: 15px;
                border-radius: 8px;
                margin-top: 10px;
            }
        }
        
        :root {
            --luxury-black: #1a1a1a;
            --luxury-gold: #d4af37;
            --luxury-white: #ffffff;
            --luxury-pearl: #f8f9fa;
            --luxury-charcoal: #2c2c2c;
            --luxury-cream: #faf8f5;
            --luxury-shadow: rgba(212, 175, 55, 0.1);
            --luxury-border: rgba(212, 175, 55, 0.2);
        }

        body {
            font-family: 'Lora', serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            min-height: 100vh;
        }

        /* Premium Dashboard Widgets */
        .dashboard-widget {
            background: linear-gradient(145deg, #ffffff 0%, #fafafa 100%);
            border-radius: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08), 0 2px 8px rgba(212, 175, 55, 0.1);
            border: 1px solid var(--luxury-border);
            margin-bottom: 2rem;
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }

        .dashboard-widget::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--luxury-gold) 0%, #f4d03f  100%);
        }

        .dashboard-widget:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 48px rgba(0, 0, 0, 0.12), 0 4px 16px rgba(212, 175, 55, 0.15);
        }

        .widget-header {
            padding: 2rem 2rem 1rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-bottom: 1px solid var(--luxury-border);
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .widget-icon {
            width: 56px;
            height: 56px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
            flex-shrink: 0;
        }

        .widget-icon i {
            font-size: 1.5rem;
            color: white;
        }

        .widget-title h4 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin: 0;
            line-height: 1.2;
        }

        .widget-title p {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
            margin: 0.25rem 0 0;
            font-weight: 400;
        }

        .widget-content {
            padding: 2rem;
        }

        /* Empty States */
        .empty-state-small {
            text-align: center;
            padding: 3rem 1.5rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-radius: 16px;
            border: 2px dashed var(--luxury-border);
        }

        .empty-icon-small {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.3);
        }

        .empty-icon-small i {
            font-size: 2rem;
            color: white;
        }

        .empty-title-small {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.5rem;
        }

        .empty-text-small {
            font-family: 'Montserrat', sans-serif;
            color: #666;
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
        }

        .empty-action-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
        }

        .empty-action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
            color: white;
        }

        /* Account Info */
        .account-info {
            display: grid;
            gap: 1.5rem;
        }

        .account-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 1.5rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-radius: 12px;
            border: 1px solid var(--luxury-border);
            transition: all 0.3s ease;
        }

        .account-item:hover {
            transform: translateX(4px);
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.15);
        }

        .account-label {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            font-weight: 500;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .account-value {
            font-family: 'Lora', serif;
            font-size: 1rem;
            font-weight: 500;
            color: var(--luxury-black);
        }

        .account-value.gold {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-weight: 600;
        }

        /* Widget Footer */
        .widget-footer {
            padding: 1.5rem 2rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-top: 1px solid var(--luxury-border);
        }

        .widget-action {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--luxury-gold);
            text-decoration: none;
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            border: 1px solid transparent;
        }

        .widget-action:hover {
            color: var(--luxury-gold);
            background: rgba(212, 175, 55, 0.1);
            border-color: var(--luxury-border);
            transform: translateX(4px);
        }

        /* Booking Widget Items */
        .bookings-list-widget {
            display: grid;
            gap: 1rem;
        }

        .booking-widget-item {
            display: flex;
            gap: 1rem;
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-radius: 12px;
            border: 1px solid var(--luxury-border);
            transition: all 0.3s ease;
        }

        .booking-widget-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.15);
        }

        .booking-date {
            text-align: center;
            padding: 1rem;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border-radius: 12px;
            color: white;
            min-width: 80px;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
        }

        .date-day {
            display: block;
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1;
        }

        .date-month {
            display: block;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 0.25rem;
        }

        .booking-details {
            flex: 1;
        }

        .booking-room {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.5rem;
        }

        .booking-info {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
            margin-bottom: 0.75rem;
            line-height: 1.5;
        }

        .booking-status-small {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-confirmed {
            background: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            color: white;
        }

        .status-pending {
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            color: white;
        }

        /* Activity List */
        .activity-list {
            display: grid;
            gap: 1rem;
        }

        .activity-item {
            display: flex;
            gap: 1rem;
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-radius: 12px;
            border: 1px solid var(--luxury-border);
            transition: all 0.3s ease;
        }

        .activity-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.15);
        }

        .activity-icon {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
            flex-shrink: 0;
        }

        .activity-icon i {
            font-size: 1.125rem;
            color: white;
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.5rem;
        }

        .activity-details {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
            margin-bottom: 0.75rem;
            line-height: 1.5;
        }

        .activity-status {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Room Card Styles */
        .room-card {
            background: linear-gradient(145deg, #ffffff 0%, #fafafa 100%);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--luxury-border);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            margin-bottom: 1.5rem;
        }

        .room-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 16px 48px rgba(0, 0, 0, 0.12), 0 4px 16px rgba(212, 175, 55, 0.15);
        }

        .room-image {
            position: relative;
            height: 200px;
            overflow: hidden;
        }

        .room-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.4s ease;
        }

        .room-card:hover .room-image img {
            transform: scale(1.05);
        }

        .room-placeholder {
            border-radius: 0;
            font-family: 'Cormorant Garamond', serif;
            position: relative;
            overflow: hidden;
        }

        .room-placeholder::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(1px);
        }

        .room-placeholder > div {
            position: relative;
            z-index: 1;
        }

        .room-availability {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
        }

        .room-content {
            padding: 1.5rem;
        }

        .room-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.75rem;
        }

        .room-description {
            font-family: 'Lora', serif;
            color: #666;
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        .room-features {
            display: flex;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .feature {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
        }

        .feature i {
            color: var(--luxury-gold);
        }

        .room-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .room-price {
            display: flex;
            flex-direction: column;
        }

        .price {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--luxury-gold);
        }

        .period {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .book-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
        }

        .book-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
            color: white;
        }

        .rooms-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 2rem;
            margin-top: 2rem;
        }

        /* Header User Button Override - Gold Theme */
        .luxury-nav-actions .luxury-btn-primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%) !important;
            color: white !important;
            border: none;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .luxury-nav-actions .luxury-btn-primary:hover {
            background: linear-gradient(135deg, #f4d03f 0%, var(--luxury-gold) 100%) !important;
            color: white !important;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
        }

        .luxury-nav-actions .luxury-btn-primary i {
            color: white !important;
        }

        .luxury-nav-actions .luxury-btn-primary:hover i {
            color: white !important;
        }

        /* Premium Header Navigation - Luxury Hotel Standards */
        .luxury-nav-links .nav-link {
            color: rgba(255, 255, 255, 0.9) !important;
            font-family: 'Cormorant Garamond', serif !important;
            font-weight: 500 !important;
            font-size: 1.125rem !important;
            letter-spacing: 0.8px !important;
            padding: 1rem 1.75rem !important;
            border-radius: 0 !important;
            transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94) !important;
            position: relative !important;
            text-decoration: none !important;
            background: transparent !important;
            border: none !important;
            text-transform: none !important;
        }

        .luxury-nav-links .nav-link::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 50%;
            width: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--luxury-gold), transparent);
            transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
            transform: translateX(-50%);
            opacity: 0;
        }

        .luxury-nav-links .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.08), rgba(244, 208, 63, 0.05));
            opacity: 0;
            transition: all 0.4s cubic-bezier(0.25, 0.46, 0.45, 0.94);
            border-radius: 6px;
        }

        .luxury-nav-links .nav-link:hover {
            color: var(--luxury-gold) !important;
            transform: translateY(-1px) !important;
        }

        .luxury-nav-links .nav-link:hover::after {
            width: 60%;
            opacity: 1;
        }

        .luxury-nav-links .nav-link:hover::before {
            opacity: 1;
        }

        .luxury-nav-links .nav-link.active {
            color: var(--luxury-gold) !important;
            font-weight: 600 !important;
        }

        .luxury-nav-links .nav-link.active::after {
            width: 60%;
            opacity: 1;
            height: 2px;
        }

        .luxury-nav-links .nav-link.active::before {
            opacity: 0.7;
        }

        /* Premium Brand Styling */
        .luxury-brand {
            transition: all 0.3s ease !important;
        }

        .luxury-brand:hover {
            transform: translateY(-1px) !important;
        }

        .luxury-brand .brand-name {
            color: var(--luxury-gold) !important;
            font-family: 'Cormorant Garamond', serif !important;
            font-weight: 600 !important;
            font-size: 1.75rem !important;
            letter-spacing: 1px !important;
        }

        .luxury-brand .brand-tagline {
            color: rgba(255, 255, 255, 0.85) !important;
            font-family: 'Montserrat', sans-serif !important;
            font-weight: 300 !important;
            font-size: 0.875rem !important;
            letter-spacing: 2px !important;
            text-transform: uppercase !important;
        }

        .luxury-brand .brand-icon {
            background: linear-gradient(135deg, var(--luxury-gold), #f4d03f) !important;
            -webkit-background-clip: text !important;
            -webkit-text-fill-color: transparent !important;
            background-clip: text !important;
        }

        .luxury-brand .brand-icon i {
            font-size: 1.5rem !important;
        }

        /* Sophisticated Black Navigation Container */
        .luxury-nav {
            background: linear-gradient(135deg, #1a1a1a 0%, #000000 100%) !important;
            backdrop-filter: blur(20px) !important;
            border-bottom: 1px solid rgba(212, 175, 55, 0.2) !important;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3) !important;
        }

        .luxury-nav.scrolled {
            background: linear-gradient(135deg, #000000 0%, #1a1a1a 100%) !important;
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.4) !important;
            border-bottom: 1px solid rgba(212, 175, 55, 0.3) !important;
        }

        /* Mobile Premium Navigation */
        @media (max-width: 991.98px) {
            .luxury-nav-links .nav-link {
                padding: 1.25rem 2rem !important;
                margin: 0.5rem 0 !important;
                text-align: left !important;
                border-bottom: 1px solid rgba(212, 175, 55, 0.1) !important;
            }

            .luxury-nav-links .nav-link:hover {
                transform: translateX(12px) !important;
                background: rgba(212, 175, 55, 0.05) !important;
            }

            .luxury-nav-links .nav-link::after {
                display: none;
            }

            .luxury-nav-links .nav-link::before {
                left: 0;
                border-radius: 0;
            }
        }


    </style>
</head>
<body>
    <!-- Premium Navigation -->
    <nav class="navbar navbar-expand-lg luxury-nav fixed-top" id="mainNavbar">
        <div class="container">
            <a class="navbar-brand luxury-brand" href="dashboard.php">
                <div class="brand-container">
                    <div class="brand-icon">
                        <i class="fas fa-crown"></i>
                    </div>
                    <div class="brand-text">
                        <span class="brand-name">Evita</span>
                        <span class="brand-tagline">Hotel</span>
                    </div>
                </div>
            </a>

            <button class="navbar-toggler luxury-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav luxury-nav-links ms-auto me-4">
                    <li class="nav-item">
                        <a class="nav-link active" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="search.php">Book Room</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="bookings.php">My Bookings</a>
                    </li>
                </ul>

                <div class="luxury-nav-actions">
                    <div class="dropdown">
                        <a class="luxury-btn-primary dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="fas fa-user me-2"></i><?php echo htmlspecialchars(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')); ?>
                        </a>
                        <ul class="dropdown-menu bg-dark">
                            <li><a class="dropdown-item text-light" href="profile.php">Profile</a></li>
                            <li><a class="dropdown-item text-light" href="bookings.php">My Bookings</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-light" href="auth/logout.php">Logout</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- Premium Dashboard Container -->
    <div class="luxury-dashboard-container">
        <div class="container">
            <!-- Welcome Header -->
            <div class="dashboard-welcome" data-aos="fade-down">
                <div class="welcome-content">
                    <div class="welcome-text">
                        <h1 class="welcome-title">Welcome back, <?php echo htmlspecialchars($user['first_name']); ?>!</h1>
                        <p class="welcome-subtitle">Your luxury experience awaits. Discover, book, and enjoy world-class accommodations.</p>
                    </div>
                    <div class="welcome-actions">
                        <a href="search.php" class="luxury-btn-gold">
                            <span>Book New Stay</span>
                            <i class="fas fa-plus"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Dashboard Stats -->
            <div class="dashboard-stats" data-aos="fade-up" data-aos-delay="200">
                <div class="row">
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <div class="stat-content">
                                <h3 class="stat-number"><?php echo $user_stats['total_bookings']; ?></h3>
                                <p class="stat-label">Total Bookings</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div class="stat-content">
                                <h3 class="stat-number"><?php echo $user_stats['upcoming_bookings']; ?></h3>
                                <p class="stat-label">Upcoming Stays</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-crown"></i>
                            </div>
                            <div class="stat-content">
                                <h3 class="stat-number"><?php echo $user_stats['member_since']; ?></h3>
                                <p class="stat-label">Member Since</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <div class="stat-content">
                                <h3 class="stat-number"><?php echo $user_stats['last_booking']; ?></h3>
                                <p class="stat-label">Last Booking</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Dashboard Content -->
    <div class="luxury-dashboard-content">
        <div class="container">
            <div class="row">
                <!-- Left Column -->
                <div class="col-lg-8">
                    <!-- Available Rooms Section -->
                    <div class="dashboard-section" data-aos="fade-up" data-aos-delay="400">
                        <div class="section-header">
                            <div class="section-title-wrapper">
                                <h2 class="section-title">Available Rooms</h2>
                                <p class="section-subtitle">Discover our luxury accommodations ready for your next stay</p>
                            </div>
                            <a href="search.php" class="section-action">
                                <span>View All</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>

                        <div class="rooms-grid">
                            <?php if (empty($available_rooms)): ?>
                                <div class="empty-state">
                                    <div class="empty-icon">
                                        <i class="fas fa-bed"></i>
                                    </div>
                                    <h6 class="empty-title">No Rooms Available</h6>
                                    <p class="empty-text">Please check back later for availability</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($available_rooms as $room): ?>
                                    <div class="room-card">
                                        <div class="room-image">
                                            <?php
                                            // Professional image handling with fallbacks - EXACT SAME AS SEARCH.PHP
                                            $image_url = $room['primary_image'];
                                            $fallback_images = [
                                                'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center',
                                                'assets/images/default-room.svg',
                                                'https://via.placeholder.com/800x600/f8f9fa/6c757d?text=Room+Image'
                                            ];

                                            if (empty($image_url)) {
                                                $image_url = $fallback_images[0];
                                            }
                                            ?>
                                            <img src="<?php echo htmlspecialchars($image_url); ?>"
                                                 alt="<?php echo htmlspecialchars($room['category_name']); ?>"
                                                 class="room-img"
                                                 loading="lazy"
                                                 style="width: 100%; height: 200px; object-fit: cover;"
                                                 onerror="this.onerror=null; this.src='<?php echo $fallback_images[1]; ?>';">
                                            <div class="room-availability">
                                                <span><?php echo $room['available_count'] > 0 ? $room['available_count'] . ' Available' : 'Contact for Availability'; ?></span>
                                            </div>
                                        </div>
                                        <div class="room-content">
                                            <h5 class="room-title"><?php echo htmlspecialchars($room['category_name']); ?></h5>
                                            <p class="room-description"><?php echo htmlspecialchars(substr($room['description'], 0, 80)) . '...'; ?></p>
                                            <div class="room-features">
                                                <span class="feature">
                                                    <i class="fas fa-users"></i>
                                                    <?php echo $room['max_occupancy']; ?> Guests
                                                </span>
                                                <span class="feature">
                                                    <i class="fas fa-expand-arrows-alt"></i>
                                                    Luxury Suite
                                                </span>
                                            </div>
                                            <div class="room-footer">
                                                <div class="room-price">
                                                    <span class="price">GHS <?php echo number_format($room['base_price'], 2); ?></span>
                                                    <span class="period">per night</span>
                                                </div>
                                                <a href="search.php?room_category=<?php echo $room['category_id']; ?>" class="book-btn">
                                                    <span>Book Now</span>
                                                    <i class="fas fa-arrow-right"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Quick Actions Section -->
                    <div class="dashboard-section" data-aos="fade-up" data-aos-delay="600">
                        <div class="section-header">
                            <div class="section-title-wrapper">
                                <h2 class="section-title">Quick Actions</h2>
                                <p class="section-subtitle">Manage your bookings and account with ease</p>
                            </div>
                        </div>

                        <div class="quick-actions-grid">
                            <a href="search.php" class="action-card">
                                <div class="action-icon">
                                    <i class="fas fa-search"></i>
                                </div>
                                <div class="action-content">
                                    <h6 class="action-title">Search Rooms</h6>
                                    <p class="action-description">Find the perfect room for your stay</p>
                                </div>
                                <div class="action-arrow">
                                    <i class="fas fa-chevron-right"></i>
                                </div>
                            </a>

                            <a href="bookings.php" class="action-card">
                                <div class="action-icon">
                                    <i class="fas fa-calendar-check"></i>
                                </div>
                                <div class="action-content">
                                    <h6 class="action-title">My Bookings</h6>
                                    <p class="action-description">View and manage your reservations</p>
                                </div>
                                <div class="action-arrow">
                                    <i class="fas fa-chevron-right"></i>
                                </div>
                            </a>

                            <a href="profile.php" class="action-card">
                                <div class="action-icon">
                                    <i class="fas fa-user-edit"></i>
                                </div>
                                <div class="action-content">
                                    <h6 class="action-title">Edit Profile</h6>
                                    <p class="action-description">Update your personal information</p>
                                </div>
                                <div class="action-arrow">
                                    <i class="fas fa-chevron-right"></i>
                                </div>
                            </a>

                            <a href="#" class="action-card">
                                <div class="action-icon">
                                    <i class="fas fa-concierge-bell"></i>
                                </div>
                                <div class="action-content">
                                    <h6 class="action-title">Concierge</h6>
                                    <p class="action-description">24/7 luxury service assistance</p>
                                </div>
                                <div class="action-arrow">
                                    <i class="fas fa-chevron-right"></i>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Right Column - Sidebar -->
                <div class="col-lg-4">
                    <!-- Upcoming Bookings -->
                    <div class="dashboard-widget" data-aos="fade-up" data-aos-delay="500">
                        <div class="widget-header">
                            <div class="widget-icon">
                                <i class="fas fa-calendar-alt"></i>
                            </div>
                            <div class="widget-title">
                                <h4>Upcoming Stays</h4>
                                <p>Your confirmed reservations</p>
                            </div>
                        </div>

                        <div class="widget-content">
                            <?php if (empty($upcoming_bookings)): ?>
                                <div class="empty-state-small">
                                    <div class="empty-icon-small">
                                        <i class="fas fa-calendar-times"></i>
                                    </div>
                                    <h6 class="empty-title-small">No Upcoming Stays</h6>
                                    <p class="empty-text-small">Book your next luxury experience</p>
                                    <a href="search.php" class="empty-action-btn">
                                        <span>Book Now</span>
                                        <i class="fas fa-plus"></i>
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="bookings-list-widget">
                                    <?php foreach ($upcoming_bookings as $booking): ?>
                                        <div class="booking-widget-item">
                                            <div class="booking-date">
                                                <span class="date-day"><?php echo date('j', strtotime($booking['check_in_date'])); ?></span>
                                                <span class="date-month"><?php echo date('M', strtotime($booking['check_in_date'])); ?></span>
                                            </div>
                                            <div class="booking-details">
                                                <h6 class="booking-room"><?php echo htmlspecialchars($booking['category_name']); ?></h6>
                                                <p class="booking-info">
                                                    Room <?php echo htmlspecialchars($booking['room_number']); ?><br>
                                                    <?php echo date('M j', strtotime($booking['check_in_date'])); ?> - <?php echo date('M j, Y', strtotime($booking['check_out_date'])); ?>
                                                </p>
                                                <span class="booking-status-small status-<?php echo strtolower($booking['booking_status']); ?>">
                                                    <?php echo ucfirst($booking['booking_status']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="widget-footer">
                                    <a href="bookings.php" class="widget-action">
                                        <span>View All Bookings</span>
                                        <i class="fas fa-arrow-right"></i>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <div class="dashboard-widget" data-aos="fade-up" data-aos-delay="700">
                        <div class="widget-header">
                            <div class="widget-icon">
                                <i class="fas fa-history"></i>
                            </div>
                            <div class="widget-title">
                                <h4>Recent Activity</h4>
                                <p>Your latest bookings</p>
                            </div>
                        </div>

                        <div class="widget-content">
                            <?php if (empty($recent_bookings)): ?>
                                <div class="empty-state-small">
                                    <div class="empty-icon-small">
                                        <i class="fas fa-history"></i>
                                    </div>
                                    <h6 class="empty-title-small">No Recent Activity</h6>
                                    <p class="empty-text-small">Start your luxury journey</p>
                                </div>
                            <?php else: ?>
                                <div class="activity-list">
                                    <?php foreach ($recent_bookings as $booking): ?>
                                        <div class="activity-item">
                                            <div class="activity-icon">
                                                <i class="fas fa-bed"></i>
                                            </div>
                                            <div class="activity-content">
                                                <h6 class="activity-title">Booked <?php echo htmlspecialchars($booking['category_name']); ?></h6>
                                                <p class="activity-details">
                                                    Room <?php echo htmlspecialchars($booking['room_number']); ?> •
                                                    <?php echo date('M j, Y', strtotime($booking['booking_date'])); ?>
                                                </p>
                                                <span class="activity-status status-<?php echo strtolower($booking['booking_status']); ?>">
                                                    <?php echo ucfirst($booking['booking_status']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Account Summary -->
                    <div class="dashboard-widget" data-aos="fade-up" data-aos-delay="800">
                        <div class="widget-header">
                            <div class="widget-icon">
                                <i class="fas fa-user-crown"></i>
                            </div>
                            <div class="widget-title">
                                <h4>Account Summary</h4>
                                <p>Your membership details</p>
                            </div>
                        </div>

                        <div class="widget-content">
                            <div class="account-info">
                                <div class="account-item">
                                    <span class="account-label">Member Status</span>
                                    <span class="account-value gold">Premium Guest</span>
                                </div>
                                <div class="account-item">
                                    <span class="account-label">Total Bookings</span>
                                    <span class="account-value"><?php echo $user_stats['total_bookings']; ?></span>
                                </div>
                                <div class="account-item">
                                    <span class="account-label">Member Since</span>
                                    <span class="account-value"><?php echo $user_stats['member_since']; ?></span>
                                </div>
                                <div class="account-item">
                                    <span class="account-label">Email</span>
                                    <span class="account-value"><?php echo htmlspecialchars($user['email']); ?></span>
                                </div>
                            </div>
                            <div class="widget-footer">
                                <a href="profile.php" class="widget-action">
                                    <span>Manage Account</span>
                                    <i class="fas fa-cog"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script>
        // Add blur effect on scroll and resize
        document.addEventListener('DOMContentLoaded', function() {
            const navbar = document.getElementById('mainNavbar');
            
            // Function to handle scroll and resize events
            function handleNavbarEffect() {
                if (window.scrollY > 50 || window.innerWidth < 992) {
                    navbar.classList.add('scrolled');
                } else {
                    navbar.classList.remove('scrolled');
                }
            }
            
            // Initial check
            handleNavbarEffect();
            
            // Add event listeners
            window.addEventListener('scroll', handleNavbarEffect);
            window.addEventListener('resize', handleNavbarEffect);
            
            // Close mobile menu when clicking a link
            const navLinks = document.querySelectorAll('.nav-link');
            const menuToggle = document.getElementById('navbarNav');
            const bsCollapse = new bootstrap.Collapse(menuToggle, {toggle: false});
            
            navLinks.forEach(function(l) {
                l.addEventListener('click', function() {
                    if (window.innerWidth < 992) {
                        bsCollapse.toggle();
                    }
                });
            });
        });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            easing: 'ease-out-cubic',
            once: true,
            offset: 50
        });

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('mainNavbar');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // Dashboard animations
        document.addEventListener('DOMContentLoaded', function() {
            // Animate stat numbers
            const statNumbers = document.querySelectorAll('.stat-number');
            statNumbers.forEach(stat => {
                const finalValue = stat.textContent;
                if (!isNaN(finalValue)) {
                    animateNumber(stat, 0, parseInt(finalValue), 1000);
                }
            });

            // Add hover effects to cards
            const cards = document.querySelectorAll('.room-card, .action-card, .stat-card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-5px)';
                });

                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });

        // Number animation function
        function animateNumber(element, start, end, duration) {
            const range = end - start;
            const increment = range / (duration / 16);
            let current = start;

            const timer = setInterval(() => {
                current += increment;
                if (current >= end) {
                    current = end;
                    clearInterval(timer);
                }
                element.textContent = Math.floor(current);
            }, 16);
        }

        // Real-time clock for dashboard
        function updateTime() {
            const now = new Date();
            const timeString = now.toLocaleTimeString('en-US', {
                hour12: true,
                hour: 'numeric',
                minute: '2-digit'
            });

            const dateString = now.toLocaleDateString('en-US', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });

            // Update if elements exist
            const timeElement = document.getElementById('current-time');
            const dateElement = document.getElementById('current-date');

            if (timeElement) timeElement.textContent = timeString;
            if (dateElement) dateElement.textContent = dateString;
        }

        // Update time every minute
        updateTime();
        setInterval(updateTime, 60000);
    </script>
</body>
</html>
