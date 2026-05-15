<?php
require_once 'config/config.php';
requireLogin();

// Sanitize & force integer
$booking_id = isset($_GET['booking_id']) && is_numeric($_GET['booking_id'])
              ? intval($_GET['booking_id'])
              : 0;

// If no valid booking_id, send back to search
if ($booking_id < 1) {
    redirect('search.php');
}

// Get booking details
$booking = fetchOne("
    SELECT b.*, u.first_name, u.last_name, u.email, r.room_number, rc.category_name
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    WHERE b.booking_id = ? AND b.user_id = ?
", [$booking_id, $_SESSION['user_id']]);

if (!$booking) {
    // Either booking doesn't exist, or it belongs to a different user
    redirect('user/bookings.php');
}

$error = '';
$success = '';

// Process payment
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $payment_method = sanitizeInput($_POST['payment_method']);
    
    if (empty($payment_method)) {
        $error = 'Please select a payment method.';
    } else {
        // Redirect to appropriate payment detail page
        $redirect_url = '';
        
        switch ($payment_method) {
            case 'visa':
            case 'mastercard':
                $redirect_url = 'payment_details/card_payment.php?booking_id=' . $booking_id . '&method=' . $payment_method;
                break;
            case 'momo_pay':
                $redirect_url = 'payment_details/momo_payment.php?booking_id=' . $booking_id;
                break;
            case 'google_pay':
                $redirect_url = 'payment_details/google_pay.php?booking_id=' . $booking_id;
                break;
            case 'apple_pay':
                $redirect_url = 'payment_details/apple_pay.php?booking_id=' . $booking_id;
                break;
            case 'bank_transfer':
                $redirect_url = 'payment_details/bank_transfer.php?booking_id=' . $booking_id;
                break;
            default:
                $error = 'Invalid payment method selected.';
        }
        
        if ($redirect_url) {
            redirect($redirect_url);
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
    <style>
        body { background: #fff; color: #181818; font-family: 'Montserrat', sans-serif; }
        .lux-payment-card {
            background: rgba(255,255,255,0.95);
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(191,162,122,0.10);
            border: 1px solid #f3e6c6;
            overflow: hidden;
        }
        .lux-payment-header {
            background: linear-gradient(90deg, #bfa27a 0%, #d4af37 100%);
            color: #fff;
            padding: 2.5rem 2rem 1.5rem 2rem;
            border-radius: 24px 24px 0 0;
            text-align: center;
        }
        .lux-payment-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            letter-spacing: 1px;
        }
        .lux-payment-header p {
            font-size: 1.1rem;
            color: #fffbe6;
        }
        .lux-summary-section {
            background: #fffbe6;
            border-radius: 18px;
            padding: 2rem 1.5rem;
            margin-bottom: 2rem;
            border: 1px solid #f3e6c6;
        }
        .lux-summary-section h6 {
            color: #bfa27a;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        .lux-summary-section .fw-bold {
            color: #bfa27a;
        }
        .lux-payment-methods .card {
            border: 2px solid #f3e6c6;
            border-radius: 16px;
            transition: box-shadow 0.2s, border-color 0.2s;
        }
        .lux-payment-methods .card:hover, .lux-payment-methods .card input:checked + label {
            border-color: #bfa27a;
            box-shadow: 0 4px 16px rgba(191,162,122,0.12);
        }
        .lux-payment-methods .btn {
            border-radius: 12px;
            font-weight: 600;
            color: #bfa27a;
            background: #fff;
            border: 2px solid #f3e6c6;
            transition: background 0.2s, color 0.2s;
        }
        .lux-payment-methods .btn:hover, .lux-payment-methods .btn:focus {
            background: #bfa27a;
            color: #fff;
            border-color: #bfa27a;
        }
        .lux-payment-confirm {
            background: linear-gradient(135deg, #fffbe6 0%, #bfa27a 100%);
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(191,162,122,0.10);
            border: 1px solid #f3e6c6;
            padding: 3rem 2rem;
            text-align: center;
        }
        .lux-payment-confirm .fa-check-circle {
            color: #bfa27a;
            font-size: 4rem;
            margin-bottom: 1.5rem;
            animation: bounceIn 1s;
        }
        .lux-payment-confirm .fw-bold {
            color: #bfa27a;
        }
        .lux-payment-confirm .badge {
            background: #bfa27a;
            color: #fff;
            font-size: 1.1rem;
            padding: 0.6em 1.2em;
            border-radius: 12px;
        }
        .lux-payment-confirm .btn {
            border-radius: 12px;
            font-weight: 600;
            color: #fff;
            background: #bfa27a;
            border: none;
            margin: 0 0.5rem;
        }
        .lux-payment-confirm .btn-outline {
            background: #fff;
            color: #bfa27a;
            border: 2px solid #bfa27a;
        }
        .lux-payment-confirm .btn-outline:hover {
            background: #bfa27a;
            color: #fff;
        }
        @media (max-width: 991.98px) {
            .lux-payment-header { padding: 2rem 1rem 1.2rem 1rem; }
            .lux-summary-section { padding: 1.2rem 0.7rem; }
            .lux-payment-confirm { padding: 2rem 1rem; }
        }
    </style>
</head>
<body>
    <?php include 'includes/user_header.php'; ?>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="lux-payment-card animate__animated animate__fadeInUp">
                    <?php if ($success): ?>
                        <div class="lux-payment-confirm animate__animated animate__fadeIn">
                            <i class="fas fa-check-circle mb-3 animate__animated animate__bounceIn"></i>
                            <h3 class="fw-bold mb-3">Booking Confirmed!</h3>
                            <p class="lead mb-4"><?php echo $success; ?></p>
                            <p class="mb-4">
                                <strong>Confirmation Code:</strong>
                                <span class="badge"><?php echo $booking['confirmation_code']; ?></span>
                            </p>
                            <div class="d-flex justify-content-center gap-3">
                                <a href="user/bookings.php" class="btn">
                                    <i class="fas fa-calendar me-2"></i>View My Bookings
                                </a>
                                <a href="index.php" class="btn btn-outline">
                                    <i class="fas fa-home me-2"></i>Back to Home
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="lux-payment-header">
                            <h2>Complete Your Payment</h2>
                            <p>Secure your luxury stay with a fast, secure payment.</p>
                        </div>
                        <div class="p-4">
                            <?php if ($error): ?>
                                <div class="alert alert-danger animate__animated animate__shakeX">
                                    <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                                </div>
                            <?php endif; ?>
                            <div class="lux-summary-section mb-4">
                                <div class="row">
                                    <div class="col-md-6 mb-3 mb-md-0">
                                        <h6>Booking Details</h6>
                                        <p class="mb-1"><strong>Room:</strong> <?php echo htmlspecialchars($booking['category_name']); ?></p>
                                        <p class="mb-1"><strong>Room Number:</strong> <?php echo htmlspecialchars($booking['room_number']); ?></p>
                                        <p class="mb-1"><strong>Check-in:</strong> <?php echo date('M j, Y', strtotime($booking['check_in_date'])); ?></p>
                                        <p class="mb-1"><strong>Check-out:</strong> <?php echo date('M j, Y', strtotime($booking['check_out_date'])); ?></p>
                                        <p class="mb-1"><strong>Guests:</strong> <?php echo $booking['adults']; ?> adults<?php echo $booking['children'] > 0 ? ", {$booking['children']} children" : ''; ?></p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Payment Summary</h6>
                                        <?php
                                        // Calculate the breakdown properly like in booking page
                                        $subtotal = $booking['room_rate'] * $booking['total_nights'];
                                        $tax_rate = fetchOne("SELECT setting_value FROM hotel_settings WHERE setting_key = 'tax_rate'")['setting_value'] ?? 15;
                                        $calculated_tax = ($subtotal * $tax_rate) / 100;
                                        $calculated_total = $subtotal + $calculated_tax;
                                        
                                        // Use the stored total_amount from booking, but show proper breakdown
                                        $actual_tax = $booking['total_amount'] - $subtotal;
                                        ?>
                                        <div class="d-flex justify-content-between mb-1">
                                            <span>Room rate (<?php echo $booking['total_nights']; ?> nights):</span>
                                            <span><?php echo formatCurrency($subtotal); ?></span>
                                        </div>
                                        <div class="d-flex justify-content-between mb-1">
                                            <span>Taxes & fees (<?php echo number_format($tax_rate, 1); ?>%):</span>
                                            <span><?php echo formatCurrency($actual_tax); ?></span>
                                        </div>
                                        <hr>
                                        <div class="d-flex justify-content-between">
                                            <span class="fw-bold">Total Amount:</span>
                                            <span class="fw-bold fs-5"><?php echo formatCurrency($booking['total_amount']); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <form method="POST" action="" class="lux-payment-methods">
                                <h6 class="fw-semibold mb-3 text-gold">Select Payment Method</h6>
                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <div class="card payment-method">
                                            <div class="card-body text-center">
                                                <input type="radio" class="btn-check" name="payment_method" id="visa" value="visa" required>
                                                <label class="btn w-100" for="visa">
                                                    <i class="fab fa-cc-visa fa-2x mb-2"></i>
                                                    <div>Visa Card</div>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card payment-method">
                                            <div class="card-body text-center">
                                                <input type="radio" class="btn-check" name="payment_method" id="mastercard" value="mastercard" required>
                                                <label class="btn w-100" for="mastercard">
                                                    <i class="fab fa-cc-mastercard fa-2x mb-2"></i>
                                                    <div>MasterCard</div>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card payment-method">
                                            <div class="card-body text-center">
                                                <input type="radio" class="btn-check" name="payment_method" id="momo_pay" value="momo_pay" required>
                                                <label class="btn w-100" for="momo_pay">
                                                    <i class="fas fa-mobile-alt fa-2x mb-2"></i>
                                                    <div>MoMo Pay</div>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card payment-method">
                                            <div class="card-body text-center">
                                                <input type="radio" class="btn-check" name="payment_method" id="google_pay" value="google_pay" required>
                                                <label class="btn w-100" for="google_pay">
                                                    <i class="fab fa-google-pay fa-2x mb-2"></i>
                                                    <div>Google Pay</div>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="alert alert-info mt-3">
                                    <i class="fas fa-shield-alt me-2"></i>
                                    <strong>Secure Payment:</strong> Your payment information is encrypted and secure. This is a demo system - no real payment will be processed.
                                </div>
                                <div class="d-flex justify-content-between mt-4">
                                    <a href="booking.php?room_id=<?php echo $booking['room_id']; ?>&checkin=<?php echo $booking['check_in_date']; ?>&checkout=<?php echo $booking['check_out_date']; ?>&adults=<?php echo $booking['adults']; ?>&children=<?php echo $booking['children']; ?>" class="btn btn-outline-secondary">
                                        <i class="fas fa-arrow-left me-2"></i>Back to Booking
                                    </a>
                                    <button type="submit" class="btn btn-gold-glass px-4 py-2 fw-semibold text-uppercase shadow lux-btn-adv">
                                        <i class="fas fa-credit-card me-2"></i>Pay Now
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
