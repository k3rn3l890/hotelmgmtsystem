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
    $phone_number = sanitizeInput($_POST['phone_number']);
    $network = sanitizeInput($_POST['network']);
    $reference = sanitizeInput($_POST['reference']);
    
    if (empty($phone_number) || empty($network)) {
        $error = 'Please fill in all required fields.';
    } elseif (!preg_match('/^\+233\d{9}$/', $phone_number)) {
        $error = 'Please enter a valid Ghanaian phone number (e.g., +233XXXXXXXXX).';
    } else {
        // Generate unique reference if not provided
        if (empty($reference)) {
            $reference = 'MOMO_' . time() . '_' . rand(1000, 9999);
        }
        
        // Insert payment record
        $payment_sql = "
            INSERT INTO payments (booking_id, payment_method, payment_amount, payment_status, transaction_id, payment_gateway_response)
            VALUES (?, ?, ?, 'pending', ?, JSON_OBJECT(
                'phone_number', ?,
                'network', ?,
                'reference', ?
            ))
        ";
        
        if (executeQuery($payment_sql, [
            $booking_id,
            'momo_pay',
            $booking['total_amount'],
            $reference,
            $phone_number,
            $network,
            $reference
        ])) {
            // Update booking status to pending payment
            executeQuery("UPDATE bookings SET booking_status = 'pending' WHERE booking_id = ?", [$booking_id]);
            
            // Store payment details in session
            $_SESSION['payment_details'] = [
                'phone_number' => $phone_number,
                'network' => $network,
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
    <title>Mobile Money Payment - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        /* Global Styles */
        body {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            font-family: 'Segoe UI', system-ui, sans-serif;
        }

        /* Payment Card */
        .lux-payment-card {
            background: #fff;
            border-radius: 25px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid rgba(0, 0, 0, 0.05);
            margin-top: 3rem;
            padding: 2.5rem;
        }

        .lux-payment-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.15);
        }

        /* Header */
        .lux-payment-header {
            background: linear-gradient(135deg, #d4af37 0%, #bfa27a 100%);
            color: #fff;
            padding: 2.5rem 2rem;
            border-radius: 25px 25px 0 0;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .lux-payment-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 100%;
            background: linear-gradient(45deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0.2) 100%);
            pointer-events: none;
        }

        .lux-payment-header h2 {
            font-size: 2rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .lux-payment-header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        /* Form Elements */
        .lux-payment-form .form-control {
            border: 2px solid #f3e6c6;
            border-radius: 12px;
            padding: 14px 16px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #fff;
        }

        .lux-payment-form .form-control:focus {
            border-color: #bfa27a;
            box-shadow: 0 0 0 4px rgba(191,162,122,0.15);
            background: #fffbe6;
        }

        /* Network Selection */
        .lux-momo-network {
            width: 120px;
            height: 120px;
            background: #fff;
            border: 2px solid #f3e6c6;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            padding: 1rem;
            margin-bottom: 1rem;
            position: relative;
            overflow: hidden;
        }

        .lux-momo-network:hover {
            background: #fffbe6;
            border-color: #bfa27a;
            transform: scale(1.05);
        }

        .lux-momo-network.selected {
            background: #fffbe6;
            border-color: #d4af37;
            box-shadow: 0 0 0 4px rgba(191,162,122,0.2);
        }

        .lux-momo-network.selected::after {
            content: "✓";
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 24px;
            color: #d4af37;
        }

        .lux-momo-network img {
            width: 60px;
            height: 60px;
            object-fit: contain;
            margin-bottom: 0.5rem;
        }

        .lux-momo-network p {
            margin: 0;
            font-size: 0.9rem;
            color: #6c5b46;
            text-align: center;
        }

        /* Input Groups */
        .lux-momo-input-group {
            position: relative;
            margin-bottom: 1.5rem;
        }

        .lux-momo-input-group i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: #6c5b46;
            font-size: 1.2rem;
            z-index: 1;
        }

        .lux-momo-input-group input {
            padding-left: 2.8rem;
            background: transparent;
            border: 2px solid #f3e6c6;
            border-radius: 12px;
            font-size: 1rem;
            color: #333;
            transition: all 0.3s ease;
            text-align: center;
        }

        .lux-momo-input-group input::placeholder {
            color: #6c5b46;
            opacity: 0.8;
            text-align: center;
            width: 100%;
            display: block;
            padding-left: 0;
        }

        /* Summary Box */
        .lux-momo-summary {
            background: #fffbe6;
            border-radius: 18px;
            padding: 2rem;
            margin: 2rem 0;
            border: 1px solid #f3e6c6;
            box-shadow: 0 8px 16px rgba(191,162,122,0.1);
        }

        .lux-momo-summary h6 {
            color: #bfa27a;
            margin-bottom: 1.2rem;
            font-size: 1.1rem;
        }

        .lux-momo-summary span {
            color: #6c5b46;
            font-size: 0.9rem;
        }

        .lux-momo-summary .fw-bold {
            color: #bfa27a;
            font-size: 1.1rem;
        }

        /* Buttons */
        .lux-payment-btn {
            background: linear-gradient(135deg, #bfa27a 0%, #d4af37 100%);
            color: #fff;
            border: none;
            border-radius: 12px;
            padding: 1rem 2rem;
            font-weight: 600;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 1.1rem;
            width: 100%;
            margin-top: 1.5rem;
        }

        .lux-payment-btn:hover {
            background: linear-gradient(135deg, #d4af37 0%, #bfa27a 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(191,162,122,0.2);
        }

        /* Messages */
        .error-message {
            background: #fff7f7;
            border-left: 4px solid #dc3545;
            padding: 1.25rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(220,53,69,0.1);
        }

        .error-message i {
            color: #dc3545;
            font-size: 1.5rem;
            margin-right: 0.75rem;
        }

        .error-message p {
            margin: 0;
            color: #a94442;
            font-size: 0.95rem;
        }

        .success-message {
            background: #f8faf8;
            border-left: 4px solid #28a745;
            padding: 1.25rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(40,167,69,0.1);
        }

        .success-message i {
            color: #28a745;
            font-size: 1.5rem;
            margin-right: 0.75rem;
        }

        .success-message p {
            margin: 0;
            color: #155724;
            font-size: 0.95rem;
        }

        /* Animations */
        .animate__animated {
            animation-duration: 0.6s;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .lux-payment-header {
                padding: 2rem 1rem;
            }

            .lux-payment-header h2 {
                font-size: 1.75rem;
            }

            .lux-momo-network {
                width: 100%;
                max-width: 180px;
                margin-bottom: 1rem;
            }
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Network selection
            const networkButtons = document.querySelectorAll('.lux-momo-network');
            const selectedNetworkInput = document.getElementById('selected_network');
            
            networkButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Update button styling
                    networkButtons.forEach(btn => {
                        btn.classList.remove('selected');
                    });
                    this.classList.add('selected');
                    
                    // Update hidden input value
                    selectedNetworkInput.value = this.dataset.network;
                    
                    // Add smooth transition
                    this.style.transition = 'all 0.3s ease';
                });
            });

            // Phone number formatting
            const phoneNumberInput = document.getElementById('phone_number');
            
            // Handle input to maintain formatting
            phoneNumberInput.addEventListener('input', function(e) {
                // Get the current value
                let value = this.value;
                
                // Check if the last character is a digit
                const lastChar = value.charAt(value.length - 1);
                if (!isNaN(lastChar)) {
                    // Only add hyphens if needed
                    if (value.length === 4 && value.charAt(3) !== '-') {
                        value = value.slice(0, 3) + '-' + value.slice(3);
                    }
                    if (value.length === 8 && value.charAt(7) !== '-') {
                        value = value.slice(0, 7) + '-' + value.slice(7);
                    }
                }
                
                // Limit to 12 characters (10 digits + 2 hyphens)
                if (value.length > 12) {
                    value = value.slice(0, 12);
                }
                
                // Update value and position cursor
                this.value = value;
                this.setSelectionRange(value.length, value.length);
            });
        });
    </script>
</head>
<body>
    <?php include '../includes/user_header.php'; ?>
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="lux-payment-card" class="animate__animated animate__fadeInUp">
                    <div class="lux-payment-header">
                        <h2>Mobile Money Payment</h2>
                        <p>Enter your mobile money details</p>
                    </div>
                    <div class="p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger animate__animated animate__shakeX">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="" class="lux-payment-form">
                            <div class="text-center mb-4">
                                <h6 class="fw-bold mb-3">Select Network</h6>
                                <div class="d-flex justify-content-center gap-3">
                                    <!-- MTN -->
                                    <div class="lux-momo-network" data-network="mtn">
                                        <img src="../assets/images/momo_networks/mtn-logo.jpg" alt="MTN Ghana Logo" class="img-fluid">
                                        <p class="mt-2 text-center">MTN Ghana</p>
                                    </div>
                                    <!-- Telecel -->
                                    <div class="lux-momo-network" data-network="telecel">
                                        <img src="../assets/images/momo_networks/telecel.png" alt="Telecel Logo" class="img-fluid">
                                        <p class="mt-2 text-center">Telecel</p>
                                    </div>
                                    <!-- Airtel/Tigo -->
                                    <div class="lux-momo-network" data-network="airtel">
                                        <img src="../assets/images/momo_networks/airtel/tigo.png" alt="Airtel/Tigo Logo" class="img-fluid">
                                        <p class="mt-2 text-center">Airtel/Tigo</p>
                                    </div>
                                </div>
                                
                                <input type="hidden" name="network" id="selected_network" value="">
                                
                                <div class="lux-momo-input-group mb-3">
                                    <i class="fas fa-phone"></i>
                                    <input type="tel" class="form-control" name="phone_number" 
                                           id="phone_number" 
                                           placeholder="Phone Number (e.g., XXX-XXX-XXXX)" 
                                           required
                                           pattern="^\d{3}-\d{3}-\d{4}$">
                                </div>
                                
                                <div class="lux-momo-input-group mb-4">
                                    <i class="fas fa-hashtag"></i>
                                    <input type="text" class="form-control" name="reference" 
                                           placeholder="Reference Number (Optional)"
                                           style="background: #fffbe6; border-color: #f3e6c6;">
                                </div>
                            </div>
                            
                            <div class="lux-momo-summary">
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
                                <div class="d-flex justify-content-between mb-2">
                                    <span>Payment Method</span>
                                    <span class="fw-bold">Mobile Money</span>
                                </div>
                            </div>
                            
                            <button type="submit" class="lux-payment-btn w-100">
                                <i class="fas fa-mobile-alt me-2"></i>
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
    <script>
        function selectNetwork(network) {
            document.getElementById('selectedNetwork').value = network;
            // Add active class to selected network
            document.querySelectorAll('.lux-momo-network').forEach(networkDiv => {
                networkDiv.classList.remove('active');
            });
            document.querySelector(`[onclick="selectNetwork('${network}')"]').classList.add('active');
        }
    </script>
</body>
</html>
