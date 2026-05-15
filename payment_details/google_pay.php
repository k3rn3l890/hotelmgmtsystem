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
    $email = sanitizeInput($_POST['email']);
    $reference = sanitizeInput($_POST['reference']);
    
    if (empty($email)) {
        $error = 'Please enter your Google account email.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Generate unique reference if not provided
        if (empty($reference)) {
            $reference = 'GPAY_' . time() . '_' . rand(1000, 9999);
        }
        
        // Insert payment record
        $payment_sql = "
            INSERT INTO payments (booking_id, payment_method, payment_amount, payment_status, transaction_id, payment_gateway_response)
            VALUES (?, ?, ?, 'pending', ?, JSON_OBJECT(
                'email', ?,
                'reference', ?
            ))
        ";
        
        if (executeQuery($payment_sql, [
            $booking_id,
            'google_pay',
            $booking['total_amount'],
            $reference,
            $email,
            $reference
        ])) {
            // Update booking status to pending payment
            executeQuery("UPDATE bookings SET booking_status = 'pending' WHERE booking_id = ?", [$booking_id]);
            
            // Store payment details in session
            $_SESSION['payment_details'] = [
                'email' => $email,
                'reference' => $reference,
                'amount' => $booking['total_amount']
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
    <title>Google Pay - <?php echo SITE_NAME; ?></title>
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
        .lux-google-pay-logo {
            width: 120px;
            height: 40px;
            background: #fff;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 1rem 0;
        }
        .lux-google-pay-logo i {
            font-size: 2rem;
            color: #4285f4;
        }
        .lux-google-pay-input-group {
            position: relative;
            margin-bottom: 1.5rem;
        }
        .lux-google-pay-input-group i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c5b46;
        }
        .lux-google-pay-input-group input {
            padding-left: 2.5rem;
            border-radius: 12px;
            border: 2px solid #f3e6c6;
        }
        .lux-google-pay-input-group input:focus {
            border-color: #bfa27a;
            box-shadow: 0 0 0 4px rgba(191,162,122,0.15);
        }
        .lux-google-pay-summary {
            background: #fffbe6;
            border-radius: 18px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid #f3e6c6;
        }
        .lux-google-pay-summary .fw-bold {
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
                        <img src="../assets/images/google_pay/image.png" alt="Google Pay Logo" style="max-width: 150px; height: auto;">
                    </div>
                    <div class="p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger animate__animated animate__shakeX">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" class="lux-payment-form">
                            <div class="lux-google-pay-logo">
                                <img src="../assets/images/google_pay/image.png" alt="Google Pay Logo" style="width: 100%; height: 100%; object-fit: contain;">
                            </div>
                            
                            <div class="lux-google-pay-input-group mb-3">
                                <i class="fas fa-envelope"></i>
                                <input type="email" class="form-control" name="email" 
                                       placeholder="Google Account Email" required>
                            </div>
                            
                            <div class="lux-google-pay-input-group mb-4">
                                <i class="fas fa-hashtag"></i>
                                <input type="text" class="form-control" name="reference" 
                                       placeholder="Reference Number (Optional)">
                            </div>
                            
                            <div class="lux-google-pay-summary">
                                <h6 class="fw-bold mb-3">Payment Summary</h6>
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
                                <i class="fab fa-google me-2"></i>
                                Pay with Google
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
