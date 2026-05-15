<?php
require_once '../config/config.php';
requireLogin();

// Sanitize & force integer
$booking_id = isset($_GET['booking_id']) && is_numeric($_GET['booking_id'])
              ? intval($_GET['booking_id'])
              : 0;

// Get booking details
$booking = fetchOne("
    SELECT b.*, u.first_name, u.last_name, u.email, r.room_number, rc.category_name,
           p.payment_method, p.payment_status, p.transaction_id, p.payment_gateway_response
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    LEFT JOIN payments p ON b.booking_id = p.booking_id
    WHERE b.booking_id = ? AND b.user_id = ?
", [$booking_id, $_SESSION['user_id']]);

if (!$booking) {
    redirect('user/bookings.php');
}

// Get payment details from session
$payment_details = $_SESSION['payment_details'] ?? [];

// Clear payment details from session
unset($_SESSION['payment_details']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Confirmation - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        body { background: #fff; color: #181818; font-family: 'Montserrat', sans-serif; }
        .lux-confirmation-card {
            background: rgba(255,255,255,0.95);
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(191,162,122,0.10);
            border: 1px solid #f3e6c6;
            overflow: hidden;
        }
        .lux-confirmation-header {
            background: linear-gradient(90deg, #bfa27a 0%, #d4af37 100%);
            color: #fff;
            padding: 2.5rem 2rem 1.5rem 2rem;
            border-radius: 24px 24px 0 0;
            text-align: center;
        }
        .lux-confirmation-icon {
            font-size: 4rem;
            margin-bottom: 1.5rem;
            animation: bounceIn 1s;
        }
        .lux-confirmation-section {
            padding: 2rem;
        }
        .lux-confirmation-section h6 {
            color: #bfa27a;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        .lux-confirmation-section .fw-bold {
            color: #bfa27a;
        }
        .lux-confirmation-section .badge {
            background: #bfa27a;
            color: #fff;
            font-size: 1.1rem;
            padding: 0.6em 1.2em;
            border-radius: 12px;
        }
        .lux-confirmation-section .payment-details {
            background: #fffbe6;
            border-radius: 18px;
            padding: 1.5rem;
            margin: 1.5rem 0;
            border: 1px solid #f3e6c6;
        }
        .lux-confirmation-section .payment-details h6 {
            color: #bfa27a;
            margin-bottom: 1rem;
        }
        .lux-confirmation-section .payment-details .payment-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.75rem;
        }
        .lux-confirmation-section .payment-item .fw-bold {
            color: #bfa27a;
        }
        .lux-confirmation-buttons {
            padding: 2rem;
            border-top: 1px solid #f3e6c6;
        }
        .lux-confirmation-buttons .btn {
            border-radius: 12px;
            font-weight: 600;
            padding: 0.75rem 1.5rem;
        }
        .lux-confirmation-buttons .btn-primary {
            background: #bfa27a;
            color: #fff;
            border: none;
        }
        .lux-confirmation-buttons .btn-outline-primary {
            background: #fff;
            color: #bfa27a;
            border: 2px solid #bfa27a;
        }
        .lux-confirmation-buttons .btn-outline-primary:hover {
            background: #bfa27a;
            color: #fff;
        }
        @media (max-width: 991.98px) {
            .lux-confirmation-header { padding: 2rem 1rem 1.2rem 1rem; }
            .lux-confirmation-section { padding: 1.5rem; }
            .lux-confirmation-buttons { padding: 1.5rem; }
        }
    </style>
</head>
<body>
    <?php include '../includes/user_header.php'; ?>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="lux-confirmation-card animate__animated animate__fadeInUp">
                    <div class="lux-confirmation-header">
                        <i class="fas fa-check-circle lux-confirmation-icon"></i>
                        <h2>Payment Successful!</h2>
                        <p>Your booking has been confirmed.</p>
                    </div>
                    
                    <div class="lux-confirmation-section">
                        <h6 class="fw-bold mb-3">Booking Details</h6>
                        <div class="booking-details">
                            <div class="booking-item">
                                <span>Room Type:</span>
                                <span class="fw-bold"><?php echo htmlspecialchars($booking['category_name']); ?></span>
                            </div>
                            <div class="booking-item">
                                <span>Room Number:</span>
                                <span class="fw-bold"><?php echo htmlspecialchars($booking['room_number']); ?></span>
                            </div>
                            <div class="booking-item">
                                <span>Check-in:</span>
                                <span class="fw-bold"><?php echo date('F j, Y', strtotime($booking['check_in_date'])); ?></span>
                            </div>
                            <div class="booking-item">
                                <span>Check-out:</span>
                                <span class="fw-bold"><?php echo date('F j, Y', strtotime($booking['check_out_date'])); ?></span>
                            </div>
                            <div class="booking-item">
                                <span>Guests:</span>
                                <span class="fw-bold"><?php echo $booking['adults']; ?> Adults, <?php echo $booking['children']; ?> Children</span>
                            </div>
                            <div class="booking-item">
                                <span>Confirmation Code:</span>
                                <span class="badge"><?php echo htmlspecialchars($booking['confirmation_code']); ?></span>
                            </div>
                        </div>
                        
                        <div class="payment-details">
                            <h6 class="fw-bold mb-3">Payment Details</h6>
                            <?php if ($booking['payment_method'] == 'visa' || $booking['payment_method'] == 'mastercard'): ?>
                                <div class="payment-item">
                                    <span>Card Type:</span>
                                    <span class="fw-bold"><?php echo ucfirst($booking['payment_method']); ?></span>
                                </div>
                                <div class="payment-item">
                                    <span>Card Ending:</span>
                                    <span class="fw-bold"><?php echo $payment_details['card_last4'] ?? '****'; ?></span>
                                </div>
                            <?php elseif ($booking['payment_method'] == 'momo_pay'): ?>
                                <div class="payment-item">
                                    <span>Network:</span>
                                    <span class="fw-bold"><?php echo ucfirst($payment_details['network'] ?? 'Unknown'); ?></span>
                                </div>
                                <div class="payment-item">
                                    <span>Phone Number:</span>
                                    <span class="fw-bold"><?php echo $payment_details['phone_number'] ?? '****'; ?></span>
                                </div>
                                <div class="payment-item">
                                    <span>Reference:</span>
                                    <span class="fw-bold"><?php echo $payment_details['reference'] ?? '****'; ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="payment-item">
                                <span>Transaction ID:</span>
                                <span class="fw-bold"><?php echo htmlspecialchars($booking['transaction_id']); ?></span>
                            </div>
                            <div class="payment-item">
                                <span>Total Amount:</span>
                                <span class="fw-bold"><?php echo formatCurrency($booking['total_amount']); ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="lux-confirmation-buttons">
                        <div class="d-flex justify-content-between gap-3">
                            <a href="../user/bookings.php" class="btn btn-outline-primary">
                                <i class="fas fa-calendar me-2"></i>View My Bookings
                            </a>
                            <a href="../index.php" class="btn btn-primary">
                                <i class="fas fa-home me-2"></i>Return Home
                            </a>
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
