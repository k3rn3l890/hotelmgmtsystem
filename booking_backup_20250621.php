<?php
require_once 'config/config.php';
requireLogin();

$room_id = $_GET['room_id'] ?? 0;
$checkin = $_GET['checkin'] ?? '';
$checkout = $_GET['checkout'] ?? '';
$adults = $_GET['adults'] ?? 2;
$children = $_GET['children'] ?? 0;

$error = '';
$success = '';

// Get room details
$room = fetchOne("
    SELECT r.*, rc.category_name, rc.description, rc.base_price, rc.max_occupancy, rc.amenities,
           (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as primary_image
    FROM rooms r 
    JOIN room_categories rc ON r.category_id = rc.category_id 
    WHERE r.room_id = ? AND r.is_available = 1 AND r.maintenance_status = 'available'
", [$room_id]);

if (!$room) {
    redirect('search.php');
}

// Calculate booking details
$nights = 0;
$total_amount = 0;
$tax_amount = 0;
$final_amount = 0;

if ($checkin && $checkout) {
    $nights = calculateNights($checkin, $checkout);
    $total_amount = $room['base_price'] * $nights;
    $tax_rate = fetchOne("SELECT setting_value FROM hotel_settings WHERE setting_key = 'tax_rate'")['setting_value'] ?? 15;
    $tax_amount = ($total_amount * $tax_rate) / 100;
    $final_amount = $total_amount + $tax_amount;
}

// Process booking
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $checkin = $_POST['checkin'] ?? '';
    $checkout = $_POST['checkout'] ?? '';
    $adults = $_POST['adults'] ?? 2;
    $children = $_POST['children'] ?? 0;
    $special_requests = sanitizeInput($_POST['special_requests'] ?? '');
    
    if (empty($checkin) || empty($checkout)) {
        $error = 'Please select valid check-in and check-out dates.';
    } elseif (($nights = calculateNights($checkin, $checkout)) <= 0) {
        $error = 'Invalid date selection.';
    } else {
        // Check room availability again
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
            $error = 'Sorry, this room is no longer available for the selected dates.';
        } else {
            // Create booking
            $confirmation_code = generateConfirmationCode();
            
            $booking_sql = "
                INSERT INTO bookings (user_id, room_id, check_in_date, check_out_date, adults, children, 
                                    total_nights, room_rate, total_amount, special_requests, confirmation_code)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";
            
            if (executeQuery($booking_sql, [
                $_SESSION['user_id'], $room_id, $checkin, $checkout, $adults, $children,
                $nights, $room['base_price'], $final_amount, $special_requests, $confirmation_code
            ])) {
                $booking_id = getLastInsertId();
                redirect("payment.php?booking_id=$booking_id");
            } else {
                $error = 'Failed to create booking. Please try again.';
            }
        }
    }
}

// After processing POST, recalculate booking details for summary
if ($checkin && $checkout) {
    $nights = calculateNights($checkin, $checkout);
    $total_amount = $room['base_price'] * $nights;
    $tax_rate = fetchOne("SELECT setting_value FROM hotel_settings WHERE setting_key = 'tax_rate'")['setting_value'] ?? 15;
    $tax_amount = ($total_amount * $tax_rate) / 100;
    $final_amount = $total_amount + $tax_amount;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Room - <?php echo SITE_NAME; ?></title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        body {
            font-family: var(--font-primary);
            background: var(--luxury-pearl);
            color: var(--luxury-charcoal);
            min-height: 100vh;
        }
        .luxury-booking-container {
            padding: 2.5rem 0 2rem 0;
            background: linear-gradient(135deg, var(--luxury-pearl) 0%, var(--luxury-cream) 100%);
        }
        .luxury-room-details-card, .luxury-booking-form-card, .luxury-summary-card {
            background: var(--luxury-white);
            border-radius: 24px;
            box-shadow: 0 12px 48px rgba(0,0,0,0.08), 0 4px 16px rgba(212,175,55,0.10);
            border: 1px solid var(--luxury-gold-light);
            margin-bottom: 2rem;
            overflow: hidden;
            transition: box-shadow 0.3s cubic-bezier(0.4,0,0.2,1);
        }
        .luxury-room-details-card .room-img {
            width: 100%;
            height: 260px;
            object-fit: cover;
            border-radius: 24px 24px 0 0;
        }
        .luxury-room-details-card .card-body {
            padding: 2rem;
        }
        .luxury-room-title {
            font-family: var(--font-display);
            font-size: 2rem;
            color: var(--luxury-gold);
            font-weight: 700;
        }
        .luxury-room-meta {
            color: var(--luxury-charcoal);
            font-size: 1.1rem;
            margin-bottom: 1rem;
        }
        .luxury-amenities {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem 1rem;
            margin-bottom: 1.5rem;
        }
        .luxury-amenity-badge {
            background: var(--luxury-pearl);
            color: var(--luxury-gold);
            border: 1px solid var(--luxury-gold-light);
            border-radius: 12px;
            padding: 0.4rem 1rem;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .luxury-booking-form-card .card-header {
            background: var(--luxury-pearl);
            border-bottom: 1px solid var(--luxury-gold-light);
            padding: 1.5rem 2rem 1rem 2rem;
        }
        .luxury-booking-form-card .card-body {
            padding: 2rem;
        }
        .luxury-form-label {
            color: var(--luxury-black);
            font-weight: 600;
        }
        .luxury-form-control, .luxury-form-select, .luxury-form-textarea {
            border-radius: 12px;
            border: 2px solid var(--luxury-gold-light);
            background: var(--luxury-white);
            color: var(--luxury-black);
            font-size: 1rem;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
        }
        .luxury-form-control:focus, .luxury-form-select:focus, .luxury-form-textarea:focus {
            border-color: var(--luxury-gold);
            background: var(--luxury-pearl);
        }
        .luxury-btn-primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, var(--luxury-gold-dark) 100%);
            color: var(--luxury-white);
            border: none;
            border-radius: 12px;
            font-weight: 600;
            padding: 0.9rem 2.2rem;
            font-size: 1rem;
            box-shadow: 0 4px 16px rgba(212,175,55,0.13);
            transition: background 0.3s, box-shadow 0.3s;
        }
        .luxury-btn-primary:hover {
            background: linear-gradient(135deg, var(--luxury-gold-dark) 0%, var(--luxury-gold) 100%);
            color: var(--luxury-white);
            box-shadow: 0 8px 32px rgba(212,175,55,0.18);
        }
        .luxury-btn-secondary {
            background: var(--luxury-pearl);
            color: var(--luxury-gold);
            border: 1.5px solid var(--luxury-gold-light);
            border-radius: 12px;
            font-weight: 600;
            padding: 0.9rem 2.2rem;
            font-size: 1rem;
            transition: background 0.3s, color 0.3s;
        }
        .luxury-btn-secondary:hover {
            background: var(--luxury-gold-light);
            color: var(--luxury-black);
        }
        .luxury-summary-card .card-header {
            background: var(--luxury-pearl);
            border-bottom: 1px solid var(--luxury-gold-light);
            padding: 1.5rem 2rem 1rem 2rem;
        }
        .luxury-summary-card .card-body {
            padding: 2rem;
        }
        .luxury-summary-card .fw-bold.fs-5 {
            color: var(--luxury-gold);
        }
        @media (max-width: 991.98px) {
            .luxury-room-details-card, .luxury-booking-form-card, .luxury-summary-card {
                border-radius: 16px;
            }
            .luxury-room-details-card .room-img {
                height: 180px;
                border-radius: 16px 16px 0 0;
            }
        }
        @media (max-width: 767.98px) {
            .luxury-booking-container {
                padding: 1.2rem 0 1rem 0;
            }
            .luxury-room-details-card, .luxury-booking-form-card, .luxury-summary-card {
                border-radius: 10px;
            }
            .luxury-room-details_card .room-img {
                height: 120px;
                border-radius: 10px 10px 0 0;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/user_header.php'; ?>

    <div class="luxury-booking-container">
        <div class="container">
            <div class="row">
                <!-- Room Details -->
                <div class="col-lg-8">
                    <div class="luxury-room-details-card mb-4">
                        <img src="<?php 
    $img = $room['primary_image'];
    // If it's a valid URL, use it directly
    if (filter_var($img, FILTER_VALIDATE_URL)) {
        echo htmlspecialchars($img);
    } elseif (!empty($img) && file_exists($img)) {
        // If it's a local file and exists, use it
        echo htmlspecialchars($img);
    } else {
        // Fallback to default
        echo 'assets/images/default-room.jpg';
    }
?>"
alt="<?php echo htmlspecialchars($room['category_name']); ?>"
class="room-img"
onerror="this.onerror=null;this.src='assets/images/default-room.jpg';">
                        <div class="card-body">
                            <div class="luxury-room-title"><?php echo htmlspecialchars($room['category_name']); ?></div>
                            <div class="luxury-room-meta mb-2">Room <?php echo htmlspecialchars($room['room_number']); ?></div>
                            <div class="mb-3"><?php echo htmlspecialchars($room['description']); ?></div>
                            <?php 
                            $amenities = json_decode($room['amenities'], true);
                            if ($amenities): ?>
                                <div class="luxury-amenities">
                                    <?php foreach ($amenities as $amenity): ?>
                                        <span class="luxury-amenity-badge">
                                            <i class="fas fa-check"></i> <?php echo htmlspecialchars($amenity); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="d-flex flex-wrap gap-3 mb-2">
                                <span><i class="fas fa-users me-1"></i>Up to <?php echo $room['max_occupancy']; ?> guests</span>
                                <?php if ($room['has_balcony']): ?>
                                    <span><i class="fas fa-check me-1"></i>Balcony</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Booking Form -->
                    <div class="luxury-booking-form-card">
                        <div class="card-header">
                            <h5 class="mb-0 luxury-room-title" style="font-size:1.3rem;">Complete Your Booking</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($error): ?>
                                <div class="alert alert-danger">
                                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                                </div>
                            <?php endif; ?>
                            <form method="POST" action="">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="luxury-form-label">Check-in Date</label>
                                        <input type="date" class="luxury-form-control" name="checkin"
                                               value="<?php echo $checkin; ?>" min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="luxury-form-label">Check-out Date</label>
                                        <input type="date" class="luxury-form-control" name="checkout"
                                               value="<?php echo $checkout; ?>" min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>">
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="luxury-form-label">Adults</label>
                                        <input type="number" class="luxury-form-control" name="adults" min="1" max="<?php echo $room['max_occupancy']; ?>"
                                               value="<?php echo $adults; ?>">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="luxury-form-label">Children</label>
                                        <input type="number" class="luxury-form-control" name="children" min="0" max="5"
                                               value="<?php echo $children; ?>">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="special_requests" class="luxury-form-label">Special Requests (Optional)</label>
                                    <textarea class="luxury-form-textarea" id="special_requests" name="special_requests"
                                              rows="3" placeholder="Any special requests or preferences..."></textarea>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <a href="search.php?checkin=<?php echo $checkin; ?>&checkout=<?php echo $checkout; ?>&adults=<?php echo $adults; ?>&children=<?php echo $children; ?>"
                                       class="luxury-btn-secondary">
                                        <i class="fas fa-arrow-left me-2"></i>Back to Search
                                    </a>
                                    <button type="submit" class="luxury-btn-primary">
                                        <i class="fas fa-credit-card me-2"></i>Proceed to Payment
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- Booking Summary -->
                <div class="col-lg-4">
                    <div class="luxury-summary-card sticky-top" style="top: 100px;">
                        <div class="card-header">
                            <h5 class="mb-0 luxury-room-title" style="font-size:1.3rem;">Booking Summary</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($checkin && $checkout): ?>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Check-in:</span>
                                        <span class="fw-semibold"><?php echo date('M j, Y', strtotime($checkin)); ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Check-out:</span>
                                        <span class="fw-semibold"><?php echo date('M j, Y', strtotime($checkout)); ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Nights:</span>
                                        <span class="fw-semibold"><?php echo $nights; ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Guests:</span>
                                        <span class="fw-semibold"><?php echo $adults; ?> adults<?php echo $children > 0 ? ", $children children" : ''; ?></span>
                                    </div>
                                </div>
                                <hr>
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Room rate (<?php echo $nights; ?> nights):</span>
                                        <span><?php echo formatCurrency($total_amount); ?></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-2">
                                        <span>Taxes & fees:</span>
                                        <span><?php echo formatCurrency($tax_amount); ?></span>
                                    </div>
                                </div>
                                <hr>
                                <div class="d-flex justify-content-between">
                                    <span class="fw-bold fs-5 luxury-room-title" style="font-size:1.2rem;">Total:</span>
                                    <span class="fw-bold fs-5 luxury-room-title" style="font-size:1.2rem;"><?php echo formatCurrency($final_amount); ?></span>
                                </div>
                            <?php else: ?>
                                <p class="text-muted">Please select dates to see pricing.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
