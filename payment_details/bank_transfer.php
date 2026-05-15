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

// Get bank details from hotel settings
$bank_details = fetchOne("
    SELECT setting_value 
    FROM hotel_settings 
    WHERE setting_key = 'bank_transfer_details'
");

$bank_details = json_decode($bank_details['setting_value'], true) ?? [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $reference = sanitizeInput($_POST['reference']);
    $bank_name = sanitizeInput($_POST['bank_name']);
    $account_number = sanitizeInput($_POST['account_number']);
    $transfer_amount = sanitizeInput($_POST['transfer_amount']);
    
    if (empty($reference)) {
        $error = 'Please enter a reference number.';
    } elseif (empty($bank_name)) {
        $error = 'Please select your bank.';
    } elseif (empty($account_number)) {
        $error = 'Please enter your account number.';
    } elseif (empty($transfer_amount) || $transfer_amount != $booking['total_amount']) {
        $error = 'Transfer amount must match the booking total.';
    } else {
        // Generate unique reference if not provided
        if (empty($reference)) {
            $reference = 'BANK_' . time() . '_' . rand(1000, 9999);
        }
        
        // Insert payment record
        $payment_sql = "
            INSERT INTO payments (booking_id, payment_method, payment_amount, payment_status, transaction_id, payment_gateway_response)
            VALUES (?, ?, ?, 'pending', ?, JSON_OBJECT(
                'reference', ?,
                'bank_name', ?,
                'account_number', ?,
                'transfer_amount', ?
            ))
        ";
        
        if (executeQuery($payment_sql, [
            $booking_id,
            'bank_transfer',
            $booking['total_amount'],
            $reference,
            $reference,
            $bank_name,
            $account_number,
            $transfer_amount
        ])) {
            // Update booking status to pending payment
            executeQuery("UPDATE bookings SET booking_status = 'pending' WHERE booking_id = ?", [$booking_id]);
            
            // Store payment details in session
            $_SESSION['payment_details'] = [
                'reference' => $reference,
                'bank_name' => $bank_name,
                'account_number' => $account_number,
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
    <title>Bank Transfer - <?php echo SITE_NAME; ?></title>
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
        .lux-bank-transfer-details {
            background: #fffbe6;
            border-radius: 18px;
            padding: 1.5rem;
            margin: 1.5rem 0;
            border: 1px solid #f3e6c6;
        }
        .lux-bank-transfer-details h6 {
            color: #bfa27a;
            margin-bottom: 1rem;
        }
        .lux-bank-transfer-details .bank-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.75rem;
        }
        .lux-bank-transfer-details .bank-item .fw-bold {
            color: #bfa27a;
        }
        .lux-bank-transfer-input-group {
            position: relative;
            margin-bottom: 1.5rem;
        }
        .lux-bank-transfer-input-group i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c5b46;
        }
        .lux-bank-transfer-input-group input,
        .lux-bank-transfer-input-group select {
            padding-left: 2.5rem;
            border-radius: 12px;
            border: 2px solid #f3e6c6;
        }
        .lux-bank-transfer-input-group input:focus,
        .lux-bank-transfer-input-group select:focus {
            border-color: #bfa27a;
            box-shadow: 0 0 0 4px rgba(191,162,122,0.15);
        }
        .lux-bank-transfer-summary {
            background: #fffbe6;
            border-radius: 18px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid #f3e6c6;
        }
        .lux-bank-transfer-summary .fw-bold {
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
                        <h2>Bank Transfer Payment</h2>
                        <p>Transfer funds directly to our bank account</p>
                    </div>
                    <div class="p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger animate__animated animate__shakeX">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="lux-bank-transfer-details">
                            <h6 class="fw-bold mb-3">Our Bank Details</h6>
                            <?php if (!empty($bank_details)): ?>
                                <?php foreach ($bank_details as $key => $value): ?>
                                    <div class="bank-item">
                                        <span><?php echo ucfirst(str_replace('_', ' ', $key)); ?>:</span>
                                        <span class="fw-bold"><?php echo htmlspecialchars($value); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="bank-item">
                                    <span>Bank Details Not Available</span>
                                    <span class="fw-bold">Please contact support</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <form method="POST" action="" class="lux-payment-form">
                            <div class="lux-bank-transfer-input-group mb-3">
                                <i class="fas fa-hashtag"></i>
                                <input type="text" class="form-control" name="reference" 
                                       placeholder="Reference Number" required>
                            </div>
                            
                            <div class="lux-bank-transfer-input-group mb-3">
                                <i class="fas fa-university"></i>
                                <select class="form-select" name="bank_name" required>
                                    <option value="">Select Your Bank</option>
                                    <option value="gtbank">GTBank</option>
                                    <option value="access">Access Bank</option>
                                    <option value="ubsa">UBSA Bank</option>
                                    <option value="other">Other Bank</option>
                                </select>
                            </div>
                            
                            <div class="lux-bank-transfer-input-group mb-3">
                                <i class="fas fa-credit-card"></i>
                                <input type="text" class="form-control" name="account_number" 
                                       placeholder="Your Account Number" required
                                       pattern="\d+">
                            </div>
                            
                            <div class="lux-bank-transfer-input-group mb-4">
                                <i class="fas fa-money-bill-wave"></i>
                                <input type="number" class="form-control" name="transfer_amount" 
                                       placeholder="Transfer Amount" required
                                       min="<?php echo $booking['total_amount']; ?>"
                                       value="<?php echo $booking['total_amount']; ?>">
                            </div>
                            
                            <div class="lux-bank-transfer-summary">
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
                                <i class="fas fa-paper-plane me-2"></i>
                                Confirm Bank Transfer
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
