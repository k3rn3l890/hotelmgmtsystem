<?php
require_once 'config/config.php';

// Get featured rooms - randomized selection from different categories
// First, get all available categories
$all_categories = fetchAll("
    SELECT DISTINCT rc.category_id, rc.category_name
    FROM room_categories rc
    JOIN rooms r ON rc.category_id = r.category_id
    WHERE r.is_available = 1 AND r.maintenance_status = 'available'
    ORDER BY RAND()
");

// Get one random room from each category (up to 3 categories)
$featured_rooms = [];
$categories_used = array_slice($all_categories, 0, 3);

foreach ($categories_used as $category) {
    $room = fetchOne("
        SELECT r.*, rc.category_name, rc.base_price, rc.max_occupancy, rc.description,
               (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as primary_image
        FROM rooms r
        JOIN room_categories rc ON r.category_id = rc.category_id
        WHERE r.is_available = 1 AND r.maintenance_status = 'available' AND rc.category_id = ?
        ORDER BY RAND()
        LIMIT 1
    ", [$category['category_id']]);

    if ($room) {
        $featured_rooms[] = $room;
    }
}

// If we have less than 3 rooms, fill with additional random rooms
if (count($featured_rooms) < 3) {
    $used_room_ids = array_column($featured_rooms, 'room_id');
    $additional_rooms = fetchAll("
        SELECT r.*, rc.category_name, rc.base_price, rc.max_occupancy, rc.description,
               (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as primary_image
        FROM rooms r
        JOIN room_categories rc ON r.category_id = rc.category_id
        WHERE r.is_available = 1 AND r.maintenance_status = 'available'
        " . (count($used_room_ids) > 0 ? "AND r.room_id NOT IN (" . implode(',', $used_room_ids) . ")" : "") . "
        ORDER BY RAND()
        LIMIT " . (3 - count($featured_rooms))
    );

    $featured_rooms = array_merge($featured_rooms, $additional_rooms);
}

// Get hotel settings
$hotel_settings = fetchAll("SELECT setting_key, setting_value FROM hotel_settings");
$settings = [];
foreach ($hotel_settings as $setting) {
    $settings[$setting['setting_key']] = $setting['setting_value'];
}

// Get recent reviews
$recent_reviews = fetchAll("
    SELECT r.*, u.first_name, u.last_name, b.check_out_date
    FROM reviews r
    JOIN users u ON r.user_id = u.user_id
    JOIN bookings b ON r.booking_id = b.booking_id
    WHERE r.is_approved = 1
    ORDER BY r.review_date DESC
    LIMIT 6
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo SITE_NAME; ?> - Luxury Redefined in the Heart of Ghana</title>
    <meta name="description" content="Experience unparalleled luxury at Evita Hotel. Premium accommodations, world-class amenities, and exceptional service in Accra, Ghana.">

    <!-- Preload critical resources -->
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" as="style">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts - Professional Luxury Hotel Typography -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700;800&family=Cormorant+Garamond:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500&family=Lora:ital,wght@0,300;0,400;0,500;0,600;1,300;1,400;1,500&display=swap" rel="stylesheet">
    <!-- AOS Animation Library -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">

    <style>
        /* Navigation and Hero Section Fixes */
        .luxury-nav {
            background: rgba(26, 26, 26, 0.95) !important;
            backdrop-filter: blur(20px) !important;
            -webkit-backdrop-filter: blur(20px) !important;
            z-index: 1030 !important;
        }

        .navbar-collapse {
            background: rgba(26, 26, 26, 0.95) !important;
            backdrop-filter: blur(10px) !important;
            -webkit-backdrop-filter: blur(10px) !important;
        }

        @media (max-width: 991.98px) {
            .navbar-collapse {
                position: absolute !important;
                top: 100% !important;
                left: 0 !important;
                right: 0 !important;
                padding: 1rem !important;
                border-radius: 0 0 8px 8px !important;
                border: 1px solid rgba(212, 175, 55, 0.1) !important;
                margin-top: 0 !important;
                z-index: 1030 !important;
            }

            .luxury-nav-links {
                background: transparent !important;
            }

            .luxury-nav-links .nav-link {
                color: rgba(255, 255, 255, 0.9) !important;
                padding: 1rem !important;
                margin: 0.25rem 0 !important;
                border-radius: 6px !important;
            }

            .luxury-nav-links .nav-link:hover {
                background: rgba(212, 175, 55, 0.1) !important;
                transform: translateX(8px) !important;
            }
        }

        .hero-section {
            position: relative !important;
            min-height: 100vh !important;
            padding-top: 80px !important;
            margin-top: -80px !important;
            z-index: 1 !important;
            overflow: hidden !important;
        }

        .hero-background {
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            height: 100% !important;
            z-index: -1 !important;
        }

        .hero-video-container {
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            height: 100% !important;
            overflow: hidden !important;
        }

        .hero-video {
            position: absolute !important;
            top: 50% !important;
            left: 50% !important;
            min-width: 100% !important;
            min-height: 100% !important;
            width: auto !important;
            height: auto !important;
            transform: translate(-50%, -50%) !important;
            object-fit: cover !important;
        }

        .hero-video-overlay {
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            height: 100% !important;
            background: linear-gradient(to bottom, rgba(0,0,0,0.7) 0%, rgba(0,0,0,0.5) 100%) !important;
        }

        .hero-content {
            position: relative !important;
            z-index: 2 !important;
            padding: calc(80px + 4rem) 0 4rem !important;
        }

        @media (max-width: 991.98px) {
            .hero-section {
                padding-top: 70px !important;
                margin-top: -70px !important;
            }

            .hero-content {
                padding: calc(70px + 2rem) 0 2rem !important;
            }
        }

        /* Premium Header User Button - Gold Theme Override for Index Page */
        .luxury-nav-actions .luxury-btn-primary {
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%) !important;
            color: white !important;
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 25px;
            box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
            font-family: 'Montserrat', sans-serif;
            font-weight: 500;
            font-size: 0.875rem;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .luxury-nav-actions .luxury-btn-primary:hover {
            background: linear-gradient(135deg, #f4d03f 0%, #d4af37 100%) !important;
            color: white !important;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
            text-decoration: none;
        }

        .luxury-nav-actions .luxury-btn-primary i {
            color: white !important;
            font-size: 0.875rem;
        }

        .luxury-nav-actions .luxury-btn-primary:hover i {
            color: white !important;
        }

        .luxury-nav-actions .luxury-btn-primary::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.6s;
        }

        .luxury-nav-actions .luxury-btn-primary:hover::before {
            left: 100%;
        }

        /* Dropdown Menu Styling */
        .luxury-dropdown {
            background: linear-gradient(145deg, #ffffff 0%, #fafafa 100%);
            border: 1px solid rgba(212, 175, 55, 0.2);
            border-radius: 12px;
            box-shadow: 0 12px 48px rgba(0, 0, 0, 0.15), 0 4px 16px rgba(212, 175, 55, 0.1);
            padding: 0.5rem 0;
            margin-top: 0.5rem;
        }

        .luxury-dropdown .dropdown-item {
            padding: 0.75rem 1.5rem;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.875rem;
            color: #2c2c2c;
            transition: all 0.3s ease;
            border: none;
            background: transparent;
        }

        .luxury-dropdown .dropdown-item:hover {
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.1) 0%, rgba(244, 208, 63, 0.05) 100%);
            color: #d4af37;
            transform: translateX(4px);
        }

        .luxury-dropdown .dropdown-item i {
            color: #d4af37;
            width: 20px;
        }

        .luxury-dropdown .dropdown-divider {
            border-color: rgba(212, 175, 55, 0.2);
            margin: 0.5rem 0;
        }

        /* Mobile Responsive */
        @media (max-width: 991.98px) {
            .luxury-nav-actions .luxury-btn-primary {
                margin: 0.5rem 0;
                justify-content: center;
            }
        }

        /* Premium Glowing Effects for Hero Stats */
        .hero-stats .stat-number {
            position: relative;
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-shadow: 0 0 20px rgba(212, 175, 55, 0.6),
                         0 0 40px rgba(212, 175, 55, 0.4),
                         0 0 60px rgba(212, 175, 55, 0.3);
            filter: drop-shadow(0 0 10px rgba(212, 175, 55, 0.5));
            animation: luxuryGlow 3s ease-in-out infinite alternate;
        }

        .hero-stats .stat-label {
            color: rgba(255, 255, 255, 0.9);
            text-shadow: 0 0 15px rgba(212, 175, 55, 0.4),
                         0 0 30px rgba(212, 175, 55, 0.2);
            animation: labelGlow 3s ease-in-out infinite alternate;
        }

        /* Glowing Animation Keyframes */
        @keyframes luxuryGlow {
            0% {
                text-shadow: 0 0 20px rgba(212, 175, 55, 0.6),
                             0 0 40px rgba(212, 175, 55, 0.4),
                             0 0 60px rgba(212, 175, 55, 0.3);
                filter: drop-shadow(0 0 10px rgba(212, 175, 55, 0.5));
            }
            50% {
                text-shadow: 0 0 30px rgba(212, 175, 55, 0.8),
                             0 0 60px rgba(212, 175, 55, 0.6),
                             0 0 90px rgba(212, 175, 55, 0.4);
                filter: drop-shadow(0 0 20px rgba(212, 175, 55, 0.7));
            }
            100% {
                text-shadow: 0 0 25px rgba(212, 175, 55, 0.7),
                             0 0 50px rgba(212, 175, 55, 0.5),
                             0 0 75px rgba(212, 175, 55, 0.35);
                filter: drop-shadow(0 0 15px rgba(212, 175, 55, 0.6));
            }
        }

        @keyframes labelGlow {
            0% {
                text-shadow: 0 0 15px rgba(212, 175, 55, 0.4),
                             0 0 30px rgba(212, 175, 55, 0.2);
            }
            50% {
                text-shadow: 0 0 20px rgba(212, 175, 55, 0.6),
                             0 0 40px rgba(212, 175, 55, 0.3);
            }
            100% {
                text-shadow: 0 0 18px rgba(212, 175, 55, 0.5),
                             0 0 35px rgba(212, 175, 55, 0.25);
            }
        }

        /* Enhanced Hover Effects for Stats */
        .hero-stats .stat-item:hover .stat-number {
            animation-duration: 1.5s;
            text-shadow: 0 0 35px rgba(212, 175, 55, 0.9),
                         0 0 70px rgba(212, 175, 55, 0.7),
                         0 0 105px rgba(212, 175, 55, 0.5);
            filter: drop-shadow(0 0 25px rgba(212, 175, 55, 0.8));
            transform: scale(1.05);
            transition: all 0.3s ease;
        }

        .hero-stats .stat-item:hover .stat-label {
            animation-duration: 1.5s;
            text-shadow: 0 0 25px rgba(212, 175, 55, 0.7),
                         0 0 50px rgba(212, 175, 55, 0.4);
            color: rgba(255, 255, 255, 1);
            transform: scale(1.02);
            transition: all 0.3s ease;
        }

        /* Pulsing Effect for Extra Luxury */
        .hero-stats .stat-item {
            position: relative;
            transition: all 0.3s ease;
        }

        .hero-stats .stat-item::before {
            content: '';
            position: absolute;
            top: -10px;
            left: -10px;
            right: -10px;
            bottom: -10px;
            background: radial-gradient(circle, rgba(212, 175, 55, 0.1) 0%, transparent 70%);
            border-radius: 50%;
            opacity: 0;
            animation: pulseGlow 4s ease-in-out infinite;
        }

        @keyframes pulseGlow {
            0%, 100% {
                opacity: 0;
                transform: scale(0.8);
            }
            50% {
                opacity: 1;
                transform: scale(1.2);
            }
        }

        /* Mobile Responsive for Glowing Effects */
        @media (max-width: 768px) {
            .hero-stats .stat-number {
                text-shadow: 0 0 15px rgba(212, 175, 55, 0.5),
                             0 0 30px rgba(212, 175, 55, 0.3),
                             0 0 45px rgba(212, 175, 55, 0.2);
                filter: drop-shadow(0 0 8px rgba(212, 175, 55, 0.4));
            }

            .hero-stats .stat-label {
                text-shadow: 0 0 10px rgba(212, 175, 55, 0.3),
                             0 0 20px rgba(212, 175, 55, 0.15);
            }
        }
    </style>

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="Evita Hotel - Luxury Redefined in Ghana">
    <meta property="og:description" content="Experience unparalleled luxury at Evita Hotel. Premium accommodations and exceptional service.">
    <meta property="og:image" content="<?php echo SITE_URL; ?>/assets/images/og-image.jpg">
    <meta property="og:url" content="<?php echo SITE_URL; ?>">
</head>
<body class="luxury-experience">
    <!-- Premium Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top luxury-nav" id="mainNavbar">
        <div class="container">
            <a class="navbar-brand luxury-brand" href="index.php">
                <div class="brand-container">
                    <div class="brand-icon">
                        <i class="fas fa-crown"></i>
                    </div>
                    <div class="brand-text">
                        <span class="brand-name">EVITA</span>
                        <span class="brand-tagline">HOTEL</span>
                    </div>
                </div>
            </a>

            <button class="navbar-toggler luxury-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav mx-auto luxury-nav-links">
                    <li class="nav-item">
                        <a class="nav-link" href="#home">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#accommodations">Accommodations</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#experiences">Experiences</a>
                    </li>
                </ul>

                <ul class="navbar-nav luxury-nav-actions">
                    <?php if (isLoggedIn()): ?>
                        <li class="nav-item dropdown">
                            <a class="luxury-btn-primary dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown">
                                <i class="fas fa-user me-2"></i><?php echo htmlspecialchars(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')); ?>
                            </a>
                            <ul class="dropdown-menu luxury-dropdown">
                                <?php if (isAdmin()): ?>
                                    <li><a class="dropdown-item" href="admin/dashboard.php">
                                        <i class="fas fa-tachometer-alt me-3"></i>Dashboard
                                    </a></li>
                                <?php else: ?>
                                    <li><a class="dropdown-item" href="dashboard.php">
                                        <i class="fas fa-tachometer-alt me-3"></i>Dashboard
                                    </a></li>
                                    <li><a class="dropdown-item" href="user/profile.php">
                                        <i class="fas fa-user me-3"></i>My Profile
                                    </a></li>
                                    <li><a class="dropdown-item" href="user/bookings.php">
                                        <i class="fas fa-calendar me-3"></i>My Reservations
                                    </a></li>
                                <?php endif; ?>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="auth/logout.php">
                                    <i class="fas fa-sign-out-alt me-3"></i>Sign Out
                                </a></li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item">
                            <a class="luxury-signin-btn" href="auth/login.php">
                                <i class="fas fa-user-circle me-2"></i>
                                <span>Sign In</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="luxury-join-btn" href="auth/register.php">
                                <i class="fas fa-crown me-2"></i>
                                <span>Join Evita</span>
                                <i class="fas fa-arrow-right ms-2"></i>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section id="home" class="hero-section luxury-hero">
        <div class="hero-background">
            <div class="hero-video-container">
                <video autoplay muted loop class="hero-video">
                    <source src="assets/videos/luxury-hotel.mp4" type="video/mp4">
                </video>
                <div class="hero-video-overlay"></div>
            </div>
            <div class="hero-particles" id="particles-js"></div>
        </div>

        <div class="hero-content">
            <div class="container">
                <div class="hero-text" data-aos="fade-up" data-aos-duration="1000">
                    <h1 class="display-3 fw-bold text-white mb-4">Welcome to Evita Hotel</h1>
                    <p class="hero-subtitle" data-aos="fade-up" data-aos-delay="200">
                        Immerse yourself in an extraordinary experience where Ghanaian hospitality meets world-class sophistication
                    </p>
                </div>

                <div class="hero-stats" data-aos="fade-up" data-aos-delay="400">
                    <div class="row g-4">
                        <div class="col-md-4">
                            <div class="stat-item">
                                <div class="stat-number">5★</div>
                                <div class="stat-label">Luxury Rating</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-item">
                                <div class="stat-number">150+</div>
                                <div class="stat-label">Premium Suites</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stat-item">
                                <div class="stat-number">24/7</div>
                                <div class="stat-label">Concierge</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Luxury Accommodations Section -->
    <section id="accommodations" class="luxury-accommodations index-accommodations">
        <div class="container">
            <div class="section-header" data-aos="fade-up">
                <div class="section-badge">
                    <span>Accommodations</span>
                </div>
                <h2 class="section-title">Exquisite Suites & Rooms</h2>
                <p class="section-subtitle">
                    Each accommodation is a masterpiece of design, comfort, and luxury,
                    crafted to exceed the expectations of the most discerning guests.
                </p>
            </div>

            <div class="accommodations-grid">
                <?php if ($featured_rooms): ?>
                    <?php foreach ($featured_rooms as $index => $room): ?>
                        <div class="accommodation-card luxury-card" data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                            <div class="card-image-container">
                                <div class="card-image">
                                    <?php
                                    // Professional image handling with fallbacks
                                    $image_url = $room['primary_image'];
                                    $fallback_images = [
                                        'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center',
                                        'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?w=800&h=600&fit=crop&crop=center',
                                        'https://images.unsplash.com/photo-1590490360182-c33d57733427?w=800&h=600&fit=crop&crop=center',
                                        'assets/images/default-room.jpg',
                                        'https://via.placeholder.com/800x600/f8f9fa/6c757d?text=Luxury+Suite'
                                    ];

                                    if (empty($image_url)) {
                                        // Use different fallback images for different room categories
                                        $category_index = ($room['category_id'] - 1) % count($fallback_images);
                                        $image_url = $fallback_images[$category_index];
                                    }
                                    ?>
                                    <img src="<?php echo htmlspecialchars($image_url); ?>"
                                         alt="<?php echo htmlspecialchars($room['category_name'] . ' - Luxury Accommodation'); ?>"
                                         class="card-img"
                                         loading="lazy"
                                         onerror="this.onerror=null; this.src='<?php echo $fallback_images[0]; ?>';">
                                </div>
                            </div>

                            <div class="card-content">
                                <div class="card-header">
                                    <h3 class="card-title"><?php echo htmlspecialchars($room['category_name']); ?></h3>
                                    <div class="card-rating">
                                        <div class="stars">
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                        </div>
                                        <span class="rating-text">5.0</span>
                                    </div>
                                </div>

                                <p class="card-description">
                                    <?php echo htmlspecialchars(substr($room['description'], 0, 120)) . '...'; ?>
                                </p>

                                <div class="card-features">
                                    <div class="feature-item">
                                        <i class="fas fa-users"></i>
                                        <span>Up to <?php echo $room['max_occupancy']; ?> guests</span>
                                    </div>
                                    <div class="feature-item">
                                        <i class="fas fa-wifi"></i>
                                        <span>Complimentary WiFi</span>
                                    </div>
                                    <div class="feature-item">
                                        <i class="fas fa-concierge-bell"></i>
                                        <span>24/7 Concierge</span>
                                    </div>
                                </div>

                                <div class="card-footer">
                                    <div class="pricing">
                                        <span class="price-label">Starting from</span>
                                        <span class="price-amount"><?php echo formatCurrency($room['base_price']); ?></span>
                                        <span class="price-period">per night</span>
                                    </div>
                                    <a href="search.php?room_category=<?php echo $room['category_id']; ?>"
                                       class="book-now-btn">
                                        <span>Reserve Now</span>
                                        <i class="fas fa-arrow-right"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-rooms-message" data-aos="fade-up">
                        <div class="message-icon">
                            <i class="fas fa-bed"></i>
                        </div>
                        <h3>Accommodations Coming Soon</h3>
                        <p>Our luxury suites are being prepared for your arrival. Please check back soon.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="section-cta" data-aos="fade-up" data-aos-delay="400">
                <a href="search.php" class="luxury-btn-outline">
                    <span>View All Accommodations</span>
                    <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
    </section>

    <!-- Luxury Experiences Section -->
    <section id="experiences" class="luxury-experiences">
        <div class="experiences-background">
            <div class="background-image"></div>
            <div class="background-overlay"></div>
        </div>

        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6" data-aos="fade-right">
                    <div class="experiences-content">
                        <div class="section-badge light">
                            <span>Experiences</span>
                        </div>
                        <h2 class="section-title light">Curated Luxury Experiences</h2>
                        <p class="section-subtitle light">
                            Immerse yourself in bespoke experiences designed to create lasting memories.
                            From private dining to cultural excursions, every moment is crafted with care.
                        </p>

                        <div class="experience-highlights">
                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-utensils"></i>
                                </div>
                                <div class="highlight-content">
                                    <h4>Michelin-Star Dining</h4>
                                    <p>Savor culinary masterpieces crafted by world-renowned chefs</p>
                                </div>
                            </div>

                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-spa"></i>
                                </div>
                                <div class="highlight-content">
                                    <h4>Rejuvenating Spa</h4>
                                    <p>Indulge in therapeutic treatments inspired by ancient traditions</p>
                                </div>
                            </div>

                            <div class="highlight-item">
                                <div class="highlight-icon">
                                    <i class="fas fa-map-marked-alt"></i>
                                </div>
                                <div class="highlight-content">
                                    <h4>Cultural Immersion</h4>
                                    <p>Discover Ghana's rich heritage through exclusive guided experiences</p>
                                </div>
                            </div>
                        </div>

                        <a href="#" class="luxury-btn-gold">
                            <span>Explore Experiences</span>
                            <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                </div>

                <div class="col-lg-6" data-aos="fade-left">
                    <div class="experiences-gallery">
                        <div class="gallery-grid">
                            <div class="gallery-item large">
                                <img src="https://images.unsplash.com/photo-1414235077428-338989a2e8c0?w=800&h=600&fit=crop&crop=center"
                                     alt="Luxury Fine Dining Experience"
                                     loading="lazy"
                                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1551218808-94e220e084d2?w=800&h=600&fit=crop&crop=center';">
                                <div class="gallery-overlay">
                                    <span class="gallery-label">Fine Dining</span>
                                </div>
                            </div>
                            <div class="gallery-item">
                                <img src="https://images.unsplash.com/photo-1540555700478-4be289fbecef?w=800&h=600&fit=crop&crop=center"
                                     alt="Luxury Spa Treatment"
                                     loading="lazy"
                                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1571019613454-1cb2f99b2d8b?w=800&h=600&fit=crop&crop=center';">
                                <div class="gallery-overlay">
                                    <span class="gallery-label">Wellness</span>
                                </div>
                            </div>
                            <div class="gallery-item">
                                <img src="https://images.unsplash.com/photo-1539650116574-75c0c6d73f6e?w=800&h=600&fit=crop&crop=center"
                                     alt="Cultural Tour Experience"
                                     loading="lazy"
                                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1578662996442-48f60103fc96?w=800&h=600&fit=crop&crop=center';">
                                <div class="gallery-overlay">
                                    <span class="gallery-label">Culture</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="luxury-testimonials">
        <div class="container">
            <div class="section-header" data-aos="fade-up">
                <div class="section-badge">
                    <span>Testimonials</span>
                </div>
                <h2 class="section-title">Voices of Excellence</h2>
                <p class="section-subtitle">
                    Discover what our distinguished guests say about their extraordinary experiences at Evita Hotel.
                </p>
            </div>

            <div class="testimonials-grid">
                <?php if ($recent_reviews): ?>
                    <?php foreach (array_slice($recent_reviews, 0, 3) as $index => $review): ?>
                        <div class="testimonial-card" data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                            <div class="testimonial-content">
                                <div class="quote-icon">
                                    <i class="fas fa-quote-left"></i>
                                </div>
                                <h4 class="testimonial-title"><?php echo htmlspecialchars($review['review_title']); ?></h4>
                                <p class="testimonial-text"><?php echo htmlspecialchars($review['review_text']); ?></p>
                                <div class="testimonial-rating">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <i class="fas fa-star <?php echo $i <= $review['rating'] ? 'active' : ''; ?>"></i>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="testimonial-author">
                                <div class="author-avatar">
                                    <span><?php echo strtoupper(substr($review['first_name'], 0, 1)); ?></span>
                                </div>
                                <div class="author-info">
                                    <h5 class="author-name"><?php echo htmlspecialchars($review['first_name'] . ' ' . $review['last_name']); ?></h5>
                                    <p class="author-date">Stayed <?php echo date('F Y', strtotime($review['check_out_date'])); ?></p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="testimonial-placeholder">
                        <p>Guest testimonials will appear here as we welcome our first visitors.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Luxury Footer -->
    <footer class="luxury-footer">
        <div class="footer-main">
            <div class="container">
                <div class="row">
                    <div class="col-lg-4 col-md-6 mb-4">
                        <div class="footer-brand">
                            <div class="brand-container">
                                <div class="brand-icon">
                                    <i class="fas fa-crown"></i>
                                </div>
                                <div class="brand-text">
                                    <span class="brand-name">EVITA</span>
                                    <span class="brand-tagline">HOTEL</span>
                                </div>
                            </div>
                            <p class="footer-description">
                                Experience unparalleled hospitality and sophistication in the heart of Ghana.
                            </p>
                            <div class="footer-social">
                                <a href="#" class="social-link">
                                    <i class="fab fa-facebook-f"></i>
                                </a>
                                <a href="#" class="social-link">
                                    <i class="fab fa-instagram"></i>
                                </a>
                                <a href="#" class="social-link">
                                    <i class="fab fa-twitter"></i>
                                </a>
                                <a href="#" class="social-link">
                                    <i class="fab fa-linkedin-in"></i>
                                </a>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-2 col-md-6 mb-4">
                        <h5 class="footer-title">Accommodations</h5>
                        <ul class="footer-links">
                            <li><a href="#">Luxury Suites</a></li>
                            <li><a href="#">Executive Rooms</a></li>
                            <li><a href="#">Presidential Suite</a></li>
                            <li><a href="#">Penthouse</a></li>
                        </ul>
                    </div>

                    <div class="col-lg-2 col-md-6 mb-4">
                        <h5 class="footer-title">Experiences</h5>
                        <ul class="footer-links">
                            <li><a href="#">Fine Dining</a></li>
                            <li><a href="#">Spa & Wellness</a></li>
                            <li><a href="#">Cultural Tours</a></li>
                            <li><a href="#">Business Center</a></li>
                        </ul>
                    </div>

                    <div class="col-lg-2 col-md-6 mb-4">
                        <h5 class="footer-title">Services</h5>
                        <ul class="footer-links">
                            <li><a href="#">Concierge</a></li>
                            <li><a href="#">Room Service</a></li>
                            <li><a href="#">Transportation</a></li>
                            <li><a href="#">Events</a></li>
                        </ul>
                    </div>

                    <div class="col-lg-2 col-md-6 mb-4">
                        <h5 class="footer-title">Contact</h5>
                        <div class="footer-contact">
                            <div class="contact-item">
                                <i class="fas fa-map-marker-alt"></i>
                                <span>Liberation Road<br>Accra, Ghana</span>
                            </div>
                            <div class="contact-item">
                                <i class="fas fa-phone"></i>
                                <span>+233 302 123 456</span>
                            </div>
                            <div class="contact-item">
                                <i class="fas fa-envelope"></i>
                                <span>reservations@evitahotel.com</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="footer-bottom">
            <div class="container">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <p class="copyright">
                            &copy; <?php echo date('Y'); ?> Evita Hotel. All rights reserved.
                        </p>
                    </div>
                    <div class="col-md-6">
                        <div class="footer-legal">
                            <a href="#">Privacy Policy</a>
                            <a href="#">Terms of Service</a>
                            <a href="#">Cookie Policy</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scripts -->
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <!-- Particles.js -->
    <script src="https://cdn.jsdelivr.net/npm/particles.js@2.0.0/particles.min.js"></script>
    <!-- Custom JS -->
    <script src="assets/js/main.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 1000,
            easing: 'ease-out-cubic',
            once: true,
            offset: 100
        });

        // Initialize Particles
        if (document.getElementById('particles-js')) {
            particlesJS('particles-js', {
                particles: {
                    number: { value: 50, density: { enable: true, value_area: 800 } },
                    color: { value: '#D4AF37' },
                    shape: { type: 'circle' },
                    opacity: { value: 0.3, random: true },
                    size: { value: 3, random: true },
                    line_linked: { enable: true, distance: 150, color: '#D4AF37', opacity: 0.2, width: 1 },
                    move: { enable: true, speed: 2, direction: 'none', random: false, straight: false, out_mode: 'out', bounce: false }
                },
                interactivity: {
                    detect_on: 'canvas',
                    events: { onhover: { enable: true, mode: 'repulse' }, onclick: { enable: true, mode: 'push' }, resize: true },
                    modes: { grab: { distance: 400, line_linked: { opacity: 1 } }, bubble: { distance: 400, size: 40, duration: 2, opacity: 8, speed: 3 }, repulse: { distance: 200, duration: 0.4 }, push: { particles_nb: 4 }, remove: { particles_nb: 2 } }
                },
                retina_detect: true
            });
        }

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('mainNavbar');
            if (window.scrollY > 100) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // Guest counter functionality
        document.querySelectorAll('.counter-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const action = this.dataset.action;
                const target = this.dataset.target;
                const counter = document.getElementById(target + 'Count');
                const input = document.getElementById(target + 'Input');
                const guestDisplay = document.querySelector('.guest-count');

                let currentValue = parseInt(counter.textContent);

                if (action === 'increase') {
                    currentValue++;
                } else if (action === 'decrease' && currentValue > 0) {
                    currentValue--;
                }

                counter.textContent = currentValue;
                input.value = currentValue;

                // Update display
                const adults = parseInt(document.getElementById('adultsCount').textContent);
                const children = parseInt(document.getElementById('childrenCount').textContent);

                let displayText = adults + ' Adult' + (adults !== 1 ? 's' : '');
                if (children > 0) {
                    displayText += ', ' + children + ' Child' + (children !== 1 ? 'ren' : '');
                }

                guestDisplay.textContent = displayText;
            });
        });

        // Smooth scrolling for navigation links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                const target = document.querySelector(this.getAttribute('href'));
                if (target) {
                    target.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }
            });
        });

        // Ripple effect for buttons
        document.querySelectorAll('.luxury-search-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                const ripple = document.createElement('span');
                const rect = this.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                const x = e.clientX - rect.left - size / 2;
                const y = e.clientY - rect.top - size / 2;

                ripple.style.width = ripple.style.height = size + 'px';
                ripple.style.left = x + 'px';
                ripple.style.top = y + 'px';
                ripple.classList.add('btn-ripple');

                this.appendChild(ripple);

                setTimeout(() => {
                    ripple.remove();
                }, 600);
            });
        });
    </script>
</body>
</html>
