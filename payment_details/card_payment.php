<?php
require_once '../config/config.php';
requireLogin();

// Sanitize & force integer
$booking_id = isset($_GET['booking_id']) && is_numeric($_GET['booking_id'])
              ? intval($_GET['booking_id'])
              : 0;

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
    redirect('user/bookings.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $card_number = sanitizeInput($_POST['card_number']);
    $expiry_month = sanitizeInput($_POST['expiry_month']);
    $expiry_year = sanitizeInput($_POST['expiry_year']);
    $cvv = sanitizeInput($_POST['cvv']);
    $card_holder_name = sanitizeInput($_POST['card_holder_name']);
    
    if (empty($card_number) || empty($expiry_month) || empty($expiry_year) || empty($cvv) || empty($card_holder_name)) {
        $error = 'Please fill in all card details.';
    } elseif (!preg_match('/^[0-9]{16}$/', $card_number)) {
        $error = 'Please enter a valid 16-digit card number.';
    } elseif (!preg_match('/^[0-9]{3}$/', $cvv)) {
        $error = 'Please enter a valid 3-digit CVV.';
    } else {
        // Simulate card payment processing
        $transaction_id = 'TXN_' . time() . '_' . rand(1000, 9999);
        
        // Insert payment record
        $payment_sql = "
            INSERT INTO payments (booking_id, payment_method, payment_amount, payment_status, transaction_id, payment_gateway_response)
            VALUES (?, ?, ?, 'completed', ?, JSON_OBJECT(
                'card_last4', SUBSTRING(?, LENGTH(?) - 4, 4),
                'card_type', IF(SUBSTRING(?, 1, 1) = '4', 'visa', 'mastercard'),
                'card_holder', ?,
                'expiry', CONCAT(?, '/', ?)
            ))
        ";
        
        $params = [
            $booking_id,
            $_GET['method'] == 'visa' ? 'visa' : 'mastercard',
            $booking['total_amount'],
            $transaction_id,
            $card_number,
            $card_number,
            $card_number,
            $card_holder_name,
            $expiry_month,
            $expiry_year
        ];
        
        if (executeQuery($payment_sql, $params)) {
            // Update booking status
            executeQuery("UPDATE bookings SET booking_status = 'confirmed' WHERE booking_id = ?", [$booking_id]);
            
            $success = 'Payment successful! Your booking has been confirmed.';
            
            // Store payment details in session for confirmation page
            $_SESSION['payment_details'] = [
                'card_last4' => substr($card_number, -4),
                'card_type' => $_GET['method'] == 'visa' ? 'Visa' : 'Mastercard',
                'card_holder' => $card_holder_name,
                'expiry' => $expiry_month . '/' . $expiry_year
            ];
            
            redirect('payment_confirmation.php?booking_id=' . $booking_id);
        } else {
            $error = 'Payment processing failed. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Card Payment - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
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
        .lux-card-input-group {
            position: relative;
            margin-bottom: 1.5rem;
        }
        .lux-card-input-group i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c5b46;
        }
        .lux-card-input-group input {
            padding-left: 2.5rem;
            border-radius: 12px;
            border: 2px solid #f3e6c6;
        }
        .lux-card-input-group input:focus {
            border-color: #bfa27a;
            box-shadow: 0 0 0 4px rgba(191,162,122,0.15);
        }
        .lux-card-type {
            width: 100px;
            height: 70px;
            background: #fff;
            border: 2px solid #f3e6c6;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        .lux-card-type:hover {
            background: #fffbe6;
            border-color: #bfa27a;
        }
        .lux-card-type.visa {
            background: linear-gradient(135deg, #4b7bff 0%, #0052cc 100%);
        }
        .lux-card-type.mastercard {
            background: linear-gradient(135deg, #ff6700 0%, #ff4c4c 100%);
        }
        .lux-card-type i {
            font-size: 2rem;
            color: #fff;
        }
        .lux-card-summary {
            background: #fffbe6;
            border-radius: 18px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid #f3e6c6;
        }
        .lux-card-summary .fw-bold {
            color: #bfa27a;
        }
        .lux-payment-btn {
            background: #bfa27a;
            color: #fff;
            border: none;
            border-radius: 12px;
            padding: 1rem 2rem;
            font-weight: 600;
            transition: all 0.2s;
        }
        .lux-payment-btn:hover {
            background: #d4af37;
            transform: translateY(-2px);
            box-shadow: 0 4px 16px rgba(191,162,122,0.2);
        }
        @media (max-width: 991.98px) {
            .lux-payment-header { padding: 2rem 1rem 1.2rem 1rem; }
        }
    </style>
</head>
<body>
    <?php include '../includes/user_header.php'; ?>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="lux-payment-card animate__animated animate__fadeInUp">
                    <div class="lux-payment-header">
                        <h2>Card Payment Details</h2>
                        <p>Enter your <?php echo $_GET['method'] == 'visa' ? 'Visa' : 'Mastercard'; ?> card details</p>
                    </div>
                    <div class="p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger animate__animated animate__shakeX">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" class="lux-payment-form">
                            <div class="lux-card-type <?php echo $_GET['method']; ?> mb-4">
                                <i class="fab fa-<?php echo $_GET['method']; ?>"></i>
                            </div>
                            
                            <div class="lux-card-input-group mb-3">
                                <i class="fas fa-credit-card"></i>
                                <input type="text" class="form-control" name="card_number" 
                                       placeholder="Card Number" required
                                       pattern="\d{16}" 
                                       oninput="this.value = this.value.replace(/[^\d]/g, '').replace(/(\d{4})/g, '$1 ').trim();">
                            </div>
                            
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <div class="lux-card-input-group">
                                        <i class="fas fa-calendar-alt"></i>
                                        <input type="text" class="form-control" name="expiry_month" 
                                               placeholder="MM" required
                                               pattern="\d{2}" maxlength="2">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="lux-card-input-group">
                                        <i class="fas fa-calendar-alt"></i>
                                        <input type="text" class="form-control" name="expiry_year" 
                                               placeholder="YY" required
                                               pattern="\d{2}" maxlength="2">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="lux-card-input-group mb-3">
                                <i class="fas fa-lock"></i>
                                <input type="password" class="form-control" name="cvv" 
                                       placeholder="CVV" required
                                       pattern="\d{3}" maxlength="3">
                            </div>
                            
                            <div class="lux-card-input-group mb-4">
                                <i class="fas fa-user"></i>
                                <input type="text" class="form-control" name="card_holder_name" 
                                       placeholder="Card Holder Name" required>
                            </div>
                            
                            <div class="lux-card-summary">
                                <h6 class="fw-bold mb-3">Booking Summary</h6>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Room Type</span>
                                    <span class="fw-bold"><?php echo htmlspecialchars($booking['category_name']); ?></span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Nights</span>
                                    <span class="fw-bold"><?php echo $booking['total_nights']; ?></span>
                                </div>
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Total Amount</span>
                                    <span class="fw-bold"><?php echo formatCurrency($booking['total_amount']); ?></span>
                                </div>
                            </div>
                            
                            <button type="submit" class="lux-payment-btn w-100">
                                <i class="fas fa-credit-card me-2"></i>
                                Pay Now
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
