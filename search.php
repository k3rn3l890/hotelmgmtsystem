<?php
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'components/room-gallery.php';

$checkin = $_GET['checkin'] ?? '';
$checkout = $_GET['checkout'] ?? '';
$adults = $_GET['adults'] ?? 2;
$children = $_GET['children'] ?? 0;
$category = $_GET['category'] ?? '';

$error = '';
$available_rooms = [];
$debug_info = [];

if ($checkin && $checkout) {
    // Validate dates with proper time normalization
    $checkin_date = new DateTime($checkin);
    $checkout_date = new DateTime($checkout);
    $today = new DateTime();

    // Normalize all dates to midnight for accurate comparison
    $checkin_date->setTime(0, 0, 0);
    $checkout_date->setTime(0, 0, 0);
    $today->setTime(0, 0, 0);

    if ($checkin_date < $today) {
        $error = 'Check-in date cannot be in the past.';
    } elseif ($checkout_date <= $checkin_date) {
        $error = 'Check-out date must be after check-in date.';
    } else {
        // Calculate nights
        $nights = calculateNights($checkin, $checkout);
        
        // Find available rooms with simplified logic
        $total_guests = $adults + $children;

        // First, get all rooms that meet basic criteria
        $sql = "
            SELECT r.*, rc.category_name, rc.description, rc.base_price, rc.max_occupancy, rc.amenities,
                   (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as primary_image,
                   (rc.base_price * ?) as total_price
            FROM rooms r
            JOIN room_categories rc ON r.category_id = rc.category_id
            WHERE r.is_available = 1
            AND r.maintenance_status = 'available'
            AND rc.max_occupancy >= ?";

        $params = [$nights, $total_guests];

        // Add category filter if specified
        if (!empty($category)) {
            $sql .= " AND rc.category_id = ?";
            $params[] = $category;
        }

        $sql .= " ORDER BY rc.base_price ASC";

        $all_rooms = fetchAll($sql, $params);

        // Debug information
        $debug_info['total_rooms_found'] = count($all_rooms);
        $debug_info['search_params'] = [
            'checkin' => $checkin,
            'checkout' => $checkout,
            'nights' => $nights,
            'total_guests' => $total_guests
        ];
        $debug_info['date_validation'] = [
            'checkin_date' => $checkin_date->format('Y-m-d H:i:s'),
            'checkout_date' => $checkout_date->format('Y-m-d H:i:s'),
            'today' => $today->format('Y-m-d H:i:s'),
            'checkin_vs_today' => $checkin_date >= $today ? 'valid' : 'invalid',
            'checkout_vs_checkin' => $checkout_date > $checkin_date ? 'valid' : 'invalid'
        ];

        // Filter out rooms with booking conflicts
        $available_rooms = [];
        foreach ($all_rooms as $room) {
            // Check for booking conflicts
            $conflict_sql = "
                SELECT COUNT(*) as conflicts
                FROM bookings
                WHERE room_id = ?
                AND booking_status IN ('confirmed', 'checked_in', 'pending')
                AND (
                    (check_in_date <= ? AND check_out_date > ?) OR
                    (check_in_date < ? AND check_out_date >= ?) OR
                    (check_in_date >= ? AND check_out_date <= ?)
                )
            ";

            $conflicts = fetchOne($conflict_sql, [
                $room['room_id'],
                $checkin, $checkin,
                $checkout, $checkout,
                $checkin, $checkout
            ]);

            // If no conflicts, add to available rooms
            if ($conflicts['conflicts'] == 0) {
                $available_rooms[] = $room;
            }
        }
    }
} else {
    // If no search criteria provided, show all available rooms (with optional category filter)
    $sql = "
        SELECT r.*, rc.category_name, rc.description, rc.base_price, rc.max_occupancy, rc.amenities,
               (SELECT image_url FROM room_images ri WHERE ri.room_id = r.room_id AND ri.is_primary = 1 LIMIT 1) as primary_image,
               rc.base_price as total_price
        FROM rooms r
        JOIN room_categories rc ON r.category_id = rc.category_id
        WHERE r.is_available = 1
        AND r.maintenance_status = 'available'";

    $params = [];

    // Add category filter if specified
    if (!empty($category)) {
        $sql .= " AND rc.category_id = ?";
        $params[] = $category;
    }

    $sql .= " ORDER BY rc.base_price ASC";

    $available_rooms = fetchAll($sql, $params);
    $nights = 1; // Default to 1 night for display purposes
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Discover Your Perfect Stay - <?php echo SITE_NAME; ?></title>
    <meta name="description" content="Find and book your ideal luxury accommodation at Evita Hotel. Premium suites and rooms with world-class amenities.">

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

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
</head>
<body class="luxury-experience search-page">
    <?php include 'includes/user_header.php'; ?>

    <!-- Luxury Search Hero Section -->
    <section class="luxury-search-hero">
        <div class="hero-background-luxury">
            <div class="hero-pattern-overlay"></div>
            <div class="hero-gradient-overlay"></div>
        </div>
        <div class="hero-content-luxury">
            <div class="container">
                <div class="hero-text-luxury" data-aos="fade-up">
                    <h1 class="hero-title-luxury">Discover Luxury</h1>
                    <p class="hero-subtitle-luxury">Find your perfect accommodation at Evita Hotel</p>
                </div>
            </div>
        </div>
    </section>

    <div class="container luxury-search-container">
        <!-- Luxury Search Summary -->
        <div class="luxury-search-summary" data-aos="fade-up">
            <div class="summary-luxury-content">
                <div class="summary-luxury-main">
                    <div class="summary-luxury-header">
                        <h2 class="summary-luxury-title">Your Reservation Inquiry</h2>
                        <?php if ($checkin && $checkout): ?>
                            <div class="luxury-search-details">
                                <div class="luxury-detail-item">
                                    <div class="luxury-detail-icon">
                                        <i class="fas fa-calendar-alt"></i>
                                    </div>
                                    <div class="luxury-detail-content">
                                        <span class="luxury-detail-label">Stay Duration</span>
                                        <span class="luxury-detail-value">
                                            <?php
                                            $checkin_formatted = DateTime::createFromFormat('Y-m-d', $checkin);
                                            $checkout_formatted = DateTime::createFromFormat('Y-m-d', $checkout);
                                            echo $checkin_formatted->format('M j') . ' - ' . $checkout_formatted->format('M j, Y');
                                            ?>
                                            <span class="luxury-nights-count">(<?php echo $nights ?? 0; ?> nights)</span>
                                        </span>
                                    </div>
                                </div>
                                <div class="luxury-detail-item">
                                    <div class="luxury-detail-icon">
                                        <i class="fas fa-users"></i>
                                    </div>
                                    <div class="luxury-detail-content">
                                        <span class="luxury-detail-label">Guests</span>
                                        <span class="luxury-detail-value">
                                            <?php echo $adults; ?> adult<?php echo $adults > 1 ? 's' : ''; ?><?php echo $children > 0 ? ", $children child" . ($children > 1 ? 'ren' : '') : ''; ?>
                                        </span>
                                    </div>
                                </div>
                                <?php if (!empty($category)): ?>
                                    <?php
                                    // Get category name for display
                                    $category_info = fetchOne("SELECT category_name, base_price FROM room_categories WHERE category_id = ?", [$category]);
                                    if ($category_info):
                                    ?>
                                        <div class="detail-item">
                                            <div class="detail-icon">
                                                <i class="fas fa-bed"></i>
                                            </div>
                                            <div class="detail-content">
                                                <span class="detail-label">Room Type</span>
                                                <span class="detail-value">
                                                    <?php echo htmlspecialchars($category_info['category_name']); ?>
                                                    <span class="category-price">(from <?php echo formatCurrency($category_info['base_price']); ?>)</span>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($available_rooms): ?>
                        <div class="results-count">
                            <span class="count-number"><?php echo count($available_rooms); ?></span>
                            <span class="count-text">luxury accommodation<?php echo count($available_rooms) > 1 ? 's' : ''; ?> available</span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="luxury-summary-actions">
                    <button class="luxury-modify-search-btn" data-bs-toggle="modal" data-bs-target="#searchModal">
                        <i class="fas fa-edit"></i>
                        <span>Modify Search</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Error Message -->
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- Debug Information (for development) -->
        <?php if (isset($_GET['debug']) && (isAdmin() || $_GET['debug'] === 'true')): ?>
            <div class="alert alert-info">
                <h6>Debug Information:</h6>
                <ul class="mb-0">
                    <li>Search Parameters: <?php echo json_encode($debug_info['search_params'] ?? []); ?></li>
                    <li>Total Rooms Found: <?php echo $debug_info['total_rooms_found'] ?? 'N/A'; ?></li>
                    <li>Available Rooms: <?php echo count($available_rooms); ?></li>
                    <li>Has Search Criteria: <?php echo ($checkin && $checkout) ? 'Yes' : 'No'; ?></li>
                    <?php if (isset($debug_info['date_validation'])): ?>
                        <li>Date Validation: <?php echo json_encode($debug_info['date_validation']); ?></li>
                    <?php endif; ?>
                    <?php if ($error): ?>
                        <li><strong>Error:</strong> <?php echo $error; ?></li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Premium Room Results -->
        <?php if ($available_rooms): ?>
            <div class="luxury-results-section">
                <div class="luxury-results-header" data-aos="fade-up">
                    <h3 class="luxury-results-title">Available Accommodations</h3>
                    <div class="results-filters">
                        <div class="filter-group">
                            <label class="filter-label">Sort by:</label>
                            <select class="luxury-select" id="sortFilter">
                                <option value="price_low">Price: Low to High</option>
                                <option value="price_high">Price: High to Low</option>
                                <option value="rating">Guest Rating</option>
                                <option value="size">Room Size</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="luxury-rooms-grid">
                    <?php foreach ($available_rooms as $index => $room): ?>
                        <div class="luxury-room-card" data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                            <div class="room-card-image">
                                <?php
                                // Professional image handling with fallbacks
                                $image_url = $room['primary_image'];
                                $fallback_images = [
                                    'https://images.unsplash.com/photo-1611892440504-42a792e24d32?w=800&h=600&fit=crop&crop=center',
                                    'assets/images/default-room.jpg',
                                    'https://via.placeholder.com/800x600/f8f9fa/6c757d?text=Room+Image'
                                ];

                                if (empty($image_url)) {
                                    $image_url = $fallback_images[0];
                                }
                                ?>
                                <img src="<?php echo htmlspecialchars($image_url); ?>"
                                     alt="<?php echo htmlspecialchars($room['category_name'] . ' - Room ' . $room['room_number']); ?>"
                                     class="room-img"
                                     loading="lazy"
                                     onerror="this.onerror=null; this.src='<?php echo $fallback_images[1]; ?>';">
                            </div>

                            <div class="room-card-content">
                                <div class="room-header">
                                    <div class="room-title-section">
                                        <h4 class="room-title"><?php echo htmlspecialchars($room['category_name']); ?></h4>
                                        <p class="room-number">Room <?php echo htmlspecialchars($room['room_number']); ?></p>
                                    </div>
                                    <div class="room-rating">
                                        <div class="stars">
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                            <i class="fas fa-star"></i>
                                        </div>
                                        <span class="rating-score">5.0</span>
                                    </div>
                                </div>

                                <p class="room-description"><?php echo htmlspecialchars($room['description']); ?></p>

                                <!-- Premium Amenities Display -->
                                <?php
                                $amenities = json_decode($room['amenities'], true);
                                if ($amenities):
                                ?>
                                    <div class="room-amenities">
                                        <h6 class="amenities-title">Included Amenities</h6>
                                        <div class="amenities-grid">
                                            <?php foreach (array_slice($amenities, 0, 6) as $amenity): ?>
                                                <div class="amenity-item">
                                                    <i class="fas fa-check-circle"></i>
                                                    <span><?php echo htmlspecialchars($amenity); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                            <?php if (count($amenities) > 6): ?>
                                                <div class="amenity-item more">
                                                    <i class="fas fa-plus-circle"></i>
                                                    <span><?php echo count($amenities) - 6; ?> more amenities</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <div class="room-features">
                                    <div class="feature-item">
                                        <i class="fas fa-users"></i>
                                        <span>Up to <?php echo $room['max_occupancy']; ?> guests</span>
                                    </div>
                                    <?php if ($room['has_balcony']): ?>
                                        <div class="feature-item">
                                            <i class="fas fa-door-open"></i>
                                            <span>Private Balcony</span>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($room['has_sea_view']): ?>
                                        <div class="feature-item">
                                            <i class="fas fa-water"></i>
                                            <span>Ocean View</span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="room-card-footer">
                                    <div class="pricing-section">
                                        <div class="price-breakdown">
                                            <span class="price-label">Total for <?php echo $nights ?? 1; ?> night<?php echo ($nights ?? 1) > 1 ? 's' : ''; ?></span>
                                            <div class="price-main">
                                                <span class="total-price"><?php echo formatCurrency($room['total_price']); ?></span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="booking-actions">
                                        <?php if (isLoggedIn()): ?>
                                            <?php
                                            $booking_url = "booking_luxury.php?room_id=" . $room['room_id'] .
                                                          "&checkin=" . urlencode($checkin) .
                                                          "&checkout=" . urlencode($checkout) .
                                                          "&adults=" . $adults .
                                                          "&children=" . $children;
                                            if (!empty($category)) {
                                                $booking_url .= "&category=" . urlencode($category);
                                            }
                                            ?>
                                            <a href="<?php echo $booking_url; ?>" class="luxury-book-btn">
                                                <span class="btn-text">Reserve Now</span>
                                                <span class="btn-icon">
                                                    <i class="fas fa-arrow-right"></i>
                                                </span>
                                            </a>
                                        <?php else: ?>
                                            <a href="auth/login.php" class="luxury-book-btn">
                                                <span class="btn-text">Sign In to Book</span>
                                                <span class="btn-icon">
                                                    <i class="fas fa-sign-in-alt"></i>
                                                </span>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php elseif ($checkin && $checkout && !$error): ?>
            <div class="no-results-section" data-aos="fade-up">
                <div class="no-results-content">
                    <div class="no-results-icon">
                        <i class="fas fa-search"></i>
                    </div>
                    <h3 class="no-results-title">No Accommodations Available</h3>
                    <p class="no-results-text">
                        We couldn't find any available rooms for your selected dates.
                        Please try adjusting your search criteria or choose different dates.
                    </p>
                    <div class="no-results-actions">
                        <button class="luxury-btn-primary" data-bs-toggle="modal" data-bs-target="#searchModal">
                            <span>Modify Search</span>
                            <i class="fas fa-edit ms-2"></i>
                        </button>
                        <a href="index.php" class="luxury-btn-outline">
                            <span>Back to Home</span>
                            <i class="fas fa-home ms-2"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Show message when no search criteria and no rooms -->
            <div class="no-results-section" data-aos="fade-up">
                <div class="no-results-content">
                    <div class="no-results-icon">
                        <i class="fas fa-bed"></i>
                    </div>
                    <h3 class="no-results-title">Welcome to Evita Hotel</h3>
                    <p class="no-results-text">
                        Please use the search form above to find available accommodations for your desired dates.
                        Our luxury suites and rooms are waiting to provide you with an exceptional experience.
                    </p>
                    <div class="no-results-actions">
                        <button class="luxury-btn-primary" data-bs-toggle="modal" data-bs-target="#searchModal">
                            <span>Search Accommodations</span>
                            <i class="fas fa-search ms-2"></i>
                        </button>
                        <a href="index.php" class="luxury-btn-outline">
                            <span>Back to Home</span>
                            <i class="fas fa-home ms-2"></i>
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Premium Search Modal -->
    <div class="modal fade luxury-modal" id="searchModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered luxury-modal-dialog">
            <div class="modal-content luxury-modal-content">
                <div class="luxury-modal-header" style="padding: 1.5rem 2rem;">
                    <div class="modal-title-section">
                        <div class="modal-title-text">
                            <h4 class="luxury-modal-title" style="font-size: 1.25rem;">Modify Your Search</h4>
                        </div>
                    </div>
                    <button type="button" class="luxury-close-btn" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <div class="luxury-modal-body" style="padding: 1.5rem 2rem;">
                    <form action="search.php" method="GET" class="luxury-search-form">
                        <!-- Stay Dates & Guests - Combined Section -->
                        <div class="row g-3 mb-3">
                            <!-- Check-in -->
                            <div class="col-6">
                                <div class="luxury-form-group">
                                    <label class="luxury-form-label" style="font-size: 0.85rem; margin-bottom: 0.35rem;">Check-in</label>
                                    <div class="luxury-input-wrapper">
                                        <input type="date" class="luxury-form-control" name="checkin" id="checkinDate"
                                               value="<?php echo $checkin ?: date('Y-m-d'); ?>" required
                                               min="<?php echo date('Y-m-d'); ?>" style="padding: 0.75rem 1rem;">
                                    </div>
                                </div>
                            </div>
                            <!-- Check-out -->
                            <div class="col-6">
                                <div class="luxury-form-group">
                                    <label class="luxury-form-label" style="font-size: 0.85rem; margin-bottom: 0.35rem;">Check-out</label>
                                    <div class="luxury-input-wrapper">
                                        <input type="date" class="luxury-form-control" name="checkout" id="checkoutDate"
                                               value="<?php echo $checkout ?: date('Y-m-d', strtotime('+1 day')); ?>" required
                                               min="<?php echo $checkout ? max($checkout, date('Y-m-d', strtotime('+1 day'))) : date('Y-m-d', strtotime('+1 day')); ?>" style="padding: 0.75rem 1rem;">
                                    </div>
                                </div>
                            </div>
                            <!-- Adults -->
                            <div class="col-6">
                                <div class="luxury-form-group">
                                    <label class="luxury-form-label" style="font-size: 0.85rem; margin-bottom: 0.35rem;">Adults</label>
                                    <div class="luxury-select-wrapper">
                                        <select class="luxury-form-select" name="adults" style="padding: 0.75rem 1rem;">
                                            <option value="1" <?php echo $adults == 1 ? 'selected' : ''; ?>>1</option>
                                            <option value="2" <?php echo $adults == 2 ? 'selected' : ''; ?>>2</option>
                                            <option value="3" <?php echo $adults == 3 ? 'selected' : ''; ?>>3</option>
                                            <option value="4" <?php echo $adults == 4 ? 'selected' : ''; ?>>4</option>
                                        </select>
                                        <i class="fas fa-chevron-down select-icon" style="font-size: 0.85rem;"></i>
                                    </div>
                                </div>
                            </div>
                            <!-- Children -->
                            <div class="col-6">
                                <div class="luxury-form-group">
                                    <label class="luxury-form-label" style="font-size: 0.85rem; margin-bottom: 0.35rem;">Children</label>
                                    <div class="luxury-select-wrapper">
                                        <select class="luxury-form-select" name="children" style="padding: 0.75rem 1rem;">
                                            <option value="0" <?php echo $children == 0 ? 'selected' : ''; ?>>0</option>
                                            <option value="1" <?php echo $children == 1 ? 'selected' : ''; ?>>1</option>
                                            <option value="2" <?php echo $children == 2 ? 'selected' : ''; ?>>2</option>
                                            <option value="3" <?php echo $children == 3 ? 'selected' : ''; ?>>3</option>
                                        </select>
                                        <i class="fas fa-chevron-down select-icon" style="font-size: 0.85rem;"></i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Room Category -->
                        <div class="luxury-form-group mb-3">
                            <label class="luxury-form-label" style="font-size: 0.85rem; margin-bottom: 0.35rem;">
                                Room Category <span style="font-weight: 400; opacity: 0.6;">(Optional)</span>
                            </label>
                            <div class="luxury-select-wrapper">
                                <select class="luxury-form-select" name="category" id="categoryFilter" style="padding: 0.75rem 1rem;">
                                    <option value="">All Categories</option>
                                    <?php
                                    $categories_sql = "SELECT DISTINCT rc.category_id, rc.category_name, rc.base_price
                                                      FROM room_categories rc
                                                      JOIN rooms r ON rc.category_id = r.category_id
                                                      WHERE r.is_available = 1 AND r.maintenance_status = 'available'
                                                      ORDER BY rc.base_price ASC";
                                    $available_categories = fetchAll($categories_sql);
                                    $selected_category = $_GET['category'] ?? '';
                                    foreach ($available_categories as $cat):
                                        $selected = ($selected_category == $cat['category_id']) ? 'selected' : '';
                                        $price_display = formatCurrency($cat['base_price']);
                                    ?>
                                        <option value="<?php echo $cat['category_id']; ?>" <?php echo $selected; ?>>
                                            <?php echo htmlspecialchars($cat['category_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fas fa-chevron-down select-icon" style="font-size: 0.85rem;"></i>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="luxury-modal-actions" style="padding-top: 0.5rem; gap: 0.75rem;">
                            <button type="button" class="luxury-btn-secondary" data-bs-dismiss="modal" style="padding: 0.75rem 1.5rem; font-size: 0.9rem;">
                                Cancel
                            </button>
                            <button type="submit" class="luxury-btn-primary" style="padding: 0.75rem 1.5rem; font-size: 0.9rem;">
                                <i class="fas fa-search"></i>
                                Update Search
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- AOS Animation Library -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>

    <script>
        // Initialize AOS animations
        if (typeof AOS !== 'undefined') {
            AOS.init({
                duration: 800,
                easing: 'ease-out-cubic',
                once: true,
                offset: 100
            });
        }

        // Ensure page is visible even if CSS fails to load
        document.addEventListener('DOMContentLoaded', function() {
            // Check if CSS loaded properly
            const testElement = document.createElement('div');
            testElement.style.cssText = 'position: absolute; left: -9999px; top: -9999px;';
            testElement.className = 'luxury-experience';
            document.body.appendChild(testElement);

            const computedStyle = window.getComputedStyle(testElement);
            const hasCSS = computedStyle.background !== 'rgba(0, 0, 0, 0)' && computedStyle.background !== 'transparent';

            document.body.removeChild(testElement);

            if (!hasCSS) {
                // Apply basic fallback styles if CSS didn't load
                document.body.style.cssText = `
                    font-family: Arial, sans-serif;
                    margin: 0;
                    padding: 80px 20px 20px;
                    background: #f8f9fa;
                    color: #333;
                    line-height: 1.6;
                `;

                // Style the container
                const container = document.querySelector('.container');
                if (container) {
                    container.style.cssText = `
                        max-width: 1200px;
                        margin: 0 auto;
                        padding: 20px;
                    `;
                }

                // Style room cards
                const roomCards = document.querySelectorAll('.luxury-room-card');
                roomCards.forEach(card => {
                    card.style.cssText = `
                        border: 1px solid #ddd;
                        border-radius: 8px;
                        margin-bottom: 20px;
                        padding: 20px;
                        background: white;
                        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
                    `;
                });

                // Style buttons
                const buttons = document.querySelectorAll('.luxury-book-btn, .luxury-btn-primary');
                buttons.forEach(btn => {
                    btn.style.cssText = `
                        background: #D4AF37;
                        color: #000;
                        padding: 12px 24px;
                        border: none;
                        border-radius: 4px;
                        text-decoration: none;
                        display: inline-block;
                        font-weight: bold;
                        cursor: pointer;
                    `;
                });

                console.warn('CSS failed to load, applied fallback styles');
            }

            // Debug information
            console.log('Search page loaded');
            console.log('Available rooms:', <?php echo count($available_rooms); ?>);
            console.log('Search parameters:', <?php echo json_encode(['checkin' => $checkin, 'checkout' => $checkout, 'adults' => $adults, 'children' => $children]); ?>);
        });

        // Professional Date Validation System
        function initializeDateValidation() {
            const checkinInput = document.getElementById('checkinDate');
            const checkoutInput = document.getElementById('checkoutDate');
            const today = new Date().toISOString().split('T')[0];

            if (!checkinInput || !checkoutInput) return;

            // Set initial minimum dates
            checkinInput.min = today;

            // Function to update checkout minimum date
            function updateCheckoutMinDate() {
                const checkinValue = checkinInput.value;
                if (checkinValue) {
                    // Set checkout minimum to the day after check-in
                    const checkinDate = new Date(checkinValue);
                    checkinDate.setDate(checkinDate.getDate() + 1);
                    const minCheckoutDate = checkinDate.toISOString().split('T')[0];
                    checkoutInput.min = minCheckoutDate;

                    // If current checkout is before the new minimum, update it
                    if (checkoutInput.value && checkoutInput.value <= checkinValue) {
                        checkoutInput.value = minCheckoutDate;
                    }
                } else {
                    // If no check-in selected, set checkout minimum to tomorrow
                    const tomorrow = new Date();
                    tomorrow.setDate(tomorrow.getDate() + 1);
                    checkoutInput.min = tomorrow.toISOString().split('T')[0];
                }
            }

            // Function to validate date selection
            function validateDates() {
                const checkinValue = checkinInput.value;
                const checkoutValue = checkoutInput.value;

                // Validate check-in is not in the past
                if (checkinValue && checkinValue < today) {
                    checkinInput.value = today;
                    showDateError('Check-in date cannot be in the past');
                    return false;
                }

                // Validate checkout is after check-in
                if (checkinValue && checkoutValue && checkoutValue <= checkinValue) {
                    const checkinDate = new Date(checkinValue);
                    checkinDate.setDate(checkinDate.getDate() + 1);
                    checkoutInput.value = checkinDate.toISOString().split('T')[0];
                    showDateError('Check-out must be at least one day after check-in');
                    return false;
                }

                return true;
            }

            // Function to show date validation errors
            function showDateError(message) {
                // Remove existing error messages
                const existingError = document.querySelector('.date-error-message');
                if (existingError) {
                    existingError.remove();
                }

                // Create and show new error message
                const errorDiv = document.createElement('div');
                errorDiv.className = 'alert alert-warning date-error-message mt-2';
                errorDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i>${message}`;

                const modalBody = document.querySelector('#searchModal .modal-body');
                if (modalBody) {
                    modalBody.appendChild(errorDiv);

                    // Auto-remove error after 3 seconds
                    setTimeout(() => {
                        if (errorDiv.parentNode) {
                            errorDiv.remove();
                        }
                    }, 3000);
                }
            }

            // Event listeners
            checkinInput.addEventListener('change', function() {
                updateCheckoutMinDate();
                validateDates();
            });

            checkoutInput.addEventListener('change', function() {
                validateDates();
            });

            // Initialize on page load
            updateCheckoutMinDate();

            // Form submission validation
            const searchForm = checkinInput.closest('form');
            if (searchForm) {
                searchForm.addEventListener('submit', function(e) {
                    if (!validateDates()) {
                        e.preventDefault();
                        return false;
                    }
                });
            }
        }

        // Initialize date validation when modal is shown
        document.addEventListener('DOMContentLoaded', function() {
            const searchModal = document.getElementById('searchModal');
            if (searchModal) {
                searchModal.addEventListener('shown.bs.modal', function() {
                    initializeDateValidation();
                });

                // Also initialize immediately if modal elements exist
                initializeDateValidation();
            }

        });

        // Professional Room Sorting System
        function initializeRoomSorting() {
            const sortFilter = document.getElementById('sortFilter');
            const roomsGrid = document.querySelector('.luxury-rooms-grid');

            if (!sortFilter || !roomsGrid) return;

            // Get all room cards
            function getRoomCards() {
                return Array.from(roomsGrid.querySelectorAll('.luxury-room-card'));
            }

            // Extract numeric value from price text
            function extractPrice(priceText) {
                const match = priceText.match(/[\d,]+\.?\d*/);
                return match ? parseFloat(match[0].replace(/,/g, '')) : 0;
            }

            // Extract room size from category name (basic estimation)
            function estimateRoomSize(categoryName) {
                const category = categoryName.toLowerCase();
                if (category.includes('presidential')) return 5;
                if (category.includes('executive') || category.includes('suite')) return 4;
                if (category.includes('deluxe')) return 3;
                if (category.includes('premium')) return 2;
                return 1; // Standard
            }

            // Sort rooms based on selected criteria
            function sortRooms(criteria) {
                const roomCards = getRoomCards();

                roomCards.sort((a, b) => {
                    switch (criteria) {
                        case 'price_low':
                            const priceA = extractPrice(a.querySelector('.total-price').textContent);
                            const priceB = extractPrice(b.querySelector('.total-price').textContent);
                            return priceA - priceB;

                        case 'price_high':
                            const priceA2 = extractPrice(a.querySelector('.total-price').textContent);
                            const priceB2 = extractPrice(b.querySelector('.total-price').textContent);
                            return priceB2 - priceA2;

                        case 'rating':
                            // Since all rooms have 5.0 rating, sort by category prestige
                            const categoryA = a.querySelector('.room-title').textContent;
                            const categoryB = b.querySelector('.room-title').textContent;
                            const sizeA = estimateRoomSize(categoryA);
                            const sizeB = estimateRoomSize(categoryB);
                            return sizeB - sizeA;

                        case 'size':
                            const categoryA2 = a.querySelector('.room-title').textContent;
                            const categoryB2 = b.querySelector('.room-title').textContent;
                            const sizeA2 = estimateRoomSize(categoryA2);
                            const sizeB2 = estimateRoomSize(categoryB2);
                            return sizeB2 - sizeA2;

                        default:
                            return 0;
                    }
                });

                // Clear the grid and re-append sorted cards
                roomsGrid.innerHTML = '';
                roomCards.forEach((card, index) => {
                    // Update AOS delay for smooth animation
                    card.setAttribute('data-aos-delay', index * 100);
                    roomsGrid.appendChild(card);
                });

                // Reinitialize AOS for new order
                if (typeof AOS !== 'undefined') {
                    AOS.refresh();
                }

                // Add visual feedback
                showSortFeedback(criteria);
            }

            // Show sorting feedback to user
            function showSortFeedback(criteria) {
                const feedbackMessages = {
                    'price_low': 'Sorted by Price: Low to High',
                    'price_high': 'Sorted by Price: High to Low',
                    'rating': 'Sorted by Guest Rating',
                    'size': 'Sorted by Room Size'
                };

                // Remove existing feedback
                const existingFeedback = document.querySelector('.sort-feedback');
                if (existingFeedback) {
                    existingFeedback.remove();
                }

                // Create feedback element
                const feedback = document.createElement('div');
                feedback.className = 'sort-feedback alert alert-success';
                feedback.style.cssText = `
                    position: fixed;
                    top: 100px;
                    right: 20px;
                    z-index: 1050;
                    padding: 8px 16px;
                    border-radius: 6px;
                    font-size: 0.875rem;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                    animation: slideInRight 0.3s ease;
                `;
                feedback.innerHTML = `<i class="fas fa-check-circle me-2"></i>${feedbackMessages[criteria]}`;

                document.body.appendChild(feedback);

                // Auto-remove after 2 seconds
                setTimeout(() => {
                    if (feedback.parentNode) {
                        feedback.style.animation = 'slideOutRight 0.3s ease';
                        setTimeout(() => feedback.remove(), 300);
                    }
                }, 2000);
            }

            // Event listener for sort dropdown
            sortFilter.addEventListener('change', function() {
                const selectedCriteria = this.value;
                sortRooms(selectedCriteria);

                // Store user preference
                localStorage.setItem('roomSortPreference', selectedCriteria);
            });

            // Load user's previous sort preference
            const savedPreference = localStorage.getItem('roomSortPreference');
            if (savedPreference && sortFilter.querySelector(`option[value="${savedPreference}"]`)) {
                sortFilter.value = savedPreference;
                // Apply saved sorting after a brief delay to ensure DOM is ready
                setTimeout(() => sortRooms(savedPreference), 100);
            }
        }

        // Professional Room Sorting System
        function initializeRoomSorting() {
            const sortFilter = document.getElementById('sortFilter');
            const roomsGrid = document.querySelector('.luxury-rooms-grid');

            if (!sortFilter || !roomsGrid) return;

            // Get all room cards
            function getRoomCards() {
                return Array.from(roomsGrid.querySelectorAll('.luxury-room-card'));
            }

            // Extract numeric value from price text
            function extractPrice(priceText) {
                const match = priceText.match(/[\d,]+\.?\d*/);
                return match ? parseFloat(match[0].replace(/,/g, '')) : 0;
            }

            // Extract room size from category name
            function estimateRoomSize(categoryName) {
                const category = categoryName.toLowerCase();
                if (category.includes('presidential')) return 5;
                if (category.includes('executive') || category.includes('suite')) return 4;
                if (category.includes('deluxe')) return 3;
                if (category.includes('premium')) return 2;
                return 1; // Standard
            }

            // Sort rooms based on selected criteria
            function sortRooms(criteria) {
                const roomCards = getRoomCards();

                roomCards.sort((a, b) => {
                    switch (criteria) {
                        case 'price_low':
                            const priceA = extractPrice(a.querySelector('.total-price').textContent);
                            const priceB = extractPrice(b.querySelector('.total-price').textContent);
                            return priceA - priceB;

                        case 'price_high':
                            const priceA2 = extractPrice(a.querySelector('.total-price').textContent);
                            const priceB2 = extractPrice(b.querySelector('.total-price').textContent);
                            return priceB2 - priceA2;

                        case 'rating':
                            // Sort by category prestige since all have 5.0 rating
                            const categoryA = a.querySelector('.room-title').textContent;
                            const categoryB = b.querySelector('.room-title').textContent;
                            const sizeA = estimateRoomSize(categoryA);
                            const sizeB = estimateRoomSize(categoryB);
                            return sizeB - sizeA;

                        case 'size':
                            const categoryA2 = a.querySelector('.room-title').textContent;
                            const categoryB2 = b.querySelector('.room-title').textContent;
                            const sizeA2 = estimateRoomSize(categoryA2);
                            const sizeB2 = estimateRoomSize(categoryB2);
                            return sizeB2 - sizeA2;

                        default:
                            return 0;
                    }
                });

                // Clear grid and re-append sorted cards
                roomsGrid.innerHTML = '';
                roomCards.forEach((card, index) => {
                    card.setAttribute('data-aos-delay', index * 100);
                    roomsGrid.appendChild(card);
                });

                // Refresh animations
                if (typeof AOS !== 'undefined') {
                    AOS.refresh();
                }

                showSortFeedback(criteria);
            }

            // Show sorting feedback
            function showSortFeedback(criteria) {
                const messages = {
                    'price_low': 'Sorted by Price: Low to High',
                    'price_high': 'Sorted by Price: High to Low',
                    'rating': 'Sorted by Guest Rating',
                    'size': 'Sorted by Room Size'
                };

                const existing = document.querySelector('.sort-feedback');
                if (existing) existing.remove();

                const feedback = document.createElement('div');
                feedback.className = 'sort-feedback alert alert-success';
                feedback.style.cssText = `
                    position: fixed; top: 100px; right: 20px; z-index: 1050;
                    padding: 8px 16px; border-radius: 6px; font-size: 0.875rem;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                `;
                feedback.innerHTML = `<i class="fas fa-check-circle me-2"></i>${messages[criteria]}`;

                document.body.appendChild(feedback);
                setTimeout(() => feedback.remove(), 2000);
            }

            // Event listener
            sortFilter.addEventListener('change', function() {
                sortRooms(this.value);
                localStorage.setItem('roomSortPreference', this.value);
            });

            // Load saved preference
            const saved = localStorage.getItem('roomSortPreference');
            if (saved && sortFilter.querySelector(`option[value="${saved}"]`)) {
                sortFilter.value = saved;
                setTimeout(() => sortRooms(saved), 100);
            }
        }



        // Enhanced Image Loading System
        function initializeImageLoading() {
            const roomImages = document.querySelectorAll('.room-img');

            roomImages.forEach(img => {
                // Add loading placeholder
                img.style.backgroundColor = '#f8f9fa';
                img.style.minHeight = '240px';

                // Handle successful load
                img.addEventListener('load', function() {
                    this.style.opacity = '0';
                    this.style.transition = 'opacity 0.3s ease';
                    setTimeout(() => {
                        this.style.opacity = '1';
                    }, 50);
                });

                // Handle load errors with better fallback
                img.addEventListener('error', function() {
                    console.warn('Failed to load room image:', this.src);
                    this.style.backgroundColor = '#e9ecef';
                    this.style.display = 'flex';
                    this.style.alignItems = 'center';
                    this.style.justifyContent = 'center';
                    this.style.color = '#6c757d';
                    this.style.fontSize = '0.875rem';
                    this.alt = 'Image not available';
                });
            });
        }

        // Initialize sorting and image loading when page loads
        document.addEventListener('DOMContentLoaded', function() {
            initializeRoomSorting();
            initializeImageLoading();
        });

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const navbar = document.getElementById('mainNavbar');
            if (navbar) {
                if (window.scrollY > 100) {
                    navbar.classList.add('scrolled');
                } else {
                    navbar.classList.remove('scrolled');
                }
            }
        });
    </script>
</body>
</html>
