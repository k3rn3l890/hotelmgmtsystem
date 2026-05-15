<?php
/**
 * Find the next available date range for a room
 * 
 * @param int $room_id The room ID to check
 * @param string $start_date The date to start checking from (Y-m-d format)
 * @return array|null Array with start_date and end_date of next available range, or null if not found
 */
function findNextAvailableDateRange($room_id, $start_date) {
    // Get all future bookings for this room
    $bookings = fetchAll("
        SELECT check_in_date, check_out_date 
        FROM bookings 
        WHERE room_id = ? 
        AND booking_status IN ('confirmed', 'checked_in')
        AND check_out_date > ? 
        ORDER BY check_in_date ASC
    ", [$room_id, $start_date]);
    
    // If no future bookings, the room is available from tomorrow
    if (empty($bookings)) {
        $next_day = new DateTime($start_date);
        $next_day->modify('+1 day');
        return [
            'start_date' => $next_day->format('Y-m-d'),
            'end_date' => $next_day->modify('+30 days')->format('Y-m-d')
        ];
    }
    
    // Check if there's a gap before the first booking
    $first_booking = new DateTime($bookings[0]['check_in_date']);
    $check_date = new DateTime($start_date);
    $check_date->modify('+1 day'); // Start checking from tomorrow
    
    if ($check_date < $first_booking) {
        $available_days = $check_date->diff($first_booking)->days;
        if ($available_days >= 1) { // Require at least 1 night
            return [
                'start_date' => $check_date->format('Y-m-d'),
                'end_date' => min(
                    $first_booking->format('Y-m-d'),
                    $check_date->modify('+30 days')->format('Y-m-d')
                )
            ];
        }
    }
    
    // Check gaps between bookings
    for ($i = 0; $i < count($bookings) - 1; $i++) {
        $current_end = new DateTime($bookings[$i]['check_out_date']);
        $next_start = new DateTime($bookings[$i + 1]['check_in_date']);
        
        // If there's a gap between bookings
        if ($current_end < $next_start) {
            $available_days = $current_end->diff($next_start)->days;
            if ($available_days >= 1) { // Require at least 1 night
                return [
                    'start_date' => $current_end->format('Y-m-d'),
                    'end_date' => min(
                        $next_start->format('Y-m-d'),
                        $current_end->modify('+30 days')->format('Y-m-d')
                    )
                ];
            }
        }
    }
    
    // Check after the last booking
    $last_booking = end($bookings);
    $available_start = new DateTime($last_booking['check_out_date']);
    $available_end = clone $available_start;
    $available_end->modify('+30 days');
    
    return [
        'start_date' => $available_start->format('Y-m-d'),
        'end_date' => $available_end->format('Y-m-d')
    ];
}

/**
 * Luxury Booking Page
 * A premium, sophisticated redesign of the booking page that matches the system's luxury theme.
 * URL pattern : booking_luxury.php?room_id=##&checkin=YYYY-MM-DD&checkout=YYYY-MM-DD&adults=2&children=0
 */
require_once 'config/config.php';
requireLogin();

// ---------------------------------------------
// Input parameters
// ---------------------------------------------
$room_id  = intval($_GET['room_id'] ?? 0);
$checkin  = $_GET['checkin']  ?? '';
$checkout = $_GET['checkout'] ?? '';
$adults   = intval($_GET['adults']   ?? 2);
$children = intval($_GET['children'] ?? 0);

// ---------------------------------------------
// Fetch room details
// ---------------------------------------------
$room = fetchOne("SELECT r.*, rc.category_name, rc.description, rc.base_price, rc.max_occupancy, rc.amenities,
                        (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) AS primary_image
                 FROM rooms r
                 JOIN room_categories rc ON r.category_id = rc.category_id
                 WHERE r.room_id = ? AND r.is_available = 1 AND r.maintenance_status = 'available'", [$room_id]);

if (!$room) {
    redirect('search.php');
}

// ---------------------------------------------
// Image resolution with graceful fallback
// ---------------------------------------------
$image_url = trim($room['primary_image'] ?? '');
if ($image_url === '') {
    $row = fetchOne("SELECT image_url FROM room_images WHERE room_id = ? ORDER BY is_primary DESC, image_id ASC LIMIT 1", [$room_id]);
    $image_url = trim($row['image_url'] ?? '');
}
if ($image_url === '' || (!filter_var($image_url, FILTER_VALIDATE_URL) && !file_exists($image_url))) {
    $image_url = 'assets/images/default-room.jpg';
}
// -----------------------------------------------------------------
// Resolve the final image to display (proxy remote URLs for reliability)
// -----------------------------------------------------------------
// Build a web-accessible image path
if (filter_var($image_url, FILTER_VALIDATE_URL)) {
    // Remote URL – proxy it through image-proxy for caching/reliability
    $display_image = 'image-proxy.php?url=' . urlencode($image_url);
} else {
    // Local file path (may be absolute on disk). Convert to relative URL under SITE_URL
    $normalized = str_replace('\\', '/', $image_url);
    // If absolute path, strip ROOT_PATH
    if (strpos($normalized, ROOT_PATH) === 0) {
        $normalized = ltrim(substr($normalized, strlen(ROOT_PATH)), '/');
    }
    // Prepend site URL so browser can load it
    $display_image = SITE_URL . '/' . ltrim($normalized, '/');
}
// Final sanity fallback
if (!$display_image) {
    $display_image = SITE_URL . '/assets/images/default-room.jpg';
}

// ---------------------------------------------
// Booking calculations (pricing, nights, tax)
// ---------------------------------------------
$nights        = ($checkin && $checkout) ? calculateNights($checkin, $checkout) : 0;
$room_rate     = $room['base_price'];
$total_amount  = $room_rate * max($nights, 1);
$tax_rate      = fetchOne("SELECT setting_value FROM hotel_settings WHERE setting_key = 'tax_rate'")['setting_value'] ?? 15;
$tax_amount    = ($total_amount * $tax_rate) / 100;
$final_amount  = $total_amount + $tax_amount;

// ---------------------------------------------
// Handle booking form submission
// ---------------------------------------------
$success = $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $checkin   = $_POST['checkin']   ?? '';
    $checkout  = $_POST['checkout']  ?? '';
    $adults    = intval($_POST['adults'] ?? 2);
    $children  = intval($_POST['children'] ?? 0);
    $requests  = sanitizeInput($_POST['special_requests'] ?? '');

    if (!$checkin || !$checkout) {
        $error = 'Please select valid check-in and check-out dates.';
    } elseif (($nights = calculateNights($checkin, $checkout)) <= 0) {
        $error = 'Invalid date range.';
    } else {
        // Check room availability again (like in booking.php)
        $availability_check = fetchOne("
            SELECT COUNT(*) as count FROM bookings 
            WHERE room_id = ? 
            AND booking_status IN ('confirmed', 'checked_in')
            AND (
                (check_in_date <= ? AND check_out_date > ?) OR
                (check_in_date < ? AND check_out_date >= ?) OR
                (check_in_date >= ? AND check_out_date <= ?)
            )
        ", [$room_id, $checkin, $checkin, $checkout, $checkout, $checkin, $checkout]);
        
        if ($availability_check['count'] > 0) {
            // Find the next available date range
            $next_available = findNextAvailableDateRange($room_id, $checkin);
            
            if ($next_available) {
                $formatted_date = date('F j, Y', strtotime($next_available['start_date']));
                $error = 'Sorry, this room is not available for the selected dates. ';
                $error .= "The room will be available from $formatted_date. ";
                $error .= '<a href="?room_id=' . $room_id . '&checkin=' . $next_available['start_date'] . '&checkout=' . $next_available['end_date'] . '&adults=' . $adults . '&children=' . $children . '" class="text-gold" style="color: #bfa27a !important; font-weight: 500;">Book now</a>';
            } else {
                $error = 'Sorry, this room is not available for the selected dates. Please try different dates or contact us for assistance.';
            }
        } else {
            // Recalculate amounts for booking creation to ensure accuracy
            $total_amount = $room_rate * $nights;
            $tax_rate = fetchOne("SELECT setting_value FROM hotel_settings WHERE setting_key = 'tax_rate'")['setting_value'] ?? 15;
            $tax_amount = ($total_amount * $tax_rate) / 100;
            $final_amount = $total_amount + $tax_amount;
            
            // Create booking
            $confirmation_code = generateConfirmationCode();
            
            // Debug: Log the booking attempt
            error_log("Attempting to create booking for user: " . $_SESSION['user_id'] . ", room: " . $room_id);
            error_log("Booking details - Checkin: $checkin, Checkout: $checkout, Nights: $nights, Subtotal: $total_amount, Tax: $tax_amount, Final: $final_amount");
            
            $booking_sql = "INSERT INTO bookings (user_id, room_id, check_in_date, check_out_date, adults, children, total_nights, room_rate, total_amount, special_requests, confirmation_code, booking_status)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')";
            $params = [$_SESSION['user_id'], $room_id, $checkin, $checkout, $adults, $children, $nights, $room_rate, $final_amount, $requests, $confirmation_code];
            
            if (executeQuery($booking_sql, $params)) {
                // Get the booking ID using the fixed getLastInsertId function
                $booking_id = getLastInsertId();
                
                if ($booking_id && $booking_id > 0) {
                    error_log("Booking created successfully. Booking ID: " . $booking_id);
                    redirect("payment.php?booking_id={$booking_id}");
                } else {
                    // Fallback: find the booking we just created
                    $recent_booking = fetchOne("
                        SELECT booking_id FROM bookings 
                        WHERE user_id = ? AND room_id = ? AND confirmation_code = ? 
                        ORDER BY booking_date DESC LIMIT 1
                    ", [$_SESSION['user_id'], $room_id, $confirmation_code]);
                    
                    if ($recent_booking && $recent_booking['booking_id']) {
                        $booking_id = $recent_booking['booking_id'];
                        error_log("Found booking via fallback search. Booking ID: " . $booking_id);
                        redirect("payment.php?booking_id={$booking_id}");
                    } else {
                        error_log("Could not find the created booking with confirmation code: " . $confirmation_code);
                        $error = 'Booking was created but we could not retrieve the booking ID. Please check your reservations.';
                    }
                }
            } else {
                // Debug: Log the failure
                error_log("Booking creation failed for user: " . $_SESSION['user_id'] . ", room: " . $room_id);
                $error = 'Failed to create booking. Please try again.';
            }
        }
    }
}

// After processing POST, recalculate booking details for summary display
if ($checkin && $checkout) {
    $nights = calculateNights($checkin, $checkout);
    $total_amount = $room_rate * $nights;
    $tax_rate = fetchOne("SELECT setting_value FROM hotel_settings WHERE setting_key = 'tax_rate'")['setting_value'] ?? 15;
    $tax_amount = ($total_amount * $tax_rate) / 100;
    $final_amount = $total_amount + $tax_amount;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Reserve Your Stay – <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <style>
        /* Ensure navbar is above other elements */
        .luxury-nav {
            z-index: 9999 !important;
            position: relative;
        }
        
        /* Fix dropdown menu z-index */
        .dropdown-menu {
            z-index: 10000 !important;
        }
        
        /* Ensure clickable elements are above other content */
        .navbar-toggler, .dropdown-toggle {
            position: relative;
            z-index: 10001 !important;
        }
        
        /* Fix for any overlapping elements */
        .luxury-nav .container {
            position: relative;
            z-index: 1000;
        }
        
        /* Premium Booking Summary Styles */
        .booking-summary-container {
            border: none;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.1);
            background: #000000;
            position: relative;
            z-index: 1;
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: #e0e0e0;
        }
        
        .booking-summary-container:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
        }
        
        .summary-header {
            background: #000000;
            color: #ffffff;
            padding: 25px;
            text-align: left;
            position: relative;
            overflow: hidden;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .summary-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
            transform: rotate(30deg);
        }
        
        .summary-icon {
            position: absolute;
            right: 25px;
            top: 50%;
            transform: translateY(-50%);
            width: 60px;
            height: 60px;
            background: #1a1a1a;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #ffffff;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            transition: all 0.3s ease;
            opacity: 0.9;
        }
        
        .summary-icon:hover {
            transform: translateY(-50%) scale(1.05);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.4);
        }
        
        .summary-details {
            margin-bottom: 25px;
        }
        
        .summary-item {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            margin: 0 10px;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 2px 15px rgba(0, 0, 0, 0.03);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.1);
            border: 1px solid rgba(0, 0, 0, 0.03);
            position: relative;
            overflow: hidden;
        }
        
        .summary-item:not(:last-child) {
            margin-bottom: 12px;
        }
        
        .summary-item:hover {
            transform: translateX(5px);
            background: rgba(0, 0, 0, 0.01);
        }
        
        .summary-icon-box {
            width: 46px;
            height: 46px;
            min-width: 46px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(184, 151, 119, 0.1) 0%, rgba(255, 255, 255, 0.1) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 18px;
            color: var(--luxury-gold);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.1);
            position: relative;
            z-index: 2;
            border: 1px solid rgba(0, 0, 0, 0.03);
        }
        
        .summary-item:hover .summary-icon-box {
            background: var(--luxury-gold);
            color: white;
            transform: scale(1.1);
        }
        
        .summary-content {
            flex: 1;
        }
        
        .summary-label {
            display: block;
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 2px;
        }
        
        .summary-value {
            font-weight: 600;
            color: #333;
        }
        
        .price-breakdown {
            background: #f8f9fa;
            border-radius: 14px;
            padding: 25px;
            margin: 25px 15px 15px;
            border: 1px solid rgba(0, 0, 0, 0.03);
            background: linear-gradient(135deg, #f8f9fa 0%, #f1f3f5 100%);
            position: relative;
            overflow: hidden;
        }
        
        .price-breakdown::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--luxury-gold), var(--luxury-gold-dark));
        }
        
        .price-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            position: relative;
            transition: all 0.3s ease;
        }
        
        .price-item:not(:last-child)::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(0,0,0,0.05), transparent);
        }
        
        .price-item:last-child {
            border-bottom: none;
        }
        
        .price-label {
            color: #666;
        }
        
        .price-value {
            font-weight: 600;
            color: #333;
        }
        
        .price-total {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            padding: 18px 15px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            position: relative;
            z-index: 2;
        }
        
        .total-label {
            font-size: 1.1rem;
            font-weight: 700;
            color: #333;
        }
        
        .total-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #bfa27a;
            position: relative;
            padding-right: 10px;
        }
        
        .total-value::after {
            content: '';
            position: absolute;
            right: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 6px;
            height: 6px;
            background: var(--luxury-gold);
            border-radius: 50%;
            opacity: 0.7;
        }
        
        @keyframes pulse {
            0% { transform: translateY(-50%) scale(1); box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2); }
            50% { transform: translateY(-50%) scale(1.05); box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3); }
            100% { transform: translateY(-50%) scale(1); box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2); }
        }
        
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        /* Hover States */
        .summary-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            border-color: rgba(0, 0, 0, 0.05);
        }
        
        .summary-item:hover .summary-icon-box {
            transform: rotate(5deg) scale(1.1);
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-dark) 100%);
            color: white;
        }
        
        .price-item:hover {
            transform: translateX(5px);
        }
        
        .price-item:hover .price-value {
            color: var(--luxury-gold);
        }
        
        /* Responsive adjustments */
        @media (max-width: 991.98px) {
            .booking-summary-container {
                margin-top: 40px;
            }
            
            .summary-header {
                padding: 22px 20px;
            }
            
            .summary-icon {
                width: 50px;
                height: 50px;
                font-size: 1.5rem;
            }
        }
        .summary-content.d-flex.align-items-center {
            display: grid !important;
            grid-template-columns: 90px 1fr 36px;
            align-items: center;
            gap: 8px;
            min-height: 40px;
        }
        .summary-label {
            min-width: unset;
            display: block;
            font-size: 0.95rem;
        }
        .summary-value {
            min-width: 110px;
            display: inline-block;
        }
    </style>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="assets/css/style.css" rel="stylesheet" />
    <style>
        :root {
            --lux-bg: #faf8f5;
            --lux-primary: #bfa27a;
            --lux-dark: #3d3d3d;
        }
        body {
            background: var(--lux-bg);
            font-family: var(--font-primary);
            color: var(--lux-dark);
        }
        /* Hero Banner */
        .hero-banner {
            position: relative;
            height: 420px;
            background: center/cover no-repeat url('<?php echo addslashes($display_image); ?>');
            border-radius: 0 0 32px 32px;
        }
        .hero-overlay {
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            text-align: center;
            padding: 1rem;
            border-radius: inherit;
        }
        .hero-overlay h1 {
            font-size: clamp(1.75rem, 5vw, 3rem);
            margin-bottom: 0.5rem;
            letter-spacing: 1px;
        }
        .content-section {
            margin-top: -80px; /* pull up over hero */
        }
        .lux-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(191,162,122,0.08);
            overflow: hidden;
        }
        .lux-card-body { padding: 1.75rem; }
        .lux-summary { background: linear-gradient(135deg, #bfa27a 0%, #d4af37 100%); color: #fff; box-shadow: 0 6px 24px rgba(212,175,55,0.35); border: 1px solid rgba(255,255,255,0.15); }
        .lux-summary h4 { color: #fff; }
        .amenity-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            background: #f1f1f1;
            border-radius: 999px;
            padding: 0.25rem 0.75rem;
            font-size: 0.85rem;
            margin: 0.15rem;
        }
        .amenity-badge i { color: var(--lux-primary); }
            /* --- Luxury Enhancements --- */
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Montserrat:wght@400;500&display=swap');
        :root {
            --font-heading: 'Playfair Display', serif;
            --font-body: 'Montserrat', sans-serif;
            --lux-primary-dark: #9d8a63;
        }
        body { font-family: var(--font-body); }
        h1, h2, h3, h4, h5, h6 { font-family: var(--font-heading); letter-spacing: 0.5px; }
        .hero-overlay { background: linear-gradient(180deg, rgba(0,0,0,0.55) 0%, rgba(0,0,0,0.25) 60%, rgba(0,0,0,0) 100%); }
        .lux-card { border: 1px solid rgba(0,0,0,0.08); transition: transform 0.3s ease, box-shadow 0.3s ease; }
        .lux-card:hover { transform: translateY(-4px); box-shadow: 0 8px 28px rgba(0,0,0,0.12); }
        .lux-summary { backdrop-filter: blur(12px); }
        .btn-dark { background: linear-gradient(135deg, #3d3d3d 0%, #1f1f1f 100%); border: none; transition: opacity 0.3s ease; }
        .btn-dark:hover { opacity: 0.9; }
        /* subtle fade-in */
        .lux-card, .hero-banner { animation: fadeUp 0.6s ease 0.1s both; }
        @keyframes fadeUp { 0% { transform: translateY(15px); opacity: 0; } 100% { transform: translateY(0); opacity:1;} }
        /* End luxury enhancements */
        
        .hero-section {
            background: linear-gradient(rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.8)), url('<?php echo addslashes($display_image); ?>') no-repeat center center/cover;
            min-height: 30vh;
            max-height: 250px;
            display: flex;
            align-items: center;
            color: white;
            position: relative;
            margin-bottom: 20px;
            padding: 40px 0;
            border-radius: 0 0 8px 8px;
        }
        
        .hero-content {
            position: relative;
            z-index: 2;
            max-width: 800px;
            padding: 0 20px;
        }
        
        .hero-title {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            line-height: 1.2;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.5);
            color: #fff;
        }
        
        .hero-subtitle {
            font-size: 1rem;
            font-weight: 400;
            margin: 0;
            max-width: 500px;
            line-height: 1.4;
            text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.7);
            opacity: 0.9;
        }
        
        /* Premium Calendar Popup Styles */
        .calendar-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(8px);
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }
        
        .calendar-popup {
            background: linear-gradient(145deg, #ffffff 0%, #fafafa 100%);
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3), 0 8px 24px rgba(212, 175, 55, 0.2);
            border: 1px solid rgba(212, 175, 55, 0.3);
            padding: 0;
            max-width: 420px;
            width: 90%;
            max-height: 90vh;
            overflow: hidden;
            animation: slideUp 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }
        
        .calendar-header {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
            padding: 2rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .calendar-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
            transform: rotate(30deg);
        }
        
        .calendar-header h3 {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            font-weight: 700;
            margin: 0;
            position: relative;
            z-index: 2;
        }
        
        .calendar-close {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 3;
        }
        
        .calendar-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: scale(1.1);
        }
        
        .calendar-body {
            padding: 2rem;
        }
        
        .calendar-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .calendar-nav button {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1rem;
        }
        
        .calendar-nav button:hover {
            transform: scale(1.1);
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.4);
        }
        
        .calendar-month-year {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--luxury-charcoal);
        }
        
        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 0.25rem;
            margin-bottom: 1.5rem;
        }
        
        .calendar-day-header {
            text-align: center;
            padding: 0.75rem 0.25rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 600;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .calendar-day {
            aspect-ratio: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            position: relative;
            overflow: hidden;
        }
        
        .calendar-day:hover {
            background: rgba(212, 175, 55, 0.1);
            transform: scale(1.1);
        }
        
        .calendar-day.other-month {
            color: #ccc;
        }
        
        .calendar-day.disabled {
            color: #ddd;
            cursor: not-allowed;
        }
        
        .calendar-day.disabled:hover {
            background: none;
            transform: none;
        }
        
        .calendar-day.selected {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
            font-weight: 700;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.4);
        }
        
        .calendar-day.today {
            background: rgba(212, 175, 55, 0.2);
            border: 2px solid var(--luxury-gold);
            font-weight: 700;
        }
        
        .calendar-actions {
            display: flex;
            gap: 1rem;
            justify-content: flex-end;
        }
        
        .calendar-btn {
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-family: 'Montserrat', sans-serif;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
        }
        
        .calendar-btn-primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
        }
        
        .calendar-btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
        }
        
        .calendar-btn-secondary {
            background: transparent;
            color: var(--luxury-charcoal);
            border: 1px solid #ddd;
        }
        
        .calendar-btn-secondary:hover {
            background: #f8f9fa;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideUp {
            from { 
                opacity: 0;
                transform: translateY(30px) scale(0.95);
            }
            to { 
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }
        
        @media (max-width: 480px) {
            .calendar-popup {
                width: 95%;
                max-width: none;
            }
            
            .calendar-header {
                padding: 1.5rem;
            }
            
            .calendar-body {
                padding: 1.5rem;
            }
        }
        
        /* Hide ALL date inputs completely */
        input[type="date"] {
            /* display: none !important; */
            /* visibility: hidden !important; */
            /* pointer-events: none !important; */
            /* position: absolute !important; */
            /* left: -9999px !important; */
            /* opacity: 0 !important; */
            /* width: 0 !important; */
            /* height: 0 !important; */
        }
        
        /* Hide native date picker indicators */
        input[type="date"]::-webkit-calendar-picker-indicator {
            display: none !important;
            opacity: 0 !important;
            pointer-events: none !important;
        }
        
        input[type="date"]::-webkit-inner-spin-button,
        input[type="date"]::-webkit-outer-spin-button {
            display: none !important;
            opacity: 0 !important;
        }
        
        /* Ensure edit buttons are clickable */
        .edit-date-btn {
            cursor: pointer !important;
            z-index: 10;
            position: relative;
        }
        
        /* Make sure summary items are clickable */
        .summary-item[onclick] {
            cursor: pointer !important;
        }
        
        .summary-item[onclick]:hover {
            background: rgba(212, 175, 55, 0.05) !important;
        }
    </style>
</head>
<body>
<?php include 'includes/user_header.php'; ?>

<!-- Advanced Luxury Hero Section -->
<section class="lux-hero-adv position-relative overflow-hidden">
    <div class="lux-hero-bg-adv" style="background-image: url('<?php echo addslashes($display_image); ?>');"></div>
    <div class="lux-hero-gradient"></div>
    <div class="lux-hero-glass container d-flex flex-column justify-content-center align-items-center text-center animate__animated animate__fadeInDown">
        <h1 class="display-2 fw-bold mb-3 lux-title-gradient">Book Your Ultra-Luxury Stay</h1>
        <p class="lead mb-4 lux-lead">Indulge in the finest comfort and elegance in our <span class="text-gold fw-semibold"><?php echo htmlspecialchars($room['category_name']); ?></span>.</p>
        <a href="#booking-section" class="btn btn-xl btn-gold-glass shadow animate__animated animate__fadeInUp">Start Booking <i class="fas fa-arrow-down ms-2"></i></a>
    </div>
    <div class="lux-hero-parallax"></div>
</section>

<!-- Main Content -->
<div class="container content-section-adv" id="booking-section">
    <?php if ($error && !$success): ?>
        <div class="alert alert-danger mt-3 animate__animated animate__shakeX"><?php echo $error; ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success mt-3 animate__animated animate__fadeIn"><?php echo $success; ?></div>
    <?php endif; ?>
    <div class="row g-5 align-items-start mt-5">
        <!-- Room Details with Advanced Carousel -->
        <div class="col-lg-7">
            <div class="lux-card-adv glass-card-adv p-0 mb-4 animate__animated animate__fadeInLeft">
                <?php
                $images = fetchAll("SELECT image_url FROM room_images WHERE room_id = ? ORDER BY is_primary DESC, image_id ASC", [$room_id]);
                if (!$images) $images = [["image_url" => $display_image]];
                ?>
                <div id="roomCarouselAdv" class="carousel slide lux-carousel-adv" data-bs-ride="carousel">
                    <div class="carousel-inner">
                        <?php foreach ($images as $idx => $img):
                            $img_url = $img['image_url'] ? (filter_var($img['image_url'], FILTER_VALIDATE_URL) ? 'image-proxy.php?url=' . urlencode($img['image_url']) : SITE_URL . '/' . ltrim(str_replace(ROOT_PATH, '', $img['image_url']), '/')) : 'assets/images/default-room.jpg';
                        ?>
                        <div class="carousel-item<?php if ($idx === 0) echo ' active'; ?>">
                            <img src="<?php echo htmlspecialchars($img_url); ?>" class="d-block w-100 lux-room-img-adv" alt="Room image" onerror="this.onerror=null;this.src='assets/images/default-room.jpg';" />
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($images) > 1): ?>
                    <div class="lux-carousel-thumbs d-flex justify-content-center mt-2">
                        <?php foreach ($images as $idx => $img):
                            $img_url = $img['image_url'] ? (filter_var($img['image_url'], FILTER_VALIDATE_URL) ? 'image-proxy.php?url=' . urlencode($img['image_url']) : SITE_URL . '/' . ltrim(str_replace(ROOT_PATH, '', $img['image_url']), '/')) : 'assets/images/default-room.jpg';
                        ?>
                        <img src="<?php echo htmlspecialchars($img_url); ?>" class="lux-thumb-img mx-1<?php if ($idx === 0) echo ' active'; ?>" data-bs-target="#roomCarouselAdv" data-bs-slide-to="<?php echo $idx; ?>" alt="Thumb" />
                        <?php endforeach; ?>
                    </div>
                    <button class="carousel-control-prev" type="button" data-bs-target="#roomCarouselAdv" data-bs-slide="prev">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Previous</span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#roomCarouselAdv" data-bs-slide="next">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                        <span class="visually-hidden">Next</span>
                    </button>
                    <?php endif; ?>
                </div>
                <div class="lux-card-body-adv p-5">
                    <h2 class="fw-bold mb-2 text-dark-emphasis lux-title-gradient"><?php echo htmlspecialchars($room['category_name']); ?> – Room <?php echo htmlspecialchars($room['room_number']); ?></h2>
                    <p class="text-muted mb-2">Max Occupancy: <?php echo $room['max_occupancy']; ?> guests</p>
                    <p class="mb-3 text-secondary lux-desc-adv"><?php echo nl2br(htmlspecialchars($room['description'])); ?></p>
                    <?php $amenities = json_decode($room['amenities'], true); if ($amenities): ?>
                        <h5 class="mt-4 mb-2 text-gold">Amenities</h5>
                        <div class="d-flex flex-wrap gap-3">
                        <?php foreach ($amenities as $a): ?>
                            <span class="amenity-badge-adv shadow-sm" data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($a); ?>">
                                <i class="fas fa-gem me-1"></i> <?php echo htmlspecialchars($a); ?>
                            </span>
                        <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- Booking Sidebar Advanced -->
        <div class="col-lg-5">
            <div class="lux-card-adv lux-summary-adv booking-summary-container sticky-top animate__animated animate__fadeInRight" style="top: 90px;">
                <div class="lux-card-body-adv p-0">
                    <div class="summary-header-adv">
                        <div>
                            <div class="text-uppercase small text-gold mb-1">Your Stay Details</div>
                            <h4 class="fw-bold mb-0 text-white">Booking Summary</h4>
                        </div>
                        <div class="summary-icon-adv">
                            <i class="fas fa-crown"></i>
                        </div>
                    </div>
                    <div class="p-5">
                        <div class="summary-details-adv">
                            <div class="summary-item summary-item-date" data-type="checkin" style="cursor: pointer;">
                                <div class="summary-icon-box">
                                    <i class="fas fa-calendar-check"></i>
                                </div>
                                <div class="summary-content d-flex align-items-center">
                                    <span class="summary-label">Check-in</span>
                                    <span class="summary-value me-2" id="checkin-date-display"><?php echo $checkin ? date('M j, Y', strtotime($checkin)) : 'Select date'; ?></span>
                                    <input type="date" id="checkin-date-inline" class="form-control d-none" value="<?php echo htmlspecialchars($checkin); ?>" min="<?php echo date('Y-m-d'); ?>" style="max-width: 160px; display: inline-block; vertical-align: middle;" autocomplete="off" />
                                    <span class="ms-1 edit-date-btn" data-bs-toggle="tooltip" title="Click to edit date" data-type="checkin">
                                        <i class="fas fa-pencil-alt text-gold" style="font-size: 1rem; cursor: pointer;"></i>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="summary-item summary-item-date" data-type="checkout" style="cursor: pointer;">
                                <div class="summary-icon-box">
                                    <i class="fas fa-calendar-times"></i>
                                </div>
                                <div class="summary-content d-flex align-items-center">
                                    <span class="summary-label">Check-out</span>
                                    <span class="summary-value me-2" id="checkout-date-display"><?php echo $checkout ? date('M j, Y', strtotime($checkout)) : 'Select date'; ?></span>
                                    <input type="date" id="checkout-date-inline" class="form-control d-none" value="<?php echo htmlspecialchars($checkout); ?>" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" style="max-width: 160px; display: inline-block; vertical-align: middle;" autocomplete="off" />
                                    <span class="ms-1 edit-date-btn" data-bs-toggle="tooltip" title="Click to edit date" data-type="checkout">
                                        <i class="fas fa-pencil-alt text-gold" style="font-size: 1rem; cursor: pointer;"></i>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="summary-item">
                                <div class="summary-icon-box">
                                    <i class="fas fa-moon"></i>
                                </div>
                                <div class="summary-content">
                                    <span class="summary-label">Nights</span>
                                    <span class="summary-value" id="nights-count"><?php echo $nights ?: '—'; ?></span>
                                </div>
                            </div>
                            
                            <div class="summary-item d-none" id="date-error">
                                <div class="summary-icon-box bg-danger">
                                    <i class="fas fa-exclamation text-white"></i>
                                </div>
                                <div class="summary-content">
                                    <span class="text-danger">Check-out must be after check-in</span>
                                </div>
                            </div>
                            
                            <div class="summary-item">
                                <div class="summary-icon-box">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="summary-content">
                                    <span class="summary-label">Guests</span>
                                    <span class="summary-value" id="guests-summary-value">
                                        <?php
                                        $total_guests = $adults + $children;
                                        $max_guests = $room['max_occupancy'];
                                        if ($adults > 0 || $children > 0) {
                                            echo htmlspecialchars($adults) . ' Adult' . ($adults != 1 ? 's' : '');
                                            if ($children > 0) echo ', ' . htmlspecialchars($children) . ' Child' . ($children != 1 ? 'ren' : '');
                                            echo ' <span class="text-muted">/ Max ' . $max_guests . '</span>';
                                            if ($total_guests > $max_guests) echo ' <small class="text-danger">(Too many guests)</small>';
                                        } else {
                                            echo 'Select Guests';
                                        }
                                        ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="price-breakdown-adv">
                            <div class="price-item">
                                <span class="price-label">Room Rate</span>
                                <span class="price-value">
                                    <span id="room-rate"><?php echo $room_rate; ?></span> 
                                    <small class="text-muted">/night</small>
                                </span>
                            </div>
                            
                            <div class="price-item">
                                <span class="price-label">Subtotal</span>
                                <span class="price-value" id="subtotal-amount"><?php echo formatCurrency($total_amount); ?></span>
                            </div>
                            
                            <div class="price-item">
                                <span class="price-label">Tax (<?php echo $tax_rate; ?>%)</span>
                                <span class="price-value" id="tax-amount"><?php echo formatCurrency($tax_amount); ?></span>
                            </div>
                            
                            <div class="price-total">
                                <span class="total-label">Total Amount</span>
                                <span class="total-value" id="total-amount"><?php echo formatCurrency($final_amount); ?></span>
                                <input type="hidden" name="final_amount" id="final-amount" value="<?php echo $final_amount; ?>">
                                <input type="hidden" name="total_nights" id="total-nights" value="<?php echo $nights; ?>">
                            </div>
                        </div>
                        <form action="" method="post" class="lux-form-adv animate__animated animate__fadeInUp mb-3 mt-3" id="booking-form" onsubmit="return validateGuestCount();">
                            <input type="hidden" name="checkin" id="hidden-checkin" value="<?php echo $checkin; ?>">
                            <input type="hidden" name="checkout" id="hidden-checkout" value="<?php echo $checkout; ?>">
                            <div class="row g-2">
                                <div class="col">
                                    <label class="form-label">Adults</label>
                                    <div class="input-group guest-input-group">
                                        <button type="button" class="btn btn-lux-guest btn-guest-decrement" data-type="adults" tabindex="-1"><i class="fas fa-minus"></i></button>
                                        <input type="text" name="adults" id="adults-input" class="form-control text-center lux-guest-input" value="<?php echo $adults; ?>" min="1" max="<?php echo $room['max_occupancy']; ?>" readonly style="max-width:60px;" />
                                        <button type="button" class="btn btn-lux-guest btn-guest-increment" data-type="adults" tabindex="-1"><i class="fas fa-plus"></i></button>
                                    </div>
                                </div>
                                <div class="col">
                                    <label class="form-label">Children</label>
                                    <div class="input-group guest-input-group">
                                        <button type="button" class="btn btn-lux-guest btn-guest-decrement" data-type="children" tabindex="-1"><i class="fas fa-minus"></i></button>
                                        <input type="text" name="children" id="children-input" class="form-control text-center lux-guest-input" value="<?php echo $children; ?>" min="0" max="<?php echo $room['max_occupancy']; ?>" readonly style="max-width:60px;" />
                                        <button type="button" class="btn btn-lux-guest btn-guest-increment" data-type="children" tabindex="-1"><i class="fas fa-plus"></i></button>
                                    </div>
                                </div>
                            </div>
                            <div id="guest-warning" class="text-danger small mt-1 d-none">Total guests cannot exceed <?php echo $room['max_occupancy']; ?> for this room.</div>
                            <div class="d-grid mt-4">
                                <button type="submit" class="btn btn-gold-glass py-2 fw-semibold text-uppercase shadow lux-btn-adv" style="max-width: 250px; margin: 0 auto;">Proceed to Payment <i class="fas fa-credit-card ms-1"></i></button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Date inputs removed - using premium calendar popup instead -->

<!-- Advanced Premium Styles and Animations -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Montserrat:wght@500;700&display=swap');
    body { font-family: 'Montserrat', sans-serif; background: #fff !important; color: #181818; }
    .lux-hero-adv { min-height: 70vh; display: flex; align-items: center; justify-content: center; position: relative; }
    .lux-hero-bg-adv { position: absolute; inset: 0; background-size: cover; background-position: center; z-index: 1; filter: brightness(0.7) blur(3px); transform: scale(1.08); }
    .lux-hero-gradient { position: absolute; inset: 0; background: linear-gradient(120deg, rgba(191,162,122,0.92) 0%, rgba(255,255,255,0.0) 80%, rgba(24,24,24,0.15) 100%); z-index: 2; opacity: 1; }
    .lux-hero-glass { position: relative; z-index: 3; background: rgba(255,255,255,0.85); backdrop-filter: blur(10px); border-radius: 32px; box-shadow: 0 12px 48px rgba(191,162,122,0.10); padding: 3rem 2rem; margin-top: 5vh; }
    .lux-title-gradient { background: linear-gradient(90deg, #bfa27a 0%, #181818 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
    .lux-lead { color: #bfa27a; font-size: 1.35rem; }
    .btn-gold-glass { background: linear-gradient(90deg, #bfa27a 0%, #d4af37 100%); color: #fff; border: none; box-shadow: 0 2px 12px rgba(191,162,122,0.10); font-size: 1.25rem; border-radius: 999px; padding: 0.85rem 2.5rem; transition: background 0.3s, box-shadow 0.3s; }
    .btn-gold-glass:hover, .btn-gold-glass:focus { background: linear-gradient(90deg, #d4af37 0%, #bfa27a 100%); color: #fff; box-shadow: 0 6px 24px rgba(191,162,122,0.18); }
    .glass-card-adv { background: #fff; backdrop-filter: blur(12px); border-radius: 28px; box-shadow: 0 12px 48px rgba(191,162,122,0.06); border: 1px solid #f3e6c6; }
    .lux-room-img-adv { border-radius: 28px 28px 0 0; max-height: 400px; object-fit: cover; }
    .lux-carousel-thumbs { gap: 0.5rem; }
    .lux-thumb-img { width: 60px; height: 44px; object-fit: cover; border-radius: 8px; border: 2px solid transparent; cursor: pointer; opacity: 0.7; transition: border 0.2s, opacity 0.2s; }
    .lux-thumb-img.active, .lux-thumb-img:hover { border: 2px solid #bfa27a; opacity: 1; }
    .lux-card-adv { border-radius: 28px; }
    .lux-card-body-adv { padding: 2.5rem; }
    .lux-summary-adv { background: linear-gradient(135deg, #fff 0%, #f8f8f8 100%); color: #181818; box-shadow: 0 8px 32px rgba(212,175,55,0.08); border: 1px solid #f3e6c6; }
    .sticky-top { position: sticky !important; top: 90px !important; z-index: 10; }
    .amenity-badge-adv { background: #fffbe6; color: #bfa27a; border: 1px solid #f3e6c6; border-radius: 999px; padding: 0.45rem 1.2rem; font-size: 1.05rem; display: inline-flex; align-items: center; gap: 0.5rem; transition: box-shadow 0.2s, background 0.2s; cursor: pointer; font-weight: 500; }
    .amenity-badge-adv:hover { box-shadow: 0 2px 12px rgba(191,162,122,0.10); background: #fff8d6; }
    .lux-form-adv .form-control:focus { border-color: #bfa27a; box-shadow: 0 0 0 0.2rem rgba(191,162,122,0.10); background: #fff; }
    .lux-form-adv .form-floating > label { color: #bfa27a; }
    .lux-form-adv .btn-gold-glass { font-size: 1.15rem; letter-spacing: 1px; }
    .lux-btn-adv { border-radius: 999px; }
    .summary-header-adv { background: linear-gradient(90deg, #bfa27a 0%, #d4af37 100%); color: #fff; padding: 2rem 2.5rem 1.5rem 2.5rem; border-radius: 28px 28px 0 0; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #f3e6c6; }
    .summary-icon-adv { width: 60px; height: 60px; background: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2.2rem; color: #bfa27a; box-shadow: 0 4px 16px rgba(191,162,122,0.08); border: 1px solid #f3e6c6; }
    .price-breakdown-adv { background: #fff; border-radius: 18px; padding: 2rem 1.5rem; margin: 2rem 0 1rem; border: 1px solid #f3e6c6; }
    .lux-desc-adv { font-size: 1.15rem; color: #181818; }
    @media (max-width: 991.98px) { .lux-hero-adv { min-height: 40vh; } .sticky-top { position: static !important; } .lux-card-body-adv, .p-5 { padding: 1.2rem !important; } }
</style>
<script src="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.js"></script>
    <script>
    // Enable Bootstrap tooltips
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Bootstrap tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        
        // Fix for dropdown menu in navbar
        const navbarToggler = document.querySelector('.navbar-toggler');
        const navbarCollapse = document.querySelector('.navbar-collapse');
        
        if (navbarToggler && navbarCollapse) {
            navbarToggler.addEventListener('click', function() {
                navbarCollapse.classList.toggle('show');
                document.body.style.overflow = navbarCollapse.classList.contains('show') ? 'hidden' : '';
            });
            
            // Close menu when clicking outside
            document.addEventListener('click', function(event) {
                if (!navbarToggler.contains(event.target) && !navbarCollapse.contains(event.target)) {
                    navbarCollapse.classList.remove('show');
                    document.body.style.overflow = '';
                }
            });
        }
        
        // Initialize tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.forEach(function (tooltipTriggerEl) {
            new bootstrap.Tooltip(tooltipTriggerEl);
        });
        // Carousel thumbnail click
        document.querySelectorAll('.lux-thumb-img').forEach(function(thumb, idx) {
            thumb.addEventListener('click', function() {
                document.querySelectorAll('.lux-thumb-img').forEach(function(t) { t.classList.remove('active'); });
                thumb.classList.add('active');
            });
        });
        // Attach event listeners to summary cards and pencil icons for date editing
        document.querySelectorAll('.summary-item-date').forEach(function(item) {
            item.addEventListener('click', function(e) {
                // Only trigger if not clicking the inline date input
                if (e.target.tagName.toLowerCase() === 'input') return;
                var type = item.getAttribute('data-type');
                openCalendar(type);
            });
        });
        // Also attach to pencil icons (in case event bubbling is stopped)
        document.querySelectorAll('.edit-date-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                var type = btn.getAttribute('data-type');
                openCalendar(type);
            });
        });
    });
</script>
<!-- Single Calendar Overlay Popup (deduplicated) -->
<div id="calendarOverlay" class="calendar-overlay" style="display: none; align-items: center; justify-content: center;">
    <div class="calendar-popup">
        <div class="calendar-header">
            <button class="calendar-close" onclick="closeCalendar()" aria-label="Close"><i class="fas fa-times"></i></button>
            <h3 id="calendarMonthYear">Select Date</h3>
        </div>
        <div class="calendar-body">
            <div class="calendar-nav">
                <button id="calendarPrevBtn" type="button"><i class="fas fa-chevron-left"></i></button>
                <span class="calendar-month-year" id="calendarMonthLabel"></span>
                <button id="calendarNextBtn" type="button"><i class="fas fa-chevron-right"></i></button>
            </div>
            <div class="calendar-grid" id="calendarGrid"></div>
        </div>
    </div>
</div>
<script>
// --- Calendar Popup Logic (deduplicated and fixed) ---
const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
];
const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
let calendarCurrentDate = new Date();
let calendarType = null; // 'checkin' or 'checkout'

function attachDateEditListeners() {
    document.querySelectorAll('.summary-item-date').forEach(function(item) {
        item.onclick = function(e) {
            // Only trigger if not clicking the inline date input
            if (e.target.tagName && e.target.tagName.toLowerCase() === 'input') return;
            var type = item.getAttribute('data-type');
            openCalendar(type);
        };
    });
    document.querySelectorAll('.edit-date-btn').forEach(function(btn) {
        btn.onclick = function(e) {
            e.preventDefault();
            e.stopPropagation();
            var type = btn.getAttribute('data-type');
            openCalendar(type);
        };
    });
}

function openCalendar(type) {
    calendarType = type;
    // Set calendarCurrentDate to current value if available
    let input = document.getElementById(type + '-date-inline');
    if (input && input.value) {
        calendarCurrentDate = new Date(input.value);
    } else {
        calendarCurrentDate = new Date();
    }
    document.getElementById('calendarOverlay').style.display = 'flex';
    renderCalendar(calendarCurrentDate, type);
}

function closeCalendar() {
    document.getElementById('calendarOverlay').style.display = 'none';
    // Re-attach listeners after closing calendar
    attachDateEditListeners();
}

function renderCalendar(date, type) {
    calendarCurrentDate = new Date(date.getFullYear(), date.getMonth(), 1);
    const year = calendarCurrentDate.getFullYear();
    const month = calendarCurrentDate.getMonth();
    const today = new Date();
    document.getElementById('calendarMonthLabel').textContent = `${monthNames[month]} ${year}`;
    document.getElementById('calendarPrevBtn').onclick = function() {
        renderCalendar(new Date(year, month - 1, 1), type);
    };
    document.getElementById('calendarNextBtn').onclick = function() {
        renderCalendar(new Date(year, month + 1, 1), type);
    };
    let firstDay = new Date(year, month, 1);
    let lastDay = new Date(year, month + 1, 0);
    let gridHtml = dayNames.map(d => `<div class='calendar-day-header'>${d}</div>`).join('');
    for (let i = 0; i < firstDay.getDay(); i++) gridHtml += `<div></div>`;
    for (let d = 1; d <= lastDay.getDate(); d++) {
        let thisDate = new Date(year, month, d);
        let iso = thisDate.toISOString().slice(0,10);
        let disabled = false;
        if (type === 'checkin') {
            disabled = thisDate < new Date(today.getFullYear(), today.getMonth(), today.getDate());
        } else if (type === 'checkout') {
            let checkinVal = document.getElementById('checkin-date-inline').value;
            if (checkinVal) {
                let minCheckout = new Date(checkinVal);
                minCheckout.setDate(minCheckout.getDate() + 1);
                disabled = thisDate < minCheckout;
            }
        }
        let selected = false;
        let input = document.getElementById(type + '-date-inline');
        if (input && input.value === iso) selected = true;
        gridHtml += `<div class='calendar-day${selected ? ' selected' : ''}${disabled ? ' disabled' : ''}' data-date='${iso}'>${d}</div>`;
    }
    document.getElementById('calendarGrid').innerHTML = gridHtml;
    // Attach click listeners to selectable days (FIXED: use correct dateStr)
    document.querySelectorAll('.calendar-day:not(.disabled)').forEach(function(dayEl) {
        dayEl.addEventListener('click', function() {
            const dateStr = dayEl.getAttribute('data-date');
            onCalendarDateSelected(dateStr);
        });
    });
}

function onCalendarDateSelected(dateStr) {
    if (!calendarType) return;
    // Update inline input
    let input = document.getElementById(calendarType + '-date-inline');
    let display = document.getElementById(calendarType + '-date-display');
    let hidden = document.getElementById('hidden-' + calendarType);
    if (input && display && hidden) {
        input.value = dateStr;
        hidden.value = dateStr;
        display.textContent = new Date(dateStr).toLocaleDateString('en-US', {month: 'short', day: 'numeric', year: 'numeric'});
        // Hide inline input if visible
        input.classList.add('d-none');
        display.classList.remove('d-none');
    }
    // If checkin, update checkout min and clear checkout if needed
    if (calendarType === 'checkin') {
        let checkoutInput = document.getElementById('checkout-date-inline');
        if (checkoutInput) {
            let minCheckout = new Date(dateStr);
            minCheckout.setDate(minCheckout.getDate() + 1);
            checkoutInput.min = minCheckout.toISOString().slice(0,10);
            // If checkout is before new checkin, clear it
            if (checkoutInput.value && checkoutInput.value <= dateStr) {
                checkoutInput.value = '';
                document.getElementById('hidden-checkout').value = '';
                document.getElementById('checkout-date-display').textContent = 'Select date';
            }
        }
    }
    // Update nights and pricing
    updateNightsAndPricing();
    closeCalendar();
}

function updateNightsAndPricing() {
    const checkin = document.getElementById('checkin-date-inline').value;
    const checkout = document.getElementById('checkout-date-inline').value;
    const nightsCount = document.getElementById('nights-count');
    const subtotalEl = document.getElementById('subtotal-amount');
    const taxEl = document.getElementById('tax-amount');
    const totalEl = document.getElementById('total-amount');
    const finalAmountInput = document.getElementById('final-amount');
    const totalNightsInput = document.getElementById('total-nights');
    const roomRate = parseFloat(document.getElementById('room-rate').textContent) || 0;
    const taxRate = parseFloat((document.getElementById('tax-amount').getAttribute('data-tax-rate')) || 0) || 15;

    let nights = 0;
    if (checkin && checkout) {
        const d1 = new Date(checkin);
        const d2 = new Date(checkout);
        nights = Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
        if (nights < 1) nights = 0;
    }
    nightsCount.textContent = nights > 0 ? nights : '—';
    if (totalNightsInput) totalNightsInput.value = nights;

    // Update price breakdown if both dates are valid
    if (nights > 0) {
        const subtotal = roomRate * nights;
        const tax = Math.round(subtotal * taxRate) / 100;
        const total = subtotal + tax;
        if (subtotalEl) subtotalEl.textContent = formatCurrency(subtotal);
        if (taxEl) taxEl.textContent = formatCurrency(tax);
        if (totalEl) totalEl.textContent = formatCurrency(total);
        if (finalAmountInput) finalAmountInput.value = total;
    } else {
        if (subtotalEl) subtotalEl.textContent = formatCurrency(0);
        if (taxEl) taxEl.textContent = formatCurrency(0);
        if (totalEl) totalEl.textContent = formatCurrency(0);
        if (finalAmountInput) finalAmountInput.value = 0;
    }
}

// --- Helper for currency formatting (matches PHP formatCurrency) ---
function formatCurrency(amount) {
    // Format as GHS with 2 decimal places and comma as thousand separator
    return 'GH₵ ' + parseFloat(amount).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
}

// Attach listeners on DOMContentLoaded and after calendar closes
window.addEventListener('DOMContentLoaded', function() {
    attachDateEditListeners();
});
</script>
<script>
// Client-side validation for guest count
function validateGuestCount() {
    var adults = parseInt(document.getElementById('adults-input').value) || 0;
    var children = parseInt(document.getElementById('children-input').value) || 0;
    var maxGuests = <?php echo (int)$room['max_occupancy']; ?>;
    var total = adults + children;
    var warning = document.getElementById('guest-warning');
    if (total > maxGuests) {
        if (warning) warning.classList.remove('d-none');
        return false;
    } else {
        if (warning) warning.classList.add('d-none');
        return true;
    }
}
</script>
<script>
function updateGuestSummaryCard() {
    var adults = parseInt(document.getElementById('adults-input').value) || 0;
    var children = parseInt(document.getElementById('children-input').value) || 0;
    var maxGuests = <?php echo (int)$room['max_occupancy']; ?>;
    var total = adults + children;
    var guestSummary = document.getElementById('guests-summary-value');
    var warning = document.getElementById('guest-warning');
    if (guestSummary) {
        if (adults > 0 || children > 0) {
            guestSummary.innerHTML = adults + ' Adult' + (adults !== 1 ? 's' : '') + (children > 0 ? (', ' + children + ' Child' + (children !== 1 ? 'ren' : '')) : '') +
                ' <span class="text-muted">/ Max ' + maxGuests + '</span>' +
                (total > maxGuests ? ' <small class="text-danger">(Too many guests)</small>' : '');
        } else {
            guestSummary.innerHTML = 'Select Guests';
        }
    }
    if (total > maxGuests) {
        if (warning) warning.classList.remove('d-none');
    } else {
        if (warning) warning.classList.add('d-none');
    }
}

function setupGuestButtons() {
    var maxGuests = <?php echo (int)$room['max_occupancy']; ?>;
    var adultsInput = document.getElementById('adults-input');
    var childrenInput = document.getElementById('children-input');
    document.querySelectorAll('.btn-guest-increment').forEach(function(btn) {
        btn.onclick = function() {
            var type = btn.getAttribute('data-type');
            var adults = parseInt(adultsInput.value) || 0;
            var children = parseInt(childrenInput.value) || 0;
            var total = adults + children;
            if (total < maxGuests) {
                if (type === 'adults') {
                    adultsInput.value = adults + 1;
                } else if (type === 'children') {
                    childrenInput.value = children + 1;
                }
            }
            updateGuestSummaryCard();
        };
    });
    document.querySelectorAll('.btn-guest-decrement').forEach(function(btn) {
        btn.onclick = function() {
            var type = btn.getAttribute('data-type');
            var adults = parseInt(adultsInput.value) || 0;
            var children = parseInt(childrenInput.value) || 0;
            if (type === 'adults' && adults > 1) {
                adultsInput.value = adults - 1;
            } else if (type === 'children' && children > 0) {
                childrenInput.value = children - 1;
            }
            updateGuestSummaryCard();
        };
    });
}
window.addEventListener('DOMContentLoaded', function() {
    attachDateEditListeners();
    setupGuestButtons();
    updateGuestSummaryCard();
});
</script>
</body>
</html>
