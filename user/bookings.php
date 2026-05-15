<?php
require_once '../config/config.php';
requireLogin();

// Get user's bookings
$bookings = fetchAll("
    SELECT b.*, r.room_number, rc.category_name, p.payment_status, p.payment_method,
           (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as room_image
    FROM bookings b
    JOIN rooms r ON b.room_id = r.room_id
    JOIN room_categories rc ON r.category_id = rc.category_id
    LEFT JOIN payments p ON b.booking_id = p.booking_id
    WHERE b.user_id = ?
    ORDER BY b.booking_date DESC
", [$_SESSION['user_id']]);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reservations - <?php echo SITE_NAME; ?> | Luxury Hotel Experience</title>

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
    <link href="../assets/css/style.css" rel="stylesheet">

    <style>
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

        body.bookings-page {
            font-family: 'Lora', serif;
            background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
            min-height: 100vh;
        }

        /* Premium Page Header */
        .luxury-page-header {
            position: relative;
            padding: 120px 0 80px;
            background: linear-gradient(135deg, var(--luxury-black) 0%, var(--luxury-charcoal) 100%);
            overflow: hidden;
        }

        .header-background {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('https://images.unsplash.com/photo-1566073771259-6a8506099945?w=1920&h=1080&fit=crop') center/cover;
            opacity: 0.1;
        }

        .header-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(135deg, rgba(26, 26, 26, 0.9), rgba(44, 44, 44, 0.8));
        }

        .header-content {
            position: relative;
            z-index: 2;
            text-align: center;
            color: white;
        }

        .header-breadcrumb {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
        }

        .breadcrumb-link {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .breadcrumb-link:hover {
            color: var(--luxury-gold);
        }

        .breadcrumb-separator {
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.75rem;
        }

        .breadcrumb-current {
            color: var(--luxury-gold);
            font-weight: 500;
        }

        .header-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 3.5rem;
            font-weight: 600;
            margin-bottom: 1rem;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .header-subtitle {
            font-family: 'Montserrat', sans-serif;
            font-size: 1.125rem;
            color: rgba(255, 255, 255, 0.8);
            margin-bottom: 2rem;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .header-actions {
            margin-top: 2rem;
        }

        /* Premium Bookings Container */
        .luxury-bookings-container {
            padding: 4rem 0;
            position: relative;
        }

        /* Bookings Controls */
        .bookings-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 3rem;
            padding: 2rem;
            background: linear-gradient(135deg, var(--luxury-white) 0%, var(--luxury-pearl) 100%);
            border-radius: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--luxury-border);
        }

        .bookings-stats {
            display: flex;
            gap: 3rem;
        }

        .stat-item {
            text-align: center;
        }

        .stat-number {
            display: block;
            font-family: 'Cormorant Garamond', serif;
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--luxury-gold);
            line-height: 1;
        }

        .stat-label {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-top: 0.5rem;
        }

        .filter-controls {
            display: flex;
            gap: 1rem;
        }

        .luxury-select {
            padding: 0.75rem 1rem;
            border: 1px solid var(--luxury-border);
            border-radius: 12px;
            background: white;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: var(--luxury-charcoal);
            transition: all 0.3s ease;
            min-width: 160px;
        }

        .luxury-select:focus {
            outline: none;
            border-color: var(--luxury-gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        /* Premium Booking Cards */
        .luxury-bookings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 2rem;
        }

        .luxury-booking-card {
            background: linear-gradient(145deg, #ffffff 0%, #fafafa 100%);
            border-radius: 24px;
            box-shadow: 0 12px 48px rgba(0, 0, 0, 0.08), 0 4px 16px rgba(212, 175, 55, 0.1);
            border: 1px solid var(--luxury-border);
            overflow: hidden;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }

        .luxury-booking-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 64px rgba(0, 0, 0, 0.12), 0 8px 24px rgba(212, 175, 55, 0.15);
        }

        .booking-card-header {
            position: relative;
            height: 240px;
            overflow: hidden;
        }

        .booking-image {
            position: relative;
            width: 100%;
            height: 100%;
        }

        .booking-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.4s ease;
        }

        .luxury-booking-card:hover .booking-img {
            transform: scale(1.05);
        }

        .booking-status-overlay {
            position: absolute;
            top: 1rem;
            left: 1rem;
        }

        .booking-status {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            backdrop-filter: blur(10px);
        }

        .booking-status.status-confirmed {
            background: rgba(16, 185, 129, 0.9);
            color: white;
        }

        .booking-status.status-pending {
            background: rgba(245, 158, 11, 0.9);
            color: white;
        }

        .booking-status.status-cancelled {
            background: rgba(239, 68, 68, 0.9);
            color: white;
        }

        .booking-status.status-completed {
            background: rgba(99, 102, 241, 0.9);
            color: white;
        }

        .booking-quick-actions {
            position: absolute;
            top: 1rem;
            right: 1rem;
            display: flex;
            gap: 0.5rem;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .luxury-booking-card:hover .booking-quick-actions {
            opacity: 1;
        }

        .quick-action-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: none;
            background: rgba(255, 255, 255, 0.9);
            color: var(--luxury-charcoal);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
        }

        .quick-action-btn:hover {
            background: var(--luxury-gold);
            color: white;
            transform: scale(1.1);
        }

        .quick-action-btn.cancel-btn:hover {
            background: #ef4444;
        }

        .booking-card-content {
            padding: 2rem;
        }

        .booking-header-info {
            margin-bottom: 1.5rem;
        }

        .booking-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 0.5rem;
        }

        .booking-meta {
            display: flex;
            align-items: center;
            gap: 1rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
        }

        .room-number {
            font-weight: 500;
        }

        .confirmation-code {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--luxury-gold);
            font-weight: 500;
        }

        /* Booking Dates Section */
        .booking-dates {
            margin-bottom: 1.5rem;
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-radius: 16px;
            border: 1px solid var(--luxury-border);
        }

        .date-section {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .date-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex: 1;
        }

        .date-icon {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.125rem;
        }

        .date-info {
            display: flex;
            flex-direction: column;
        }

        .date-label {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.25rem;
        }

        .date-value {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--luxury-black);
        }

        .date-time {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            color: #888;
        }

        .date-separator {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin: 0 1rem;
        }

        .separator-line {
            width: 60px;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--luxury-gold), transparent);
            margin-bottom: 0.5rem;
        }

        .separator-nights {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            color: var(--luxury-gold);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Booking Details */
        .booking-details {
            margin-bottom: 1.5rem;
        }

        .detail-row {
            display: flex;
            gap: 2rem;
            margin-bottom: 1rem;
        }

        .detail-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
        }

        .detail-item i {
            color: var(--luxury-gold);
            width: 16px;
        }

        .special-requests {
            padding: 1rem;
            background: rgba(212, 175, 55, 0.05);
            border-radius: 12px;
            border-left: 4px solid var(--luxury-gold);
        }

        .requests-header {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--luxury-gold);
            margin-bottom: 0.5rem;
        }

        .requests-text {
            font-family: 'Lora', serif;
            font-size: 0.875rem;
            color: #666;
            margin: 0;
            line-height: 1.5;
        }

        /* Booking Card Footer */
        .booking-card-footer {
            padding: 1.5rem 2rem;
            background: linear-gradient(135deg, var(--luxury-cream) 0%, #ffffff 100%);
            border-top: 1px solid var(--luxury-border);
        }

        .payment-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .amount-section {
            display: flex;
            flex-direction: column;
        }

        .total-amount {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--luxury-gold);
        }

        .amount-label {
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .payment-status {
            text-align: right;
        }

        .payment-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.25rem;
        }

        .payment-badge.status-completed {
            background: rgba(16, 185, 129, 0.1);
            color: #059669;
        }

        .payment-badge.status-pending {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        .payment-method {
            display: block;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.75rem;
            color: #888;
        }

        .booking-actions {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        /* Premium Buttons */
        .luxury-btn-primary, .luxury-btn-outline, .luxury-btn-secondary, .luxury-btn-gold {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 12px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            font-weight: 500;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .luxury-btn-primary {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
        }

        .luxury-btn-primary:hover {
            background: linear-gradient(135deg, #f4d03f 0%, var(--luxury-gold) 100%);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
        }

        .luxury-btn-outline {
            background: transparent;
            color: var(--luxury-charcoal);
            border: 1px solid var(--luxury-border);
        }

        .luxury-btn-outline:hover {
            background: var(--luxury-gold);
            color: white;
            border-color: var(--luxury-gold);
            transform: translateY(-2px);
        }

        .luxury-btn-secondary {
            background: linear-gradient(135deg, var(--luxury-charcoal) 0%, #2c2c2c 100%);
            color: white;
        }

        .luxury-btn-secondary:hover {
            background: linear-gradient(135deg, #000000 0%, var(--luxury-charcoal) 100%);
            color: white;
            transform: translateY(-2px);
        }

        .luxury-btn-gold {
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            color: white;
        }

        .luxury-btn-gold:hover {
            background: linear-gradient(135deg, #f4d03f 0%, var(--luxury-gold) 100%);
            color: white;
            transform: translateY(-2px);
        }

        /* Premium Empty State */
        .luxury-empty-state {
            text-align: center;
            padding: 4rem 2rem;
            background: linear-gradient(145deg, #ffffff 0%, #fafafa 100%);
            border-radius: 24px;
            box-shadow: 0 12px 48px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--luxury-border);
        }

        .empty-state-content {
            max-width: 500px;
            margin: 0 auto;
        }

        .empty-state-icon {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, var(--luxury-gold) 0%, #f4d03f 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            box-shadow: 0 12px 32px rgba(212, 175, 55, 0.3);
        }

        .empty-state-icon i {
            font-size: 3rem;
            color: white;
        }

        .empty-state-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 2rem;
            font-weight: 600;
            color: var(--luxury-black);
            margin-bottom: 1rem;
        }

        .empty-state-text {
            font-family: 'Lora', serif;
            font-size: 1.125rem;
            color: #666;
            margin-bottom: 2rem;
            line-height: 1.6;
        }

        .empty-state-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-bottom: 3rem;
            flex-wrap: wrap;
        }

        .empty-state-features {
            display: flex;
            justify-content: center;
            gap: 2rem;
            flex-wrap: wrap;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #666;
        }

        .feature-item i {
            color: var(--luxury-gold);
            font-size: 1rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .header-title {
                font-size: 2.5rem;
            }

            .bookings-controls {
                flex-direction: column;
                gap: 2rem;
                text-align: center;
            }

            .bookings-stats {
                justify-content: center;
            }

            .filter-controls {
                justify-content: center;
                flex-wrap: wrap;
            }

            .luxury-bookings-grid {
                grid-template-columns: 1fr;
            }

            .date-section {
                flex-direction: column;
                gap: 1rem;
            }

            .date-separator {
                transform: rotate(90deg);
                margin: 1rem 0;
            }

            .separator-line {
                width: 40px;
            }

            .booking-actions {
                justify-content: center;
            }

            .empty-state-actions {
                flex-direction: column;
                align-items: center;
            }

            .empty-state-features {
                flex-direction: column;
                align-items: center;
                gap: 1rem;
            }
        }

        @media (max-width: 480px) {
            .luxury-page-header {
                padding: 100px 0 60px;
            }

            .header-title {
                font-size: 2rem;
            }

            .booking-card-content {
                padding: 1.5rem;
            }

            .booking-card-footer {
                padding: 1rem 1.5rem;
            }

            .payment-info {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
        }
    </style>
</head>
<body class="luxury-experience bookings-page">
    <?php include '../includes/user_header.php'; ?>

    <!-- Premium Page Header -->
    <div class="luxury-page-header">
        <div class="header-background">
            <div class="header-overlay"></div>
        </div>
        <div class="container">
            <div class="header-content" data-aos="fade-up">
                <div class="header-breadcrumb">
                    <a href="../dashboard.php" class="breadcrumb-link">
                        <i class="fas fa-home"></i>
                        <span>Dashboard</span>
                    </a>
                    <i class="fas fa-chevron-right breadcrumb-separator"></i>
                    <span class="breadcrumb-current">My Reservations</span>
                </div>
                <h1 class="header-title">My Reservations</h1>
                <p class="header-subtitle">Manage your luxury hotel experiences and upcoming stays</p>
                <div class="header-actions">
                    <a href="../search.php" class="luxury-btn-primary">
                        <i class="fas fa-plus"></i>
                        <span>New Reservation</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Premium Bookings Container -->
    <div class="luxury-bookings-container">
        <div class="container">
            <!-- Bookings Filter & Stats -->
            <div class="bookings-controls" data-aos="fade-up" data-aos-delay="200">
                <div class="controls-left">
                    <div class="bookings-stats">
                        <div class="stat-item">
                            <span class="stat-number"><?php echo count($bookings); ?></span>
                            <span class="stat-label">Total Reservations</span>
                        </div>
                        <div class="stat-item">
                            <span class="stat-number">
                                <?php
                                $upcoming = array_filter($bookings, function($b) {
                                    return $b['booking_status'] === 'confirmed' && strtotime($b['check_in_date']) > time();
                                });
                                echo count($upcoming);
                                ?>
                            </span>
                            <span class="stat-label">Upcoming Stays</span>
                        </div>
                    </div>
                </div>
                <div class="controls-right">
                    <div class="filter-controls">
                        <select class="luxury-select" id="statusFilter">
                            <option value="all">All Reservations</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="pending">Pending</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="completed">Completed</option>
                        </select>
                        <select class="luxury-select" id="sortFilter">
                            <option value="newest">Newest First</option>
                            <option value="oldest">Oldest First</option>
                            <option value="checkin">Check-in Date</option>
                            <option value="amount">Amount</option>
                        </select>
                    </div>
                </div>
            </div>

            <?php if ($bookings): ?>
                <!-- Premium Bookings Grid -->
                <div class="luxury-bookings-grid">
                    <?php foreach ($bookings as $index => $booking): ?>
                        <div class="luxury-booking-card" data-aos="fade-up" data-aos-delay="<?php echo ($index * 100) + 300; ?>" data-status="<?php echo $booking['booking_status']; ?>">
                            <div class="booking-card-header">
                                <div class="booking-image">
                                    <?php
                                    $image_url = $booking['room_image'];
                                    $fallback_images = [
                                        'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center',
                                        '../assets/images/default-room.jpg',
                                        'https://via.placeholder.com/400x300/f8f9fa/6c757d?text=Room+Image'
                                    ];

                                    if (empty($image_url)) {
                                        $image_url = $fallback_images[0];
                                    }
                                    ?>
                                    <img src="<?php echo htmlspecialchars($image_url); ?>"
                                         alt="<?php echo htmlspecialchars($booking['category_name']); ?>"
                                         class="booking-img"
                                         loading="lazy"
                                         onerror="this.onerror=null; this.src='<?php echo $fallback_images[1]; ?>';">
                                    <div class="booking-status-overlay">
                                        <span class="booking-status status-<?php echo $booking['booking_status']; ?>">
                                            <i class="fas fa-<?php
                                                echo $booking['booking_status'] === 'confirmed' ? 'check-circle' :
                                                    ($booking['booking_status'] === 'pending' ? 'clock' :
                                                    ($booking['booking_status'] === 'cancelled' ? 'times-circle' : 'info-circle'));
                                            ?>"></i>
                                            <?php echo ucfirst($booking['booking_status']); ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="booking-quick-actions">
                                    <button class="quick-action-btn" title="View Details" onclick="viewBookingDetails(<?php echo $booking['booking_id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if ($booking['booking_status'] === 'confirmed' && strtotime($booking['check_in_date']) > time()): ?>
                                        <button class="quick-action-btn cancel-btn" title="Cancel Booking" onclick="cancelBooking(<?php echo $booking['booking_id']; ?>)">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="booking-card-content">
                                <div class="booking-header-info">
                                    <h3 class="booking-title"><?php echo htmlspecialchars($booking['category_name']); ?></h3>
                                    <div class="booking-meta">
                                        <span class="room-number">Room <?php echo htmlspecialchars($booking['room_number']); ?></span>
                                        <span class="confirmation-code">
                                            <i class="fas fa-barcode"></i>
                                            <?php echo $booking['confirmation_code']; ?>
                                        </span>
                                    </div>
                                </div>
                                <div class="booking-dates">
                                    <div class="date-section">
                                        <div class="date-item checkin">
                                            <div class="date-icon">
                                                <i class="fas fa-calendar-plus"></i>
                                            </div>
                                            <div class="date-info">
                                                <span class="date-label">Check-in</span>
                                                <span class="date-value"><?php echo date('M j, Y', strtotime($booking['check_in_date'])); ?></span>
                                                <span class="date-time">3:00 PM</span>
                                            </div>
                                        </div>
                                        <div class="date-separator">
                                            <div class="separator-line"></div>
                                            <div class="separator-nights">
                                                <span><?php echo $booking['total_nights']; ?> nights</span>
                                            </div>
                                        </div>
                                        <div class="date-item checkout">
                                            <div class="date-icon">
                                                <i class="fas fa-calendar-minus"></i>
                                            </div>
                                            <div class="date-info">
                                                <span class="date-label">Check-out</span>
                                                <span class="date-value"><?php echo date('M j, Y', strtotime($booking['check_out_date'])); ?></span>
                                                <span class="date-time">11:00 AM</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="booking-details">
                                    <div class="detail-row">
                                        <div class="detail-item">
                                            <i class="fas fa-users"></i>
                                            <span><?php echo $booking['adults']; ?> adult<?php echo $booking['adults'] > 1 ? 's' : ''; ?><?php echo $booking['children'] > 0 ? ", {$booking['children']} child" . ($booking['children'] > 1 ? 'ren' : '') : ''; ?></span>
                                        </div>
                                        <div class="detail-item">
                                            <i class="fas fa-calendar-alt"></i>
                                            <span>Booked <?php echo date('M j, Y', strtotime($booking['booking_date'])); ?></span>
                                        </div>
                                    </div>

                                    <?php if ($booking['special_requests']): ?>
                                        <div class="special-requests">
                                            <div class="requests-header">
                                                <i class="fas fa-concierge-bell"></i>
                                                <span>Special Requests</span>
                                            </div>
                                            <p class="requests-text"><?php echo htmlspecialchars($booking['special_requests']); ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <div class="booking-card-footer">
                                <div class="payment-info">
                                    <div class="amount-section">
                                        <span class="total-amount">GHS <?php echo number_format($booking['total_amount'], 2); ?></span>
                                        <span class="amount-label">Total Amount</span>
                                    </div>
                                    <?php if ($booking['payment_status']): ?>
                                        <div class="payment-status">
                                            <span class="payment-badge status-<?php echo $booking['payment_status']; ?>">
                                                <i class="fas fa-<?php echo $booking['payment_status'] === 'completed' ? 'check-circle' : ($booking['payment_status'] === 'pending' ? 'clock' : 'exclamation-circle'); ?>"></i>
                                                Payment <?php echo ucfirst($booking['payment_status']); ?>
                                            </span>
                                            <?php if ($booking['payment_method']): ?>
                                                <span class="payment-method">via <?php echo ucfirst($booking['payment_method']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="booking-actions">
                                    <button class="luxury-btn-outline" onclick="viewBookingDetails(<?php echo $booking['booking_id']; ?>)">
                                        <i class="fas fa-eye"></i>
                                        <span>View Details</span>
                                    </button>

                                    <?php if ($booking['booking_status'] === 'confirmed' && strtotime($booking['check_in_date']) > time()): ?>
                                        <button class="luxury-btn-secondary" onclick="modifyBooking(<?php echo $booking['booking_id']; ?>)">
                                            <i class="fas fa-edit"></i>
                                            <span>Modify</span>
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($booking['booking_status'] === 'completed'): ?>
                                        <button class="luxury-btn-gold" onclick="writeReview(<?php echo $booking['booking_id']; ?>)">
                                            <i class="fas fa-star"></i>
                                            <span>Review</span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <!-- Premium Empty State -->
                <div class="luxury-empty-state" data-aos="fade-up" data-aos-delay="300">
                    <div class="empty-state-content">
                        <div class="empty-state-icon">
                            <i class="fas fa-calendar-heart"></i>
                        </div>
                        <h3 class="empty-state-title">No Reservations Yet</h3>
                        <p class="empty-state-text">
                            Your luxury journey awaits. Discover our world-class accommodations and create unforgettable memories.
                        </p>
                        <div class="empty-state-actions">
                            <a href="../search.php" class="luxury-btn-primary">
                                <i class="fas fa-search"></i>
                                <span>Explore Accommodations</span>
                            </a>
                            <a href="../index.php" class="luxury-btn-outline">
                                <i class="fas fa-home"></i>
                                <span>Back to Home</span>
                            </a>
                        </div>
                        <div class="empty-state-features">
                            <div class="feature-item">
                                <i class="fas fa-crown"></i>
                                <span>Luxury Suites</span>
                            </div>
                            <div class="feature-item">
                                <i class="fas fa-concierge-bell"></i>
                                <span>24/7 Concierge</span>
                            </div>
                            <div class="feature-item">
                                <i class="fas fa-spa"></i>
                                <span>Premium Amenities</span>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Premium Booking Details Modal -->
    <div class="modal fade luxury-modal" id="bookingDetailsModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content luxury-modal-content">
                <div class="luxury-modal-header">
                    <div class="modal-title-section">
                        <div class="modal-icon">
                            <i class="fas fa-file-invoice"></i>
                        </div>
                        <div class="modal-title-text">
                            <h4 class="luxury-modal-title">Reservation Details</h4>
                            <p class="luxury-modal-subtitle">Complete booking information</p>
                        </div>
                    </div>
                    <button type="button" class="luxury-close-btn" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="luxury-modal-body" id="bookingDetailsContent">
                    <!-- Content will be loaded dynamically -->
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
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

        // Filter functionality
        document.getElementById('statusFilter').addEventListener('change', function() {
            const selectedStatus = this.value;
            const bookingCards = document.querySelectorAll('.luxury-booking-card');

            bookingCards.forEach(card => {
                if (selectedStatus === 'all' || card.dataset.status === selectedStatus) {
                    card.style.display = 'block';
                } else {
                    card.style.display = 'none';
                }
            });
        });

        // Booking actions
        function viewBookingDetails(bookingId) {
            // Load booking details via AJAX
            fetch(`booking-details.php?id=${bookingId}&ajax=1`)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('bookingDetailsContent').innerHTML = data;
                    new bootstrap.Modal(document.getElementById('bookingDetailsModal')).show();
                })
                .catch(error => {
                    console.error('Error loading booking details:', error);
                });
        }

        function cancelBooking(bookingId) {
            if (confirm('Are you sure you want to cancel this reservation? This action cannot be undone.')) {
                window.location.href = `cancel-booking.php?id=${bookingId}`;
            }
        }

        function modifyBooking(bookingId) {
            window.location.href = `modify-booking.php?id=${bookingId}`;
        }

        function writeReview(bookingId) {
            window.location.href = `review.php?booking_id=${bookingId}`;
        }

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.querySelector('.luxury-nav');
            if (window.scrollY > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });
    </script>
