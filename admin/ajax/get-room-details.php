<?php
session_start();
require_once '../../config/database.php';

// Set JSON header
header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

// Check if user type is admin (checking the correct session variable)
$user_type = $_SESSION['user_type'] ?? $_SESSION['role'] ?? $_SESSION['user_role'] ?? 'guest';
if ($user_type !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Admin access required. Current user type: ' . $user_type]);
    exit;
}

// Get room ID from query parameter
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid room ID']);
    exit;
}

$room_id = (int)$_GET['id'];

try {
    // Initialize database connection
    $database = new Database();
    $pdo = $database->getConnection();

    // First, get basic room details (this should always work)
    $stmt = $pdo->prepare("
        SELECT r.*, rc.category_name
        FROM rooms r
        LEFT JOIN room_categories rc ON r.category_id = rc.category_id
        WHERE r.room_id = ?
    ");
    $stmt->execute([$room_id]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$room) {
        echo json_encode(['success' => false, 'message' => 'Room not found']);
        exit;
    }

    // Initialize counters
    $room['image_count'] = 0;
    $room['total_bookings'] = 0;
    $room['active_bookings'] = 0;

    // Check if room_images table exists and get images
    $images = [];
    try {
        $table_check = $pdo->query("SHOW TABLES LIKE 'room_images'");
        if ($table_check->rowCount() > 0) {
            $image_stmt = $pdo->prepare("SELECT * FROM room_images WHERE room_id = ? ORDER BY is_primary DESC, image_order ASC");
            $image_stmt->execute([$room_id]);
            $images = $image_stmt->fetchAll(PDO::FETCH_ASSOC);
            $room['image_count'] = count($images);
        }
    } catch (Exception $e) {
        error_log("Room images table not available: " . $e->getMessage());
    }

    // Check if bookings table exists and get booking stats
    try {
        $table_check = $pdo->query("SHOW TABLES LIKE 'bookings'");
        if ($table_check->rowCount() > 0) {
            $booking_stmt = $pdo->prepare("
                SELECT
                    COUNT(*) as total_bookings,
                    COUNT(CASE WHEN status IN ('confirmed', 'checked_in') THEN 1 END) as active_bookings
                FROM bookings
                WHERE room_id = ?
            ");
            $booking_stmt->execute([$room_id]);
            $booking_stats = $booking_stmt->fetch(PDO::FETCH_ASSOC);
            if ($booking_stats) {
                $room['total_bookings'] = $booking_stats['total_bookings'];
                $room['active_bookings'] = $booking_stats['active_bookings'];
            }
        }
    } catch (Exception $e) {
        error_log("Bookings table not available: " . $e->getMessage());
    }

    // Check if amenities tables exist and get amenities
    $amenities = [];
    try {
        $table_check1 = $pdo->query("SHOW TABLES LIKE 'room_amenities'");
        $table_check2 = $pdo->query("SHOW TABLES LIKE 'amenities'");
        if ($table_check1->rowCount() > 0 && $table_check2->rowCount() > 0) {
            $amenity_stmt = $pdo->prepare("
                SELECT a.amenity_name, a.icon_class
                FROM room_amenities ra
                JOIN amenities a ON ra.amenity_id = a.amenity_id
                WHERE ra.room_id = ?
                ORDER BY a.amenity_name
            ");
            $amenity_stmt->execute([$room_id]);
            $amenities = $amenity_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        error_log("Amenities tables not available: " . $e->getMessage());
    }
    
    /**
     * Format a number as Ghanaian Cedis (GHS)
     * @param float $amount The amount to format
     * @return string Formatted currency string (e.g., "GH₵ 1,234.56")
     */
    function formatCurrency($amount) {
        $amount = (float) ($amount ?: 0);
        return 'GH₵ ' . number_format($amount, 2, '.', ',');
    }

    // Ensure all required fields have default values
    $room['room_number'] = $room['room_number'] ?? 'N/A';
    $room['category_name'] = $room['category_name'] ?? 'Standard Room';
    $room['floor_number'] = $room['floor_number'] ?? 1;
    $room['room_size'] = $room['room_size'] ?? 0;
    $room['bed_type'] = $room['bed_type'] ?? 'Queen';
    $room['max_occupancy'] = $room['max_occupancy'] ?? 2;
    $room['base_price'] = $room['base_price'] ?? 0;
    $room['maintenance_status'] = $room['maintenance_status'] ?? 'available';
    $room['has_balcony'] = $room['has_balcony'] ?? 0;
    $room['has_sea_view'] = $room['has_sea_view'] ?? 0;

    // Generate premium HTML for room details
    $html = '
    <div class="premium-room-details">
        <!-- Premium Header Section -->
        <div class="room-header-section">
            <div class="room-header-content">
                <div class="room-header-left">
                    <div class="room-number-display">
                        <span class="room-label">Room</span>
                        <span class="room-number">' . htmlspecialchars($room['room_number']) . '</span>
                    </div>
                    <div class="room-category">
                        <i class="fas fa-star"></i>
                        <span>' . htmlspecialchars($room['category_name']) . '</span>
                    </div>
                </div>
                <div class="room-header-right">
                    <div class="room-price-display">
                        <span class="price-amount">' . formatCurrency($room['base_price']) . '</span>
                        <span class="price-period">per night</span>
                    </div>
                    <div class="room-status-display">
                        <span class="status-indicator status-' . $room['maintenance_status'] . '">
                            <i class="fas fa-circle"></i>
                            ' . ucfirst(str_replace('_', ' ', $room['maintenance_status'])) . '
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Content Grid -->
        <div class="room-content-grid">
            <!-- Image Gallery Section -->
            <div class="room-gallery-section">
                <div class="section-header">
                    <h5 class="section-title">
                        <i class="fas fa-images"></i>
                        Room Gallery
                    </h5>
                    <span class="image-count">' . $room['image_count'] . ' photos</span>
                </div>';

    if (!empty($images)) {
        $html .= '<div class="premium-image-gallery">';

        // Main image
        $main_image = $images[0];
        $main_image_url = $main_image['image_url'];
        if (!str_starts_with($main_image_url, 'http') && !str_starts_with($main_image_url, '/')) {
            $main_image_url = '../../' . ltrim($main_image_url, '/');
        }

        $html .= '<div class="main-image-container">
                    <img src="' . htmlspecialchars($main_image_url) . '"
                         alt="Main Room Image"
                         class="main-gallery-image"
                         onclick="showImageFullscreen(this.src)">
                    <div class="image-overlay">
                        <button class="fullscreen-btn" onclick="showImageFullscreen(\'' . htmlspecialchars($main_image_url) . '\')">
                            <i class="fas fa-expand"></i>
                        </button>
                    </div>
                  </div>';

        // Thumbnail grid
        if (count($images) > 1) {
            $html .= '<div class="thumbnail-grid">';
            for ($i = 1; $i < min(count($images), 5); $i++) {
                $thumb_url = $images[$i]['image_url'];
                if (!str_starts_with($thumb_url, 'http') && !str_starts_with($thumb_url, '/')) {
                    $thumb_url = '../../' . ltrim($thumb_url, '/');
                }
                $html .= '<div class="thumbnail-item">
                            <img src="' . htmlspecialchars($thumb_url) . '"
                                 alt="Room Image"
                                 class="thumbnail-image"
                                 onclick="showImageFullscreen(this.src)">
                          </div>';
            }

            // More images indicator
            if (count($images) > 5) {
                $remaining = count($images) - 5;
                $html .= '<div class="thumbnail-item more-images">
                            <span class="more-count">+' . $remaining . '</span>
                            <span class="more-text">more</span>
                          </div>';
            }
            $html .= '</div>';
        }

        $html .= '</div>';
    } else {
        $html .= '<div class="premium-no-images">
                    <div class="no-images-icon">
                        <i class="fas fa-camera"></i>
                    </div>
                    <h6 class="no-images-title">No Photos Available</h6>
                    <p class="no-images-text">Room photos can be added using the Edit Room wizard</p>
                    <button class="btn btn-outline-primary btn-sm" onclick="editRoom(' . $room['room_id'] . ')">
                        <i class="fas fa-plus me-1"></i>Add Photos
                    </button>
                  </div>';
    }

    $html .= '
            </div>

            <!-- Room Information Section -->
            <div class="room-info-section">
                <div class="section-header">
                    <h5 class="section-title">
                        <i class="fas fa-info-circle"></i>
                        Room Details
                    </h5>
                </div>

                <div class="info-cards-grid">
                    <div class="info-card">
                        <div class="info-icon">
                            <i class="fas fa-building"></i>
                        </div>
                        <div class="info-content">
                            <span class="info-label">Floor</span>
                            <span class="info-value">' . htmlspecialchars($room['floor_number']) . '</span>
                        </div>
                    </div>

                    <div class="info-card">
                        <div class="info-icon">
                            <i class="fas fa-expand-arrows-alt"></i>
                        </div>
                        <div class="info-content">
                            <span class="info-label">Size</span>
                            <span class="info-value">' . htmlspecialchars($room['room_size']) . ' m²</span>
                        </div>
                    </div>

                    <div class="info-card">
                        <div class="info-icon">
                            <i class="fas fa-bed"></i>
                        </div>
                        <div class="info-content">
                            <span class="info-label">Bed Type</span>
                            <span class="info-value">' . htmlspecialchars($room['bed_type']) . '</span>
                        </div>
                    </div>

                    <div class="info-card">
                        <div class="info-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="info-content">
                            <span class="info-label">Max Guests</span>
                            <span class="info-value">' . htmlspecialchars($room['max_occupancy']) . '</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Features & Statistics Section -->
        <div class="features-stats-section">
            <div class="features-column">
                <div class="section-header">
                    <h5 class="section-title">
                        <i class="fas fa-star"></i>
                        Features & Amenities
                    </h5>
                </div>

                <div class="premium-features-grid">
                    <div class="feature-card ' . ($room['has_balcony'] ? 'active' : 'inactive') . '">
                        <div class="feature-icon">
                            <i class="fas fa-door-open"></i>
                        </div>
                        <div class="feature-content">
                            <span class="feature-name">Private Balcony</span>
                            <span class="feature-status">' . ($room['has_balcony'] ? 'Available' : 'Not Available') . '</span>
                        </div>
                    </div>

                    <div class="feature-card ' . ($room['has_sea_view'] ? 'active' : 'inactive') . '">
                        <div class="feature-icon">
                            <i class="fas fa-water"></i>
                        </div>
                        <div class="feature-content">
                            <span class="feature-name">Ocean View</span>
                            <span class="feature-status">' . ($room['has_sea_view'] ? 'Available' : 'Not Available') . '</span>
                        </div>
                    </div>

                    <div class="feature-card active">
                        <div class="feature-icon">
                            <i class="fas fa-wifi"></i>
                        </div>
                        <div class="feature-content">
                            <span class="feature-name">High-Speed WiFi</span>
                            <span class="feature-status">Complimentary</span>
                        </div>
                    </div>

                    <div class="feature-card active">
                        <div class="feature-icon">
                            <i class="fas fa-snowflake"></i>
                        </div>
                        <div class="feature-content">
                            <span class="feature-name">Air Conditioning</span>
                            <span class="feature-status">Climate Control</span>
                        </div>
                    </div>

                    <div class="feature-card active">
                        <div class="feature-icon">
                            <i class="fas fa-tv"></i>
                        </div>
                        <div class="feature-content">
                            <span class="feature-name">Smart TV</span>
                            <span class="feature-status">55" 4K Display</span>
                        </div>
                    </div>

                    <div class="feature-card active">
                        <div class="feature-icon">
                            <i class="fas fa-bath"></i>
                        </div>
                        <div class="feature-content">
                            <span class="feature-name">Private Bathroom</span>
                            <span class="feature-status">Premium Fixtures</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="stats-column">
                <div class="section-header">
                    <h5 class="section-title">
                        <i class="fas fa-chart-line"></i>
                        Room Statistics
                    </h5>
                </div>

                <div class="premium-stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-images"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-number">' . $room['image_count'] . '</span>
                            <span class="stat-label">Photos</span>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-number">' . $room['total_bookings'] . '</span>
                            <span class="stat-label">Total Bookings</span>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-number">' . $room['active_bookings'] . '</span>
                            <span class="stat-label">Active Bookings</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>';
    
    if (!empty($amenities)) {
        $html .= '
        <div class="row mt-4">
            <div class="col-12">
                <div class="room-amenities-section">
                    <h6 class="section-title"><i class="fas fa-concierge-bell text-info"></i> Amenities</h6>
                    <div class="amenities-grid">';
        
        foreach ($amenities as $amenity) {
            $html .= '
                        <div class="amenity-item">
                            <i class="' . htmlspecialchars($amenity['icon_class']) . '"></i>
                            <span>' . htmlspecialchars($amenity['amenity_name']) . '</span>
                        </div>';
        }
        
        $html .= '
                    </div>
                </div>
            </div>
        </div>';
    }
    
    $html .= '
    </div>
    
    <style>
    /* Premium Room Details Styling */
    .premium-room-details {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        background: linear-gradient(135deg, #fafbfc 0%, #f8fafc 100%);
        border-radius: 20px;
        overflow: hidden;
        max-height: 80vh;
        overflow-y: auto;
    }

    /* Premium Header Section */
    .room-header-section {
        background: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
        padding: 1.5rem;
        color: white;
    }

    .room-header-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1.5rem;
    }

    .room-number-display {
        display: flex;
        align-items: baseline;
        gap: 0.5rem;
    }

    .room-label {
        font-size: 0.875rem;
        opacity: 0.8;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .room-number {
        font-size: 2rem;
        font-weight: 700;
        color: #D4AF37;
    }

    .room-category {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin-top: 0.5rem;
        font-size: 1rem;
        opacity: 0.9;
    }

    .room-category i {
        color: #D4AF37;
    }

    .room-price-display {
        text-align: right;
    }

    .price-amount {
        font-size: 1.5rem;
        font-weight: 700;
        color: #D4AF37;
        display: block;
    }

    .price-period {
        font-size: 0.8rem;
        opacity: 0.8;
    }

    .room-status-display {
        margin-top: 1rem;
    }

    .status-indicator {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 1rem;
        border-radius: 25px;
        font-size: 0.875rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .status-indicator i {
        font-size: 0.75rem;
    }

    .status-available {
        background: rgba(16, 185, 129, 0.2);
        color: #10b981;
        border: 1px solid rgba(16, 185, 129, 0.3);
    }

    .status-maintenance {
        background: rgba(245, 158, 11, 0.2);
        color: #f59e0b;
        border: 1px solid rgba(245, 158, 11, 0.3);
    }

    .status-out_of_order {
        background: rgba(239, 68, 68, 0.2);
        color: #ef4444;
        border: 1px solid rgba(239, 68, 68, 0.3);
    }

    /* Main Content Grid */
    .room-content-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
        padding: 1.5rem;
    }

    /* Section Headers */
    .section-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
        padding-bottom: 0.75rem;
        border-bottom: 2px solid rgba(212, 175, 55, 0.1);
    }

    .section-title {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        font-size: 1.1rem;
        font-weight: 600;
        color: #1a1a1a;
        margin: 0;
    }

    .section-title i {
        color: #D4AF37;
        font-size: 1.1rem;
    }

    .image-count {
        background: #f3f4f6;
        color: #6b7280;
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
        font-size: 0.875rem;
        font-weight: 500;
    }

    /* Premium Image Gallery */
    .premium-image-gallery {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .main-image-container {
        position: relative;
        border-radius: 16px;
        overflow: hidden;
        aspect-ratio: 16/10;
    }

    .main-gallery-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        cursor: pointer;
        transition: transform 0.3s ease;
    }

    .main-gallery-image:hover {
        transform: scale(1.05);
    }

    .image-overlay {
        position: absolute;
        top: 1rem;
        right: 1rem;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .main-image-container:hover .image-overlay {
        opacity: 1;
    }

    .fullscreen-btn {
        background: rgba(0, 0, 0, 0.7);
        color: white;
        border: none;
        padding: 0.75rem;
        border-radius: 50%;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .fullscreen-btn:hover {
        background: rgba(0, 0, 0, 0.9);
        transform: scale(1.1);
    }

    .thumbnail-grid {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 0.75rem;
    }

    .thumbnail-item {
        aspect-ratio: 1;
        border-radius: 12px;
        overflow: hidden;
        cursor: pointer;
        transition: transform 0.3s ease;
    }

    .thumbnail-item:hover {
        transform: translateY(-2px);
    }

    .thumbnail-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .more-images {
        background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        color: #6b7280;
        font-weight: 600;
    }

    .more-count {
        font-size: 1.25rem;
        font-weight: 700;
    }

    .more-text {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    /* Premium No Images */
    .premium-no-images {
        text-align: center;
        padding: 3rem 2rem;
        background: linear-gradient(135deg, #f9fafb 0%, #f3f4f6 100%);
        border-radius: 16px;
        border: 2px dashed #d1d5db;
    }

    .no-images-icon {
        font-size: 3rem;
        color: #9ca3af;
        margin-bottom: 1rem;
    }

    .no-images-title {
        color: #374151;
        font-weight: 600;
        margin-bottom: 0.5rem;
    }

    .no-images-text {
        color: #6b7280;
        margin-bottom: 1.5rem;
    }

    /* Info Cards Grid */
    .info-cards-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 0.75rem;
    }

    .info-card {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 1rem;
        background: white;
        border-radius: 10px;
        box-shadow: 0 3px 5px -1px rgba(0, 0, 0, 0.1);
        border: 1px solid #f3f4f6;
        transition: all 0.3s ease;
    }

    .info-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 15px rgba(0, 0, 0, 0.12);
        border-color: #D4AF37;
    }

    .info-icon {
        width: 40px;
        height: 40px;
        background: linear-gradient(135deg, #D4AF37 0%, #B8941F 100%);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1rem;
    }

    .info-content {
        flex: 1;
    }

    .info-label {
        display: block;
        font-size: 0.8rem;
        color: #6b7280;
        font-weight: 500;
        margin-bottom: 0.2rem;
    }

    .info-value {
        display: block;
        font-size: 1rem;
        color: #1a1a1a;
        font-weight: 600;
    }

    /* Features & Stats Section */
    .features-stats-section {
        grid-column: 1 / -1;
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 1.5rem;
        margin-top: 0.75rem;
    }

    .premium-features-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 0.75rem;
    }

    .feature-card {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 1rem;
        background: white;
        border-radius: 10px;
        box-shadow: 0 3px 5px -1px rgba(0, 0, 0, 0.1);
        border: 2px solid transparent;
        transition: all 0.3s ease;
    }

    .feature-card.active {
        border-color: #D4AF37;
        background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%);
    }

    .feature-card.inactive {
        opacity: 0.6;
        background: #f9fafb;
    }

    .feature-icon {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
    }

    .feature-card.active .feature-icon {
        background: #D4AF37;
        color: white;
    }

    .feature-card.inactive .feature-icon {
        background: #e5e7eb;
        color: #9ca3af;
    }

    .feature-content {
        flex: 1;
    }

    .feature-name {
        display: block;
        font-weight: 600;
        color: #1a1a1a;
        margin-bottom: 0.2rem;
        font-size: 0.9rem;
    }

    .feature-status {
        display: block;
        font-size: 0.8rem;
        color: #6b7280;
    }

    .feature-card.active .feature-status {
        color: #B8941F;
    }

    /* Premium Stats Grid */
    .premium-stats-grid {
        display: grid;
        gap: 1rem;
    }

    .stat-card {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 1rem;
        background: white;
        border-radius: 10px;
        box-shadow: 0 3px 5px -1px rgba(0, 0, 0, 0.1);
        border: 1px solid #f3f4f6;
        transition: all 0.3s ease;
    }

    .stat-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 15px rgba(0, 0, 0, 0.12);
    }

    .stat-icon {
        width: 40px;
        height: 40px;
        background: linear-gradient(135deg, #D4AF37 0%, #B8941F 100%);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1rem;
    }

    .stat-content {
        flex: 1;
    }

    .stat-number {
        display: block;
        font-size: 1.25rem;
        font-weight: 700;
        color: #D4AF37;
        margin-bottom: 0.2rem;
    }

    .stat-label {
        display: block;
        font-size: 0.8rem;
        color: #6b7280;
        font-weight: 500;
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        .room-header-content {
            flex-direction: column;
            text-align: center;
            gap: 1rem;
        }

        .room-content-grid {
            grid-template-columns: 1fr;
            gap: 1rem;
            padding: 1rem;
        }

        .features-stats-section {
            grid-template-columns: 1fr;
        }

        .info-cards-grid {
            grid-template-columns: 1fr;
        }

        .premium-features-grid {
            grid-template-columns: 1fr;
        }

        .thumbnail-grid {
            grid-template-columns: repeat(3, 1fr);
        }

        .room-number {
            font-size: 2rem;
        }

        .price-amount {
            font-size: 1.5rem;
        }
    }
    </style>';
    
    echo json_encode(['success' => true, 'html' => $html]);
    
} catch (PDOException $e) {
    error_log("Database error in get-room-details.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error occurred']);
} catch (Exception $e) {
    error_log("Error in get-room-details.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred']);
}
?>
